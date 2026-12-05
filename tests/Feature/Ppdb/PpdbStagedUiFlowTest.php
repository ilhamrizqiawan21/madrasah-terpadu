<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\CashBox;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 08:00:00', 'Asia/Makassar'));
});

test('rute sesi seleksi, konfigurasi alur, dan halaman portal/panitia bertahap menegakkan otorisasi dan mengirim props lengkap', function (): void {
    $unit = Unit::factory()->create();
    $otherUnit = Unit::factory()->create();
    $year = AcademicYear::factory()->create(['is_active' => true, 'starts_on' => '2027-07-01']);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $otherHead = User::factory()->create();
    $otherHead->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $otherHead->id, 'unit_id' => $otherUnit->id]);

    $studentUser = User::factory()->create();
    $studentUser->assignRole(Role::Student->value);

    $wave = PpdbWave::query()->create([
        'unit_id' => $unit->id,
        'academic_year_id' => $year->id,
        'name' => 'Gelombang Bertahap UI',
        'quota' => 20,
        'form_fee' => 150000,
        'flow' => PpdbFlow::Legacy,
        'is_active' => true,
    ]);

    // Lintas unit ditolak
    $this->actingAs($otherHead)
        ->put(route('admin.ppdb.waves.flow.update', $wave), [
            'flow' => 'staged',
            'selection_booking_deadline' => '2027-01-15 23:59:00',
        ])
        ->assertForbidden();

    // Admin mengaktifkan flow staged, nominal uang pangkal, sesi, dan definisi persyaratan
    $this->actingAs($admin)
        ->put(route('admin.ppdb.waves.flow.update', $wave), [
            'flow' => 'staged',
            'selection_booking_deadline' => '2027-01-15 23:59:00',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->put(route('admin.ppdb.waves.entrance-fee.update', $wave), ['components' => ['L' => [['name' => 'Uang pangkal', 'amount' => 1750000]], 'P' => [['name' => 'Uang pangkal', 'amount' => 1750000]]]])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.ppdb.waves.sessions.store', $wave), [
            'starts_at' => '2027-01-15 08:00:00',
            'ends_at' => '2027-01-15 10:00:00',
            'capacity' => 15,
        ])
        ->assertRedirect();

    $session = PpdbSelectionSession::query()->where('ppdb_wave_id', $wave->id)->firstOrFail();

    app(PpdbRequirementService::class)->saveDefinitions($wave->fresh(), [
        ['key' => 'nik_siswa', 'label' => 'NIK Siswa', 'type' => 'text', 'is_required' => true],
        ['key' => 'akta_lahir', 'label' => 'Akta Kelahiran', 'type' => 'file', 'is_required' => true],
    ], $admin);

    $applicant = new PpdbApplicant;
    $applicant->forceFill([
        'unit_id' => $unit->id,
        'ppdb_wave_id' => $wave->id,
        'name' => 'Bilal Pendaftar',
        'gender' => 'L',
        'registration_number' => 'PPDB-UI-01',
        'status' => PpdbApplicant::PAID,
        'fee_paid_at' => now(),
        'decision' => 'pending',
        'user_id' => $studentUser->id,
    ])->save();

    // Siswa memilih sesi di portal Beranda
    $this->actingAs($studentUser)
        ->post(route('student.portal.session.book'), ['date' => '2027-01-15', 'time' => '08:00'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($applicant->fresh()->selection_session_id)->toBe($session->id);

    // Beranda siswa menampilkan prop selection, Berkas terkunci sebelum pangkal lunas
    $this->actingAs($studentUser)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/home')
            ->where('selection.flow', 'staged')
            ->where('selection.current_session.id', $session->id)
            ->where('applicant.access.documents', false)
            ->where('applicant.access.announcements', false)
            ->has('summary.timeline', 8)
        );

    $this->actingAs($studentUser)
        ->get(route('student.portal.documents'))
        ->assertForbidden();

    $this->actingAs($studentUser)->get(route('student.portal.announcements'))->assertForbidden();

    // Umumkan hasil -> Tagihan menampilkan uang pangkal, Berkas terbuka setelah pangkal lunas
    $applicant->forceFill(['decision' => 'passed'])->save();
    app(PpdbPortalService::class)->announceWave($wave->fresh(), false, null, $admin);
    $bill = PpdbEntranceBill::query()->where('ppdb_applicant_id', $applicant->id)->firstOrFail();

    $this->actingAs($studentUser)
        ->get(route('student.portal.billing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/billing')
            ->where('entranceBill.id', $bill->id)
            ->where('entranceBill.amount', 1750000)
        );

    $box = app(CashBoxService::class)->defaultFor($unit->id, CashBox::KIND_CASH);
    app(PpdbEntrancePaymentService::class)->payCash($bill, $box->id, $admin);

    $this->actingAs($studentUser)
        ->get(route('student.portal.documents'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/documents')
            ->where('requirementsSummary.unlocked', true)
            ->has('requirementsSummary.text_items', 1)
            ->has('requirementsSummary.file_items', 1)
        );

    // 4 halaman panitia tetap HTTP 200 dengan props flow baru
    $this->actingAs($admin)->get(route('admin.ppdb.waves.index'))->assertOk();
    $this->actingAs($admin)->get(route('admin.ppdb.applicants.index'))->assertOk();
    $this->actingAs($admin)->get(route('admin.ppdb.selection.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('readyCount', 0));
    $this->actingAs($admin)
        ->get(route('admin.ppdb.cashier.index', ['unit_id' => $unit->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ppdb/cashier')
            ->has('entranceBills', 1)
        );
});
