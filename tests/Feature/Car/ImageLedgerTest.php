<?php

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\User;
use App\Services\ImageFiles;
use App\Services\ImageStorageLock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->artisan('migrate')->assertExitCode(0);
    Storage::fake('public');
    provisionImageTestLock(Storage::disk('public'));
    $this->owner = User::factory()->create();
    $this->car = Car::factory()->approved()->for($this->owner, 'owner')->create();
    $this->actingAs($this->owner);
});

test('a successful batch is attached atomically and returns the vehicle to pending once', function () {
    $bidder = User::factory()->create();
    $offer = $this->car->offers()->create(['bidder_id' => $bidder->id, 'amount' => 100]);
    $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.jpg')]])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->car->images()->count())->toBe(2)
        ->and($this->car->fresh()->moderation_status)->toBe(ModerationStatus::Pending)
        ->and($this->car->fresh()->moderation_revision)->toBe(2)
        ->and($offer->fresh()->invalidated_at)->toBeNull();
    foreach ($this->car->images as $image) {
        Storage::disk('public')->assertExists($image->filename);
    }
});

test('deleting an image removes its file and refuses deletion of the last image', function () {
    $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.jpg')]])->assertSessionHasNoErrors();
    $image = $this->car->images()->firstOrFail();
    $path = $image->filename;
    $this->delete(route('seller.car.image.destroy', [$this->car, $image]))->assertRedirect()->assertSessionHasNoErrors();
    expect($this->car->images()->count())->toBe(1)->and($this->car->fresh()->moderation_revision)->toBe(3);
    Storage::disk('public')->assertMissing($path);
    $last = $this->car->images()->firstOrFail();
    $this->delete(route('seller.car.image.destroy', [$this->car, $last]))->assertSessionHasErrors('image');
    expect($this->car->fresh()->moderation_revision)->toBe(3);
});

test('a legacy shared path is preserved until its final image reference is deleted', function () {
    $path = 'images/'.str_repeat('x', 40).'.jpg';
    Storage::disk('public')->put($path, 'shared');
    $other = Car::factory()->for($this->owner, 'owner')->create();
    $first = $this->car->images()->create(['filename' => $path]);
    $second = $other->images()->create(['filename' => $path]);
    $this->car->images()->create(['filename' => 'images/'.str_repeat('y', 40).'.jpg']);
    $other->images()->create(['filename' => 'images/'.str_repeat('z', 40).'.jpg']);
    $this->delete(route('seller.car.image.destroy', [$this->car, $first]))->assertRedirect();
    Storage::disk('public')->assertExists($path);
    $this->delete(route('seller.car.image.destroy', [$other, $second]))->assertRedirect();
    Storage::disk('public')->assertMissing($path);
});

test('image additions resubmit each moderation state and suspend offers without invalidation', function (ModerationStatus $state) {
    $this->car->forceFill(['moderation_status' => $state, 'reviewed_at' => now(), 'reviewed_by_user_id' => $this->owner->id, 'rejection_reason' => 'old'])->save();
    $offer = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 100]);
    $before = $offer->fresh()->getAttributes();
    $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png')]])->assertSessionHasNoErrors();
    $car = $this->car->fresh();
    expect($car->moderation_status)->toBe(ModerationStatus::Pending)->and($car->moderation_revision)->toBe(2)
        ->and($car->reviewed_at)->toBeNull()->and($car->reviewed_by_user_id)->toBeNull()->and($car->rejection_reason)->toBeNull()
        ->and($offer->fresh()->getAttributes())->toBe($before);
    $this->put(route('seller.offer.accept', $offer))->assertStatus(409);
    $admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $admin->save();
    $this->actingAs($admin)->put(route('admin.car.approve', $car), ['revision' => 2])->assertRedirect();
    $this->actingAs($this->owner)->put(route('seller.offer.accept', $offer))->assertRedirect();
})->with(ModerationStatus::cases());

test('sold and other owners vehicles do not allow image mutations', function (bool $otherOwner) {
    $image = $this->car->images()->create(['filename' => 'images/'.str_repeat('p', 40).'.jpg']);
    $this->car->images()->create(['filename' => 'images/'.str_repeat('q', 40).'.jpg']);
    if ($otherOwner) {
        $other = User::factory()->create()->forceFill(['is_admin' => true]);
        $other->save();
        $this->actingAs($other);
    } else {
        $this->car->forceFill(['sold_at' => now()])->save();
    }
    $before = $this->car->fresh()->getAttributes();
    $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png')]])->assertForbidden();
    $this->delete(route('seller.car.image.destroy', [$this->car, $image]))->assertForbidden();
    expect($this->car->fresh()->getAttributes())->toBe($before)->and($this->car->images()->count())->toBe(2);
})->with([false, true]);

test('legacy above-limit vehicles can reduce their image count but cannot add more', function () {
    foreach (range(1, 6) as $i) {
        $this->car->images()->create(['filename' => 'images/'.str_repeat((string) $i, 40).'.jpg']);
    }
    $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png')]])->assertSessionHasErrors('images');
    expect($this->car->images()->count())->toBe(6)->and($this->car->fresh()->moderation_revision)->toBe(1);
    $image = $this->car->images()->firstOrFail();
    $this->delete(route('seller.car.image.destroy', [$this->car, $image]))->assertRedirect();
    expect($this->car->images()->count())->toBe(5)->and($this->car->fresh()->moderation_revision)->toBe(2);
});

