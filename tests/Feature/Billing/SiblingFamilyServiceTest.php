<?php

declare(strict_types=1);

use App\Enums\DiscountKind;
use App\Enums\GuardianRelation;
use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\Unit;
use App\Models\User;
use App\Services\Billing\SiblingFamilyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function siblingTestAdminActor(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(Role::Admin->value);

    return $user;
}

function siblingTestLinkGuardian(Guardian $guardian, Student $student, GuardianRelation $relation = GuardianRelation::Father, bool $primary = false): void
{
    $guardian->students()->attach($student->id, [
        'relation' => $relation->value,
        'is_primary' => $primary,
    ]);
}

test('keluarga dengan satu anak aktif tidak masuk daftar bersaudara sedangkan dua tiga dan empat anak masuk dengan urutan tanggal lahir dan seri id', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI', 'name' => 'Madrasah Ibtidaiyah']);
    $year = AcademicYear::factory()->create(['is_active' => true]);
    $classA = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => 'VI-A', 'grade' => 6]);
    $classB = Classroom::factory()->create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => 'IV-A', 'grade' => 4]);

    // 1 anak -> bukan keluarga bersaudara
    $singleGuardian = Guardian::factory()->create(['name' => 'Wali Tunggal']);
    $onlyChild = Student::factory()->create([
        'unit_id' => $unit->id,
        'name' => 'Anak Tunggal',
        'birth_date' => '2015-01-01',
        'status' => StudentStatus::Active,
    ]);
    siblingTestLinkGuardian($singleGuardian, $onlyChild, GuardianRelation::Father, true);

    // 4 anak (termasuk dua anak lahir pada tanggal yang sama -> seri id terkecil lebih dulu)
    $parent4 = Guardian::factory()->create(['name' => 'Ahmad Fauzi', 'phone' => '081200000001']);
    $c1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Aisyah', 'birth_date' => '2012-03-12', 'status' => StudentStatus::Active]);
    $c3 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Chaerul', 'birth_date' => '2016-09-21', 'status' => StudentStatus::Active]);
    $c2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Bilal', 'birth_date' => '2014-06-03', 'status' => StudentStatus::Active]);
    $c4 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Dzakiyah', 'birth_date' => '2016-09-21', 'status' => StudentStatus::Active]);
    // Pastikan c3 dibuat lebih dulu dari c4 sehingga c3.id < c4.id -> c3 rank 3, c4 rank 4
    foreach ([$c4, $c2, $c3, $c1] as $student) {
        siblingTestLinkGuardian($parent4, $student, GuardianRelation::Father, true);
    }

    Enrollment::query()->create(['student_id' => $c1->id, 'classroom_id' => $classA->id, 'academic_year_id' => $year->id]);
    Enrollment::query()->create(['student_id' => $c2->id, 'classroom_id' => $classB->id, 'academic_year_id' => $year->id]);

    // 2 anak
    $parent2 = Guardian::factory()->create(['name' => 'Budi Santoso', 'phone' => '081200000002']);
    $b1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Eka', 'birth_date' => '2013-02-01', 'status' => StudentStatus::Active]);
    $b2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Fajar', 'birth_date' => '2017-05-10', 'status' => StudentStatus::Active]);
    siblingTestLinkGuardian($parent2, $b1, GuardianRelation::Father, true);
    siblingTestLinkGuardian($parent2, $b2, GuardianRelation::Father, true);

    // 3 anak
    $parent3 = Guardian::factory()->create(['name' => 'Citra Dewi', 'phone' => '081200000003']);
    $d1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Gita', 'birth_date' => '2011-04-04', 'status' => StudentStatus::Active]);
    $d2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Hana', 'birth_date' => '2014-08-08', 'status' => StudentStatus::Active]);
    $d3 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Ilham', 'birth_date' => '2018-12-12', 'status' => StudentStatus::Active]);
    siblingTestLinkGuardian($parent3, $d1, GuardianRelation::Mother, true);
    siblingTestLinkGuardian($parent3, $d2, GuardianRelation::Mother, true);
    siblingTestLinkGuardian($parent3, $d3, GuardianRelation::Mother, true);

    // 1 siswa belum punya wali
    Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Tanpa Wali', 'status' => StudentStatus::Active]);

    $service = app(SiblingFamilyService::class);
    $result = $service->list(siblingTestAdminActor());

    expect($result['summary']['family_count'])->toBe(3)
        ->and($result['summary']['student_count'])->toBe(9)
        ->and($result['summary']['four_plus_count'])->toBe(1)
        ->and($result['summary']['students_without_guardian_count'])->toBe(1);

    $families = collect($result['families']['data'])->keyBy('primary_guardian_name');
    expect($families->keys()->all())->not->toContain('Wali Tunggal');

    $ahmad = $families->get('Ahmad Fauzi');
    expect($ahmad['children_count'])->toBe(4)
        ->and(array_column($ahmad['children'], 'name'))->toBe(['Aisyah', 'Bilal', 'Chaerul', 'Dzakiyah'])
        ->and(array_column($ahmad['children'], 'rank'))->toBe([1, 2, 3, 4])
        ->and($ahmad['children'][0]['classroom_name'])->toBe('VI-A')
        ->and($ahmad['children'][1]['classroom_name'])->toBe('IV-A');
});

