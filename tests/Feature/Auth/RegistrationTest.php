<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('registration creates and authenticates a user and sends verification', function () {
    Notification::fake();

    $this->post(route('user-account.store'), [
        'name' => 'Alex Driver',
        'email' => 'alex@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect(route('car.index'))
        ->assertSessionHas('success');

    $user = User::where('email', 'alex@example.com')->firstOrFail();
    expect($user->name)->toBe('Alex Driver')
        ->and(Hash::check('password123', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('registration rejects an existing email without creating an account', function () {
    User::factory()->create(['email' => 'alex@example.com']);

    $this->post(route('user-account.store'), [
        'name' => 'Alex Driver', 'email' => 'alex@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasErrors('email');

    $this->assertDatabaseCount('users', 1);
    $this->assertGuest();
});

test('registration rejects invalid passwords without creating an account', function (string $password, string $confirmation) {
    $this->post(route('user-account.store'), [
        'name' => 'Alex Driver', 'email' => 'alex@example.com',
        'password' => $password, 'password_confirmation' => $confirmation,
    ])->assertSessionHasErrors('password');

    $this->assertDatabaseCount('users', 0);
    $this->assertGuest();
})->with([
    'short password' => ['short', 'short'],
    'confirmation mismatch' => ['password123', 'different'],
]);
