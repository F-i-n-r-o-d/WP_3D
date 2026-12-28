<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Attendance overview. Every query goes through $request->user()->attendances(),
 * so an admin gets a 404 for a record of someone else's employee.
 */
class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'Datum „do“ nesmí být dřív než datum „od“.',
        ]);

        $query = $request->user()->attendances()->with('employee');

        // Each filter is applied only when it was filled in.
        if (! empty($filters['employee_id'])) {
            $query->where('employee_id', $filters['employee_id']);
        }
        if (! empty($filters['from'])) {
            $query->whereDate('check_in', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('check_in', '<=', $filters['to']);
        }

        return view('attendances.index', [
            // withQueryString() keeps the filters in the pagination links.
            'attendances' => $query->latest('check_in')->paginate(15)->withQueryString(),
            'employees' => $request->user()->employees()->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function edit(Request $request, string $id): View
    {
        $attendance = $request->user()->attendances()->findOrFail($id);

        return view('attendances.edit', ['attendance' => $attendance]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $attendance = $request->user()->attendances()->findOrFail($id);

        $data = $request->validate([
            'check_in' => ['required', 'date', 'before_or_equal:now'],
            'check_out' => ['nullable', 'date', 'after_or_equal:check_in', 'before_or_equal:now'],
        ], [
            'before_or_equal' => 'Pole :attribute nesmí být v budoucnosti.',
            'check_out.after_or_equal' => 'Odchod nesmí být dřív než příchod.',
        ]);

        // An employee can have only one record without a check-out.
        if (empty($data['check_out']) && $this->hasOtherOpenAttendance($attendance)) {
            throw ValidationException::withMessages([
                'check_out' => 'Zaměstnanec už má jiný záznam bez odchodu.',
            ]);
        }

        $attendance->update($data);

        return redirect()->route('attendances.index')->with('status', 'Záznam byl upraven.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $request->user()->attendances()->findOrFail($id)->delete();

        return redirect()->route('attendances.index')->with('status', 'Záznam byl smazán.');
    }

    private function hasOtherOpenAttendance(Attendance $attendance): bool
    {
        return Attendance::where('employee_id', $attendance->employee_id)
            ->where('id', '!=', $attendance->id)
            ->whereNull('check_out')
            ->exists();
    }
}
