<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\ConcurrencyEnvironment;

test('MariaDB offer migration preserves records and recovers a controlled partial DDL state', function () {
    $migration = require database_path('migrations/2026_12_19_000001_add_offer_invalidation.php');
    $seller = User::factory()->create();
    $bidder = User::factory()->create();
    $acceptedBidder = User::factory()->create();
    $car = Car::factory()->approved()->for($seller, 'owner')->create();
    $offer = $car->offers()->create(['bidder_id' => $bidder->id, 'amount' => 100, 'rejected_at' => '2026-01-01 00:00:00']);
    $acceptedOffer = $car->offers()->create(['bidder_id' => $acceptedBidder->id, 'amount' => 150, 'accepted_at' => '2026-01-03 00:00:00']);
    $notification = (string) Str::uuid();
    DB::table('notifications')->insert(['id' => $notification, 'type' => 'synthetic', 'notifiable_type' => User::class, 'notifiable_id' => $seller->id, 'data' => json_encode(['offer_id' => $offer->id]), 'created_at' => now(), 'updated_at' => now()]);
    try {
        $migration->down();
        expect(Schema::hasColumn('offers', 'invalidated_at'))->toBeFalse();
        $migration->up();
        expect(DB::table('offers')->where('id', $offer->id)->value('rejected_at'))->toBe('2026-01-01 00:00:00')
            ->and(DB::table('offers')->where('id', $acceptedOffer->id)->value('accepted_at'))->toBe('2026-01-03 00:00:00')
            ->and(DB::table('offers')->where('id', $offer->id)->value('offer_uniqueness_slot'))->toBe(1)
            ->and(DB::table('notifications')->where('id', $notification)->exists())->toBeTrue();
        expect(fn () => DB::table('offers')->insert(['car_id' => $car->id, 'bidder_id' => $bidder->id, 'amount' => 200]))->toThrow(UniqueConstraintViolationException::class);
        expect(fn () => DB::table('offers')->insert(['car_id' => $car->id, 'bidder_id' => $acceptedBidder->id, 'amount' => 200]))->toThrow(UniqueConstraintViolationException::class);
        DB::table('offers')->where('id', $offer->id)->update(['rejected_at' => null, 'invalidated_at' => now()]);
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
        $second = DB::table('offers')->insertGetId(['car_id' => $car->id, 'bidder_id' => $bidder->id, 'amount' => 200]);
        try {
            DB::table('offers')->insert(['car_id' => $car->id, 'bidder_id' => $bidder->id, 'amount' => 300]);
            test()->fail('MariaDB accepted duplicate non-invalidated offers.');
        } catch (UniqueConstraintViolationException $exception) {
            expect($exception->index)->toBe('offers_car_bidder_slot_unique');
        }
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
        expect(DB::table('offers')->where('id', $second)->value('offer_uniqueness_slot'))->toBe(1);
        DB::table('offers')->where('id', $second)->update(['invalidated_at' => now()]);
        $third = DB::table('offers')->insertGetId(['car_id' => $car->id, 'bidder_id' => $bidder->id, 'amount' => 300]);
        expect(DB::table('offers')->where('car_id', $car->id)->where('bidder_id', $bidder->id)->count())->toBe(3);
        DB::table('offers')->where('id', $third)->delete();
        DB::table('offers')->where('id', $second)->delete();
        DB::table('offers')->where('id', $offer->id)->update(['invalidated_at' => null]);
        $migration->down();
        Schema::table('offers', function (Blueprint $table): void {
            $table->timestamp('invalidated_at')->nullable();
            $table->integer('offer_uniqueness_slot')->nullable()->virtualAs('CASE WHEN invalidated_at IS NULL THEN 1 ELSE NULL END');
        });
        Schema::table('offers', fn (Blueprint $table) => $table->unique(['car_id', 'bidder_id', 'offer_uniqueness_slot'], 'offers_car_bidder_slot_unique'));
        expect(fn () => $migration->up())->toThrow(QueryException::class);
        $indexes = collect(Schema::getIndexes('offers'))->pluck('name')->all();
        expect($indexes)->toContain('offers_car_id_bidder_id_unique', 'offers_car_bidder_slot_unique');
        Schema::table('offers', fn (Blueprint $table) => $table->dropUnique('offers_car_id_bidder_id_unique'));
        ConcurrencyEnvironment::verifySchema(required: true);
    } finally {
        DB::table('notifications')->where('id', $notification)->delete();
        DB::table('offers')->where('car_id', $car->id)->delete();
        DB::table('cars')->where('id', $car->id)->delete();
        DB::table('users')->whereIn('id', [$seller->id, $bidder->id, $acceptedBidder->id])->delete();
        if (! Schema::hasColumn('offers', 'invalidated_at')) {
            $migration->up();
        }
    }
});

