@php
    $tones = ['bg-peach', 'bg-lilac', 'bg-mint', 'bg-sky2', 'bg-lemon'];
    $tone = $tones[$event->id % count($tones)];
    $count = $event->participantCount();
    $missing = $event->missingCount();
    $months = ['led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'];
    $weekdays = ['neděle', 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota'];
    $blocks = $event->capacity <= 16; // nad 16 míst by dílky byly moc drobné, použije se plný pruh
    $fill = min(100, (int) round($count / max(1, $event->capacity) * 100));
    $minMark = min(100, (int) round($event->min_participants / max(1, $event->capacity) * 100));
@endphp
<a href="{{ route('events.show', $event) }}" class="px-frame px-card px-pop flex flex-col bg-white text-ink" style="--n: {{ $n ?? 0 }}">
    <div class="px-dither {{ $tone }} flex h-[92px] items-center justify-between px-4 shadow-[inset_0_-4px_0_0_rgb(var(--c-ink))]">
        <div>
            <p class="font-pixel text-3xl leading-none">{{ $event->starts_at->format('H:i') }}</p>
            <p class="mt-1 text-xs font-semibold uppercase tracking-[0.1em]">{{ $weekdays[$event->starts_at->dayOfWeek] }}</p>
        </div>
        <div class="bg-[#FFFDF6] px-2.5 pb-1 pt-1.5 text-center leading-none text-[#1E1B3A] shadow-[0_0_0_2px_#1E1B3A]">
            <span class="font-pixel block text-[38px] leading-[0.9]">{{ $event->starts_at->format('j') }}</span>
            <span class="text-[11px] font-semibold uppercase tracking-[0.1em]">{{ $months[$event->starts_at->month - 1] }}</span>
        </div>
    </div>

    <div class="flex flex-1 flex-col gap-3.5 p-[18px] pt-4">
        <div>
            <h3 class="line-clamp-2 text-[19px] font-bold leading-tight">{{ $event->title }}</h3>
            <p class="mt-0.5 truncate text-sm text-muted">{{ $event->location }}</p>
        </div>

        <div>
            @if ($blocks)
                <div class="px-seats" role="img" aria-label="{{ $count }} z {{ $event->capacity }} míst">
                    @for ($k = 0; $k < $event->capacity; $k++)
                        <i style="--k: {{ $k }}" class="{{ $k < $count ? 'on' : '' }} {{ $k === $event->min_participants - 1 && $event->min_participants < $event->capacity ? 'min' : '' }}"></i>
                    @endfor
                </div>
            @else
                <div class="px-line relative h-3 bg-empty" role="img" aria-label="{{ $count }} z {{ $event->capacity }} míst">
                    <div class="h-3 bg-ink" style="width: {{ $fill }}%"></div>
                    <div class="absolute -top-1 h-5 w-[3px] bg-brand" style="left: {{ $minMark }}%"></div>
                </div>
            @endif
            <div class="mt-2 flex items-center justify-between text-[13px] text-muted">
                <span>
                    <b class="text-ink">{{ $count }}</b> z {{ $event->capacity }}
                    @if ($event->isFull()) · <span class="font-semibold text-ink">plno</span>
                    @elseif ($missing > 0) · <span class="font-semibold text-brand">chybí {{ $missing }}</span>
                    @endif
                </span>
                <span class="font-pixel flex items-center gap-1.5 text-[22px] leading-none text-ink">
                    @if ($event->deposit) <x-px-icon name="coin" :size="18" />{{ $event->deposit }} SLV @else bez kauce @endif
                </span>
            </div>
        </div>
    </div>
</a>
