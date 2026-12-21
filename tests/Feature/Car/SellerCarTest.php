<?php

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('sellers cannot create cars for another user', function () {
    $seller = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($seller)
        ->post(route('seller.car.store'), [
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'type' => 'Sedan',
            'year' => 2022,
            'price' => 25000,
            'by_user_id' => $otherUser->id,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('cars', [
        'brand' => 'Toyota',
        'model' => 'Corolla',
        'by_user_id' => $seller->id,
    ]);

    $this->assertDatabaseMissing('cars', [
        'brand' => 'Toyota',
        'model' => 'Corolla',
        'by_user_id' => $otherUser->id,
    ]);
});

test('sellers cannot change car ownership when updating cars', function () {
    $seller = User::factory()->create();
    $otherUser = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->put(route('seller.car.update', $car), [
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'type' => 'Sedan',
            'year' => 2022,
            'price' => 25000,
            'by_user_id' => $otherUser->id,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'by_user_id' => $seller->id,
    ]);
});

test('sellers cannot update another sellers deleted cars', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->put(route('seller.car.update', $car), [
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'type' => 'Sedan',
            'year' => 2022,
            'price' => 25000,
        ])
        ->assertForbidden();
});

test('sellers cannot delete another sellers deleted cars', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->delete(route('seller.car.destroy', $car))
        ->assertForbidden();

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('sellers cannot restore active cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->put(route('seller.car.restore', $car))
        ->assertNotFound();
});

test('sellers can view their own deleted cars directly', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Show')
            ->where('car.id', $car->id)
        );
});

test('sellers cannot view another sellers deleted cars directly', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertNotFound();
});

test('sellers cannot view another sellers sold cars', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create([
            'sold_at' => now(),
        ]);

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertNotFound();
});

test('sellers can view their own sold cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create([
            'sold_at' => now(),
        ]);

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Show')
            ->where('car.id', $car->id)
        );
});

test('sellers can view the car creation page', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller)
        ->get(route('seller.car.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Create')
        );
});

test('sellers can create a car', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 2022,
        'brand' => 'Toyota',
        'model' => 'Camry',
        'type' => 'Sedan',
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertRedirect(route('seller.car.index'))
        ->assertSessionHas('success', 'Vehicle submitted successfully. Your vehicle listing is pending administrator review and will become publicly visible only after approval.');

    $this->assertDatabaseHas('cars', [
        ...$carData,
        'by_user_id' => $seller->id,
        'moderation_status' => ModerationStatus::Pending->value,
    ]);
});

test('car creation requires all fields', function () {
    $seller = User::factory()->create();

    $this->actingAs($seller)
        ->post(route('seller.car.store'), [])
        ->assertSessionHasErrors([
            'year',
            'brand',
            'model',
            'type',
            'price',
        ])
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('cars', 0);
});

test('car creation rejects years before 1970', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 1969,
        'brand' => 'Toyota',
        'model' => 'Camry',
        'type' => 'Sedan',
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['year']);

    $this->assertDatabaseCount('cars', 0);
});

test('car creation rejects years beyond next year', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => date('Y') + 2,
        'brand' => 'Toyota',
        'model' => 'Camry',
        'type' => 'Sedan',
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['year']);

    $this->assertDatabaseCount('cars', 0);
});

test('car creation requires an integer year', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 'abc',
        'brand' => 'Toyota',
        'model' => 'Camry',
        'type' => 'Sedan',
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['year']);

    $this->assertDatabaseCount('cars', 0);
});

test('car creation requires an integer price', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 2022,
        'brand' => 'Toyota',
        'model' => 'Camry',
        'type' => 'Sedan',
        'price' => 'abc',
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['price']);

    $this->assertDatabaseCount('cars', 0);
});

test('car creation rejects brand names longer than 255 characters', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 2022,
        'brand' => str_repeat('A', 256),
        'model' => 'Camry',
        'type' => 'Sedan',
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['brand']);

    $this->assertDatabaseCount('cars', 0);
});

test('car creation rejects model names longer than 255 characters', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 2022,
        'brand' => 'Toyota',
        'model' => str_repeat('A', 256),
        'type' => 'Sedan',
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['model']);

    $this->assertDatabaseCount('cars', 0);
});

