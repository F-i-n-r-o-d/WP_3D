<?php

namespace App\Http\Controllers;

use App\Models\Ski;

class SkiController extends Controller
{
    public function index()
    {
        $skis = Ski::where('is_active', true)->orderBy('name')->get();

        return view('skis.index', ['skis' => $skis]);
    }
}
