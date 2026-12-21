<?php

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seller = User::factory()->create();
    $this->admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $this->admin->save();
    $this->car = Car::factory()->for($this->seller, 'owner')->create(['year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'Sedan', 'price' => 1000]);
    $this->fields = ['year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'Sedan', 'price' => 1000];
});

test('seller and administrator creation cannot override pending defaults', function (bool $admin) {
    $user = $admin ? $this->admin : $this->seller;
    $this->actingAs($user)->post(route('seller.car.store'), [...$this->fields, 'moderation_status' => 'approved', 'moderation_revision' => 99])->assertRedirect();
    $car = $user->cars()->latest('id')->firstOrFail();
    expect($car->moderation_status)->toBe(ModerationStatus::Pending)->and($car->moderation_revision)->toBe(1);
})->with([false, true]);

test('review routes require verified administrators and permit self review', function () {
    $url = route('admin.car.approve', $this->car);
    $this->put($url, ['revision' => 1])->assertRedirect(route('login'));
    $this->actingAs($this->seller)->put($url, ['revision' => 1])->assertForbidden();
    $this->admin->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->admin)->put($url, ['revision' => 1])->assertRedirect(route('verification.notice'));
    $this->admin->forceFill(['email_verified_at' => now()])->save();
    $own = Car::factory()->for($this->admin, 'owner')->create();
    $this->actingAs($this->admin)->put(route('admin.car.approve', $own), ['revision' => 1])->assertRedirect();
    expect($own->fresh()->moderation_status)->toBe(ModerationStatus::Approved);
});

test('approval and rejection record review without incrementing revision or sending notifications', function (bool $reject) {
    Notification::fake();
    $url = route($reject ? 'admin.car.reject' : 'admin.car.approve', $this->car);
    $this->actingAs($this->admin)->put($url, ['revision' => 1, 'reason' => 'Needs correction'])->assertRedirect();
    $car = $this->car->fresh();
    expect($car->moderation_status)->toBe($reject ? ModerationStatus::Rejected : ModerationStatus::Approved)
        ->and($car->moderation_revision)->toBe(1)->and($car->reviewed_by_user_id)->toBe($this->admin->id)
        ->and($car->reviewed_at)->not->toBeNull()->and($car->rejection_reason)->toBe($reject ? 'Needs correction' : null);
    $before = $car->getAttributes();
    $this->put($url, ['revision' => 1, 'reason' => 'Different'])->assertStatus(409);
    expect($this->car->fresh()->getAttributes())->toBe($before);
    Notification::assertNothingSent();
})->with([false, true]);

test('rejection requires a valid reason and review requires a valid revision', function (array $payload, string $error) {
    $before = $this->car->fresh()->getAttributes();
    $this->actingAs($this->admin)->put(route('admin.car.reject', $this->car), $payload)->assertSessionHasErrors($error);
    expect($this->car->fresh()->getAttributes())->toBe($before);
})->with([
    [['revision' => 1], 'reason'], [['revision' => 1, 'reason' => ''], 'reason'],
    [['revision' => 1, 'reason' => '   '], 'reason'], [['revision' => 1, 'reason' => str_repeat('a', 2001)], 'reason'],
    [['reason' => 'valid'], 'revision'], [['revision' => 0, 'reason' => 'valid'], 'revision'],
]);

test('review refuses stale sold deleted or rejected vehicles without mutation', function (string $state) {
    if ($state === 'sold') {
        $this->car->forceFill(['sold_at' => now()])->save();
    }
    if ($state === 'deleted') {
        $this->car->delete();
    }
    if ($state === 'rejected') {
        $this->car->forceFill(['moderation_status' => ModerationStatus::Rejected])->save();
    }
    $before = Car::withTrashed()->findOrFail($this->car->id)->getAttributes();
    $this->actingAs($this->admin)->put(route('admin.car.approve', $this->car), ['revision' => $state === 'stale' ? 2 : 1])->assertStatus(409);
    expect(Car::withTrashed()->findOrFail($this->car->id)->getAttributes())->toBe($before);
})->with(['stale', 'sold', 'deleted', 'rejected']);

test('meaningful seller updates advance revision and resubmit', function (ModerationStatus $status, string $field, mixed $value) {
    $this->car->forceFill(['moderation_status' => $status, 'reviewed_at' => now(), 'reviewed_by_user_id' => $this->admin->id, 'rejection_reason' => 'private'])->save();
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, $field => $value])->assertRedirect();
    $car = $this->car->fresh();
    expect($car->moderation_status)->toBe(ModerationStatus::Pending)->and($car->moderation_revision)->toBe(2)
        ->and($car->reviewed_at)->toBeNull()->and($car->reviewed_by_user_id)->toBeNull()->and($car->rejection_reason)->toBeNull();
})->with(ModerationStatus::cases())->with([['year', 2021], ['brand', 'New'], ['model', 'New'], ['type', 'SUV'], ['price', 2000]]);

test('equivalent saves preserve review metadata and multiple changes advance once', function () {
    $this->car->forceFill(['moderation_status' => ModerationStatus::Rejected, 'reviewed_at' => now(), 'reviewed_by_user_id' => $this->admin->id, 'rejection_reason' => 'private'])->save();
    $before = $this->car->fresh()->getAttributes();
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, 'year' => '2020', 'price' => '1000'])->assertRedirect();
    expect($this->car->fresh()->getAttributes())->toBe($before);
    $this->put(route('seller.car.update', $this->car), [...$this->fields, 'brand' => 'New', 'price' => 2000])->assertRedirect();
    expect($this->car->fresh()->moderation_revision)->toBe(2);
});

