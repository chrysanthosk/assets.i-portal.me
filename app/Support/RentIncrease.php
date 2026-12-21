<?php

namespace App\Support;

use App\Models\AssetRental;
use App\Models\RentalPayment;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Applies a contractual rent increase once its date has come: the agreement gets the
 * new amount, and payments already generated for the new rent are re-priced. Earlier
 * payments, and any that were confirmed, reported or read from a statement, keep theirs.
 */
class RentIncrease
{
    /** The increase waiting to be applied: its date has come and it was not applied yet. */
    public static function due(AssetRental $r): ?CarbonInterface
    {
        $today = now()->startOfDay();
        if (! $r->is_active || (float) $r->amount <= 0) {
            return null;
        }
        $date = AgreementReminders::nextIncrease($r, $today->copy()->subDays(AgreementReminders::DAYS_BEHIND));
        if (! $date || $date->gt($today)) {
            return null;
        }

        return $r->agreement_end_date && ! $r->renews_automatically && $date->gt($r->agreement_end_date) ? null : $date;
    }

    /** The amount after the contract's percentage (monthly rent, or the year's total for instalments). */
    public static function proposed(AssetRental $r): float
    {
        return round((float) $r->amount * (1 + (float) $r->rent_increase_pct / 100), 2);
    }

    /**
     * @return array{date: CarbonInterface, repriced: int}|null null when no increase is waiting
     */
    public static function apply(AssetRental $rental, float $newAmount): ?array
    {
        return DB::transaction(function () use ($rental, $newAmount) {
            // Locked and re-checked: a double click must not raise the rent twice
            $r = AssetRental::query()->lockForUpdate()->findOrFail($rental->id);
            $date = self::due($r);
            if (! $date) {
                return null;
            }

            $old = $r->toArray();
            $oldAmount = (float) $r->amount;
            $oldList = $r->installmentList();
            $new = ['amount' => $newAmount, 'rent_increased_on' => $date->toDateString()];
            if ($r->isInstallments()) {
                $factor = $newAmount / $oldAmount;
                $new['installments'] = array_map(fn ($i) => ['amount' => round($i['amount'] * $factor, 2)] + $i, $oldList);
                $new['amount'] = array_sum(array_column($new['installments'], 'amount'));
            }
            $r->update($new);
            Audit::log('asset_rental.rent_increased', $r, $old, $r->fresh()->toArray());

            // Reminded payments are included, unlike in RentSchedule::reconcile(): the first
            // month is generated and emailed on the morning of the increase itself.
            $repriced = 0;
            $payments = RentalPayment::query()->where('asset_rental_id', $r->id)
                ->where('status', RentalPayment::STATUS_PENDING)
                ->whereNotNull('period')->whereNull('statement')->get();
            foreach ($payments as $p) {
                // Paid in arrears, the rent due on the day of the increase is for the month before
                $from = $r->paid_in_arrears ? Carbon::createFromFormat('!Y-m', substr($p->period, 0, 7)) : $p->due_date;
                if ($from->lt($date)) {
                    continue;
                }
                $was = $oldAmount;
                $becomes = $newAmount;
                if ($r->isInstallments()) {
                    $n = (int) substr($p->period, 8) - 1;
                    $was = $oldList[$n]['amount'] ?? null;
                    $becomes = $new['installments'][$n]['amount'] ?? null;
                }
                if ($becomes === null || abs((float) $p->amount - $was) >= 0.005) {
                    continue;   // corrected by hand
                }
                $before = $p->toArray();
                $p->update(['amount' => $becomes]);
                Audit::log('rental_payment.updated', $p, $before, $p->fresh()->toArray());
                $repriced++;
            }

            return ['date' => $date, 'repriced' => $repriced];
        });
    }
}
