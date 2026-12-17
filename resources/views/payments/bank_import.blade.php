@extends('layouts.app')
@section('title', 'Match bank statement')

@section('content')
<div class="page-head">
    <div>
        <h1>Match bank statement</h1>
        <div class="sub">Upload a CSV export of your bank account. Incoming amounts are matched against open rent; you confirm what is right.</div>
    </div>
    <a href="{{ route('payments.unconfirmed') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Rent check</a>
</div>

@if(! $rows)
    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('payments.bankImport.upload') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-6">
                    <label class="form-label" for="bankFile">Statement (CSV) *</label>
                    <input id="bankFile" type="file" name="file" accept=".csv,text/csv,.txt" class="form-control @error('file') is-invalid @enderror" required>
                    @error('file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="bankCur">Account currency</label>
                    <select id="bankCur" name="currency" class="form-select">
                        @foreach($currencies as $c)<option value="{{ $c }}" @selected($c === $base)>{{ $c }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary" data-loading-text="Reading…"><i class="bi bi-upload me-1"></i> Read statement</button>
                </div>
                <div class="col-12 form-text">
                    Any export with a header row works: a date column plus either an amount column or credit / debit columns
                    (English or Greek labels). Only money coming in is used. The file is not stored.
                </div>
            </form>
        </div>
    </div>
@else
    @php $suggested = collect($rows)->whereNotNull('suggested')->count(); @endphp
    <form method="POST" action="{{ route('payments.bankImport.confirm') }}">
        @csrf
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <span><i class="bi bi-bank me-1"></i> {{ count($rows) }} incoming {{ count($rows) === 1 ? 'payment' : 'payments' }} · {{ $suggested }} matched</span>
                <small class="text-muted">Pick the rent each line pays, or leave it on "Not rent".</small>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th scope="col">Date</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-end">Amount</th>
                        <th scope="col" style="min-width: 22rem;">Rent it pays</th>
                    </tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        <tr class="{{ $r['suggested'] ? '' : 'text-muted' }}">
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($r['date'])->format('d/m/Y') }}</td>
                            <td class="small">{{ $r['description'] ?: '—' }}</td>
                            <td class="text-end text-nowrap">{{ $r['currency'] }} {{ number_format($r['amount'], 2) }}</td>
                            <td>
                                <select name="match[{{ $r['index'] }}]" class="form-select form-select-sm" aria-label="Rent paid by this line">
                                    <option value="">Not rent</option>
                                    @foreach($r['candidates'] as $c)
                                        <option value="{{ $c['id'] }}" @selected($c['id'] === $r['suggested'])>{{ $c['label'] }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex flex-wrap gap-2 justify-content-end">
                <button type="submit" form="discardBank" class="btn btn-outline-secondary">Discard</button>
                <button type="submit" class="btn btn-primary" data-loading-text="Confirming…"><i class="bi bi-check2-all me-1"></i> Confirm selected as received</button>
            </div>
        </div>
    </form>
    <form id="discardBank" method="POST" action="{{ route('payments.bankImport.discard') }}">@csrf @method('DELETE')</form>
@endif
@endsection