test('seller and admin deletion provenance and restoration protect stale tokens', function (bool $adminDelete) {
    $this->actingAs($adminDelete ? $this->admin : $this->seller)->delete(route($adminDelete ? 'admin.car.destroy' : 'seller.car.destroy', $this->car))->assertRedirect();
    $before = Car::withTrashed()->findOrFail($this->car->id)->getAttributes();
    $this->delete(route($adminDelete ? 'admin.car.destroy' : 'seller.car.destroy', $this->car))->assertRedirect();
    expect(Car::withTrashed()->findOrFail($this->car->id)->getAttributes())->toBe($before);
    if ($adminDelete) {
        $this->actingAs($this->seller)->put(route('seller.car.restore', $this->car))->assertForbidden();
    }
    $this->actingAs($this->admin)->put(route('admin.car.restore', $this->car))->assertRedirect();
    expect($this->car->fresh()->moderation_status)->toBe(ModerationStatus::Pending)->and($this->car->fresh()->deletion_origin)->toBeNull();
    $this->put(route('admin.car.approve', $this->car), ['revision' => 1])->assertStatus(409);
})->with([false, true]);

test('legacy deletions require an administrator and sold restoration preserves the sale', function () {
    $this->car->forceFill(['sold_at' => now()])->save();
    $sold = $this->car->fresh()->sold_at;
    $this->car->delete();
    $this->actingAs($this->seller)->put(route('seller.car.restore', $this->car))->assertForbidden();
    $this->actingAs($this->admin)->put(route('admin.car.restore', $this->car))->assertRedirect();
    expect($this->car->fresh()->sold_at)->toBe($sold)->and($this->car->fresh()->moderation_status)->toBe(ModerationStatus::Pending);
    $this->put(route('admin.car.approve', $this->car), ['revision' => $this->car->fresh()->moderation_revision])->assertStatus(409);
});

test('public responses do not expose rejection reasons', function () {
    $this->car->forceFill(['moderation_status' => ModerationStatus::Rejected, 'rejection_reason' => 'private reason'])->save();
    $this->get(route('car.index'))->assertInertia(fn (Assert $page) => $page->has('cars.data', 0));
    $this->get(route('car.show', $this->car))->assertNotFound();
});

test('both review decisions reject stale revisions and ineligible vehicle states', function (string $decision, string $state) {
    if ($state === 'sold') {
        $this->car->forceFill(['sold_at' => now()])->save();
    } elseif ($state === 'deleted') {
        $this->car->delete();
    } elseif ($state === 'approved') {
        $this->car->forceFill(['moderation_status' => ModerationStatus::Approved])->save();
    }
    $before = Car::withTrashed()->findOrFail($this->car->id)->getAttributes();
    $this->actingAs($this->admin)->put(route('admin.car.'.$decision, $this->car), ['revision' => $state === 'stale' ? 2 : 1, 'reason' => 'valid'])->assertStatus(409);
    expect(Car::withTrashed()->findOrFail($this->car->id)->getAttributes())->toBe($before);
})->with(['approve', 'reject'])->with(['stale', 'sold', 'deleted', 'approved']);

test('invalid and unauthorized edits preserve moderation metadata', function () {
    $this->car->forceFill(['moderation_status' => ModerationStatus::Approved, 'reviewed_at' => now(), 'reviewed_by_user_id' => $this->admin->id])->save();
    $before = $this->car->fresh()->getAttributes();
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => -1])->assertSessionHasErrors('price');
    $this->actingAs($this->admin)->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => 2000])->assertForbidden();
    expect($this->car->fresh()->getAttributes())->toBe($before);
});

test('seller restoration clears review information and repeat restoration changes nothing', function () {
    $this->car->forceFill(['moderation_status' => ModerationStatus::Rejected, 'reviewed_at' => now(), 'reviewed_by_user_id' => $this->admin->id, 'rejection_reason' => 'fix'])->save();
    $this->actingAs($this->seller)->delete(route('seller.car.destroy', $this->car))->assertRedirect();
    $this->put(route('seller.car.restore', $this->car))->assertRedirect();
    $car = $this->car->fresh();
    expect($car->moderation_status)->toBe(ModerationStatus::Pending)->and($car->moderation_revision)->toBe(3)
        ->and($car->deletion_origin)->toBeNull()->and($car->reviewed_at)->toBeNull()->and($car->reviewed_by_user_id)->toBeNull()->and($car->rejection_reason)->toBeNull();
    $before = $car->getAttributes();
    $this->put(route('seller.car.restore', $car))->assertNotFound();
    expect($car->fresh()->getAttributes())->toBe($before);
});

test('an administrator owner records the workflow used for deletion', function (bool $adminRoute) {
    $car = Car::factory()->for($this->admin, 'owner')->create();
    $this->actingAs($this->admin)->delete(route($adminRoute ? 'admin.car.destroy' : 'seller.car.destroy', $car))->assertRedirect();
    expect(Car::withTrashed()->findOrFail($car->id)->deletion_origin)->toBe($adminRoute ? 'admin' : 'seller');
})->with([false, true]);
