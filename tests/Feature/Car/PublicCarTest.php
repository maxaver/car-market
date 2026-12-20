<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot view notifications', function () {
    $this->get(route('notification.index'))
        ->assertRedirect(route('login'));
});

test('guests cannot restore deleted cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->put(route('seller.car.restore', $car))
        ->assertRedirect(route('login'));

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('unverified users cannot restore deleted cars', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->put(route('seller.car.restore', $car))
        ->assertRedirect(route('verification.notice'));

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('guests cannot delete cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->delete(route('seller.car.destroy', $car))
        ->assertRedirect(route('login'));

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'deleted_at' => null,
    ]);
});

test('unverified users cannot delete cars', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->delete(route('seller.car.destroy', $car))
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'deleted_at' => null,
    ]);
});

test('guests cannot update cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create([
            'brand' => 'Toyota',
            'model' => 'Corolla',
        ]);

    $this->put(route('seller.car.update', $car), [
        'brand' => 'Honda',
        'model' => 'Civic',
        'type' => 'Sedan',
        'year' => 2022,
        'price' => 25000,
    ])->assertRedirect(route('login'));

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'brand' => 'Toyota',
        'model' => 'Corolla',
    ]);
});

test('unverified users cannot update cars', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create([
            'brand' => 'Toyota',
            'model' => 'Corolla',
        ]);

    $this->actingAs($seller)
        ->put(route('seller.car.update', $car), [
            'brand' => 'Honda',
            'model' => 'Civic',
            'type' => 'Sedan',
            'year' => 2022,
            'price' => 25000,
        ])
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'brand' => 'Toyota',
        'model' => 'Corolla',
    ]);
});

test('guests cannot view the car edit page', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->get(route('seller.car.edit', $car))
        ->assertRedirect(route('login'));
});

test('unverified users cannot view the car edit page', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.edit', $car))
        ->assertRedirect(route('verification.notice'));
});

test('guests cannot view seller car details', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->get(route('seller.car.show', $car))
        ->assertRedirect(route('login'));
});

test('unverified users cannot view seller car details', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertRedirect(route('verification.notice'));
});

test('guests cannot view seller deleted car details', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->get(route('seller.car.show', $car))
        ->assertRedirect(route('login'));

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('unverified users cannot view seller deleted car details', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->get(route('seller.car.show', $car))
        ->assertRedirect(route('verification.notice'));

    $this->assertSoftDeleted('cars', [
        'id' => $car->id,
    ]);
});

test('unverified users cannot view the image upload page', function () {
    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.image.create', $car))
        ->assertRedirect(route('verification.notice'));
});

test('unverified users cannot upload car images', function () {
    Storage::fake('public');

    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = UploadedFile::fake()->image('car.jpg');

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [$image],
        ])
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseCount('car_images', 0);

    expect(Storage::disk('public')->allFiles('images'))->toBeEmpty();
});

test('unverified users cannot delete car images', function () {
    Storage::fake('public');

    $seller = User::factory()->unverified()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = $car->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    Storage::disk('public')->put('images/car.jpg', 'fake image content');

    $this->actingAs($seller)
        ->delete(route('seller.car.image.destroy', [$car, $image]))
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseHas('car_images', [
        'id' => $image->id,
        'car_id' => $car->id,
    ]);

    expect(Storage::disk('public')->exists('images/car.jpg'))->toBeTrue();
});

test('guests cannot delete car images', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = $car->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    Storage::disk('public')->put('images/car.jpg', 'fake image content');

    $this->delete(route('seller.car.image.destroy', [$car, $image]))
        ->assertRedirect(route('login'));

    $this->assertDatabaseHas('car_images', [
        'id' => $image->id,
    ]);

    expect(Storage::disk('public')->exists('images/car.jpg'))->toBeTrue();
});

test('guests cannot view image upload page for deleted cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->get(route('seller.car.image.create', $car))
        ->assertRedirect(route('login'));
});

test('guests cannot view the car creation page', function () {
    $this->get(route('seller.car.create'))
        ->assertRedirect(route('login'));
});

test('unverified users cannot view the car creation page', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('seller.car.create'))
        ->assertRedirect(route('verification.notice'));
});

