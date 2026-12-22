<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerOrderController extends Controller
{
    public function create(): View
    {
        $products = Product::query()->orderBy('name')->get();

        return view('orders.create', compact('products'));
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
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);

        $order = DB::transaction(function () use ($validated, $request): Order {
            $products = Product::query()
                ->whereIn('id', collect($validated['items'])->pluck('product_id'))
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($validated['items'])) {
                throw ValidationException::withMessages(['items' => 'A selected drink is no longer available. Please refresh the menu.']);
            }

            $order = $request->user()->orders()->create();
            $order->items()->createMany(collect($validated['items'])->map(fn (array $item): array => [
                'name' => $products->get($item['product_id'])->name,
                'quantity' => $item['quantity'],
            ])->all());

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
