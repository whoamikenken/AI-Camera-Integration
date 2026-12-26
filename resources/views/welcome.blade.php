<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Intelligent AI Camera Hub') }}</title>
        <link rel="icon" type="image/svg+xml" href="/images/pinnacle-icon.svg">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

        <!-- Pre-paint theme initialization to prevent FOUC -->
        <script>
            (function () {
                var key = 'camera_hub_theme';
                var mode = 'system';
                try {
                    var stored = window.localStorage.getItem(key);
                    if (stored === 'light' || stored === 'dark' || stored === 'system') {
                        mode = stored;
                    }
                } catch (e) {}
                var prefersDark = false;
                try {
                    prefersDark = !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
                } catch (e) {}
                var resolved = mode === 'system' ? (prefersDark ? 'dark' : 'light') : mode;
                var root = document.documentElement;
                root.classList.toggle('dark', resolved === 'dark');
                root.dataset.theme = resolved;
                root.dataset.themeMode = mode;
                root.style.colorScheme = resolved;
            })();
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100 min-h-screen antialiased transition-colors duration-150">
        <div id="app"></div>
    </body>
</html>
