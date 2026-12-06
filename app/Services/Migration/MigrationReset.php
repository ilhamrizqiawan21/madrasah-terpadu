<?php

declare(strict_types=1);

namespace App\Services\Migration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Mengosongkan data contoh/uji sebelum migrasi dari aplikasi lama (ADR-064).
 *
 * Aturan: SEMUA tabel dikosongkan kecuali daftar KEEP (konfigurasi, peran, struktur akun kas, pengaturan,
 * gelombang PPDB). Akun yang dipertahankan: KEEP_USERNAMES. Dijalankan dalam transaksi pemanggil;
 * pemeriksaan foreign key dimatikan selama penghapusan lalu diverifikasi ulang (orphan = batal).
 */
final class MigrationReset
{
    /** Akun admin yang dipertahankan (keputusan pemilik 2026-12-06). */
    public const KEEP_USERNAMES = ['dikolaka', 'andihendra', 'akmal', 'admin.uji'];

    /**
     * Tabel yang TIDAK dikosongkan: konfigurasi dan referensi, bukan data orang/transaksi.
     * `users`, `staff_profiles`, `model_has_roles`, `model_has_permissions`, `ppdb_waves`, `ppdb_wave_requirements`,
     * `fee_types`, `ledger_accounts`, `cash_accounts` ditangani khusus (lihat run()).
     */
    private const KEEP = [
        'migrations', 'roles', 'permissions', 'role_has_permissions',
        'units', 'surahs', 'point_rules', 'habit_items', 'settings', 'feature_flags',
        'academic_years', 'school_holidays', 'discipline_thresholds', 'report_print_settings',
        'rubrics', 'rubric_criteria', 'rubric_versions',
        'cash_boxes', 'cash_box_channels', 'cash_account_allocations', 'receipt_sequences',
    ];

    /** Ditangani khusus: dipilah barisnya, bukan dikosongkan seluruhnya. */
    private const SPECIAL = [
        'users', 'staff_profiles', 'model_has_roles', 'model_has_permissions',
        'ppdb_waves', 'ppdb_wave_requirements', 'fee_types', 'ledger_accounts', 'cash_accounts',
    ];

    /**
     * @return array<string, array{before: int, after: int}>
     */
    public function run(): array
    {
        $keepIds = DB::table('users')->whereIn('username', self::KEEP_USERNAMES)->pluck('id')->all();
        if (count($keepIds) !== count(self::KEEP_USERNAMES)) {
            throw new RuntimeException('Akun admin yang harus dipertahankan tidak lengkap: '.implode(', ', self::KEEP_USERNAMES));
        }

        $tables = Schema::getTableListing(schemaQualified: false);
        $unknownKeep = array_diff([...self::KEEP, ...self::SPECIAL], $tables);
        if ($unknownKeep !== []) {
            throw new RuntimeException('Tabel di daftar KEEP/SPECIAL tidak ada di skema: '.implode(', ', $unknownKeep));
        }

        $count = fn (string $t): int => DB::table($t)->count();
        $before = [];
        foreach ($tables as $t) {
            $before[$t] = $count($t);
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            // Baris demo yang dikenali dicatat dulu sebelum demo_records dikosongkan.
            $demoLedger = $this->demoIds('ledger_accounts');
            $demoCash = $this->demoIds('cash_accounts');
            $demoFee = $this->demoIds('fee_types');

            foreach ($tables as $t) {
                if (in_array($t, self::KEEP, true) || in_array($t, self::SPECIAL, true)) {
                    continue;
                }
                DB::table($t)->delete();
            }

            // Pengguna: hanya akun admin yang dipertahankan.
            DB::table('model_has_roles')->where('model_type', 'like', '%User')->whereNotIn('model_id', $keepIds)->delete();
            DB::table('model_has_permissions')->where('model_type', 'like', '%User')->whereNotIn('model_id', $keepIds)->delete();
            DB::table('staff_profiles')->whereNotIn('user_id', $keepIds)->delete();
            DB::table('users')->whereNotIn('id', $keepIds)->delete();

            // Kolom di tabel yang dipertahankan yang menunjuk ke pengguna terhapus dikosongkan.
            foreach ([['school_holidays', 'created_by'], ['settings', 'updated_by'], ['rubric_versions', 'published_by'], ['units', 'head_user_id']] as [$tbl, $col]) {
                DB::table($tbl)->whereNotNull($col)->whereNotIn($col, $keepIds)->update([$col => null]);
            }

            // Gelombang PPDB: konfigurasi klien dipertahankan; hanya gelombang contoh dibuang.
            $sampleWaves = DB::table('ppdb_waves')->where('name', 'like', '%Contoh%')->pluck('id')->all();
            DB::table('ppdb_wave_requirements')->whereIn('ppdb_wave_id', $sampleWaves)->delete();
            DB::table('ppdb_waves')->whereIn('id', $sampleWaves)->delete();

            // Jenis biaya & akun kas/buku besar: struktur dipertahankan, baris contoh dibuang bila tak dipakai konfigurasi lain.
            $usedFee = DB::table('ppdb_waves')->whereNotNull('spp_fee_type_id')->pluck('spp_fee_type_id')->all();
            DB::table('fee_types')->whereIn('id', array_diff($demoFee, $usedFee))->delete();

            $usedCash = array_filter([
                ...DB::table('cash_account_allocations')->pluck('expense_account_id')->all(),
                ...DB::table('cash_account_allocations')->pluck('income_account_id')->all(),
            ]);
            DB::table('cash_accounts')->whereIn('id', array_diff($demoCash, $usedCash))->delete();

            $usedLedger = array_filter([
                ...DB::table('cash_boxes')->pluck('ledger_account_id')->all(),
                ...DB::table('cash_accounts')->pluck('ledger_account_id')->all(),
            ]);
            DB::table('ledger_accounts')->whereIn('id', array_diff($demoLedger, $usedLedger))->delete();

            $orphans = $this->orphans();
            if ($orphans !== []) {
                throw new RuntimeException("Referensi yatim setelah reset (dibatalkan):\n".implode("\n", $orphans));
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $report = [];
        foreach ($tables as $t) {
            $report[$t] = ['before' => $before[$t], 'after' => $count($t)];
        }

        return $report;
    }

    /** @return list<int> */
    private function demoIds(string $table): array
    {
        return array_values(DB::table('demo_records')->where('table_name', $table)->pluck('record_id')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * Semua foreign key yang barisnya menunjuk ke induk yang tidak ada.
     *
     * @return list<string>
     */
    public function orphans(): array
    {
        $db = DB::getDatabaseName();
        $fks = DB::select(
            'SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$db],
        );

        $out = [];
        foreach ($fks as $fk) {
            $n = (int) DB::table("{$fk->t} as c")
                ->leftJoin("{$fk->rt} as p", "c.{$fk->c}", '=', "p.{$fk->rc}")
                ->whereNotNull("c.{$fk->c}")->whereNull("p.{$fk->rc}")
                ->count();
            if ($n > 0) {
                $out[] = "{$fk->t}.{$fk->c} -> {$fk->rt}: {$n} baris";
            }
        }

        return $out;
    }
}
