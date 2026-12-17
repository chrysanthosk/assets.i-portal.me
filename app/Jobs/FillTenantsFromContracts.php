<?php

namespace App\Jobs;

use App\Models\AssetDocument;
use App\Models\Tenant;
use App\Support\Agreements\AgreementExtractor;
use App\Support\Audit;
use App\Support\Deeds\DeedExtractionException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Fill missing tenant email / phone / ID from the newest 'Contract' document on
 * their properties. Runs on the queue (the Anthropic call can take a while per PDF).
 *
 * Cost control: only tenants with a gap are loaded, each contract is read at most once
 * per run, and a contract's terms are cached by document id + size + last change, so
 * clicking "Fill from contracts" again does not pay to re-read the same PDF.
 */
class FillTenantsFromContracts implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const RUNNING_KEY = 'tenants.fill.running';

    public const RESULT_KEY = 'tenants.fill.last';

    /** Paid API calls: no automatic retries; errors are reported on the Tenants page. */
    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function handle(AgreementExtractor $extractor): void
    {
        $filled = 0;
        $errors = [];

        try {
            if (! $extractor->isConfigured()) {
                $errors[] = 'No Anthropic API key configured.';

                return;
            }

            $needing = Tenant::query()
                ->where(fn ($q) => $q->whereNull('email')->orWhere('email', '')
                    ->orWhereNull('phone')->orWhere('phone', '')
                    ->orWhereNull('id_number')->orWhere('id_number', ''))
                ->whereHas('rentals')
                ->with('rentals:id,tenant_id,asset_id')
                ->get();

            $termsByDoc = [];
            foreach ($needing as $tenant) {
                $doc = AssetDocument::query()
                    ->whereIn('asset_id', $tenant->rentals->pluck('asset_id')->unique()->all())
                    ->where('doc_type', 'Contract')
                    ->latest()
                    ->first();
                if (! $doc) {
                    continue;
                }

                if (! array_key_exists($doc->id, $termsByDoc)) {
                    $termsByDoc[$doc->id] = $this->terms($extractor, $doc, $errors, $tenant->name);
                }
                $terms = $termsByDoc[$doc->id];
                if ($terms === null) {
                    continue;
                }

                $changes = array_filter([
                    'email' => $tenant->email ?: ($terms['counterparty_email'] ?? null),
                    'phone' => $tenant->phone ?: ($terms['counterparty_phone'] ?? null),
                    'id_number' => $tenant->id_number ?: ($terms['counterparty_id_number'] ?? null),
                ]);
                if ($changes && array_diff_assoc($changes, $tenant->only(array_keys($changes)))) {
                    $old = $tenant->toArray();
                    $tenant->fill($changes)->save();
                    Audit::log('tenant.filled_from_contract', $tenant, $old, $tenant->fresh()->toArray());
                    $filled++;
                }
            }
        } finally {
            Cache::put(self::RESULT_KEY, [
                'finished_at' => now()->toIso8601String(),
                'filled' => $filled,
                'errors' => $errors,
            ], now()->addDays(7));
            Cache::forget(self::RUNNING_KEY);
        }
    }

    public function failed(?\Throwable $e): void
    {
        Cache::forget(self::RUNNING_KEY);
        Cache::put(self::RESULT_KEY, [
            'finished_at' => now()->toIso8601String(),
            'filled' => 0,
            'errors' => ['The background job stopped: '.($e?->getMessage() ?? 'unknown error')],
        ], now()->addDays(7));
    }

    /**
     * @param  array<int, string>  $errors
     * @return array<string, mixed>|null
     */
    private function terms(AgreementExtractor $extractor, AssetDocument $doc, array &$errors, string $tenantName): ?array
    {
        $disk = Storage::disk($doc->disk ?: 'local');
        if (! $disk->exists($doc->path)) {
            return null;
        }

        $key = 'contract-terms:'.$doc->id.':'.$doc->size_bytes.':'.optional($doc->updated_at)->timestamp;
        if (is_array($cached = Cache::get($key))) {
            return $cached;
        }

        try {
            $terms = $extractor->extract($disk->path($doc->path), (string) $doc->mime_type);
        } catch (DeedExtractionException $e) {
            $errors[] = $tenantName.': '.$e->getMessage();

            return null;
        }

        Cache::put($key, $terms, now()->addDays(90));

        return $terms;
    }
}
