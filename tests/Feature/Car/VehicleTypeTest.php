<?php

use App\Enums\ModerationStatus;
use App\Enums\VehicleType;
use App\Http\Controllers\SellerCarController;
use App\Models\Car;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seller = User::factory()->create();
    $this->car = Car::factory()->approved()->for($this->seller, 'owner')->create([
        'year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'sedan', 'price' => 1000,
    ]);
    $this->fields = ['year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'sedan', 'price' => 1000];
    $this->actingAs($this->seller);
});

dataset('supported vehicle types', ['Convertible', 'Coupe', 'Hatchback', 'Pickup', 'Sedan', 'SUV', 'Van', 'Wagon', 'Other']);

test('each supported type can be created and used for an update', function (string $type) {
    $this->post(route('seller.car.store'), [...$this->fields, 'type' => $type])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('cars', ['by_user_id' => $this->seller->id, 'type' => $type]);
    $this->put(route('seller.car.update', $this->car), [...$this->fields, 'type' => $type])->assertSessionHasNoErrors();
    expect($this->car->fresh()->type)->toBe($type);
})->with('supported vehicle types');

test('creation and updates reject invalid types without mutation', function (mixed $type) {
    $offer = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 500]);
    $before = $this->car->fresh()->getAttributes();
    $offerBefore = $offer->fresh()->getAttributes();
    $this->post(route('seller.car.store'), [...$this->fields, 'type' => $type])->assertSessionHasErrors('type');
    $this->assertDatabaseCount('cars', 1);
    $this->put(route('seller.car.update', $this->car), [...$this->fields, 'type' => $type])->assertSessionHasErrors('type');
    expect($this->car->fresh()->getAttributes())->toBe($before)->and($offer->fresh()->getAttributes())->toBe($offerBefore);
})->with(['unsupported' => 'spaceship', 'wrong case' => 'suv', 'empty' => '', 'number' => 42, 'array' => [['Sedan']], 'boolean' => true]);

test('type is required for creation and updates', function () {
    $fields = $this->fields;
    unset($fields['type']);
    $this->post(route('seller.car.store'), $fields)->assertSessionHasErrors('type');
    $this->put(route('seller.car.update', $this->car), $fields)->assertSessionHasErrors('type');
});

test('legacy no-op preserves the vehicle and offers', function () {
    $offer = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 500]);
    $before = $this->car->fresh()->getAttributes();
    $offerBefore = $offer->fresh()->getAttributes();
    $this->put(route('seller.car.update', $this->car), $this->fields)->assertSessionHasNoErrors();
    expect($this->car->fresh()->getAttributes())->toBe($before)->and($offer->fresh()->getAttributes())->toBe($offerBefore);
});

test('legacy replacement and unrelated edits follow the moderation lifecycle', function (array $changes, string $expectedType) {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->car->forceFill(['reviewed_at' => now(), 'reviewed_by_user_id' => $admin->id, 'rejection_reason' => 'review'])->save();
    $offer = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 500]);
    $this->put(route('seller.car.update', $this->car), [...$this->fields, ...$changes])->assertSessionHasNoErrors();
    $car = $this->car->fresh();
    expect($car->type)->toBe($expectedType)->and($car->moderation_status)->toBe(ModerationStatus::Pending)
        ->and($car->moderation_revision)->toBe(2)->and($car->reviewed_at)->toBeNull()
        ->and($car->reviewed_by_user_id)->toBeNull()->and($car->rejection_reason)->toBeNull()
        ->and($offer->fresh()->invalidated_at)->not->toBeNull();
    $this->actingAs($admin)->put(route('admin.car.approve', $car), ['revision' => 1])->assertStatus(409);
})->with([[['type' => 'SUV'], 'SUV'], [['brand' => 'New'], 'sedan']]);

test('legacy exceptions belong only to the freshly locked vehicle', function () {
    $other = Car::factory()->for($this->seller, 'owner')->create(['type' => 'other legacy']);
    $this->put(route('seller.car.update', $this->car), [...$this->fields, 'type' => $other->type])->assertSessionHasErrors('type');
    $this->car->forceFill(['type' => 'Sedan'])->save();
    $this->put(route('seller.car.update', $this->car), $this->fields)->assertSessionHasErrors('type');

    $stale = $this->car->fresh();
    $stale->type = 'sedan';
    $request = Request::create('/', 'PUT', $this->fields);
    expect(fn () => app(SellerCarController::class)->update($request, $stale))->toThrow(ValidationException::class);
    expect($this->car->fresh()->type)->toBe('Sedan');
});

test('seller pages receive ordered standard options and only their own current type', function () {
    $options = array_map(fn (string $value): array => ['value' => $value, 'label' => $value],
        ['Convertible', 'Coupe', 'Hatchback', 'Pickup', 'Sedan', 'SUV', 'Van', 'Wagon', 'Other']);
    $other = Car::factory()->for($this->seller, 'owner')->create(['type' => 'other legacy']);
    $this->get(route('seller.car.create'))->assertInertia(fn (Assert $page) => $page
        ->component('Seller/Create')->where('vehicleTypes', $options)->missing('car'));
    $this->get(route('seller.car.edit', $this->car))->assertInertia(fn (Assert $page) => $page
        ->component('Seller/Edit')->where('vehicleTypes', $options)->where('car.type', 'sedan'));
    $this->get(route('seller.car.edit', $other))->assertInertia(fn (Assert $page) => $page
        ->where('vehicleTypes', $options)->where('car.type', 'other legacy'));
});

test('factory types are supported and legacy records retain public visibility rules', function () {
    foreach (range(1, 30) as $_) {
        expect(Car::factory()->make()->type)->toBeIn(VehicleType::values());
    }
    $this->get(route('car.show', $this->car))->assertInertia(fn (Assert $page) => $page->where('car.type', 'sedan'));
    $this->car->forceFill(['moderation_status' => ModerationStatus::Pending])->save();
    $this->get(route('car.show', $this->car))->assertNotFound();
});
