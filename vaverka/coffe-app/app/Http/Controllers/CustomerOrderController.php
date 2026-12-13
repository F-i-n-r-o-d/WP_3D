<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerOrderController extends Controller
{
    public function create(): View
    {
        return view('orders.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);

        $order = DB::transaction(function () use ($validated): Order {
            $order = Order::create();
            $order->items()->createMany($validated['items']);

            return $order;
        });

        return to_route('orders.confirmation', $order->public_id);
    }

    public function confirmation(string $publicId): View
    {
        $order = Order::query()->with('items')->where('public_id', $publicId)->firstOrFail();

        return view('orders.confirmation', compact('order'));
    }
}
