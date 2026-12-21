<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // is_admin is not fillable, so a new account is always a normal user (F3).
        // The "hashed" cast on User hashes the password with bcrypt (N8).
        $user = User::create($data);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('campaign.page');
    }
}
