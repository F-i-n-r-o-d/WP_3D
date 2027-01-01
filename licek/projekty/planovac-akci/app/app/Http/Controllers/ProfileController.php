<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\TokenService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        // Před smazáním účtu se uklidí kauce, aby žádná nezůstala viset v úschově.
        DB::transaction(function () use ($user) {
            $tokens = app(TokenService::class);

            // Akce, které uživatel pořádá a ještě neproběhly: přihlášeným se kauce vrátí.
            foreach ($user->events()->whereIn('status', ['pending', 'confirmed'])->get() as $event) {
                foreach ($event->participants as $participant) {
                    $tokens->returnDeposit($participant, $event, (int) $participant->pivot->deposit_locked);
                }
            }
            // Vlastní zamčené kauce na cizích akcích propadají systému.
            foreach ($user->registrations()->whereIn('status', ['pending', 'confirmed'])->get() as $event) {
                $tokens->forfeitDeposit($user, $event, (int) $event->pivot->deposit_locked);
            }

            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
