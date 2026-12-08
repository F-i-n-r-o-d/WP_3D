<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventRequest;
use App\Models\Event;
use Illuminate\Http\Request;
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

        return view('events.index', compact('events', 'search', 'filter', 'stats', 'day', 'days'));
    }

    public function show(Event $event, Request $request)
    {
        $event->loadCount('participants')->load('author');
        $user = $request->user();

        $isRegistered = $user
            ? $event->participants()->whereKey($user->id)->exists()
            : false;

        $participants = $user && Gate::allows('viewParticipants', $event)
            ? $event->participants()->orderBy('event_user.created_at')->get()
            : collect();

        return view('events.show', compact('event', 'isRegistered', 'participants'));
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

    public function destroy(Event $event)
    {
        Gate::authorize('delete', $event);

        $event->delete();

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
