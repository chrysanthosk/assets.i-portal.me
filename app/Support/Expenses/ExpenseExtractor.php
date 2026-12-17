<?php

namespace App\Support\Expenses;

use App\Support\Deeds\DeedExtractionException;

/**
 * Reads a bill, invoice or receipt (PDF or image) into ExpenseSchema fields.
 * Bound in AppServiceProvider; tests swap in a fake.
 */
interface ExpenseExtractor
{
    /**
     * @return array<string, mixed> normalized ExpenseSchema fields
     *
     * @throws DeedExtractionException
     */
    public function extract(string $absolutePath, string $mimeType): array;

    public function isConfigured(): bool;
}
