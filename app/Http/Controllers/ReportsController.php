<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\RentalPayment;
use App\Support\Fx;
use App\Support\PortfolioYield;
use App\Support\ProfitAndLoss;
use Illuminate\Http\Request;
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
            fputcsv($out, ['Asset', "Income ({$base})", "Expenses ({$base})", "Net ({$base})"]);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    self::csvText($row['asset']),
                    number_format($row['income'], 2, '.', ''),
                    number_format($row['expenses'], 2, '.', ''),
                    number_format($row['net'], 2, '.', ''),
                ]);
            }

            fputcsv($out, [
                'TOTAL',
                number_format($report['totals']['income'], 2, '.', ''),
                number_format($report['totals']['expenses'], 2, '.', ''),
                number_format($report['totals']['net'], 2, '.', ''),
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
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
            fputcsv($out, ['Property', 'Date', 'Type', 'Description', 'Who', 'Currency', 'Amount', "Amount ({$base})"]);
            foreach ($rent as $p) {
                fputcsv($out, [self::csvText($property->name), $p->paid_date?->toDateString() ?? $p->due_date?->toDateString(), 'Rent',
                    self::csvText($p->periodLabel()), self::csvText($p->tenantName()), $p->currency, $n((float) $p->amount),
                    $n(Fx::toBase((float) $p->amount, $p->currency))]);
            }
            foreach ($expenses as $e) {
                fputcsv($out, [self::csvText($property->name), $e->spent_on->toDateString(), 'Expense',
                    self::csvText(implode(': ', array_filter([$e->category, $e->description]))), self::csvText($e->vendor), $e->currency,
                    $n(-(float) $e->amount), $n(-Fx::toBase((float) $e->amount, $e->currency))]);
            }
            fputcsv($out, ['NET', '', '', '', '', '', '', $n($totals['net'])]);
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

    /**
     * A property name opening with = + - @ (or tab/CR) would run as a formula when the
     * CSV is opened in Excel or Sheets; a leading apostrophe keeps it plain text.
     */
    private static function csvText(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
