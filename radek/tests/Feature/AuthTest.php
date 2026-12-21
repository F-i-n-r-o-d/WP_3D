<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Tomáš',
            'email' => 'tomas@example.com',
            'password' => 'tajneheslo',
            'password_confirmation' => 'tajneheslo',
        ];
    }

    public function test_forms_render(): void
    {
        $this->get('/register')->assertOk()->assertSee('name="_token"', false);
        $this->get('/login')->assertOk()->assertSee('name="_token"', false);
    }

    public function test_user_registers_and_is_logged_in_with_hashed_password(): void
    {
        $this->post('/register', $this->registration())->assertRedirect('/kampan');

        $user = User::where('email', 'tomas@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('tajneheslo', $user->password);
        $this->assertTrue(Hash::check('tajneheslo', $user->password));
    }

    public function test_registration_cannot_make_an_admin(): void
    {
        $this->post('/register', $this->registration(['is_admin' => '1']));

        $this->assertFalse(User::where('email', 'tomas@example.com')->firstOrFail()->is_admin);
    }

    public function test_registration_validates_password_and_unique_email(): void
    {
        User::factory()->create(['email' => 'tomas@example.com']);

        $this->post('/register', $this->registration())->assertSessionHasErrors('email');
        $this->post('/register', $this->registration(['email' => 'b@example.com', 'password' => 'kratke', 'password_confirmation' => 'kratke']))
            ->assertSessionHasErrors('password');
        $this->post('/register', $this->registration(['email' => 'c@example.com', 'password_confirmation' => 'jineheslo']))
            ->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_user_logs_in_and_out(): void
    {
        $user = User::factory()->create(['password' => 'tajneheslo']);

        $this->post('/login', ['email' => $user->email, 'password' => 'tajneheslo'])->assertRedirect('/kampan');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_wrong_password_and_unknown_email_give_the_same_message(): void
    {
        $user = User::factory()->create(['password' => 'tajneheslo']);

        $wrongPassword = $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'spatne-heslo']);
        $unknownEmail = $this->from('/login')->post('/login', ['email' => 'nikdo@example.com', 'password' => 'spatne-heslo']);

        $wrongPassword->assertRedirect('/login')->assertSessionHasErrors(['email' => 'E-mail nebo heslo nesedí.']);
        $unknownEmail->assertSessionHasErrors(['email' => 'E-mail nebo heslo nesedí.']);
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'nikdo@example.com', 'password' => 'spatne-heslo']);
        }

        $this->post('/login', ['email' => 'nikdo@example.com', 'password' => 'spatne-heslo'])->assertTooManyRequests();
    }

    public function test_logged_in_user_is_sent_away_from_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect();
    }

    public function test_post_without_csrf_token_is_rejected(): void
    {
        // Laravel skips the CSRF check while running tests, so pretend we are not (N8).
        $this->app['env'] = 'production';

        $this->post('/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(419);
    }

    public function test_throttle_is_per_email_so_classmates_on_one_ip_can_log_in(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'nikdo@example.com', 'password' => 'spatne-heslo']);
        }
        $classmate = User::factory()->create(['password' => 'tajneheslo']);

        $this->post('/login', ['email' => $classmate->email, 'password' => 'tajneheslo'])->assertRedirect('/kampan');
    }

    public function test_email_is_case_insensitive(): void
    {
        $this->post('/register', $this->registration(['email' => 'Tomas@Example.com']));
        $this->post('/logout');

        $this->post('/register', $this->registration(['email' => 'tomas@example.com']))->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'TOMAS@example.com', 'password' => 'tajneheslo'])->assertRedirect('/kampan');
        $this->assertAuthenticated();
    }

    public function test_password_longer_than_72_characters_is_refused(): void
    {
        $long = str_repeat('a', 73);

        $this->post('/register', $this->registration(['password' => $long, 'password_confirmation' => $long]))
            ->assertSessionHasErrors('password');
    }
}
