<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\InitialPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Impor pegawai dan master biaya dari hasil salinan aplikasi lama.
 * Berkas sumber berisi data pribadi: simpan DI LUAR repo (mis. ~/legacy-import) dan hapus setelah selesai.
 *
 *   php artisan legacy:import-private ~/legacy-import/amaljayaberkah-halaman.json --dry-run
 *   php artisan legacy:import-private ~/legacy-import/amaljayaberkah-halaman.json --credentials=$HOME/legacy-import/akun-pegawai.csv
 */
class LegacyImportPrivate extends Command
{
    protected $signature = 'legacy:import-private {file : Path berkas JSON halaman aplikasi lama}
        {--dry-run : Tampilkan jumlah saja, batalkan semua perubahan}
        {--credentials= : Path CSV untuk menulis username + kata sandi awal pegawai baru}';

    protected $description = 'Impor pegawai (akun + profil) dan master biaya dari berkas salinan aplikasi lama';

    /** @var array<string, int> */
    private array $count = [];

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");

            return self::FAILURE;
        }

        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $credentials = [];

        DB::beginTransaction();

        try {
            $units = DB::table('units')->pluck('id', 'code')->all();
            foreach (['MI', 'RA', 'TPQ'] as $code) {
                if (! isset($units[$code])) {
                    throw new RuntimeException("Unit {$code} belum ada.");
                }
            }

            $credentials = $this->staff($d['/pengguna/karyawan']['tabs'][0]['r'] ?? [], $units);
            $this->fees($d['/keuangan-siswa/master-biaya']['tabs'][0]['r'] ?? [], $units);
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY RUN: tidak ada yang tersimpan.');
        } else {
            DB::commit();
            $out = (string) $this->option('credentials');
            if ($credentials !== [] && $out !== '') {
                $fh = fopen($out, 'w');
                if ($fh === false) {
                    $this->error("Berkas {$out} tidak bisa ditulis; kata sandi awal tidak disimpan.");

                    return self::FAILURE;
                }
                fputcsv($fh, ['nama', 'username', 'kata_sandi_awal']);
                foreach ($credentials as $row) {
                    fputcsv($fh, $row);
                }
                fclose($fh);
                chmod($out, 0600);
                $this->info("Kata sandi awal ditulis ke {$out} (hapus setelah dibagikan).");
            } elseif ($credentials !== []) {
                $this->warn('Akun baru dibuat tanpa --credentials: kata sandi tidak tersimpan, gunakan Reset kata sandi di halaman pengguna.');
            }
        }

        foreach ($this->count as $label => $n) {
            $this->line(sprintf('%-28s %d', $label, $n));
        }

        return self::SUCCESS;
    }

    private function bump(string $key): void
    {
        $this->count[$key] = ($this->count[$key] ?? 0) + 1;
    }

    private function unitCode(string $text): string
    {
        $t = strtoupper(trim($text));
        foreach (['TPQ', 'RA', 'MI'] as $code) {
            if (str_starts_with($t, $code)) {
                return $code;
            }
        }

        throw new RuntimeException("Unit tidak dikenali: {$text}");
    }

    private function rupiah(string $text): int
    {
        return (int) preg_replace('/\D/', '', $text);
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<string, int>  $units
     * @return list<array{string, string, string}>
     */
    private function staff(array $rows, array $units): array
    {
        $credentials = [];

        foreach ($rows as $r) {
            if (count($r) < 8) {
                continue;
            }

            if (! preg_match('/^(.*?)\s*@(\S+)\s*$/u', trim($r[2]), $m)) {
                $this->warn('Dilewati (tanpa username): '.$r[2]);
                $this->bump('pegawai dilewati');

                continue;
            }
            [, $name, $username] = $m;
            $name = trim($name);

            $type = $r[4];
            $isTeacher = stripos($type, 'Guru') !== false;
            $isUnitAdmin = stripos($type, 'Admin Unit') !== false;
            $assignment = $isUnitAdmin ? 'admin_unit' : ($isTeacher ? 'guru' : 'staff');
            $status = match (true) {
                stripos($type, 'GTY') !== false => 'gty',
                stripos($type, 'PTY') !== false || stripos($type, 'Tetap') !== false && ! $isTeacher => 'pty',
                stripos($type, 'Tetap') !== false => 'gty',
                default => $isTeacher ? 'gtt' : 'ptt',
            };

            preg_match('/NIP:\s*(\S+)\s+NUPTK:\s*(\S+)\s+NIK:\s*(\S+)/', $r[3], $id);
            $clean = fn (?string $v): ?string => ($v === null || $v === '' || $v === '-') ? null : $v;
            $phone = null;
            $email = null;
            if (preg_match('/^(\S+)\s+(\S+)$/', trim($r[6]), $c)) {
                $phone = $clean($c[1]);
                $email = $clean($c[2]);
            }
            // Nomor hp dan email harus unik di aplikasi ini; kolom dikosongkan bila sudah dipakai akun lain.
            if ($phone !== null && User::query()->where('phone', $phone)->where('username', '!=', $username)->exists()) {
                $phone = null;
            }
            if ($email !== null && User::query()->where('email', $email)->where('username', '!=', $username)->exists()) {
                $email = null;
            }

            $user = User::query()->where('username', $username)->first();
            $isNew = $user === null;

            if ($isNew) {
                $password = InitialPassword::generate();
                $user = User::query()->create([
                    'name' => $name,
                    'username' => $username,
                    'phone' => $phone,
                    'email' => $email,
                    'password' => $password,
                    'is_active' => true,
                ]);
                // Guru langsung berperan guru. Staf/admin unit sengaja tanpa peran: admin menetapkannya sendiri di Peran & Hak Akses.
                $user->syncRoles($isTeacher ? ['guru'] : []);
                $credentials[] = [$name, $username, $password];
                $this->bump('akun pegawai baru');
            } else {
                $this->bump('akun pegawai sudah ada');
            }

            DB::table('staff_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                [
                    'unit_id' => $units[$this->unitCode($r[5])],
                    'nip' => isset($id[1]) ? $clean($id[1]) : null,
                    'nuptk' => isset($id[2]) ? $clean($id[2]) : null,
                    'nik' => isset($id[3]) ? $clean($id[3]) : null,
                    'assignment_type' => $assignment,
                    'employment_status' => $status,
                    'base_salary' => $this->rupiah($r[7]),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
            $this->bump('profil pegawai');
        }

        return $credentials;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<string, int>  $units
     */
    private function fees(array $rows, array $units): void
    {
        foreach ($rows as $r) {
            if (count($r) < 8 || ! str_contains($r[3], 'Rp')) {
                continue;
            }

            $name = trim($r[0]);
            $category = match (true) {
                str_starts_with($name, 'SPP') => 'spp',
                str_starts_with($name, 'Uang Pangkal') => 'uang_pangkal',
                default => 'kegiatan',
            };
            $unitId = $units[$this->unitCode($r[1])];

            $exists = DB::table('fee_types')->where('unit_id', $unitId)->where('name', $name)->exists();
            DB::table('fee_types')->updateOrInsert(
                ['unit_id' => $unitId, 'name' => $name],
                [
                    'category' => $category,
                    'recurrence' => stripos($r[4], 'BULANAN') !== false ? 'monthly' : 'once',
                    'default_amount' => $this->rupiah($r[3]),
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
            $this->bump($exists ? 'jenis biaya diperbarui' : 'jenis biaya baru');
        }
    }
}
