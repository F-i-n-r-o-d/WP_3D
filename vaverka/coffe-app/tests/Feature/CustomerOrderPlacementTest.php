<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the order form', function () {
    $this->get(route('orders.create'))
        ->assertOk()
        ->assertSee('What can we make for you?');
});

it('creates an order with its items and shows confirmation', function () {
    $response = $this->post(route('orders.store'), [
        'items' => [
            ['name' => 'Flat white', 'quantity' => 2],
            ['name' => 'Espresso', 'quantity' => 1],
        ],
    ]);

    $order = Order::query()->with('items')->firstOrFail();

    $response->assertRedirect(route('orders.confirmation', $order->public_id));
    expect($order->items)->toHaveCount(2);

    $this->get(route('orders.confirmation', $order->public_id))
        ->assertOk()
        ->assertSee('Flat white')
        ->assertSee('Espresso')
        ->assertSee('Current status:')
        ->assertSee('Waiting')
        ->assertSee($order->public_id);
});

it('lets the customer revisit their order status and see status updates', function () {
    $this->post(route('orders.store'), [
        'items' => [['name' => 'Latte', 'quantity' => 1]],
    ]);

    $order = Order::query()->firstOrFail();
    $order->transitionTo(OrderStatus::Preparing);

    $this->get(route('orders.status', $order->public_id))
        ->assertOk()
        ->assertSee('Current status:')
        ->assertSee('Preparing')
        ->assertSee('Latte');
});

it('does not expose an order status to another customer session', function () {
    $this->post(route('orders.store'), [
        'items' => [['name' => 'Mocha', 'quantity' => 1]],
    ]);

    $order = Order::query()->firstOrFail();

    $this->withSession(['customer_order_ids' => []])
        ->get(route('orders.status', $order->public_id))
        ->assertNotFound();

    $this->withSession(['customer_order_ids' => []])
        ->get(route('orders.confirmation', $order->public_id))
        ->assertNotFound();
});

it('validates order items and stores no order for invalid data', function (array $items) {
    $this->from(route('orders.create'))
        ->post(route('orders.store'), ['items' => $items])
        ->assertSessionHasErrors();

    expect(Order::query()->count())->toBe(0);
})->with([
    'missing items' => [[]],
    'blank product name' => [[['name' => '', 'quantity' => 1]]],
    'invalid quantity' => [[['name' => 'Latte', 'quantity' => 0]]],
    'too many items' => [array_fill(0, 21, ['name' => 'Coffee', 'quantity' => 1])],
]);

it('returns not found for an unknown order confirmation', function () {
    $this->get(route('orders.confirmation', 'not-a-real-order'))->assertNotFound();
});
