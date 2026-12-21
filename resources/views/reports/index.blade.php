@extends('layouts.app')

@section('content')
@php
    $m = fn ($n) => $base.' '.number_format((float) $n, 2);
    $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
@endphp

<div class="page-head">
    <div>
        <h1>Profit &amp; loss {{ $year }}</h1>
        <div class="sub">@if($property)<a href="{{ route('assets.show', $property) }}">{{ $property->name }}</a>. @endif{{ $basis === 'due' ? 'Rent received, placed in the month it was due,' : 'Rent actually received' }} minus expenses{{ $multiCurrency ? ', converted to '.$base : '' }}.</div>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap min-w-0 mw-100">
        <form method="GET" action="{{ route('reports.index') }}" class="d-flex gap-2 align-items-center flex-wrap min-w-0 mw-100">
            <label class="visually-hidden" for="reportProperty">Property</label>
            <select id="reportProperty" name="property" class="form-select form-select-sm w-auto mw-100" onchange="this.form.submit()">
                <option value="">All properties</option>
                @foreach($properties as $id => $name)
                    <option value="{{ $id }}" @selected($property?->id === $id)>{{ \Illuminate\Support\Str::limit($name, 45) }}</option>
                @endforeach
            </select>
            <label class="text-muted small mb-0" for="reportYear">Year</label>
            <select id="reportYear" name="year" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                @endforeach
            </select>
            <label class="visually-hidden" for="reportBasis">Count rent by</label>
            <select id="reportBasis" name="basis" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <option value="received" @selected($basis !== 'due')>By date received</option>
                <option value="due" @selected($basis === 'due')>By month due</option>
            </select>
        </form>
        <a href="{{ route('reports.export', array_filter(['year' => $year, 'basis' => $basis, 'property' => $property?->id])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i> CSV</a>
        @if($property)
        <a href="{{ route('reports.yearEnd', ['year' => $year, 'basis' => $basis, 'property' => $property->id]) }}" class="btn btn-sm btn-outline-secondary"
           title="PDF summary, CSV files and receipts in one ZIP"><i class="bi bi-file-earmark-zip me-1"></i> Year-end pack</a>
        @else
        <div class="dropdown">
            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                <i class="bi bi-file-earmark-zip me-1"></i> Year-end pack
            </button>
            <form method="GET" action="{{ route('reports.yearEnd') }}" class="dropdown-menu dropdown-menu-end p-3" style="min-width: 250px;">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="basis" value="{{ $basis }}">
                <input type="hidden" name="pick" value="1">
                <fieldset>
                    <legend class="fs-6 fw-semibold mb-2">Properties in</legend>
                    @foreach($countries as $country => $count)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="countries[]" value="{{ $country }}" id="packCountry{{ $loop->index }}" @checked(in_array($country, $defaultCountries, true))>
                            <label class="form-check-label" for="packCountry{{ $loop->index }}">{{ $country }} <span class="text-muted small">({{ $count }})</span></label>
                        </div>
                    @endforeach
                </fieldset>
                <div class="small text-muted my-2">PDF summary, CSV files and receipts for {{ $year }} in one ZIP.</div>
                <button class="btn btn-sm btn-primary w-100"><i class="bi bi-download me-1"></i> Download</button>
            </form>
        </div>
        @endif
    </div>
</div>

@if(! empty($unknownCurrencies))
    <div class="alert alert-warning">
        No FX rate configured for <strong>{{ implode(', ', $unknownCurrencies) }}</strong>, so those amounts are excluded.
        @can('manage_fx_rates')<a href="{{ route('settings.currencies.edit') }}" class="alert-link">Add rates</a>.@endcan
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3"><x-stat icon="bi-arrow-down-left-circle" label="Income" :value="$m($totals['income'])" tone="success" /></div>
    <div class="col-12 col-sm-6 col-xl-3"><x-stat icon="bi-arrow-up-right-circle" label="Expenses" :value="$m($totals['expenses'])" tone="danger" /></div>
    <div class="col-12 col-sm-6 col-xl-3"><x-stat icon="bi-piggy-bank" label="Net" :value="$m($totals['net'])" :tone="$totals['net'] < 0 ? 'danger' : 'info'" /></div>
    <div class="col-12 col-sm-6 col-xl-3">
        <x-stat icon="bi-percent" label="Rent collected"
                :value="$collection['rate'] !== null ? $collection['rate'].' %' : '—'"
                :sub="$collection['expected'] > 0 ? $m($collection['collected']).' of '.$m($collection['expected']).' due' : 'No rent due this year'"
                :tone="$collection['rate'] !== null && $collection['rate'] < 90 ? 'warning' : ''" />
    </div>
</div>

