<?php

declare(strict_types=1);

use App\Enums\SettingKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $existing = DB::table('settings')
            ->where('key', SettingKey::City->value)
            ->value('value');

        $decoded = is_string($existing) ? json_decode($existing, true) : $existing;

        if ($decoded === null || trim((string) $decoded) === '') {
            DB::table('settings')->updateOrInsert(
                ['key' => SettingKey::City->value],
                [
                    'value' => json_encode('Kolaka', JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ],
            );
            Cache::forget('settings.values');
        }
    }

    public function down(): void
    {
        // Nilai kota identitas dipertahankan.
    }
};
