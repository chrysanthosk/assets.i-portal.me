<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\PortalSetting;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\Bank\BankStatement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BankImportTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $u = User::factory()->create();
        Permission::findOrCreate('manage_rental_payments', 'web');
        $u->givePermissionTo('manage_rental_payments');

        return $u;
    }

    /** @return array{0: RentalPayment, 1: RentalPayment, 2: RentalPayment} */
    private function payments(): array
    {
        $type = AssetType::create(['name' => 'Apartment']);
        $mk = function (string $asset, string $tenant, float $amount) use ($type) {
            $a = Asset::create(['name' => $asset, 'asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100]);

            return AssetRental::create(['asset_id' => $a->id, 'tenant_name' => $tenant, 'agreement_start_date' => '2026-01-01', 'rent_type' => 'Long-term',
                'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => $amount, 'currency' => 'EUR']);
        };
        $zeus = $mk('Zeus Gardens', 'Jan-Lucca Klaas', 1200);
        $mona = $mk('Monastiraki 201', 'Turetskii Mikhail', 1600);
        $pay = fn (AssetRental $r, string $due, string $status = 'pending') => RentalPayment::create(['asset_rental_id' => $r->id, 'asset_id' => $r->asset_id,
            'due_date' => $due, 'period' => substr($due, 0, 7), 'amount' => $r->amount, 'currency' => 'EUR', 'status' => $status]);

        return [$pay($zeus, '2026-11-01'), $pay($zeus, '2026-12-01'), $pay($mona, '2026-12-01', 'not_received')];
    }

    public function test_parses_common_csv_layouts(): void
    {
        $boc = "Account,123\n\nDate,Description,Debit,Credit,Balance\n01/12/2026,\"TRANSFER FROM KLAAS JAN-LUCCA\",,\"1,200.00\",5000.00\n02/12/2026,EAC BILL,85.40,,4914.60\n";
        $this->assertSame([['date' => '2026-12-01', 'description' => 'TRANSFER FROM KLAAS JAN-LUCCA', 'amount' => 1200.0, 'currency' => null]],
            BankStatement::credits($boc));

        $greek = "Ημερομηνία;Περιγραφή;Ποσό;Νόμισμα\n03.12.2026;ΜΕΤΑΦΟΡΑ TURETSKII;1.600,00;EUR\n04.12.2026;ΑΗΚ;-85,40;EUR\n";
        $this->assertSame([['date' => '2026-12-03', 'description' => 'ΜΕΤΑΦΟΡΑ TURETSKII', 'amount' => 1600.0, 'currency' => 'EUR']],
            BankStatement::credits($greek));

        $this->assertSame(1234.5, BankStatement::number('1.234,50'));
        $this->assertSame(1500.0, BankStatement::number('1,500'));
        $this->assertSame(-85.4, BankStatement::number('-85,40'));

        $this->expectException(\InvalidArgumentException::class);
        BankStatement::credits("foo,bar\n1,2\n");
    }

    public function test_suggests_exact_amounts_by_name_and_date_and_never_twice(): void
    {
        [$nov, $dec, $mona] = $this->payments();
        $rows = BankStatement::suggest([
            ['date' => '2026-12-02', 'description' => 'KLAAS DECEMBER', 'amount' => 1200.0, 'currency' => null],
            ['date' => '2026-12-03', 'description' => 'KLAAS', 'amount' => 1200.0, 'currency' => null],
            ['date' => '2026-12-03', 'description' => 'TURETSKII', 'amount' => 1600.0, 'currency' => null],
            ['date' => '2026-12-04', 'description' => 'REFUND', 'amount' => 33.0, 'currency' => null],
            ['date' => '2026-12-04', 'description' => 'USD IN', 'amount' => 1200.0, 'currency' => 'USD'],
        ], 'EUR');

        $this->assertSame($dec->id, $rows[0]['suggested']);    // closest due date
        $this->assertSame($nov->id, $rows[1]['suggested']);    // December already taken
        $this->assertSame($mona->id, $rows[2]['suggested']);   // reported not received still matches
        $this->assertNull($rows[3]['suggested']);
        $this->assertNull($rows[4]['suggested']);
        $this->assertSame([], $rows[4]['candidates']);         // other currency: nothing offered
    }

    public function test_off_by_default_then_upload_review_and_confirm(): void
    {
        [$nov, $dec, $mona] = $this->payments();
        $user = $this->user();

        $this->actingAs($user)->get(route('payments.bankImport'))->assertNotFound();
        $this->actingAs($user)->get(route('payments.unconfirmed'))->assertOk()->assertDontSee('Match bank statement');

        PortalSetting::set(BankStatement::SETTING_ENABLED, '1');
        $this->actingAs($user)->get(route('payments.unconfirmed'))->assertOk()->assertSee('Match bank statement');

        $csv = "Date,Description,Amount\n02/12/2026,KLAAS DEC,1200.00\n03/12/2026,TURETSKII,1600.00\n04/12/2026,SALARY,3000.00\n";
        $this->actingAs($user)->post(route('payments.bankImport.upload'), [
            'file' => UploadedFile::fake()->createWithContent('stmt.csv', $csv), 'currency' => 'EUR',
        ])->assertRedirect(route('payments.bankImport'));
        $this->actingAs($user)->get(route('payments.bankImport'))->assertOk()->assertSee('3 incoming payments · 2 matched');

        // The same payment twice is refused
        $this->actingAs($user)->from(route('payments.bankImport'))
            ->post(route('payments.bankImport.confirm'), ['match' => [0 => $dec->id, 1 => $dec->id]])
            ->assertSessionHas('error', 'The same payment was picked for two bank lines.');
        $this->assertSame('pending', $dec->fresh()->status);

        // Confirm the first line, and try to sneak in a payment that was not offered (due far from the bank date)
        $far = RentalPayment::create(['asset_rental_id' => $nov->asset_rental_id, 'asset_id' => $nov->asset_id, 'due_date' => '2026-05-01',
            'period' => '2026-05', 'amount' => 1200, 'currency' => 'EUR', 'status' => 'pending']);
        $this->actingAs($user)->post(route('payments.bankImport.confirm'), ['match' => [0 => $dec->id, 2 => $far->id]])
            ->assertRedirect(route('payments.unconfirmed'))->assertSessionHas('success', '1 payment(s) confirmed from the bank statement.');

        $dec->refresh();
        $this->assertSame('paid', $dec->status);
        $this->assertSame('2026-12-02', $dec->paid_date->toDateString());
        $this->assertSame('Bank transfer', $dec->method);
        $this->assertSame('KLAAS DEC', $dec->reference);
        $this->assertSame('pending', $nov->fresh()->status);
        $this->assertSame('pending', $far->fresh()->status);
        $this->assertSame('not_received', $mona->fresh()->status);
        $this->assertNull(session('bank_import'));
    }

    public function test_the_portal_setting_toggles_it(): void
    {
        $user = User::factory()->create();
        Permission::findOrCreate('manage_portal_settings', 'web');
        $user->givePermissionTo('manage_portal_settings');
        $this->actingAs($user)->get(route('settings.portal.edit'))->assertOk()->assertSee('Bank statement import');
    }
}
