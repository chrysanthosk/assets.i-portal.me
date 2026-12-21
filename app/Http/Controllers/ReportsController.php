<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\RentalPayment;
use App\Support\Audit;
use App\Support\Countries;
use App\Support\Csv;
use App\Support\Fx;
use App\Support\PortfolioYield;
use App\Support\ProfitAndLoss;
use App\Support\YearEndPack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function index(Request $request)
    {
        $year = $request->integer('year') ?: (int) now()->year;
        $basis = self::basis($request);
        $property = self::property($request);
        $report = ProfitAndLoss::build($year, $basis, $property?->id);

        $years = RentalPayment::query()->selectRaw('MIN(due_date) as first')->value('first');
        $firstYear = $years ? (int) substr((string) $years, 0, 4) : (int) now()->year;

        return view('reports.index', array_merge($report, [
            'year' => $year,
            'basis' => $basis,
            'years' => range(max($firstYear, (int) now()->year - 10), (int) now()->year + 1),
            'base' => Fx::base(),
            'multiCurrency' => $this->usesMultipleCurrencies(),
            'yield' => PortfolioYield::build($report['rows'], $property?->id),
            'property' => $property,
            'countries' => $countries = array_map('count', Countries::properties()),
            'defaultCountries' => Countries::default(array_keys($countries)),
            'properties' => Asset::query()->orderBy('name')->pluck('name', 'id'),
            'rentLines' => $property ? ProfitAndLoss::rentLines($year, $basis, $property->id) : null,
            'expenseLines' => $property ? ProfitAndLoss::expenseLines($year, $property->id) : null,
        ]));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $year = $request->integer('year') ?: (int) now()->year;
        $basis = self::basis($request);
        if ($property = self::property($request)) {
            return $this->exportProperty($property, $year, $basis);
        }
        $report = ProfitAndLoss::build($year, $basis);
        $base = Fx::base();

        $filename = "pnl-{$year}-{$base}".($basis === ProfitAndLoss::BASIS_DUE ? '-by-due-month' : '').'.csv';

        return response()->streamDownload(function () use ($report, $base) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Asset', "Income ({$base})", "Expenses ({$base})", "Net ({$base})"], escape: '');

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    Csv::text($row['asset']),
                    number_format($row['income'], 2, '.', ''),
                    number_format($row['expenses'], 2, '.', ''),
                    number_format($row['net'], 2, '.', ''),
                ], escape: '');
            }

            fputcsv($out, [
                'TOTAL',
                number_format($report['totals']['income'], 2, '.', ''),
                number_format($report['totals']['expenses'], 2, '.', ''),
                number_format($report['totals']['net'], 2, '.', ''),
            ], escape: '');

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** Year-end pack for the accountant: PDF summary, CSV files and receipts in one ZIP. */
    public function yearEndPack(Request $request): BinaryFileResponse|RedirectResponse
    {
        $year = $request->integer('year') ?: (int) now()->year;
        $property = self::property($request);
        $countries = null;
        if (! $property) {
            $available = array_keys(Countries::properties());
            // The form sends pick=1, so nothing ticked is told apart from a plain link
            $countries = $request->boolean('pick') || $request->has('countries')
                ? array_values(array_intersect($available, (array) $request->query('countries', [])))
                : Countries::default($available);
            if ($available && ! $countries) {
                return redirect()->route('reports.index', ['year' => $year, 'basis' => self::basis($request)])
                    ->with('error', 'Tick at least one country for the year-end pack.');
            }
        }
        // Receipts are property documents, so they need the same permission as downloading one
        $path = YearEndPack::build($year, self::basis($request), $property, $request->user()->can('manage_assets'), $countries);
        Audit::log('report.year_end_pack', $property, null, ['year' => $year, 'countries' => $countries]);
        $suffix = $property ? "-property-{$property->id}" : rtrim('-'.Str::slug(implode(' ', $countries)), '-');

        return response()->download($path, "year-end-{$year}{$suffix}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** One property's CSV: every rent payment and expense behind its figures. */
    private function exportProperty(Asset $property, int $year, string $basis): StreamedResponse
    {
        $base = Fx::base();
        $rent = ProfitAndLoss::rentLines($year, $basis, $property->id);
        $expenses = ProfitAndLoss::expenseLines($year, $property->id);
        $totals = ProfitAndLoss::build($year, $basis, $property->id)['totals'];
        $filename = "pnl-{$year}-property-{$property->id}-{$base}".($basis === ProfitAndLoss::BASIS_DUE ? '-by-due-month' : '').'.csv';

        return response()->streamDownload(function () use ($property, $rent, $expenses, $totals, $base) {
            $n = fn (float $v) => number_format($v, 2, '.', '');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Property', 'Date', 'Type', 'Description', 'Who', 'Currency', 'Amount', "Amount ({$base})"], escape: '');
            foreach ($rent as $p) {
                fputcsv($out, [Csv::text($property->name), $p->paid_date?->toDateString() ?? $p->due_date?->toDateString(), 'Rent',
                    Csv::text($p->periodLabel()), Csv::text($p->tenantName()), $p->currency, $n((float) $p->amount),
                    $n(Fx::toBase((float) $p->amount, $p->currency))], escape: '');
            }
            foreach ($expenses as $e) {
                fputcsv($out, [Csv::text($property->name), $e->spent_on->toDateString(), 'Expense',
                    Csv::text(implode(': ', array_filter([$e->category, $e->description]))), Csv::text($e->vendor), $e->currency,
                    $n(-(float) $e->amount), $n(-Fx::toBase((float) $e->amount, $e->currency))], escape: '');
            }
            fputcsv($out, ['NET', '', '', '', '', '', '', $n($totals['net'])], escape: '');
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** The property the report is limited to; an unknown one is a 404, not the whole portfolio. */
    private static function property(Request $request): ?Asset
    {
        return $request->filled('property') ? Asset::query()->findOrFail($request->integer('property')) : null;
    }

    /** Whether any money in the system is in a currency other than the base. */
    private function usesMultipleCurrencies(): bool
    {
        $base = Fx::base();

        return RentalPayment::query()->where('currency', '!=', $base)->exists()
            || AssetExpense::query()->where('currency', '!=', $base)->exists();
    }

    private static function basis(Request $request): string
    {
        return $request->query('basis') === ProfitAndLoss::BASIS_DUE ? ProfitAndLoss::BASIS_DUE : ProfitAndLoss::BASIS_RECEIVED;
    }
}
