<?php

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('database and model defaults are pending with nullable metadata', function () {
    $seller = User::factory()->create();
    $id = DB::table('cars')->insertGetId(['year' => 2023, 'brand' => 'A', 'model' => 'B', 'type' => 'Sedan', 'price' => 1, 'by_user_id' => $seller->id]);
    $car = Car::findOrFail($id);
    expect(Schema::hasColumns('cars', ['moderation_status', 'moderation_revision', 'reviewed_at', 'reviewed_by_user_id', 'rejection_reason', 'deletion_origin']))->toBeTrue()
        ->and($car->moderation_status)->toBe(ModerationStatus::Pending)
        ->and($car->moderation_revision)->toBe(1)
        ->and($car->reviewed_at)->toBeNull()->and($car->reviewed_by_user_id)->toBeNull()
        ->and($car->rejection_reason)->toBeNull()->and($car->deletion_origin)->toBeNull();
    $new = new Car;
    expect($new->moderation_status)->toBe(ModerationStatus::Pending)->and($new->moderation_revision)->toBe(1);
});

test('moderation states persist as enums and reviewer deletion preserves the car', function (ModerationStatus $status) {
    $seller = User::factory()->create();
    $reviewer = User::factory()->create();
    $car = Car::factory()->for($seller, 'owner')->create();
    $car->forceFill(['moderation_status' => $status, 'moderation_revision' => '7', 'reviewed_at' => '2026-01-02 03:04:05', 'reviewed_by_user_id' => $reviewer->id])->save();
    $car->refresh();
    expect($car->moderation_status)->toBe($status)->and($car->moderation_revision)->toBe(7)
        ->and($car->reviewed_at)->toBeInstanceOf(CarbonInterface::class)->and($car->reviewed_at->format('Y-m-d H:i:s'))->toBe('2026-01-02 03:04:05')->and($car->reviewer->id)->toBe($reviewer->id);
    $reviewer->delete();
    expect($car->fresh()->reviewed_by_user_id)->toBeNull();
})->with(ModerationStatus::cases());

test('moderation fields are protected from seller mass assignment', function () {
    $seller = User::factory()->create();
    $reviewer = User::factory()->create();
    $created = $seller->cars()->create(['year' => 2022, 'brand' => 'Valid', 'model' => 'Model', 'type' => 'Sedan', 'price' => 500, 'moderation_status' => 'approved', 'moderation_revision' => 99, 'reviewed_at' => now(), 'reviewed_by_user_id' => $reviewer->id, 'rejection_reason' => 'forged', 'deletion_origin' => 'admin']);
    expect($created->fresh()->moderation_status)->toBe(ModerationStatus::Pending)->and($created->fresh()->moderation_revision)->toBe(1)
        ->and($created->fresh()->reviewed_at)->toBeNull()->and($created->fresh()->reviewed_by_user_id)->toBeNull()
        ->and($created->fresh()->rejection_reason)->toBeNull()->and($created->fresh()->deletion_origin)->toBeNull();
    $car = Car::factory()->for($seller, 'owner')->create();
    $car->forceFill(['moderation_status' => ModerationStatus::Rejected, 'moderation_revision' => 8, 'reviewed_at' => '2026-01-02 03:04:05', 'reviewed_by_user_id' => $reviewer->id, 'rejection_reason' => 'reason', 'deletion_origin' => 'admin'])->save();
    $before = $car->fresh()->only(['moderation_status', 'moderation_revision', 'reviewed_at', 'reviewed_by_user_id', 'rejection_reason', 'deletion_origin']);
    $car->fill(['brand' => 'Updated', 'moderation_status' => 'approved', 'moderation_revision' => 99, 'reviewed_at' => null, 'reviewed_by_user_id' => null, 'rejection_reason' => null, 'deletion_origin' => null])->save();
    expect($car->fresh()->brand)->toBe('Updated')->and($car->fresh()->only(array_keys($before)))->toEqual($before);
});

test('factory defaults and explicit states are consistent', function () {
    $seller = User::factory()->create();
    expect(Car::factory()->for($seller, 'owner')->create()->moderation_status)->toBe(ModerationStatus::Pending)
        ->and(Car::factory()->pending()->for($seller, 'owner')->create()->fresh()->moderation_status)->toBe(ModerationStatus::Pending)
        ->and(Car::factory()->approved()->for($seller, 'owner')->create()->fresh()->moderation_status)->toBe(ModerationStatus::Approved)
        ->and(Car::factory()->rejected()->for($seller, 'owner')->create()->fresh()->moderation_status)->toBe(ModerationStatus::Rejected);
});

