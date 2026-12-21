<?php

use App\Models\Car;
use App\Models\User;

beforeEach(function () {
    $this->seller = User::factory()->create();
    $this->actingAs($this->seller);
    $this->carData = [
        'year' => 2023,
        'brand' => 'Honda',
        'model' => 'Accord',
        'type' => 'Sedan',
    ];
});

dataset('valid vehicle prices', [
    'zero' => 0,
    'ordinary price' => 25000,
    'maximum unsigned integer' => 4294967295,
    'integer string' => '4294967295',
]);

dataset('invalid vehicle prices', [
    'negative' => -1,
    'above maximum' => 4294967296,
    'oversized integer string' => '4294967296',
    'fractional number' => 25000.50,
    'fractional string' => '25000.50',
    'non-numeric string' => 'invalid',
    'missing price' => null,
]);

test('cars can be created with supported prices', function (int|string $price) {
    $this->post(route('seller.car.store'), [...$this->carData, 'price' => $price])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('seller.car.index'))
        ->assertSessionHas('success', 'Vehicle submitted successfully. Your vehicle listing is pending administrator review and will become publicly visible only after approval.');

    $this->assertDatabaseHas('cars', [
        ...$this->carData,
        'price' => $price,
        'by_user_id' => $this->seller->id,
    ]);
})->with('valid vehicle prices');

test('cars can be updated with supported prices', function (int|string $price) {
    $car = Car::factory()->for($this->seller, 'owner')->create();

    $this->put(route('seller.car.update', $car), [...$this->carData, 'price' => $price])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('seller.car.index'))
        ->assertSessionHas('success', 'Car was changed!');

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        ...$this->carData,
        'price' => $price,
        'by_user_id' => $this->seller->id,
    ]);
})->with('valid vehicle prices');

test('invalid creation prices do not create or change cars', function (int|float|string|null $price) {
    $existingCar = Car::factory()->for($this->seller, 'owner')->create();
    $before = $existingCar->fresh()->getAttributes();

    $this->post(route('seller.car.store'), [...$this->carData, 'price' => $price])
        ->assertSessionHasErrors(['price']);

    $this->assertDatabaseCount('cars', 1);
    expect($existingCar->fresh()->getAttributes())->toBe($before);
})->with('invalid vehicle prices');

test('invalid update prices leave all car fields unchanged', function (int|float|string|null $price) {
    $car = Car::factory()->for($this->seller, 'owner')->create();
    $before = $car->fresh()->getAttributes();
    $this->travel(1)->minutes();

    $this->put(route('seller.car.update', $car), [...$this->carData, 'price' => $price])
        ->assertSessionHasErrors(['price']);

    $this->assertDatabaseCount('cars', 1);
    expect($car->fresh()->getAttributes())->toBe($before);
})->with('invalid vehicle prices');
