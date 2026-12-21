<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\AgreementReminders;
use App\Support\RentIncrease;
use App\Support\RentSchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RentIncreaseTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rental(array $attrs = []): AssetRental
    {
        $type = AssetType::firstOrCreate(['name' => 'Apartment'], ['is_active' => true, 'sort_order' => 1]);
        $a = Asset::firstOrCreate(['name' => 'Zeus 10'], ['asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100]);

        return AssetRental::create($attrs + [
            'asset_id' => $a->id, 'tenant_name' => 'Tenant', 'agreement_start_date' => '2026-02-01', 'agreement_end_date' => '2029-01-28',
            'renews_automatically' => true, 'rent_increase_pct' => 8, 'rent_increase_every_months' => 24,
            'rent_type' => 'Long-term', 'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => 1200, 'currency' => 'EUR',
        ]);
    }

    private function manager(): User
    {
        Permission::findOrCreate('manage_asset_rentals', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('manage_asset_rentals');

        return $user;
    }

    private function amount(AssetRental $r, string $period): float
    {
        return (float) RentalPayment::where('asset_rental_id', $r->id)->where('period', $period)->value('amount');
    }

    public function test_it_is_offered_from_the_day_and_applied_once(): void
    {
        $r = $this->rental();
        $user = $this->manager();
        $url = route('assets.rentals.increase', $r);

        Carbon::setTestNow('2028-01-31');
        RentSchedule::generateDue();
        $this->actingAs($user)->get(route('assets.rentals.edit', $r))->assertOk()->assertDontSee('Apply increase');
        $this->actingAs($user)->post($url, ['new_amount' => 1288])->assertSessionHas('error');
        $this->assertEquals(1200.0, (float) $r->fresh()->amount);

        Carbon::setTestNow('2028-02-01 09:00');
        RentSchedule::generateDue();
        RentalPayment::where('period', '2028-02')->update(['reminder_count' => 1]);   // the 08:00 email listed it
        $this->actingAs($user)->get(route('assets.rentals.edit', $r))->assertOk()->assertSee('Apply increase')->assertSee('value="1296.00"', false);
        $this->actingAs($user)->post($url, ['new_amount' => 0])->assertSessionHasErrorsIn('increase', 'new_amount');

        // 8% on the 1,100 rent, not on the 100 of communal charges
        $this->actingAs($user)->post($url, ['new_amount' => 1288])->assertSessionHas('success');
        $r->refresh();
        $this->assertEquals(1288.0, (float) $r->amount);
        $this->assertSame('2028-02-01', $r->rent_increased_on->toDateString());
        $this->assertSame(1200.0, $this->amount($r, '2028-01'));
        $this->assertSame(1288.0, $this->amount($r, '2028-02'));
        $this->assertNull(AgreementReminders::upcoming()->firstWhere('kind', 'increase'));

        $this->actingAs($user)->post($url, ['new_amount' => 1400])->assertSessionHas('error');   // double click
        $this->assertEquals(1288.0, (float) $r->fresh()->amount);
        $this->assertSame('2030-02-01', AgreementReminders::nextIncrease($r, now())->toDateString());

        Carbon::setTestNow('2028-03-01');
        RentSchedule::generateDue();
        $this->assertSame(1288.0, $this->amount($r, '2028-03'));
    }

    public function test_confirmed_and_corrected_payments_keep_their_amount(): void
    {
        $r = $this->rental();
        Carbon::setTestNow('2028-02-01');
        RentSchedule::generateDue();
        RentalPayment::where('period', '2028-02')->first()->markReceived();
        $this->assertSame(0, RentIncrease::apply($r, 1296)['repriced']);
        $this->assertSame(1200.0, $this->amount($r, '2028-02'));
    }

    public function test_in_arrears_the_month_before_keeps_the_old_rent(): void
    {
        $r = $this->rental(['paid_in_arrears' => true]);
        Carbon::setTestNow('2028-01-15');
        RentSchedule::generateDue();   // January, due 1 February
        Carbon::setTestNow('2028-02-01');
        RentSchedule::generateDue();   // February, due 1 March
        RentIncrease::apply($r, 1296);
        $this->assertSame(1200.0, $this->amount($r, '2028-01'));
        $this->assertSame(1296.0, $this->amount($r, '2028-02'));
    }

    public function test_instalments_are_scaled(): void
    {
        $r = $this->rental(['payment_schedule' => 'installments', 'amount' => 3000, 'installments' => [
            ['day' => 10, 'month' => 2, 'amount' => 1000, 'label' => 'First'], ['day' => 1, 'month' => 8, 'amount' => 2000, 'label' => null]]]);
        Carbon::setTestNow('2028-02-10');
        RentSchedule::generateDue();
        $this->assertSame(1, RentIncrease::apply($r, 3240)['repriced']);
        $r->refresh();
        $this->assertSame([1080.0, 2160.0], array_column($r->installmentList(), 'amount'));
        $this->assertSame('First', $r->installmentList()[0]['label']);
        $this->assertEquals(3240.0, (float) $r->amount);
        $this->assertSame(1080.0, $this->amount($r, '2028-02#1'));
    }

    public function test_raising_the_rent_by_hand_counts_as_the_increase(): void
    {
        $r = $this->rental();
        Carbon::setTestNow('2028-02-03');
        $this->actingAs($this->manager())->put(route('assets.rentals.update', $r), [
            'asset_id' => $r->asset_id, 'agreement_start_date' => '2026-02-01', 'agreement_end_date' => '2029-01-28', 'rent_type' => 'Long-term',
            'is_active' => 1, 'payment_schedule' => 'monthly', 'amount' => 1288, 'currency' => 'EUR', 'renews_automatically' => 1,
            'rent_increase_pct' => 8, 'rent_increase_every_months' => 24,
        ])->assertSessionHasNoErrors();
        $this->assertNull(RentIncrease::due($r->fresh()));
    }

    public function test_it_needs_the_agreements_permission(): void
    {
        $r = $this->rental();
        Carbon::setTestNow('2028-02-01');
        $this->actingAs(User::factory()->create())->post(route('assets.rentals.increase', $r), ['new_amount' => 1296])->assertForbidden();
    }
}