test('moderation migration preserves pre-existing records through rollback and reapplication', function () {
    config(['database.connections.moderation_migration_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    $previous = DB::getDefaultConnection();
    DB::setDefaultConnection('moderation_migration_test');

    try {
        foreach (['0001_01_01_000000_create_users_table', '2026_10_17_144506_create_cars_table', '2026_10_17_145053_add_fields_to_cars_table', '2026_10_19_210441_add_by_user_id_column_to_cars_table', '2026_10_20_184639_create_car_images_table', '2026_10_20_222921_add_soft_deletes_to_cars_table', '2026_10_24_134021_create_offers_table', '2026_10_26_121630_add_sold_at_column_to_cars_table', '2026_11_15_000000_add_unique_car_bidder_to_offers_table'] as $name) {
            (require database_path("migrations/{$name}.php"))->up();
        }
        DB::table('users')->insert([['id' => 1, 'name' => 'Seller', 'email' => 'seller@example.test', 'password' => 'synthetic'], ['id' => 2, 'name' => 'Bidder', 'email' => 'bidder@example.test', 'password' => 'synthetic']]);
        foreach ([1, 2, 3] as $id) {
            DB::table('cars')->insert(['id' => $id, 'year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'Legacy', 'price' => 123, 'by_user_id' => 1, 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-02 00:00:00', 'sold_at' => $id === 2 ? '2020-01-03 00:00:00' : null, 'deleted_at' => $id === 3 ? '2020-01-04 00:00:00' : null]);
        }
        DB::table('car_images')->insert(['id' => 1, 'car_id' => 3, 'filename' => 'images/example.jpg']);
        DB::table('offers')->insert(['id' => 1, 'car_id' => 2, 'bidder_id' => 2, 'amount' => 100]);
        $snapshot = fn () => [DB::table('cars')->orderBy('id')->get()->toArray(), DB::table('car_images')->get()->toArray(), DB::table('offers')->get()->toArray()];
        $before = $snapshot();
        $indexesBefore = Schema::getIndexes('offers');
        $carIndexesBefore = Schema::getIndexes('cars');
        $carForeignKeysBefore = Schema::getForeignKeys('cars');
        $migration = require database_path('migrations/2026_12_19_000000_add_moderation_fields_to_cars_table.php');
        $migration->up();
        $rows = DB::table('cars')->orderBy('id')->get();
        foreach ($rows as $row) {
            expect($row->moderation_status)->toBe('pending')->and($row->moderation_revision)->toBe(1)->and($row->deletion_origin)->toBeNull()
                ->and($row->reviewed_at)->toBeNull()->and($row->reviewed_by_user_id)->toBeNull()->and($row->rejection_reason)->toBeNull();
            unset($row->moderation_status, $row->moderation_revision, $row->reviewed_at, $row->reviewed_by_user_id, $row->rejection_reason, $row->deletion_origin);
        }
        expect([$rows->toArray(), DB::table('car_images')->get()->toArray(), DB::table('offers')->get()->toArray()])->toEqual($before);
        $migration->down();
        expect(Schema::hasColumns('cars', ['moderation_status', 'moderation_revision', 'reviewed_at', 'reviewed_by_user_id', 'rejection_reason', 'deletion_origin']))->toBeFalse()
            ->and($snapshot())->toEqual($before)->and(Schema::getIndexes('offers'))->toEqual($indexesBefore)
            ->and(Schema::getIndexes('cars'))->toEqual($carIndexesBefore)->and(Schema::getForeignKeys('cars'))->toEqual($carForeignKeysBefore);
        foreach (['moderation_status', 'moderation_revision', 'reviewed_at', 'reviewed_by_user_id', 'rejection_reason', 'deletion_origin'] as $column) {
            expect(Schema::hasColumn('cars', $column))->toBeFalse();
        }
        $migration->up();
        expect(DB::table('cars')->where('moderation_status', 'pending')->count())->toBe(3);
    } finally {
        DB::setDefaultConnection($previous);
        DB::purge('moderation_migration_test');
    }
});
