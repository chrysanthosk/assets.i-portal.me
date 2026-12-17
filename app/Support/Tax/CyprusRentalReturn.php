<?php

namespace App\Support\Tax;

use App\Models\Asset;
use App\Models\AssetExpense;
use App\Models\AssetRental;
use App\Models\RentalPayment;
use App\Support\Fx;

/**
 * Prepares section Γ ("Rents / income from immovable property") of the Cyprus
 * personal income tax return (TAXISnet, form T.D.1) from the portal's data.
 *
 * Only properties in Cyprus are included; the others are listed as excluded. One row
 * per agreement with rent in the year (extra tenants on the same property get a cost
 * of €1 and no allowance, as the form asks). Amounts are the owner's share, in EUR.
 * It prepares figures for checking; it is not tax advice.
 */
class CyprusRentalReturn
{
    /** Column 2 codes, in the order the form lists them, with the capital allowance rate. */
    public const CODES = [
        1 => ['label' => 'Office (ΓΡΑΦΕΙΟ)', 'rate' => 3],
        2 => ['label' => 'Shop (ΚΑΤΑΣΤΗΜΑ)', 'rate' => 3],
        3 => ['label' => 'Apartment (ΔΙΑΜΕΡΙΣΜΑ)', 'rate' => 3],
        4 => ['label' => 'House (ΣΠΙΤΙ)', 'rate' => 3],
        5 => ['label' => 'Warehouse (ΑΠΟΘΗΚΗ)', 'rate' => 4],
        6 => ['label' => 'Land (ΓΗ)', 'rate' => 0],
        7 => ['label' => 'Parking (ΧΩΡΟΣ ΣΤΑΘΜΕΥΣΗΣ)', 'rate' => 0],
        8 => ['label' => 'Factory / hotel (ΕΡΓΟΣΤΑΣΙΟ/ΞΕΝΟΔΟΧΕΙΟ)', 'rate' => 4],
        9 => ['label' => 'Other building (ΑΛΛΟ ΥΠΟΣΤΑΤΙΚΟ)', 'rate' => 0],
        10 => ['label' => 'Building with 10% allowance (ΑΠΟΣΒΕΣΗ 10%)', 'rate' => 10],
        11 => ['label' => 'Requisitioned (ΥΠΟ ΕΠΙΤΑΞΗ)', 'rate' => 0],
    ];

    public const BASIS_DUE = 'due';

    public const BASIS_RECEIVED = 'received';

    /** GHS (ΓεΣΥ) contribution on rents: 2.65% of the gross rent. */
    public const GHS_RATE = 0.0265;

    public static function isCyprus(?string $country): bool
    {
        $c = mb_strtolower(trim((string) $country));

        return in_array($c, ['cyprus', 'cy', 'κύπρος', 'kypros', 'republic of cyprus'], true);
    }

    /** Column 2 default from the property type when the owner has not set it. */
    public static function guessCode(Asset $asset): int
    {
        if ($asset->tax_property_code && isset(self::CODES[$asset->tax_property_code])) {
            return $asset->tax_property_code;
        }
        $type = mb_strtolower(($asset->assetType->name ?? '').' '.($asset->type ?? ''));

        return match (true) {
            str_contains($type, 'apartment') || str_contains($type, 'flat') || str_contains($type, 'studio') => 3,
            str_contains($type, 'house') || str_contains($type, 'villa') || str_contains($type, 'maisonette') => 4,
            str_contains($type, 'office') => 1,
            str_contains($type, 'shop') || str_contains($type, 'retail') => 2,
            str_contains($type, 'warehouse') || str_contains($type, 'storage') => 5,
            str_contains($type, 'land') || str_contains($type, 'plot') || str_contains($type, 'field') => 6,
            str_contains($type, 'parking') || str_contains($type, 'garage') => 7,
            str_contains($type, 'hotel') || str_contains($type, 'factory') => 8,
            default => 9,
        };
    }

