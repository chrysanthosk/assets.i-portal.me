<?php

namespace App\Http\Controllers;

use App\Models\RentalPayment;
use App\Support\Audit;
use App\Support\Bank\BankStatement;
use App\Support\Fx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Optional (Settings > Portal): match a bank statement CSV against open rent payments.
 * The upload is parsed in memory and kept in the session only until it is confirmed.
 */
class BankImportController extends Controller
{
    private const SESSION = 'bank_import';

    public function show(Request $request)
    {
        abort_unless(BankStatement::enabled(), 404);

        return view('payments.bank_import', [
            'rows' => $request->session()->get(self::SESSION),
            'currencies' => Fx::currencies(),
            'base' => Fx::base(),
        ]);
    }

    public function upload(Request $request)
    {
        abort_unless(BankStatement::enabled(), 404);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
        ]);

        try {
            $credits = BankStatement::credits((string) file_get_contents($request->file('file')->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($credits === []) {
            return back()->with('error', 'No incoming payments found in that file.');
        }

        $request->session()->put(self::SESSION, BankStatement::suggest($credits, strtoupper($data['currency'])));

        return redirect()->route('payments.bankImport');
    }

    public function confirm(Request $request)
    {
        abort_unless(BankStatement::enabled(), 404);
        $rows = collect($request->session()->get(self::SESSION, []))->keyBy('index');
        $picked = collect($request->validate([
            'match' => ['array'],
            'match.*' => ['nullable', 'integer', 'exists:rental_payments,id'],
        ])['match'] ?? [])->filter()->map(fn ($v) => (int) $v);

        if ($picked->duplicates()->isNotEmpty()) {
            return back()->with('error', 'The same payment was picked for two bank lines.');
        }

        $done = 0;
        DB::transaction(function () use ($picked, $rows, &$done) {
            foreach ($picked as $index => $paymentId) {
                $line = $rows->get((int) $index);
                $payment = RentalPayment::lockForUpdate()->find($paymentId);
                // Only a candidate that was offered for this line, and still open
                if (! $line || ! $payment || ! collect($line['candidates'])->pluck('id')->contains($paymentId)
                    || ! in_array($payment->status, [RentalPayment::STATUS_PENDING, RentalPayment::STATUS_NOT_RECEIVED], true)) {
                    continue;
                }
                $old = $payment->toArray();
                $payment->forceFill([
                    'status' => RentalPayment::STATUS_PAID,
                    'paid_date' => $line['date'],
                    'confirmed_at' => now(),
                    'not_received_at' => null,
                    'method' => 'Bank transfer',
                    'reference' => mb_substr($line['description'], 0, 120) ?: $payment->reference,
                ])->save();
                Audit::log('rental_payment.marked_paid', $payment, $old, $payment->fresh()->toArray() + ['source' => 'bank_import']);
                $done++;
            }
        });

        $request->session()->forget(self::SESSION);

        return redirect()->route('payments.unconfirmed')
            ->with('success', $done ? "{$done} payment(s) confirmed from the bank statement." : 'Nothing was confirmed.');
    }

    public function discard(Request $request)
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('payments.bankImport');
    }
}
