<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicatesExist = DB::table('offers')
            ->select('car_id', 'bidder_id')
            ->groupBy('car_id', 'bidder_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicatesExist) {
            throw new RuntimeException('Cannot add offers uniqueness constraint: duplicate car_id/bidder_id pairs exist. Review and resolve them manually before retrying. No offers were changed.');
        }

        Schema::table('offers', function (Blueprint $table): void {
            $table->unique(['car_id', 'bidder_id']);
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropUnique(['car_id', 'bidder_id']);
        });
    }
};
