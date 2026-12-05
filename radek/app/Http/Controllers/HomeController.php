<?php

namespace App\Http\Controllers;

use App\Models\Track;
use App\Services\DemoService;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(DemoService $demo): View
    {
        return view('home', [
            'demo' => $demo->build(),
            'presets' => Track::whereNotNull('difficulty')->where('is_public', true)->orderBy('id')->get(),
        ]);
    }
}
