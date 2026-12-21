<?php

namespace App\Support;

use App\Models\AssetRental;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What needs a decision on agreements soon: agreements ending or renewing (with
 * the notice deadline), rent increases falling due, and deposits to hand back
 * after a tenancy ended. Shown on the dashboard and in the weekly digest.
 */
class AgreementReminders
{
    public const DAYS_AHEAD = 90;

    /** Things that just passed stay listed this long, so a missed one is still seen. */
    public const DAYS_BEHIND = 30;

    /**
     * @return Collection<int, array{kind: string, date: CarbonInterface, rental: AssetRental, title: string, detail: ?string}>
     */
    public static function upcoming(?CarbonInterface $asOf = null, int $days = self::DAYS_AHEAD): Collection
    {
        $today = Carbon::instance($asOf ?? now())->startOfDay();
        $from = $today->copy()->subDays(self::DAYS_BEHIND);
        $until = $today->copy()->addDays($days);
        $inWindow = fn (?CarbonInterface $d) => $d && $d->betweenIncluded($from, $until);
        $items = collect();

        $rentals = AssetRental::query()->with('asset')
            ->where(fn ($q) => $q->where('is_active', true)
                ->orWhere(fn ($q) => $q->where('deposit_amount', '>', 0)->whereNull('deposit_returned_on')))
            ->get();

        foreach ($rentals as $r) {
            $end = $r->agreement_end_date;

            if ($r->is_active && $end) {
                $deadline = $r->notice_months ? $end->copy()->subMonthsNoOverflow($r->notice_months) : null;
                if ($inWindow($end) || $inWindow($deadline)) {
                    $noticeLine = $deadline ? ($deadline->lt($today) ? 'Notice deadline passed on ' : 'Give notice by ').$deadline->format('d/m/Y') : null;
                    if ($r->renews_automatically) {
                        $items->push(self::item('renews', $end->copy()->addDay(), $r,
                            'Renews automatically on '.$end->copy()->addDay()->format('d/m/Y'),
                            trim(($noticeLine ? $noticeLine.' to stop or change it. ' : '').'The end date then moves on a year by itself; if it will not renew, untick "Renews automatically" on the agreement.')));
                    } else {
                        $items->push(self::item('ends', $end, $r,
                            ($end->lt($today) ? 'Ended on ' : 'Ends on ').$end->format('d/m/Y'),
                            $end->lt($today) ? 'Still marked active: renew it or close it.' : trim('Renew it or find a new tenant.'.($noticeLine ? ' '.$noticeLine.'.' : ''))));
                    }
                }
            }

            if ($r->is_active && $end && $r->renewed_on && $r->renewed_on->betweenIncluded($from, $today)) {
                $items->push(self::item('renewed', $r->renewed_on, $r,
                    'Renewed to '.$end->format('d/m/Y'),
                    'Renewed automatically on '.$r->renewed_on->format('d/m/Y').'. If the tenant left, correct the end date on the agreement.'));
            }

            if ($r->is_active && ($next = self::nextIncrease($r, $from)) && $next->lte($until)
                && (! $end || $r->renews_automatically || $next->lte($end))) {
                $pct = (float) $r->rent_increase_pct;
                $amount = (float) $r->amount;
                $per = $r->isInstallments() ? ' a year' : ' a month';
                $items->push(self::item('increase', $next, $r,
                    'Rent increase of '.rtrim(rtrim(number_format($pct, 2), '0'), '.').'% from '.$next->format('d/m/Y'),
                    $r->currency.' '.number_format($amount, 2).' → '.number_format(round($amount * (1 + $pct / 100), 2), 2).$per.($next->lte($today) ? '. Apply it on the agreement.' : '. You can apply it on the agreement from that day.')));
            }

            // An agreement about to renew (before the morning run) has not ended
            $ended = $end && (! $r->is_active || ($end->lt($today) && ! $r->renews_automatically)) ? $end : null;
            if ((float) $r->deposit_amount > 0 && ! $r->deposit_returned_on && $ended && $ended->gte($today->copy()->subDays(180))) {
                $items->push(self::item('deposit', $ended, $r,
                    'Deposit to return: '.$r->currency.' '.number_format((float) $r->deposit_amount, 2),
                    'Tenancy ended '.$ended->format('d/m/Y').'. Enter the return date on the agreement once settled.'));
            }
        }

        return $items->sortBy(fn ($i) => $i['date']->timestamp)->values();
    }

    /** First increase date on or after $from that was not applied yet: start + n × every months (n ≥ 1). */
    public static function nextIncrease(AssetRental $r, CarbonInterface $from): ?CarbonInterface
    {
        $every = (int) $r->rent_increase_every_months;
        if ($every < 1 || (float) $r->rent_increase_pct <= 0 || ! $r->agreement_start_date) {
            return null;
        }
        for ($n = 1; $n <= 100; $n++) {
            $d = $r->agreement_start_date->copy()->addMonthsNoOverflow($n * $every);
            if ($d->gte($from) && (! $r->rent_increased_on || $d->gt($r->rent_increased_on))) {
                return $d;
            }
        }

        return null;
    }

    /**
     * Deposits still held (amount entered, not returned), summed per currency.
     *
     * @return array<string, float>
     */
    public static function depositsHeld(): array
    {
        return AssetRental::query()
            ->where('deposit_amount', '>', 0)->whereNull('deposit_returned_on')
            ->selectRaw('currency, SUM(deposit_amount) as total')->groupBy('currency')->orderBy('currency')
            ->pluck('total', 'currency')->map(fn ($v) => (float) $v)->all();
    }

    /** @return array{kind: string, date: CarbonInterface, rental: AssetRental, title: string, detail: ?string} */
    private static function item(string $kind, CarbonInterface $date, AssetRental $r, string $title, ?string $detail): array
    {
        return ['kind' => $kind, 'date' => $date, 'rental' => $r, 'title' => $title, 'detail' => $detail];
    }
}
