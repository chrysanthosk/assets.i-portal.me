<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetRental;
use App\Models\Tenant;
use App\Support\AgreementReminders;
use App\Support\Audit;
use App\Support\RentIncrease;
use App\Support\RentSchedule;
use Illuminate\Http\Request;

class AssetRentalsController extends Controller
{
    public function index(Request $request)
    {
        $assetId = $request->integer('asset_id') ?: null;

        $assets = Asset::orderBy('name')->get();
        $tenants = Tenant::orderBy('name')->get();

        $rentals = AssetRental::query()
            ->with(['asset', 'tenant'])
            ->when($assetId, fn ($q) => $q->where('asset_id', $assetId))
            ->orderByDesc('agreement_start_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $depositsHeld = AgreementReminders::depositsHeld();

        return view('assets.rentals', compact('assets', 'tenants', 'assetId', 'rentals', 'depositsHeld'));
    }

    /**
     * Create a new agreement (monthly amount).
     * NOTE: asset_rentals table requires year+month (legacy), so we derive them from agreement_start_date.
     */
    public function storeOrUpdate(Request $request)
    {
        $rental = $this->persist($request, new AssetRental);
        Audit::log('asset_rental.created', $rental, null, $rental->toArray());
        $n = RentSchedule::backfill($rental);

        return back()->with('success', 'Agreement saved.'.($n ? " {$n} payment(s) due this year were added to the rent check." : ''));
    }

    public function edit(AssetRental $rental)
    {
        $assets = Asset::orderBy('name')->get();
        $tenants = Tenant::orderBy('name')->get();

        return view('assets.rentals_edit', [
            'rental' => $rental,
            'assets' => $assets,
            'tenants' => $tenants,
        ]);
    }

    public function update(Request $request, AssetRental $rental)
    {
        $old = $rental->toArray();
        $increase = RentIncrease::due($rental);
        $this->persist($request, $rental);
        // Rent raised by hand while an increase was waiting: that was the increase
        if ($increase && (float) $rental->amount > (float) $old['amount']) {
            $rental->update(['rent_increased_on' => $increase->toDateString()]);
        }
        Audit::log('asset_rental.updated', $rental, $old, $rental->fresh()->toArray());
        $reconciled = RentSchedule::reconcile($rental->fresh(), $old);
        $n = RentSchedule::backfill($rental->fresh());

        $msg = 'Agreement updated.';
        if ($reconciled['removed']) {
            $msg .= " {$reconciled['removed']} pending payment(s) from the old schedule were removed.";
        }
        if ($reconciled['repriced']) {
            $msg .= " {$reconciled['repriced']} pending payment(s) updated to the new amount.";
        }
        if ($n) {
            $msg .= " {$n} payment(s) due this year were added to the rent check.";
        }

        return redirect()->route('assets.rentals.index')->with('success', $msg);
    }

    /** Apply the contractual rent increase that has fallen due. */
    public function applyIncrease(Request $request, AssetRental $rental)
    {
        $data = $request->validateWithBag('increase', ['new_amount' => ['required', 'numeric', 'gt:0', 'max:999999999']]);
        $result = RentIncrease::apply($rental, round((float) $data['new_amount'], 2));
        if (! $result) {
            return redirect()->route('assets.rentals.edit', $rental)->with('error', 'There is no rent increase to apply on this agreement.');
        }

        return redirect()->route('assets.rentals.edit', $rental)->with('success',
            'Rent increased to '.$rental->currency.' '.number_format((float) $rental->fresh()->amount, 2).' from '.$result['date']->format('d/m/Y').'.'
            .($result['repriced'] ? " {$result['repriced']} open payment(s) updated." : ''));
    }

    /** Validate and save an agreement (create or update). */
    public function persistFromRequest(Request $request, AssetRental $rental): AssetRental
    {
        return $this->persist($request, $rental);
    }

    private function persist(Request $request, AssetRental $rental): AssetRental
    {
        $data = $request->validate([
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'tenant_name' => ['nullable', 'string', 'max:120'],
            'tenant_email' => ['nullable', 'email', 'max:255'],
            'tenant_phone' => ['nullable', 'string', 'max:60'],
            'tenant_id_number' => ['nullable', 'string', 'max:120'],
            'agreement_start_date' => ['required', 'date'],
            'agreement_end_date' => ['nullable', 'date', 'after_or_equal:agreement_start_date'],
            'rent_type' => ['required', 'in:Airbnb,Long-term,Other'],
            'is_active' => ['required', 'in:0,1'],
            'payment_schedule' => ['nullable', 'in:monthly,installments'],
            'paid_in_arrears' => ['nullable', 'in:0,1'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'amount' => ['nullable', 'numeric', 'min:0', 'required_if:payment_schedule,monthly'],
            'installments' => ['nullable', 'array', 'required_if:payment_schedule,installments'],
            'installments.*.day' => ['required', 'integer', 'min:1', 'max:31'],
            'installments.*.month' => ['required', 'integer', 'min:1', 'max:12'],
            'installments.*.amount' => ['required', 'numeric', 'min:0'],
            'installments.*.label' => ['nullable', 'string', 'max:120'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'channel' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'renews_automatically' => ['nullable', 'in:0,1'],
            'notice_months' => ['nullable', 'integer', 'min:0', 'max:24'],
            'rent_increase_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rent_increase_every_months' => ['nullable', 'integer', 'min:1', 'max:120', 'required_with:rent_increase_pct'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'deposit_received_on' => ['nullable', 'date'],
            'deposit_returned_on' => ['nullable', 'date'],
        ], [
            'rent_increase_every_months.required_with' => 'Say how often the increase applies (e.g. 24 months).',
            'installments.required_if' => 'Add at least one instalment.',
            'amount.required_if' => 'Enter the monthly amount.',
        ]);

        $data['currency'] = strtoupper($data['currency']);
        $data['payment_schedule'] = $data['payment_schedule'] ?? 'monthly';
        $data['paid_in_arrears'] = $data['payment_schedule'] === 'monthly' && ($data['paid_in_arrears'] ?? '0') === '1';
        $data['due_day'] = $data['payment_schedule'] === 'monthly' && ! empty($data['due_day']) ? (int) $data['due_day'] : null;
        if ($data['payment_schedule'] === 'installments') {
            $data['installments'] = array_values(array_map(fn ($i) => [
                'day' => (int) $i['day'], 'month' => (int) $i['month'], 'amount' => (float) $i['amount'], 'label' => $i['label'] ?? null,
            ], $data['installments']));
            $data['amount'] = array_sum(array_column($data['installments'], 'amount')); // annual total
        } else {
            $data['installments'] = null;
            $data['amount'] = $data['amount'] ?? 0;
        }

        // Linked tenant wins; a typed name finds or creates a tenant record so the
        // person exists once and shows up under Tenants.
        if (! empty($data['tenant_id'])) {
            $data['tenant_name'] = Tenant::find($data['tenant_id'])?->name ?? ($data['tenant_name'] ?? null);
        } elseif (! empty(trim((string) ($data['tenant_name'] ?? '')))) {
            $name = trim($data['tenant_name']);
            $tenant = Tenant::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
                ?? Tenant::create(['name' => $name, 'email' => $data['tenant_email'] ?? null,
                    'phone' => $data['tenant_phone'] ?? null, 'id_number' => $data['tenant_id_number'] ?? null]);
            $data['tenant_id'] = $tenant->id;
            $data['tenant_name'] = $tenant->name;
        } else {
            $data['tenant_id'] = null;
            $data['tenant_name'] = null;
        }
        $data['agreement_end_date'] = $data['agreement_end_date'] ?? null;
        $data['renews_automatically'] = (int) ($data['renews_automatically'] ?? 0) === 1;
        foreach (['notice_months', 'rent_increase_pct', 'rent_increase_every_months', 'deposit_amount', 'deposit_received_on', 'deposit_returned_on'] as $k) {
            $data[$k] = ($data[$k] ?? '') === '' ? null : $data[$k];
        }
        $data['is_active'] = (int) $data['is_active'] === 1;

        unset($data['tenant_email'], $data['tenant_phone'], $data['tenant_id_number']);
        $rental->fill($data)->save();

        return $rental;
    }

    public function destroy(AssetRental $rental)
    {
        $old = $rental->toArray();

        $rental->delete();

        Audit::log('asset_rental.deleted', $rental, $old, null);

        return back()->with('success', 'Agreement deleted.');
    }
}
