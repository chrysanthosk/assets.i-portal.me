<?php

namespace App\Http\Controllers;

use App\Jobs\FillTenantsFromContracts;
use App\Models\AssetRental;
use App\Models\Tenant;
use App\Support\Agreements\AgreementExtractor;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TenantsController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $tenants = Tenant::query()
            ->withCount('rentals')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->whereContains('name', $q)
                        ->orWhereContains('email', $q)
                        ->orWhereContains('phone', $q);
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $fillRunning = Cache::get(FillTenantsFromContracts::RUNNING_KEY);
        $fillLast = Cache::get(FillTenantsFromContracts::RESULT_KEY);

        return view('tenants.index', compact('tenants', 'q', 'fillRunning', 'fillLast'));
    }

    /**
     * Catch up tenants from existing agreements and their filed contracts:
     *  1) agreements with only a typed name get a Tenant record (found or created), here;
     *  2) tenants missing email/phone/ID are filled from the newest 'Contract' document
     *     on the property by FillTenantsFromContracts, on the queue (paid API calls).
     */
    public function syncFromContracts(AgreementExtractor $extractor)
    {
        $linked = 0;
        foreach (AssetRental::query()->whereNull('tenant_id')->whereNotNull('tenant_name')->get() as $rental) {
            $name = trim((string) $rental->tenant_name);
            if ($name === '') {
                continue;
            }
            $tenant = Tenant::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first() ?? Tenant::create(['name' => $name]);
            $rental->forceFill(['tenant_id' => $tenant->id])->save();
            $linked++;
        }

        $msg = "{$linked} agreement(s) linked to tenants.";
        if (! $extractor->isConfigured()) {
            return back()->with('success', $msg.' Contact details were not read: no Anthropic API key configured.');
        }

        Cache::put(FillTenantsFromContracts::RUNNING_KEY, now()->toIso8601String(), now()->addMinutes(15));
        FillTenantsFromContracts::dispatch();

        return back()->with('success', $msg.' Reading contact details from the contracts in the background: the result shows here when it is done.');
    }

    public function store(Request $request)
    {
        $data = $this->validateTenant($request);

        $tenant = Tenant::create($data);

        Audit::log('tenant.created', $tenant, null, $tenant->toArray());

        return back()->with('success', 'Tenant created.');
    }

    public function update(Request $request, Tenant $tenant)
    {
        $old = $tenant->toArray();

        $tenant->update($this->validateTenant($request));

        Audit::log('tenant.updated', $tenant, $old, $tenant->fresh()->toArray());

        return back()->with('success', 'Tenant updated.');
    }

    public function destroy(Tenant $tenant)
    {
        $old = $tenant->toArray();

        // Rentals keep their historical tenant_name; the FK is nulled on delete.
        $tenant->delete();

        Audit::log('tenant.deleted', $tenant, $old, null);

        return back()->with('success', 'Tenant deleted.');
    }

    private function validateTenant(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'id_number' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
