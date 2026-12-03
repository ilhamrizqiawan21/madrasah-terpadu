<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mengisi data contoh (dummy) atas permintaan klien agar menu yang kosong bisa dinilai, lalu mencatat
 * setiap baris BARU di `demo_records` supaya `app:demo-purge` bisa menghapusnya tepat.
 *
 * - Seeder demo biasanya menolak produksi; perintah ini sengaja menjalankannya dengan lingkungan
 *   sementara "staging" (keputusan pemilik + klien 2026-12-04). Backup DB wajib dibuat sebelumnya.
 * - Notifikasi dipalsukan selama pengisian: wali asli tidak menerima pemberitahuan dari data contoh.
 * - Akun demo bersandi umum dinonaktifkan setelah pengisian.
 * - Baris asli yang DIUBAH seeder (bukan dibuat) tidak tercatat; pulihkan dari backup bila perlu.
 */
final class DemoFill extends Command
{
    protected $signature = 'app:demo-fill {--seeder=* : Kelas seeder (tanpa namespace)} {--sections= : Bagian ModulesDemoSeeder, dipisah koma} {--teacher= : Username guru wali kelas untuk seeder menu guru} {--assign-homerooms : Isi wali kelas contoh untuk rombel tahun aktif yang kosong}';

    protected $description = 'Isi data contoh untuk menu kosong dan catat barisnya agar bisa dihapus dengan app:demo-purge.';

    public function handle(): int
    {
        $batch = now()->format('YmdHis');
        $before = $this->maxIds();

        if (($sections = (string) $this->option('sections')) !== '') {
            putenv("DEMO_SECTIONS={$sections}");
            $_ENV['DEMO_SECTIONS'] = $_SERVER['DEMO_SECTIONS'] = $sections;
        }

        if (($teacher = (string) $this->option('teacher')) !== '') {
            config(['sekolah.demo.teacher' => $teacher]);
        }

        // Akun penulis yang dicari seeder demo; dibuat di sini agar tercatat dan ikut dinonaktifkan/dihapus.
        foreach (['admin.uji' => 'admin', (string) config('sekolah.demo.counselor', 'bk.uji') => 'bk'] as $username => $role) {
            if (! User::query()->where('username', $username)->exists()) {
                User::query()->forceCreate([
                    'name' => 'Akun Contoh '.ucfirst($role), 'username' => $username, 'email' => $username.'@contoh.invalid',
                    'password' => bcrypt(Str::random(40)), 'is_active' => true,
                ])->assignRole($role);
            }
        }

        if ($this->option('assign-homerooms')) {
            $this->assignHomerooms($batch);
        }

        Notification::fake();
        $env = app()->environment();
        app()->detectEnvironment(fn (): string => 'staging');

        try {
            foreach ((array) $this->option('seeder') as $seeder) {
                $class = str_contains($seeder, '\\') ? $seeder : 'Database\\Seeders\\'.$seeder;
                $this->info("Menjalankan {$class}");
                try {
                    $this->call('db:seed', ['--class' => $class, '--force' => true]);
                } catch (Throwable $e) {
                    $this->error("  {$class} gagal: ".$e->getMessage());
                }
            }
        } finally {
            app()->detectEnvironment(fn (): string => $env);
        }

        $total = 0;
        foreach ($this->maxIds() as $table => $max) {
            $from = $before[$table] ?? 0;
            if ($max <= $from) {
                continue;
            }
            $ids = DB::table($table)->where('id', '>', $from)->pluck('id');
            foreach ($ids->chunk(500) as $chunk) {
                DB::table('demo_records')->insertOrIgnore($chunk->map(fn ($id): array => [
                    'batch' => $batch, 'table_name' => $table, 'record_id' => (int) $id, 'created_at' => now(),
                ])->values()->all());
            }
            $total += $ids->count();
            $this->line(sprintf('  %-34s +%d', $table, $ids->count()));
        }

        $deactivated = User::query()
            ->whereIn('id', DB::table('demo_records')->where('table_name', 'users')->pluck('record_id'))
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $this->info("Selesai: {$total} baris contoh dicatat (batch {$batch}); {$deactivated} akun demo dinonaktifkan.");

        return self::SUCCESS;
    }

    /**
     * Wali kelas contoh dari akun guru aktif. Dicatat sebagai `classrooms#homeroom_teacher_id`
     * sehingga purge mengosongkan kolomnya, bukan menghapus rombel.
     */
    private function assignHomerooms(string $batch): void
    {
        $year = AcademicYear::query()->where('is_active', true)->first();
        if ($year === null) {
            return;
        }
        $teachers = User::role('guru')->where('is_active', true)->orderBy('id')->pluck('id')->values();
        $rooms = Classroom::query()->where('academic_year_id', $year->id)->whereNull('homeroom_teacher_id')->orderBy('id')->get();
        foreach ($rooms->values() as $i => $room) {
            if ($teachers->isEmpty()) {
                break;
            }
            $room->forceFill(['homeroom_teacher_id' => $teachers[$i % $teachers->count()]])->save();
            DB::table('demo_records')->insertOrIgnore([
                'batch' => $batch, 'table_name' => 'classrooms#homeroom_teacher_id', 'record_id' => $room->id, 'created_at' => now(),
            ]);
        }
        $this->line(sprintf('  %-34s %d rombel', 'wali kelas contoh', $rooms->count()));
    }

    /**
     * @return array<string, int>
     */
    private function maxIds(): array
    {
        $out = [];
        $skip = ['demo_records', 'migrations', 'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks', 'sessions', 'audit_logs'];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, $skip, true) || ! Schema::hasColumn($table, 'id')) {
                continue;
            }
            $out[$table] = (int) DB::table($table)->max('id');
        }

        return $out;
    }
}
