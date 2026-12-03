<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menghapus data contoh yang dicatat `app:demo-fill` (tabel `demo_records`). Data asli tidak tersentuh.
 * Pemeriksaan foreign key dimatikan selama penghapusan karena baris contoh saling merujuk.
 */
final class DemoPurge extends Command
{
    protected $signature = 'app:demo-purge {--batch= : Hanya batch tertentu} {--force : Tanpa konfirmasi}';

    protected $description = 'Hapus semua data contoh (dummy) yang diisi app:demo-fill.';

    public function handle(): int
    {
        $query = DB::table('demo_records')->when($this->option('batch'), fn ($q, $b) => $q->where('batch', $b));
        $counts = (clone $query)->selectRaw('table_name, COUNT(*) AS n')->groupBy('table_name')->pluck('n', 'table_name');
        if ($counts->isEmpty()) {
            $this->info('Tidak ada data contoh tercatat.');

            return self::SUCCESS;
        }
        $this->table(['Tabel', 'Baris'], $counts->map(fn ($n, $t): array => [$t, $n])->values()->all());
        if (! $this->option('force') && ! $this->confirm('Hapus semua baris di atas?')) {
            return self::FAILURE;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($counts->keys() as $table) {
                // "tabel#kolom" = kolom data asli yang diisi contoh: kosongkan kolomnya, baris tetap.
                [$name, $column] = array_pad(explode('#', (string) $table, 2), 2, null);
                (clone $query)->where('table_name', $table)->orderBy('id')->pluck('record_id')
                    ->chunk(500)->each(fn ($ids) => $column === null
                        ? DB::table($name)->whereIn('id', $ids->all())->delete()
                        : DB::table($name)->whereIn('id', $ids->all())->update([$column => null]));
            }
            (clone $query)->delete();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        $this->info('Data contoh dihapus.');

        return self::SUCCESS;
    }
}
