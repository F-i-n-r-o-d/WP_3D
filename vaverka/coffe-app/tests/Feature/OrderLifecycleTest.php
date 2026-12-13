<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

uses(RefreshDatabase::class);

it('creates an order in waiting with a unique public identifier', function () {
    $orders = Order::factory()->count(2)->create();

    expect($orders[0]->status)->toBe(OrderStatus::Waiting)
        ->and($orders[0]->public_id)->not->toBe($orders[1]->public_id);
});

it('allows only the next lifecycle status', function () {
    $order = Order::factory()->create();

    $order->transitionTo(OrderStatus::Preparing);
    $order->transitionTo(OrderStatus::OutForDelivery);
    $order->transitionTo(OrderStatus::Completed);

    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('rejects skipped or repeated lifecycle statuses', function () {
    $order = Order::factory()->create();

    expect(fn () => $order->transitionTo(OrderStatus::Completed))
        ->toThrow(InvalidArgumentException::class);
});

it('stores named items with a positive quantity', function () {
    $order = Order::factory()->create();
    $item = $order->items()->create(['name' => 'Flat white', 'quantity' => 2]);

    expect($item->order->is($order))->toBeTrue()
        ->and($order->items)->toHaveCount(1)
        ->and(fn () => $order->items()->create(['name' => 'Flat white', 'quantity' => 0]))
        ->toThrow(ValidationException::class);

});
