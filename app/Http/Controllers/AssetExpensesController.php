<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetDocument;
use App\Models\AssetExpense;
use App\Support\Audit;
use App\Support\Deeds\DeedExtractionException;
use App\Support\Expenses\ExpenseExtractor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AssetExpensesController extends Controller
{
    public function index(Request $request)
    {
        $assetId = $request->integer('asset_id') ?: null;
        $category = $request->get('category') ?: null;
        $year = $request->integer('year') ?: null;

        $base = AssetExpense::query()
            ->when($assetId, fn ($q) => $q->where('asset_id', $assetId))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($year, fn ($q) => $q->whereYear('spent_on', $year));

        $expenses = (clone $base)
            ->with(['asset', 'document'])
            ->orderByDesc('spent_on')
            ->paginate(20)
            ->withQueryString();

        // Totals by currency for the current filter.
        $totalsByCurrency = (clone $base)
            ->selectRaw('currency, SUM(amount) as total')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $assets = Asset::orderBy('name')->get();
        $categories = AssetExpense::CATEGORIES;

        return view('expenses.index', compact(
            'expenses', 'totalsByCurrency', 'assets', 'categories', 'assetId', 'category', 'year'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'spent_on' => ['required', 'date'],
            'category' => ['required', 'string', 'in:'.implode(',', AssetExpense::CATEGORIES)],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            // Only a document of the same property (the bill this expense was read from)
            'asset_document_id' => ['nullable', 'integer',
                Rule::exists('asset_documents', 'id')->where('asset_id', (int) $request->input('asset_id'))],
        ]);

        $data['currency'] = strtoupper($data['currency']);
        $expense = AssetExpense::create($data);

        Audit::log('asset_expense.created', $expense, null, $expense->toArray());

        return back()->with('success', 'Expense recorded.');
    }

    /**
     * Read a bill / receipt with Claude, file it with the property's documents and
     * bring the figures back into the "Record an expense" form for review. Nothing
     * is recorded until the form is submitted.
     */
    public function read(Request $request, ExpenseExtractor $extractor)
    {
        $request->validate([
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        if (! $extractor->isConfigured()) {
            return back()->with('error', 'No Anthropic API key configured. Add one under Settings → Portal.');
        }

        $assetId = $request->integer('asset_id');
        $file = $request->file('file');
        $path = $file->store("assets/{$assetId}", 'local');
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        try {
            $bill = $extractor->extract(Storage::disk('local')->path($path), $mime);
        } catch (DeedExtractionException $e) {
            Storage::disk('local')->delete($path);

            return back()->with('error', 'Could not read the bill: '.$e->getMessage());
        }

        $doc = AssetDocument::create([
            'asset_id' => $assetId,
            'uploaded_by' => auth()->id(),
            'title' => mb_substr(trim(($bill['vendor'] ?? '').' '.($bill['description'] ?? '')), 0, 255) ?: null,
            'doc_type' => 'Invoice',
            'notes' => trim(implode(' · ', array_filter([$bill['document_number'] ?? null, $bill['period'] ?? null]))) ?: null,
            'original_name' => mb_substr(basename(str_replace('\\', '/', (string) $file->getClientOriginalName())), 0, 255) ?: 'bill',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => $mime,
            'size_bytes' => (int) $file->getSize(),
        ]);
        Audit::log('asset_document.uploaded', $doc, null, $doc->toArray());

        $description = $bill['description'] ?? null;
        if (! empty($bill['period']) && $description && ! str_contains($description, $bill['period'])) {
            $description .= ' ('.$bill['period'].')';
        }

        return redirect()->route('expenses.index')
            ->withInput([
                'asset_id' => $assetId,
                'spent_on' => $bill['paid_date'] ?? $bill['issue_date'] ?? now()->toDateString(),
                'category' => $bill['category'] ?? 'Other',
                'amount' => $bill['total_amount'] ?? null,
                'currency' => $bill['currency'] ?? null,
                'vendor' => mb_substr((string) ($bill['vendor'] ?? ''), 0, 150),
                'description' => mb_substr((string) $description, 0, 255),
                'asset_document_id' => $doc->id,
            ])
            ->with('expense_read', [
                'file' => $doc->original_name,
                'property_hint' => $bill['property_hint'] ?? null,
                'document_number' => $bill['document_number'] ?? null,
                'warnings' => $bill['warnings'] ?? [],
                'missing_amount' => ($bill['total_amount'] ?? null) === null,
            ]);
    }

    public function destroy(AssetExpense $expense)
    {
        $old = $expense->toArray();
        $expense->delete();

        Audit::log('asset_expense.deleted', $expense, $old, null);

        return back()->with('success', 'Expense deleted.');
    }
}