test('car creation rejects types longer than 255 characters', function () {
    $seller = User::factory()->create();

    $carData = [
        'year' => 2022,
        'brand' => 'Toyota',
        'model' => 'Camry',
        'type' => str_repeat('A', 256),
        'price' => 25000,
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.store'), $carData)
        ->assertSessionHasErrors(['type']);

    $this->assertDatabaseCount('cars', 0);
});

test('sellers can update their own cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $updatedData = [
        'year' => 2023,
        'brand' => 'Honda',
        'model' => 'Accord',
        'type' => 'Sedan',
        'price' => 28000,
    ];

    $this->actingAs($seller)
        ->put(route('seller.car.update', $car), $updatedData)
        ->assertRedirect(route('seller.car.index'));

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        ...$updatedData,
        'by_user_id' => $seller->id,
    ]);
});

test('sellers cannot update another sellers cars', function () {
    $seller = User::factory()->create();
    $anotherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($anotherSeller, 'owner')
        ->create();

    $updatedData = [
        'year' => 2023,
        'brand' => 'Honda',
        'model' => 'Accord',
        'type' => 'Sedan',
        'price' => 28000,
    ];

    $this->actingAs($seller)
        ->put(route('seller.car.update', $car), $updatedData)
        ->assertForbidden();

    $this->assertDatabaseMissing('cars', [
        'id' => $car->id,
        'brand' => 'Honda',
    ]);
});

test('sellers can view the edit page for their own cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.edit', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Edit')
            ->where('car.id', $car->id)
        );
});

