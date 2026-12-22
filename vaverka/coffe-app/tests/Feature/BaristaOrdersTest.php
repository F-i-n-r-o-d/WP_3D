<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows all customer orders with customer and drink details to a barista', function () {
    $customer = User::factory()->create(['name' => 'Robin', 'cubicle_number' => 14]);
    $order = Order::factory()->create(['user_id' => $customer->id]);
    $order->items()->create(['name' => 'Flat white', 'quantity' => 2]);

    $this->actingAs(User::factory()->barista()->create())
        ->get(route('barista.orders.index'))
        ->assertOk()
        ->assertSee($order->public_id)
        ->assertSee('Robin')
        ->assertSee('14')
        ->assertSee('Flat white');
});

it('filters customer orders by status', function () {
    $waitingOrder = Order::factory()->create(['status' => OrderStatus::Waiting]);
    $completedOrder = Order::factory()->create(['status' => OrderStatus::Completed]);

    $this->actingAs(User::factory()->barista()->create())
        ->get(route('barista.orders.index', ['status' => OrderStatus::Waiting->value]))
        ->assertOk()
        ->assertSee($waitingOrder->public_id)
        ->assertDontSee($completedOrder->public_id);
});

it('keeps the order overview restricted to baristas', function () {
    $this->get(route('barista.orders.index'))->assertRedirect(route('barista.login'));

    $this->actingAs(User::factory()->create())
        ->get(route('barista.orders.index'))
        ->assertForbidden();
});
