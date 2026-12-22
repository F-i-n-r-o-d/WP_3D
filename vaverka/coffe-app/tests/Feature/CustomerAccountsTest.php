<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('registers a customer with a cubicle number and signs them in', function () {
    $this->post(route('customer.register.store'), [
        'name' => 'Robin Customer',
        'email' => 'robin@example.test',
        'cubicle_number' => 24,
        'password' => 'coffee-password',
        'password_confirmation' => 'coffee-password',
    ])->assertRedirect(route('orders.create'));

    $customer = User::query()->where('email', 'robin@example.test')->firstOrFail();
    expect($customer->cubicle_number)->toBe(24);
    $this->assertAuthenticatedAs($customer);
});

it('requires valid and unique account details', function () {
    User::factory()->create(['email' => 'used@example.test', 'cubicle_number' => 24]);

    $this->from(route('customer.register'))->post(route('customer.register.store'), [
        'name' => 'Customer',
        'email' => 'used@example.test',
        'cubicle_number' => 24,
        'password' => 'coffee-password',
        'password_confirmation' => 'different-password',
    ])->assertSessionHasErrors(['email', 'cubicle_number', 'password']);
});

it('lets a customer sign in and out', function () {
    $customer = User::factory()->create(['password' => 'coffee-password']);

    $this->post(route('customer.login.store'), [
        'email' => $customer->email,
        'password' => 'coffee-password',
    ])->assertRedirect(route('orders.index'));

    $this->assertAuthenticatedAs($customer);
    $this->post(route('customer.logout'))->assertRedirect(route('orders.create'));
    $this->assertGuest();
});

it('lets a signed-in barista switch to a customer account', function () {
    $barista = User::factory()->barista()->create();
    $customer = User::factory()->create(['password' => 'coffee-password']);

    $this->actingAs($barista)
        ->get(route('customer.login'))
        ->assertOk()
        ->assertSee('Customer sign in');

    $this->post(route('customer.login.store'), [
        'email' => $customer->email,
        'password' => 'coffee-password',
    ])->assertRedirect(route('orders.index'));

    $this->assertAuthenticatedAs($customer);
});

it('lets customers access their order list after signing in', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('Your orders');
});
