{{-- Simple landing page: app name and links to log in / register. --}}
<x-guest-layout>
    <h1 class="text-xl font-semibold text-gray-800 text-center">{{ config('app.name') }}</h1>
    <p class="mt-2 text-sm text-gray-600 text-center">Jednoduchá evidence docházky zaměstnanců.</p>

    <div class="mt-6 flex justify-center gap-3">
        @auth
            <a href="{{ route('dashboard') }}" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                {{ __('Dashboard') }}
            </a>
        @else
            <a href="{{ route('login') }}" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                {{ __('Log in') }}
            </a>
            <a href="{{ route('register') }}" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-md hover:bg-gray-50">
                {{ __('Register') }}
            </a>
        @endauth
    </div>
</x-guest-layout>
