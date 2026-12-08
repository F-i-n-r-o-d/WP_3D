@php
    $tones = ['bg-lemon', 'bg-lilac', 'bg-peach', 'bg-mint', 'bg-sky2'];
    $tone = $tones[$event->id % count($tones)];
    $count = $event->participantCount();
    $fill = min(100, (int) round($count / max(1, $event->capacity) * 100));
    $minMark = min(100, (int) round($event->min_participants / max(1, $event->capacity) * 100));
    $months = ['led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'];
@endphp
<a href="{{ route('events.show', $event) }}" class="group flex flex-col rounded-4xl {{ $tone }} p-5 transition duration-200 hover:-translate-y-1 hover:shadow-lg">
    <div class="flex items-center justify-between">
        <span class="rounded-full bg-white/80 px-3 py-1 text-xs font-bold">{{ $event->starts_at->format('j.') }} {{ $months[$event->starts_at->month - 1] }} · {{ $event->starts_at->format('H:i') }}</span>
        <span class="rounded-full bg-ink/10 px-3 py-1 text-xs font-semibold">{{ $event->statusLabel() }}</span>
    </div>

    <h3 class="mt-5 line-clamp-2 text-2xl font-extrabold leading-tight tracking-tight">{{ $event->title }}</h3>
    <p class="mt-1 truncate text-sm text-ink/60">{{ $event->location }}</p>

    <div class="mt-5">
        <div class="mb-1.5 flex justify-between text-xs font-semibold">
            <span>{{ $count }}/{{ $event->capacity }} lidí</span>
            <span>
                @if ($event->isFull()) Plno
                @elseif ($event->missingCount() > 0) chybí {{ $event->missingCount() }}
                @else minimum ✓
                @endif
            </span>
        </div>
        <div class="relative h-1.5 rounded-full bg-ink/10">
            <div class="h-1.5 rounded-full bg-ink" style="width: {{ $fill }}%"></div>
            <div class="absolute -top-1 h-3.5 w-0.5 rounded bg-ink/40" style="left: {{ $minMark }}%"></div>
        </div>
    </div>

    <div class="mt-auto flex items-center justify-between pt-5">
        <div class="flex -space-x-2">
            @foreach ($event->participants->take(4) as $p)
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-xs font-bold ring-2 ring-white/60">{{ mb_substr($p->name, 0, 1) }}</span>
            @endforeach
            @if ($count > 4)
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-ink text-xs font-bold text-white">+{{ $count - 4 }}</span>
            @endif
        </div>
        <span class="rounded-full bg-ink px-3 py-1.5 text-xs font-bold text-white">{{ $event->deposit ? $event->deposit.' SLV' : 'bez kauce' }}</span>
    </div>
</a>