<div class="row g-3">
    @unless($property)
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-buildings me-1"></i> Per property</div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th scope="col">Property</th>
                        <th scope="col" class="text-end">Income</th>
                        <th scope="col" class="text-end">Expenses</th>
                        <th scope="col" class="text-end">Net</th>
                    </tr></thead>
                    <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td class="fw-medium">@if(! $property && $properties->has($row['asset_id']))<a href="{{ route('reports.index', ['year' => $year, 'basis' => $basis, 'property' => $row['asset_id']]) }}">{{ $row['asset'] }}</a>@else{{ $row['asset'] }}@endif</td>
                            <td class="text-end">{{ number_format($row['income'], 2) }}</td>
                            <td class="text-end">{{ number_format($row['expenses'], 2) }}</td>
                            <td class="text-end fw-semibold {{ $row['net'] < 0 ? 'text-danger' : '' }}">{{ number_format($row['net'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No properties yet.</td></tr>
                    @endforelse
                    </tbody>
                    <tfoot><tr class="fw-semibold">
                        <td>Total</td>
                        <td class="text-end">{{ number_format($totals['income'], 2) }}</td>
                        <td class="text-end">{{ number_format($totals['expenses'], 2) }}</td>
                        <td class="text-end {{ $totals['net'] < 0 ? 'text-danger' : '' }}">{{ number_format($totals['net'], 2) }}</td>
                    </tr></tfoot>
                </table>
            </div>
        </div>
    </div>

    @endunless

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar3 me-1"></i> By month</div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Month</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Expenses</th><th scope="col" class="text-end">Net</th></tr></thead>
                    <tbody>
                    @foreach($months as $i => $mo)
                        @php $net = $mo['income'] - $mo['expenses']; $empty = $mo['income'] == 0 && $mo['expenses'] == 0; @endphp
                        <tr class="{{ $empty ? 'text-muted' : '' }}">
                            <td>{{ $monthNames[$i - 1] }}</td>
                            <td class="text-end">{{ $empty ? '—' : number_format($mo['income'], 2) }}</td>
                            <td class="text-end">{{ $empty ? '—' : number_format($mo['expenses'], 2) }}</td>
                            <td class="text-end {{ $net < 0 ? 'text-danger' : '' }}">{{ $empty ? '—' : number_format($net, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if($property)
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-cash-coin me-1"></i> Rent received</div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">For</th><th scope="col">Tenant</th><th scope="col">Received</th><th scope="col" class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @forelse($rentLines as $p)
                        <tr>
                            <td>{{ $p->periodLabel() }}</td>
                            <td>{{ $p->tenantName() ?? '—' }}</td>
                            <td class="text-nowrap">{{ $p->paid_date?->format('d M Y') ?? '—' }}</td>
                            <td class="text-end text-nowrap">{{ $p->currency }} {{ number_format((float) $p->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No rent for {{ $year }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-receipt me-1"></i> Expenses</div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Date</th><th scope="col">Category</th><th scope="col">Details</th><th scope="col" class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @forelse($expenseLines as $e)
                        <tr>
                            <td class="text-nowrap">{{ $e->spent_on->format('d M Y') }}</td>
                            <td>{{ $e->category }}</td>
                            <td>{{ implode(' · ', array_filter([$e->vendor, $e->description])) ?: '—' }}</td>
                            <td class="text-end text-nowrap">{{ $e->currency }} {{ number_format((float) $e->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No expenses in {{ $year }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    {{-- Yield --}}
    @php $pct = fn ($v) => $v === null ? '—' : number_format($v, 2).'%'; $amt = fn ($v) => $v === null ? '—' : number_format($v, 0); @endphp
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <span><i class="bi bi-percent me-1"></i> Yield</span>
                <small class="text-muted">Gross: rent contracted today for a full year. Net: {{ $year }}'s income minus expenses. In {{ $base }}, whole property.</small>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th scope="col">Property</th>
                        <th scope="col" class="text-end">Purchase price</th>
                        <th scope="col" class="text-end">Valuation</th>
                        <th scope="col" class="text-end">Rent / year</th>
                        <th scope="col" class="text-end">Gross on price</th>
                        <th scope="col" class="text-end">Gross on valuation</th>
                        <th scope="col" class="text-end">Net {{ $year }}</th>
                        <th scope="col" class="text-end">Net on price</th>
                    </tr></thead>
                    <tbody>
                    @forelse($yield['rows'] as $y)
                        <tr>
                            <td class="fw-medium">{{ $y['asset'] }}</td>
                            <td class="text-end">{{ $amt($y['price']) }}</td>
                            <td class="text-end">{{ $amt($y['valuation']) }}@if($y['valued_on'])<span class="text-muted small"> ({{ $y['valued_on'] }})</span>@endif</td>
                            <td class="text-end">{{ $y['contracted'] > 0 ? $amt($y['contracted']) : '—' }}</td>
                            <td class="text-end fw-semibold">{{ $y['contracted'] > 0 ? $pct($y['gross_on_price']) : '—' }}</td>
                            <td class="text-end">{{ $y['contracted'] > 0 ? $pct($y['gross_on_valuation']) : '—' }}</td>
                            <td class="text-end {{ $y['net'] < 0 ? 'text-danger' : '' }}">{{ $y['net'] != 0 ? $amt($y['net']) : '—' }}</td>
                            <td class="text-end {{ $y['net'] < 0 ? 'text-danger' : '' }}">{{ $y['net'] != 0 ? $pct($y['net_on_price']) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Add purchase prices to the properties to see yields.</td></tr>
                    @endforelse
                    </tbody>
                    @if($yield['rows'] && ! $property)
                    <tfoot><tr class="fw-semibold">
                        <td>Portfolio <span class="text-muted small fw-normal">(properties with a price)</span></td>
                        <td class="text-end">{{ $amt($yield['totals']['price']) }}</td>
                        <td></td>
                        <td class="text-end">{{ $amt($yield['totals']['contracted']) }}</td>
                        <td class="text-end">{{ $pct($yield['totals']['gross_on_price']) }}</td>
                        <td class="text-end">{{ $pct($yield['totals']['gross_on_valuation']) }}</td>
                        <td class="text-end">{{ $amt($yield['totals']['net']) }}</td>
                        <td class="text-end">{{ $pct($yield['totals']['net_on_price']) }}</td>
                    </tr></tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
