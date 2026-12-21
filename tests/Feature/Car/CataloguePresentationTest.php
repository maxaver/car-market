<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('serializes only the earliest remaining image belonging to each displayed car', function () {
    $seller = User::factory()->create();
    $withoutImage = Car::factory()->approved()->for($seller, 'owner')->create();
    $oneImage = Car::factory()->approved()->for($seller, 'owner')->create();
    $single = $oneImage->images()->create(['filename' => 'single.jpg']);
    $multiple = Car::factory()->approved()->for($seller, 'owner')->create();
    $removed = $multiple->images()->create(['filename' => 'removed.jpg']);
    $first = $multiple->images()->create(['filename' => 'first.jpg']);
    $multiple->images()->create(['filename' => 'later.jpg']);
    $removed->delete();
    Car::factory()->approved()->for($seller, 'owner')->create(['sold_at' => now()])->images()->create(['filename' => 'sold.jpg']);
    $deleted = Car::factory()->approved()->for($seller, 'owner')->create();
    $deleted->images()->create(['filename' => 'deleted.jpg']);
    $deleted->delete();

    $this->get(route('car.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('cars.data', 3)
        ->where('cars.data.0.id', $multiple->id)
        ->where('cars.data.0.representative_image.id', $first->id)
        ->where('cars.data.0.representative_image.src', '/car-images/'.$first->id)
        ->missing('cars.data.0.representative_image.filename')
        ->where('cars.data.1.id', $oneImage->id)
        ->where('cars.data.1.representative_image.id', $single->id)
        ->where('cars.data.2.id', $withoutImage->id)
        ->where('cars.data.2.representative_image', null)
    );
});

it('uses one bounded image query for a page of cars', function () {
    $seller = User::factory()->create();
    $cars = Car::factory()->approved()->count(10)->for($seller, 'owner')->create();
    foreach ($cars as $car) {
        $car->images()->createMany([['filename' => 'first.jpg'], ['filename' => 'second.jpg']]);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('car.index'))->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($query) => str_contains(strtolower($query), 'car_images'));
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1);
    expect(strtolower($queries->first()))->toContain('min(');
});

it('reports whether public vehicles exist for empty results', function (string $scenario, array $query, bool $available, int $total) {
    $seller = User::factory()->create();
    if ($scenario === 'available') {
        Car::factory()->approved()->for($seller, 'owner')->create(['price' => 100]);
    } elseif ($scenario === 'hidden') {
        Car::factory()->approved()->for($seller, 'owner')->create(['sold_at' => now()]);
        Car::factory()->approved()->for($seller, 'owner')->create()->delete();
    }

    $this->get(route('car.index', $query))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('hasAvailableCars', $available)
        ->where('cars.total', $total)
        ->has('cars.data', 0)
    );
})->with([
    'empty catalogue' => ['empty', [], false, 0],
    'only sold and deleted' => ['hidden', [], false, 0],
    'filtered empty catalogue' => ['empty', ['priceFrom' => '200'], false, 0],
    'filtered no matches' => ['available', ['priceFrom' => '200'], true, 0],
    'reversed range' => ['available', ['priceFrom' => '200', 'priceTo' => '50'], true, 0],
    'out of range page' => ['available', ['page' => 2, 'priceFrom' => '50'], true, 1],
]);

it('checks unfiltered existence only when filtered results are empty', function (array $query, bool $needsExistenceCheck) {
    $seller = User::factory()->create();
    Car::factory()->approved()->for($seller, 'owner')->create(['price' => 100]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('car.index', $query))->assertOk();
    $existenceQueries = collect(DB::getQueryLog())->filter(
        fn ($query) => str_contains(strtolower($query['query']), 'exists(')
    );
    DB::disableQueryLog();

    expect($existenceQueries)->toHaveCount($needsExistenceCheck ? 1 : 0);
})->with([
    'unfiltered results' => [[], false],
    'filtered results' => [['priceFrom' => '50'], false],
    'out of range results' => [['page' => 2, 'priceFrom' => '50'], false],
    'filtered without results' => [['priceFrom' => '200'], true],
]);