test('guests cannot create cars', function () {
    $this->post(route('seller.car.store'), [
        'brand' => 'Toyota',
        'model' => 'Corolla',
        'type' => 'Sedan',
        'year' => 2022,
        'price' => 25000,
    ])->assertRedirect(route('login'));

    $this->assertDatabaseCount('cars', 0);
});

test('unverified users cannot create cars', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post(route('seller.car.store'), [
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'type' => 'Sedan',
            'year' => 2022,
            'price' => 25000,
        ])
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseCount('cars', 0);
});

test('guests can filter cars by a price range', function () {
    $seller = User::factory()->create();

    Car::factory()->approved()->for($seller, 'owner')->create([
        'price' => 15000,
    ]);

    $matchingCar = Car::factory()->approved()->for($seller, 'owner')->create([
        'price' => 30000,
    ]);

    Car::factory()->approved()->for($seller, 'owner')->create([
        'price' => 50000,
    ]);

    $this->get(route('car.index', [
        'priceFrom' => 20000,
        'priceTo' => 40000,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 1)
            ->where('cars.data.0.id', $matchingCar->id)
        );
});

test('public listings normalize optional price bounds', function (array $query, ?int $min, ?int $max, array $expectedPrices) {
    $seller = User::factory()->create();
    $cars = collect([0, 100, 200, 4294967295])->mapWithKeys(fn (int $price) => [
        $price => Car::factory()->approved()->for($seller, 'owner')->create(['price' => $price, 'created_at' => '2026-01-01 00:00:00']),
    ]);
    $expectedIds = array_map(fn (int $price) => $cars[$price]->id, $expectedPrices);

    $this->get(route('car.index', $query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.priceFrom', $min)
            ->where('filters.priceTo', $max)
            ->where('cars.data', fn ($cars) => collect($cars)->pluck('id')->all() === $expectedIds)
        );
})->with([
    'omitted' => [[], null, null, [4294967295, 200, 100, 0]],
    'blank' => [['priceFrom' => '', 'priceTo' => ' '], null, null, [4294967295, 200, 100, 0]],
    'zero maximum' => [['priceTo' => '0'], null, 0, [0]],
    'zero minimum' => [['priceFrom' => '0'], 0, null, [4294967295, 200, 100, 0]],
    'zero range' => [['priceFrom' => '0', 'priceTo' => '0'], 0, 0, [0]],
    'leading zeros' => [['priceTo' => '000'], null, 0, [0]],
    'malformed maximum' => [['priceFrom' => '200', 'priceTo' => '100junk'], 200, null, [4294967295, 200]],
    'nonnumeric minimum' => [['priceFrom' => 'junk', 'priceTo' => '100'], null, 100, [100, 0]],
    'negative maximum' => [['priceTo' => '-1'], null, null, [4294967295, 200, 100, 0]],
    'fractional minimum' => [['priceFrom' => '100.5'], null, null, [4294967295, 200, 100, 0]],
    'array maximum' => [['priceTo' => ['100']], null, null, [4294967295, 200, 100, 0]],
    'above unsigned maximum' => [['priceFrom' => '4294967296'], null, null, [4294967295, 200, 100, 0]],
    'above PHP integer range' => [['priceFrom' => '999999999999999999999999'], null, null, [4294967295, 200, 100, 0]],
    'unsigned maximum' => [['priceFrom' => '4294967295', 'priceTo' => '4294967295'], 4294967295, 4294967295, [4294967295]],
    'leading zeros at maximum' => [['priceFrom' => '0000000000004294967295'], 4294967295, null, [4294967295]],
    'leading zeros above maximum' => [['priceTo' => '0000000000004294967296'], null, null, [4294967295, 200, 100, 0]],
    'reversed valid range' => [['priceFrom' => '200', 'priceTo' => '100'], 200, 100, []],
]);

test('guests cannot see deleted cars in public listings', function () {
    $seller = User::factory()->create();

    $activeCar = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    Car::factory()->approved()
        ->for($seller, 'owner')
        ->create()
        ->delete();

    $this->get(route('car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 1)
            ->where('cars.data.0.id', $activeCar->id)
        );
});

test('guests cannot view deleted cars directly', function () {
    $seller = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->get(route('car.show', $car))
        ->assertNotFound();
});

test('visitors cannot view sold cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create([
            'sold_at' => now(),
        ]);

    $this->get(route('car.show', $car))
        ->assertNotFound();
});

