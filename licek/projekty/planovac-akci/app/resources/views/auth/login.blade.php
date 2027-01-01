<x-guest-layout>
    <h1 class="mb-6 text-5xl">Přihlášení</h1>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-5">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="mt-5">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="px-check" name="remember">
                <span class="ms-2 text-sm font-semibold">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
            @if (Route::has('password.request'))
                <a class="px-link text-sm" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="px-btn-red">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    <p class="mt-6 border-t-4 border-dotted border-ink/40 pt-5 text-sm text-muted">Nemáš účet? <a class="px-link" href="{{ route('register') }}">Zaregistruj se</a> a dostaneš 100 SLV.</p>
</x-guest-layout>
