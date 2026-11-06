<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('sellers cannot upload images to their own deleted cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $image = UploadedFile::fake()->image('car.jpg');

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [$image],
        ])
        ->assertNotFound();

    $this->assertDatabaseCount('car_images', 0);

    expect(Storage::disk('public')->allFiles('images'))->toBeEmpty();
});

test('sellers cannot view the image upload page for their own deleted cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($seller)
        ->get(route('seller.car.image.create', $car))
        ->assertNotFound();
});

test('sellers cannot delete images from their own deleted cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    Storage::disk('public')->put('images/car.jpg', 'fake image');

    $image = $car->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    $car->delete();

    $this->actingAs($seller)
        ->delete(route('seller.car.image.destroy', [$car, $image]))
        ->assertNotFound();

    $this->assertDatabaseHas('car_images', [
        'id' => $image->id,
    ]);

    expect(Storage::disk('public')->exists('images/car.jpg'))->toBeTrue();
});

test('sellers can upload multiple images to their own cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $images = [
        UploadedFile::fake()->image('front.jpg'),
        UploadedFile::fake()->image('side.jpg'),
        UploadedFile::fake()->image('interior.jpg'),
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => $images,
        ])
        ->assertRedirect();

    $this->assertDatabaseCount('car_images', 3);

    $storedImages = $car->images()->get();

    expect($storedImages)->toHaveCount(3);

    foreach ($storedImages as $image) {
        expect($image->filename)->toStartWith('images/');
        expect(Storage::disk('public')->exists($image->filename))->toBeTrue();
    }
});

test('sellers cannot upload a batch containing an invalid image', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $images = [
        UploadedFile::fake()->image('front.jpg'),
        UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
    ];

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => $images,
        ])
        ->assertSessionHasErrors('images.1');

    $this->assertDatabaseCount('car_images', 0);

    expect(Storage::disk('public')->allFiles('images'))->toBeEmpty();
});

test('sellers cannot upload an empty image array', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [],
        ])
        ->assertRedirect();

    $this->assertDatabaseCount('car_images', 0);

    expect(Storage::disk('public')->allFiles('images'))->toBeEmpty();
});

test('sellers cannot view the image upload page for another sellers cars', function () {
    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.image.create', $car))
        ->assertForbidden();
});

test('sellers can view the image upload page for their own cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->get(route('seller.car.image.create', $car))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/CarImage/Create')
            ->where('car.id', $car->id)
            ->has('car.images', 0)
        );
});

test('guests cannot view the image upload page', function () {
    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $this->get(route('seller.car.image.create', $car))
        ->assertRedirect(route('login'));
});

test('sellers can upload images to their own cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = UploadedFile::fake()->image('car.jpg');

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [$image],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('car_images', [
        'car_id' => $car->id,
        'filename' => 'images/'.$image->hashName(),
    ]);

    expect(
        Storage::disk('public')->exists('images/'.$image->hashName())
    )->toBeTrue();
});

test('sellers cannot upload images to another sellers cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $image = UploadedFile::fake()->image('car.jpg');

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [$image],
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('car_images', 0);

    expect(
        Storage::disk('public')->exists('images/'.$image->hashName())
    )->toBeFalse();
});

test('image uploads reject unsupported file formats', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [$file],
        ])
        ->assertSessionHasErrors('images.0');

    $this->assertDatabaseCount('car_images', 0);
});

test('image uploads reject files larger than 5000 KB', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = UploadedFile::fake()->image('car.jpg')->size(5001);

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), [
            'images' => [$image],
        ])
        ->assertSessionHasErrors('images.0');

    $this->assertDatabaseCount('car_images', 0);
});

test('sellers cannot delete images from another sellers cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();
    $otherSeller = User::factory()->create();

    $car = Car::factory()
        ->for($otherSeller, 'owner')
        ->create();

    $image = $car->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    Storage::disk('public')->put('images/car.jpg', 'fake image content');

    $this->actingAs($seller)
        ->delete(route('seller.car.image.destroy', [$car, $image]))
        ->assertForbidden();

    $this->assertDatabaseHas('car_images', [
        'id' => $image->id,
    ]);

    expect(Storage::disk('public')->exists('images/car.jpg'))->toBeTrue();
});

test('sellers cannot delete images belonging to another car', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car1 = Car::factory()->for($seller, 'owner')->create();
    $car2 = Car::factory()->for($seller, 'owner')->create();

    $image = $car2->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    Storage::disk('public')->put('images/car.jpg', 'fake image content');

    $this->actingAs($seller)
        ->delete(route('seller.car.image.destroy', [$car1, $image]))
        ->assertNotFound();

    $this->assertDatabaseHas('car_images', [
        'id' => $image->id,
    ]);

    expect(Storage::disk('public')->exists('images/car.jpg'))->toBeTrue();
});

test('sellers can delete images from their own cars', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = $car->images()->create([
        'filename' => 'images/car.jpg',
    ]);

    Storage::disk('public')->put('images/car.jpg', 'fake image content');

    $this->actingAs($seller)
        ->delete(route('seller.car.image.destroy', [$car, $image]))
        ->assertRedirect();

    $this->assertDatabaseMissing('car_images', [
        'id' => $image->id,
    ]);

    expect(Storage::disk('public')->exists('images/car.jpg'))->toBeFalse();
});

test('guests cannot upload images', function () {
    Storage::fake('public');

    $seller = User::factory()->create();

    $car = Car::factory()
        ->for($seller, 'owner')
        ->create();

    $image = UploadedFile::fake()->image('car.jpg');

    $this->post(route('seller.car.image.store', $car), [
        'images' => [$image],
    ])
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('car_images', 0);
});
