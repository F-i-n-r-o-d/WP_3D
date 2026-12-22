<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the order form', function () {
    Product::factory()->create(['name' => 'Flat white']);

    $this->get(route('orders.create'))
        ->assertOk()
        ->assertSee('What can we make for you?')
        ->assertSee('Flat white');
});

it('creates an order with its items and shows confirmation', function () {
    $customer = User::factory()->create(['cubicle_number' => 12]);
    $flatWhite = Product::factory()->create(['name' => 'Flat white']);
    $espresso = Product::factory()->create(['name' => 'Espresso']);
    $this->actingAs($customer);

    $response = $this->post(route('orders.store'), [
        'items' => [
            ['product_id' => $flatWhite->id, 'quantity' => 2],
            ['product_id' => $espresso->id, 'quantity' => 1],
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
    $latte = Product::factory()->create(['name' => 'Latte']);
    $this->actingAs($customer);
    $this->post(route('orders.store'), [
        'items' => [['product_id' => $latte->id, 'quantity' => 1]],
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
    $mocha = Product::factory()->create(['name' => 'Mocha']);
    $this->actingAs($owner);
    $this->post(route('orders.store'), [
        'items' => [['product_id' => $mocha->id, 'quantity' => 1]],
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
    'missing drink' => [[['quantity' => 1]]],
    'invalid quantity' => [[['product_id' => 1, 'quantity' => 0]]],
    'too many items' => [array_fill(0, 21, ['product_id' => 1, 'quantity' => 1])],
]);

it('requires a customer account to place an order', function () {
    $this->post(route('orders.store'), ['items' => [['product_id' => 1, 'quantity' => 1]]])
        ->assertRedirect(route('customer.login'));
});

it('does not show the customer order form to a barista account', function () {
    $this->actingAs(User::factory()->barista()->create())
        ->get(route('orders.create'))
        ->assertOk()
        ->assertSee('Use a customer account to place an order.')
        ->assertSee('View customer orders')
        ->assertDontSee('Place order');
});

it('rejects drinks that are not in the barista menu', function () {
    $this->actingAs(User::factory()->create())
        ->from(route('orders.create'))
        ->post(route('orders.store'), ['items' => [['product_id' => 999, 'quantity' => 1]]])
        ->assertSessionHasErrors('items.0.product_id');

    expect(Order::query()->count())->toBe(0);
});

it('returns not found for an unknown order confirmation', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('orders.confirmation', 'not-a-real-order'))->assertNotFound();
});
