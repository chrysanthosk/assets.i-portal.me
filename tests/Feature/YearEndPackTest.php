<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetDocument;
use App\Models\AssetExpense;
use App\Models\AssetRental;
use App\Models\AssetType;
use App\Models\RentalPayment;
use App\Models\User;
use App\Support\YearEndPack;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use ZipArchive;

class YearEndPackTest extends TestCase
{
    use RefreshDatabase;

    private Asset $zeus;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2027-01-10');

        $type = AssetType::create(['name' => 'Apartment', 'is_active' => true, 'sort_order' => 1]);
        foreach (['Zeus ΣΥΜΠΛΕΓΜΑ 3' => 1200, 'Athens' => 1000] as $name => $rent) {
            $a = Asset::create(['name' => $name, 'asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100, 'purchase_price' => 200000,
                'country' => $rent === 1200 ? 'Κύπρος' : 'greece']);
            $r = AssetRental::create(['asset_id' => $a->id, 'tenant_name' => '=Tenant '.$rent, 'agreement_start_date' => '2026-01-01', 'rent_type' => 'Long-term',
                'is_active' => true, 'payment_schedule' => 'monthly', 'amount' => $rent, 'currency' => 'EUR', 'deposit_amount' => $rent * 2, 'deposit_received_on' => '2026-01-01']);
            RentalPayment::create(['asset_rental_id' => $r->id, 'asset_id' => $a->id, 'due_date' => '2026-03-01', 'period' => '2026-03',
                'amount' => $rent, 'currency' => 'EUR', 'status' => 'paid', 'paid_date' => '2026-03-04']);
        }
        $this->zeus = Asset::where('name', 'like', 'Zeus%')->first();

        Storage::disk('local')->put('assets/1/bill.pdf', 'RECEIPT');
        $doc = AssetDocument::create(['asset_id' => $this->zeus->id, 'title' => 'Bill', 'doc_type' => 'Receipt', 'original_name' => '../../evil.pdf',
            'disk' => 'local', 'path' => 'assets/1/bill.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 7]);
        // Two lines read from one bill, and one expense without a receipt
        foreach ([[$doc->id, 100], [$doc->id, 20], [null, 30]] as [$docId, $amount]) {
            AssetExpense::create(['asset_id' => $this->zeus->id, 'spent_on' => '2026-05-02', 'category' => 'Repairs', 'amount' => $amount,
                'currency' => 'EUR', 'vendor' => 'Υδραυλικός', 'asset_document_id' => $docId]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, string> file name => content */
    private function download(array $permissions, array $query = []): array
    {
        $user = User::factory()->create();
        foreach ($permissions as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }
        $response = $this->actingAs($user)->get(route('reports.yearEnd', ['year' => 2026] + $query))->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($response->baseResponse->getFile()->getPathname());

        return $files;
    }

    public function test_the_pack_holds_the_summary_the_figures_and_the_receipts(): void
    {
        $files = $this->download(['view_reports', 'manage_assets'], ['countries' => ['Cyprus', 'Greece']]);

        $this->assertStringStartsWith('%PDF', $files['summary-2026.pdf']);
        $this->assertStringContainsString('TOTAL,2200.00,150.00,2050.00', $files['profit-and-loss.csv']);
        $this->assertStringContainsString("'=Tenant 1200", $files['rent.csv']);
        $this->assertStringContainsString('ΣΥΜΠΛΕΓΜΑ', $files['rent.csv']);
        $this->assertStringContainsString('Held on 2026-12-31', $files['deposits.csv']);
        $this->assertStringContainsString('2400.00', $files['deposits.csv']);

        $receipts = array_values(array_filter(array_keys($files), fn ($f) => str_starts_with($f, 'receipts/')));
        $this->assertCount(1, $receipts);
        $this->assertMatchesRegularExpression('#^receipts/2026-05-02-[a-z0-9-]+-\d+\.pdf$#', $receipts[0]);
        $this->assertSame('RECEIPT', $files[$receipts[0]]);
        $this->assertSame(2, substr_count($files['expenses.csv'], $receipts[0]));
    }

    public function test_receipts_need_the_property_permission_and_one_property_can_be_chosen(): void
    {
        $files = $this->download(['view_reports'], ['property' => $this->zeus->id]);
        $this->assertSame(['summary-2026.pdf', 'profit-and-loss.csv', 'rent.csv', 'expenses.csv', 'deposits.csv'], array_keys($files));
        $this->assertStringNotContainsString('Athens', implode('', array_slice($files, 1)));

        $this->actingAs(User::factory()->create())->get(route('reports.yearEnd'))->assertForbidden();
    }

    public function test_deposits_are_those_held_on_the_day(): void
    {
        AssetRental::where('asset_id', $this->zeus->id)->first()->update(['deposit_returned_on' => '2026-05-01']);
        $this->assertCount(2, YearEndPack::depositsHeldOn('2026-04-30'));
        $this->assertCount(1, YearEndPack::depositsHeldOn('2026-12-31'));
        $this->assertCount(0, YearEndPack::depositsHeldOn('2025-12-31'));
    }

    public function test_only_cyprus_is_included_unless_countries_are_chosen(): void
    {
        $files = $this->download(['view_reports']);
        $all = implode('', array_slice($files, 1));
        $this->assertStringContainsString('TOTAL,1200.00,150.00,1050.00', $files['profit-and-loss.csv']);
        $this->assertStringNotContainsString('Athens', $all);

        $files = $this->download(['view_reports'], ['pick' => 1, 'countries' => ['Greece']]);
        $this->assertStringContainsString('TOTAL,1000.00,0.00,1000.00', $files['profit-and-loss.csv']);
        $this->assertStringNotContainsString('Zeus', implode('', array_slice($files, 1)));

        $user = User::factory()->create();
        $user->givePermissionTo('view_reports');
        foreach ([['pick' => 1], ['countries' => ['Atlantis']]] as $query) {
            $this->actingAs($user)->get(route('reports.yearEnd', $query))->assertRedirect()->assertSessionHas('error');
        }
        $html = $this->actingAs($user)->get(route('reports.index', ['year' => 2026]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="Cyprus"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="Greece"[^>]*checked/', $html);
    }

    public function test_without_cyprus_properties_everything_is_included(): void
    {
        Asset::query()->update(['country' => null]);
        $files = $this->download(['view_reports']);
        $this->assertStringContainsString('TOTAL,2200.00', $files['profit-and-loss.csv']);
    }
}
