<?php

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\User;
use App\Notifications\OfferMade;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
    $this->admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $this->admin->save();
    $this->car = Car::factory()->approved()->for($this->seller, 'owner')->create([
        'year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'Sedan', 'price' => 1000,
    ]);
    $this->fields = ['year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'Sedan', 'price' => 1000];
});

test('public catalogue and direct access include only approved active unsold vehicles', function () {
    $pending = Car::factory()->pending()->for($this->seller, 'owner')->create(['price' => 1000]);
    $rejected = Car::factory()->rejected()->for($this->seller, 'owner')->create(['price' => 1000]);
    $sold = Car::factory()->approved()->for($this->seller, 'owner')->create(['price' => 1000, 'sold_at' => now()]);
    $deleted = Car::factory()->approved()->for($this->seller, 'owner')->create(['price' => 1000]);
    $deleted->delete();
    $this->get(route('car.index', ['priceFrom' => 900]))->assertInertia(fn (Assert $page) => $page->has('cars.data', 1)->where('cars.data.0.id', $this->car->id));
    $this->get(route('car.show', $this->car))->assertOk();
    foreach ([$pending, $rejected, $sold, $deleted] as $car) {
        $this->get(route('car.show', $car))->assertNotFound();
        $this->head(route('car.show', $car))->assertNotFound();
    }
    $this->actingAs($this->seller)->get(route('seller.car.show', $pending))->assertOk();
    $this->get(route('seller.car.show', $deleted))->assertOk();
    $this->actingAs($this->buyer)->get(route('seller.car.show', $pending))->assertNotFound();
    $this->actingAs($this->admin)->getJson(route('admin.car.show', $deleted))->assertOk()->assertJsonPath('car.id', $deleted->id);
    $this->actingAs($this->buyer)->getJson(route('admin.car.show', $pending))->assertForbidden();
});

test('private images require a verified owner or administrator for GET and HEAD', function (ModerationStatus $status) {
    Storage::fake('public');
    $file = UploadedFile::fake()->image('car.png');
    Storage::disk('public')->putFileAs('images', $file, 'car.png');
    $image = $this->car->images()->create(['filename' => 'images/car.png']);
    $url = route('car.image.show', $image);
    $this->get($url)->assertOk();
    $this->car->forceFill(['moderation_status' => $status])->save();
    $this->get($url)->assertNotFound();
    $this->head($url)->assertNotFound();
    $this->actingAs($this->buyer)->get($url)->assertNotFound();
    $this->actingAs($this->seller)->get($url)->assertOk();
    $this->actingAs($this->admin)->head($url)->assertNoContent(200);
    $this->seller->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->seller)->get($url)->assertNotFound();
})->with([ModerationStatus::Pending, ModerationStatus::Rejected]);

test('public serialization hides moderation internals and buyer current offer ignores invalidated history', function () {
    $this->car->forceFill(['rejection_reason' => 'private', 'reviewed_by_user_id' => $this->admin->id, 'reviewed_at' => now()])->save();
    $old = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $old->forceFill(['invalidated_at' => now()])->save();
    $this->actingAs($this->buyer)->get(route('car.show', $this->car))->assertInertia(fn (Assert $page) => $page
        ->where('offerMade', null)->missing('car.rejection_reason')->missing('car.reviewed_at')
        ->missing('car.reviewed_by_user_id')->missing('car.moderation_revision')->missing('car.deletion_origin'));
    $this->get(route('car.index'))->assertInertia(fn (Assert $page) => $page
        ->missing('cars.data.0.rejection_reason')->missing('cars.data.0.reviewed_at')
        ->missing('cars.data.0.reviewed_by_user_id')->missing('cars.data.0.moderation_revision')->missing('cars.data.0.deletion_origin'));
    $this->post(route('car.offer.store', $this->car), ['amount' => 300])->assertRedirect();
    $this->get(route('car.show', $this->car))->assertInertia(fn (Assert $page) => $page
        ->where('offerMade.amount', 300)->missing('offerMade.offer_uniqueness_slot'));
});

test('each meaningful field change invalidates only outstanding offers', function (string $field, mixed $value) {
    $outstanding = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 500]);
    $accepted = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 600, 'accepted_at' => now()]);
    $rejected = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 700, 'rejected_at' => now()]);
    $old = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 800]);
    $old->forceFill(['invalidated_at' => now()->subDay()])->save();
    $acceptedBefore = $accepted->fresh()->getAttributes();
    $rejectedBefore = $rejected->fresh()->getAttributes();
    $oldBefore = $old->fresh()->getAttributes();
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, $field => $value])->assertRedirect();
    expect($outstanding->fresh()->invalidated_at)->not->toBeNull()
        ->and($accepted->fresh()->getAttributes())->toBe($acceptedBefore)
        ->and($rejected->fresh()->getAttributes())->toBe($rejectedBefore)
        ->and($old->fresh()->getAttributes())->toBe($oldBefore)
        ->and($this->car->fresh()->moderation_revision)->toBe(2);
})->with([['year', 2021], ['brand', 'Other'], ['model', 'Other'], ['type', 'SUV'], ['price', 2000]]);

