<?php

namespace App\Support\Expenses;

use App\Models\AssetExpense;

/**
 * What we pull out of a bill, invoice or receipt for a property expense
 * (common expenses, insurance, repairs, property tax, utilities, agent fees).
 * All strings, "" = unknown: see DeedSchema for why.
 */
class ExpenseSchema
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $str = fn (string $d = '') => ['type' => 'string', 'description' => trim($d.' Empty string if not on the document.')];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['vendor', 'document_type', 'document_number', 'issue_date', 'paid_date', 'period', 'currency',
                'total_amount', 'category', 'description', 'property_hint', 'warnings'],
            'properties' => [
                'vendor' => $str('Who issued the bill: company, management committee, municipality, tradesperson.'),
                'document_type' => $str('Invoice, receipt, bill, demand note, policy schedule, ...'),
                'document_number' => $str('Invoice / receipt / policy number as printed.'),
                'issue_date' => $str('Date the document was issued, YYYY-MM-DD.'),
                'paid_date' => $str('Date it was paid if the document shows it (receipts), YYYY-MM-DD.'),
                'period' => $str('Period the charge covers as printed, e.g. "Q1 2026" or "01/01/2026 - 31/12/2026".'),
                'currency' => $str('ISO code, e.g. EUR.'),
                'total_amount' => $str('Total payable including VAT, plain digits ("1234.50"). For a receipt, the amount paid.'),
                'category' => [
                    'type' => 'string',
                    'enum' => AssetExpense::CATEGORIES,
                    'description' => 'Best fit. Common/communal expenses and building fees go under Maintenance; '
                        .'immovable property tax, municipal or sewerage fees under Property Tax; agent or manager '
                        .'commission under Management Fee; electricity, water, internet under Utilities.',
                ],
                'description' => $str('One short line saying what was charged, e.g. "Common expenses Q1 2026".'),
                'property_hint' => $str('Property address, apartment number, account or plot reference the bill is for.'),
                'warnings' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Anything unreadable, ambiguous, or guessed'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function normalize(array $raw): array
    {
        $out = [];
        foreach ($raw as $k => $v) {
            if ($k === 'warnings') {
                $out[$k] = is_array($v) ? array_values(array_filter(array_map('strval', $v), fn ($w) => trim($w) !== '')) : [];

                continue;
            }
            $v = is_string($v) ? trim($v) : $v;
            if ($v === '' || $v === null) {
                $out[$k] = null;

                continue;
            }
            $out[$k] = match ($k) {
                'total_amount' => is_numeric($n = str_replace(',', '', preg_replace('/[^\d.,-]/', '', (string) $v) ?? ''))
                    ? round(abs((float) $n), 2) : null,
                'issue_date', 'paid_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? $v : null,
                'currency' => preg_match('/^[A-Za-z]{3}$/', (string) $v) ? strtoupper($v) : null,
                'category' => in_array($v, AssetExpense::CATEGORIES, true) ? $v : 'Other',
                default => $v,
            };
        }
        $out['warnings'] ??= [];

        return $out;
    }
}
