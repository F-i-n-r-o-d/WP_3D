{{-- Green success message set by a controller with ->with('status', '...'). --}}
@if (session('status'))
    <div {{ $attributes->merge(['class' => 'p-4 bg-green-100 text-green-800 text-sm rounded-md']) }}>{{ session('status') }}</div>
@endif
