<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-init')
    @php $portalNameValue = \App\Models\PortalSetting::name(); @endphp
    <title>{{ $title ?? $portalNameValue }}</title>
    @include('partials.head-icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="auth-page">
    <div class="auth-card">
        <div class="d-flex align-items-center justify-content-center gap-2 mb-4">
            <span class="brand-mark brand-mark-lg"><x-brand-mark :size="22" /></span>
            <span class="fs-5 fw-semibold">{{ $portalNameValue }}</span>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')

        <div class="text-center mt-3">
            <button type="button" class="btn btn-link btn-sm text-muted" data-theme-toggle><i class="bi bi-sun me-1" data-theme-icon></i> Switch theme</button>
        </div>
    </div>
</div>
</body>
</html>
