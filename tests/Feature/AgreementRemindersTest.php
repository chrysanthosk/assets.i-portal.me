<?php

namespace Tests\Feature;

use App\Mail\DocumentExpiryDigestMail;
use App\Models\Asset;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\PortalSetting;
use App\Models\User;
use App\Support\AgreementReminders;
use App\Support\DocumentReminders;
use App\Support\RentSchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AgreementRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rental(array $attrs = [], string $asset = 'Monastiraki 201'): AssetRental
    {
        $type = AssetType::firstOrCreate(['name' => 'Apartment'], ['is_active' => true, 'sort_order' => 1]);
        $a = Asset::firstOrCreate(['name' => $asset], ['asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100]);

        return AssetRental::create($attrs + [
            'asset_id' => $a->id, 'tenant_name' => 'Tenant', 'agreement_start_date' => '2026-05-01', 'agreement_end_date' => '2027-04-30',
            'rent_type' => 'Long-term', 'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => 1600, 'currency' => 'EUR',
        ]);
    }

    private function kinds(): array
    {
        return AgreementReminders::upcoming()->map(fn ($i) => $i['kind'].' '.$i['date']->toDateString())->all();
    }

    public function test_ending_agreement_with_notice_deadline(): void
    {
        $this->rental(['notice_months' => 2]);

        Carbon::setTestNow('2026-12-15');   // deadline 28/02/2027 is 75 days away, the end is not yet in the window
        $items = AgreementReminders::upcoming();
        $this->assertSame(['ends 2027-04-30'], $this->kinds());
        $this->assertStringContainsString('Give notice by 28/02/2027', $items[0]['detail']);

        Carbon::setTestNow('2026-10-01');
        $this->assertSame([], $this->kinds());

        Carbon::setTestNow('2027-05-10');   // passed but still active
        $this->assertSame(['ends 2027-04-30'], $this->kinds());
        $this->assertStringContainsString('Still marked active', AgreementReminders::upcoming()[0]['detail']);
    }

    public function test_automatic_renewal_and_rent_increase_every_two_years(): void
    {
        // The Monastiraki terms: 1 year, renews yearly, +8% every two years, 2 months' notice
        $this->rental(['agreement_start_date' => '2025-11-01', 'agreement_end_date' => '2026-10-31', 'amount' => 1500,
            'renews_automatically' => true, 'notice_months' => 2, 'rent_increase_pct' => 8, 'rent_increase_every_months' => 24]);

        Carbon::setTestNow('2026-08-15');
        $items = AgreementReminders::upcoming();
        $this->assertSame(['renews 2026-11-01'], $this->kinds());
        $this->assertSame('Renews automatically on 01/11/2026', $items[0]['title']);

        Carbon::setTestNow('2027-09-01');   // renewal not entered yet, increase due 01/11/2027
        $increase = AgreementReminders::upcoming()->firstWhere('kind', 'increase');
        $this->assertSame('2027-11-01', $increase['date']->toDateString());
        $this->assertSame('Rent increase of 8% from 01/11/2027', $increase['title']);
        $this->assertStringContainsString('EUR 1,500.00 → 1,620.00 a month', $increase['detail']);
    }

    public function test_increase_after_a_fixed_end_is_not_listed(): void
    {
        $this->rental(['agreement_start_date' => '2026-05-01', 'agreement_end_date' => '2027-04-30',
            'rent_increase_pct' => 5, 'rent_increase_every_months' => 12]);

        Carbon::setTestNow('2027-03-15');   // 01/05/2027 is after the end and it does not renew
        $this->assertNotContains('increase 2027-05-01', $this->kinds());
    }

    public function test_deposit_to_return_and_deposits_held(): void
    {
        $this->rental(['agreement_start_date' => '2025-11-01', 'agreement_end_date' => '2026-04-30', 'is_active' => false,
            'deposit_amount' => 2000, 'deposit_received_on' => '2025-10-24'], 'Old tenancy');
        $this->rental(['deposit_amount' => 1600], 'Current');
        $this->rental(['deposit_amount' => 900, 'deposit_returned_on' => '2026-01-10', 'is_active' => false, 'agreement_end_date' => '2025-12-31'], 'Settled');

        Carbon::setTestNow('2026-06-01');
        $deposit = AgreementReminders::upcoming()->firstWhere('kind', 'deposit');
        $this->assertSame('Deposit to return: EUR 2,000.00', $deposit['title']);
        $this->assertSame(['EUR' => 3600.0], AgreementReminders::depositsHeld());

        Carbon::setTestNow('2026-12-01');   // more than 180 days later: no longer nagging
        $this->assertNull(AgreementReminders::upcoming()->firstWhere('kind', 'deposit'));
    }

    public function test_the_weekly_digest_and_dashboard_show_them(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-12-15');
        PortalSetting::set(RentSchedule::SETTING_EMAIL, 'owner@example.com');
        $this->rental(['notice_months' => 2]);

        $this->assertSame(1, DocumentReminders::send());
        Mail::assertSent(DocumentExpiryDigestMail::class, function ($m) {
            $html = $m->render();

            return $m->subject === '1 agreement reminder' && str_contains($html, 'Ends on 30/04/2027')
                && str_contains($html, 'Give notice by 28/02/2027') && str_contains($html, '/edit');
        });

        Permission::findOrCreate('view_dashboard', 'web');
        Permission::findOrCreate('manage_asset_rentals', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('view_dashboard', 'manage_asset_rentals');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('view_dashboard');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Agreements coming up')->assertSee('Ends on 30/04/2027');
        $this->actingAs($viewer)->get(route('dashboard'))->assertOk()->assertDontSee('Agreements coming up');
    }

    public function test_the_form_saves_the_terms(): void
    {
        $user = User::factory()->create();
        Permission::findOrCreate('manage_asset_rentals', 'web');
        $user->givePermissionTo('manage_asset_rentals');
        $r = $this->rental();

        $this->actingAs($user)->put(route('assets.rentals.update', $r), [
            'asset_id' => $r->asset_id, 'agreement_start_date' => '2026-05-01', 'agreement_end_date' => '2027-04-30',
            'rent_type' => 'Long-term', 'is_active' => 1, 'payment_schedule' => 'monthly', 'amount' => 1600, 'currency' => 'EUR',
            'renews_automatically' => 1, 'notice_months' => 2, 'rent_increase_pct' => 8, 'rent_increase_every_months' => 24,
            'deposit_amount' => 1600, 'deposit_received_on' => '2026-04-25', 'deposit_returned_on' => '',
        ])->assertSessionHasNoErrors();

        $r->refresh();
        $this->assertTrue($r->renews_automatically);
        $this->assertSame(2, $r->notice_months);
        $this->assertSame(24, $r->rent_increase_every_months);
        $this->assertEquals(8.0, (float) $r->rent_increase_pct);
        $this->assertEquals(1600.0, (float) $r->deposit_amount);
        $this->assertSame('2026-04-25', $r->deposit_received_on->toDateString());
        $this->assertNull($r->deposit_returned_on);

        $this->actingAs($user)->put(route('assets.rentals.update', $r), [
            'asset_id' => $r->asset_id, 'agreement_start_date' => '2026-05-01', 'rent_type' => 'Long-term', 'is_active' => 1,
            'payment_schedule' => 'monthly', 'amount' => 1600, 'currency' => 'EUR', 'rent_increase_pct' => 8,
        ])->assertSessionHasErrors('rent_increase_every_months');

        $this->actingAs($user)->get(route('assets.rentals.index'))->assertOk()->assertSee('Deposits held')->assertSee('EUR 1,600.00');
        $r->update(['deposit_returned_on' => '2027-05-03']);
        $this->actingAs($user)->get(route('assets.rentals.index'))->assertOk()
            ->assertSee('<th scope="col" class="text-end">Deposit</th>', false)->assertSee('returned 2027-05-03')->assertDontSee('Deposits held');
        $this->actingAs($user)->get(route('assets.rentals.edit', $r))->assertOk()->assertSee('Renews automatically')->assertSee('value="24"', false);
    }
}
