@extends('layouts.app')

@section('content')
<div class="row">
    <div class="col-12">

        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <div>
                    <h5 class="mb-0">Agreements</h5>
                    <small class="text-muted">One per tenancy or management contract; payments are generated from the schedule.</small>
                </div>
                @can('manage_asset_rentals')
                    <a href="{{ route('assets.rentals.import.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-arrow-up me-1"></i> Import contract</a>
                @endcan
            </div>

            <div class="card-body">
                @if($depositsHeld)
                    <div class="mb-3 small">
                        <i class="bi bi-safe me-1"></i><span class="text-muted">Deposits held:</span>
                        @foreach($depositsHeld as $cur => $total)
                            <span class="badge text-bg-secondary ms-1">{{ $cur }} {{ number_format($total, 2) }}</span>
                        @endforeach
                        <span class="text-muted ms-1">to return when each tenancy ends.</span>
                    </div>
                @endif
                <form method="GET" action="{{ route('assets.rentals.index') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Filter by property</label>
                        <select name="asset_id" class="form-select">
                            <option value="">All properties</option>
                            @foreach($assets as $a)
                            <option value="{{ $a->id }}" @selected((int)$assetId === (int)$a->id)>{{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button class="btn btn-outline-secondary"><i class="bi bi-funnel"></i> Apply</button>
                    </div>
                </form>

                <hr>

                <h6 class="mb-2">Add agreement</h6>

                <form method="POST" action="{{ route('assets.rentals.storeOrUpdate') }}" class="row g-2">
                    @csrf

                    <div class="col-md-5">
                        <label class="form-label">Property</label>
                        <select name="asset_id" class="form-select @error('asset_id') is-invalid @enderror" required>
                            <option value="">Select property</option>
                            @foreach($assets as $a)
                            <option value="{{ $a->id }}" @selected((int)old('asset_id', $assetId) === (int)$a->id)>{{ $a->name }}</option>
                            @endforeach
                        </select>
                        @error('asset_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Tenant</label>
                        <select name="tenant_id" class="form-select @error('tenant_id') is-invalid @enderror">
                            <option value="">— Select tenant —</option>
                            @foreach(($tenants ?? []) as $tenant)
                                <option value="{{ $tenant->id }}" @selected((string) old('tenant_id') === (string) $tenant->id)>{{ $tenant->name }}</option>
                            @endforeach
                        </select>
                        @error('tenant_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">…or type a name</label>
                        <input type="text" name="tenant_name" class="form-control @error('tenant_name') is-invalid @enderror"
                               value="{{ old('tenant_name') }}" placeholder="e.g. John Smith">
                        @error('tenant_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Rent Type</label>
                        <select name="rent_type" class="form-select @error('rent_type') is-invalid @enderror" required>
                            @foreach(['Airbnb','Long-term','Other'] as $t)
                            <option value="{{ $t }}" @selected(old('rent_type','Long-term') === $t)>{{ $t }}</option>
                            @endforeach
                        </select>
                        @error('rent_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Agreement Start Date</label>
                        <input type="date" name="agreement_start_date" class="form-control @error('agreement_start_date') is-invalid @enderror"
                               value="{{ old('agreement_start_date') }}" required>
                        @error('agreement_start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Agreement End Date</label>
                        <input type="date" name="agreement_end_date" class="form-control @error('agreement_end_date') is-invalid @enderror"
                               value="{{ old('agreement_end_date') }}">
                        @error('agreement_end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Active</label>
                        <select name="is_active" class="form-select @error('is_active') is-invalid @enderror" required>
                            <option value="1" @selected((string)old('is_active','1') === '1')>Yes</option>
                            <option value="0" @selected((string)old('is_active','1') === '0')>No</option>
                        </select>
                        @error('is_active') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    @include('assets._schedule_fields', ['rental' => null])
                    @include('assets._terms_fields', ['rental' => null])

                    <div class="col-md-2">
                        <label class="form-label">Currency</label>
                        <select name="currency" class="form-select @error('currency') is-invalid @enderror" required>
                            @foreach(\App\Support\Fx::currencies() as $c)
                            <option value="{{ $c }}" @selected(old('currency','EUR') === $c)>{{ $c }}</option>
                            @endforeach
                        </select>
                        @error('currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Channel</label>
                        <input name="channel" class="form-control @error('channel') is-invalid @enderror"
                               value="{{ old('channel') }}" placeholder="Optional">
                        @error('channel') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Notes</label>
                        <input name="notes" class="form-control @error('notes') is-invalid @enderror" value="{{ old('notes') }}">
                        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary"><i class="bi bi-save"></i> Save Agreement</button>
                    </div>
                </form>

                <hr>

                <h6 class="mb-2">Agreements History</h6>

                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                        <tr>
                            <th scope="col">Property</th>
                            <th scope="col">Tenant</th>
                            <th scope="col">Type</th>
                            <th scope="col">Start</th>
                            <th scope="col">End</th>
                            <th scope="col">Active</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col" class="text-end">Deposit</th>
                            <th scope="col">Channel</th>
                            <th scope="col" class="text-end" style="width: 140px;">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($rentals as $r)
                        <tr>
                            <td class="fw-semibold">{{ $r->asset?->name }}</td>
                            <td>{{ $r->tenant_name ?: '—' }}</td>
                            <td>{{ $r->rent_type ?: '—' }}</td>
                            <td>{{ $r->agreement_start_date ? $r->agreement_start_date->format('Y-m-d') : '—' }}</td>
                            <td>{{ $r->agreement_end_date ? $r->agreement_end_date->format('Y-m-d') : '—' }}</td>
                            <td>
                                @if($r->is_active)
                                <span class="badge text-bg-success">Yes</span>
                                @else
                                <span class="badge text-bg-secondary">No</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $r->currency }} {{ number_format((float)$r->amount, 2) }}
                                <div class="small text-muted">{{ $r->isInstallments() ? count($r->installmentList()).' instalments / year' : ($r->paid_in_arrears ? 'monthly, in arrears' : 'monthly') }}</div></td>
                            <td class="text-end text-nowrap">
                                @if ((float) $r->deposit_amount > 0)
                                    {{ $r->currency }} {{ number_format((float) $r->deposit_amount, 2) }}
                                    <div class="small {{ $r->deposit_returned_on ? 'text-muted' : 'text-success' }}">
                                        {{ $r->deposit_returned_on ? 'returned '.$r->deposit_returned_on->format('Y-m-d') : 'held' }}
                                    </div>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $r->channel ?: '—' }}</td>

                            <td class="text-end">
                                @can('manage_asset_rentals')
                                <a href="{{ route('assets.rentals.edit', $r) }}" class="btn btn-sm btn-outline-primary me-1" aria-label="Edit agreement">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                @endcan

                                @can('manage_asset_rentals')
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger" aria-label="Delete agreement"
                                    data-bs-toggle="modal"
                                    data-bs-target="#deleteRentalModal"
                                    data-delete-url="{{ route('assets.rentals.destroy', $r) }}"
                                    data-delete-body="Delete agreement for <b>{{ e($r->asset?->name ?? 'Asset') }}</b>?">
                                    <i class="bi bi-trash"></i>
                                </button>
                                @endcan
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">No agreements yet.</td>
                        </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-3">
                    {{ $rentals->links() }}
                </div>

            </div>
        </div>

    </div>
</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteRentalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Delete Agreement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="deleteRentalBody">Are you sure?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" id="deleteRentalForm">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger">Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.getElementById('deleteRentalModal');
        if (!modal) return;

        modal.addEventListener('show.bs.modal', (event) => {
            const btn = event.relatedTarget;
            const url = btn.getAttribute('data-delete-url');
            const body = btn.getAttribute('data-delete-body') || 'Are you sure?';

            document.getElementById('deleteRentalBody').innerHTML = body;
            document.getElementById('deleteRentalForm').setAttribute('action', url);
        });
    });
</script>
@endsection
