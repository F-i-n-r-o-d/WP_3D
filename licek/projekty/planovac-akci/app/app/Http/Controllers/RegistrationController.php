<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegistrationController extends Controller
{
    /** Přihlášení na akci – kapacita se kontroluje v transakci se zámkem. */
    public function store(Request $request, Event $event)
    {
        $user = $request->user();

        $error = DB::transaction(function () use ($event, $user) {
            // Zamkne řádek akce, takže dvě současné přihlášky nepřečerpají kapacitu.
            $locked = Event::whereKey($event->id)->lockForUpdate()->first();

            if ($user->is_blocked) {
                return 'Tvůj účet je zablokovaný.';
            }
            if ($locked->user_id === $user->id) {
                return 'Na vlastní akci se přihlásit nemůžeš.';
            }
            if (! $locked->registrationOpen()) {
                return 'Na tuto akci se už nelze přihlásit.';
            }
            if ($locked->participants()->whereKey($user->id)->exists()) {
                return 'Na tuto akci už jsi přihlášený.';
            }
            if ($locked->participants()->count() >= $locked->capacity) {
                return 'Akce je plná.';
            }

            // Kauce se zatím jen zapíše; odečítání tokenů přijde ve fázi „Tokeny a řetězec“.
            $locked->participants()->attach($user->id, ['deposit_locked' => $locked->deposit]);

            return null;
        });

        return back()->with($error ? 'error' : 'status', $error ?? 'Jsi přihlášený na akci.');
    }

    public function destroy(Request $request, Event $event)
    {
        if (! $event->unregistrationOpen()) {
            return back()->with('error', 'Po uzávěrce se už odhlásit nelze.');
        }

        $event->participants()->detach($request->user()->id);

        return back()->with('status', 'Odhlásil ses z akce.');
    }

    /** Akce, na které jsem přihlášený. */
    public function mine(Request $request)
    {
        $events = $request->user()->registrations()
            ->with('author')
            ->withCount('participants')
            ->orderBy('starts_at')
            ->paginate(10);

        return view('registrations.mine', compact('events'));
    }
}
