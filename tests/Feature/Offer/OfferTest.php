<?php

use App\Models\Car;
use App\Models\Offer;
use App\Models\User;
use App\Notifications\OfferMade;
use Illuminate\Support\Facades\Notification;

test('guests cannot make offers', function () {
    $seller = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->post(route('car.offer.store', $car), [
        'amount' => 25000,
    ])
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('offers', 0);
});

test('unverified users cannot make offers', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->unverified()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseCount('offers', 0);
});

test('sellers cannot make offers on their own cars', function () {
    $seller = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($seller)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('offers', 0);
});

test('users cannot make offers on sold cars', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create([
            'sold_at' => now(),
        ]);

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertNotFound();

    $this->assertDatabaseCount('offers', 0);
});

test('users cannot make offers on deleted cars', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $car->delete();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertNotFound();

    $this->assertDatabaseCount('offers', 0);
});

test('offers must have an amount greater than zero', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 0,
        ])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('offers', 0);
});

test('offers cannot exceed the maximum allowed amount', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 20000001,
        ])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('offers', 0);
});

test('offers must have an integer amount', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000.50,
        ])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('offers', 0);
});

test('offer amount is required', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('offers', 0);
});

test('users can make an offer of exactly one dollar', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 1,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('offers', [
        'car_id' => $car->id,
        'bidder_id' => $bidder->id,
        'amount' => 1,
    ]);
});

test('users can make an offer of exactly the maximum allowed amount', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 20000000,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('offers', [
        'car_id' => $car->id,
        'bidder_id' => $bidder->id,
        'amount' => 20000000,
    ]);
});

test('making an offer does not change car ownership', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
            'by_user_id' => $bidder->id,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('cars', [
        'id' => $car->id,
        'by_user_id' => $seller->id,
    ]);
});

test('users cannot make multiple offers on the same car', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    // The bidder has already made an offer.
    $car->offers()->create([
        'amount' => 25000,
        'bidder_id' => $bidder->id,
    ]);

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 30000,
        ])
        ->assertForbidden();
});

test('a user can make offers on two different cars.', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $carA = Car::factory()->approved()->for($seller, 'owner')->create();
    $carB = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $carA), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    $this->post(route('car.offer.store', $carB), [
        'amount' => 30000,
    ])
        ->assertRedirect();

    $this->assertDatabaseHas('offers', [
        'car_id' => $carA->id,
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->assertDatabaseHas('offers', [
        'car_id' => $carB->id,
        'bidder_id' => $bidder->id,
        'amount' => 30000,
    ]);
});

test('a user cannot submit an offer if the car does not exist', function () {
    $bidder = User::factory()->create();

    $this->actingAs($bidder)
        ->post('/car/999999/offer', [
            'amount' => 25000,
        ])
        ->assertNotFound();
});

test('a user cannot submit an offer with a negative amount.', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post('/car/'.$car->id.'/offer', [
            'amount' => -25000,
        ])
        ->assertSessionHasErrors('amount');
});

test('an invalid offer does not create an offer or notify the seller', function () {
    Notification::fake();

    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => -25000,
        ])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseMissing('offers', [
        'car_id' => $car->id,
        'bidder_id' => $bidder->id,
    ]);

    Notification::assertNothingSent();
});

test('a user cannot submit an offer with a non-numeric amount.', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 'invalid',
        ])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseMissing('offers', [
        'car_id' => $car->id,
        'bidder_id' => $bidder->id,
    ]);
});

test('a user can submit an offer with whitespace around the amount.', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => ' 25000 ',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('offers', [
        'car_id' => $car->id,
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);
});

test('a successful offer notifies the seller once per channel', function () {
    Notification::fake();

    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    Notification::assertSentToTimes($seller, OfferMade::class, 2);

    foreach (['database', 'mail'] as $channel) {
        Notification::assertSentTo($seller, OfferMade::class,
            fn (OfferMade $notification, array $channels) => $channels === [$channel]
        );
    }
});

test('the seller notification references a persisted offer', function () {
    Notification::fake();

    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    $offer = $car->offers()->firstOrFail();

    expect($offer->exists)->toBeTrue();

    Notification::assertSentTo(
        $seller,
        OfferMade::class,
        function (OfferMade $notification, array $channels) use ($offer, $seller) {
            $data = $notification->toArray($seller);

            return $data['offer_id'] === $offer->id
                && $data['car_id'] === $offer->car_id
                && $data['amount'] === $offer->amount
                && $data['bidder_id'] === $offer->bidder_id;
        });
});

test('a successful offer submission displays a success message.', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Offer was made!');
});

test('a submitted offer belongs to the correct car and bidder.', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()->for($seller, 'owner')->create();

    $this->actingAs($bidder)
        ->post(route('car.offer.store', $car), [
            'amount' => 25000,
        ])
        ->assertRedirect();

    $offer = Offer::where('car_id', $car->id)->firstOrFail();

    expect($offer->car->is($car))->toBeTrue()
        ->and($offer->bidder->is($bidder))->toBeTrue();
});

test('accepting an offer rejects all other offers on the same car', function () {
    $seller = User::factory()->create();
    $bidder1 = User::factory()->create();
    $bidder2 = User::factory()->create();
    $bidder3 = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $acceptedOffer = $car->offers()->create([
        'bidder_id' => $bidder1->id,
        'amount' => 25000,
    ]);

    $otherOffer1 = $car->offers()->create([
        'bidder_id' => $bidder2->id,
        'amount' => 26000,
    ]);

    $otherOffer2 = $car->offers()->create([
        'bidder_id' => $bidder3->id,
        'amount' => 27000,
    ]);

    $this->actingAs($seller)
        ->put(route('seller.offer.accept', $acceptedOffer))
        ->assertRedirect();

    expect($acceptedOffer->fresh()->accepted_at)->not->toBeNull()
        ->and($otherOffer1->fresh()->rejected_at)->not->toBeNull()
        ->and($otherOffer2->fresh()->rejected_at)->not->toBeNull();
});

test('accepting an offer does not reject offers on other cars', function () {
    $seller = User::factory()->create();
    $bidder1 = User::factory()->create();
    $bidder2 = User::factory()->create();

    $car1 = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $car2 = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $offer1 = $car1->offers()->create([
        'bidder_id' => $bidder1->id,
        'amount' => 25000,
    ]);

    $offer2 = $car2->offers()->create([
        'bidder_id' => $bidder2->id,
        'amount' => 27000,
    ]);

    $this->actingAs($seller)
        ->put(route('seller.offer.accept', $offer1))
        ->assertRedirect();

    expect($offer1->fresh()->accepted_at)->not->toBeNull()
        ->and($offer2->fresh()->rejected_at)->toBeNull()
        ->and($offer2->fresh()->accepted_at)->toBeNull();
});

test('guests cannot accept offers', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();

    $car = Car::factory()->approved()
        ->for($seller, 'owner')
        ->create();

    $offer = $car->offers()->create([
        'bidder_id' => $bidder->id,
        'amount' => 25000,
    ]);

    $this->put(route('seller.offer.accept', $offer))
        ->assertRedirect(route('login'));

    expect($offer->fresh()->accepted_at)->toBeNull();
    expect($car->fresh()->sold_at)->toBeNull();
});