test('no-op, unauthorized, and failed field updates leave offer history untouched and a failed save rolls back invalidation', function () {
    $offer = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 500]);
    $before = $this->car->fresh()->getAttributes();
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => '1000'])->assertRedirect();
    $this->actingAs($this->buyer)->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => 2000])->assertForbidden();
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => -1])->assertSessionHasErrors('price');
    Event::listen('eloquent.updated: '.Car::class, fn () => throw new RuntimeException('simulate car failure'));
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => 2000]))->toThrow(RuntimeException::class, 'simulate car failure');
    } finally {
        Event::forget('eloquent.updated: '.Car::class);
    }
    expect($offer->fresh()->invalidated_at)->toBeNull()->and($this->car->fresh()->getAttributes())->toBe($before);
});

test('replacement requires approval and duplicates are refused while notifications remain correct', function () {
    Notification::fake();
    $old = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => 2000])->assertRedirect();
    $this->actingAs($this->buyer)->post(route('car.offer.store', $this->car), ['amount' => 300])->assertNotFound();
    $this->actingAs($this->admin)->put(route('admin.car.approve', $this->car), ['revision' => 2])->assertRedirect();
    $this->actingAs($this->buyer)->post(route('car.offer.store', $this->car), ['amount' => 300])->assertRedirect();
    $this->post(route('car.offer.store', $this->car), ['amount' => 400])->assertForbidden();
    expect($old->fresh()->invalidated_at)->not->toBeNull()->and($this->car->offers()->count())->toBe(2);
    Notification::assertSentToTimes($this->seller, OfferMade::class, 2);
});

test('acceptance refuses suspended and invalidated offers and preserves invalidated history', function () {
    $old = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $old->forceFill(['invalidated_at' => now()])->save();
    $other = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 200]);
    $winner = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 300]);
    $this->actingAs($this->seller)->put(route('seller.offer.accept', $old))->assertStatus(409);
    $this->car->forceFill(['moderation_status' => ModerationStatus::Pending])->save();
    $this->put(route('seller.offer.accept', $winner))->assertStatus(409);
    $this->car->forceFill(['moderation_status' => ModerationStatus::Rejected])->save();
    $this->put(route('seller.offer.accept', $winner))->assertStatus(409);
    $this->car->forceFill(['moderation_status' => ModerationStatus::Approved])->save();
    $this->put(route('seller.offer.accept', $old))->assertStatus(409);
    $this->put(route('seller.offer.accept', $winner))->assertRedirect();
    expect($old->fresh()->rejected_at)->toBeNull()->and($old->fresh()->invalidated_at)->not->toBeNull()
        ->and($other->fresh()->rejected_at)->not->toBeNull()->and($winner->fresh()->accepted_at)->not->toBeNull();
});

test('deletion and restoration suspend without invalidating until approval', function () {
    $offer = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $before = $offer->fresh()->getAttributes();
    $this->actingAs($this->seller)->delete(route('seller.car.destroy', $this->car))->assertRedirect();
    $this->put(route('seller.car.restore', $this->car))->assertRedirect();
    $this->put(route('seller.offer.accept', $offer))->assertStatus(409);
    expect($offer->fresh()->getAttributes())->toBe($before);
    $this->actingAs($this->admin)->put(route('admin.car.approve', $this->car), ['revision' => $this->car->fresh()->moderation_revision])->assertRedirect();
    $this->actingAs($this->seller)->put(route('seller.offer.accept', $offer))->assertRedirect();
});

test('seller counts and presentation distinguish actionable suspended and historical offers', function () {
    $pending = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $old = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 200]);
    $old->forceFill(['invalidated_at' => now()])->save();
    $this->actingAs($this->seller)->get(route('seller.car.index'))->assertInertia(fn (Assert $page) => $page
        ->where('cars.data.0.actionable_offers_count', 1)->where('cars.data.0.suspended_offers_count', 0)->where('cars.data.0.offers_count', 2));
    $this->get(route('seller.car.show', $this->car))->assertInertia(fn (Assert $page) => $page
        ->where('car.offers.0.presentation_status', 'outstanding')->where('car.offers.1.presentation_status', 'invalidated')
        ->missing('car.offers.0.offer_uniqueness_slot'));
    $this->car->forceFill(['moderation_status' => ModerationStatus::Pending])->save();
    $this->get(route('seller.car.index'))->assertInertia(fn (Assert $page) => $page
        ->where('cars.data.0.actionable_offers_count', 0)->where('cars.data.0.suspended_offers_count', 1));
    $this->get(route('seller.car.show', $this->car))->assertInertia(fn (Assert $page) => $page->where('car.offers.0.presentation_status', 'suspended'));
    expect($pending->fresh()->invalidated_at)->toBeNull();
});

