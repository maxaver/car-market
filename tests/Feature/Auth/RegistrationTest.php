<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

test('registration creates and authenticates a user and sends verification', function () {
    Notification::fake();

    $this->post(route('user-account.store'), [
        'name' => 'Alex Driver',
        'email' => 'alex@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect(route('verification.notice'))
        ->assertSessionHas('success');

    $user = User::where('email', 'alex@example.com')->firstOrFail();
    expect($user->name)->toBe('Alex Driver')
        ->and(Hash::check('password123', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('registration recovers from a transport and logging failure', function () {
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('private details'));
    Mail::mailer()->setSymfonyTransport($transport);
    Log::shouldReceive('warning')->once()->andThrow(new RuntimeException('logging failed'));
    $this->post(route('user-account.store'), [
        'name' => 'Driver', 'email' => 'driver@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertRedirect(route('verification.notice'))->assertSessionHas('error');
    $user = User::where('email', 'driver@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeFalse();
});

test('registration does not suppress unrelated listener exceptions', function () {
    Event::listen(Registered::class, fn () => throw new RuntimeException('unexpected'));
    $this->withoutExceptionHandling();
    $this->post(route('user-account.store'), [
        'name' => 'Driver', 'email' => 'driver@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ]);
})->throws(RuntimeException::class, 'unexpected');

test('registration limits attempts by IP without creating accounts', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('user-account.store'), [])->assertSessionHasErrors();
    }
    $this->post(route('user-account.store'), [])->assertStatus(429)->assertHeader('Retry-After');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.12'])->post(route('user-account.store'), [])->assertSessionHasErrors();
    $this->assertDatabaseCount('users', 0);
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
