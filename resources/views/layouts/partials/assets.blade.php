<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<style>
    svg.cs-icon { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
</style>
<script>
    try {
        document.documentElement.classList.toggle('dark', localStorage.getItem('campus-space-theme') === 'dark');
    } catch {}
</script>
@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@else
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap">
    <style>@layer theme, base, components, utilities;
        {!! file_get_contents(resource_path('css/campus-space.css')) !!}</style>
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.1.11"></script>
    <style type="text/tailwindcss">{!! file_get_contents(resource_path('css/theme.css')) !!}</style>
@endif
