<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\RentalPayment;
use Illuminate\Database\Eloquent\Collection;

/** The profit & loss figures under Reports, for the portfolio or one property. */
class ProfitAndLoss
{
    /** Rent counted in the month it was received (cash) or in the month it was due. */
    public const BASIS_RECEIVED = 'received';

    public const BASIS_DUE = 'due';

    /**
     * Per-asset realized income (paid payments) minus expenses for the year,
     * all converted to the base currency. Limited to a property id, or a
     * list of them, when $assets is given (an empty list is none, null is all).
     *
     * @return array{rows: array<int, array{asset:string,income:float,expenses:float,net:float}>, totals: array{income:float,expenses:float,net:float}, unknownCurrencies: array<int,string>}
     */
    public static function build(int $year, string $basis = self::BASIS_RECEIVED, int|array|null $assets = null): array
    {
        $inYear = fn ($q, string $column) => self::inYear($q, $column, $year, $assets);

        $rows = [];
        foreach (Asset::query()->when($assets !== null, fn ($q) => $q->whereKey((array) $assets))->orderBy('name')->pluck('name', 'id') as $id => $name) {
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
        $dateColumn = self::dateColumn($basis);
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
     * The payments that make up the income figure, in date order.
     *
     * @return Collection<int, RentalPayment>
     */
    public static function rentLines(int $year, string $basis = self::BASIS_RECEIVED, int|array|null $assets = null): Collection
    {
        $column = self::dateColumn($basis);

        return RentalPayment::query()->with(['asset', 'rental.tenant'])->where('status', RentalPayment::STATUS_PAID)
            ->tap(fn ($q) => self::inYear($q, $column, $year, $assets))->orderBy($column)->orderBy('id')->get();
    }

    /**
     * The expenses that make up the expenses figure, in date order.
     *
     * @return Collection<int, AssetExpense>
     */
    public static function expenseLines(int $year, int|array|null $assets = null): Collection
    {
        return AssetExpense::query()->with(['asset', 'document'])
            ->tap(fn ($q) => self::inYear($q, 'spent_on', $year, $assets))->orderBy('spent_on')->orderBy('id')->get();
    }

    private static function dateColumn(string $basis): string
    {
        return $basis === self::BASIS_DUE ? 'due_date' : 'paid_date';
    }

    /**
     * Date ranges instead of whereYear(): they can use the (status, paid_date), spent_on
     * and due_date indexes. Half-open [1 Jan, next 1 Jan): also right when a driver stores
     * dates as "Y-m-d 00:00:00" (SQLite), where "<= Y-12-31" would drop 31 December.
     */
    private static function inYear($query, string $column, int $year, int|array|null $assets)
    {
        return $query->where($column, '>=', "{$year}-01-01")->where($column, '<', ($year + 1).'-01-01')
            ->when($assets !== null, fn ($q) => $q->whereIn('asset_id', (array) $assets));
    }
}
