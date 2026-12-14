@php $themeLock = $themeLock ?? null; @endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#040f0b">
<meta name="color-scheme" content="{{ $themeLock === 'light' ? 'light' : ($themeLock ? 'dark' : 'dark light') }}">
<meta name="description" content="{{ \App\Models\Setting::get('site_tagline') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ $siteName ?? 'AstoOne' }}">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ $siteName ?? 'AstoOne' }}</title>
{{-- Tema dipasang sebelum CSS dimuat agar tidak berkedip. Pilihan disimpan di HP: system | light | dark | night. --}}
<script>
    (function () {
        var d = document.documentElement, lock = @js($themeLock), mode = 'system';
        try { mode = localStorage.getItem('astoone.theme') || 'system'; } catch (e) {}
        var sys = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
        var theme = lock || (mode === 'system' ? sys : mode);
        if (['light', 'dark', 'night'].indexOf(theme) < 0) theme = 'dark';
        d.setAttribute('data-theme', theme);
        d.setAttribute('data-theme-mode', lock ? 'lock' : mode);
        var bar = document.querySelector('meta[name="theme-color"]');
        if (bar) bar.setAttribute('content', { light: '#f0f6f3', dark: '#040f0b', night: '#000000' }[theme]);
    })();
</script>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/favicon.png" type="image/png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
@vite(['resources/css/app.css', 'resources/js/app.js'])
