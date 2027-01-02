<?php

namespace App\Http\Controllers;

use App\Models\Ski;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminSkiController extends Controller
{
    public function index(): View
    {
        return view('auth.admin', [
            'skis' => Ski::orderBy('name')->get(),
            'ski' => new Ski(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Ski::create($this->validateSki($request));

        return to_route('admin.index')->with('status', 'Lyže byly přidány.');
    }

    public function edit(Ski $ski): View
    {
        return view('auth.edit-ski', ['ski' => $ski]);
    }

    public function update(Request $request, Ski $ski): RedirectResponse
    {
        $ski->update($this->validateSki($request));

        return to_route('admin.index')->with('status', 'Údaje byly uloženy.');
    }

    public function setAvailability(Request $request, Ski $ski): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $ski->update($data);

        return to_route('admin.index')->with('status', 'Nabídka byla aktualizována.');
    }

    private function validateSki(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:255'],
            'length_cm' => ['required', 'integer', 'min:1', 'max:65535'],
        ], [], [
            'name' => 'název',
            'type' => 'typ',
            'length_cm' => 'délka',
        ]);
    }
}
