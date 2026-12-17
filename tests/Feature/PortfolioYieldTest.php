<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\Fx;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PortfolioYieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Fx::flush();
        Carbon::setTestNow('2026-12-17');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_yield_per_property_and_portfolio(): void
    {
        $type = AssetType::create(['name' => 'Apartment']);
        $mk = fn (string $name, ?float $price, array $extra = []) => Asset::create($extra + [
            'name' => $name, 'asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented',
            'ownership_percentage' => 100, 'purchase_price' => $price,
        ]);
        $flat = $mk('Zeus', 80000, ['title_deed_data' => ['valuations' => [
            ['date' => '2013-01-01', 'amount' => 125900, 'currency' => 'EUR'], ['date' => '2018-01-01', 'amount' => 116900, 'currency' => 'EUR'],
        ]]]);
        $villa = $mk('Neo Chorio', 200000);
        $land = $mk('Plot', 120000);                 // no rent: listed with price only
        $mk('Unpriced vacant', null);                // nothing to show: left out

        $r = AssetRental::create(['asset_id' => $flat->id, 'agreement_start_date' => '2026-02-01', 'agreement_end_date' => '2027-01-28',
            'rent_type' => 'Long-term', 'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => 1200, 'currency' => 'EUR']);
        AssetRental::create(['asset_id' => $villa->id, 'agreement_start_date' => '2024-04-01', 'agreement_end_date' => '2027-03-31',
            'rent_type' => 'Long-term', 'is_active' => true, 'payment_schedule' => 'installments', 'amount' => 18000, 'currency' => 'EUR',
            'installments' => [['day' => 31, 'month' => 3, 'amount' => 18000, 'label' => null]]]);
        AssetRental::create(['asset_id' => $flat->id, 'agreement_start_date' => '2025-01-01', 'agreement_end_date' => '2025-12-31',
            'rent_type' => 'Long-term', 'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => 999, 'currency' => 'EUR']); // ended: ignored
        RentalPayment::create(['asset_rental_id' => $r->id, 'asset_id' => $flat->id, 'due_date' => '2026-03-01', 'paid_date' => '2026-03-01',
            'status' => 'paid', 'amount' => 13200, 'currency' => 'EUR']);
        AssetExpense::create(['asset_id' => $flat->id, 'spent_on' => '2026-05-01', 'category' => 'Maintenance', 'amount' => 1200, 'currency' => 'EUR']);

        $user = User::factory()->create();
        Permission::findOrCreate('view_reports', 'web');
        $user->givePermissionTo('view_reports');
        $res = $this->actingAs($user)->get(route('reports.index', ['year' => 2026]))->assertOk()->assertSee('Gross on valuation');
        $yield = $res->viewData('yield');
        $rows = collect($yield['rows'])->keyBy('asset');

        $this->assertSame(['Neo Chorio', 'Plot', 'Zeus'], $rows->keys()->all());
        $this->assertEqualsWithDelta(14400, $rows['Zeus']['contracted'], 0.01);
        $this->assertSame(18.0, $rows['Zeus']['gross_on_price']);
        $this->assertSame(12.32, $rows['Zeus']['gross_on_valuation']);       // 14,400 / 116,900 (2018, the latest)
        $this->assertSame('2018', $rows['Zeus']['valued_on']);
        $this->assertSame(15.0, $rows['Zeus']['net_on_price']);              // (13,200 - 1,200) / 80,000
        $this->assertEqualsWithDelta(18000, $rows['Neo Chorio']['contracted'], 0.06);
        $this->assertNull($rows['Plot']['gross_on_valuation']);

        // Portfolio: 32,400 rent on 400,000 of priced property
        $this->assertSame(8.1, $yield['totals']['gross_on_price']);
        $this->assertSame(3.0, $yield['totals']['net_on_price']);
    }
}
