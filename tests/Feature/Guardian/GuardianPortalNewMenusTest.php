<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\GuardianRelation;
use App\Enums\InvoiceStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\GuardianSummons;
use App\Models\HelpdeskTicket;
use App\Models\Invoice;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WebsiteEvent;
use App\Services\Features\FeatureFlags;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00', 'Asia/Makassar'));
});

/**
 * @return array{unit: Unit, otherUnit: Unit, year: AcademicYear, classroom: Classroom, ownChild: Student, otherChild: Student, guardianUser: User, otherGuardianUser: User}
 */
function setupGuardianPortalContext(): array
{
    $unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqamah']);
    $otherUnit = Unit::factory()->create(['code' => 'RA', 'name' => 'RA Darul Istiqamah']);
    $year = AcademicYear::factory()->active()->create();
    $classroom = Classroom::factory()->for($unit)->for($year)->create(['name' => '3-A']);

    $ownChild = Student::factory()->for($unit)->create(['name' => 'Ahmad Sendiri']);
    $otherChild = Student::factory()->for($otherUnit)->create(['name' => 'Budi Lain']);

    Enrollment::factory()->create([
        'student_id' => $ownChild->id,
        'classroom_id' => $classroom->id,
        'academic_year_id' => $year->id,
    ]);

    $guardianUser = User::factory()->create(['is_active' => true]);
    $guardianUser->assignRole(RoleEnum::Guardian->value);
    $guardian = Guardian::query()->create([
        'user_id' => $guardianUser->id,
        'name' => $guardianUser->name,
        'phone' => '081500000001',
        'relation' => GuardianRelation::Father,
    ]);
    $guardian->students()->attach($ownChild->id, ['relation' => GuardianRelation::Father->value, 'is_primary' => true]);

    $otherGuardianUser = User::factory()->create(['is_active' => true]);
    $otherGuardianUser->assignRole(RoleEnum::Guardian->value);
    $otherGuardian = Guardian::query()->create([
        'user_id' => $otherGuardianUser->id,
        'name' => $otherGuardianUser->name,
        'phone' => '081500000002',
        'relation' => GuardianRelation::Mother,
    ]);
    $otherGuardian->students()->attach($otherChild->id, ['relation' => GuardianRelation::Mother->value, 'is_primary' => true]);

    return compact('unit', 'otherUnit', 'year', 'classroom', 'ownChild', 'otherChild', 'guardianUser', 'otherGuardianUser');
}

test('beranda wali memuat ringkasan uang anak sendiri ketika fitur keuangan & dompet aktif', function (): void {
    ['unit' => $unit, 'ownChild' => $ownChild, 'otherChild' => $otherChild, 'guardianUser' => $guardianUser] = setupGuardianPortalContext();

    app(FeatureFlags::class)->update([
        Feature::Billing->value => true,
        Feature::Wallet->value => true,
    ], $guardianUser);

    $fee = FeeType::factory()->for($unit)->create([
        'name' => 'SPP',
        'default_amount' => 300_000,
        'is_active' => true,
    ]);

    Invoice::factory()->create([
        'student_id' => $ownChild->id,
        'fee_type_id' => $fee->id,
        'period' => '2026-12',
        'amount' => 300_000,
        'adjustment_total' => 0,
        'paid_total' => 100_000,
        'status' => InvoiceStatus::Partial,
        'due_date' => '2026-12-10',
    ]);
    Invoice::factory()->create([
        'student_id' => $otherChild->id,
        'fee_type_id' => $fee->id,
        'period' => '2026-12',
        'amount' => 500_000,
        'adjustment_total' => 0,
        'paid_total' => 0,
        'status' => InvoiceStatus::Unpaid,
        'due_date' => '2026-12-10',
    ]);

    Wallet::query()->create(['student_id' => $ownChild->id, 'balance' => 75_000, 'is_frozen' => false]);
    Wallet::query()->create(['student_id' => $otherChild->id, 'balance' => 999_000, 'is_frozen' => false]);

    $this->actingAs($guardianUser)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/home')
            ->where('home.money.billing.remaining', 200_000)
            ->where('home.money.billing.count', 1)
            ->where('home.money.wallet.balance', 75_000)
        );
});

