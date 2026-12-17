{{-- Before first paint: mode (data-bs-theme) and design (data-design). Included by every <head>. --}}
@php $designPreference = auth()->user()?->design; @endphp
<script>
    // Before first paint: mode (data-bs-theme) and design (data-design). The server's
    // saved design wins over localStorage so a new device gets the user's choice.
    (function () {
        var root = document.documentElement, server = @json($designPreference ?? null), design = '', mode = null;
        try {
            mode = localStorage.getItem('theme');
            design = server !== null ? server : (localStorage.getItem('design') || '');
            if (server !== null) localStorage.setItem('design', server);
        } catch (e) { design = server || ''; }
        root.setAttribute('data-bs-theme', mode === 'light' || mode === 'dark' ? mode : 'dark');
        if (design === 'glass') root.setAttribute('data-design', 'glass');
    })();
</script>
