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

    public function index(Request $request): View
    {
        $orders = $request->user()->orders()->with('items')->latest()->get();

        return view('orders.index', compact('orders'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);

        $order = DB::transaction(function () use ($validated, $request): Order {
            $order = $request->user()->orders()->create();
            $order->items()->createMany($validated['items']);

            return $order;
        });

        return to_route('orders.confirmation', $order->public_id);
    }

    public function confirmation(Request $request, string $publicId): View
    {
        return $this->showStatus($request, $publicId);
    }

    public function status(Request $request, string $publicId): View
    {
        return $this->showStatus($request, $publicId);
    }

    private function showStatus(Request $request, string $publicId): View
    {
        $order = Order::query()
            ->with('items')
            ->where('public_id', $publicId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return view('orders.status', compact('order'));
    }
}