test('kisi menu wali mengikuti urutan kelompok dan dompet tetap di kartu saldo', function (): void {
    ['ownChild' => $ownChild, 'guardianUser' => $guardianUser] = setupGuardianPortalContext();

    app(FeatureFlags::class)->update([
        Feature::LessonSchedule->value => true,
        Feature::Assignments->value => true,
        Feature::Cbt->value => true,
        Feature::ReportCards->value => true,
        Feature::Attendance->value => true,
        Feature::Quran->value => true,
        Feature::Habits->value => true,
        Feature::Behavior->value => true,
        Feature::Attitude->value => true,
        Feature::Wallet->value => true,
    ], $guardianUser);

    $this->actingAs($guardianUser)
        ->get(route('guardian.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('home.shortcuts', function ($shortcuts): bool {
                $shortcuts = $shortcuts->all();

                return array_map(
                    fn (array $shortcut): array => [$shortcut['key'], $shortcut['group']],
                    $shortcuts,
                ) === [
                    ['schedule', 'belajar'],
                    ['assignments', 'belajar'],
                    ['exams', 'belajar'],
                    ['report_cards', 'belajar'],
                    ['attendance', 'kehadiran_adab'],
                    ['leave', 'kehadiran_adab'],
                    ['quran', 'kehadiran_adab'],
                    ['habits', 'kehadiran_adab'],
                    ['behavior', 'kehadiran_adab'],
                    ['character', 'kehadiran_adab'],
                    ['profile', 'sekolah'],
                    ['agenda', 'sekolah'],
                    ['complaints', 'sekolah'],
                ] && ! in_array('wallet', array_column($shortcuts, 'key'), true);
            })
            ->where('home.money.wallet.href', route('guardian.students.wallet.index', ['student' => $ownChild->id]))
        );
});

test('wali dapat melihat jadwal pelajaran anak sendiri dan mendapat 404 untuk anak lain', function (): void {
    ['unit' => $unit, 'classroom' => $classroom, 'ownChild' => $ownChild, 'otherChild' => $otherChild, 'guardianUser' => $guardianUser] = setupGuardianPortalContext();

    $teacher = User::factory()->create(['name' => 'Ustadz Budi']);
    $subject = Subject::query()->create(['unit_id' => $unit->id, 'code' => 'FQH', 'name' => 'Fikih', 'is_active' => true]);
    $period = LessonPeriod::query()->create([
        'unit_id' => $unit->id,
        'name' => 'Jam 1',
        'starts_at' => '07:30',
        'ends_at' => '08:10',
        'sort_order' => 1,
        'is_break' => false,
    ]);
    LessonSchedule::query()->create([
        'classroom_id' => $classroom->id,
        'weekday' => 1,
        'lesson_period_id' => $period->id,
        'subject_id' => $subject->id,
        'teacher_id' => $teacher->id,
    ]);

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.schedule.index', $ownChild))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/schedule')
            ->where('student.id', $ownChild->id)
            ->where('days.0.lessons.0.subject', 'Fikih')
        );

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.schedule.index', $otherChild))
        ->assertNotFound();
});