test('sellers cannot view the edit page for another sellers cars', function () {
    $seller = User::factory()->create();
    $anotherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($anotherSeller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.edit', $car))
        ->assertForbidden();
});

test('sellers can delete their own cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->delete(route('seller.car.destroy', $car))
        ->assertRedirect();

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('sellers cannot delete another sellers cars', function () {
    $seller = User::factory()->create();
    $anotherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($anotherSeller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->delete(route('seller.car.destroy', $car))
        ->assertForbidden();

    $this->assertNotSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('sellers can restore their own deleted cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create([
            'deleted_at' => now(),
        ]);
    $car->forceFill(['deletion_origin' => 'seller'])->save();

    $this->actingAs($seller)
        ->put(route('seller.car.restore', $car))
        ->assertRedirect();

    $this->assertNotSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('sellers cannot restore another sellers deleted cars', function () {
    $seller = User::factory()->create();
    $anotherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($anotherSeller, 'owner')
        ->create([
            'deleted_at' => now(),
        ]);

    $this->actingAs($seller)
        ->put(route('seller.car.restore', $car))
        ->assertForbidden();

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('sellers can view their own cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Show')
            ->where('car.id', $car->id)
        );
});

test('sellers cannot view another sellers cars', function () {
    $seller = User::factory()->create();
    $anotherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($anotherSeller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertNotFound();
});

test('sellers can see offers and bidders on their own cars', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $offer = $car->offers()->create([
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Show')
            ->where('car.id', $car->id)
            ->has('car.offers', 1)
            ->where('car.offers.0.id', $offer->id)
            ->where('car.offers.0.bidder.id', $bidder->id)
        );
});

test('sellers can view their own cars when there are no offers', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Show')
            ->where('car.id', $car->id)
            ->has('car.offers', 0)
        );
});

test('sellers cannot accept offers on another sellers cars', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $offer = $car->offers()->create([
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->actingAs($seller)
        ->put(route('seller.offer.accept', $offer))
        ->assertForbidden();

    $this->assertDatabaseHas('offers', [
        'id' => $offer->id,
        'accepted_at' => null,
    ]);

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'sold_at' => null,
    ]);
});

test('sellers can accept offers on their own cars', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $offer = $car->offers()->create([
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->actingAs($seller)
        ->put(route('seller.offer.accept', $offer))
        ->assertRedirect();

    $this->assertDatabaseHas('offers', [
        'id' => $offer->id,
    ]);

    $offer->refresh();

    expect($offer->accepted_at)->not->toBeNull();

    $car->refresh();

    expect($car->sold_at)->not->toBeNull();
});

test('sellers can see only their own cars', function () {
    $seller = User::factory()->create();
    $anotherSeller = User::factory()->create();

    Car::factory()
        ->count(2)
        ->for($seller, 'owner')
        ->create();

    Car::factory()
        ->for($anotherSeller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Index')
            ->has('cars.data', 2)
            ->where('cars.data.0.by_user_id', $seller->id)
            ->where('cars.data.1.by_user_id', $seller->id)
        );
});

test('seller listings normalize sorting and preserve valid sort choices', function (array $query, string $column, string $direction, array $expectedOrder) {
    $seller = User::factory()->create();
    $cars = collect([
        'middle' => ['created_at' => '2026-01-02 00:00:00', 'price' => 300],
        'newest' => ['created_at' => '2026-01-03 00:00:00', 'price' => 100],
        'oldest' => ['created_at' => '2026-01-01 00:00:00', 'price' => 200],
    ])->map(fn (array $attributes) => Car::factory()->for($seller, 'owner')->create($attributes));
    $expectedIds = array_map(fn (string $name) => $cars[$name]->id, $expectedOrder);

    $this->actingAs($seller)
        ->get(route('seller.car.index', $query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['deleted' => false, 'by' => $column, 'order' => $direction])
            ->where('cars.data', fn ($cars) => collect($cars)->pluck('id')->all() === $expectedIds)
        );
})->with([
    'default' => [[], 'created_at', 'desc', ['newest', 'middle', 'oldest']],
    'direction without column' => [['order' => 'asc'], 'created_at', 'desc', ['newest', 'middle', 'oldest']],
    'unsupported column' => [['by' => 'brand', 'order' => 'asc'], 'created_at', 'desc', ['newest', 'middle', 'oldest']],
    'array column' => [['by' => ['price'], 'order' => 'asc'], 'created_at', 'desc', ['newest', 'middle', 'oldest']],
    'invalid direction' => [['by' => 'price', 'order' => 'sideways'], 'price', 'desc', ['middle', 'oldest', 'newest']],
    'array direction' => [['by' => 'price', 'order' => ['asc']], 'price', 'desc', ['middle', 'oldest', 'newest']],
    'omitted direction' => [['by' => 'price'], 'price', 'desc', ['middle', 'oldest', 'newest']],
    'ascending price' => [['by' => 'price', 'order' => 'aSc'], 'price', 'asc', ['newest', 'oldest', 'middle']],
    'descending price' => [['by' => 'price', 'order' => 'DESC'], 'price', 'desc', ['middle', 'oldest', 'newest']],
    'oldest first' => [['by' => 'created_at', 'order' => 'asc'], 'created_at', 'asc', ['oldest', 'middle', 'newest']],
]);

test('seller listings break sort ties across pages and retain filters in links', function (string $column) {
    $seller = User::factory()->create();
    $filters = ['deleted' => '1', 'by' => $column, 'order' => 'asc'];

    $cars = Car::factory()
        ->count(7)
        ->for($seller, 'owner')
        ->create(['price' => 100, 'created_at' => '2026-01-01 00:00:00']);
    $cars->last()->delete();
    $expectedIds = array_reverse($cars->modelKeys());

    $this->actingAs($seller)
        ->get(route('seller.car.index', $filters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['deleted' => true, 'by' => $column, 'order' => 'asc'])
            ->where('cars.data', fn ($cars) => collect($cars)->pluck('id')->all() === array_slice($expectedIds, 0, 5))
            ->where('cars.next_page_url', route('seller.car.index', $filters + ['page' => 2]))
        );

    $this->get(route('seller.car.index', $filters + ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cars.data', fn ($cars) => collect($cars)->pluck('id')->all() === array_slice($expectedIds, 5))
            ->where('cars.prev_page_url', route('seller.car.index', $filters + ['page' => 1]))
        );
})->with(['created_at', 'price']);

test('sellers can view their deleted cars when requested', function () {
    $seller = User::factory()->create();

    Car::factory()
        ->for($seller, 'owner')
        ->create();

    $deletedCar = Car::factory()
        ->for($seller, 'owner')
        ->create([
            'deleted_at' => now(),
        ]);

    $this->actingAs($seller)
        ->get(route('seller.car.index', ['deleted' => true]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Index')
            ->has('cars.data', 2)
            ->where('cars.data', fn ($cars) => collect($cars)->contains(
                fn ($car) => $car['id'] === $deletedCar->id
            ))
        );
});

test('sellers cannot see deleted cars by default', function () {
    $seller = User::factory()->create();

    Car::factory()
        ->for($seller, 'owner')
        ->create();

    Car::factory()
        ->for($seller, 'owner')
        ->create([
            'deleted_at' => now(),
        ]);

    $this->actingAs($seller)
        ->get(route('seller.car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Index')
            ->has('cars.data', 1)
        );
});
