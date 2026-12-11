@props(['theme' => true, 'content' => true])
@if ($theme)
    <script>
        (function() {
            try {
                const t = localStorage.getItem('examcell-theme');
                document.documentElement.classList.toggle('dark', t === 'dark' || (!t && matchMedia(
                    '(prefers-color-scheme: dark)').matches))
            } catch (e) {}
        })()
    </script>
@endif
@if($content)
<script>
    window.examcellContent = {{ \Illuminate\Support\Js::from(ui_frontend_content()) }};
</script>
@endif
<link rel="preload" href="/assets/fonts/Inter-Regular.woff" as="font" type="font/woff" crossorigin>
<link rel="preload" href="/assets/fonts/Inter-SemiBold.woff" as="font" type="font/woff" crossorigin>
@vite(['resources/css/app.css', 'resources/js/app.js'])
<x-brand-head />
<link rel="stylesheet" href="{{ route('ui.palette', ['v' => app(\App\Support\UiContent::class)->version()]) }}">
