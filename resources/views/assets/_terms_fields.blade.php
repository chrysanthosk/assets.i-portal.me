{{--
    Renewal, rent increase and deposit terms for an agreement form. Expects $rental (nullable).
    Posts: renews_automatically, notice_months, rent_increase_pct, rent_increase_every_months,
           deposit_amount, deposit_received_on, deposit_returned_on
--}}
@php
    $tid = 'terms'.($rental?->id ?? 'new');
    $val = fn (string $k) => old($k, $rental?->{$k} instanceof \Carbon\CarbonInterface ? $rental->{$k}->toDateString() : $rental?->{$k});
@endphp

<div class="col-12"><div class="small text-muted fw-semibold mt-2">Renewal and rent increase</div></div>

<div class="col-md-3">
    <input type="hidden" name="renews_automatically" value="0">
    <div class="form-check mt-md-4">
        <input class="form-check-input" type="checkbox" id="{{ $tid }}_renews" name="renews_automatically" value="1"
               @checked((int) old('renews_automatically', $rental?->renews_automatically ? 1 : 0) === 1)>
        <label class="form-check-label" for="{{ $tid }}_renews">Renews automatically</label>
    </div>
    <div class="form-text">The end date moves on a year when the term is over.</div>
</div>
<div class="col-md-3">
    <label class="form-label" for="{{ $tid }}_notice">Notice (months)</label>
    <input id="{{ $tid }}_notice" type="number" min="0" max="24" name="notice_months" value="{{ $val('notice_months') }}"
           class="form-control @error('notice_months') is-invalid @enderror" placeholder="e.g. 2">
    @error('notice_months') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="col-md-3">
    <label class="form-label" for="{{ $tid }}_pct">Rent increase %</label>
    <input id="{{ $tid }}_pct" type="number" step="0.01" min="0" max="100" name="rent_increase_pct" value="{{ $val('rent_increase_pct') }}"
           class="form-control @error('rent_increase_pct') is-invalid @enderror" placeholder="e.g. 8">
    @error('rent_increase_pct') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="col-md-3">
    <label class="form-label" for="{{ $tid }}_every">Every (months)</label>
    <input id="{{ $tid }}_every" type="number" min="1" max="120" name="rent_increase_every_months" value="{{ $val('rent_increase_every_months') }}"
           class="form-control @error('rent_increase_every_months') is-invalid @enderror" placeholder="e.g. 24">
    @error('rent_increase_every_months') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="col-12"><div class="small text-muted fw-semibold mt-2">Security deposit</div></div>

<div class="col-md-4">
    <label class="form-label" for="{{ $tid }}_dep">Deposit amount <span class="text-muted small">(in the agreement's currency)</span></label>
    <input id="{{ $tid }}_dep" type="number" step="0.01" min="0" name="deposit_amount" value="{{ $val('deposit_amount') }}"
           class="form-control @error('deposit_amount') is-invalid @enderror">
    @error('deposit_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $tid }}_deprec">Received on</label>
    <input id="{{ $tid }}_deprec" type="date" name="deposit_received_on" value="{{ $val('deposit_received_on') }}"
           class="form-control @error('deposit_received_on') is-invalid @enderror">
    @error('deposit_received_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="col-md-4">
    <label class="form-label" for="{{ $tid }}_depret">Returned on</label>
    <input id="{{ $tid }}_depret" type="date" name="deposit_returned_on" value="{{ $val('deposit_returned_on') }}"
           class="form-control @error('deposit_returned_on') is-invalid @enderror">
    @error('deposit_returned_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
