<?php

namespace App\Http\Controllers;

use App\Models\Track;
use App\Services\DemoService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request, DemoService $demo): View
    {
        return view('home', [
            // The training the user touched last, so the first screen offers to go on with it.
            'lastRun' => $request->user()?->trainingRuns()->outsideCampaigns()->with(['track', 'latestGeneration'])->latest('updated_at')->first(),
            'demo' => $demo->build(),
            'records' => Track::records(),
            'presets' => Track::whereNotNull('difficulty')->where('is_public', true)->trainable()->easiestFirst()->get(),
        ]);
    }
}
