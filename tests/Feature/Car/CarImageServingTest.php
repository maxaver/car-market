<?php

use App\Models\Car;
use App\Models\CarImage;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->disk = Storage::fake('public');
    $this->owner = User::factory()->create();
    $this->car = Car::factory()->approved()->for($this->owner, 'owner')->create();
    $this->image = $this->car->images()->create(['filename' => 'images/car.png']);
    $this->disk->putFileAs('images', UploadedFile::fake()->image('car.png'), 'car.png');
    $this->url = $this->image->src;
});

test('guest image requests serve original bytes with the correct MIME type and no caching', function (string $filename, string $mimeType) {
    $file = UploadedFile::fake()->image($filename);
    $this->image->update(['filename' => 'images/'.$filename]);
    $this->disk->putFileAs('images', $file, $filename);

    $this->get($this->url)
        ->assertOk()
        ->assertHeader('Content-Type', $mimeType)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertStreamedContent($file->getContent());
})->with([
    'JPEG' => ['car.jpg', 'image/jpeg'],
    'PNG' => ['car.png', 'image/png'],
]);

test('HEAD returns image headers without a body and closes the opened stream', function () {
    $stream = $this->disk->readStream($this->image->filename);
    expect(is_resource($stream))->toBeTrue();

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('readStream')->once()->with($this->image->filename)->andReturn($stream);
    Storage::set('public', $disk);

    $response = $this->head($this->url);
    $response->assertNoContent(200)
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect(is_resource($stream))->toBeFalse();
});

test('serialized image URLs stay same-origin behind an HTTPS proxy with a separate asset origin', function () {
    URL::useAssetOrigin('https://assets.example.test');

    $this->withHeader('X-Forwarded-Proto', 'https')
        ->get('http://market.example.test/car/'.$this->car->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('car.images.0.src', '/car-images/'.$this->image->id));
});

test('a verified owner can view images throughout the listing lifecycle', function (bool $sold, bool $deleted) {
    $this->car->forceFill([
        'sold_at' => $sold ? now() : null,
        'deleted_at' => $deleted ? now() : null,
    ])->save();

    $this->actingAs($this->owner)->get($this->url)->assertOk();
})->with([
    'active' => [false, false],
    'sold' => [true, false],
    'deleted' => [false, true],
    'sold and deleted' => [true, true],
]);

test('a previously public image becomes private when its car is sold or deleted', function (bool $sold) {
    $this->get($this->url)->assertOk();

    if ($sold) {
        $this->car->forceFill(['sold_at' => now()])->save();
    } else {
        $this->actingAs($this->owner)
            ->delete(route('seller.car.destroy', $this->car))
            ->assertRedirect();
    }

    $this->actingAsGuest()->get($this->url)
        ->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->disk->assertExists($this->image->filename);
})->with(['sold' => true, 'deleted' => false]);

test('restricted image responses match a missing image for an unverified owner or non-owner', function (bool $sold, bool $owner) {
    config(['app.debug' => true]);
    $this->car->forceFill([
        'sold_at' => $sold ? now() : null,
        'deleted_at' => $sold ? null : now(),
    ])->save();
    $viewer = $owner ? $this->owner : User::factory()->create();
    if ($owner) {
        $viewer->forceFill(['email_verified_at' => null])->save();
    }

    $this->actingAs($viewer);

    $this->getJson(route('car.image.show', ['image' => PHP_INT_MAX]))
        ->assertNoContent(404)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson($this->url)
        ->assertNoContent(404)
        ->assertHeader('Cache-Control', 'no-store, private');
})->with(['sold' => true, 'deleted' => false])
    ->with(['unverified owner' => true, 'verified non-owner' => false]);

test('restoring a listing makes the same image URL public only if the car is unsold', function (bool $sold) {
    $this->car->forceFill(['sold_at' => $sold ? now() : null, 'deletion_origin' => 'seller'])->save();
    $this->car->delete();
    $this->get($this->url)->assertNotFound();

    $this->actingAs($this->owner)
        ->put(route('seller.car.restore', $this->car))
        ->assertRedirect();

    $this->actingAsGuest()->get($this->url)->assertNotFound();
    if (! $sold) {
        $admin = User::factory()->create()->forceFill(['is_admin' => true]);
        $admin->save();
        $this->actingAs($admin)->put(route('admin.car.approve', $this->car), ['revision' => $this->car->fresh()->moderation_revision])->assertRedirect();
        $this->actingAsGuest()->get($this->url)->assertOk();
    }
})->with(['unsold' => false, 'sold' => true]);

test('an image whose parent car is missing returns 404', function () {
    // Simulate an orphaned image during retrieval while keeping the database foreign key intact.
    CarImage::retrieved(static function (CarImage $image): void {
        $image->car_id = PHP_INT_MAX;
    });

    $this->get($this->url)->assertNotFound();
});

test('an image with a missing or unsupported stored file returns 404', function (bool $removeFile) {
    if ($removeFile) {
        $this->disk->delete($this->image->filename);
    } else {
        $this->disk->put($this->image->filename, '<html>Not an image</html>');
    }

    $this->get($this->url)
        ->assertNoContent(404)
        ->assertHeader('Cache-Control', 'no-store, private');
})->with(['missing' => true, 'unsupported content' => false]);

test('an image with a stored path that Flysystem rejects returns an empty 404', function () {
    $this->image->update(['filename' => '../car.png']);

    $this->get($this->url)
        ->assertNoContent(404)
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('an image whose stored path is a directory returns an empty 404', function () {
    $this->image->update(['filename' => 'images']);

    $this->get($this->url)
        ->assertNoContent(404)
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('only the verified owner can open the deleted car gallery', function () {
    $this->car->delete();
    $gallery = route('seller.car.show', $this->car);

    $this->get($gallery)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($gallery)->assertNotFound();

    $this->owner->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->owner)->get($gallery)->assertRedirect(route('verification.notice'));

    $this->owner->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($this->owner)->get($gallery)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Seller/Show')
            ->has('car.images', 1)
            ->where('car.images.0.src', $this->url));
});

test('seller image navigation uses the gallery for deleted cars and the manager for active and sold cars', function () {
    $sold = Car::factory()->for($this->owner, 'owner')->create(['sold_at' => now()]);
    $deleted = Car::factory()->for($this->owner, 'owner')->create();
    $deleted->delete();

    $this->actingAs($this->owner)->get(route('seller.car.index', ['deleted' => true]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cars.data.0.images_url', "/seller/car/{$deleted->id}#images")
            ->where('cars.data.1.images_url', "/seller/car/{$sold->id}/image/create")
            ->where('cars.data.2.images_url', "/seller/car/{$this->car->id}/image/create"));
});
