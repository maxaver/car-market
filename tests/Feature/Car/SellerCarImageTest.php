<?php

use App\Models\Car;
use App\Models\CarImage;
use App\Models\User;
use App\Services\ImageFiles;
use App\Services\ImageStorageLock;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('migrate')->assertExitCode(0);
});

function imageStorageFake(): FilesystemAdapter
{
    $disk = Storage::fake('public');
    provisionImageTestLock($disk);

    return $disk;
}

test('sellers cannot upload images to their own deleted cars', function () {
    imageStorageFake();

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
    imageStorageFake();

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
    imageStorageFake();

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
    imageStorageFake();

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
    imageStorageFake();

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
    $disk = imageStorageFake();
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
    $disk = imageStorageFake();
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
    $disk = imageStorageFake();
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

test('sellers can upload five images at the size limit but cannot add another', function () {
    $disk = imageStorageFake();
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
        ->assertSessionHasErrors('images');

    $this->assertDatabaseCount('car_images', 5);
    expect($disk->allFiles('images'))->toHaveCount(5);
});

test('a failed storage write cleans up the batch and preserves earlier uploads', function (bool $leavesPartialFile) {
    $disk = imageStorageFake();
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $upload = route('seller.car.image.store', $car);
    $previous = UploadedFile::fake()->image('previous.jpg');
    $this->actingAs($seller)
        ->post($upload, ['images' => [$previous]])
        ->assertSessionHas('success');
    $previousPath = $car->images()->sole()->filename;

    $previousContents = $disk->get($previousPath);
    $first = UploadedFile::fake()->image('front.jpg');
    $second = UploadedFile::fake()->image('side.jpg');
    $service = Mockery::mock(ImageFiles::class, [app(ImageStorageLock::class)])->makePartial()->shouldAllowMockingProtectedMethods();
    $calls = 0;
    $service->shouldReceive('transfer')->twice()->andReturnUsing(function ($input, $output) use (&$calls, $leavesPartialFile) {
        if (++$calls === 1) {
            return stream_copy_to_stream($input, $output);
        }
        if ($leavesPartialFile) {
            fwrite($output, 'partial image');
        }

        return false;
    });
    app()->instance(ImageFiles::class, $service);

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
    $disk = imageStorageFake();
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $collidingFile = UploadedFile::fake()->image('side.jpg');
    $name = str_repeat('B', 40);
    $path = 'images/cm_'.$name.'.jpg';
    $contents = 'previous image content';
    $disk->put($path, $contents);
    $this->actingAs($seller);
    Str::createRandomStringsUsing(fn (int $length) => str_repeat('B', $length));
    try {
        $this->post(route('seller.car.image.store', $car), ['images' => [$collidingFile]])
            ->assertSessionHasErrors(['images' => 'The images could not be saved. Please try again.'])
            ->assertSessionMissing('success');
    } finally {
        Str::createRandomStringsNormally();
    }

    $this->assertDatabaseCount('car_images', 0);
    expect($disk->allFiles('images'))->toBe([$path]);
    expect($disk->get($path))->toBe($contents);
});

test('a database failure rolls back the batch and removes its uploaded files', function () {
    $disk = imageStorageFake();
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $first = UploadedFile::fake()->image('front.jpg');
    $second = UploadedFile::fake()->image('side.jpg');
    $stateBeforeFailure = [];
    $created = 0;
    $event = 'eloquent.creating: '.CarImage::class;

    Event::listen($event, function (CarImage $image) use ($car, $disk, &$created, &$stateBeforeFailure): void {
        if (++$created === 2) {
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
    imageStorageFake();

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

    $stored = $car->images()->sole();
    $this->assertDatabaseHas('car_images', ['car_id' => $car->id, 'filename' => $stored->filename]);
    expect(Storage::disk('public')->exists($stored->filename))->toBeTrue();
});

test('sellers cannot upload images to another sellers cars', function () {
    imageStorageFake();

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
    imageStorageFake();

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
    imageStorageFake();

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
    imageStorageFake();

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
    imageStorageFake();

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
    $disk = imageStorageFake();
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $path = 'images/'.str_repeat('a', 40).'.jpg';
    $image = $car->images()->create(['filename' => $path]);
    $car->images()->create(['filename' => 'images/'.str_repeat('b', 40).'.jpg']);
    $disk->put($path, 'fake image content');

    $this->actingAs($seller)->delete(route('seller.car.image.destroy', [$car, $image]))->assertRedirect();
    $this->assertModelMissing($image);
    $disk->assertMissing($path);
});

test('failed physical cleanup preserves the file after logical deletion', function () {
    $disk = imageStorageFake();
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $path = 'images/'.str_repeat('c', 40).'.jpg';
    $image = $car->images()->create(['filename' => $path]);
    $car->images()->create(['filename' => 'images/'.str_repeat('d', 40).'.jpg']);
    $disk->put($path, 'fake image content');
    chmod($disk->path('images'), 0550);
    try {
        $this->actingAs($seller)->delete(route('seller.car.image.destroy', [$car, $image]))->assertRedirect();
        $this->assertModelMissing($image);
        $disk->assertExists($path);
    } finally {
        chmod($disk->path('images'), 0750);
    }
    $disk->assertExists($path);
});

test('a failed database deletion preserves the image record and physical file', function () {
    $disk = imageStorageFake();
    $seller = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $path = 'images/'.str_repeat('e', 40).'.jpg';
    $image = $car->images()->create(['filename' => $path]);
    $car->images()->create(['filename' => 'images/'.str_repeat('f', 40).'.jpg']);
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
    $this->actingAs($seller)->withoutExceptionHandling();
    expect(fn () => $this->delete(route('seller.car.image.destroy', [$car, $image])))->toThrow(QueryException::class);
    expect($failDelete)->toBeFalse();
    $this->assertModelExists($image);
    $disk->assertExists($path);
    $this->delete(route('seller.car.image.destroy', [$car, $image]))->assertRedirect();
    $this->assertModelMissing($image);
    $disk->assertMissing($path);
});

test('guests cannot upload images', function () {
    imageStorageFake();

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
