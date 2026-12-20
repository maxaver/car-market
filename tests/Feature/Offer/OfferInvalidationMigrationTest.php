<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function withPreInvalidationDatabase(Closure $callback): void
{
    config(['database.connections.offer_history_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    $original = DB::getDefaultConnection();
    DB::setDefaultConnection('offer_history_test');
    try {
        Schema::create('cars', fn (Blueprint $table) => $table->id());
        Schema::create('users', fn (Blueprint $table) => $table->id());
        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('car_id')->constrained('cars');
            $table->foreignId('bidder_id')->constrained('users');
            $table->unsignedInteger('amount');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->unique(['car_id', 'bidder_id']);
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('offer_id');
        });
        DB::table('cars')->insert(['id' => 1]);
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        DB::table('offers')->insert([
            ['id' => 10, 'car_id' => 1, 'bidder_id' => 1, 'amount' => 100, 'accepted_at' => '2026-01-01 00:00:00', 'rejected_at' => null],
            ['id' => 11, 'car_id' => 1, 'bidder_id' => 2, 'amount' => 200, 'accepted_at' => null, 'rejected_at' => '2026-01-02 00:00:00'],
        ]);
        DB::table('notifications')->insert(['offer_id' => 10]);
        $callback(require database_path('migrations/2026_12_19_000001_add_offer_invalidation.php'));
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('offer_history_test');
    }
}

test('migration preserves existing history and permits safe rollback and reapplication', function () {
    withPreInvalidationDatabase(function ($migration): void {
        $before = DB::table('offers')->orderBy('id')->get()->toArray();
        $migration->up();
        $after = DB::table('offers')->orderBy('id')->get();
        expect($after[0]->id)->toBe(10)->and($after[0]->amount)->toBe(100)
            ->and($after[0]->accepted_at)->toBe('2026-01-01 00:00:00')->and($after[0]->offer_uniqueness_slot)->toBe(1)
            ->and($after[1]->bidder_id)->toBe(2)->and($after[1]->rejected_at)->toBe('2026-01-02 00:00:00')
            ->and(DB::table('notifications')->value('offer_id'))->toBe(10);
        $migration->down();
        expect(DB::table('offers')->orderBy('id')->get()->toArray())->toEqual($before);
        $migration->up();
        expect(DB::table('offers')->where('id', 10)->value('offer_uniqueness_slot'))->toBe(1);
    });
});

test('generated uniqueness permits invalidated history but prevents duplicate non-invalidated offers and unsafe rollback', function (bool $replacement): void {
    withPreInvalidationDatabase(function ($migration) use ($replacement): void {
        $migration->up();
        DB::table('offers')->where('id', 10)->update(['accepted_at' => null, 'invalidated_at' => '2026-02-01 00:00:00']);
        expect(DB::table('offers')->where('id', 10)->value('offer_uniqueness_slot'))->toBeNull();
        if ($replacement) {
            DB::table('offers')->insert(['id' => 12, 'car_id' => 1, 'bidder_id' => 1, 'amount' => 300]);
            try {
                DB::table('offers')->insert(['car_id' => 1, 'bidder_id' => 1, 'amount' => 400]);
                test()->fail('The generated unique index did not reject a duplicate.');
            } catch (UniqueConstraintViolationException $exception) {
                expect($exception->columns)->toBe(['car_id', 'bidder_id', 'offer_uniqueness_slot']);
            }
            DB::table('offers')->where('id', 12)->update(['invalidated_at' => '2026-02-02 00:00:00']);
            DB::table('offers')->insert(['id' => 13, 'car_id' => 1, 'bidder_id' => 1, 'amount' => 500]);
        }
        $before = DB::table('offers')->orderBy('id')->get()->toArray();
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Cannot roll back');
        expect(DB::table('offers')->orderBy('id')->get()->toArray())->toEqual($before)
            ->and(Schema::hasColumn('offers', 'invalidated_at'))->toBeTrue();
        $indexes = collect(Schema::getIndexes('offers'))->pluck('name')->all();
        expect($indexes)->toContain('offers_car_bidder_slot_unique');
    });
})->with(['single invalidated offer' => false, 'duplicate history' => true]);
