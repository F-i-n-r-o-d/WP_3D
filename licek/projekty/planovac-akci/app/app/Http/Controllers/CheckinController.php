<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;

class CheckinController extends Controller
{
    /** Účastník zadá kód, který mu organizátor ukáže na místě, a tím potvrdí, že přišel. */
    public function store(Request $request, Event $event)
    {
        $data = $request->validate(
            ['code' => ['required', 'string', 'max:10']],
            ['code.required' => 'Zadej kód, který ti ukáže organizátor.'],
        );

        $user = $request->user();
        $registration = $event->participants()->whereKey($user->id)->first();

        if (! $registration) {
            return back()->with('error', 'Na tuto akci nejsi přihlášený.');
        }
        if ($registration->pivot->checked_in_at) {
            return back()->with('status', 'Účast už máš potvrzenou.');
        }
        if (! $event->checkinOpen()) {
            return back()->with('error', 'Check-in je otevřený od 30 minut před začátkem do konce akce.');
        }
        if (! $event->checkin_code || ! hash_equals($event->checkin_code, Event::normalizeCode($data['code']))) {
            return back()->with('error', 'Kód nesedí. Zkus to znovu.');
        }

        $event->participants()->updateExistingPivot($user->id, ['checked_in_at' => now()]);

        return back()->with('status', 'Účast potvrzena. Díky, že jsi dodržel slovo.');
    }
}
