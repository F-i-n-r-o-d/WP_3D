<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        $users = User::withCount(['events', 'registrations'])->orderBy('name')->paginate(20);

        return view('admin.users', compact('users'));
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', 'in:user,admin'],
            'is_blocked' => ['nullable', 'boolean'],
        ]);

        if ($user->is($request->user()) && $data['role'] !== 'admin') {
            return back()->with('error', 'Sám sobě admina odebrat nemůžeš.');
        }

        // role a blokace nejsou ve $fillable (nesmí je měnit běžný formulář), proto forceFill
        $user->forceFill([
            'role' => $data['role'],
            'is_blocked' => (bool) ($data['is_blocked'] ?? false),
        ])->save();

        return back()->with('status', "Uživatel {$user->name} byl upraven.");
    }
}
