<?php

namespace App\Support\Bank;

use App\Models\PortalSetting;
use App\Models\RentalPayment;
use Carbon\Carbon;

/**
 * Optional: read a bank statement exported as CSV (Bank of Cyprus, Hellenic Bank, Revolut, …),
 * keep the incoming amounts and suggest which open rent payment each one settles. Nothing is
 * confirmed here: the Rent check review page applies only the matches the owner ticks.
 */
class BankStatement
{
    public const SETTING_ENABLED = 'bank_import_enabled';

    /** Credits further than this from a payment's due date are not suggested for it. */
    public const MATCH_DAYS = 45;

    private const HEADERS = [
        'date' => ['value date', 'transaction date', 'posting date', 'booking date', 'date', 'ημερομηνία', 'ημ/νία', 'started date', 'completed date'],
        'description' => ['description', 'details', 'narrative', 'particulars', 'remarks', 'reference', 'beneficiary', 'payer', 'περιγραφή', 'αιτιολογία'],
        'amount' => ['amount', 'ποσό', 'ποσο'],
        'credit' => ['credit', 'money in', 'paid in', 'deposit', 'πίστωση', 'πιστωση'],
        'debit' => ['debit', 'money out', 'paid out', 'withdrawal', 'χρέωση', 'χρεωση'],
        'currency' => ['currency', 'ccy', 'νόμισμα'],
    ];

    public static function enabled(): bool
    {
        return PortalSetting::get(self::SETTING_ENABLED, '0') === '1';
    }

    /**
     * Incoming amounts (credits) of a CSV statement.
     *
     * @return array<int, array{date: string, description: string, amount: float, currency: ?string}>
     *
     * @throws \InvalidArgumentException when no date / amount columns are found
     */
    public static function credits(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1253');   // Greek Windows exports
        }
        $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
        $delimiter = self::delimiter(array_slice($lines, 0, 15));
        $rows = array_map(fn ($l) => str_getcsv($l, $delimiter, '"', ''), $lines);

        [$headerAt, $cols] = self::header($rows);
        if ($headerAt === null) {
            throw new \InvalidArgumentException('Could not find the date and amount columns. Export the statement as CSV with a header row.');
        }

        $out = [];
        foreach (array_slice($rows, $headerAt + 1) as $r) {
            $date = self::date($r[$cols['date']] ?? '');
            if (! $date) {
                continue;
            }
            if (isset($cols['amount'])) {
                $amount = self::number($r[$cols['amount']] ?? '');
            } else {
                $in = isset($cols['credit']) ? self::number($r[$cols['credit']] ?? '') : null;
                $outAmt = isset($cols['debit']) ? self::number($r[$cols['debit']] ?? '') : null;
                $amount = $in !== null && $in != 0.0 ? abs($in) : ($outAmt !== null ? -abs($outAmt) : null);
            }
            if ($amount === null || $amount <= 0) {
                continue;
            }
            $desc = isset($cols['description']) ? trim((string) ($r[$cols['description']] ?? '')) : '';
            $cur = isset($cols['currency']) ? strtoupper(trim((string) ($r[$cols['currency']] ?? ''))) : '';
            $out[] = ['date' => $date, 'description' => mb_substr($desc, 0, 200), 'amount' => round($amount, 2),
                'currency' => preg_match('/^[A-Z]{3}$/', $cur) ? $cur : null];
        }

