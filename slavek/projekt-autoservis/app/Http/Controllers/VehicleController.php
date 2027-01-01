<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));

        $vehicles = Vehicle::with('customer')
            ->when($search, fn($query) => $query->where('spz', 'like', "%{$search}%"))
            ->orderBy('spz')
            ->paginate(12)
            ->withQueryString();

        return view('vehicles.index', compact('vehicles', 'search'));
    }

    public function create()
    {
        return view('vehicles.create', [
            'vehicle' => new Vehicle(),
            'customers' => Customer::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $vehicle = Vehicle::create($this->validateVehicle($request));

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', 'Vozidlo bylo přidáno.');
    }

    public function show(Vehicle $vehicle)
    {
        $vehicle->load('customer');

        return view('vehicles.show', compact('vehicle'));
    }

    public function edit(Vehicle $vehicle)
    {
        return view('vehicles.edit', [
            'vehicle' => $vehicle,
            'customers' => Customer::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $vehicle->update($this->validateVehicle($request, $vehicle));

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', 'Vozidlo bylo upraveno.');
    }

    public function destroy(Vehicle $vehicle)
    {
        $vehicle->delete();

        return redirect()->route('vehicles.index')
            ->with('success', 'Vozidlo bylo smazáno.');
    }
    
    private function validateVehicle(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['spz' => strtoupper(trim((string) $request->input('spz')))]);

        return $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'spz' => [
                'required',
                'string',
                'max:20',
                Rule::unique('vehicles', 'spz')->ignore($vehicle?->id),
            ],
            'car_model' => ['required', 'string', 'max:255'],
        ], [
            'customer_id.required' => 'Vyber zákazníka.',
            'spz.required' => 'Zadej SPZ.',
            'spz.unique' => 'Tato SPZ už je evidována.',
            'car_model.required' => 'Zadej model vozidla.',
        ]);
    }
}
