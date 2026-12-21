<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    /** What Google would send back after a successful sign-in. */
    private function googleSends(array $overrides = []): void
    {
        Socialite::fake('google', GoogleUser::fake($overrides + [
            'id' => 'google-123',
            'name' => 'Tomáš',
            'email' => 'tomas@example.com',
            'email_verified' => true,
        ]));
    }

    public function test_button_shows_only_when_google_is_configured(): void
    {
        $this->get('/login')->assertSee('Pokračovat přes Google');
        $this->get('/register')->assertSee('Pokračovat přes Google');

        config(['services.google.client_id' => null]);
        $this->get('/login')->assertDontSee('Pokračovat přes Google');
    }

    public function test_redirect_goes_to_google(): void
    {
        $target = $this->get('/auth/google')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', $target);
        $this->assertStringContainsString('client_id=test-id', $target);
        $this->assertStringContainsString(urlencode(url('/auth/google/callback')), $target);
    }

    public function test_first_sign_in_creates_a_normal_account(): void
    {
        $this->googleSends(['email' => 'Tomas@Example.com']);

        $this->get('/auth/google/callback')->assertRedirect(route('campaign.page'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('tomas@example.com', $user->email);
        $this->assertSame('google-123', $user->google_id);
        $this->assertFalse((bool) $user->is_admin);
    }

    public function test_next_sign_in_finds_the_account_by_google_id(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $user->google_id = 'google-123';
        $user->save();
        $this->googleSends(['email' => 'new@example.com']);

        $this->get('/auth/google/callback');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_existing_account_with_the_same_email_is_linked_and_keeps_its_role(): void
    {
        $admin = User::factory()->create(['email' => 'tomas@example.com']);
        $admin->is_admin = true;
        $admin->save();
        $this->googleSends();

        $this->get('/auth/google/callback');

        $this->assertAuthenticatedAs($admin);
        $this->assertSame('google-123', $admin->fresh()->google_id);
        $this->assertTrue($admin->fresh()->is_admin);
        $this->assertSame(1, User::count());
    }

    public function test_linking_replaces_a_password_set_before_the_email_was_proven(): void
    {
        // Registration does not check the e-mail, so this account could have been made by a stranger.
        $user = User::factory()->create(['email' => 'tomas@example.com', 'password' => 'strangers-password']);
        $this->googleSends();

        $this->get('/auth/google/callback')->assertRedirect(route('campaign.page'))->assertSessionHas('status');
        $this->post('/logout');

        $this->post('/login', ['email' => 'tomas@example.com', 'password' => 'strangers-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame('google-123', $user->fresh()->google_id);
    }

    public function test_next_sign_in_keeps_the_password_of_a_linked_account(): void
    {
        $user = User::factory()->create(['email' => 'tomas@example.com']);
        $user->google_id = 'google-123';
        $user->save();
        $hash = $user->password;
        $this->googleSends();

        $this->get('/auth/google/callback')->assertRedirect(route('campaign.page'));

        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_unverified_google_email_is_refused(): void
    {
        User::factory()->create(['email' => 'tomas@example.com']);
        $this->googleSends(['email_verified' => false]);

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_cancelled_or_forged_callback_returns_to_login(): void
    {
        Socialite::fake('google', fn () => throw new RuntimeException('state mismatch'));

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_signed_in_user_cannot_start_google_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/auth/google')->assertRedirect(route('home'));
    }
}
