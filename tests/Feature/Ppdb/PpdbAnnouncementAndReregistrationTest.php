<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\PpdbAnnouncement;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create([
        'name' => '2027/2028',
        'starts_on' => '2027-07-13',
        'ends_on' => '2027-12-19',
    ]);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->year->id,
        'name' => 'Gelombang 1',
        'quota' => 10,
        'form_fee' => 0,
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-01-31',
        'is_active' => true,
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
});

afterEach(fn () => Carbon::setTestNow());

function registerAnnounceApplicant(string $name, string $phone): PpdbApplicant
{
    return app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => test()->wave->id,
        'name' => $name,
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah '.$name,
        'mother_name' => 'Ibu '.$name,
        'parent_phone' => $phone,
        'guardian_type' => 'father',
    ], null, [])['applicant'];
}

test('umumkan hasil ditolak bila masih ada pendaftar belum dinilai, dan setelah diumumkan nilai hanya tampil bila show_scores aktif', function (): void {
    $passed = registerAnnounceApplicant('Siswa Lulus', '081234560011');
    $failed = registerAnnounceApplicant('Siswa Tidak Lulus', '081234560022');

    // Masih pending → ditolak.
    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.waves.announce', $this->wave), ['show_scores' => false])
        ->assertSessionHasErrors('wave');

    expect($this->wave->fresh()->announced_at)->toBeNull();

    // Nilai semua pendaftar.
    app(PpdbService::class)->score($passed, 85, 90, 'passed', null, $this->admin);
    app(PpdbService::class)->score($failed, 60, 65, 'failed', null, $this->admin);

    // Umumkan dengan show_scores = false.
    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.waves.announce', $this->wave), [
            'show_scores' => false,
            'reregistration_deadline' => '2027-01-10',
        ])
        ->assertRedirect();

    $passedUser = User::query()->findOrFail($passed->user_id);
    $this->actingAs($passedUser)
        ->get(route('student.portal.announcements'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selection.announced', true)
            ->where('selection.decision', 'passed')
            ->where('selection.show_scores', false)
            ->where('selection.academic_score', null)
            ->where('selection.interview_score', null));

    // Nyalakan show_scores = true → nilai tampil.
    $this->actingAs($this->admin)
        ->post(route('admin.ppdb.waves.announce', $this->wave), [
            'show_scores' => true,
            'reregistration_deadline' => '2027-01-10',
        ])
        ->assertRedirect();

    $this->actingAs($passedUser)
        ->get(route('student.portal.announcements'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selection.show_scores', true)
            ->where('selection.academic_score', 85)
            ->where('selection.interview_score', 90));
});

test('ubah keputusan setelah diumumkan wajib alasan dan tercatat di audit', function (): void {
    $applicant = registerAnnounceApplicant('Calon Ubah', '081234560033');
    app(PpdbService::class)->score($applicant, 70, 70, 'failed', null, $this->admin);
    $this->actingAs($this->admin)->post(route('admin.ppdb.waves.announce', $this->wave));

    $this->actingAs($this->admin)
        ->put(route('admin.ppdb.selection.score', $applicant), [
            'academic_score' => 82,
            'interview_score' => 85,
            'decision' => 'passed',
            'decision_note' => '',
        ])
        ->assertSessionHasErrors('decision_note');

    $this->actingAs($this->admin)
        ->put(route('admin.ppdb.selection.score', $applicant), [
            'academic_score' => 82,
            'interview_score' => 85,
            'decision' => 'passed',
            'decision_note' => 'Koreksi input nilai wawancara.',
        ])
        ->assertRedirect();

    expect($applicant->fresh()->decision)->toBe('passed')
        ->and(AuditLog::query()->where('action', 'ppdb.decision_changed')->exists())->toBeTrue();
});

test('konfirmasi daftar ulang, unduh surat penerimaan PDF hanya untuk pendaftar lulus, dan pengumuman umum tampil di portal', function (): void {
    $passed = registerAnnounceApplicant('Lulus PDF', '081234560044');
    $failed = registerAnnounceApplicant('Gagal PDF', '081234560055');
    app(PpdbService::class)->score($passed, 88, 90, 'passed', null, $this->admin);
    app(PpdbService::class)->score($failed, 55, 60, 'failed', null, $this->admin);

    $passedUser = User::query()->findOrFail($passed->user_id);
    $failedUser = User::query()->findOrFail($failed->user_id);

    // Sebelum diumumkan → PDF ditolak 403.
    $this->actingAs($passedUser)->get(route('student.portal.acceptance-letter'))->assertForbidden();

    // Umumkan hasil + terbitkan pengumuman umum.
    $this->actingAs($this->admin)->post(route('admin.ppdb.waves.announce', $this->wave), [
        'reregistration_deadline' => '2027-01-10',
    ]);
    $this->actingAs($this->admin)->post(route('admin.ppdb.waves.announcements.store', $this->wave), [
        'title' => 'Jadwal Daftar Ulang',
        'body' => 'Bawa berkas asli ke kantor MI.',
    ])->assertRedirect();

    expect(PpdbAnnouncement::query()->where('ppdb_wave_id', $this->wave->id)->count())->toBe(1);

    // Pendaftar lulus bisa konfirmasi daftar ulang & unduh PDF.
    $this->actingAs($passedUser)->post(route('student.portal.reregister'))->assertRedirect();
    expect($passed->fresh()->reregistered_at)->not->toBeNull();

    $this->actingAs($passedUser)
        ->get(route('student.portal.acceptance-letter'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // Pendaftar tidak lulus tidak bisa unduh PDF.
    $this->actingAs($failedUser)
        ->get(route('student.portal.acceptance-letter'))
        ->assertForbidden();

    // Pengumuman umum tampil di portal.
    $this->actingAs($passedUser)
        ->get(route('student.portal.announcements'))
        ->assertInertia(fn (Assert $page) => $page->where('announcements.0.title', 'Jadwal Daftar Ulang'));
});
