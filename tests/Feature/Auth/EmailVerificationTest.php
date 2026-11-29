<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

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

test('verification resend is limited to six requests per minute', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);
    foreach (range(1, 6) as $attempt) {
        $this->post(route('verification.send'))->assertRedirect();
    }
    $this->post(route('verification.send'))->assertStatus(429);
    Notification::assertSentToTimes($user, VerifyEmail::class, 6);
});
