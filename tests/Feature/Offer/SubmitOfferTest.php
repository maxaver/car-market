<?php

use App\Models\Car;
use App\Models\Offer;
use App\Models\User;
use App\Notifications\OfferMade;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

beforeEach(function () {
    config(['mail.default' => 'array']);
    $this->mailTransport = Mail::mailer()->getSymfonyTransport();
    $this->seller = User::factory()->create();
    $this->bidder = User::factory()->create();
    $this->car = Car::factory()->approved()->for($this->seller, 'owner')->create();
    $this->actingAs($this->bidder);
});

test('different bidders can submit offers on the same car', function () {
    $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
    $this->actingAs(User::factory()->create())
        ->post(route('car.offer.store', $this->car), ['amount' => 26000])->assertRedirect();

    $this->assertDatabaseCount('offers', 2);
    $this->assertDatabaseCount('notifications', 2);
    expect($this->seller->notifications()->count())->toBe(2)
        ->and($this->mailTransport->messages())->toHaveCount(2);
});

test('offer attempts are limited per user without side effects', function () {
    foreach (range(1, 10) as $attempt) {
        $this->post(route('car.offer.store', $this->car), ['amount' => 0])->assertSessionHasErrors('amount');
    }
    $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertStatus(429)->assertHeader('Retry-After');
    $this->assertDatabaseCount('offers', 0);
    $this->assertDatabaseCount('notifications', 0);
    $this->actingAs(User::factory()->create())->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
    $this->assertDatabaseCount('offers', 1);
});

test('validated offer amounts are stored as numbers in notification JSON', function (int|string $amount) {
    $this->post(route('car.offer.store', $this->car), ['amount' => $amount])->assertRedirect();

    $offer = $this->car->offers()->sole();
    $notification = $this->seller->notifications()->sole();
    $data = json_decode($notification->getRawOriginal('data'), true, flags: JSON_THROW_ON_ERROR);

    expect($offer->amount)->toBe(40000)
        ->and($data)->toBe([
            'offer_id' => $offer->id,
            'car_id' => $this->car->id,
            'amount' => 40000,
            'bidder_id' => $this->bidder->id,
        ])
        ->and($this->mailTransport->messages())->toHaveCount(1);
    $this->assertDatabaseCount('offers', 1);
    $this->assertDatabaseCount('notifications', 1);
})->with(['numeric string' => '40000', 'number' => 40000]);

test('invalid offer amounts do not persist offers or notifications', function (mixed $amount) {
    $this->post(route('car.offer.store', $this->car), ['amount' => $amount])
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('offers', 0);
    $this->assertDatabaseCount('notifications', 0);
    expect($this->mailTransport->messages())->toBeEmpty();
})->with(['fractional' => '1.5', 'empty' => '', 'zero' => '0', 'negative' => '-1', 'above maximum' => '20000001', 'non-numeric' => 'invalid']);

test('duplicate submissions preserve the original offer and do not notify again', function () {
    $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
    $this->post(route('car.offer.store', $this->car), ['amount' => 26000])->assertForbidden();

    $offer = $this->car->offers()->sole();
    $this->assertDatabaseCount('notifications', 1);
    expect($offer->amount)->toBe(25000)
        ->and($this->seller->unreadNotifications()->sole()->data['offer_id'])->toBe($offer->id)
        ->and($this->mailTransport->messages())->toHaveCount(1);
});

test('the database notification is written with the offer and email waits for the enclosing commit', function () {
    DB::transaction(function () {
        $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
        $offer = $this->car->offers()->sole();

        expect($this->seller->unreadNotifications()->sole()->data['offer_id'])->toBe($offer->id)
            ->and($this->mailTransport->messages())->toBeEmpty();
    });

    $this->assertDatabaseCount('offers', 1);
    $this->assertDatabaseCount('notifications', 1);
    expect($this->mailTransport->messages())->toHaveCount(1);
});

