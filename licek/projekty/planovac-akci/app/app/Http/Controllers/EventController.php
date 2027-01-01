<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventRequest;
use App\Models\Block;
use App\Models\Event;
use App\Services\TokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    /** Seznam nadcházejících akcí (veřejný). */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q'));
        $filter = $request->query('filter', 'all');
        $day = $request->query('day'); // Y-m-d z pásu dnů

        $events = Event::upcoming()
            ->with(['author', 'participants:id,name'])
            ->withCount('participants')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->when($filter === 'week', fn ($q) => $q->where('starts_at', '<=', now()->addWeek()))
            ->when($filter === 'free', fn ($q) => $q->whereRaw('(select count(*) from event_user where event_user.event_id = events.id) < events.capacity'))
            ->when($filter === 'nodeposit', fn ($q) => $q->where('deposit', 0))
            ->when($day, fn ($q) => $q->whereDate('starts_at', $day))
            ->orderBy('starts_at')
            ->paginate(9)
            ->withQueryString();

        $stats = [
            'events' => Event::upcoming()->count(),
            'people' => \DB::table('event_user')->join('events', 'events.id', '=', 'event_user.event_id')
                ->where('events.starts_at', '>', now())->count(),
            'confirmed' => Event::upcoming()->where('status', 'confirmed')->count(),
        ];

        // Pás nejbližších 7 dní s počtem akcí v každém dni
        $counts = Event::upcoming()->where('starts_at', '<', now()->addDays(7)->endOfDay())
            ->get(['starts_at'])->groupBy(fn ($e) => $e->starts_at->toDateString())->map->count();
        $days = collect(range(0, 6))->map(fn ($i) => now()->addDays($i))
            ->map(fn ($d) => ['date' => $d, 'key' => $d->toDateString(), 'count' => $counts[$d->toDateString()] ?? 0]);

        // Nejbližší akce, na kterou je uživatel přihlášený (úzká lišta nad seznamem).
        $next = $request->user()?->registrations()
            ->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('ends_at', '>', now())->orWhere(fn ($q) => $q->whereNull('ends_at')->where('starts_at', '>', now())))
            ->orderBy('starts_at')
            ->first();

        return view('events.index', compact('events', 'search', 'filter', 'stats', 'day', 'days', 'next'));
    }

    public function show(Event $event, Request $request)
    {
        $event->loadCount('participants')->load('author');
        $user = $request->user();

        $registration = $user ? $event->participants()->whereKey($user->id)->first() : null;
        $isRegistered = (bool) $registration;
        $isCheckedIn = (bool) $registration?->pivot->checked_in_at;

        // Starší akce bez kódu ho dostanou, když se na ně podívá organizátor.
        if ($user && ! $event->checkin_code && Gate::allows('update', $event)) {
            $event->forceFill(['checkin_code' => Event::generateCheckinCode()])->save();
        }

        $participants = $user && Gate::allows('viewParticipants', $event)
            ? $event->participants()->orderBy('event_user.created_at')->get()
            : collect();

        // Výsledek pro přihlášeného účastníka po zrušení nebo skončení akce.
        $outcome = null;
        if ($registration && in_array($event->status, ['cancelled', 'finished'], true)) {
            $sums = Block::where('event_id', $event->id)
                ->where(fn ($q) => $q->where('to_user_id', $user->id)->orWhere('from_user_id', $user->id))
                ->selectRaw('type, sum(amount) as total')->groupBy('type')->pluck('total', 'type');
            $outcome = [
                'returned' => (int) ($sums['deposit_return'] ?? 0),
                'reward' => (int) ($sums['reward'] ?? 0),
                'forfeited' => (int) ($sums['deposit_forfeit'] ?? 0),
            ];
        }

        return view('events.show', compact('event', 'isRegistered', 'isCheckedIn', 'participants', 'outcome'));
    }

    public function create()
    {
        Gate::authorize('create', Event::class);

        return view('events.create', ['event' => new Event([
            'capacity' => 10,
            'min_participants' => 2,
            'deposit' => 10,
        ])]);
    }

    public function store(EventRequest $request)
    {
        Gate::authorize('create', Event::class);

        $event = $request->user()->events()->create($request->validated());
        $event->forceFill(['checkin_code' => Event::generateCheckinCode()])->save();

        return redirect()->route('events.show', $event)->with('status', 'Akce byla vytvořena.');
    }

    public function edit(Event $event)
    {
        Gate::authorize('update', $event);

        return view('events.edit', compact('event'));
    }

    public function update(EventRequest $request, Event $event)
    {
        Gate::authorize('update', $event);

        $event->update($request->validated());

        return redirect()->route('events.show', $event)->with('status', 'Akce byla upravena.');
    }

    public function destroy(Event $event, TokenService $tokens)
    {
        Gate::authorize('delete', $event);

        // Před smazáním se všem přihlášeným vrátí zamčené kauce.
        DB::transaction(function () use ($event, $tokens) {
            foreach ($event->participants as $participant) {
                $tokens->returnDeposit($participant, $event, (int) $participant->pivot->deposit_locked);
            }
            $event->delete();
        });

        return redirect()->route('events.mine')->with('status', 'Akce byla smazána.');
    }

    /** Akce, které jsem vytvořil. */
    public function mine(Request $request)
    {
        $events = $request->user()->events()
            ->withCount('participants')
            ->orderByDesc('starts_at')
            ->paginate(10);

        return view('events.mine', compact('events'));
    }
}
