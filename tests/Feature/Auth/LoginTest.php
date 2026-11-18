<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'driver@example.com']);
});

test('five failed login attempts retain the existing validation response', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => 'Authentication failed']);
    }

    $this->assertGuest();
});

test('login is locked after five failures even with the correct password', function () {
    $this->freezeTime();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => 'Authentication failed']);
    }

    $this->post(route('login.store'), [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Too many login attempts. Please try again in 60 seconds.',
    ]);

    $this->assertGuest();
});

test('successful login preserves redirects remember me and session regeneration', function (bool $intended) {
    $sessionId = session()->getId();
    if ($intended) {
        $this->withSession(['url.intended' => '/car']);
        $sessionId = session()->getId();
    }

    $this->post(route('login.store'), [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertRedirect($intended ? '/car' : '/seller/car')
        ->assertCookie(auth()->guard('web')->getRecallerName());

    $this->assertAuthenticatedAs($this->user);
    expect(session()->getId())->not->toBe($sessionId);
})->with(['default redirect' => false, 'intended redirect' => true]);

test('successful authentication resets the failed attempt counter', function () {
    foreach (range(1, 4) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => 'Authentication failed']);
    }

    $this->post(route('login.store'), [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertRedirect('/seller/car');
    $this->delete(route('logout'))->assertRedirect(route('main'));

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => 'Authentication failed']);
    }

    $this->assertGuest();
});

test('login recovers after the cooldown without locked requests extending it', function () {
    $this->freezeTime();
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ]);
    }

    $this->travel(30)->seconds();
    $this->post(route('login.store'), [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Too many login attempts. Please try again in 30 seconds.',
    ]);

    $this->travel(31)->seconds();
    $this->post(route('login.store'), [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertRedirect('/seller/car');
    $this->assertAuthenticatedAs($this->user);
});

test('email case and whitespace do not bypass the login limit', function () {
    $this->freezeTime();
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => '  DRIVER@example.com  ',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => 'Authentication failed']);
    }

    $this->post(route('login.store'), [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Too many login attempts. Please try again in 60 seconds.',
    ]);
    $this->assertGuest();
});

test('login limits are isolated by email and client IP', function (bool $differentIp) {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ]);
    }

    $user = $differentIp ? $this->user : User::factory()->create();
    if ($differentIp) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
    }

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/seller/car');
    $this->assertAuthenticatedAs($user);
})->with(['different email' => false, 'different IP' => true]);

test('malformed credentials keep their field validation errors', function () {
    $this->post(route('login.store'), ['email' => 'invalid'])
        ->assertSessionHasErrors(['email', 'password']);
    $this->assertGuest();
});