        return $out;
    }

    /**
     * For each credit, the open payments it could settle (same currency) and the best guess:
     * exact amount, then tenant name in the description, then the closest due date.
     *
     * @param  array<int, array{date: string, description: string, amount: float, currency: ?string}>  $credits
     * @return array<int, array<string, mixed>>
     */
    public static function suggest(array $credits, string $defaultCurrency): array
    {
        $open = RentalPayment::query()->with(['asset', 'rental'])
            ->whereIn('status', [RentalPayment::STATUS_PENDING, RentalPayment::STATUS_NOT_RECEIVED])
            ->orderBy('due_date')->get();
        $taken = [];
        $out = [];

        foreach ($credits as $i => $c) {
            $currency = $c['currency'] ?? $defaultCurrency;
            $on = Carbon::parse($c['date']);
            $candidates = $open->filter(fn (RentalPayment $p) => $p->currency === $currency
                && abs($p->due_date->diffInDays($on, false)) <= self::MATCH_DAYS);

            $best = $candidates
                ->filter(fn (RentalPayment $p) => abs((float) $p->amount - $c['amount']) < 0.01 && ! isset($taken[$p->id]))
                ->sortBy(fn (RentalPayment $p) => abs($p->due_date->diffInDays($on, false)) - (self::nameMatches($p, $c['description']) ? 1000 : 0))
                ->first();
            if ($best) {
                $taken[$best->id] = true;
            }

            $out[] = $c + [
                'index' => $i,
                'currency' => $currency,
                'suggested' => $best?->id,
                'candidates' => $candidates->map(fn (RentalPayment $p) => [
                    'id' => $p->id,
                    'label' => trim(($p->asset?->name ?? 'Property #'.$p->asset_id).' · '.($p->rental?->tenant_name ? $p->rental->tenant_name.' · ' : '')
                        .$p->due_date->format('d/m/Y').' · '.$p->currency.' '.number_format((float) $p->amount, 2)
                        .($p->status === RentalPayment::STATUS_NOT_RECEIVED ? ' · reported not received' : '')),
                ])->values()->all(),
            ];
        }

        return $out;
    }

    private static function nameMatches(RentalPayment $p, string $description): bool
    {
        $hay = mb_strtolower($description);
        foreach (preg_split('/[\s,&().\/-]+/u', mb_strtolower((string) ($p->rental?->tenant_name ?? ''))) ?: [] as $w) {
            if (mb_strlen($w) >= 4 && str_contains($hay, $w)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $lines */
    private static function delimiter(array $lines): string
    {
        $best = ',';
        $bestCount = 0;
        foreach ([',', ';', "\t", '|'] as $d) {
            $n = array_sum(array_map(fn ($l) => substr_count($l, $d), $lines));
            if ($n > $bestCount) {
                [$best, $bestCount] = [$d, $n];
            }
        }

        return $best;
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @return array{0: ?int, 1: array<string, int>}
     */
    private static function header(array $rows): array
    {
        foreach (array_slice($rows, 0, 25, true) as $at => $row) {
            $cols = [];
            foreach ($row as $i => $cell) {
                $name = mb_strtolower(trim((string) $cell));
                foreach (self::HEADERS as $field => $aliases) {
                    if (! isset($cols[$field]) && $name !== '' && in_array($name, $aliases, true)) {
                        $cols[$field] = $i;
                    }
                }
            }
            // Second pass: looser "contains" match for labels such as "Credit (EUR)"
            foreach ($row as $i => $cell) {
                $name = mb_strtolower(trim((string) $cell));
                foreach (self::HEADERS as $field => $aliases) {
                    if (! isset($cols[$field]) && $name !== '' && ! in_array($i, $cols, true)
                        && collect($aliases)->contains(fn ($a) => mb_strlen($a) > 3 && str_contains($name, $a))) {
                        $cols[$field] = $i;
                    }
                }
            }
            if (isset($cols['date']) && (isset($cols['amount']) || isset($cols['credit']))) {
                return [$at, $cols];
            }
        }

        return [null, []];
    }

    private static function date(string $v): ?string
    {
        $v = trim(explode(' ', trim($v))[0] ?? '');
        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/y', 'Y/m/d', 'd.m.y'] as $f) {
            $d = \DateTime::createFromFormat('!'.$f, $v);
            if ($d && $d->format($f) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    public static function number(string $v): ?float
    {
        $v = trim(str_replace(["\u{00A0}", ' ', '€', '+'], '', $v));
        $neg = str_starts_with($v, '-') || (str_starts_with($v, '(') && str_ends_with($v, ')'));
        $v = preg_replace('/[^\d.,]/', '', $v) ?? '';
        if ($v === '') {
            return null;
        }
        $lastDot = strrpos($v, '.');
        $lastComma = strrpos($v, ',');
        if ($lastDot !== false && $lastComma !== false) {
            $decimal = $lastDot > $lastComma ? '.' : ',';
        } elseif ($lastComma !== false) {
            $decimal = strlen($v) - $lastComma - 1 === 3 && substr_count($v, ',') >= 1 && ! preg_match('/,\d{1,2}$/', $v) ? '' : ',';
        } else {
            $decimal = '.';
        }
        $thousands = $decimal === '.' ? ',' : ($decimal === ',' ? '.' : ',');
        $v = str_replace($thousands, '', $v);
        if ($decimal === ',') {
            $v = str_replace(',', '.', $v);
        }
        if (! is_numeric($v)) {
            return null;
        }

        return ($neg ? -1 : 1) * (float) $v;
    }
}
