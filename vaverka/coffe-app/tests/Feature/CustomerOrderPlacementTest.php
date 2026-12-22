<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the order form', function () {
    $this->get(route('orders.create'))
        ->assertOk()
        ->assertSee('What can we make for you?');
});

it('creates an order with its items and shows confirmation', function () {
    $customer = User::factory()->create(['cubicle_number' => 12]);
    $this->actingAs($customer);

    $response = $this->post(route('orders.store'), [
        'items' => [
            ['name' => 'Flat white', 'quantity' => 2],
            ['name' => 'Espresso', 'quantity' => 1],
        ],
    ]);

    $order = Order::query()->with('items')->firstOrFail();

    $response->assertRedirect(route('orders.confirmation', $order->public_id));
    expect($order->items)->toHaveCount(2);
    expect($order->user_id)->toBe($customer->id);

    $this->get(route('orders.confirmation', $order->public_id))
        ->assertOk()
        ->assertSee('Flat white')
        ->assertSee('Espresso')
        ->assertSee('Current status:')
        ->assertSee('Waiting')
        ->assertSee($order->public_id)
        ->assertSee('Cubicle:')
        ->assertSee('12');
});

it('lets the customer revisit their order status and see status updates', function () {
    $customer = User::factory()->create();
    $this->actingAs($customer);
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

it('does not expose an order status to another customer account', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner);
    $this->post(route('orders.store'), [
        'items' => [['name' => 'Mocha', 'quantity' => 1]],
    ]);

    $order = Order::query()->firstOrFail();

    $otherCustomer = User::factory()->create();
    $this->actingAs($otherCustomer)
        ->get(route('orders.status', $order->public_id))
        ->assertNotFound();

    $this->actingAs($otherCustomer)
        ->get(route('orders.confirmation', $order->public_id))
        ->assertNotFound();
});

it('validates order items and stores no order for invalid data', function (array $items) {
    $this->actingAs(User::factory()->create());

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

it('requires a customer account to place an order', function () {
    $this->post(route('orders.store'), ['items' => [['name' => 'Latte', 'quantity' => 1]]])
        ->assertRedirect(route('customer.login'));
});

it('returns not found for an unknown order confirmation', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('orders.confirmation', 'not-a-real-order'))->assertNotFound();
});
