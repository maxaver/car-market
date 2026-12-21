<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->seller = User::factory()->create();
});

test('moderation pages require a verified administrator', function () {
    $car = Car::factory()->for($this->seller, 'owner')->create();
    foreach ([route('admin.cars.index'), route('admin.cars.show', $car)] as $url) {
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->seller)->get($url)->assertForbidden();
        $unverified = User::factory()->unverified()->create(['is_admin' => true]);
        $this->actingAs($unverified)->get($url)->assertRedirect(route('verification.notice'));
        auth()->logout();
    }
});

test('moderation filters show the intended vehicle sets and paginate', function () {
    Car::factory()->count(11)->for($this->seller, 'owner')->create(['moderation_status' => 'pending']);
    Car::factory()->for($this->seller, 'owner')->create(['moderation_status' => 'pending', 'sold_at' => now()]);
    Car::factory()->for($this->seller, 'owner')->create(['moderation_status' => 'approved']);
    $deleted = Car::factory()->for($this->seller, 'owner')->create();
    $deleted->delete();
    $this->actingAs($this->admin);
    $this->get(route('admin.cars.index'))->assertInertia(fn (Assert $page) => $page->component('Admin/Index')->where('filter', 'pending')->where('cars.total', 11)->has('cars.data', 10));
    $this->get(route('admin.cars.index', ['filter' => 'approved']))->assertInertia(fn (Assert $page) => $page->where('cars.total', 1)->where('filter', 'approved'));
    $this->get(route('admin.cars.index', ['filter' => 'deleted']))->assertInertia(fn (Assert $page) => $page->where('cars.total', 1));
    $this->get(route('admin.cars.index', ['filter' => 'all']))->assertInertia(fn (Assert $page) => $page->where('cars.total', 14)->where('cars.current_page', 1));
    $this->get(route('admin.cars.index', ['filter' => 'all', 'page' => 2]))->assertInertia(fn (Assert $page) => $page->where('filter', 'all')->where('cars.current_page', 2)->has('cars.data', 4));
    $this->get(route('admin.cars.index', ['filter' => 'invalid']))->assertInertia(fn (Assert $page) => $page->where('filter', 'pending'));
});

test('review page limits seller data and preserves json detail', function () {
    $car = Car::factory()->for($this->seller, 'owner')->create(['sold_at' => now()]);
    $car->delete();
    $this->actingAs($this->admin)->get(route('admin.cars.show', $car))->assertInertia(fn (Assert $page) => $page->component('Admin/Show')->where('car.id', $car->id)->where('car.owner.name', $this->seller->name)->missing('car.owner.email')->has('car.moderation_revision')->has('car.images'));
    $this->get(route('admin.car.show', $car))->assertOk()->assertJsonPath('car.id', $car->id)->assertJsonStructure(['car' => ['images', 'moderation_revision']]);
});

test('review exposes protected image URLs without storage paths or seller secrets', function (bool $deleted) {
    Storage::fake('public');
    $car = Car::factory()->for($this->seller, 'owner')->create(['moderation_status' => 'pending']);
    $image = $car->images()->create(['filename' => 'images/private.png']);
    Storage::disk('public')->putFileAs('images', UploadedFile::fake()->image('private.png'), 'private.png');
    if ($deleted) {
        $car->delete();
    }
    $url = '/car-images/'.$image->id;
    $this->actingAs($this->admin)->get(route('admin.cars.show', $car))->assertInertia(fn (Assert $page) => $page
        ->has('car.images', 1)->where('car.images.0.id', $image->id)->where('car.images.0.src', $url)
        ->missing('car.images.0.filename')->missing('car.owner.email')->missing('car.owner.password'));
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAsGuest()->get($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
})->with(['pending' => false, 'deleted' => true]);
