<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetDocument;
use App\Models\AssetExpense;
use App\Models\AssetType;
use App\Models\User;
use App\Support\Deeds\DeedExtractionException;
use App\Support\Expenses\ExpenseExtractor;
use App\Support\Expenses\ExpenseSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ExpenseReaderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $bill = [
        'vendor' => 'Monastiraki Complex 2 Management Committee', 'document_type' => 'Demand note', 'document_number' => 'CE-2026-031',
        'issue_date' => '2026-01-05', 'paid_date' => '2026-01-12', 'period' => 'Q1 2026', 'currency' => 'EUR',
        'total_amount' => 300.0, 'category' => 'Maintenance', 'description' => 'Common expenses',
        'property_hint' => 'Block A, apartment 201', 'warnings' => ['Stamp partly covers the date.'],
    ];

    private function fake(?\Closure $fn = null, bool $configured = true): void
    {
        $bill = $this->bill;
        $this->app->instance(ExpenseExtractor::class, new class($fn ?? fn () => $bill, $configured) implements ExpenseExtractor
        {
            public function __construct(private \Closure $fn, private bool $configured) {}

            public function extract(string $absolutePath, string $mimeType): array
            {
                return ($this->fn)();
            }

            public function isConfigured(): bool
            {
                return $this->configured;
            }
        });
    }

    private function asset(string $name = 'Monastiraki 201'): Asset
    {
        $type = AssetType::firstOrCreate(['name' => 'Apartment'], ['is_active' => true, 'sort_order' => 1]);

        return Asset::create(['name' => $name, 'asset_type_id' => $type->id, 'currency' => 'EUR', 'status' => 'Rented', 'ownership_percentage' => 100]);
    }

    private function user(string ...$extra): User
    {
        $u = User::factory()->create();
        foreach (['manage_asset_expenses', ...$extra] as $p) {
            Permission::findOrCreate($p, 'web');
            $u->givePermissionTo($p);
        }

        return $u;
    }

    public function test_a_bill_is_read_filed_and_prefills_the_form_without_recording(): void
    {
        Storage::fake('local');
        $this->fake();
        $asset = $this->asset();

        $res = $this->actingAs($this->user())->from(route('expenses.index'))
            ->post(route('expenses.read'), ['asset_id' => $asset->id, 'file' => UploadedFile::fake()->create('ce.pdf', 40, 'application/pdf')]);

        $res->assertRedirect(route('expenses.index'))
            ->assertSessionHas('expense_read', fn ($r) => $r['document_number'] === 'CE-2026-031' && $r['warnings'] === ['Stamp partly covers the date.']);
        $doc = AssetDocument::sole();
        $this->assertSame('Invoice', $doc->doc_type);
        $this->assertSame($asset->id, $doc->asset_id);
        Storage::disk('local')->assertExists($doc->path);
        $this->assertSame(0, AssetExpense::count());

        $old = session()->getOldInput();
        $this->assertSame('2026-01-12', $old['spent_on']);
        $this->assertSame(300.0, $old['amount']);
        $this->assertSame('Common expenses (Q1 2026)', $old['description']);
        $this->assertSame($doc->id, $old['asset_document_id']);

        // The review notice and the pre-filled form render
        $this->get(route('expenses.index'))->assertOk()
            ->assertSee('Block A, apartment 201')->assertSee('Stamp partly covers the date.')->assertSee('value="'.$doc->id.'"', false);
    }

    public function test_recording_keeps_the_link_to_the_bill_of_the_same_property_only(): void
    {
        $asset = $this->asset();
        $other = $this->asset('Other flat');
        $doc = AssetDocument::create(['asset_id' => $asset->id, 'doc_type' => 'Invoice', 'original_name' => 'ce.pdf', 'disk' => 'local', 'path' => 'assets/x/ce.pdf']);
        $user = $this->user('manage_assets');
        $row = ['spent_on' => '2026-01-12', 'category' => 'Maintenance', 'amount' => 300, 'currency' => 'eur', 'asset_document_id' => $doc->id];

        $this->actingAs($user)->post(route('expenses.store'), $row + ['asset_id' => $other->id])->assertSessionHasErrors('asset_document_id');
        $this->actingAs($user)->post(route('expenses.store'), $row + ['asset_id' => $asset->id])->assertSessionHasNoErrors();

        $this->assertSame($doc->id, AssetExpense::sole()->asset_document_id);
        $this->actingAs($user)->get(route('expenses.index'))->assertOk()->assertSee('Open the bill');
    }

    public function test_failures_keep_nothing(): void
    {
        Storage::fake('local');
        $asset = $this->asset();
        $user = $this->user();
        $file = fn () => UploadedFile::fake()->create('ce.pdf', 40, 'application/pdf');

        $this->fake(fn () => throw new DeedExtractionException('unreadable'));
        $this->actingAs($user)->from(route('expenses.index'))->post(route('expenses.read'), ['asset_id' => $asset->id, 'file' => $file()])
            ->assertSessionHas('error', 'Could not read the bill: unreadable');
        $this->assertSame(0, AssetDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->fake(configured: false);
        $this->actingAs($user)->from(route('expenses.index'))->post(route('expenses.read'), ['asset_id' => $asset->id, 'file' => $file()])
            ->assertSessionHas('error');
        $this->assertSame(0, AssetDocument::count());
    }

    public function test_reading_needs_the_expenses_permission(): void
    {
        $asset = $this->asset();
        $this->actingAs(User::factory()->create())
            ->post(route('expenses.read'), ['asset_id' => $asset->id, 'file' => UploadedFile::fake()->create('ce.pdf', 40, 'application/pdf')])
            ->assertForbidden();
    }

    public function test_normalize_types_the_fields(): void
    {
        $n = ExpenseSchema::normalize([
            'vendor' => ' EAC ', 'total_amount' => '€1,234.50', 'issue_date' => '05/01/2026', 'paid_date' => '',
            'currency' => 'eur', 'category' => 'Bribes', 'warnings' => ['', 'check'],
        ]);

        $this->assertSame('EAC', $n['vendor']);
        $this->assertSame(1234.5, $n['total_amount']);
        $this->assertNull($n['issue_date']);
        $this->assertNull($n['paid_date']);
        $this->assertSame('EUR', $n['currency']);
        $this->assertSame('Other', $n['category']);
        $this->assertSame(['check'], $n['warnings']);
        $this->assertArrayNotHasKey('anyOf', json_decode(json_encode(ExpenseSchema::schema()), true)['properties']['category']);
    }
}
