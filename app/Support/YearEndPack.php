<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\AssetRental;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * One ZIP per year for the accountant: a PDF summary, the figures as CSV files and the
 * receipts filed with the expenses. Same numbers as the Reports page (ProfitAndLoss).
 */
class YearEndPack
{
    /**
     * @param  array<int, string>|null  $countries  only properties there (Countries labels); null for all
     * @return string path of a temporary ZIP; the caller deletes it
     */
    public static function build(int $year, string $basis, ?Asset $property, bool $withReceipts, ?array $countries = null): string
    {
        $assets = $property?->id;
        if (! $property && $countries !== null) {
            $assets = array_merge(...array_values(array_intersect_key(Countries::properties(), array_flip($countries))));
        }
        $report = ProfitAndLoss::build($year, $basis, $assets);
        $rent = ProfitAndLoss::rentLines($year, $basis, $assets);
        $expenses = ProfitAndLoss::expenseLines($year, $assets);
        $asOf = min(now()->toDateString(), "{$year}-12-31");
        $deposits = self::depositsHeldOn($asOf, $assets);
        $receipts = self::receipts($expenses, $withReceipts);
        $base = Fx::base();

        $path = tempnam(sys_get_temp_dir(), 'pack');
        $zip = new ZipArchive;
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the year-end pack.');
        }

        $zip->addFromString("summary-{$year}.pdf", self::pdf([
            'year' => $year, 'basis' => $basis, 'property' => $property, 'countries' => $property ? null : $countries, 'base' => $base, 'report' => $report,
            'yield' => PortfolioYield::build($report['rows'], $assets),
            'deposits' => $deposits, 'depositsAsOf' => $asOf,
            'expensesByCategory' => $expenses->groupBy('category')
                ->map(fn ($rows) => $rows->sum(fn (AssetExpense $e) => Fx::toBase((float) $e->amount, $e->currency)))->sortDesc(),
            'missingReceipts' => $withReceipts ? $expenses->filter(fn (AssetExpense $e) => ! isset($receipts[$e->id]))->count() : null,
        ]));

        $zip->addFromString('profit-and-loss.csv', Csv::file([
            ['Property', "Income ({$base})", "Expenses ({$base})", "Net ({$base})"],
            ...array_map(fn ($r) => [Csv::text($r['asset']), Csv::number($r['income']), Csv::number($r['expenses']), Csv::number($r['net'])], $report['rows']),
            ['TOTAL', Csv::number($report['totals']['income']), Csv::number($report['totals']['expenses']), Csv::number($report['totals']['net'])],
        ]));
        $zip->addFromString('rent.csv', Csv::file([
            ['Property', 'Tenant', 'For', 'Due', 'Received', 'Currency', 'Amount', "Amount ({$base})"],
            ...$rent->map(fn ($p) => [Csv::text($p->asset?->name), Csv::text($p->tenantName()), Csv::text($p->periodLabel()),
                $p->due_date?->toDateString(), $p->paid_date?->toDateString(), $p->currency, Csv::number((float) $p->amount),
                Csv::number(Fx::toBase((float) $p->amount, $p->currency))])->all(),
        ]));
        $zip->addFromString('expenses.csv', Csv::file([
            ['Property', 'Date', 'Category', 'Vendor', 'Description', 'Currency', 'Amount', "Amount ({$base})", 'Receipt'],
            ...$expenses->map(fn (AssetExpense $e) => [Csv::text($e->asset?->name), $e->spent_on->toDateString(), Csv::text($e->category),
                Csv::text($e->vendor), Csv::text($e->description), $e->currency, Csv::number((float) $e->amount),
                Csv::number(Fx::toBase((float) $e->amount, $e->currency)), $receipts[$e->id]['name'] ?? ''])->all(),
        ]));
        $zip->addFromString('deposits.csv', Csv::file([
            ['Property', 'Tenant', 'Received', 'Currency', 'Held on '.$asOf],
            ...$deposits->map(fn (AssetRental $r) => [Csv::text($r->asset?->name), Csv::text($r->tenant_name),
                $r->deposit_received_on?->toDateString(), $r->currency, Csv::number((float) $r->deposit_amount)])->all(),
        ]));
        foreach (collect($receipts)->unique('name') as $receipt) {
            $zip->addFile($receipt['path'], $receipt['name']);
        }

        if (! $zip->close()) {
            throw new RuntimeException('Could not write the year-end pack.');
        }

        return $path;
    }

    /**
     * Deposits received by that day and not handed back until after it. One without a
     * received date counts from the start of the tenancy.
     *
     * @return Collection<int, AssetRental>
     */
    public static function depositsHeldOn(string $date, int|array|null $assets = null): Collection
    {
        return AssetRental::query()->with('asset')->where('deposit_amount', '>', 0)
            ->when($assets !== null, fn ($q) => $q->whereIn('asset_id', (array) $assets))->get()
            ->filter(fn (AssetRental $r) => ($r->deposit_received_on ?? $r->agreement_start_date)?->toDateString() <= $date
                && (! $r->deposit_returned_on || $r->deposit_returned_on->toDateString() > $date))
            ->sortBy(fn (AssetRental $r) => $r->asset?->name)->values();
    }

    /**
     * Stored receipts by expense id. Expenses read from the same bill share one file.
     *
     * @return array<int, array{path: string, name: string}>
     */
    private static function receipts(Collection $expenses, bool $include): array
    {
        $files = [];
        $byDocument = [];
        foreach ($include ? $expenses : [] as $e) {
            $doc = $e->document;
            if (! $doc?->path || ! Storage::disk($doc->disk ?: 'local')->exists($doc->path)) {
                continue;
            }
            $byDocument[$doc->id] ??= [
                'path' => Storage::disk($doc->disk ?: 'local')->path($doc->path),
                // Built from our own values: an uploaded file name never becomes a path in the ZIP
                'name' => 'receipts/'.$e->spent_on->toDateString().'-'.(Str::limit(Str::slug($e->vendor ?: $e->category), 40, '') ?: 'receipt')
                    .'-'.$e->id.'.'.(Str::lower(preg_replace('/[^A-Za-z0-9]/', '', pathinfo($doc->path, PATHINFO_EXTENSION))) ?: 'pdf'),
            ];
            $files[$e->id] = $byDocument[$doc->id];
        }

        return $files;
    }

    /** @param  array<string, mixed>  $data */
    private static function pdf(array $data): string
    {
        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');   // bundled, covers Greek
        $options->setIsRemoteEnabled(false);
        $options->setTempDir(sys_get_temp_dir());
        $options->setFontCache(sys_get_temp_dir());   // vendor/ is not writable in every install

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('reports.year_end_pdf', $data)->render(), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }
}
