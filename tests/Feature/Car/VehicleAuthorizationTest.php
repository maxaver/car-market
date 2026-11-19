<?php

use App\Http\Controllers\SellerCarController;
use App\Models\Car;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->car = Car::factory()->for($this->owner, 'owner')->create();
    $this->actingAs($this->owner);
    $this->updates = [
        'year' => 2023,
        'brand' => 'Honda',
        'model' => 'Accord',
        'type' => 'Sedan',
        'price' => 28000,
    ];
});

dataset('restricted vehicle states', [
    'sold' => [true, false],
    'deleted' => [false, true],
    'sold and deleted' => [true, true],
]);

test('owners including administrators cannot edit or update restricted vehicles', function (bool $sold, bool $deleted, bool $admin) {
    $this->owner->forceFill(['is_admin' => $admin])->save();
    $this->car->forceFill([
        'sold_at' => $sold ? now()->subDay() : null,
        'deleted_at' => $deleted ? now()->subHour() : null,
    ])->save();
    $before = $this->car->fresh()->getAttributes();

    $this->get(route('seller.car.edit', $this->car))->assertForbidden();
    foreach (['put', 'patch'] as $method) {
        $this->{$method}(route('seller.car.update', $this->car), $this->updates)->assertForbidden();
    }

    expect(Car::withTrashed()->findOrFail($this->car->id)->getAttributes())->toBe($before);
})->with('restricted vehicle states')->with(['ordinary owner' => false, 'admin owner' => true]);

test('non-owners including administrators remain forbidden across lifecycle states', function (bool $sold, bool $deleted, bool $admin) {
    $this->car->forceFill([
        'sold_at' => $sold ? now()->subDay() : null,
        'deleted_at' => $deleted ? now()->subHour() : null,
    ])->save();
    $before = $this->car->fresh()->getAttributes();
    $otherUser = User::factory()->create();
    $otherUser->forceFill(['is_admin' => $admin])->save();
    $this->actingAs($otherUser);

    $this->get(route('seller.car.show', $this->car))->assertForbidden();
    $this->get(route('seller.car.edit', $this->car))->assertForbidden();
    foreach (['put', 'patch'] as $method) {
        $this->{$method}(route('seller.car.update', $this->car), $this->updates)->assertForbidden();
    }
    $this->delete(route('seller.car.destroy', $this->car))->assertForbidden();
    $this->put(route('seller.car.restore', $this->car))->assertForbidden();

    expect(Car::withTrashed()->findOrFail($this->car->id)->getAttributes())->toBe($before);
})->with([
    'available' => [false, false],
    'sold' => [true, false],
    'deleted' => [false, true],
    'sold and deleted' => [true, true],
])->with(['ordinary non-owner' => false, 'admin non-owner' => true]);

test('available vehicles remain editable by their owners', function (bool $admin) {
    $this->owner->forceFill(['is_admin' => $admin])->save();

    $this->get(route('seller.car.edit', $this->car))->assertOk();
    foreach (['put', 'patch'] as $method) {
        $this->{$method}(route('seller.car.update', $this->car), $this->updates)
            ->assertRedirect(route('seller.car.index'))
            ->assertSessionHas('success', 'Car was changed!');
    }

    $this->assertDatabaseHas('cars', ['id' => $this->car->id, ...$this->updates]);
})->with(['ordinary owner' => false, 'admin owner' => true]);

test('deleting repeatedly and restoring a sold vehicle preserves its exact sale timestamp', function () {
    $soldAt = now()->subDays(2)->format('Y-m-d H:i:s');
    $this->car->forceFill(['sold_at' => $soldAt])->save();

    foreach (range(1, 2) as $attempt) {
        $this->travel(1)->minutes();
        $this->delete(route('seller.car.destroy', $this->car))
            ->assertRedirect()
            ->assertSessionHas('success', 'Car deleted successfully.');
        $deletedCar = Car::withTrashed()->findOrFail($this->car->id);
        expect($deletedCar->trashed())->toBeTrue()
            ->and($deletedCar->sold_at)->toBe($soldAt);
    }

    $this->put(route('seller.car.restore', $this->car))
        ->assertRedirect()
        ->assertSessionHas('success', 'Car was restored!');

    $restored = $this->car->fresh();
    expect($restored->deleted_at)->toBeNull()->and($restored->sold_at)->toBe($soldAt);
    $this->get(route('car.show', $restored))->assertNotFound();
    $this->get(route('car.index'))->assertInertia(fn ($page) => $page->has('cars.data', 0));
});

test('ordinary-user policy update decisions reflect ownership and lifecycle state', function (bool $sold, bool $deleted) {
    $this->car->forceFill([
        'sold_at' => $sold ? now() : null,
        'deleted_at' => $deleted ? now() : null,
    ])->save();

    expect(Gate::forUser($this->owner)->allows('update', $this->car))->toBe(! $sold && ! $deleted)
        ->and(Gate::forUser(User::factory()->create())->allows('update', $this->car))->toBeFalse();
})->with([
    'available' => [false, false],
    'sold' => [true, false],
    'deleted' => [false, true],
    'sold and deleted' => [true, true],
]);

test('updates recheck persisted lifecycle state instead of the stale bound vehicle', function (bool $sold, bool $deleted) {
    Car::whereKey($this->car->id)->update([
        'sold_at' => $sold ? now()->subDay() : null,
        'deleted_at' => $deleted ? now()->subHour() : null,
    ]);
    $before = Car::withTrashed()->findOrFail($this->car->id)->getAttributes();
    $request = Request::create('/seller/car/'.$this->car->id, 'PUT', $this->updates);

    try {
        app(SellerCarController::class)->update($request, $this->car);
        $this->fail('A stale vehicle must not bypass the lifecycle restrictions.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }

    expect(Car::withTrashed()->findOrFail($this->car->id)->getAttributes())->toBe($before);
})->with('restricted vehicle states');

test('a failure after saving an update rolls back all vehicle changes', function () {
    $before = $this->car->fresh()->getAttributes();
    $transactionLevel = DB::transactionLevel();
    $event = 'eloquent.updated: '.Car::class;
    Event::listen($event, function () use ($transactionLevel) {
        expect(DB::transactionLevel())->toBe($transactionLevel + 1);
        throw new RuntimeException('Simulated update failure');
    });
    $this->withoutExceptionHandling();

    try {
        expect(fn () => $this->put(route('seller.car.update', $this->car), $this->updates))
            ->toThrow(RuntimeException::class, 'Simulated update failure');
    } finally {
        Event::forget($event);
    }

    expect($this->car->fresh()->getAttributes())->toBe($before)
        ->and(DB::transactionLevel())->toBe($transactionLevel);
});
