<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('provides secure representative images for owned listings across lifecycle states', function () {
    $seller = User::factory()->create();
    $active = Car::factory()->for($seller, 'owner')->create();
    $removed = $active->images()->create(['filename' => 'removed.jpg']);
    $first = $active->images()->create(['filename' => 'first.jpg']);
    $active->images()->create(['filename' => 'later.jpg']);
    $removed->delete();
    $sold = Car::factory()->for($seller, 'owner')->create(['sold_at' => now()]);
    $soldImage = $sold->images()->create(['filename' => 'sold.jpg']);
    $deleted = Car::factory()->for($seller, 'owner')->create(['sold_at' => now()]);
    $deletedImage = $deleted->images()->create(['filename' => 'deleted.jpg']);
    $deleted->delete();
    $empty = Car::factory()->for($seller, 'owner')->create();
    $otherSeller = User::factory()->create();
    Car::factory()->for($otherSeller, 'owner')->create()->images()->create(['filename' => 'other.jpg']);

    $this->actingAs($seller)->get(route('seller.car.index', ['deleted' => 1]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('cars.data', 4)
        ->where('cars.data.0.id', $empty->id)
        ->where('cars.data.0.representative_image', null)
        ->where('cars.data.1.id', $deleted->id)
        ->where('cars.data.1.representative_image.id', $deletedImage->id)
        ->where('cars.data.1.representative_image.src', '/car-images/'.$deletedImage->id)
        ->missing('cars.data.1.representative_image.filename')
        ->where('cars.data.2.id', $sold->id)
        ->where('cars.data.2.representative_image.id', $soldImage->id)
        ->where('cars.data.3.id', $active->id)
        ->where('cars.data.3.representative_image.id', $first->id)
        ->where('cars.data.3.representative_image.src', '/car-images/'.$first->id)
        ->missing('cars.data.3.representative_image.filename')
        );
});

it('loads representative images in one query for a five car seller page', function () {
    $seller = User::factory()->create();
    $cars = Car::factory()->count(6)->for($seller, 'owner')->create();
    foreach ($cars as $car) {
        $car->images()->createMany([['filename' => 'first.jpg'], ['filename' => 'second.jpg']]);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($seller)->get(route('seller.car.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('cars.data', 5)->where('cars.total', 6));
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(
        fn ($query) => str_contains(strtolower($query), 'min(') && str_contains(strtolower($query), 'car_images')
    );
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1);
});
