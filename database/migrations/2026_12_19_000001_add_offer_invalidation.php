<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->timestamp('invalidated_at')->nullable();
            $table->integer('offer_uniqueness_slot')->nullable()->virtualAs('CASE WHEN invalidated_at IS NULL THEN 1 ELSE NULL END');
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->unique(['car_id', 'bidder_id', 'offer_uniqueness_slot'], 'offers_car_bidder_slot_unique');
        });

        $indexes = Schema::getIndexes('offers');
        $replacement = collect($indexes)->contains(fn (array $index): bool => $index['name'] === 'offers_car_bidder_slot_unique'
            && $index['unique'] && $index['columns'] === ['car_id', 'bidder_id', 'offer_uniqueness_slot']);
        $foreignKeys = Schema::getForeignKeys('offers');
        $carForeignKey = collect($foreignKeys)->contains(fn (array $key): bool => $key['columns'] === ['car_id'] && $key['foreign_table'] === 'cars');
        $bidderForeignKey = collect($foreignKeys)->contains(fn (array $key): bool => $key['columns'] === ['bidder_id'] && $key['foreign_table'] === 'users');
        if (! $replacement || ! $carForeignKey || ! $bidderForeignKey) {
            throw new RuntimeException('Offer replacement index or foreign keys could not be verified; the original unique index has been retained.');
        }

        Schema::table('offers', function (Blueprint $table): void {
            $table->dropUnique('offers_car_id_bidder_id_unique');
        });
    }

    public function down(): void
    {
        $duplicates = DB::table('offers')->select('car_id', 'bidder_id')->groupBy('car_id', 'bidder_id')->havingRaw('COUNT(*) > 1')->exists();
        $invalidated = DB::table('offers')->whereNotNull('invalidated_at')->exists();
        if ($duplicates || $invalidated) {
            throw new RuntimeException('Cannot roll back offer invalidation while duplicate pairs or invalidated offers exist. No history was changed.');
        }

        Schema::table('offers', function (Blueprint $table): void {
            $table->unique(['car_id', 'bidder_id'], 'offers_car_id_bidder_id_unique');
        });
        $original = collect(Schema::getIndexes('offers'))->contains(fn (array $index): bool => $index['name'] === 'offers_car_id_bidder_id_unique'
            && $index['unique'] && $index['columns'] === ['car_id', 'bidder_id']);
        if (! $original) {
            throw new RuntimeException('Original offer uniqueness could not be verified; replacement protection has been retained.');
        }
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropUnique('offers_car_bidder_slot_unique');
            $table->dropColumn(['offer_uniqueness_slot', 'invalidated_at']);
        });
    }
};
