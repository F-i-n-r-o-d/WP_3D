<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public terminal where employees check in and out with their PIN.
 */
class TerminalController extends Controller
{
    public function show(): View
    {
        return view('terminal');
    }

    public function store(Request $request): RedirectResponse
    {
        // "action" is the name of the button the employee clicked.
        $data = $request->validate([
            'pin' => ['required', 'digits:4'],
            'action' => ['required', 'in:check_in,check_out'],
        ], [
            'pin.digits' => 'PIN musí mít přesně 4 číslice.',
            'action.*' => 'Zvolte příchod nebo odchod.',
        ]);

        $employee = Employee::where('pin', $data['pin'])->where('active', true)->first();

        if (! $employee) {
            return back()->withErrors(['pin' => 'Zaměstnanec s tímto PINem neexistuje nebo není aktivní.']);
        }

        // The attendance without a check-out, if the employee is at work now.
        $openAttendance = $employee->attendances()->whereNull('check_out')->latest('check_in')->first();
        $name = $employee->first_name.' '.$employee->last_name;

        // The time always comes from the server, never from the browser.
        if ($data['action'] === 'check_in') {
            if ($openAttendance) {
                return back()->withErrors(['pin' => $name.': příchod už je zapsaný, nejdřív zapište odchod.']);
            }

            $employee->attendances()->create(['check_in' => now()]);

            return back()->with('status', $name.': příchod zapsán v '.now()->format('H:i').'.');
        }

        if (! $openAttendance) {
            return back()->withErrors(['pin' => $name.': nelze zapsat odchod bez příchodu.']);
        }

        $openAttendance->update(['check_out' => now()]);

        return back()->with('status', $name.': odchod zapsán v '.now()->format('H:i').'.');
    }
}