test('an invalidation database failure rolls back the vehicle change', function () {
    $offer = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $before = $this->car->fresh()->getAttributes();
    DB::unprepared("CREATE TEMP TRIGGER fail_offer_invalidation BEFORE UPDATE OF invalidated_at ON offers BEGIN SELECT RAISE(ABORT, 'invalidation failed'); END");
    $this->actingAs($this->seller)->withoutExceptionHandling();
    try {
        expect(fn () => $this->put(route('seller.car.update', $this->car), [...$this->fields, 'price' => 2000]))->toThrow(QueryException::class, 'invalidation failed');
    } finally {
        DB::unprepared('DROP TRIGGER fail_offer_invalidation');
    }
    expect($offer->fresh()->invalidated_at)->toBeNull()->and($this->car->fresh()->getAttributes())->toBe($before);
});

test('accepted and rejected non-invalidated offers still block buyer replacement', function (string $timestamp) {
    $offer = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100, $timestamp => now()]);
    $this->actingAs($this->buyer)->get(route('car.show', $this->car))->assertInertia(fn (Assert $page) => $page->where('offerMade.id', $offer->id));
    $this->post(route('car.offer.store', $this->car), ['amount' => 200])->assertForbidden();
    expect($this->car->offers()->count())->toBe(1);
})->with(['accepted_at', 'rejected_at']);

test('administrative rejection and image-only pending states suspend existing offers without invalidating them', function () {
    $offer = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $before = $offer->fresh()->getAttributes();
    $this->car->forceFill(['moderation_status' => ModerationStatus::Pending, 'moderation_revision' => 2])->save();
    $this->actingAs($this->admin)->put(route('admin.car.reject', $this->car), ['revision' => 2, 'reason' => 'Please correct'])->assertRedirect();
    $this->actingAs($this->seller)->put(route('seller.offer.accept', $offer))->assertStatus(409);
    expect($offer->fresh()->getAttributes())->toBe($before);
    $this->car->refresh()->forceFill(['moderation_status' => ModerationStatus::Pending, 'moderation_revision' => 3])->save();
    $this->actingAs($this->admin)->put(route('admin.car.approve', $this->car), ['revision' => 3])->assertRedirect();
    expect($offer->fresh()->getAttributes())->toBe($before);
    $this->actingAs($this->seller)->put(route('seller.offer.accept', $offer))->assertRedirect();
});

test('a verified administrator can inspect private records but cannot use another sellers private route', function () {
    $this->car->forceFill(['moderation_status' => ModerationStatus::Rejected, 'rejection_reason' => 'confidential'])->save();
    $this->actingAs($this->admin)->getJson(route('admin.car.show', $this->car))->assertOk()->assertJsonPath('car.rejection_reason', 'confidential');
    $this->get(route('seller.car.show', $this->car))->assertNotFound();
    $this->actingAs($this->seller)->get(route('seller.car.show', $this->car))->assertInertia(fn (Assert $page) => $page->where('car.rejection_reason', 'confidential'));
    $this->admin->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->admin)->get(route('admin.car.show', $this->car))->assertRedirect(route('verification.notice'));
});

test('a multi-field update invalidates all outstanding offers at the same time', function () {
    $first = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $second = $this->car->offers()->create(['bidder_id' => User::factory()->create()->id, 'amount' => 200]);
    $this->actingAs($this->seller)->put(route('seller.car.update', $this->car), [...$this->fields, 'brand' => 'Changed', 'price' => 2000])->assertRedirect();
    expect($first->fresh()->invalidated_at)->not->toBeNull()
        ->and($first->fresh()->invalidated_at->equalTo($second->fresh()->invalidated_at))->toBeTrue()
        ->and($this->car->fresh()->moderation_revision)->toBe(2);
});

test('ineligible cars refuse replacement without notification', function (string $state) {
    Notification::fake();
    $old = $this->car->offers()->create(['bidder_id' => $this->buyer->id, 'amount' => 100]);
    $old->forceFill(['invalidated_at' => now()])->save();
    if ($state === 'pending' || $state === 'rejected') {
        $this->car->forceFill(['moderation_status' => $state])->save();
    } elseif ($state === 'sold') {
        $this->car->forceFill(['sold_at' => now()])->save();
    } else {
        $this->car->delete();
    }
    $this->actingAs($this->buyer)->post(route('car.offer.store', $this->car), ['amount' => 200])->assertNotFound();
    expect($this->car->offers()->count())->toBe(1);
    Notification::assertNothingSent();
})->with(['pending', 'rejected', 'sold', 'deleted']);

test('private inspection endpoints do not disclose vehicle existence to non-administrators', function () {
    $private = Car::factory()->pending()->for($this->seller, 'owner')->create();
    $this->actingAs($this->buyer)->get(route('seller.car.show', $private))->assertNotFound();
    $this->get('/seller/car/99999999')->assertNotFound();
    $this->getJson(route('admin.car.show', $private))->assertForbidden();
    $this->getJson('/admin/car/99999999')->assertForbidden();
});
