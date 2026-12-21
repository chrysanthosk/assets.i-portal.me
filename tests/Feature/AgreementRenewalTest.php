<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetDocument;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\RentalPayment;
use App\Support\AgreementReminders;
use App\Support\RentSchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgreementRenewalTest extends TestCase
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
            'asset_id' => $a->id, 'tenant_name' => 'Tenant', 'agreement_start_date' => '2026-02-01', 'agreement_end_date' => '2027-01-28',
            'renews_automatically' => true, 'notice_months' => 2, 'rent_type' => 'Long-term', 'is_active' => true,
            'payment_schedule' => 'monthly', 'amount' => 1200, 'currency' => 'EUR', 'deposit_amount' => 2400,
        ]);
    }

    private function document(AssetRental $r, string $type, string $expires): AssetDocument
    {
        return AssetDocument::create(['asset_id' => $r->asset_id, 'title' => $type, 'doc_type' => $type, 'expires_at' => $expires,
            'original_name' => 'a.pdf', 'disk' => 'local', 'path' => 'assets/a.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1]);
    }

    public function test_it_renews_the_day_after_the_end_and_rent_keeps_coming(): void
    {
        $r = $this->rental();
        $contract = $this->document($r, 'Contract', '2027-01-28');
        $insurance = $this->document($r, 'Insurance', '2027-01-28');

        Carbon::setTestNow('2027-01-28 06:00');   // last day: not yet
        $this->artisan('rent:generate-due')->assertSuccessful();
        $this->assertSame('2027-01-28', $r->fresh()->agreement_end_date->toDateString());

        Carbon::setTestNow('2027-01-29 00:30');   // over, but the morning run has not happened: no deposit to return
        $this->assertSame(['renews'], AgreementReminders::upcoming()->pluck('kind')->all());

        Carbon::setTestNow('2027-01-29 06:00');
        $this->artisan('rent:generate-due')->expectsOutputToContain('1 agreement(s) renewed')->assertSuccessful();
        $r->refresh();
        $this->assertSame('2028-01-28', $r->agreement_end_date->toDateString());
        $this->assertSame('2027-01-29', $r->renewed_on->toDateString());
        $this->assertSame('2028-01-28', $contract->fresh()->expires_at->toDateString());
        $this->assertSame('2027-01-28', $insurance->fresh()->expires_at->toDateString());
        $this->assertSame(1, AuditLog::where('action', 'asset_rental.renewed')->count());

        $item = AgreementReminders::upcoming()->sole();
        $this->assertSame('Renewed to 28/01/2028', $item['title']);

        $this->artisan('rent:generate-due')->assertSuccessful();   // idempotent
        $this->assertSame('2028-01-28', $r->fresh()->agreement_end_date->toDateString());

        Carbon::setTestNow('2027-02-01 06:00');
        $this->artisan('rent:generate-due')->assertSuccessful();
        $this->assertSame(1, RentalPayment::where('asset_rental_id', $r->id)->where('period', '2027-02')->count());

        Carbon::setTestNow('2027-03-15');
        $this->assertCount(0, AgreementReminders::upcoming());
    }

    public function test_agreements_that_do_not_renew_or_are_closed_are_left_alone(): void
    {
        $fixed = $this->rental(['renews_automatically' => false]);
        $closed = $this->rental(['is_active' => false]);
        $open = $this->rental(['agreement_end_date' => null]);

        Carbon::setTestNow('2027-03-01');
        $this->assertSame(0, RentSchedule::renewDue());
        $this->assertSame('2027-01-28', $fixed->fresh()->agreement_end_date->toDateString());
        $this->assertSame('2027-01-28', $closed->fresh()->agreement_end_date->toDateString());
        $this->assertNull($open->fresh()->agreement_end_date);
    }

    public function test_an_as_of_date_in_the_future_does_not_renew_early(): void
    {
        $r = $this->rental();
        Carbon::setTestNow('2026-12-21');
        $this->artisan('rent:generate-due', ['--as-of' => '2027-03-01'])->assertSuccessful();
        $this->assertSame('2027-01-28', $r->fresh()->agreement_end_date->toDateString());
    }

    public function test_a_late_renewal_fills_the_missed_months(): void
    {
        $r = $this->rental();
        Carbon::setTestNow('2028-03-10');   // two terms behind
        $this->assertSame(1, RentSchedule::renewDue());
        $r->refresh();
        $this->assertSame('2029-01-28', $r->agreement_end_date->toDateString());
        $this->assertSame('2028-01-29', $r->renewed_on->toDateString());
        $periods = RentalPayment::where('asset_rental_id', $r->id)->orderBy('period')->pluck('period');
        $this->assertSame('2027-01', $periods->first());
        $this->assertSame('2028-03', $periods->last());
        $this->assertCount(15, $periods);
    }

    public function test_a_term_ending_on_the_last_of_february_keeps_doing_so(): void
    {
        $r = $this->rental(['agreement_start_date' => '2026-03-01', 'agreement_end_date' => '2027-02-28']);
        Carbon::setTestNow('2027-03-01');
        RentSchedule::renewDue();
        $this->assertSame('2028-02-29', $r->fresh()->agreement_end_date->toDateString());
    }
}
