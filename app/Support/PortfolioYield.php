<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\AssetRental;

/**
 * Gross and net yield per property, in the base currency:
 *  - contracted rent per year (active agreements today, instalments as their annual total)
 *    against the purchase price and against the latest government valuation on the deed;
 *  - the report year's net (rent received minus expenses) against the purchase price.
 * Shown under Reports. Figures are the whole property: ownership share is not applied.
 */
class PortfolioYield
{
    /**
     * @param  array<int, array{asset_id?: int, income: float, expenses: float, net: float}>  $reportRows  ReportsController rows
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float|null>}
     */
    public static function build(array $reportRows, int|array|null $assets = null): array
    {
        $byAsset = collect($reportRows)->filter(fn ($r) => isset($r['asset_id']))->keyBy('asset_id');

        $contracted = AssetRental::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('agreement_end_date')->orWhereDate('agreement_end_date', '>=', now()->toDateString()))
            ->whereDate('agreement_start_date', '<=', now()->toDateString())
            ->get()
            ->groupBy('asset_id')
            ->map(fn ($rs) => $rs->sum(fn (AssetRental $r) => Fx::toBase($r->monthlyEquivalent() * 12, $r->currency ?: Fx::base())));

        $rows = [];
        $sum = ['price' => 0.0, 'valuation' => 0.0, 'contracted' => 0.0, 'contracted_valued' => 0.0, 'net' => 0.0];
        foreach (Asset::query()->when($assets !== null, fn ($q) => $q->whereKey((array) $assets))->orderBy('name')->get() as $a) {
            $price = (float) $a->purchase_price > 0 ? Fx::toBase((float) $a->purchase_price, $a->currency ?: Fx::base()) : null;
            [$valuation, $valuedOn] = self::latestValuation($a);
            $rent = (float) ($contracted[$a->id] ?? 0);
            $net = (float) ($byAsset[$a->id]['net'] ?? 0);

            if ($price === null && $rent == 0.0 && $net == 0.0) {
                continue;
            }

            $rows[] = [
                'asset' => $a->name,
                'price' => $price,
                'valuation' => $valuation,
                'valued_on' => $valuedOn,
                'contracted' => $rent,
                'gross_on_price' => self::pct($rent, $price),
                'gross_on_valuation' => self::pct($rent, $valuation),
                'net' => $net,
                'net_on_price' => self::pct($net, $price),
            ];

            if ($price) {
                $sum['price'] += $price;
                $sum['contracted'] += $rent;
                $sum['net'] += $net;
            }
            if ($valuation) {
                $sum['valuation'] += $valuation;
                $sum['contracted_valued'] += $rent;
            }
        }

        return [
            'rows' => $rows,
            'totals' => [
                'price' => $sum['price'],
                'contracted' => $sum['contracted'],
                'gross_on_price' => self::pct($sum['contracted'], $sum['price']),
                'gross_on_valuation' => self::pct($sum['contracted_valued'], $sum['valuation']),
                'net' => $sum['net'],
                'net_on_price' => self::pct($sum['net'], $sum['price']),
            ],
        ];
    }

    /**
     * Latest general valuation read from the title deed (Cyprus deeds carry 2013 / 2018 / 2021 values).
     *
     * @return array{0: ?float, 1: ?string}
     */
    public static function latestValuation(Asset $a): array
    {
        $latest = collect($a->title_deed_data['valuations'] ?? [])
            ->filter(fn ($v) => is_array($v) && (float) ($v['amount'] ?? 0) > 0)
            ->sortBy(fn ($v) => (string) ($v['date'] ?? ''))
            ->last();

        if (! $latest) {
            return [null, null];
        }

        return [Fx::toBase((float) $latest['amount'], strtoupper((string) ($latest['currency'] ?? '')) ?: ($a->currency ?: Fx::base())),
            isset($latest['date']) ? substr((string) $latest['date'], 0, 4) : null];
    }

    private static function pct(float $amount, ?float $of): ?float
    {
        return $of && $of > 0 ? round($amount / $of * 100, 2) : null;
    }
}
