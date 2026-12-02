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

test('notification pagination provides correct links for first middle and last pages', function (int $page, ?int $previous, ?int $next, int $count) {
    $user = User::factory()->create();
    $other = User::factory()->create();

    foreach (range(1, 121) as $index) {
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => []]);
    }
    $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => []]);

    $response = $this->actingAs($user)->withHeader('X-Inertia', 'true')
        ->get(route('notification.index', ['page' => $page]));

    $response->assertOk()
        ->assertJsonCount($count, 'props.notifications.data')
        ->assertJsonPath('props.notifications.total', 121)
        ->assertJsonPath('props.notifications.current_page', $page)
        ->assertJsonPath('props.notifications.last_page', 13);

    $links = $response->json('props.notifications.links');
    $active = collect($links)->where('active', true)->values();

    expect($links[0]['url'])->toBe($previous ? route('notification.index', ['page' => $previous]) : null)
        ->and($links[array_key_last($links)]['url'])->toBe($next ? route('notification.index', ['page' => $next]) : null)
        ->and($active)->toHaveCount(1)
        ->and($active[0]['label'])->toBe((string) $page)
        ->and($active[0]['url'])->toBe(route('notification.index', ['page' => $page]));
})->with([
    'first page' => [1, null, 2, 10],
    'middle page' => [7, 6, 8, 10],
    'last page' => [13, 12, null, 1],
]);

test('notification pagination retains single-page and empty response states', function (int $count) {
    $user = User::factory()->create();

    for ($index = 0; $index < $count; $index++) {
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => OfferMade::class, 'data' => []]);
    }

    $response = $this->actingAs($user)->withHeader('X-Inertia', 'true')
        ->get(route('notification.index'));

    $response->assertOk()
        ->assertJsonCount($count, 'props.notifications.data')
        ->assertJsonPath('props.notifications.total', $count)
        ->assertJsonPath('props.notifications.current_page', 1)
        ->assertJsonPath('props.notifications.last_page', 1)
        ->assertJsonPath('props.notifications.prev_page_url', null)
        ->assertJsonPath('props.notifications.next_page_url', null);
})->with(['empty' => 0, 'single page' => 3]);
