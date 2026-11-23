<?php

use App\Models\Car;
use App\Models\CarImage;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
        ->assertSessionHasErrors(['images' => 'Select at least one image to upload.'])
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('car_images', 0);

    expect(Storage::disk('public')->allFiles('images'))->toBeEmpty();
});

test('missing or malformed upload data produces a validation error', function (array $payload, string $field) {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), $payload)
        ->assertSessionHasErrors($field)
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('car_images', 0);
    expect($disk->allFiles('images'))->toBeEmpty();
})->with([
    'missing' => [[], 'images'],
    'scalar' => [['images' => 'not an array'], 'images'],
    'associative' => [['images' => ['front' => 'not a file']], 'images'],
    'non-file element' => [['images' => ['not a file']], 'images.0'],
    'nested element' => [['images' => [['nested']]], 'images.0'],
]);

test('a PHP upload error without a temporary file is reported', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $image = new UploadedFile('', 'car.jpg', null, UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), ['images' => [$image]])
        ->assertSessionHasErrors(['images.0' => 'An image failed to upload. Select a file of 5,000 KB or less and try again.'])
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('car_images', 0);
    expect($disk->allFiles('images'))->toBeEmpty();
});

test('image uploads reject a batch of six files before writing any', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $images = array_map(fn (int $index) => UploadedFile::fake()->image("car-{$index}.jpg"), range(1, 6));

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), ['images' => $images])
        ->assertSessionHasErrors(['images' => 'Upload no more than 5 images at a time.'])
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('car_images', 0);
    expect($disk->allFiles('images'))->toBeEmpty();
});

test('sellers can upload five images at the size limit and add more later', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $images = array_map(fn (int $index) => UploadedFile::fake()->image("car-{$index}.png")->size(5000), range(1, 5));
    $upload = route('seller.car.image.store', $car);

    $this->actingAs($seller)
        ->post($upload, ['images' => $images])
        ->assertSessionHas('success', 'Images Uploaded!');

    $this->assertDatabaseCount('car_images', 5);
    expect($disk->allFiles('images'))->toHaveCount(5);

    $this->post($upload, ['images' => [UploadedFile::fake()->image('interior.jpg')]])
        ->assertSessionHas('success', 'Images Uploaded!');

    $this->assertDatabaseCount('car_images', 6);
    expect($disk->allFiles('images'))->toHaveCount(6);
});

test('a failed storage write cleans up the batch and preserves earlier uploads', function (bool $leavesPartialFile) {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $upload = route('seller.car.image.store', $car);
    $previous = UploadedFile::fake()->image('previous.jpg');
    $previousPath = $previous->hashName('images');

    $this->actingAs($seller)
        ->post($upload, ['images' => [$previous]])
        ->assertSessionHas('success');

    $previousContents = $disk->get($previousPath);
    $first = UploadedFile::fake()->image('front.jpg');
    $second = UploadedFile::fake()->image('side.jpg');
    $secondPath = $second->hashName('images');
    $failingDisk = Mockery::mock($disk);
    $failingDisk->shouldReceive('putFileAs')->with('images', $first, $first->hashName())->once()->passthru();
    $failingDisk->shouldReceive('putFileAs')->with('images', $second, $second->hashName())->once()
        ->andReturnUsing(function () use ($disk, $secondPath, $leavesPartialFile): bool {
            if ($leavesPartialFile) {
                $disk->put($secondPath, 'partial image');
            }

            return false;
        });
    Storage::set('public', $failingDisk);

    $this->post($upload, ['images' => [$first, $second]])
        ->assertSessionHasErrors(['images' => 'The images could not be saved. Please try again.'])
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('car_images', 1);
    expect($car->images()->sole()->filename)->toBe($previousPath);
    expect($disk->allFiles('images'))->toBe([$previousPath]);
    expect($disk->get($previousPath))->toBe($previousContents);
})->with([
    'leaves a partial file' => true,
    'creates no file' => false,
]);

