<?php

namespace App\Support\Expenses;

use App\Support\Deeds\ClaudeDocumentReader;

class ClaudeExpenseExtractor implements ExpenseExtractor
{
    private const SYSTEM = <<<'TXT'
You read a bill, invoice, receipt or demand note for a property owner's records (Cyprus, Greece, UAE; Greek or English).
Typical documents: common expenses from a building management committee, home insurance schedules, immovable property
or municipal tax notices, sewerage board bills, repair or cleaning invoices, letting-agent commission invoices, utilities.
- total_amount: the total payable including VAT; on a receipt, the amount paid. Never a subtotal or a VAT line alone.
- Numbers as plain digits without thousands separators ("1234.50"). Dates as YYYY-MM-DD. Empty string if absent.
- property_hint: whatever identifies the property (address, apartment / unit number, plot, account number).
- List anything unclear or guessed in warnings.
TXT;

    public function isConfigured(): bool
    {
        return ClaudeDocumentReader::isConfigured();
    }

    public function extract(string $absolutePath, string $mimeType): array
    {
        $r = ClaudeDocumentReader::read($absolutePath, $mimeType, self::SYSTEM, 'Extract the bill details.', ExpenseSchema::schema(), 'low');

        return ExpenseSchema::normalize($r['data']);
    }
}