test('dua wali yang menautkan anak tumpang tindih digabung menjadi satu komponen keluarga', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $father = Guardian::factory()->create(['name' => 'Ayah Hendra', 'relation' => GuardianRelation::Father]);
    $mother = Guardian::factory()->create(['name' => 'Ibu Rina', 'relation' => GuardianRelation::Mother]);

    $a = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Anak Satu', 'birth_date' => '2013-01-01', 'status' => StudentStatus::Active]);
    $b = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Anak Dua', 'birth_date' => '2015-01-01', 'status' => StudentStatus::Active]);
    $c = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Anak Tiga', 'birth_date' => '2017-01-01', 'status' => StudentStatus::Active]);

    // Ayah terhubung ke a & b; Ibu terhubung ke b & c -> komponen terhubung tunggal (a, b, c)
    siblingTestLinkGuardian($father, $a, GuardianRelation::Father, true);
    siblingTestLinkGuardian($father, $b, GuardianRelation::Father, true);
    siblingTestLinkGuardian($mother, $b, GuardianRelation::Mother, false);
    siblingTestLinkGuardian($mother, $c, GuardianRelation::Mother, true);

    $service = app(SiblingFamilyService::class);
    $actor = siblingTestAdminActor();
    $result = $service->list($actor);

    expect($result['summary']['family_count'])->toBe(1)
        ->and($result['summary']['student_count'])->toBe(3);

    $row = $result['families']['data'][0];
    expect($row['children_count'])->toBe(3)
        ->and(array_column($row['children'], 'name'))->toBe(['Anak Satu', 'Anak Dua', 'Anak Tiga'])
        ->and(count($row['guardians']))->toBe(2);

    // Dapat dibuka lewat ID wali manapun dalam komponen tersebut
    $viaFather = $service->findByGuardian($actor, $father->id);
    $viaMother = $service->findByGuardian($actor, $mother->id);
    expect($viaFather)->not->toBeNull()
        ->and($viaMother)->not->toBeNull()
        ->and($viaFather['id'])->toBe($viaMother['id']);
});