test('wali hanya melihat agenda unit anaknya serta agenda yayasan', function (): void {
    ['unit' => $unit, 'otherUnit' => $otherUnit, 'guardianUser' => $guardianUser] = setupGuardianPortalContext();

    WebsiteEvent::query()->create([
        'unit_id' => $unit->id,
        'title' => 'Rapat Wali MI',
        'category' => 'agenda',
        'starts_on' => '2026-12-10',
        'is_published' => true,
    ]);
    WebsiteEvent::query()->create([
        'unit_id' => null,
        'title' => 'Peringatan Maulid Yayasan',
        'category' => 'agenda',
        'starts_on' => '2026-12-12',
        'is_published' => true,
    ]);
    WebsiteEvent::query()->create([
        'unit_id' => $otherUnit->id,
        'title' => 'Manasik RA',
        'category' => 'agenda',
        'starts_on' => '2026-12-15',
        'is_published' => true,
    ]);

    $this->actingAs($guardianUser)
        ->get(route('guardian.agenda'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/agenda')
            ->has('agenda', 2)
        );
});

test('wali dapat melihat layanan anak sendiri dan mendapat 404 untuk anak lain', function (): void {
    ['ownChild' => $ownChild, 'otherChild' => $otherChild, 'guardianUser' => $guardianUser] = setupGuardianPortalContext();

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.services.index', $ownChild))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/services')
            ->where('student.id', $ownChild->id)
        );

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.services.index', $otherChild))
        ->assertNotFound();
});

test('wali dapat mengirim pengaduan dan hanya melihat pengaduannya sendiri', function (): void {
    ['unit' => $unit, 'guardianUser' => $guardianUser, 'otherGuardianUser' => $otherGuardianUser] = setupGuardianPortalContext();

    HelpdeskTicket::query()->create([
        'unit_id' => $unit->id,
        'ticket_code' => 'HD-OTHER-001',
        'reporter_user_id' => $otherGuardianUser->id,
        'category' => 'fasilitas',
        'subject' => 'Tiket Wali Lain',
        'description' => 'Seharusnya tidak terlihat',
        'status' => 'open',
    ]);

    $this->actingAs($guardianUser)
        ->post(route('guardian.complaints.store'), [
            'category' => 'akademik',
            'subject' => 'Pertanyaan Jadwal',
            'description' => 'Mohon info jadwal tambahan kelas 3-A.',
        ])
        ->assertRedirect();

    $this->actingAs($guardianUser)
        ->get(route('guardian.complaints.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/complaints')
            ->has('tickets', 1)
            ->where('tickets.0.subject', 'Pertanyaan Jadwal')
        );
});

test('wali dapat melihat dan mengunduh PDF surat panggilan BK anak sendiri serta 404 untuk anak/surat lain', function (): void {
    ['ownChild' => $ownChild, 'otherChild' => $otherChild, 'guardianUser' => $guardianUser] = setupGuardianPortalContext();

    $counselor = User::factory()->create(['name' => 'Guru BK']);

    $ownSummons = GuardianSummons::query()->create([
        'student_id' => $ownChild->id,
        'letter_number' => '001/BK/MI/2026',
        'subject' => 'Pembinaan Kehadiran',
        'meeting_at' => '2026-12-05 09:00:00',
        'place' => 'Ruang BK',
        'issued_by' => $counselor->id,
    ]);

    $otherSummons = GuardianSummons::query()->create([
        'student_id' => $otherChild->id,
        'letter_number' => '002/BK/RA/2026',
        'subject' => 'Pembinaan Lain',
        'meeting_at' => '2026-12-05 10:00:00',
        'place' => 'Ruang BK',
        'issued_by' => $counselor->id,
    ]);

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.summons.index', $ownChild))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guardian/summons')
            ->has('letters', 1)
            ->where('letters.0.letter_number', '001/BK/MI/2026')
        );

    $this->actingAs($guardianUser)
        ->get(route('guardian.students.summons.pdf', ['student' => $ownChild->id, 'summons' => $ownSummons->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // IDOR: anak lain -> 404
    $this->actingAs($guardianUser)
        ->get(route('guardian.students.summons.index', $otherChild))
        ->assertNotFound();

    // IDOR: surat milik siswa lain diakses lewat anak sendiri -> 404
    $this->actingAs($guardianUser)
        ->get(route('guardian.students.summons.pdf', ['student' => $ownChild->id, 'summons' => $otherSummons->id]))
        ->assertNotFound();
});
