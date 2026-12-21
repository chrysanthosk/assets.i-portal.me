<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\FxRate;
use App\Models\PortalSetting;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\Fx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Fx::flush();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
            $user->givePermissionTo($permission);
        }

        return $user;
    }

    public function test_fx_converts_to_base_currency(): void
    {
        PortalSetting::create(['key' => 'base_currency', 'value' => 'EUR']);
        FxRate::create(['currency' => 'USD', 'rate_to_base' => 0.5]);
        Fx::flush();

        $this->assertSame('EUR', Fx::base());
        $this->assertEqualsWithDelta(100.0, Fx::toBase(100, 'EUR'), 0.001);
        $this->assertEqualsWithDelta(50.0, Fx::toBase(100, 'USD'), 0.001);
        // Unknown currency passes through and is reported.
        $this->assertEqualsWithDelta(100.0, Fx::toBase(100, 'GBP'), 0.001);
        $this->assertContains('GBP', Fx::unknownCurrencies());
    }

    public function test_pnl_report_nets_income_minus_expenses_in_base(): void
    {
        PortalSetting::create(['key' => 'base_currency', 'value' => 'EUR']);
        FxRate::create(['currency' => 'USD', 'rate_to_base' => 0.5]);

        $type = AssetType::create(['name' => 'Apartment', 'is_active' => true, 'sort_order' => 1]);
        $asset = Asset::create([
            'name' => 'Flat', 'asset_type_id' => $type->id, 'type' => 'Apartment',
            'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100,
        ]);
        $rental = AssetRental::create([
            'asset_id' => $asset->id,
            'agreement_start_date' => '2026-01-01', 'rent_type' => 'Long-term',
            'is_active' => true, 'amount' => 1000, 'currency' => 'EUR',
        ]);

        // 1000 EUR paid + 200 USD paid (=100 EUR) => income 1100 EUR
        RentalPayment::create([
            'asset_rental_id' => $rental->id, 'asset_id' => $asset->id,
            'due_date' => '2026-02-01', 'paid_date' => '2026-02-01', 'status' => 'paid',
            'amount' => 1000, 'currency' => 'EUR',
        ]);
        RentalPayment::create([
            'asset_rental_id' => $rental->id, 'asset_id' => $asset->id,
            'due_date' => '2026-03-01', 'paid_date' => '2026-03-01', 'status' => 'paid',
            'amount' => 200, 'currency' => 'USD',
        ]);
        // 300 EUR expenses
        AssetExpense::create([
            'asset_id' => $asset->id, 'spent_on' => '2026-04-01',
            'category' => 'Repairs', 'amount' => 300, 'currency' => 'EUR',
        ]);

        $user = $this->userWith('view_reports');

        $this->actingAs($user)
            ->get(route('reports.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('1,100.00')   // income in base
            ->assertSee('800.00');    // net = 1100 - 300

        // CSV export downloads with the expected rows
        $response = $this->actingAs($user)->get(route('reports.export', ['year' => 2026]));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('TOTAL', $csv);
        $this->assertStringContainsString('800.00', $csv);

        // A property name that looks like a formula is exported as plain text
        $asset->update(['name' => '=HYPERLINK("http://x","y")']);
        $csv = $this->actingAs($user)->get(route('reports.export', ['year' => 2026]))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_year_boundaries_and_month_split(): void
    {
        $type = AssetType::create(['name' => 'Apartment']);
        $asset = Asset::create([
            'name' => 'Flat', 'asset_type_id' => $type->id, 'type' => 'Apartment',
            'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100,
        ]);
        $rental = AssetRental::create([
            'asset_id' => $asset->id, 'agreement_start_date' => '2025-01-01', 'rent_type' => 'Long-term',
            'is_active' => true, 'amount' => 100, 'currency' => 'EUR',
        ]);
        $pay = fn (string $date, int $amount) => RentalPayment::create([
            'asset_rental_id' => $rental->id, 'asset_id' => $asset->id,
            'due_date' => $date, 'paid_date' => $date, 'status' => 'paid', 'amount' => $amount, 'currency' => 'EUR',
        ]);
        $pay('2025-12-31', 1);      // previous year: excluded
        $pay('2026-01-01', 10);     // first day: included, January
        $pay('2026-12-31', 100);    // last day: included, December
        $pay('2027-01-01', 1000);   // next year: excluded
        AssetExpense::create(['asset_id' => $asset->id, 'spent_on' => '2026-12-31', 'category' => 'Repairs', 'amount' => 5, 'currency' => 'EUR']);

        $res = $this->actingAs($this->userWith('view_reports'))
            ->get(route('reports.index', ['year' => 2026]))->assertOk();
        $view = ['totals' => $res->viewData('totals'), 'months' => $res->viewData('months'), 'collection' => $res->viewData('collection')];

        $this->assertEqualsWithDelta(110.0, $view['totals']['income'], 0.001);
        $this->assertEqualsWithDelta(5.0, $view['totals']['expenses'], 0.001);
        $this->assertEqualsWithDelta(10.0, $view['months'][1]['income'], 0.001);
        $this->assertEqualsWithDelta(100.0, $view['months'][12]['income'], 0.001);
        $this->assertEqualsWithDelta(5.0, $view['months'][12]['expenses'], 0.001);
        $this->assertEqualsWithDelta(110.0, $view['collection']['expected'], 0.001);
        $this->assertEqualsWithDelta(110.0, $view['collection']['collected'], 0.001);
    }

    public function test_by_month_due_places_rent_in_its_due_month(): void
    {
        $type = AssetType::create(['name' => 'Apartment']);
        $asset = Asset::create([
            'name' => 'Flat', 'asset_type_id' => $type->id, 'type' => 'Apartment',
            'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100,
        ]);
        $rental = AssetRental::create([
            'asset_id' => $asset->id, 'agreement_start_date' => '2025-01-01', 'rent_type' => 'Long-term',
            'is_active' => true, 'amount' => 100, 'currency' => 'EUR',
        ]);
        $pay = fn (string $due, ?string $paid, string $status = 'paid') => RentalPayment::create([
            'asset_rental_id' => $rental->id, 'asset_id' => $asset->id,
            'due_date' => $due, 'paid_date' => $paid, 'status' => $status, 'amount' => 100, 'currency' => 'EUR',
        ]);
        $pay('2026-02-01', '2026-09-08');            // confirmed late: Feb by due, Sep by received
        $pay('2026-03-01', '2026-09-08');
        $pay('2025-12-01', '2026-01-10');            // due last year: only in 2026 by received
        $pay('2026-04-01', null, 'pending');         // not received: never income

        $user = $this->userWith('view_reports');
        $due = $this->actingAs($user)->get(route('reports.index', ['year' => 2026, 'basis' => 'due']))
            ->assertOk()->assertSee('By month due');
        $received = $this->actingAs($user)->get(route('reports.index', ['year' => 2026]))->assertOk();

        $this->assertEqualsWithDelta(200.0, $due->viewData('totals')['income'], 0.001);
        $this->assertEqualsWithDelta(100.0, $due->viewData('months')[2]['income'], 0.001);
        $this->assertEqualsWithDelta(100.0, $due->viewData('months')[3]['income'], 0.001);
        $this->assertEqualsWithDelta(0.0, $due->viewData('months')[9]['income'], 0.001);

        $this->assertEqualsWithDelta(300.0, $received->viewData('totals')['income'], 0.001);
        $this->assertEqualsWithDelta(200.0, $received->viewData('months')[9]['income'], 0.001);
        $this->assertEqualsWithDelta(100.0, $received->viewData('months')[1]['income'], 0.001);

        $csv = $this->actingAs($user)->get(route('reports.export', ['year' => 2026, 'basis' => 'due']));
        $csv->assertOk();
        $this->assertStringContainsString('by-due-month', $csv->headers->get('content-disposition'));
        $this->assertStringContainsString('TOTAL,200.00', $csv->streamedContent());
    }

    public function test_reports_require_permission(): void
    {
        $this->get('/reports')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/reports')->assertForbidden();
    }

    public function test_a_report_can_be_limited_to_one_property(): void
    {
        $type = AssetType::create(['name' => 'Apartment', 'is_active' => true, 'sort_order' => 1]);
        $make = function (string $name, float $rent, float $cost) use ($type) {
            $a = Asset::create(['name' => $name, 'asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100]);
            $r = AssetRental::create(['asset_id' => $a->id, 'tenant_name' => 'Tenant of '.$name, 'agreement_start_date' => '2026-01-01',
                'rent_type' => 'Long-term', 'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => $rent, 'currency' => 'EUR']);
            RentalPayment::create(['asset_rental_id' => $r->id, 'asset_id' => $a->id, 'due_date' => '2026-03-01', 'period' => '2026-03',
                'amount' => $rent, 'currency' => 'EUR', 'status' => 'paid', 'paid_date' => '2026-03-04']);
            AssetExpense::create(['asset_id' => $a->id, 'spent_on' => '2026-05-02', 'category' => 'Repairs', 'amount' => $cost, 'currency' => 'EUR', 'vendor' => 'Plumber of '.$name]);

            return $a;
        };
        $zeus = $make('Zeus', 1200, 100);
        $make('Athens', 1000, 50);
        $user = $this->userWith('view_reports');

        $this->actingAs($user)->get(route('reports.index', ['year' => 2026]))->assertOk()
            ->assertSee('2,200.00')->assertDontSee('Plumber of Zeus');
        $this->actingAs($user)->get(route('reports.index', ['year' => 2026, 'property' => $zeus->id]))->assertOk()
            ->assertSee('Tenant of Zeus')->assertSee('Plumber of Zeus')->assertSee('1,100.00')
            ->assertDontSee('Tenant of Athens')->assertDontSee('2,200.00');

        $csv = $this->actingAs($user)->get(route('reports.export', ['year' => 2026, 'property' => $zeus->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Zeus,2026-03-04,Rent,"March 2026","Tenant of Zeus",EUR,1200.00,1200.00', $csv);
        $this->assertStringContainsString('Repairs,"Plumber of Zeus",EUR,-100.00,-100.00', $csv);
        $this->assertStringContainsString('NET,,,,,,,1100.00', $csv);
        $this->assertStringNotContainsString('Athens', $csv);

        $this->actingAs($user)->get(route('reports.index', ['property' => 9999]))->assertNotFound();
    }
}
