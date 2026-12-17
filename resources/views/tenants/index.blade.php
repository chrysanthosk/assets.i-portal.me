@extends('layouts.app')

@section('content')
<div class="row">
    <div class="col-12">

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <h5 class="mb-0">Tenants</h5>
                    <small class="text-muted">People renting your properties</small>
                </div>
                <form method="POST" action="{{ route('tenants.sync') }}" class="ms-auto"
                      onsubmit="return confirm('Link agreements to tenants and read missing contact details from the filed contracts?');">
                    @csrf
                    <button class="btn btn-sm btn-outline-primary" data-loading-text="Reading contracts…" title="Create/link tenants from agreements and fill email, phone and ID from the contract PDFs">
                        <i class="bi bi-file-earmark-arrow-down me-1"></i> Fill from contracts
                    </button>
                </form>
                <form method="GET" action="{{ route('tenants.index') }}" class="d-flex gap-2 align-items-center">
                    <input type="text" name="q" value="{{ $q }}" class="form-control form-control-sm"
                           placeholder="Search name / email / phone" aria-label="Search tenants">
                    <button class="btn btn-sm btn-outline-secondary" aria-label="Search"><i class="bi bi-search"></i></button>
                </form>
            </div>

            <div class="card-body">

                @if ($fillRunning)
                    <div class="alert alert-info d-flex align-items-center gap-2" role="status">
                        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                        Reading contact details from the contracts… refresh this page in a minute.
                    </div>
                @elseif (is_array($fillLast))
                    <div class="alert {{ $fillLast['errors'] ? 'alert-warning' : 'alert-secondary' }}" role="status">
                        Last “Fill from contracts” ({{ \Illuminate\Support\Carbon::parse($fillLast['finished_at'])->diffForHumans() }}):
                        {{ $fillLast['filled'] }} tenant(s) filled.
                        @if ($fillLast['errors'])
                            <ul class="mb-0 mt-1 small">
                                @foreach ($fillLast['errors'] as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                {{-- Add new --}}
                <form method="POST" action="{{ route('tenants.store') }}" class="row g-3 mb-4">
                    @csrf
                    <div class="col-12"><h6 class="mb-0">Add Tenant</h6><hr class="mt-1"></div>

                    <div class="col-md-4">
                        <label class="form-label">Name *</label>
                        <input type="text" name="name" value="{{ old('name') }}"
                               class="form-control @error('name') is-invalid @enderror" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" value="{{ old('email') }}"
                               class="form-control @error('email') is-invalid @enderror">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" value="{{ old('phone') }}"
                               class="form-control @error('phone') is-invalid @enderror">
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">ID / Passport No.</label>
                        <input type="text" name="id_number" value="{{ old('id_number') }}"
                               class="form-control @error('id_number') is-invalid @enderror">
                        @error('id_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" value="{{ old('notes') }}"
                               class="form-control @error('notes') is-invalid @enderror">
                        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Tenant</button>
                    </div>
                </form>

                {{-- Existing --}}
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <th scope="col"ead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Email</th>
                            <th scope="col">Phone</th>
                            <th scope="col">ID No.</th>
                            <th scope="col">Agreements</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($tenants as $t)
                        <tr>
                            @php $fid = 'tenant-'.$t->id; @endphp
                            <td><input type="text" name="name" form="{{ $fid }}" value="{{ $t->name }}" class="form-control form-control-sm" aria-label="Name" required></td>
                            <td><input type="email" name="email" form="{{ $fid }}" value="{{ $t->email }}" class="form-control form-control-sm" aria-label="Email"></td>
                            <td><input type="text" name="phone" form="{{ $fid }}" value="{{ $t->phone }}" class="form-control form-control-sm" aria-label="Phone"></td>
                            <td><input type="text" name="id_number" form="{{ $fid }}" value="{{ $t->id_number }}" class="form-control form-control-sm" aria-label="ID number"></td>
                            <td><span class="badge text-bg-secondary">{{ $t->rentals_count }}</span></td>
                            <td class="text-end text-nowrap">
                                <form method="POST" action="{{ route('tenants.update', $t) }}" id="{{ $fid }}" class="d-inline">
                                    @csrf @method('PUT')
                                    <button class="btn btn-sm btn-outline-primary" aria-label="Save tenant"><i class="bi bi-save"></i></button>
                                </form>
                                    <form method="POST" action="{{ route('tenants.destroy', $t) }}" class="d-inline"
                                          onsubmit="return confirm('Delete tenant {{ addslashes($t->name) }}? Their rentals keep the recorded name.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" aria-label="Delete tenant"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">
                            @if($q) No tenants match “{{ $q }}”. @else No tenants yet — add one above. @endif
                        </td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-2 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <small class="text-muted">{{ $tenants->total() }} total</small>
                    {{ $tenants->links() }}
                </div>

            </div>
        </div>

    </div>
</div>
@endsection