test('MariaDB moderation migration preserves pre-migration vehicle relationships and supports rollback', function () {
    $migration = require database_path('migrations/2026_12_19_000000_add_moderation_fields_to_cars_table.php');
    $seller = User::factory()->create();
    $bidder = User::factory()->create();
    $reviewer = User::factory()->create();
    $ids = [];
    try {
        $migration->down();
        foreach (['active', 'sold', 'deleted'] as $state) {
            $ids[] = DB::table('cars')->insertGetId([
                'by_user_id' => $seller->id, 'year' => 2020, 'brand' => 'Synthetic', 'model' => 'Car', 'type' => 'Sedan', 'price' => 1000,
                'sold_at' => $state === 'sold' ? '2026-01-01 00:00:00' : null,
                'deleted_at' => $state === 'deleted' ? '2026-01-02 00:00:00' : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $image = DB::table('car_images')->insertGetId(['car_id' => $ids[0], 'filename' => 'images/synthetic.jpg', 'created_at' => now(), 'updated_at' => now()]);
        $offer = DB::table('offers')->insertGetId(['car_id' => $ids[0], 'bidder_id' => $bidder->id, 'amount' => 500, 'created_at' => now(), 'updated_at' => now()]);
        $migration->up();
        $cars = DB::table('cars')->whereIn('id', $ids)->orderBy('id')->get();
        expect($cars)->toHaveCount(3)->and($cars[0]->moderation_status)->toBe('pending')->and((int) $cars[0]->moderation_revision)->toBe(1)
            ->and($cars[1]->sold_at)->toBe('2026-01-01 00:00:00')->and($cars[2]->deleted_at)->toBe('2026-01-02 00:00:00')
            ->and(DB::table('car_images')->where('id', $image)->value('car_id'))->toBe($ids[0])
            ->and(DB::table('offers')->where('id', $offer)->value('bidder_id'))->toBe($bidder->id);
        DB::table('cars')->where('id', $ids[0])->update(['reviewed_by_user_id' => $reviewer->id]);
        DB::table('users')->where('id', $reviewer->id)->delete();
        expect(DB::table('cars')->where('id', $ids[0])->value('reviewed_by_user_id'))->toBeNull();
        $migration->down();
        expect(Schema::hasColumn('cars', 'moderation_status'))->toBeFalse();
        $migration->up();
        expect(DB::table('cars')->where('id', $ids[0])->value('moderation_status'))->toBe('pending');
        ConcurrencyEnvironment::verifySchema(required: true);
    } finally {
        if (! Schema::hasColumn('cars', 'moderation_status')) {
            $migration->up();
        }
        DB::table('car_images')->whereIn('car_id', $ids)->delete();
        DB::table('offers')->whereIn('car_id', $ids)->delete();
        DB::table('cars')->whereIn('id', $ids)->delete();
        DB::table('users')->whereIn('id', [$seller->id, $bidder->id, $reviewer->id])->delete();
    }
});
