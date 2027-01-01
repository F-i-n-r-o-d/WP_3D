<x-app-layout>
    <x-slot name="header"><h2>{{ __('Profile') }}</h2></x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl space-y-8 px-4 sm:px-6 lg:px-8">
            <div class="px-frame bg-white p-6 sm:p-8">
                @include('profile.partials.update-profile-information-form')
            </div>

            <div class="px-frame bg-white p-6 sm:p-8">
                @include('profile.partials.update-password-form')
            </div>

            <div class="px-frame bg-white p-6 sm:p-8">
                <div class="px-dither -mx-6 -mt-6 mb-6 h-4 bg-peach shadow-[inset_0_-4px_0_0_rgb(var(--c-ink))] sm:-mx-8 sm:-mt-8"></div>
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    </div>
</x-app-layout>
