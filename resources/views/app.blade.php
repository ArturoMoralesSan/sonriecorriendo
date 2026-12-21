<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- La aplicación utiliza exclusivamente el modo claro --}}
        <script>
            (function() {
                document.documentElement.classList.remove('dark');
                document.documentElement.classList.add('light');

                localStorage.setItem('appearance', 'light');
            })();
        </script>

        {{-- Fondo global permanente en modo claro --}}
        <style>
            html {
                background-color: #ffffff;
                color-scheme: light;
            }

            html.dark {
                background-color: #ffffff;
                color-scheme: light;
            }

            body {
                background-color: #ffffff;
            }
        </style>

        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
        <link rel="manifest" href="/site.webmanifest">

        @fonts

        @vite([
            'resources/css/app.css',
            'resources/js/app.ts',
            "resources/js/pages/{$page['component']}.vue"
        ])

        @php
            $appName = config('app.name', 'Laravel');
            $seo = $page['props']['seo'] ?? null;
            $seoTitle = filled($seo['title'] ?? null) ? "{$seo['title']} - {$appName}" : $appName;
            // Solo se indexan las páginas públicas que traen datos SEO.
            $seoIndex = is_array($seo);
        @endphp

        <x-inertia::head>
            <title>{{ $seoTitle }}</title>
        </x-inertia::head>

        @if ($seoIndex)
            <meta name="description" content="{{ $seo['description'] }}">
            <meta name="robots" content="index, follow">
            <link rel="canonical" href="{{ $seo['url'] }}">

            <meta property="og:site_name" content="{{ $appName }}">
            <meta property="og:locale" content="es_MX">
            <meta property="og:type" content="{{ $seo['type'] }}">
            <meta property="og:title" content="{{ $seoTitle }}">
            <meta property="og:description" content="{{ $seo['description'] }}">
            <meta property="og:url" content="{{ $seo['url'] }}">
            <meta property="og:image" content="{{ $seo['image'] }}">

            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:title" content="{{ $seoTitle }}">
            <meta name="twitter:description" content="{{ $seo['description'] }}">
            <meta name="twitter:image" content="{{ $seo['image'] }}">
        @else
            <meta name="robots" content="noindex, nofollow">
        @endif
    </head>

    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>