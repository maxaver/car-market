<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

beforeEach(function () {
    $this->withoutVite();
});

function verificationLink(User $user): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]);
}

test('verification routes require authentication', function () {
    $user = User::factory()->unverified()->create();
    $this->get(route('verification.notice'))->assertRedirect(route('login'));
    $this->get(verificationLink($user))->assertRedirect(route('login'));
    $this->post(route('verification.send'))->assertRedirect(route('login'));
});

test('authenticated users can view the verification notice', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('verification.notice'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/VerifyEmail'));
});

test('a valid signed link verifies the authenticated user', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(verificationLink($user))->assertRedirect('/');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);
});

test('an invalid signature cannot verify the user', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->get(verificationLink($user).'&altered=1')->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a signed link for another user cannot verify the authenticated user', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();
    $this->actingAs($user)->get(verificationLink($other))->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('an already verified user may revisit a valid link and the notice', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(verificationLink($user))->assertRedirect('/');
    $this->get(route('verification.notice'))->assertOk();
    Event::assertNotDispatched(Verified::class);
});

test('authenticated users can resend a verification email', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->from(route('verification.notice'))
        ->post(route('verification.send'))->assertRedirect(route('verification.notice'))
        ->assertSessionHas('success', 'Verification link sent!');
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('verification resend is limited to three requests per ten minutes per user', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);
    foreach (range(1, 3) as $attempt) {
        $this->post(route('verification.send'))->assertRedirect();
    }
    $this->post(route('verification.send'))->assertStatus(429)->assertHeader('Retry-After');
    Notification::assertSentToTimes($user, VerifyEmail::class, 3);
    $other = User::factory()->unverified()->create();
    $this->actingAs($other)->post(route('verification.send'))->assertRedirect();
    Notification::assertSentToTimes($other, VerifyEmail::class, 1);
});

test('verified users do not receive another verification email', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('verification.send'))->assertRedirect(route('main'));
    Notification::assertNothingSent();
});

test('resend transport failure can be retried', function () {
    $user = User::factory()->unverified()->create();
    $mailer = Mail::mailer();
    $original = $mailer->getSymfonyTransport();
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('private details'));
    $mailer->setSymfonyTransport($transport);
    $this->actingAs($user)->from(route('verification.notice'))->post(route('verification.send'))
        ->assertRedirect()->assertSessionHas('error');
    $mailer->setSymfonyTransport($original);
    $this->post(route('verification.send'))->assertRedirect()->assertSessionHas('success');
});
