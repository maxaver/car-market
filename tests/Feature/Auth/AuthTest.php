<?php

use App\Models\Car;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('authenticated users cannot view deleted cars directly', function () {
    $seller = User::factory()->create();
    $viewer = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($viewer)
        ->get(route('car.show', $car))
        ->assertNotFound();
});

test('authenticated users can view cars without making an offer', function () {
    $seller = User::factory()->create();
    $viewer = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($viewer)
        ->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('car.id', $car->id)
            ->where('offerMade', null)
        );
});

test('authenticated users cannot view sold cars', function () {
    $seller = User::factory()->create();
    $viewer = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create([
            'sold_at' => now(),
        ]);

    $this->actingAs($viewer)
        ->get(route('car.show', $car))
        ->assertNotFound();
});

test('authenticated users can view cars with images', function () {
    $seller = User::factory()->create();
    $viewer = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $image = $car->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    $this->actingAs($viewer)
        ->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('car.id', $car->id)
            ->has('car.images', 1)
            ->where('car.images.0.id', $image->id)
        );
});

test('authenticated users cannot see another users offer when multiple offers exist', function () {
    $seller = User::factory()->create();
    $viewer = User::factory()->create();
    $otherBidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $car->offers()->create([
        'bidder_id' => $otherBidder->id,
        'amount' => 25000,
    ]);

    $this->actingAs($viewer)
        ->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('offerMade', null)
        );
});

test('authenticated users can see their own offer on a car', function () {
    $owner = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($owner, 'owner')
        ->create();

    $offer = $car->offers()->create([
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->actingAs($bidder)
        ->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('car.id', $car->id)
            ->where('offerMade.id', $offer->id)
            ->where('offerMade.amount', $offer->amount)
        );
});

test('authenticated users cannot see another users offer on a car', function () {
    $owner = User::factory()->create();
    $bidder = User::factory()->create();
    $anotherUser = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($owner, 'owner')
        ->create();

    $car->offers()->create([
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->actingAs($anotherUser)
        ->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('car.id', $car->id)
            ->where('offerMade', null)
        );
});
