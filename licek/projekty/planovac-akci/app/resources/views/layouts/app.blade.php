<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        {{-- Noční režim se nastaví dřív, než se stránka vykreslí, aby neproblikla. --}}
        <script>try { if (localStorage.getItem('prijdu-night')) document.documentElement.classList.add('night'); } catch (e) {}</script>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=jersey-25:400|inter:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-ink">
        <div class="flex min-h-screen flex-col">
            @include('layouts.navigation')

            @isset($header)
                <header>
                    <div class="mx-auto max-w-6xl px-4 pt-8 sm:px-6 lg:px-8 [&_h2]:text-5xl">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="flex-1">
                {{ $slot }}
            </main>

            <footer class="mx-auto w-full max-w-6xl px-4 pb-10 sm:px-6 lg:px-8">
                <div class="flex flex-wrap justify-between gap-4 border-t-4 border-dotted border-ink pt-5 text-sm text-muted">
                    <span>© {{ date('Y') }} Jiří Licek · školní projekt</span>
                    <span class="flex flex-wrap gap-x-5 gap-y-1">
                        <a class="text-ink underline" href="{{ route('about') }}">O aplikaci</a>
                        <a class="text-ink underline" href="{{ route('about') }}#pravidla">Pravidla SLV</a>
                        <a class="text-ink underline" href="{{ route('about') }}#udaje">Tvoje údaje</a>
                        <a class="text-ink underline" href="{{ route('chain.index') }}">Řetězec</a>
                    </span>
                </div>
            </footer>
        </div>
    </body>
</html>
