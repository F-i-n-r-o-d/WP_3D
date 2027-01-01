<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <script>try { if (localStorage.getItem('prijdu-night')) document.documentElement.classList.add('night'); } catch (e) {}</script>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=jersey-25:400|inter:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-ink antialiased">
        <div class="flex min-h-screen flex-col items-center px-4 py-10 sm:justify-center">
            <a href="/" class="flex items-center gap-3">
                <x-px-icon name="logo" :size="44" />
                <span class="font-pixel text-5xl leading-none">Přijdu!</span>
            </a>

            <div class="px-frame px-pop mt-8 w-full bg-white p-6 sm:max-w-md sm:p-8">
                {{ $slot }}
            </div>

            <a href="{{ route('events.index') }}" class="px-link mt-6 text-sm">Zpět na akce</a>
        </div>
    </body>
</html>
