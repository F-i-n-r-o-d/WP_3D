<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\DB;

/**
 * Vyhodnocení akcí:
 *  1) po uzávěrce se akce potvrdí, nebo zruší (a kauce se vrátí),
 *  2) po skončení se kauce vyúčtují podle check-inu.
 */
class EventResolver
{
    public function __construct(private TokenService $tokens) {}

    /** Projde všechny akce, které čekají na vyhodnocení. Vrací počet vyhodnocených. */
    public function run(): int
    {
        $done = 0;

        Event::where('status', 'pending')->where('deadline_at', '<=', now())->get()
            ->each(function (Event $event) use (&$done) {
                $this->resolveDeadline($event);
                $done++;
            });

        Event::where('status', 'confirmed')->get()
            ->filter(fn (Event $event) => $event->hasEnded())
            ->each(function (Event $event) use (&$done) {
                $this->settle($event);
                $done++;
            });

        return $done;
    }

    /** Po uzávěrce: sešlo se minimum → potvrzená, jinak zrušená a kauce zpět. */
    public function resolveDeadline(Event $event): void
    {
        DB::transaction(function () use ($event) {
            $event = Event::whereKey($event->id)->lockForUpdate()->first();
            if ($event->status !== 'pending' || $event->deadline_at->isFuture()) {
                return;
            }

            if ($event->participants()->count() >= $event->min_participants) {
                $event->forceFill(['status' => 'confirmed'])->save();

                return;
            }

            foreach ($event->participants as $participant) {
                $this->tokens->returnDeposit($participant, $event, (int) $participant->pivot->deposit_locked);
            }
            $this->clearLocks($event);
            $event->forceFill(['status' => 'cancelled'])->save();
        });
    }

    /**
     * Po skončení akce: kdo se odbavil kódem, dostane kauci zpět a k tomu rovný díl
     * z kaucí těch, kdo nepřišli. Zbytek po dělení (a vše, když nepřišel nikdo) zůstává systému.
     */
    public function settle(Event $event): void
    {
        DB::transaction(function () use ($event) {
            $event = Event::whereKey($event->id)->lockForUpdate()->first();
            if ($event->status !== 'confirmed' || ! $event->hasEnded()) {
                return;
            }

            $participants = $event->participants()->get();
            $present = $participants->filter(fn ($p) => $p->pivot->checked_in_at !== null);
            $absent = $participants->reject(fn ($p) => $p->pivot->checked_in_at !== null);

            $pool = 0;
            foreach ($absent as $participant) {
                $amount = (int) $participant->pivot->deposit_locked;
                $this->tokens->forfeitDeposit($participant, $event, $amount);
                $pool += $amount;
            }

            $share = $present->isNotEmpty() ? intdiv($pool, $present->count()) : 0;
            foreach ($present as $participant) {
                $this->tokens->returnDeposit($participant, $event, (int) $participant->pivot->deposit_locked);
                $this->tokens->reward($participant, $event, $share);
            }

            $this->clearLocks($event);
            $event->forceFill(['status' => 'finished'])->save();
        });
    }

    /** Po vyúčtování už na akci žádná kauce zamčená není. */
    private function clearLocks(Event $event): void
    {
        DB::table('event_user')->where('event_id', $event->id)->update(['deposit_locked' => 0]);
    }
}
