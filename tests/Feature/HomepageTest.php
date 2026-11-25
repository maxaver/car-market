<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the homepage exposes the guest state and public destinations', function () {
    $this->get(route('main'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('auth.user', null));

    $this->get(route('car.index'))->assertOk();
    $this->get(route('user-account.create'))->assertOk();
    $this->get(route('seller.car.create'))->assertRedirect(route('login'));
});

test('the homepage exposes verification state and seller access follows it', function (bool $verified) {
    $user = $verified
        ? User::factory()->create()
        : User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('main'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('auth.user.id', $user->id)
            ->where('auth.user.email_verified_at', $verified ? $user->email_verified_at->toJSON() : null));

    if ($verified) {
        $this->get(route('seller.car.create'))->assertOk();
    } else {
        $this->get(route('verification.notice'))->assertOk();
        $this->get(route('seller.car.create'))->assertRedirect(route('verification.notice'));
    }
})->with([false, true]);
