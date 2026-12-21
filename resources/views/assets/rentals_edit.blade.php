@extends('layouts.app')

@section('content')
<div class="row">
    <div class="col-12 col-lg-8">

        @if($increaseDue = \App\Support\RentIncrease::due($rental))
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-graph-up-arrow me-1"></i> Rent increase due {{ $increaseDue->format('d/m/Y') }}</div>
            <div class="card-body">
                <p class="mb-2">
                    The contract allows {{ rtrim(rtrim(number_format((float) $rental->rent_increase_pct, 2), '0'), '.') }}% on
                    {{ $rental->currency }} {{ number_format((float) $rental->amount, 2) }}{{ $rental->isInstallments() ? ' a year' : ' a month' }}.
                    Open payments from that date get the new amount; earlier ones keep theirs.
                </p>
                <form method="POST" action="{{ route('assets.rentals.increase', $rental) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-sm-6">
                        <label class="form-label" for="newAmount">New amount ({{ $rental->currency }}{{ $rental->isInstallments() ? ', year total' : ', per month' }})</label>
                        <input id="newAmount" type="number" step="0.01" min="0.01" name="new_amount" required
                               value="{{ old('new_amount', number_format(\App\Support\RentIncrease::proposed($rental), 2, '.', '')) }}"
                               class="form-control @error('new_amount', 'increase') is-invalid @enderror">
                        @error('new_amount', 'increase') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-sm-auto"><button class="btn btn-primary">Apply increase</button></div>
                    <div class="col-12 form-text">Change it if part of the amount does not increase, such as communal charges.</div>
                </form>
            </div>
        </div>
        @endif

        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <div>
                    <h5 class="mb-0">Edit agreement</h5>
                    <small class="text-muted">Monthly amount applies to every month overlapped by this agreement.</small>
                </div>
                <a href="{{ route('assets.rentals.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i>
                </a>
            </div>

            <div class="card-body">
                <form method="POST" action="{{ route('assets.rentals.update', $rental) }}" class="row g-2">
                    @csrf
                    @method('PUT')

                    <div class="col-md-6">
                        <label class="form-label">Property</label>
                        <select name="asset_id" class="form-select @error('asset_id') is-invalid @enderror" required>
                            @foreach($assets as $a)
                            <option value="{{ $a->id }}" @selected((int)old('asset_id', $rental->asset_id) === (int)$a->id)>{{ $a->name }}</option>
                            @endforeach
                        </select>
                        @error('asset_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Tenant</label>
                        <select name="tenant_id" class="form-select @error('tenant_id') is-invalid @enderror">
                            <option value="">— Select tenant —</option>
                            @foreach(($tenants ?? []) as $tenant)
                                <option value="{{ $tenant->id }}" @selected((string) old('tenant_id', $rental->tenant_id) === (string) $tenant->id)>{{ $tenant->name }}</option>
                            @endforeach
                        </select>
                        @error('tenant_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">…or type a name</label>
                        <input type="text" name="tenant_name" class="form-control @error('tenant_name') is-invalid @enderror"
                               value="{{ old('tenant_name', $rental->tenant_name) }}">
                        @error('tenant_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Agreement Start Date</label>
                        <input type="date" name="agreement_start_date" class="form-control @error('agreement_start_date') is-invalid @enderror"
                               value="{{ old('agreement_start_date', optional($rental->agreement_start_date)->format('Y-m-d')) }}" required>
                        @error('agreement_start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Agreement End Date</label>
                        <input type="date" name="agreement_end_date" class="form-control @error('agreement_end_date') is-invalid @enderror"
                               value="{{ old('agreement_end_date', optional($rental->agreement_end_date)->format('Y-m-d')) }}">
                        @error('agreement_end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Active</label>
                        <select name="is_active" class="form-select @error('is_active') is-invalid @enderror" required>
                            <option value="1" @selected((string)old('is_active', $rental->is_active ? '1' : '0') === '1')>Yes</option>
                            <option value="0" @selected((string)old('is_active', $rental->is_active ? '1' : '0') === '0')>No</option>
                        </select>
                        @error('is_active') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Rent Type</label>
                        <select name="rent_type" class="form-select @error('rent_type') is-invalid @enderror" required>
                            @foreach(['Airbnb','Long-term','Other'] as $t)
                            <option value="{{ $t }}" @selected(old('rent_type', $rental->rent_type ?: 'Long-term') === $t)>{{ $t }}</option>
                            @endforeach
                        </select>
                        @error('rent_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Channel</label>
                        <input name="channel" class="form-control @error('channel') is-invalid @enderror"
                               value="{{ old('channel', $rental->channel) }}">
                        @error('channel') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    @include('assets._schedule_fields', ['rental' => $rental])
                    @include('assets._terms_fields', ['rental' => $rental])

                    <div class="col-md-4">
                        <label class="form-label">Currency</label>
                        <select name="currency" class="form-select @error('currency') is-invalid @enderror" required>
                            @foreach(\App\Support\Fx::currencies() as $c)
                            <option value="{{ $c }}" @selected(old('currency', $rental->currency) === $c)>{{ $c }}</option>
                            @endforeach
                        </select>
                        @error('currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $rental->notes) }}</textarea>
                        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                        <a href="{{ route('assets.rentals.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        <button class="btn btn-primary"><i class="bi bi-save"></i> Save Changes</button>
                    </div>

                </form>
            </div>
        </div>

    </div>
</div>
@endsection
