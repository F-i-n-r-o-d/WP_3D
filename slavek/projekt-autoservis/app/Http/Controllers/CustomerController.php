<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');

        $customers = Customer::withCount('vehicles')
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('customers.index', compact('customers', 'search'));
    }

    public function create()
    {
        return view('customers.create', ['customer' => new Customer()]);
    }

    public function store(Request $request)
    {
        $customer = Customer::create($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]));

        return redirect()->route('customers.show', $customer)
            ->with('success', 'Zákazník byl přidán.');
    }

    public function show(Customer $customer)
    {
        $customer->load('vehicles');

        return view('customers.show', compact('customer'));
    }

    public function edit(Customer $customer)
    {
        return view('customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]));

        return redirect()->route('customers.show', $customer)
            ->with('success', 'Zákazník byl upraven.');
    }

    public function destroy(Customer $customer)
    {
        if ($customer->vehicles()->exists()) {
            return back()->with('error', 'Nejdřív smaž vozidla tohoto zákazníka.');
        }

        $customer->delete();

        return redirect()->route('customers.index')
            ->with('success', 'Zákazník byl smazán.');
    }
}