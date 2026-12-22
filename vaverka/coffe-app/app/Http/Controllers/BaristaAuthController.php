<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BaristaAuthController extends Controller
{
    public function create(): View
    {
        return view('barista.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([...$credentials, 'is_barista' => true])) {
            return back()
                ->withErrors(['email' => 'These credentials do not match a barista account.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return to_route('barista.home');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('barista.login');
    }
}
