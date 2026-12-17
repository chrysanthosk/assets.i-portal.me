<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\RentalPayment;
use App\Support\Fx;
use App\Support\PortfolioYield;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    /** Rent counted in the month it was received (cash) or in the month it was due. */
    public const BASIS_RECEIVED = 'received';

    public const BASIS_DUE = 'due';

    public function index(Request $request)
    {
        $year = $request->integer('year') ?: (int) now()->year;
        $basis = self::basis($request);
        $report = $this->buildReport($year, $basis);

        $years = RentalPayment::query()->selectRaw('MIN(due_date) as first')->value('first');
        $firstYear = $years ? (int) substr((string) $years, 0, 4) : (int) now()->year;

        return view('reports.index', array_merge($report, [
            'year' => $year,
            'basis' => $basis,
            'years' => range(max($firstYear, (int) now()->year - 10), (int) now()->year + 1),
            'base' => Fx::base(),
            'multiCurrency' => $this->usesMultipleCurrencies(),
            'yield' => PortfolioYield::build($report['rows']),
        ]));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $year = $request->integer('year') ?: (int) now()->year;
        $basis = self::basis($request);
        $report = $this->buildReport($year, $basis);
        $base = Fx::base();

        $filename = "pnl-{$year}-{$base}".($basis === self::BASIS_DUE ? '-by-due-month' : '').'.csv';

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

    /** Whether any money in the system is in a currency other than the base. */
    private function usesMultipleCurrencies(): bool
    {
        $base = Fx::base();

        return RentalPayment::query()->where('currency', '!=', $base)->exists()
            || AssetExpense::query()->where('currency', '!=', $base)->exists();
    }

    /**
     * Per-asset realized income (paid payments) minus expenses for the year,
     * all converted to the base currency.
     *
     * @return array{rows: array<int, array{asset:string,income:float,expenses:float,net:float}>, totals: array{income:float,expenses:float,net:float}, unknownCurrencies: array<int,string>}
     */
    private static function basis(Request $request): string
    {
        return $request->query('basis') === self::BASIS_DUE ? self::BASIS_DUE : self::BASIS_RECEIVED;
    }

    private function buildReport(int $year, string $basis = self::BASIS_RECEIVED): array
    {
        // Date ranges instead of whereYear(): they can use the (status, paid_date),
        // spent_on and due_date indexes.
        // Half-open [1 Jan, next 1 Jan): also right when a driver stores dates as
        // "Y-m-d 00:00:00" (SQLite), where "<= Y-12-31" would drop 31 December.
        $inYear = fn ($q, string $column) => $q->where($column, '>=', "{$year}-01-01")->where($column, '<', ($year + 1).'-01-01');

        $rows = [];
        foreach (Asset::query()->orderBy('name')->pluck('name', 'id') as $id => $name) {
            $rows[$id] = ['asset_id' => $id, 'asset' => $name, 'income' => 0.0, 'expenses' => 0.0, 'net' => 0.0];
        }
        $bucket = function (int $assetId) use (&$rows) {
            if (! isset($rows[$assetId])) {
                $rows[$assetId] = ['asset_id' => $assetId, 'asset' => 'Deleted property #'.$assetId, 'income' => 0.0, 'expenses' => 0.0, 'net' => 0.0];
            }

            return $assetId;
        };
        $months = array_fill(1, 12, ['income' => 0.0, 'expenses' => 0.0]);

        // One pass over the year's paid payments feeds both the per-property and the
        // per-month figures (Fx::toBase is linear, so converting rows = converting sums).
        // Received: placed by paid_date. Due: the same paid rent, placed by the month it
        // was due, so months with no rent recorded stand out.
        $dateColumn = $basis === self::BASIS_DUE ? 'due_date' : 'paid_date';
        $paid = RentalPayment::query()
            ->where('status', 'paid')
            ->tap(fn ($q) => $inYear($q, $dateColumn))
            ->toBase()
            ->get(['asset_id', $dateColumn.' as on_date', 'currency', 'amount']);
        foreach ($paid as $r) {
            $value = Fx::toBase((float) $r->amount, $r->currency);
            $rows[$bucket((int) $r->asset_id)]['income'] += $value;
            $months[(int) substr((string) $r->on_date, 5, 2)]['income'] += $value;
        }

        $spent = AssetExpense::query()
            ->tap(fn ($q) => $inYear($q, 'spent_on'))
            ->toBase()
            ->get(['asset_id', 'spent_on', 'currency', 'amount']);
        foreach ($spent as $r) {
            $value = Fx::toBase((float) $r->amount, $r->currency);
            $rows[$bucket((int) $r->asset_id)]['expenses'] += $value;
            $months[(int) substr((string) $r->spent_on, 5, 2)]['expenses'] += $value;
        }

        // Rent collection: what was due this year vs what actually came in (one query)
        $expected = 0.0;
        $collected = 0.0;
        foreach (RentalPayment::query()->tap(fn ($q) => $inYear($q, 'due_date'))
            ->selectRaw('status, currency, SUM(amount) as total')
            ->groupBy('status', 'currency')->toBase()->get() as $r) {
            $value = Fx::toBase((float) $r->total, $r->currency);
            $expected += $value;
            if ($r->status === 'paid') {
                $collected += $value;
            }
        }

        $totals = ['income' => 0.0, 'expenses' => 0.0, 'net' => 0.0];
        foreach ($rows as &$row) {
            $row['net'] = $row['income'] - $row['expenses'];
            $totals['income'] += $row['income'];
            $totals['expenses'] += $row['expenses'];
            $totals['net'] += $row['net'];
        }
        unset($row);

        return [
            'rows' => array_values($rows),
            'totals' => $totals,
            'months' => $months,
            'collection' => [
                'expected' => $expected,
                'collected' => $collected,
                'rate' => $expected > 0 ? round($collected / $expected * 100) : null,
            ],
            'unknownCurrencies' => Fx::unknownCurrencies(),
        ];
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
