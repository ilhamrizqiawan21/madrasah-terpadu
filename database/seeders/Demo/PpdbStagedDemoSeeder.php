<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementPreset;
use App\Services\Ppdb\PpdbRequirementService;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Services\Ppdb\PpdbService;
use App\Support\AppTimezone;
use App\Support\InitialPassword;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data contoh alur PPDB bertahap untuk uji klien (permintaan pemilik 2026-12-05). Dijalankan lewat
 * `php artisan app:demo-fill --seeder='Demo\PpdbStagedDemoSeeder'` agar baris baru tercatat di
 * demo_records. Semua langkah memakai service aplikasi sehingga audit, kas, dan tagihan konsisten.
 *
 * - Gelombang MI "Gelombang 1 - Inden / Dini" (bila masih legacy) dialihkan ke alur bertahap: batas pilih
 *   sesi, batas usia, tarif uang pangkal, tiga sesi seleksi, dan rancangan persyaratan MI. Semua bisa diubah panitia.
 * - Gelombang contoh yang sudah diumumkan dengan tiga calon siswa: lulus dan uang pangkal belum dibayar,
 *   lulus dan uang pangkal lunas (tahap persyaratan terbuka), serta tidak lulus.
 *
 * Akun contoh memakai sandi awal bawaan: wali `orangtua`, calon siswa `12345678`.
 */
final class PpdbStagedDemoSeeder extends Seeder
{
    public function run(): void
    {
        $actor = User::query()->where('username', 'admin.uji')->first()
            ?? throw new RuntimeException('Akun admin.uji tidak ada; jalankan lewat app:demo-fill.');
        $unit = Unit::query()->where('code', 'MI')->firstOrFail();
        $tz = AppTimezone::name();

        DB::transaction(function () use ($actor, $unit, $tz): void {
            $this->prepareWaveOne($unit, $actor, $tz);
            $this->announcedExample($unit, $actor, $tz);
        });
    }

    private function prepareWaveOne(Unit $unit, User $actor, string $tz): void
    {
        $wave = PpdbWave::query()->with('academicYear')->where('unit_id', $unit->id)
            ->where('name', 'Gelombang 1 - Inden / Dini')->first();
        if ($wave === null || $wave->flow !== PpdbFlow::Legacy) {
            return;
        }
        $sessions = app(PpdbSelectionSessionService::class);
        $sessions->switchLegacyWaveToStaged($wave, CarbonImmutable::parse('2027-03-31 23:59', $tz), $actor, 'Data contoh untuk uji klien (dapat diubah panitia)');
        $this->configureWave($wave->fresh(), $actor, $tz, '2027-04');
    }