test('rolling back an enclosing transaction removes both rows and skips email', function () {
    expect(function () {
        DB::transaction(function () {
            $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertRedirect();
            $this->assertDatabaseCount('offers', 1);
            $this->assertDatabaseCount('notifications', 1);
            expect($this->mailTransport->messages())->toBeEmpty();

            throw new RuntimeException('Rollback submission');
        });
    })->toThrow(RuntimeException::class, 'Rollback submission');

    $this->assertDatabaseCount('offers', 0);
    $this->assertDatabaseCount('notifications', 0);
    expect($this->mailTransport->messages())->toBeEmpty();
});

test('a mail transport failure leaves the offer response successful even if logging fails', function (bool $loggingFails) {
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('Simulated mail failure'));
    Mail::mailer()->setSymfonyTransport($transport);

    $warning = Log::shouldReceive('warning')->once()
        ->withArgs(fn ($message, $context) => $message === 'Offer notification email failed.'
            && $context === ['offer_id' => $this->car->offers()->sole()->id]);

    if ($loggingFails) {
        $warning->andThrow(new RuntimeException('Simulated logging failure'));
    }

    $this->post(route('car.offer.store', $this->car), ['amount' => 25000])
        ->assertRedirect()
        ->assertSessionHas('success', 'Offer was made!');

    $this->post(route('car.offer.store', $this->car), ['amount' => 26000])->assertForbidden();

    $offer = $this->car->offers()->sole();
    $notification = $this->seller->unreadNotifications()->sole();
    $this->assertDatabaseCount('notifications', 1);
    expect($offer->amount)->toBe(25000)
        ->and($notification->type)->toBe(OfferMade::class)
        ->and($notification->data)->toBe([
            'offer_id' => $offer->id,
            'car_id' => $this->car->id,
            'amount' => 25000,
            'bidder_id' => $this->bidder->id,
        ]);
})->with(['warning recorded' => false, 'logger throws' => true]);

test('a database notification insert failure rolls back the offer and skips email', function () {
    $event = 'eloquent.creating: '.DatabaseNotification::class;
    Event::listen($event, function (DatabaseNotification $notification): void {
        $notification->type = null;
    });
    $this->withoutExceptionHandling();

    try {
        expect(fn () => $this->post(route('car.offer.store', $this->car), ['amount' => 25000]))
            ->toThrow(QueryException::class, 'notifications');
    } finally {
        Event::forget($event);
    }

    $this->assertDatabaseCount('offers', 0);
    $this->assertDatabaseCount('notifications', 0);
    expect($this->mailTransport->messages())->toBeEmpty();
});

test('the database rejects duplicate car and bidder pairs', function () {
    $attributes = ['bidder_id' => $this->bidder->id, 'amount' => 25000];
    $this->car->offers()->create($attributes);

    expect(fn () => DB::transaction(fn () => $this->car->offers()->create($attributes)))
        ->toThrow(UniqueConstraintViolationException::class);

    expect($this->car->offers()->count())->toBe(1);
    $this->assertDatabaseCount('notifications', 0);
    expect($this->mailTransport->messages())->toBeEmpty();
});

test('only offer pair unique violations are converted to forbidden responses', function (bool $offerPair) {
    $exception = (new UniqueConstraintViolationException(
        DB::getDefaultConnection(), 'insert into offers', [], new PDOException('Unique violation')
    ))->setIndex($offerPair ? 'offers_car_bidder_slot_unique' : 'unrelated_unique');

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
    $this->assertDatabaseCount('notifications', 0);
    expect($this->mailTransport->messages())->toBeEmpty();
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

test('the SQLite replacement unique columns are converted to a duplicate response', function () {
    $exception = (new UniqueConstraintViolationException(
        DB::getDefaultConnection(), 'insert into offers', [], new PDOException('Unique violation')
    ))->setColumns(['car_id', 'bidder_id', 'offer_uniqueness_slot']);
    $event = 'eloquent.creating: '.Offer::class;
    Event::listen($event, function () use ($exception) {
        throw $exception;
    });
    try {
        $this->post(route('car.offer.store', $this->car), ['amount' => 25000])->assertForbidden();
    } finally {
        Event::forget($event);
    }
    expect($this->car->offers()->count())->toBe(0);
    $this->assertDatabaseCount('notifications', 0);
});