    /**
     * @return array{year:int, basis:string, rows:array<int,array<string,mixed>>, totals:array<string,float>,
     *               excluded:array<int,array{asset:string,country:string,reason:string}>, ghs:float, base:string}
     */
    public static function build(int $year, string $basis = self::BASIS_DUE): array
    {
        $basis = $basis === self::BASIS_RECEIVED ? self::BASIS_RECEIVED : self::BASIS_DUE;
        $from = "{$year}-01-01";
        $to = ($year + 1).'-01-01';
        $inYear = fn ($q, string $col) => $q->where($col, '>=', $from)->where($col, '<', $to);

        $payments = RentalPayment::query()
            ->when($basis === self::BASIS_DUE,
                fn ($q) => $inYear($q, 'due_date')->where('status', '!=', RentalPayment::STATUS_NOT_RECEIVED),
                fn ($q) => $inYear($q, 'paid_date')->where('status', RentalPayment::STATUS_PAID))
            ->whereNotNull('asset_rental_id')
            ->toBase()
            ->get(['asset_rental_id', 'amount', 'currency']);

        $rentByAgreement = [];
        foreach ($payments as $p) {
            $rentByAgreement[$p->asset_rental_id] = ($rentByAgreement[$p->asset_rental_id] ?? 0.0) + Fx::toBase((float) $p->amount, $p->currency);
        }

        $interestByAsset = [];
        foreach ($inYear(AssetExpense::query(), 'spent_on')->where('category', 'Loan interest')
            ->toBase()->get(['asset_id', 'amount', 'currency']) as $e) {
            $interestByAsset[$e->asset_id] = ($interestByAsset[$e->asset_id] ?? 0.0) + Fx::toBase((float) $e->amount, $e->currency);
        }

        $rentals = AssetRental::query()
            ->whereIn('id', array_keys($rentByAgreement))
            ->with(['asset.assetType', 'asset.ownerEntity', 'tenant'])
            ->orderBy('asset_id')->orderBy('agreement_start_date')
            ->get();

        $rows = [];
        $excluded = [];
        $seenAsset = [];
        foreach ($rentals as $rental) {
            $asset = $rental->asset;
            if (! $asset) {
                continue;
            }
            if (! self::isCyprus($asset->country)) {
                $excluded[$asset->id] ??= [
                    'asset' => $asset->name,
                    'country' => (string) $asset->country,
                    'reason' => trim((string) $asset->country) === '' ? 'No country set: set it to Cyprus if it is in Cyprus.' : 'Not in Cyprus.',
                ];

                continue;
            }

            $share = ((float) ($asset->ownership_percentage ?? 100)) / 100;
            $first = ! isset($seenAsset[$asset->id]);
            $seenAsset[$asset->id] = true;
            $code = self::guessCode($asset);
            $warnings = [];

            $fullCost = $asset->building_cost !== null ? (float) $asset->building_cost : (float) ($asset->purchase_price ?? 0);
            if ($first && $asset->building_cost === null) {
                $warnings[] = 'Cost is the purchase price: enter the building cost without the land on the property.';
            }
            if ($first && Fx::base() !== 'EUR') {
                $warnings[] = 'Base currency is '.Fx::base().', not EUR.';
            }
            $cost = $first ? round(Fx::toBase($fullCost, $asset->currency) * $share, 2) : 1.0;   // form: €1 for extra tenants

            $allowance = 0.0;
            $rate = self::CODES[$code]['rate'];
            $acquired = $asset->purchase_date ?? $asset->title_deed_date;
            if ($first && $rate > 0 && $cost > 0) {
                $startYear = $acquired ? (int) $acquired->format('Y') : $year;
                $claimedBefore = max(0, $year - $startYear) * $rate;   // percentage points used in earlier years
                $allowance = round($cost * max(0, min($rate, 100 - $claimedBefore)) / 100, 2);
                if ($claimedBefore + $rate > 100) {
                    $warnings[] = 'Allowance capped: the building is (almost) fully written off.';
                }
            }

            if ($first && ! $asset->construction_completed_on) {
                $warnings[] = 'Construction completion date missing (column 3).';
            }
            if ($first && ! $asset->tax_property_code) {
                $warnings[] = 'Property code guessed from the type: confirm it on the property.';
            }
            if ($asset->ownerEntity && ! $asset->ownerEntity->is_personal) {
                $warnings[] = 'Owned through '.$asset->ownerEntity->name.': check it belongs on your personal return'
                    .' (if this owner is you, tick "This is me" in Settings > Owner entities).';
            }

            $gross = round(($rentByAgreement[$rental->id] ?? 0.0) * $share, 2);
            $interest = $first ? round(($interestByAsset[$asset->id] ?? 0.0) * $share, 2) : 0.0;
            $tenantName = $rental->tenant->name ?? $rental->tenant_name;
            $tenantId = $rental->tenant->id_number ?? null;
            if (! $tenantId) {
                $warnings[] = 'Tenant ID / TIN missing (column 6).';
            }

            $rows[] = [
                'asset_id' => $asset->id,
                'asset' => $asset->name,
                'c1_title' => (string) ($asset->title_deed_number ?? ''),
                'c2_code' => $code,
                'c2_label' => self::CODES[$code]['label'],
                'c3_completed' => $first ? $asset->construction_completed_on?->format('d/m/Y') : null,
                'c4_acquired' => $first ? $acquired?->format('d/m/Y') : null,
                'c5_cost' => $cost,
                'c5_area' => $first && $asset->size_sqm !== null ? (float) $asset->size_sqm : null,
                'c6_tenant_id' => (string) ($tenantId ?? ''),
                'c7_tenant' => (string) ($tenantName ?? ''),
                'c8_share' => (float) ($asset->ownership_percentage ?? 100),
                'c9_owned' => 'ΝΑΙ',
                'c10_gross' => $gross,
                'c11_abroad' => null,
                'c12_allowance' => $allowance,
                'c13_interest' => $interest,
                'warnings' => $warnings,
            ];
        }

        $totals = [
            'c10_gross' => round(array_sum(array_column($rows, 'c10_gross')), 2),
            'c12_allowance' => round(array_sum(array_column($rows, 'c12_allowance')), 2),
            'c13_interest' => round(array_sum(array_column($rows, 'c13_interest')), 2),
        ];

        return [
            'year' => $year,
            'basis' => $basis,
            'rows' => $rows,
            'totals' => $totals,
            'excluded' => array_values($excluded),
            'ghs' => round($totals['c10_gross'] * self::GHS_RATE, 2),
            'base' => Fx::base(),
        ];
    }
}
