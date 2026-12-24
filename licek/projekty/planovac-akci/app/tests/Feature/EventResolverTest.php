<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\ChainVerifier;
use App\Services\EventResolver;
use App\Services\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventResolverTest extends TestCase
{
    use RefreshDatabase;

    private TokenService $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokens = app(TokenService::class);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $this->tokens->openWallet($user);

        return $user->fresh();
    }

    private function event(User $author, int $deposit, int $min, array $times = []): Event
    {
        $event = $author->events()->create(array_merge([
            'title' => 'Test', 'location' => 'Hřiště', 'capacity' => 10, 'min_participants' => $min, 'deposit' => $deposit,
            'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(2), 'deadline_at' => now()->addDay(),
        ], $times));

        return $event->fresh();
    }

    private function join(User $user, Event $event, bool $checkedIn = false): void
    {
        $this->tokens->lockDeposit($user, $event, $event->deposit);
        $event->participants()->attach($user->id, [
            'deposit_locked' => $event->deposit,
            'checked_in_at' => $checkedIn ? now() : null,
        ]);
    }

    private function past(Event $event, bool $ended): void
    {
        $event->forceFill([
            'deadline_at' => now()->subDays(2),
            'starts_at' => $ended ? now()->subDay() : now()->addDay(),
            'ends_at' => $ended ? now()->subDay()->addHours(2) : now()->addDay()->addHours(2),
        ])->save();
    }

    public function test_bez_minima_se_akce_zrusi_a_kauce_se_vrati(): void
    {
        $event = $this->event($this->user(), deposit: 20, min: 3);
        [$a, $b] = [$this->user(), $this->user()];
        $this->join($a, $event);
        $this->join($b, $event);
        $this->past($event, ended: false);

        app(EventResolver::class)->run();

        $this->assertSame('cancelled', $event->fresh()->status);
        $this->assertSame(100, $a->fresh()->balance);
        $this->assertSame(100, $b->fresh()->balance);
        $this->assertSame(0, $a->fresh()->lockedDeposits());
    }

    public function test_s_minimem_se_akce_po_uzaverce_potvrdi(): void
    {
        $event = $this->event($this->user(), deposit: 20, min: 2);
        [$a, $b] = [$this->user(), $this->user()];
        $this->join($a, $event);
        $this->join($b, $event);
        $this->past($event, ended: false);

        app(EventResolver::class)->run();

        $this->assertSame('confirmed', $event->fresh()->status);
        $this->assertSame(80, $a->fresh()->balance);
    }

    public function test_po_akci_pritomni_dostanou_kauci_a_podil_nepritomnych(): void
    {
        $event = $this->event($this->user(), deposit: 20, min: 2);
        [$a, $b, $c] = [$this->user(), $this->user(), $this->user()];
        $this->join($a, $event, checkedIn: true);
        $this->join($b, $event, checkedIn: true);
        $this->join($c, $event); // nepřišel
        $this->past($event, ended: true);

        app(EventResolver::class)->run(); // potvrdí
        app(EventResolver::class)->run(); // vyúčtuje

        $this->assertSame('finished', $event->fresh()->status);
        $this->assertSame(110, $a->fresh()->balance); // 100 − 20 + 20 + 10
        $this->assertSame(110, $b->fresh()->balance);
        $this->assertSame(80, $c->fresh()->balance);  // kauce propadla
    }

    public function test_zbytek_po_deleni_zustane_systemu_a_nikdo_neprijde_o_vic(): void
    {
        $event = $this->event($this->user(), deposit: 5, min: 2);
        [$a, $b, $c] = [$this->user(), $this->user(), $this->user()];
        $this->join($a, $event, checkedIn: true);
        $this->join($b, $event, checkedIn: true);
        $this->join($c, $event);
        $this->past($event, ended: true);

        app(EventResolver::class)->run();
        app(EventResolver::class)->run();

        $this->assertSame(102, $a->fresh()->balance); // 5 / 2 = 2, zbytek 1 systému
        $this->assertSame(102, $b->fresh()->balance);
        $this->assertSame(95, $c->fresh()->balance);
    }

    public function test_kdyz_neprijde_nikdo_kauce_propadnou(): void
    {
        $event = $this->event($this->user(), deposit: 10, min: 1);
        $a = $this->user();
        $this->join($a, $event);
        $this->past($event, ended: true);

        app(EventResolver::class)->run();
        app(EventResolver::class)->run();

        $this->assertSame('finished', $event->fresh()->status);
        $this->assertSame(90, $a->fresh()->balance);
    }

    public function test_opakovane_vyhodnoceni_nic_nezmeni_a_retezec_sedi(): void
    {
        $event = $this->event($this->user(), deposit: 20, min: 1);
        $a = $this->user();
        $this->join($a, $event, checkedIn: true);
        $this->past($event, ended: true);

        $resolver = app(EventResolver::class);
        $resolver->run();
        $resolver->run();
        $resolver->run();
        $resolver->settle($event->fresh());

        $this->assertSame(100, $a->fresh()->balance);
        $this->assertTrue(app(ChainVerifier::class)->verify()['valid']);
    }
}
