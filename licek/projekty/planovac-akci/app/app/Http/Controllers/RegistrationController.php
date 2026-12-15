<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientFundsException;
use App\Models\Event;
use App\Services\TokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegistrationController extends Controller
{
    /** Přihlášení na akci – kapacita se kontroluje v transakci se zámkem. */
    public function store(Request $request, Event $event, TokenService $tokens)
    {
        $user = $request->user();

        $error = DB::transaction(function () use ($event, $user, $tokens) {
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

            // Kauce se strhne z peněženky a zamkne v úschově (vznikne blok v řetězci).
            try {
                $tokens->lockDeposit($user, $locked, $locked->deposit);
            } catch (InsufficientFundsException $e) {
                return $e->getMessage();
            }
            $locked->participants()->attach($user->id, ['deposit_locked' => $locked->deposit]);

            return null;
        });

        $ok = $event->deposit > 0
            ? "Jsi přihlášený na akci. Kauce {$event->deposit} SLV je zamčená."
            : 'Jsi přihlášený na akci.';

        return back()->with($error ? 'error' : 'status', $error ?? $ok);
    }

    public function destroy(Request $request, Event $event, TokenService $tokens)
    {
        if (! $event->unregistrationOpen()) {
            return back()->with('error', 'Po uzávěrce se už odhlásit nelze.');
        }

        $user = $request->user();

        $returned = DB::transaction(function () use ($event, $user, $tokens) {
            $registration = $event->participants()->whereKey($user->id)->first();
            if (! $registration) {
                return null;
            }
            $amount = (int) $registration->pivot->deposit_locked;
            $event->participants()->detach($user->id);
            $tokens->returnDeposit($user, $event, $amount);

            return $amount;
        });

        if ($returned === null) {
            return back()->with('error', 'Na tuto akci nejsi přihlášený.');
        }

        return back()->with('status', $returned > 0
            ? "Odhlásil ses z akce. Kauce {$returned} SLV se ti vrátila."
            : 'Odhlásil ses z akce.');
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
