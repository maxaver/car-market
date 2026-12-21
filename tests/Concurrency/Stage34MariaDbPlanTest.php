<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('MariaDB explains representative catalogue, offer, image queries', function () {
    $seller = User::factory()->create();
    $bidder = User::factory()->create();
    $ids = [];
    try {
        $rows = [];
        for ($i = 0; $i < 600; $i++) {
            $rows[] = [
                'by_user_id' => $seller->id, 'year' => 2020, 'brand' => 'Stage34Plan', 'model' => 'Car', 'type' => 'Sedan',
                'price' => 1000 + $i * 100, 'moderation_status' => $i % 3 === 0 ? 'pending' : 'approved',
                'sold_at' => $i % 11 === 0 ? '2026-01-01 00:00:00' : null,
                'deleted_at' => $i % 13 === 0 ? '2026-01-02 00:00:00' : null,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ];
        }
        DB::table('cars')->insert($rows);
        $ids = DB::table('cars')->where('by_user_id', $seller->id)->where('brand', 'Stage34Plan')->orderBy('id')->pluck('id')->all();
        expect($ids)->toHaveCount(600);
        $offers = [];
        $images = [];
        foreach ($ids as $i => $id) {
            $path = 'images/cm_'.str_pad((string) $id, 40, '0', STR_PAD_LEFT).'.jpg';
            $offers[] = ['car_id' => $id, 'bidder_id' => $bidder->id, 'amount' => 500, 'created_at' => now(), 'updated_at' => now()];
            $images[] = ['car_id' => $id, 'filename' => $path, 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($offers, 200) as $chunk) {
            DB::table('offers')->insert($chunk);
        }
        foreach (array_chunk($images, 200) as $chunk) {
            DB::table('car_images')->insert($chunk);
        }
        $paths = array_column($images, 'filename');
        $offerId = DB::table('offers')->where('car_id', $ids[0])->value('id');
        $queries = [
            'CATALOGUE' => ['SELECT * FROM cars WHERE moderation_status = ? AND deleted_at IS NULL AND sold_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 10', ['approved']],
            'CATALOGUE_PRICE' => ['SELECT * FROM cars WHERE moderation_status = ? AND deleted_at IS NULL AND sold_at IS NULL AND price >= ? ORDER BY created_at DESC, id DESC LIMIT 10', ['approved', 30000]],
            'SELLER_COUNTS' => ['SELECT cars.id, (SELECT COUNT(*) FROM offers WHERE offers.car_id = cars.id) AS total, (SELECT COUNT(*) FROM offers WHERE offers.car_id = cars.id AND accepted_at IS NULL AND rejected_at IS NULL AND invalidated_at IS NULL) AS outstanding FROM cars WHERE cars.by_user_id = ? AND cars.deleted_at IS NULL ORDER BY cars.created_at DESC, cars.id DESC LIMIT 5', [$seller->id]],
            'OFFER_LOOKUP' => ['SELECT * FROM offers WHERE car_id = ? AND bidder_id = ? AND invalidated_at IS NULL LIMIT 1', [$ids[0], $bidder->id]],
            'OFFER_OUTSTANDING' => ['SELECT * FROM offers WHERE car_id = ? AND accepted_at IS NULL AND rejected_at IS NULL AND invalidated_at IS NULL', [$ids[0]]],
            'OFFER_ACCEPT' => ['SELECT * FROM offers WHERE car_id = ? AND id = ? LIMIT 1', [$ids[0], $offerId]],
            'IMAGE_REFERENCE' => ['SELECT id FROM car_images WHERE filename = ? LIMIT 1', [$paths[0]]],
        ];
        $lines = [];
        foreach ($queries as $name => [$sql, $bindings]) {
            $plans = DB::select('EXPLAIN '.$sql, $bindings);
            expect($plans)->not->toBeEmpty();
            foreach ($plans as $plan) {
                $access = (string) ($plan->type ?? 'NONE');
                $key = (string) ($plan->key ?? 'NONE');
                $estimated = (int) ($plan->rows ?? 0);
                $filesort = str_contains(strtolower((string) ($plan->Extra ?? '')), 'filesort') ? 1 : 0;
                if (! preg_match('/\A(?:ALL|index|range|ref|eq_ref|const|system|index_merge|unique_subquery|index_subquery|fulltext|NONE)\z/', $access)
                    || ! preg_match('/\A(?:NONE|PRIMARY|cars_[A-Za-z0-9_]+|offers_[A-Za-z0-9_]+|car_images_[A-Za-z0-9_]+)\z/', $key)) {
                    throw new RuntimeException('Unexpected query plan metadata.');
                }
                $lines[] = "PLAN {$name} {$access} {$key} {$estimated} {$filesort}\n";
            }
        }
        expect(file_put_contents('/tmp/car-market-stage34-plans.txt', implode('', $lines)))->not->toBeFalse();
    } finally {
        DB::table('car_images')->whereIn('car_id', $ids)->delete();
        DB::table('offers')->whereIn('car_id', $ids)->delete();
        DB::table('cars')->whereIn('id', $ids)->delete();
        DB::table('users')->whereIn('id', [$seller->id, $bidder->id])->delete();
    }
});
