<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MemorizationMaterial;
use Illuminate\Database\Seeder;

/**
 * Hadits (11) dan doa (26) yang dipindahkan dari aplikasi lama.
 * Idempotent: dicocokkan berdasarkan jenis + judul.
 */
class LegacyMaterialsSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode((string) file_get_contents(database_path('data/legacy-materials.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach (['hadith', 'prayer'] as $kind) {
            foreach ($data[$kind] as $i => $row) {
                $source = $row['source'] ?? null;
                if ($kind === 'hadith' && ! empty($row['narrator'])) {
                    $source = trim($row['narrator'].' — '.$source);
                }

                MemorizationMaterial::query()->updateOrCreate(
                    ['kind' => $kind, 'title' => $row['title']],
                    [
                        'unit_id' => null,
                        'arabic_text' => $row['arabic'] ?: null,
                        'latin_text' => $row['latin'] ?: null,
                        'translation' => $row['translation'] ?: null,
                        'source' => $source ? mb_substr($source, 0, 150) : null,
                        'category' => $row['category'] ?? null,
                        'sort_order' => $i + 1,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
