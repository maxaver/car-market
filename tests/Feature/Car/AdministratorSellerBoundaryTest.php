<?php

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->artisan('migrate')->assertExitCode(0);
});

test('car policy applies the same ownership and lifecycle rules to administrators and ordinary users', function (bool $administrator, bool $owner, bool $sold, bool $deleted) {
    $seller = User::factory()->create();
    $viewer = $owner ? $seller : User::factory()->create();
    $viewer->forceFill(['is_admin' => $administrator])->save();
    $car = Car::factory()->approved()->for($seller, 'owner')->create();
    $car->forceFill(['sold_at' => $sold ? now() : null, 'deleted_at' => $deleted ? now() : null, 'deletion_origin' => $deleted ? 'seller' : null])->save();
    $gate = Gate::forUser($viewer);

    expect($gate->allows('viewAny', $car))->toBeTrue()
        ->and($gate->allows('create', Car::class))->toBeTrue()
        ->and($gate->allows('view', $car))->toBe($owner || (! $sold && ! $deleted))
        ->and($gate->allows('update', $car))->toBe($owner && ! $sold && ! $deleted)
        ->and($gate->allows('delete', $car))->toBe($owner)
        ->and($gate->allows('restore', $car))->toBe($owner && $deleted)
        ->and($gate->allows('forceDelete', $car))->toBeFalse();
})->with([false, true])->with([false, true])->with([false, true])->with([false, true]);

test('an administrator cannot manage another sellers images or accept their offer', function () {
    Storage::fake('public');
    provisionImageTestLock(Storage::disk('public'));
    $seller = User::factory()->create();
    $admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $admin->save();
    $car = Car::factory()->for($seller, 'owner')->create();
    $image = $car->images()->create(['filename' => 'images/existing.jpg']);
    Storage::disk('public')->put($image->filename, 'existing');
    $offer = $car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 1000]);

    $this->actingAs($admin)->get(route('seller.car.image.create', $car))->assertForbidden();
    $this->post(route('seller.car.image.store', $car), ['images' => [UploadedFile::fake()->image('new.jpg')]])->assertForbidden();
    $this->delete(route('seller.car.image.destroy', [$car, $image]))->assertForbidden();
    $this->put(route('seller.offer.accept', $offer))->assertForbidden();

    expect($car->fresh()->sold_at)->toBeNull()
        ->and($offer->fresh()->accepted_at)->toBeNull()
        ->and($car->images()->count())->toBe(1)
        ->and(Storage::disk('public')->get($image->filename))->toBe('existing');
});

test('an administrator can manage their own images and accept an offer', function () {
    Storage::fake('public');
    provisionImageTestLock(Storage::disk('public'));
    $admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $admin->save();
    $car = Car::factory()->approved()->for($admin, 'owner')->create();
    $offer = $car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 1000]);

    $this->actingAs($admin)->post(route('seller.car.image.store', $car), ['images' => [UploadedFile::fake()->image('new.jpg'), UploadedFile::fake()->image('other.jpg')]])->assertRedirect();
    $image = $car->images()->firstOrFail();
    $this->delete(route('seller.car.image.destroy', [$car, $image]))->assertRedirect();
    $car->refresh()->forceFill(['moderation_status' => ModerationStatus::Approved])->save();
    $this->put(route('seller.offer.accept', $offer))->assertRedirect();

    expect($car->images()->count())->toBe(1)
        ->and($offer->fresh()->accepted_at)->not->toBeNull()
        ->and($car->fresh()->sold_at)->not->toBeNull();
});

test('an administrator can view delete and restore their own vehicle', function () {
    $admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $admin->save();
    $car = Car::factory()->for($admin, 'owner')->create();

    $this->actingAs($admin)->get(route('seller.car.show', $car))->assertOk();
    $this->delete(route('seller.car.destroy', $car))->assertRedirect();
    expect($car->fresh()->trashed())->toBeTrue();
    $this->put(route('seller.car.restore', $car))->assertRedirect();
    expect($car->fresh()->trashed())->toBeFalse();
});
