<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirects guests to barista sign in', function () {
    $this->get(route('barista.home'))->assertRedirect(route('barista.login'));
});

it('shows the sign in form', function () {
    $this->get(route('barista.login'))->assertOk()->assertSee('Barista sign in');
});

it('lets a barista sign in and open the protected area', function () {
    $barista = User::factory()->barista()->create(['password' => 'barista-secret']);

    $this->post(route('barista.login.store'), [
        'email' => $barista->email,
        'password' => 'barista-secret',
    ])->assertRedirect(route('barista.home'));

    $this->get(route('barista.home'))
        ->assertOk()
        ->assertSee('Barista area')
        ->assertSee($barista->name);
});

it('lets a signed-in customer switch to a barista account', function () {
    $customer = User::factory()->create();
    $barista = User::factory()->barista()->create(['password' => 'barista-secret']);

    $this->actingAs($customer)
        ->get(route('barista.login'))
        ->assertOk()
        ->assertSee('Barista sign in');

    $this->post(route('barista.login.store'), [
        'email' => $barista->email,
        'password' => 'barista-secret',
    ])->assertRedirect(route('barista.home'));

    $this->assertAuthenticatedAs($barista);
});

it('rejects customer credentials at the barista sign in', function () {
    $customer = User::factory()->create(['password' => 'customer-secret']);

    $this->from(route('barista.login'))->post(route('barista.login.store'), [
        'email' => $customer->email,
        'password' => 'customer-secret',
    ])
        ->assertRedirect(route('barista.login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('rejects an incorrect barista password', function () {
    $barista = User::factory()->barista()->create(['password' => 'barista-secret']);

    $this->from(route('barista.login'))->post(route('barista.login.store'), [
        'email' => $barista->email,
        'password' => 'incorrect',
    ])
        ->assertRedirect(route('barista.login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('forbids an authenticated customer from the barista area', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer)
        ->get(route('barista.home'))
        ->assertForbidden();
});

it('signs the barista out and protects the area again', function () {
    $barista = User::factory()->barista()->create();

    $this->actingAs($barista)
        ->post(route('barista.logout'))
        ->assertRedirect(route('barista.login'));

    $this->assertGuest();
    $this->get(route('barista.home'))->assertRedirect(route('barista.login'));
});
