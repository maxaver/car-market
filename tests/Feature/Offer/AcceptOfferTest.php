<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->seller = User::factory()->create();
    $this->car = Car::factory()->approved()->for($this->seller, 'owner')->create();
    $this->offer = $this->car->offers()->create([
        'bidder_id' => User::factory()->create()->id,
        'amount' => 25000,
    ]);
    $this->otherOffer = $this->car->offers()->create([
        'bidder_id' => User::factory()->create()->id,
        'amount' => 26000,
    ]);
    $this->actingAs($this->seller);
});

test('acceptance records one winner and rejects competing pending offers', function () {
    $this->put(route('seller.offer.accept', $this->offer))
        ->assertRedirect()
        ->assertSessionHas('success', "Offer #{$this->offer->id} accepted, other offers rejected");

    $this->offer->refresh();
    $this->otherOffer->refresh();
    $this->car->refresh();

    expect($this->offer->accepted_at)->not->toBeNull()
        ->and($this->offer->rejected_at)->toBeNull()
        ->and($this->car->sold_at)->toBe($this->offer->accepted_at)
        ->and($this->otherOffer->rejected_at)->toBe($this->offer->accepted_at)
        ->and($this->otherOffer->accepted_at)->toBeNull()
        ->and($this->car->offers()->whereNotNull('accepted_at')->count())->toBe(1);
});

test('repeated or conflicting acceptance leaves the completed sale unchanged', function (bool $competing) {
    $this->put(route('seller.offer.accept', $this->offer))->assertRedirect();

    $carBefore = $this->car->fresh()->getAttributes();
    $offersBefore = $this->car->offers()->orderBy('id')->get()->toArray();

    $this->travel(1)->minutes();

    $this->put(route('seller.offer.accept', $competing ? $this->otherOffer : $this->offer))
        ->assertStatus(409);

    expect($this->car->fresh()->getAttributes())->toBe($carBefore)
        ->and($this->car->offers()->orderBy('id')->get()->toArray())->toBe($offersBefore);
})->with(['same offer' => false, 'competing offer' => true]);

test('non-pending offers cannot be accepted on an unsold car', function (string $timestamp) {
    $this->offer->update([$timestamp => now()->subMinute()]);
    $before = $this->offer->fresh()->getAttributes();

    $this->put(route('seller.offer.accept', $this->offer))->assertStatus(409);

    expect($this->offer->fresh()->getAttributes())->toBe($before)
        ->and($this->car->fresh()->sold_at)->toBeNull()
        ->and($this->otherOffer->fresh()->rejected_at)->toBeNull();
})->with(['accepted_at', 'rejected_at']);

test('pending offers cannot be accepted on a sold car', function () {
    $this->car->sold_at = now()->subMinute();
    $this->car->save();
    $before = $this->car->fresh()->getAttributes();

    $this->put(route('seller.offer.accept', $this->offer))->assertStatus(409);

    expect($this->car->fresh()->getAttributes())->toBe($before)
        ->and($this->offer->fresh()->accepted_at)->toBeNull()
        ->and($this->otherOffer->fresh()->rejected_at)->toBeNull();
});

test('acceptance preserves previously rejected competing offers', function () {
    $this->otherOffer->update(['rejected_at' => now()->subMinute()]);
    $before = $this->otherOffer->fresh()->getAttributes();

    $this->put(route('seller.offer.accept', $this->offer))->assertRedirect();

    expect($this->otherOffer->fresh()->getAttributes())->toBe($before);
});

test('offers on deleted cars return not found without accepting them', function () {
    $this->car->delete();

    $this->put(route('seller.offer.accept', $this->offer))->assertNotFound();

    expect($this->offer->fresh()->accepted_at)->toBeNull()
        ->and($this->otherOffer->fresh()->rejected_at)->toBeNull()
        ->and(Car::withTrashed()->findOrFail($this->car->id)->sold_at)->toBeNull();
});

test('unverified sellers cannot accept offers', function () {
    $this->seller->forceFill(['email_verified_at' => null])->save();

    $this->put(route('seller.offer.accept', $this->offer))
        ->assertRedirect(route('verification.notice'));

    expect($this->offer->fresh()->accepted_at)->toBeNull()
        ->and($this->car->fresh()->sold_at)->toBeNull();
});

test('a failure after recording the sale rolls back all acceptance changes', function () {
    $event = 'eloquent.updated: '.Car::class;
    Event::listen($event, function () {
        throw new RuntimeException('Simulated sale failure');
    });

    $this->withoutExceptionHandling();

    try {
        expect(fn () => $this->put(route('seller.offer.accept', $this->offer)))
            ->toThrow(RuntimeException::class, 'Simulated sale failure');
    } finally {
        Event::forget($event);
    }

    expect($this->offer->fresh()->accepted_at)->toBeNull()
        ->and($this->car->fresh()->sold_at)->toBeNull()
        ->and($this->otherOffer->fresh()->rejected_at)->toBeNull()
        ->and($this->car->offers()->whereNotNull('accepted_at')->count())->toBe(0);
});
