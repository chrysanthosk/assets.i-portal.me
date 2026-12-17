@extends('layouts.app')

@section('content')
@php
    $money = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
    $whole = fn ($v) => $v === null ? '' : (string) round((float) $v);
    $q = ['year' => $report['year'], 'basis' => $report['basis']];
@endphp

<div class="page-head">
    <div class="min-w-0">
        <h1>Tax return {{ $report['year'] }}: rents (section Γ)</h1>
        <div class="sub">Cyprus income tax return (TAXISnet). Properties in Cyprus only, your share, in EUR. Copy each value into the matching column.</div>
    </div>
    <form method="GET" action="{{ route('assets.taxReturn') }}" class="d-flex flex-wrap gap-2 align-items-center">
        <label class="visually-hidden" for="tr_year">Tax year</label>
        <select id="tr_year" name="year" class="form-select form-select-sm" style="width:auto" data-autosubmit>
            @foreach ($years as $y)
                <option value="{{ $y }}" @selected($y === $report['year'])>{{ $y }}</option>
            @endforeach
        </select>
        <label class="visually-hidden" for="tr_basis">Rent basis</label>
        <select id="tr_basis" name="basis" class="form-select form-select-sm" style="width:auto" data-autosubmit>
            <option value="due" @selected($report['basis'] === 'due')>Rent due in the year</option>
            <option value="received" @selected($report['basis'] === 'received')>Rent received in the year</option>
        </select>
        <noscript><button class="btn btn-sm btn-outline-secondary">Show</button></noscript>
        <a href="{{ route('assets.taxReturn.export', $q) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i>CSV</a>
    </form>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <x-stat icon="bi-cash-stack" label="10. Gross rent (Cyprus)" :value="'EUR '.number_format($report['totals']['c10_gross'], 2)" tone="success" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat icon="bi-building-down" label="12. Capital allowances" :value="'EUR '.number_format($report['totals']['c12_allowance'], 2)" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat icon="bi-percent" label="13. Loan interest" :value="'EUR '.number_format($report['totals']['c13_interest'], 2)" tone="info" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat icon="bi-heart-pulse" label="GHS (ΓεΣΥ) 2.65%, estimate" :value="'EUR '.number_format($report['ghs'], 2)" tone="warning"
                sub="Paid by self-assessment; check the GHS page of the return." />
    </div>
</div>

