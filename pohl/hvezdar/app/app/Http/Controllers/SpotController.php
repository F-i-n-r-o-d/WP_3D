<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SpotController extends Controller
{
    /**
     * Uložení nového pozorovacího místa.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:48.5,51.1'],
            'longitude' => ['required', 'numeric', 'between:12.0,18.9'],
            'bortle_scale' => ['required', 'integer', 'between:1,9'],
            'elevation' => ['nullable', 'integer', 'between:100,1605'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Název místa je povinný.',
            'name.max' => 'Název může mít maximálně 255 znaků.',
            'latitude.between' => 'Vybrané místo musí ležet na území České republiky.',
            'longitude.between' => 'Vybrané místo musí ležet na území České republiky.',
            'bortle_scale.between' => 'Bortleova stupnice musí být v rozmezí 1 až 9.',
            'elevation.between' => 'Nadmořská výška v ČR musí být mezi 100 a 1605 m n. m.',
            'elevation.integer' => 'Nadmořská výška musí být celé číslo.',
        ]);

        $request->user()->spots()->create([
            ...$validated,
            'is_verified' => false, // Čeká na schválení adminem, ale autor ho uvidí hned
        ]);

        return redirect()->back();
    }
}