<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * Total worked time per employee in the chosen month.
     */
    public function index(Request $request): View
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        // Without a chosen month show the current one.
        $start = Carbon::parse(($data['month'] ?? now()->format('Y-m')).'-01');
        $end = $start->copy()->addMonth();

        // Load only finished shifts that started in the chosen month.
        $employees = $request->user()->employees()
            ->with(['attendances' => fn ($query) => $query
                ->where('check_in', '>=', $start)
                ->where('check_in', '<', $end)
                ->whereNotNull('check_out')])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $rows = $employees->map(fn ($employee) => [
            'name' => $employee->last_name.' '.$employee->first_name,
            'shifts' => $employee->attendances->count(),
            'minutes' => $employee->attendances->sum(fn (Attendance $attendance) => $attendance->workedMinutes()),
        ]);

        return view('reports.index', ['month' => $start, 'rows' => $rows]);
    }
}
