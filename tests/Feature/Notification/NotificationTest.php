<?php

use App\Models\Car;
use App\Models\User;
use App\Notifications\OfferMade;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('authenticated users can view notifications', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('notification.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Notification/Index')
        );
});

test('users only see their own notifications', function () {
    $user = User::factory()->create();
    $anotherUser = User::factory()->create();

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $offer = $car->offers()->create([
        'amount' => 25000,
        'bidder_id' => $user->id,
    ]);

    $anotherOffer = $car->offers()->create([
        'amount' => 26000,
        'bidder_id' => $anotherUser->id,
    ]);

    $user->notify(new OfferMade($offer));
    $anotherUser->notify(new OfferMade($anotherOffer));

    $this->actingAs($user)
        ->get(route('notification.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Notification/Index')
            ->has('notifications.data', 1)
            ->where('notifications.data.0.data.offer_id', $offer->id)
        );
});

test('notifications are paginated ten per page', function () {
    $user = User::factory()->create();
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    foreach (range(1, 11) as $amount) {
        $offer = $car->offers()->create([
            'amount' => 20000 + $amount,
            'bidder_id' => User::factory()->create()->id,
        ]);

        $user->notify(new OfferMade($offer));
    }

    $this->actingAs($user)
        ->get(route('notification.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 10)
            ->where('notifications.total', 11)
            ->where('notifications.per_page', 10)
        );
});

test('guests cannot mark notifications as seen', function () {
    $user = User::factory()->create();

    $notification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
    ]);

    $this->put(route('notification.seen', $notification))
        ->assertRedirect(route('login'));

    expect($notification->fresh()->read_at)->toBeNull();
});

test('users can mark their own notifications as seen', function () {
    $user = User::factory()->create();

    $notification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
    ]);

    expect($notification->read_at)->toBeNull();

    $this->actingAs($user)
        ->put(route('notification.seen', $notification))
        ->assertRedirect();

    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('users cannot mark another users notifications as seen', function () {
    $user = User::factory()->create();
    $anotherUser = User::factory()->create();

    $notification = $anotherUser->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
    ]);

    $this->actingAs($user)
        ->put(route('notification.seen', $notification))
        ->assertForbidden();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('users cannot mark notifications belonging to another model type as seen', function () {
    $user = User::factory()->create();

    $notification = DatabaseNotification::create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'notifiable_type' => Car::class,
        'notifiable_id' => $user->id,
        'data' => [],
    ]);

    $this->actingAs($user)
        ->put(route('notification.seen', $notification))
        ->assertForbidden();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('users can mark an already read notification as seen', function () {
    $user = User::factory()->create();

    $notification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
        'read_at' => now(),
    ]);

    $this->actingAs($user)
        ->put(route('notification.seen', $notification))
        ->assertRedirect();

    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('users cannot mark a nonexistent notification as seen', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('notification.seen', (string) Str::uuid()))
        ->assertNotFound();
});

test('unverified users cannot view notifications', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('notification.index'))
        ->assertRedirect(route('verification.notice'));
});

test('unverified users cannot mark notifications as seen', function () {
    $user = User::factory()->unverified()->create();

    $notification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
    ]);

    $this->actingAs($user)
        ->put(route('notification.seen', $notification))
        ->assertRedirect(route('verification.notice'));

    expect($notification->fresh()->read_at)->toBeNull();
});

test('marking a notification as seen does not mark other notifications as seen', function () {
    $user = User::factory()->create();

    $notification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
    ]);

    $anotherNotification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => OfferMade::class,
        'data' => [],
    ]);

    $this->actingAs($user)
        ->put(route('notification.seen', $notification))
        ->assertRedirect();

    expect($notification->fresh()->read_at)->not->toBeNull()
        ->and($anotherNotification->fresh()->read_at)->toBeNull();
});

test('sellers receive a notification when someone makes an offer on their car', function () {
    Notification::fake();

    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    Notification::assertSentTo(
        $seller,
        OfferMade::class,
        fn (OfferMade $notification) => true
    );
});

test('bidders do not receive notifications about their own offers', function () {
    Notification::fake();

    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    Notification::assertNotSentTo($bidder, OfferMade::class);
});

test('offer notifications contain the correct offer details', function () {
    Notification::fake();

    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    $offer = $car->offers()->firstOrFail();

    Notification::assertSentTo(
        $seller,
        OfferMade::class,
        fn (OfferMade $notification) => $notification->toArray($seller) === [
            'offer_id' => $offer->id,
            'car_id' => $car->id,
            'amount' => 25000,
            'bidder_id' => $bidder->id,
        ]
    );
});
