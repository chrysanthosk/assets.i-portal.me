<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\OwnerEntity;
use App\Models\RentalPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Fx;
use App\Support\Tax\CyprusRentalReturn;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CyprusTaxReturnTest extends TestCase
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

    private function user(): User
    {
        $user = User::factory()->create();
        Permission::findOrCreate('manage_assets', 'web');
        $user->givePermissionTo('manage_assets');

        return $user;
    }

    private function property(string $name, string $type, array $attrs = []): Asset
    {
        $t = AssetType::firstOrCreate(['name' => $type]);

        return Asset::create(array_merge([
            'name' => $name, 'asset_type_id' => $t->id, 'currency' => 'EUR', 'status' => 'Rented (long-term)',
            'ownership_percentage' => 100, 'country' => 'Cyprus',
        ], $attrs));
    }

    private function let(Asset $asset, ?Tenant $tenant, array $rents, string $start = '2020-01-01'): AssetRental
    {
        $rental = AssetRental::create(['asset_id' => $asset->id, 'tenant_id' => $tenant?->id, 'tenant_name' => $tenant?->name ?? 'Someone',
            'agreement_start_date' => $start, 'rent_type' => 'Long-term', 'is_active' => true, 'amount' => 100, 'currency' => 'EUR']);
        foreach ($rents as $i => [$due, $amount, $status]) {
            RentalPayment::create(['asset_rental_id' => $rental->id, 'asset_id' => $asset->id, 'due_date' => $due, 'period' => substr($due, 0, 7).'#'.$i,
                'amount' => $amount, 'currency' => 'EUR', 'status' => $status, 'paid_date' => $status === 'paid' ? $due : null]);
        }

        return $rental;
    }

    public function test_it_reproduces_the_rows_of_the_2025_return(): void
    {
        // The two lines of the owner's filed 2025 return (section Γ)
        $flat = $this->property('Agios Theodoros flat', 'Apartment', ['title_deed_number' => '038959', 'purchase_date' => '2021-01-29',
            'construction_completed_on' => '2021-01-29', 'building_cost' => 80000, 'size_sqm' => 78]);
        $villa = $this->property('Z&X villa', 'Villa', ['title_deed_number' => '013910', 'purchase_date' => '2011-11-22',
            'construction_completed_on' => '2011-11-22', 'building_cost' => 250000, 'size_sqm' => 150]);
        $this->let($flat, Tenant::create(['name' => 'BLAGOY BLAGOEVA', 'id_number' => '0064234']), [['2025-03-01', 2537.5, 'paid'], ['2025-09-01', 2537.5, 'paid']]);
        $this->let($villa, Tenant::create(['name' => 'Z&X HOLIDAY VILLAS', 'id_number' => '0097675']), [['2025-06-01', 21420, 'paid']]);

        $r = CyprusRentalReturn::build(2025);

        $this->assertCount(2, $r['rows']);
        [$a, $b] = $r['rows'];
        $this->assertSame(['038959', 3, '29/01/2021', '29/01/2021', 80000.0, 78.0, '0064234', 100.0, 'ΝΑΙ', 5075.0, 2400.0],
            [$a['c1_title'], $a['c2_code'], $a['c3_completed'], $a['c4_acquired'], $a['c5_cost'], $a['c5_area'], $a['c6_tenant_id'], $a['c8_share'], $a['c9_owned'], $a['c10_gross'], $a['c12_allowance']]);
        $this->assertSame(['013910', 4, 250000.0, 21420.0, 7500.0], [$b['c1_title'], $b['c2_code'], $b['c5_cost'], $b['c10_gross'], $b['c12_allowance']]);
        $this->assertSame(26495.0, $r['totals']['c10_gross']);
        $this->assertSame(9900.0, $r['totals']['c12_allowance']);
        $this->assertSame(702.12, $r['ghs']);   // 2.65% as on the filed return
    }

    public function test_only_properties_in_cyprus_are_included(): void
    {
        $this->let($this->property('Dubai - Park Towers', 'Apartment', ['country' => 'United Arab Emirates']), null, [['2025-05-01', 4000, 'paid']]);
        $this->let($this->property('Athens - Drakontos', 'Apartment', ['country' => 'Greece']), null, [['2025-05-01', 900, 'paid']]);
        $this->let($this->property('Mystery flat', 'Apartment', ['country' => null]), null, [['2025-05-01', 100, 'paid']]);
        $this->let($this->property('Limassol flat', 'Apartment', ['country' => 'CY']), null, [['2025-05-01', 700, 'paid']]);

        $r = CyprusRentalReturn::build(2025);

        $this->assertSame(['Limassol flat'], array_column($r['rows'], 'asset'));
        $this->assertSame(700.0, $r['totals']['c10_gross']);
        $excluded = collect($r['excluded'])->keyBy('asset');
        $this->assertSame(['Dubai - Park Towers', 'Athens - Drakontos', 'Mystery flat'], $excluded->keys()->all());
        $this->assertStringContainsString('No country set', $excluded['Mystery flat']['reason']);
    }

    public function test_share_basis_extra_tenants_interest_and_allowance_cap(): void
    {
        $old = $this->property('Old house', 'House', ['purchase_date' => '1980-01-01', 'building_cost' => 100000, 'ownership_percentage' => 50]);
        $this->let($old, null, [['2025-01-01', 1000, 'paid'], ['2025-02-01', 1000, 'not_received'], ['2025-12-01', 1000, 'pending']]);
        $this->let($old, null, [['2025-04-01', 400, 'paid']], '2025-04-01');    // second tenant, same property
        AssetExpense::create(['asset_id' => $old->id, 'spent_on' => '2025-06-30', 'category' => 'Loan interest', 'amount' => 600, 'currency' => 'EUR']);
        AssetExpense::create(['asset_id' => $old->id, 'spent_on' => '2025-06-30', 'category' => 'Repairs', 'amount' => 999, 'currency' => 'EUR']);

        $due = CyprusRentalReturn::build(2025, 'due');
        [$first, $extra] = $due['rows'];
        $this->assertSame(1000.0, $first['c10_gross']);      // (1000 paid + 1000 pending) × 50%; not received left out
        $this->assertSame(50000.0, $first['c5_cost']);        // your share
        $this->assertSame(0.0, $first['c12_allowance']);      // 45 years at 3%: written off
        $this->assertSame(300.0, $first['c13_interest']);     // loan interest only, × 50%
        $this->assertSame(1.0, $extra['c5_cost']);            // form: €1 for additional tenants
        $this->assertSame(0.0, $extra['c12_allowance']);
        $this->assertSame(200.0, $extra['c10_gross']);

        $received = CyprusRentalReturn::build(2025, 'received');
        $this->assertSame(500.0, $received['rows'][0]['c10_gross']);   // only the paid 1000 × 50%
    }

    public function test_missing_data_and_company_ownership_are_flagged(): void
    {
        $owner = OwnerEntity::create(['name' => 'CK Holdings Ltd', 'is_active' => true]);
        $asset = $this->property('Shop', 'Retail unit', ['purchase_price' => 120000, 'owner_entity_id' => $owner->id]);
        $this->let($asset, null, [['2025-05-01', 100, 'paid']]);

        $row = CyprusRentalReturn::build(2025)['rows'][0];

        $this->assertSame(2, $row['c2_code']);                 // guessed: shop
        $this->assertSame(120000.0, $row['c5_cost']);          // fell back to the purchase price…
        $warnings = implode(' ', $row['warnings']);
        $this->assertStringContainsString('purchase price', $warnings);   // …and says so
        $this->assertStringContainsString('completion date missing', $warnings);
        $this->assertStringContainsString('code guessed', $warnings);
        $this->assertStringContainsString('CK Holdings Ltd', $warnings);
        $this->assertStringContainsString('Tenant ID', $warnings);
    }

    public function test_a_personal_owner_entity_is_not_flagged(): void
    {
        $me = OwnerEntity::create(['name' => 'Chrysanthos Kattimeris', 'is_active' => true, 'is_personal' => true]);
        $company = OwnerEntity::create(['name' => 'CK Holdings Ltd', 'is_active' => true]);
        $this->let($this->property('Mine', 'Apartment', ['owner_entity_id' => $me->id]), null, [['2025-05-01', 100, 'paid']]);
        $this->let($this->property('Company flat', 'Apartment', ['owner_entity_id' => $company->id]), null, [['2025-05-01', 100, 'paid']]);

        $rows = collect(CyprusRentalReturn::build(2025)['rows'])->keyBy('asset');

        $this->assertStringNotContainsString('Owned through', implode(' ', $rows['Mine']['warnings']));
        $this->assertStringContainsString('Owned through CK Holdings Ltd', implode(' ', $rows['Company flat']['warnings']));
    }

    public function test_owner_entities_can_be_marked_as_me(): void
    {
        $user = User::factory()->create();
        Permission::findOrCreate('manage_owner_entities', 'web');
        $user->givePermissionTo('manage_owner_entities');

        $this->actingAs($user)->post(route('settings.ownerEntities.store'), ['name' => 'Me', 'is_active' => 1, 'is_personal' => 1])->assertSessionHasNoErrors();
        $entity = OwnerEntity::where('name', 'Me')->sole();
        $this->assertTrue($entity->is_personal);

        $this->actingAs($user)->put(route('settings.ownerEntities.update', $entity), ['name' => 'Me', 'is_active' => 1, 'is_personal' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($entity->fresh()->is_personal);

        $this->actingAs($user)->get(route('settings.ownerEntities.index'))->assertOk()->assertSee('This is me');
    }

    public function test_an_empty_year_says_so(): void
    {
        $this->let($this->property('Dubai flat', 'Apartment', ['country' => 'UAE']), null, [['2026-05-01', 100, 'paid']]);

        $this->actingAs($this->user())->get(route('assets.taxReturn', ['year' => 2025]))
            ->assertOk()
            ->assertSee('No rent recorded for properties in Cyprus in 2025.')
            ->assertSee('No other properties had rent in 2025.')
            ->assertDontSee('Every property with rent');
    }

    public function test_page_csv_and_permission(): void
    {
        $this->let($this->property('=Formula flat', 'Apartment', ['building_cost' => 50000, 'purchase_date' => '2020-01-01']), null, [['2025-05-01', 700, 'paid']]);
        $user = $this->user();

        $this->actingAs($user)->get(route('assets.taxReturn'))   // defaults to last year
            ->assertOk()->assertSee('Tax return 2025')->assertSee('data-copy="700"', false)->assertSee('data-copy="1500"', false);

        $csv = $this->actingAs($user)->get(route('assets.taxReturn.export', ['year' => 2025]))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Formula flat", $csv);
        $this->assertStringContainsString('700.00', $csv);

        $this->actingAs(User::factory()->create())->get(route('assets.taxReturn'))->assertForbidden();
    }

    public function test_the_property_form_saves_the_tax_fields(): void
    {
        $asset = $this->property('Flat', 'Apartment');
        $this->actingAs($this->user())->put(route('assets.update', $asset), [
            'name' => 'Flat', 'asset_type_id' => $asset->asset_type_id, 'status' => 'Vacant', 'currency' => 'EUR',
            'tax_property_code' => 3, 'construction_completed_on' => '2019-05-01', 'building_cost' => 95000,
        ])->assertSessionHasNoErrors();

        $asset->refresh();
        $this->assertSame(3, $asset->tax_property_code);
        $this->assertSame('2019-05-01', $asset->construction_completed_on->toDateString());
        $this->assertEquals(95000.0, (float) $asset->building_cost);

        $this->actingAs($this->user())->put(route('assets.update', $asset), [
            'name' => 'Flat', 'asset_type_id' => $asset->asset_type_id, 'status' => 'Vacant', 'currency' => 'EUR', 'tax_property_code' => 42,
        ])->assertSessionHasErrors('tax_property_code');
    }
}
