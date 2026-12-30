<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) && $title ? $title . ' — ' . config('app.name', 'NUVYRA ERP') : config('app.name', 'NUVYRA ERP') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="nuvyra-guest-bg min-h-screen antialiased text-ink">
        <div class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
            <main class="w-full max-w-[420px]">
                {{ $slot }}
            </main>

            <footer class="mt-8 text-center text-xs text-ink-muted">
                &copy; {{ now()->year }} {{ config('app.name', 'NUVYRA ERP') }} &middot; Plataforma empresarial modular
            </footer>
        </div>

        @livewireScripts
    </body>
</html>