test('car listings are paginated with 10 cars per page', function () {
    $seller = User::factory()->create();

    Car::factory()->approved()
        ->count(15)
        ->for($seller, 'owner')
        ->create();

    $this->get(route('car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 10)
            ->where('cars.total', 15)
            ->where('cars.current_page', 1)
        );

    $this->get(route('car.index', ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 5)
            ->where('cars.total', 15)
            ->where('cars.current_page', 2)
        );
});

test('public listings break timestamp ties across pages and retain price filters in links', function () {
    $seller = User::factory()->create();
    $filters = ['priceFrom' => 20000];

    $matchingCars = Car::factory()->approved()
        ->count(15)
        ->for($seller, 'owner')
        ->create(['price' => 30000, 'created_at' => '2026-01-01 00:00:00']);
    $expectedIds = array_reverse($matchingCars->modelKeys());

    Car::factory()->approved()
        ->count(5)
        ->for($seller, 'owner')
        ->create(['price' => 10000]);

    $this->get(route('car.index', $filters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cars.data', fn ($cars) => collect($cars)->pluck('id')->all() === array_slice($expectedIds, 0, 10))
            ->where('cars.next_page_url', route('car.index', $filters + ['page' => 2]))
        );

    $this->get(route('car.index', $filters + ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.priceFrom', 20000)
            ->where('cars.data', fn ($cars) => collect($cars)->pluck('id')->all() === array_slice($expectedIds, 10))
            ->where('cars.total', 15)
            ->where('cars.current_page', 2)
            ->where('cars.prev_page_url', route('car.index', $filters + ['page' => 1]))
        );
});

test('guests cannot view seller car listings', function () {
    $this->get(route('seller.car.index'))
        ->assertRedirect(route('login'));
});

test('unverified users cannot view seller car listings', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('seller.car.index'))
        ->assertRedirect(route('verification.notice'));
});

test('guests can view the car listings', function () {
    $this->get(route('car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('filters')
            ->has('cars.data')
        );
});

test('guests can see cars in the listings', function () {
    $user = User::factory()->create();

    Car::factory()->approved()
        ->count(3)
        ->for($user, 'owner')
        ->create();

    $this->get(route('car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 3)
        );
});

test('guests cannot see sold cars in the listings', function () {
    $user = User::factory()->create();

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create();

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create([
            'sold_at' => now(),
        ]);

    $this->get(route('car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 1)
        );
});

test('guests can filter cars by minimum price', function () {
    $user = User::factory()->create();

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['price' => 10000]);

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['price' => 20000]);

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['price' => 30000]);

    $this->get(route('car.index', ['priceFrom' => 20000]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 2)
        );
});

test('guests can filter cars by maximum price', function () {
    $user = User::factory()->create();

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['price' => 10000]);

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['price' => 20000]);

    Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['price' => 30000]);

    $this->get(route('car.index', ['priceTo' => 20000]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 2)
        );
});

test('cars are displayed from newest to oldest', function () {
    $user = User::factory()->create();

    $oldestCar = Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['created_at' => now()->subDays(3)]);

    $newestCar = Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['created_at' => now()]);

    $middleCar = Car::factory()->approved()
        ->for($user, 'owner')
        ->create(['created_at' => now()->subDays(1)]);

    $this->get(route('car.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Index')
            ->has('cars.data', 3)
            ->where('cars.data.0.id', $newestCar->id)
            ->where('cars.data.1.id', $middleCar->id)
            ->where('cars.data.2.id', $oldestCar->id)
        );
});

test('guests can view an individual car', function () {
    $user = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($user, 'owner')
        ->create();

    $this->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('car.id', $car->id)
            ->where('offerMade', null)
        );
});

test('guests can see a car and its images', function () {
    $user = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($user, 'owner')
        ->create();

    $car->images()->createMany([
        ['filename' => 'car-image-1.jpg'],
        ['filename' => 'car-image-2.jpg'],
    ]);

    $this->get(route('car.show', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Car/Show')
            ->where('car.id', $car->id)
            ->has('car.images', 2)
            ->where('car.images.0.filename', 'car-image-1.jpg')
            ->where('car.images.1.filename', 'car-image-2.jpg')
        );
});
