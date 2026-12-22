<?php

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows a barista to add update and remove menu drinks', function () {
    $barista = User::factory()->barista()->create();
    $this->actingAs($barista);

    $this->get(route('barista.products.index'))
        ->assertOk()
        ->assertSee('Drinks menu');

    $this->post(route('barista.products.store'), ['name' => 'Cappuccino'])
        ->assertRedirect(route('barista.products.index'));
    $product = Product::query()->where('name', 'Cappuccino')->firstOrFail();
    $this->actingAs(User::factory()->create())
        ->get(route('orders.create'))
        ->assertSee('Cappuccino');
    $this->actingAs($barista);

    $this->put(route('barista.products.update', $product), ['name' => 'Oat cappuccino'])
        ->assertRedirect(route('barista.products.index'));
    expect($product->fresh()->name)->toBe('Oat cappuccino');

    $this->delete(route('barista.products.destroy', $product))
        ->assertRedirect(route('barista.products.index'));
    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();
    $this->actingAs(User::factory()->create())
        ->get(route('orders.create'))
        ->assertDontSee('Oat cappuccino');
});

it('requires barista access to manage the menu', function () {
    $this->get(route('barista.products.index'))->assertRedirect(route('barista.login'));

    $customer = User::factory()->create();
    $this->actingAs($customer)
        ->get(route('barista.products.index'))
        ->assertForbidden();
});

it('validates drink names and prevents duplicate menu entries', function () {
    $barista = User::factory()->barista()->create();
    Product::factory()->create(['name' => 'Latte']);

    $this->actingAs($barista)
        ->from(route('barista.products.create'))
        ->post(route('barista.products.store'), ['name' => 'Latte'])
        ->assertSessionHasErrors('name');
});