test('saudara yang sudah keluar tidak dihitung aktif dan tidak menggeser urutan anak aktif', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $guardian = Guardian::factory()->create(['name' => 'Hasan Basri']);

    $graduated = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Kakak Lulus', 'birth_date' => '2010-01-01', 'status' => StudentStatus::Graduated]);
    $transferred = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Kakak Mutasi', 'birth_date' => '2012-01-01', 'status' => StudentStatus::Moved]);
    $active1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Adik Pertama', 'birth_date' => '2014-01-01', 'status' => StudentStatus::Active]);
    $active2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Adik Kedua', 'birth_date' => '2016-01-01', 'status' => StudentStatus::Active]);

    foreach ([$graduated, $transferred, $active1, $active2] as $student) {
        siblingTestLinkGuardian($guardian, $student);
    }

    // Keluarga yang tinggal 1 aktif + 1 keluar tidak lagi masuk daftar bersaudara
    $oneActiveGuardian = Guardian::factory()->create(['name' => 'Wali Satu Aktif']);
    $dropped = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Keluar DO', 'birth_date' => '2013-01-01', 'status' => StudentStatus::Inactive]);
    $soleActive = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Tinggal Satu', 'birth_date' => '2015-01-01', 'status' => StudentStatus::Active]);
    siblingTestLinkGuardian($oneActiveGuardian, $dropped);
    siblingTestLinkGuardian($oneActiveGuardian, $soleActive);

    $service = app(SiblingFamilyService::class);
    $result = $service->list(siblingTestAdminActor());

    expect($result['summary']['family_count'])->toBe(1);
    $family = $result['families']['data'][0];
    expect(array_column($family['children'], 'name'))->toBe(['Adik Pertama', 'Adik Kedua'])
        ->and(array_column($family['children'], 'rank'))->toBe([1, 2]);
});

test('siswa tanpa tanggal lahir ditandai perlu dilengkapi dan tidak mendapat nomor urut', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $guardian = Guardian::factory()->create(['name' => 'Siti Rahmah']);

    $withBirth = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Eka', 'birth_date' => '2015-04-10', 'status' => StudentStatus::Active]);
    $withoutBirth = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Farhan', 'birth_date' => null, 'status' => StudentStatus::Active]);

    siblingTestLinkGuardian($guardian, $withBirth, GuardianRelation::Mother, true);
    siblingTestLinkGuardian($guardian, $withoutBirth, GuardianRelation::Mother, true);

    $service = app(SiblingFamilyService::class);
    $result = $service->list(siblingTestAdminActor());

    $family = $result['families']['data'][0];
    expect($family['has_incomplete_data'])->toBeTrue()
        ->and($family['children'][0]['name'])->toBe('Eka')
        ->and($family['children'][0]['rank'])->toBe(1)
        ->and($family['children'][0]['missing_birth_date'])->toBeFalse()
        ->and($family['children'][1]['name'])->toBe('Farhan')
        ->and($family['children'][1]['rank'])->toBeNull()
        ->and($family['children'][1]['missing_birth_date'])->toBeTrue();
});

