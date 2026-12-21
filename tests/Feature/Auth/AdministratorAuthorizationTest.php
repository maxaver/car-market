<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Route::get('/test-administrator-boundary', fn () => response('allowed'))
        ->middleware(['web', 'auth', 'verified', 'admin']);
    Route::post('/test-administrator-boundary', fn () => response('allowed'))
        ->middleware(['web', 'auth', 'verified', 'admin']);
});

test('administrator identity uses a boolean and defaults to false', function () {
    $user = User::factory()->create();
    expect($user->fresh()->is_admin)->toBeFalse();
    $user->forceFill(['is_admin' => 1])->save();
    expect($user->fresh()->is_admin)->toBeTrue();
});

test('mass assignment and registration cannot grant administrator identity', function () {
    $user = User::factory()->create();
    $user->fill(['is_admin' => true])->save();
    expect($user->fresh()->is_admin)->toBeFalse();

    Notification::fake();
    $this->post(route('user-account.store'), [
        'name' => 'New User',
        'email' => 'new-user@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'is_admin' => true,
    ])->assertRedirect(route('verification.notice'));
    expect(User::where('email', 'new-user@example.com')->firstOrFail()->is_admin)->toBeFalse();
});

test('administrator boundary requires authentication and verification', function () {
    $this->get('/test-administrator-boundary')->assertRedirect(route('login'));

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)->get('/test-administrator-boundary')->assertRedirect(route('verification.notice'));
    $unverified->forceFill(['is_admin' => true])->save();
    $this->actingAs($unverified)->get('/test-administrator-boundary')->assertRedirect(route('verification.notice'));
});

test('only verified administrators can access the administrator boundary', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/test-administrator-boundary?is_admin=1')->assertForbidden();
    $this->actingAs($user)->post('/test-administrator-boundary', ['is_admin' => true])->assertForbidden();
    $user->forceFill(['is_admin' => true])->save();
    $this->actingAs($user)->get('/test-administrator-boundary')->assertOk()->assertSee('allowed');
});

test('shared administrator identity is present only for authenticated users', function () {
    $this->get(route('main'))->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('main'))->assertInertia(fn (Assert $page) => $page->where('auth.user.is_admin', false));
    $user->forceFill(['is_admin' => true])->save();
    $this->actingAs($user)->get(route('main'))->assertInertia(fn (Assert $page) => $page->where('auth.user.is_admin', true));
});
