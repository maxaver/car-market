<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Notifications\OfferMade;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    $this->withHeader('X-Inertia-Version', app(HandleInertiaRequests::class)->version(request()) ?? '');
});

test('shared unread count updates after marking an owned notification read', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $first = $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => []]);
    $second = $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => []]);
    $otherNotification = $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => []]);

    $this->actingAs($user)->withHeader('X-Inertia', 'true')
        ->get(route('notification.index'))->assertOk()->assertJsonPath('props.auth.user.notificationCount', 2);
    $this->from(route('notification.index'))->put(route('notification.seen', $first))->assertRedirect();
    expect($first->fresh()->read_at)->not->toBeNull()
        ->and($second->fresh()->read_at)->toBeNull()
        ->and($otherNotification->fresh()->read_at)->toBeNull();
    $this->get(route('notification.index'))->assertOk()->assertJsonPath('props.auth.user.notificationCount', 1);
});

test('notification response serializes timestamps and orders only owned records newest first', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $old = $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => [], 'created_at' => '2026-11-27 12:00:00']);
    $new = $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => [], 'created_at' => '2026-11-29 12:00:00', 'read_at' => '2026-11-29 13:00:00']);
    $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => [], 'created_at' => '2026-11-30 12:00:00']);

    $response = $this->actingAs($user)->withHeader('X-Inertia', 'true')->get(route('notification.index'));
    $response->assertOk()->assertJsonCount(2, 'props.notifications.data')
        ->assertJsonPath('props.notifications.data.0.id', $new->id)
        ->assertJsonPath('props.notifications.data.1.id', $old->id);
    $timestamp = $response->json('props.notifications.data.0.created_at');
    expect($timestamp)->toBeString()
        ->and(Carbon::parse($timestamp)->equalTo(Carbon::parse('2026-11-29 12:00:00', 'UTC')))->toBeTrue();
});
