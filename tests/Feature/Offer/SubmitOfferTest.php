<?php

use App\Models\Car;
use App\Models\Offer;
use App\Models\User;
use App\Notifications\OfferMade;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Notification::fake();
    $this->seller = User::factory()->create();
    $this->bidder = User::factory()->create();
    $this->car = Car::factory()->for($this->seller, 'owner')->create();
    $this->actingAs($this->bidder);
});

test('different bidders can submit offers on the same car', function () {
    $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
    $this->actingAs(User::factory()->create())
        ->post(route('car.offer.store', $this->car), ['amount' => 26000])->assertRedirect();

    expect($this->car->offers()->count())->toBe(2);
    Notification::assertSentToTimes($this->seller, OfferMade::class, 2);
});

test('duplicate submissions preserve the original offer and do not notify again', function () {
    $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
    $this->post(route('car.offer.store', $this->car), ['amount' => 26000])->assertForbidden();

    expect($this->car->offers()->sole()->amount)->toBe(25000);
    Notification::assertSentToTimes($this->seller, OfferMade::class, 1);
});

test('seller notification waits for the enclosing transaction to commit', function () {
    DB::transaction(function () {
        $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
        Notification::assertNothingSent();
    });

    Notification::assertSentTo($this->seller, OfferMade::class,
        fn (OfferMade $notification, array $channels) => $channels === ['database', 'mail']
    );
});

test('rolling back an enclosing transaction discards the offer and notification', function () {
    expect(function () {
        DB::transaction(function () {
            $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
            Notification::assertNothingSent();
            throw new RuntimeException('Rollback submission');
        });
    })->toThrow(RuntimeException::class, 'Rollback submission');

    expect($this->car->offers()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('the database rejects duplicate car and bidder pairs', function () {
    $attributes = ['bidder_id' => $this->bidder->id, 'amount' => 25000];
    $this->car->offers()->create($attributes);

    expect(fn () => DB::transaction(fn () => $this->car->offers()->create($attributes)))
        ->toThrow(UniqueConstraintViolationException::class);

    expect($this->car->offers()->count())->toBe(1);
    Notification::assertNothingSent();
});

test('only offer pair unique violations are converted to forbidden responses', function (bool $offerPair) {
    $exception = (new UniqueConstraintViolationException(
        DB::getDefaultConnection(), 'insert into offers', [], new PDOException('Unique violation')
    ))->setIndex($offerPair ? 'offers_car_id_bidder_id_unique' : 'unrelated_unique');

    $event = 'eloquent.creating: '.Offer::class;
    Event::listen($event, function () use ($exception) {
        throw $exception;
    });

    try {
        if ($offerPair) {
            $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertForbidden();
        } else {
            $this->withoutExceptionHandling();
            expect(fn () => $this->post(route('car.offer.store', $this->car), ['amount' => 25000]))
                ->toThrow(UniqueConstraintViolationException::class);
        }
    } finally {
        Event::forget($event);
    }

    expect($this->car->offers()->count())->toBe(0);
    Notification::assertNothingSent();
})->with(['offer pair' => true, 'unrelated constraint' => false]);

test('the uniqueness migration refuses existing duplicates without modifying offers', function () {
    config(['database.connections.offer_migration_test' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]]);
    $originalConnection = DB::getDefaultConnection();
    DB::setDefaultConnection('offer_migration_test');

    try {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('car_id');
            $table->unsignedBigInteger('bidder_id');
        });
        DB::table('offers')->insert([
            ['car_id' => 1, 'bidder_id' => 1],
            ['car_id' => 1, 'bidder_id' => 1],
        ]);
        $before = DB::table('offers')->orderBy('id')->get()->toJson();
        $migration = require database_path('migrations/2026_11_15_000000_add_unique_car_bidder_to_offers_table.php');

        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'duplicate car_id/bidder_id pairs exist');
        expect(DB::table('offers')->orderBy('id')->get()->toJson())->toBe($before);
    } finally {
        DB::setDefaultConnection($originalConnection);
        DB::purge('offer_migration_test');
    }
});
