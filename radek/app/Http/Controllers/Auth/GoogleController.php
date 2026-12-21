<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as GoogleRedirect;
use Throwable;

class GoogleController extends Controller
{
    /** Step 1: send the browser to Google's sign-in page (F28). */
    public function redirect(): GoogleRedirect
    {
        return Socialite::driver('google')->redirect();
    }

    /** Step 2: Google sends the browser back here with a one-time code. */
    public function callback(Request $request): RedirectResponse
    {
        try {
            // Socialite swaps the code for the user's profile. It throws when the
            // user cancelled or when the request did not start on our site.
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->failed('Přihlášení přes Google se nepovedlo. Zkus to znovu.');
        }

        // Without a verified e-mail anyone could claim someone else's address.
        if (! ($google->user['email_verified'] ?? false) || ! $google->getEmail()) {
            return $this->failed('Google u tohoto účtu nepotvrdil e-mail.');
        }

        $email = strtolower($google->getEmail());

        // 1. somebody who already came through Google, 2. an existing account
        // with the same e-mail, 3. a new account.
        $user = User::where('google_id', $google->getId())->first()
            ?? User::where('email', $email)->first()
            ?? new User([
                'name' => $google->getName() ?: 'Závodník',
                'email' => $email,
                // The account has no password of its own, so it gets a random one nobody knows.
                'password' => Str::random(40),
            ]);

        // Registration does not check the e-mail, so an account that is linked for the first
        // time may have been made by a stranger with this address. Their password and their
        // "remember me" cookie stop working here; the real owner signs in through Google.
        if ($user->exists && $user->google_id === null) {
            $user->password = Str::random(40);
            $user->setRememberToken(Str::random(60));
            $request->session()->flash('status', 'Účet je propojený s Googlem. Původní heslo přestalo platit, přihlašuj se přes Google.');
        }

        // google_id is not fillable, so a form can never set it.
        $user->google_id = $google->getId();
        $user->save();

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('campaign.page'));
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
