<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Employee management. Every query goes through $request->user()->employees(),
 * so an admin gets a 404 for an employee who belongs to someone else.
 */
class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $employees = $request->user()->employees()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('employees.index', ['employees' => $employees]);
    }

    public function create(): View
    {
        // An empty employee lets the create and edit pages share one form.
        return view('employees.create', ['employee' => new Employee(['active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->employees()->create($this->validateEmployee($request));

        return redirect()->route('employees.index')->with('status', 'Zaměstnanec byl přidán.');
    }

    public function edit(Request $request, string $id): View
    {
        $employee = $request->user()->employees()->findOrFail($id);

        return view('employees.edit', ['employee' => $employee]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $employee = $request->user()->employees()->findOrFail($id);

        $employee->update($this->validateEmployee($request, $employee));

        return redirect()->route('employees.index')->with('status', 'Zaměstnanec byl upraven.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $request->user()->employees()->findOrFail($id)->delete();

        return redirect()->route('employees.index')->with('status', 'Zaměstnanec byl smazán.');
    }

    /**
     * Validate the form. When editing, the employee's own PIN is ignored
     * by the unique rule so the form can be saved without changing it.
     */
    private function validateEmployee(Request $request, ?Employee $employee = null): array
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'pin' => ['required', 'digits:4', Rule::unique('employees')->ignore($employee)],
            'active' => ['required', 'boolean'],
        ], [
            'pin.digits' => 'PIN musí mít přesně 4 číslice.',
            'pin.unique' => 'Tento PIN už používá jiný zaměstnanec.',
        ]);
    }
}