<div class="card mb-3">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <h6 class="mb-0"><i class="bi bi-table me-1"></i> Γ ΕΝΟΙΚΙΑ / ΕΙΣΟΔΗΜΑ ΑΠΟ ΑΚΙΝΗΤΗ ΙΔΙΟΚΤΗΣΙΑ</h6>
        <span class="small text-muted ms-auto">Click a value to copy it.</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 tax-return-table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Property</th>
                    <th scope="col">1. Title no.</th>
                    <th scope="col">2. Code</th>
                    <th scope="col">3. Completed</th>
                    <th scope="col">4. Acquired</th>
                    <th scope="col" class="text-end">5.1 Cost €</th>
                    <th scope="col" class="text-end">5.2 m²</th>
                    <th scope="col">6. Tenant ID / TIN</th>
                    <th scope="col">7. Tenant</th>
                    <th scope="col" class="text-end">8. Share %</th>
                    <th scope="col">9. Owned 31.12</th>
                    <th scope="col" class="text-end">10. Gross rent</th>
                    <th scope="col" class="text-end">12. Allowances</th>
                    <th scope="col" class="text-end">13. Interest</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $i => $r)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <th scope="row" class="fw-normal">
                            <a href="{{ route('assets.edit', $r['asset_id']) }}">{{ $r['asset'] }}</a>
                            @foreach ($r['warnings'] as $w)
                                <div class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $w }}</div>
                            @endforeach
                        </th>
                        <td><button type="button" class="copy-cell" data-copy="{{ $r['c1_title'] }}">{{ $r['c1_title'] ?: '—' }}</button></td>
                        <td><button type="button" class="copy-cell" data-copy="{{ $r['c2_code'] }}" title="{{ $r['c2_label'] }}">{{ $r['c2_code'] }}</button></td>
                        <td><button type="button" class="copy-cell" data-copy="{{ $r['c3_completed'] }}">{{ $r['c3_completed'] ?? '—' }}</button></td>
                        <td><button type="button" class="copy-cell" data-copy="{{ $r['c4_acquired'] }}">{{ $r['c4_acquired'] ?? '—' }}</button></td>
                        <td class="text-end"><button type="button" class="copy-cell" data-copy="{{ $whole($r['c5_cost']) }}">{{ $whole($r['c5_cost']) }}</button></td>
                        <td class="text-end"><button type="button" class="copy-cell" data-copy="{{ $whole($r['c5_area']) }}">{{ $whole($r['c5_area']) ?: '—' }}</button></td>
                        <td><button type="button" class="copy-cell" data-copy="{{ $r['c6_tenant_id'] }}">{{ $r['c6_tenant_id'] ?: '—' }}</button></td>
                        <td><button type="button" class="copy-cell" data-copy="{{ $r['c7_tenant'] }}">{{ $r['c7_tenant'] ?: '—' }}</button></td>
                        <td class="text-end"><button type="button" class="copy-cell" data-copy="{{ $whole($r['c8_share']) }}">{{ $whole($r['c8_share']) }}</button></td>
                        <td>{{ $r['c9_owned'] }}</td>
                        <td class="text-end"><button type="button" class="copy-cell" data-copy="{{ $whole($r['c10_gross']) }}" title="{{ $money($r['c10_gross']) }}">{{ $whole($r['c10_gross']) }}</button></td>
                        <td class="text-end"><button type="button" class="copy-cell" data-copy="{{ $whole($r['c12_allowance']) }}" title="{{ $money($r['c12_allowance']) }}">{{ $whole($r['c12_allowance']) }}</button></td>
                        <td class="text-end"><button type="button" class="copy-cell" data-copy="{{ $whole($r['c13_interest']) }}" title="{{ $money($r['c13_interest']) }}">{{ $whole($r['c13_interest']) ?: '0' }}</button></td>
                    </tr>
                @empty
                    <tr><td colspan="15" class="text-center text-muted py-4">No rent recorded for properties in Cyprus in {{ $report['year'] }}.</td></tr>
                @endforelse
            </tbody>
            @if ($report['rows'])
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="12">ΣΥΝΟΛΟ (total)</td>
                        <td class="text-end">{{ $whole($report['totals']['c10_gross']) }}</td>
                        <td class="text-end">{{ $whole($report['totals']['c12_allowance']) }}</td>
                        <td class="text-end">{{ $whole($report['totals']['c13_interest']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h6 class="mb-0"><i class="bi bi-info-circle me-1"></i> How the figures are made</h6></div>
            <div class="card-body small">
                <ul class="mb-0 ps-3">
                    <li><strong>10.</strong> {{ $report['basis'] === 'due' ? 'Rent due in the year (payments reported "not received" are left out).' : 'Rent actually received in the year.' }} Switch the basis above if you file on the other one.</li>
                    <li><strong>5.1 / 12.</strong> Building cost without the land, times your share; allowance = cost × the code's rate, stopped once the building is written off. Extra tenants on the same property get cost €1, as the form asks.</li>
                    <li><strong>13.</strong> Expenses recorded under the category "Loan interest".</li>
                    <li><strong>11, 14, 15, 16</strong> are left for you: rent abroad is not part of this page, and withholdings come from the tenant's certificate.</li>
                    <li>Amounts in other currencies use today's rates (Settings &gt; Currencies &amp; FX). Figures are prepared for checking, not tax advice.</li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h6 class="mb-0"><i class="bi bi-globe me-1"></i> Not included</h6></div>
            <div class="card-body small">
                @forelse ($report['excluded'] as $x)
                    <div class="feed-row">
                        <div class="min-w-0"><div class="fw-semibold text-truncate">{{ $x['asset'] }}</div><div class="text-muted">{{ $x['reason'] }}</div></div>
                        <div class="text-end"><span class="badge text-bg-secondary">{{ $x['country'] ?: 'no country' }}</span></div>
                    </div>
                @empty
                    <div class="text-muted">{{ $report['rows'] ? 'Every property with rent in '.$report['year'].' is in Cyprus.' : 'No other properties had rent in '.$report['year'].'.' }}</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
