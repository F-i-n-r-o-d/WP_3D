<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show who is at work now, which means records without a check-out.
     */
    public function index(Request $request): View
    {
        $attendances = $request->user()->attendances()
            ->with('employee')
            ->whereNull('check_out')
            ->oldest('check_in')
            ->get();

        return view('dashboard', ['attendances' => $attendances]);
    }
}