    private function announcedExample(Unit $unit, User $actor, string $tz): void
    {
        $year = PpdbWave::query()->where('unit_id', $unit->id)->where('name', 'Gelombang 1 - Inden / Dini')->value('academic_year_id')
            ?? throw new RuntimeException('Tahun ajaran PPDB MI tidak ditemukan.');
        $ppdb = app(PpdbService::class);
        $wave = $ppdb->saveWave(null, [
            'unit_id' => $unit->id, 'academic_year_id' => (int) $year, 'name' => 'Gelombang Contoh - Sudah Diumumkan',
            'quota' => 30, 'form_fee' => 150000, 'requirements' => null, 'opens_on' => '2026-12-01', 'closes_on' => '2027-02-28',
            'contact' => 'Panitia PPDB (contoh) · 0812-0000-0000', 'is_active' => true,
        ], $actor);
        app(PpdbSelectionSessionService::class)->configureFlow($wave, PpdbFlow::Staged, CarbonImmutable::parse('2027-02-28 23:59', $tz), $actor);
        $sessionIds = $this->configureWave($wave->fresh(), $actor, $tz, '2027-01');

        $cashBoxId = app(CashBoxService::class)->defaultFor($unit->id, 'cash')->id;
        $people = [
            ['Ahmad Fadhil (Contoh)', 'L', '2020-05-12', '081299900001', 'passed'],
            ['Nur Aisyah (Contoh)', 'P', '2020-09-03', '081299900002', 'passed'],
            ['Rizki Ramadhan (Contoh)', 'L', '2021-02-20', '081299900003', 'failed'],
        ];
        $applicants = [];
        foreach ($people as $i => [$name, $gender, $birth, $phone, $decision]) {
            $applicant = $ppdb->registerOnline([
                'ppdb_wave_id' => $wave->id, 'name' => $name, 'gender' => $gender, 'birth_place' => 'Kolaka', 'birth_date' => $birth,
                'address' => 'Jl. Contoh No. '.($i + 1).', Kolaka', 'father_name' => 'Ayah '.$name, 'mother_name' => 'Ibu '.$name,
                'parent_phone' => $phone, 'guardian_type' => 'father',
            ], null, [])['applicant'];
            $this->useDefaultPasswords($applicant, $phone);
            $ppdb->pay($applicant, $cashBoxId, $actor);
            $session = PpdbSelectionSession::query()->findOrFail($sessionIds[$i % count($sessionIds)]);
            app(PpdbSelectionSessionService::class)->place($applicant->fresh(), $session, 'Penempatan jadwal untuk uji klien', $actor);
            $applicants[] = [$applicant, $decision];
        }

        // Seleksi contoh dianggap sudah berlangsung: jadwal sesi dipindah ke awal Desember, lalu kehadiran dan nilai dicatat.
        foreach ($sessionIds as $n => $id) {
            $session = PpdbSelectionSession::query()->findOrFail($id);
            $start = CarbonImmutable::parse('2026-12-0'.($n + 1).' 08:00', $tz);
            app(PpdbSelectionSessionService::class)->save($wave, $session, $start, $start->addHours(3), true, $actor, 15);
        }
        foreach ($applicants as [$applicant, $decision]) {
            app(PpdbSelectionSessionService::class)->recordAttendance($applicant->fresh(), SelectionAttendance::Present, $actor);
            $ppdb->score($applicant->fresh(), $decision === 'passed' ? 85 : 60, $decision === 'passed' ? 88 : 62, $decision, null, $actor);
        }

        app(PpdbPortalService::class)->announceWave($wave->fresh(), true, null, $actor);

        // Calon siswa kedua melunasi uang pangkal di kasir sehingga tahap persyaratan terbuka.
        $bill = app(PpdbEntranceBillService::class)->forApplicant($applicants[1][0]->fresh(), $actor)
            ?? throw new RuntimeException('Tagihan uang pangkal contoh tidak terbit.');
        app(PpdbEntrancePaymentService::class)->payCash($bill, $cashBoxId, $actor);
    }

    /**
     * @return list<int> id sesi seleksi
     */
    private function configureWave(PpdbWave $wave, User $actor, string $tz, string $month): array
    {
        $wave->forceFill(['min_age_months' => 72, 'max_age_months' => 95])->save();
        app(PpdbEntranceBillService::class)->configureFee($wave, 2500000, $actor, 2500000, 2300000);
        app(PpdbRequirementService::class)->saveDefinitions($wave, PpdbRequirementPreset::forUnit('MI'), $actor);

        $ids = [];
        foreach (['10 08:00', '17 08:00', '24 08:00'] as $slot) {
            $start = CarbonImmutable::parse("{$month}-{$slot}", $tz);
            $ids[] = app(PpdbSelectionSessionService::class)->save($wave, null, $start, $start->addHours(3), true, $actor, 15)->id;
        }

        return $ids;
    }

    private function useDefaultPasswords(PpdbApplicant $applicant, string $phone): void
    {
        $applicant->user()->firstOrFail()->forceFill(['password' => Hash::make(InitialPassword::STUDENT_DEFAULT)])->save();
        User::query()->where('username', $phone)->firstOrFail()->forceFill(['password' => Hash::make(InitialPassword::GUARDIAN_DEFAULT)])->save();
    }
}
