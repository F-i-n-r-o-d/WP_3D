<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SpotController extends Controller
{
    /**
     * Zjištění nadmořské výšky podle GPS souřadnic z Open-Meteo API (s cachováním).
     */
    public function elevation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:48.5,51.1'],
            'lng' => ['required', 'numeric', 'between:12.0,18.9'],
        ]);

        $lat = round((float) $validated['lat'], 4);
        $lng = round((float) $validated['lng'], 4);
        $cacheKey = "elevation_{$lat}_{$lng}";

        // Výška terénu se nemění, můžeme ji cachovat na 7 dní
        $elevation = Cache::remember($cacheKey, now()->addDays(7), function () use ($lat, $lng) {
            try {
                $response = Http::timeout(5)->get('https://api.open-meteo.com/v1/elevation', [
                    'latitude' => $lat,
                    'longitude' => $lng,
                ]);

                if ($response->successful()) {
                    $data = $response->json();
                    if (isset($data['elevation'][0])) {
                        return (int) round($data['elevation'][0]);
                    }
                }
            } catch (\Throwable $e) {
                return null;
            }

            return null;
        });

        return response()->json([
            'elevation' => $elevation,
        ]);
    }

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
            'is_verified' => false,
        ]);

        return redirect()->back();
    }
}