<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        {{-- Sets the theme before the first paint, so dark mode does not flash light while the app loads (same rules as hooks/use-appearance.tsx). --}}
        <script>
            (function () {
                var wahl = 'system';
                try { wahl = localStorage.getItem('appearance') || 'system'; } catch (e) {}
                var dunkel = wahl === 'dark' || (wahl !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dunkel);
            })();
        </script>

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
