<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BaristaProductController extends Controller
{
    public function index(): View
    {
        $products = Product::query()->orderBy('name')->get();

        return view('barista.products.index', compact('products'));
    }

    public function create(): View
    {
        return view('barista.products.form', ['product' => new Product]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:products,name'],
        ]);

        Product::create($validated);

        return to_route('barista.products.index')->with('status', 'Drink added to the menu.');
    }

    public function edit(Product $product): View
    {
        return view('barista.products.form', compact('product'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:products,name,'.$product->id],
        ]);

        $product->update($validated);

        return to_route('barista.products.index')->with('status', 'Drink updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return to_route('barista.products.index')->with('status', 'Drink removed from the menu.');
    }
}