test('an existing upload destination preserves the original file and record', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $newFile = UploadedFile::fake()->image('front.jpg');
    $collidingFile = UploadedFile::fake()->image('side.jpg');
    $path = $collidingFile->hashName('images');
    $contents = 'previous image content';
    $disk->put($path, $contents);
    $original = $car->images()->create(['filename' => $path]);

    $this->actingAs($seller)
        ->post(route('seller.car.image.store', $car), ['images' => [$newFile, $collidingFile]])
        ->assertSessionHasErrors(['images' => 'The images could not be saved. Please try again.'])
        ->assertSessionMissing('success');

    $this->assertDatabaseCount('car_images', 1);
    $this->assertDatabaseHas('car_images', $original->getAttributes());
    expect($disk->allFiles('images'))->toBe([$path]);
    expect($disk->get($path))->toBe($contents);
});

test('a database failure rolls back the batch and removes its uploaded files', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $first = UploadedFile::fake()->image('front.jpg');
    $second = UploadedFile::fake()->image('side.jpg');
    $secondPath = $second->hashName('images');
    $stateBeforeFailure = [];
    $event = 'eloquent.creating: '.CarImage::class;

    Event::listen($event, function (CarImage $image) use ($car, $disk, $secondPath, &$stateBeforeFailure): void {
        if ($image->filename === $secondPath) {
            $stateBeforeFailure = [$car->images()->count(), count($disk->allFiles('images'))];
            $image->filename = null;
        }
    });

    try {
        $this->actingAs($seller)
            ->post(route('seller.car.image.store', $car), ['images' => [$first, $second]])
            ->assertSessionHasErrors(['images' => 'The images could not be saved. Please try again.'])
            ->assertSessionMissing('success');
    } finally {
        Event::forget($event);
    }

    expect($stateBeforeFailure)->toBe([1, 2]);
    $this->assertDatabaseCount('car_images', 0);
    expect($disk->allFiles('images'))->toBeEmpty();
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
        ->assertSessionHasErrors(['images.0' => 'Each image must be 5,000 KB or less.']);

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

test('failed image deletion preserves the record and can be retried when the file is missing', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $path = 'images/car.jpg';
    $image = $car->images()->create(['filename' => $path]);
    $delete = route('seller.car.image.destroy', [$car, $image]);
    $disk->put($path, 'fake image content');

    $failingDisk = Mockery::mock($disk);
    $failingDisk->shouldReceive('delete')->with($path)->once()->andReturnFalse();
    Storage::set('public', $failingDisk);

    $this->actingAs($seller)->delete($delete)
        ->assertSessionHas('error', 'The image could not be deleted. Please try again.')
        ->assertSessionMissing('success');

    $this->assertModelExists($image);
    $disk->assertExists($path);

    Storage::set('public', $disk);
    $disk->delete($path);

    $this->delete($delete)->assertSessionHas('success', 'Image was deleted!');

    $this->assertModelMissing($image);
    $disk->assertMissing($path);
});

test('a failed database delete after file removal can be retried', function () {
    $disk = Storage::fake('public');
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $path = 'images/car.jpg';
    $image = $car->images()->create(['filename' => $path]);
    $delete = route('seller.car.image.destroy', [$car, $image]);
    $disk->put($path, 'fake image content');

    $connection = DB::connection();
    $deleteStatement = 'delete from '.$connection->getQueryGrammar()->wrapTable($image->getTable());
    $failDelete = true;
    $connection->beforeExecuting(function (string $query, array $bindings) use ($connection, $deleteStatement, &$failDelete): void {
        if ($failDelete && str_starts_with($query, $deleteStatement)) {
            $failDelete = false;

            throw new QueryException($connection->getName(), $query, $bindings, new PDOException('Simulated image DELETE failure.'));
        }
    });

    $this->actingAs($seller)->delete($delete)
        ->assertSessionHas('error', 'The image could not be deleted. Please try again.')
        ->assertSessionMissing('success');

    expect($failDelete)->toBeFalse();
    $this->assertModelExists($image);
    $disk->assertMissing($path);

    $this->delete($delete)->assertSessionHas('success', 'Image was deleted!');

    $this->assertModelMissing($image);
    $disk->assertMissing($path);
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