test('missing and unsafe lock files refuse uploads before files are created', function (bool $symlink) {
    $disk = Storage::disk('public');
    $lock = $disk->path('.car-image-maintenance.lock');
    unlink($lock);
    if ($symlink) {
        $disk->put('unrelated', 'keep');
        symlink($disk->path('unrelated'), $lock);
    }
    $this->withoutExceptionHandling();
    expect(fn () => $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png')]]))->toThrow(RuntimeException::class);
    expect($this->car->images()->count())->toBe(0);
})->with([false, true]);

test('an ambiguous response after a committed attachment does not delete the attached file', function () {
    $event = 'eloquent.updated: '.Car::class;
    Event::listen($event, function (): void {
        DB::afterCommit(fn () => throw new RuntimeException('Simulated lost commit response.'));
    });
    try {
        $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('committed.png')]])->assertRedirect()->assertSessionHasNoErrors();
    } finally {
        Event::forget($event);
    }
    $image = $this->car->images()->sole();
    Storage::disk('public')->assertExists($image->filename);
    expect($this->car->fresh()->moderation_revision)->toBe(2);
});

test('an enclosing transaction rollback preserves both deleted image record and file', function () {
    $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]])->assertSessionHasNoErrors();
    $image = $this->car->images()->firstOrFail();
    $path = $image->filename;
    $before = $this->car->fresh()->getAttributes();
    DB::beginTransaction();
    try {
        $this->delete(route('seller.car.image.destroy', [$this->car, $image]))->assertRedirect();
        $this->assertModelMissing($image);
        Storage::disk('public')->assertExists($path);
    } finally {
        DB::rollBack();
    }
    $this->assertModelExists($image);
    Storage::disk('public')->assertExists($path);
    expect($this->car->fresh()->getAttributes())->toBe($before);
});

test('a failed moderation update rolls back the image batch and leaves offer history unchanged', function () {
    $offer = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 100]);
    $carBefore = $this->car->fresh()->getAttributes();
    $offerBefore = $offer->fresh()->getAttributes();
    $event = 'eloquent.saving: '.Car::class;
    Event::listen($event, fn () => throw new RuntimeException('Synthetic moderation failure'));
    try {
        $this->post(route('seller.car.image.store', $this->car), ['images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')]])->assertSessionHasErrors('images');
    } finally {
        Event::forget($event);
    }
    expect($this->car->images()->count())->toBe(0)->and($this->car->fresh()->getAttributes())->toBe($carBefore)
        ->and($offer->fresh()->getAttributes())->toBe($offerBefore);
    expect(Storage::disk('public')->allFiles('images'))->toBeEmpty();
});

test('a soft deleted vehicle reference keeps the shared file', function () {
    $path = 'images/'.str_repeat('q', 40).'.jpg';
    Storage::disk('public')->put($path, 'shared');
    $image = $this->car->images()->create(['filename' => $path]);
    $this->car->images()->create(['filename' => 'images/'.str_repeat('w', 40).'.jpg']);
    $other = Car::factory()->for($this->owner, 'owner')->create();
    $other->images()->create(['filename' => $path]);
    $other->delete();
    $this->delete(route('seller.car.image.destroy', [$this->car, $image]))->assertRedirect();
    $this->assertModelMissing($image);
    expect(Storage::disk('public')->get($path))->toBe('shared');
});

test('unsafe paths and symlinks are never deleted', function (bool $link) {
    $disk = Storage::disk('public');
    $disk->makeDirectory('images');
    $disk->put('target.jpg', 'keep');
    $path = $link ? 'images/'.str_repeat('t', 40).'.jpg' : '../target.jpg';
    if ($link) {
        symlink($disk->path('target.jpg'), $disk->path($path));
    }
    app(ImageFiles::class)->cleanup($path);
    expect($disk->get('target.jpg'))->toBe('keep');
    if ($link) {
        expect(is_link($disk->path($path)))->toBeTrue();
    }
})->with([false, true]);

test('file cleanup retains files while the shared lock is held', function () {
    $path = 'images/'.str_repeat('n', 40).'.jpg';
    Storage::disk('public')->put($path, 'keep');
    $lock = app(ImageStorageLock::class);
    expect($lock->acquire(false))->toBeTrue();
    try {
        app(ImageFiles::class)->cleanup($path);
        Storage::disk('public')->assertExists($path);
    } finally {
        $lock->release();
    }
    app(ImageFiles::class)->cleanup($path);
    Storage::disk('public')->assertMissing($path);
});

test('image writing requires the shared lock and no enclosing transaction', function () {
    $service = app(ImageFiles::class);
    $file = UploadedFile::fake()->image('guard.png');
    $owned = [];
    expect(fn () => $service->write($file, $owned))->toThrow(RuntimeException::class);
    expect($service->beginUpload())->toBeTrue();
    try {
        DB::beginTransaction();
        try {
            expect(fn () => $service->write($file, $owned))->toThrow(RuntimeException::class);
        } finally {
            DB::rollBack();
        }
    } finally {
        $service->endUpload();
    }
    expect($owned)->toBeEmpty();
});

test('cleanup retains a file when its ownership identity is uncertain', function () {
    $path = 'images/cm_'.str_repeat('i', 40).'.jpg';
    Storage::disk('public')->put($path, 'original');
    app(ImageFiles::class)->cleanup($path, ['dev' => -1, 'ino' => -1]);
    expect(Storage::disk('public')->get($path))->toBe('original');
});

test('cleanup retains a file if the database reference check fails', function () {
    $path = 'images/cm_'.str_repeat('j', 40).'.jpg';
    Storage::disk('public')->put($path, 'keep');
    $fail = true;
    DB::connection()->beforeExecuting(function (string $query) use (&$fail): void {
        if ($fail && str_contains(strtolower($query), 'car_images')) {
            $fail = false;
            throw new RuntimeException('Synthetic reference check failure');
        }
    });
    expect(fn () => app(ImageFiles::class)->cleanup($path))->toThrow(RuntimeException::class);
    expect(Storage::disk('public')->get($path))->toBe('keep');
});
