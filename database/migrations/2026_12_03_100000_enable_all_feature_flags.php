<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_flags')
            ->where('enabled', false)
            ->update([
                'enabled' => true,
                'updated_at' => now(),
            ]);

        Cache::forget('feature_flags.values');
    }

    public function down(): void
    {
        // Tidak membalik pembukaan kunci fitur.
    }
};
