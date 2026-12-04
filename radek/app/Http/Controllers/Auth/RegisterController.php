<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        // Tomas@x.cz and tomas@x.cz are the same address.
        $request->merge(['email' => strtolower((string) $request->input('email'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            // "confirmed" checks the second field, password_confirmation (F1).
            // bcrypt reads only the first 72 bytes, so a longer password is refused.
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        // is_admin is not fillable, so a new account is always a normal user (F3).
        // The "hashed" cast on User hashes the password with bcrypt (N8).
        $user = User::create($data);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home');
    }
}