test('cakupan unit menampilkan keluarga lintas unit bagi kepala unit terkait dan memblokir unit lain serta staf tanpa unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI', 'name' => 'MI']);
    $mts = Unit::factory()->create(['code' => 'MTs', 'name' => 'MTs']);
    $tpq = Unit::factory()->create(['code' => 'TPQ', 'name' => 'TPQ']);

    // Keluarga lintas MI + MTs
    $crossGuardian = Guardian::factory()->create(['name' => 'Keluarga Lintas']);
    $mtsChild = Student::factory()->create(['unit_id' => $mts->id, 'name' => 'Gita MTs', 'birth_date' => '2012-01-01', 'status' => StudentStatus::Active]);
    $miChild = Student::factory()->create(['unit_id' => $mi->id, 'name' => 'Hilmi MI', 'birth_date' => '2016-01-01', 'status' => StudentStatus::Active]);
    siblingTestLinkGuardian($crossGuardian, $mtsChild);
    siblingTestLinkGuardian($crossGuardian, $miChild);

    // Keluarga khusus TPQ
    $tpqGuardian = Guardian::factory()->create(['name' => 'Keluarga TPQ']);
    $tpq1 = Student::factory()->create(['unit_id' => $tpq->id, 'name' => 'T1', 'birth_date' => '2017-01-01', 'status' => StudentStatus::Active]);
    $tpq2 = Student::factory()->create(['unit_id' => $tpq->id, 'name' => 'T2', 'birth_date' => '2019-01-01', 'status' => StudentStatus::Active]);
    siblingTestLinkGuardian($tpqGuardian, $tpq1);
    siblingTestLinkGuardian($tpqGuardian, $tpq2);

    // Siswa tanpa wali di TPQ
    Student::factory()->create(['unit_id' => $tpq->id, 'name' => 'Yatim TPQ', 'status' => StudentStatus::Active]);

    $miHead = User::factory()->create(['is_active' => true]);
    $miHead->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $miHead->id, 'unit_id' => $mi->id]);

    $tpqHead = User::factory()->create(['is_active' => true]);
    $tpqHead->assignRole(Role::UnitHead->value);
    StaffProfile::query()->create(['user_id' => $tpqHead->id, 'unit_id' => $tpq->id]);

    $unboundHead = User::factory()->create(['is_active' => true]);
    $unboundHead->assignRole(Role::UnitHead->value);

    $service = app(SiblingFamilyService::class);

    // Kepala MI melihat keluarga lintas (MI + MTs) beserta kedua anaknya, tapi tidak melihat keluarga TPQ
    $miList = $service->list($miHead);
    expect($miList['summary']['family_count'])->toBe(1)
        ->and($miList['summary']['student_count'])->toBe(2)
        ->and($miList['summary']['students_without_guardian_count'])->toBe(0)
        ->and($miList['families']['data'][0]['primary_guardian_name'])->toBe('Keluarga Lintas')
        ->and($miList['families']['data'][0]['children_count'])->toBe(2)
        ->and($service->findByGuardian($miHead, $tpqGuardian->id))->toBeNull();

    // Kepala TPQ hanya melihat keluarga TPQ + 1 siswa tanpa wali TPQ
    $tpqList = $service->list($tpqHead);
    expect($tpqList['summary']['family_count'])->toBe(1)
        ->and($tpqList['summary']['students_without_guardian_count'])->toBe(1)
        ->and($tpqList['families']['data'][0]['primary_guardian_name'])->toBe('Keluarga TPQ')
        ->and($service->findByGuardian($tpqHead, $crossGuardian->id))->toBeNull();

    // Kepala unit tanpa unit di profil tidak melihat data apa pun
    $unboundList = $service->list($unboundHead);
    expect($unboundList['summary']['family_count'])->toBe(0)
        ->and($unboundList['summary']['students_without_guardian_count'])->toBe(0)
        ->and($service->findByGuardian($unboundHead, $crossGuardian->id))->toBeNull();
});

test('detail keluarga menampilkan ringkasan diskon manual aktif dan total tunggakan tagihan terbuka', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    $actor = siblingTestAdminActor();
    $guardian = Guardian::factory()->create(['name' => 'Wali Tagihan']);
    $c1 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Kakak', 'birth_date' => '2013-01-01', 'status' => StudentStatus::Active]);
    $c2 = Student::factory()->create(['unit_id' => $unit->id, 'name' => 'Adik', 'birth_date' => '2016-01-01', 'status' => StudentStatus::Active]);
    siblingTestLinkGuardian($guardian, $c1);
    siblingTestLinkGuardian($guardian, $c2);

    $spp = FeeType::factory()->create(['unit_id' => $unit->id, 'name' => 'SPP MI', 'category' => FeeType::CATEGORY_SPP]);
    StudentDiscount::query()->create([
        'student_id' => $c2->id,
        'fee_type_id' => $spp->id,
        'kind' => DiscountKind::Percent,
        'value' => 10,
        'valid_from' => '2026-07-01',
        'valid_until' => null,
        'reason' => 'Diskon saudara manual',
        'is_active' => true,
        'created_by' => $actor->id,
    ]);

    Invoice::factory()->create([
        'student_id' => $c2->id,
        'fee_type_id' => $spp->id,
        'amount' => 300000,
        'adjustment_total' => 30000,
        'paid_total' => 0,
        'status' => InvoiceStatus::Unpaid,
    ]);

    $service = app(SiblingFamilyService::class);
    $detail = $service->findByGuardian($actor, $guardian->id);

    expect($detail)->not->toBeNull()
        ->and($detail['children'][0]['arrears_total'])->toBe(0)
        ->and($detail['children'][0]['manual_discounts'])->toBe([])
        ->and($detail['children'][1]['arrears_total'])->toBe(270000)
        ->and($detail['children'][1]['manual_discounts'])->toHaveCount(1)
        ->and($detail['children'][1]['manual_discounts'][0]['label'])->toBe('SPP MI · 10%');
});
