<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\AlumniActivity;
use App\Enums\AlumniIncomeRange;
use App\Enums\CurriculumRelevance;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\MeetingAudience;
use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Enums\StaffAssignmentType;
use App\Enums\StudentStatus;
use App\Enums\SubjectCategory;
use App\Models\AcademicYear;
use App\Models\AlumniTracerResponse;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Extracurricular;
use App\Models\ExtracurricularAttendance;
use App\Models\ExtracurricularMember;
use App\Models\Graduation;
use App\Models\Guardian;
use App\Models\LearningObjective;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Meeting;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\TeachingModule;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class AcademicAndUsersDemoSeeder extends Seeder
{
    private const DEFAULT_PASSWORD = 'password-uji-lokal';

    public function run(): void
    {
        $mi = Unit::query()->where('code', 'MI')->firstOrFail();
        $ra = Unit::query()->where('code', 'RA')->firstOrFail();
        $tpq = Unit::query()->where('code', 'TPQ')->firstOrFail();

        $admin = User::query()->where('username', 'admin.uji')->first()
            ?? User::role(RoleEnum::Admin->value)->orderBy('id')->firstOrFail();
        $unitHead = User::query()->where('username', 'kepala.uji')->first() ?? $admin;

        // 1. Tahun ajaran tambahan (riwayat)
        AcademicYear::query()->firstOrCreate(
            ['name' => '2025/2026', 'semester' => Semester::Genap],
            [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-06-20',
                'is_active' => false,
            ],
        );

        $activeYear = AcademicYear::query()->where('is_active', true)->firstOrFail();

        // 2. Tambahan Guru & Staf realistis
        $teachers = $this->seedStaff($mi, $ra, $tpq);

        // 3. Wali murid tambahan & hubungan keluarga (saudara kandung)
        $this->seedFamiliesAndGuardians($mi, $ra, $activeYear);

        // 4. Undangan rapat tambahan
        $this->seedMeetings($mi, $ra, $admin);

        // 5. Mata pelajaran lengkap per unit
        $subjectsByUnit = $this->seedSubjects($mi, $ra, $tpq);

        // 6. Penugasan guru (TeachingAssignment)
        $this->seedTeachingAssignments($mi, $ra, $tpq, $activeYear, $teachers, $subjectsByUnit);

        // 7. Tujuan Pembelajaran (TP)
        $this->seedLearningObjectives($subjectsByUnit);

        // 8. Jadwal Pelajaran mingguan
        $this->seedLessonSchedules($mi, $ra, $tpq, $activeYear, $teachers, $subjectsByUnit);

        // 9. Ekstrakurikuler: anggota & kehadiran
        $this->seedExtracurricularMembers($mi, $activeYear);

        // 10. Kelulusan & Alumni Tracer
        $this->seedGraduationsAndAlumni($mi, $activeYear, $admin);

        // 11. Supervisi Modul Ajar
        $this->seedTeachingModules($mi, $activeYear, $teachers, $unitHead);

        // 12. Peminjaman Ruangan
        $this->seedRoomBookings($mi, $teachers);
    }

    /**
     * @return array<int, User>
     */
    private function seedStaff(Unit $mi, Unit $ra, Unit $tpq): array
    {
        $staffData = [
            ['guru.matematika', 'Ahmad Fauzi', '081340001001', RoleEnum::Teacher, $mi, 'S.Pd', StaffAssignmentType::Teacher, EmploymentStatus::Gty, 2_200_000, 'L', 'Guru Matematika'],
            ['guru.arab', 'Siti Rahmawati', '081340001002', RoleEnum::Teacher, $mi, 'S.Pd.I', StaffAssignmentType::Teacher, EmploymentStatus::Gty, 2_100_000, 'P', 'Guru Bahasa Arab & Fiqih'],
            ['guru.tahfidz', 'Muhammad Ridwan', '081340001003', RoleEnum::Teacher, $tpq, 'Al-Hafizh', StaffAssignmentType::Musyrif, EmploymentStatus::Gty, 2_300_000, 'L', 'Pembina Tahfidz & Asrama'],
            ['guru.ra', 'Nurul Hidayah', '081340001004', RoleEnum::Teacher, $ra, 'S.Pd.AUD', StaffAssignmentType::Teacher, EmploymentStatus::Gtt, 1_800_000, 'P', 'Wali Kelas RA'],
            ['guru.ipa', 'Dedi Kurniawan', '081340001005', RoleEnum::Teacher, $mi, 'S.Si', StaffAssignmentType::Teacher, EmploymentStatus::Gty, 2_150_000, 'L', 'Guru IPA & PJOK'],
            ['staf.tu', 'Rina Marlina', '081340001006', RoleEnum::Treasurer, $mi, 'A.Md', StaffAssignmentType::Staff, EmploymentStatus::Pty, 1_900_000, 'P', 'Staf Tata Usaha'],
        ];

        $teachers = [];
        $mainTeacher = User::query()->where('username', 'guru.uji')->first();
        if ($mainTeacher !== null) {
            $teachers[] = $mainTeacher;
        }

        foreach ($staffData as $idx => [$username, $name, $phone, $role, $unit, $suffix, $assignType, $empStatus, $salary, $gender, $position]) {
            $user = User::query()->firstOrCreate(
                ['username' => $username],
                [
                    'name' => $name,
                    'phone' => $phone,
                    'password' => self::DEFAULT_PASSWORD,
                    'is_active' => true,
                ],
            );

            if (! $user->hasRole($role->value)) {
                $user->assignRole($role->value);
            }

            StaffProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'unit_id' => $unit->id,
                    'title_suffix' => $suffix,
                    'nik' => '740101199'.str_pad((string) ($idx + 10), 7, '0', STR_PAD_LEFT),
                    'gender' => $gender,
                    'birth_place' => 'Kolaka',
                    'birth_date' => '1992-0'.(($idx % 8) + 1).'-15',
                    'address' => 'Jl. Ahmad Yani No. '.($idx + 12).', Kolaka',
                    'position' => $position,
                    'assignment_type' => $assignType,
                    'employment_status' => $empStatus,
                    'base_salary' => $salary,
                    'allowance' => 350_000,
                    'hourly_rate' => $assignType === StaffAssignmentType::Teacher ? 35_000 : 0,
                ],
            );

            if ($role === RoleEnum::Teacher) {
                $teachers[] = $user;
            }
        }

        return $teachers;
    }

    private function seedFamiliesAndGuardians(Unit $mi, Unit $ra, AcademicYear $activeYear): void
    {
        $miClass1A = Classroom::query()->where('unit_id', $mi->id)->where('academic_year_id', $activeYear->id)->first();
        $raClass = Classroom::query()->where('unit_id', $ra->id)->where('academic_year_id', $activeYear->id)->first();

        if ($miClass1A === null || $raClass === null) {
            return;
        }

        $families = [
            [
                'kk' => '7401011005010001',
                'phone' => '081355000101',
                'guardian_name' => 'H. Abdul Malik',
                'mother_name' => 'Hj. Aminah',
                'children' => [
                    ['nis' => '2601901', 'name' => 'Farhan Malik', 'gender' => Gender::Male, 'unit' => $mi, 'classroom' => $miClass1A, 'birth' => '2019-03-14'],
                    ['nis' => '2602901', 'name' => 'Aisyah Malik', 'gender' => Gender::Female, 'unit' => $ra, 'classroom' => $raClass, 'birth' => '2021-07-22'],
                ],
            ],
            [
                'kk' => '7401011005010002',
                'phone' => '081355000102',
                'guardian_name' => 'Irwan Syahputra',
                'mother_name' => 'Dewi Sartika',
                'children' => [
                    ['nis' => '2601902', 'name' => 'Zaki Syahputra', 'gender' => Gender::Male, 'unit' => $mi, 'classroom' => $miClass1A, 'birth' => '2019-08-09'],
                    ['nis' => '2602902', 'name' => 'Nayla Syahputra', 'gender' => Gender::Female, 'unit' => $ra, 'classroom' => $raClass, 'birth' => '2021-11-04'],
                ],
            ],
            [
                'kk' => '7401011005010003',
                'phone' => '081355000103',
                'guardian_name' => 'Rahmat Hidayat',
                'mother_name' => 'Khadijah',
                'children' => [
                    ['nis' => '2601903', 'name' => 'Hafizh Hidayat', 'gender' => Gender::Male, 'unit' => $mi, 'classroom' => $miClass1A, 'birth' => '2019-01-19'],
                ],
            ],
        ];

        foreach ($families as $fam) {
            $user = User::query()->firstOrCreate(
                ['username' => $fam['phone']],
                [
                    'name' => $fam['guardian_name'],
                    'phone' => $fam['phone'],
                    'password' => self::DEFAULT_PASSWORD,
                    'is_active' => true,
                ],
            );

            if (! $user->hasRole(RoleEnum::Guardian->value)) {
                $user->assignRole(RoleEnum::Guardian->value);
            }

            $guardian = Guardian::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'name' => $fam['guardian_name'],
                    'phone' => $fam['phone'],
                    'relation' => GuardianRelation::Father,
                    'family_card_number' => $fam['kk'],
                    'address' => 'Jl. Pemuda No. 45, Kolaka',
                ],
            );

            foreach ($fam['children'] as $idx => $child) {
                $student = Student::query()->firstOrCreate(
                    ['nis' => $child['nis']],
                    [
                        'unit_id' => $child['unit']->id,
                        'name' => $child['name'],
                        'nickname' => explode(' ', $child['name'])[0],
                        'gender' => $child['gender'],
                        'birth_place' => 'Kolaka',
                        'birth_date' => $child['birth'],
                        'status' => StudentStatus::Active,
                        'family_card_number' => $fam['kk'],
                        'religion' => 'Islam',
                        'father_name' => $fam['guardian_name'],
                        'father_occupation' => 'Wiraswasta',
                        'mother_name' => $fam['mother_name'],
                        'mother_occupation' => 'Ibu Rumah Tangga',
                        'address' => 'Jl. Pemuda No. 45, Kolaka',
                    ],
                );

                Enrollment::query()->firstOrCreate(
                    ['student_id' => $student->id, 'academic_year_id' => $activeYear->id],
                    ['classroom_id' => $child['classroom']->id],
                );

                if (! $guardian->students()->where('students.id', $student->id)->exists()) {
                    $guardian->students()->attach($student->id, [
                        'relation' => GuardianRelation::Father->value,
                        'is_primary' => $idx === 0,
                    ]);
                }
            }
        }
    }

    private function seedMeetings(Unit $mi, Unit $ra, User $admin): void
    {
        $today = CarbonImmutable::now('Asia/Makassar');
        $rows = [
            ['Rapat Koordinasi Persiapan Ujian Akhir Semester', $today->addDays(3), MeetingAudience::Teachers, $mi->id, null],
            ['Evaluasi Program Tahfidz & Mutabaah', $today->subDays(5), MeetingAudience::AllStaff, null, "1. Target hafalan Juz 30 tercapai 85%.\n2. Verifikasi mutabaah dilakukan setiap Senin."],
            ['Persiapan Parenting & Penerimaan Rapor RA', $today->addDays(9), MeetingAudience::Homeroom, $ra->id, null],
        ];

        foreach ($rows as [$title, $date, $audience, $unitId, $minutes]) {
            Meeting::query()->firstOrCreate(
                ['title' => $title],
                [
                    'held_on' => $date->toDateString(),
                    'audience' => $audience,
                    'unit_id' => $unitId,
                    'minutes' => $minutes,
                    'created_by' => $admin->id,
                ],
            );
        }
    }

    /**
     * @return array<int, array<int, Subject>>
     */
    private function seedSubjects(Unit $mi, Unit $ra, Unit $tpq): array
    {
        $catalog = [
            $mi->id => [
                ['MTK', 'Matematika', SubjectCategory::National],
                ['BIN', 'Bahasa Indonesia', SubjectCategory::National],
                ['IPA', 'Ilmu Pengetahuan Alam', SubjectCategory::National],
                ['IPS', 'Ilmu Pengetahuan Sosial', SubjectCategory::National],
                ['BIG', 'Bahasa Inggris', SubjectCategory::National],
                ['PJOK', 'Pendidikan Jasmani', SubjectCategory::National],
                ['BAR', 'Bahasa Arab', SubjectCategory::Local],
                ['FQH', 'Fiqih', SubjectCategory::Local],
                ['QHD', "Al-Qur'an Hadits", SubjectCategory::Local],
                ['AKD', 'Akidah Akhlak', SubjectCategory::Local],
            ],
            $ra->id => [
                ['RA-AG', 'Nilai Agama & Moral', SubjectCategory::Local],
                ['RA-BH', 'Bahasa & Literasi Awal', SubjectCategory::National],
                ['RA-MT', 'Kognitif & Berhitung', SubjectCategory::National],
            ],
            $tpq->id => [
                ['TPQ-IQ', 'Iqro & Makharijul Huruf', SubjectCategory::Local],
                ['TPQ-TH', 'Tahfidz Juz Amma', SubjectCategory::Local],
                ['TPQ-AD', 'Adab & Doa Harian', SubjectCategory::Local],
            ],
        ];

        $result = [];
        foreach ($catalog as $unitId => $items) {
            $result[$unitId] = [];
            foreach ($items as [$code, $name, $cat]) {
                $result[$unitId][] = Subject::query()->firstOrCreate(
                    ['unit_id' => $unitId, 'code' => $code],
                    [
                        'name' => $name,
                        'category' => $cat,
                        'is_active' => true,
                    ],
                );
            }
        }

        return $result;
    }

    /**
     * @param  array<int, User>  $teachers
     * @param  array<int, array<int, Subject>>  $subjectsByUnit
     */
    private function seedTeachingAssignments(Unit $mi, Unit $ra, Unit $tpq, AcademicYear $year, array $teachers, array $subjectsByUnit): void
    {
        if ($teachers === []) {
            return;
        }

        foreach ([$mi, $ra, $tpq] as $unit) {
            $classrooms = Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $year->id)->get();
            $subjects = $subjectsByUnit[$unit->id] ?? [];

            foreach ($classrooms as $cIdx => $classroom) {
                foreach ($subjects as $sIdx => $subject) {
                    $teacher = $teachers[($cIdx + $sIdx) % count($teachers)];
                    TeachingAssignment::query()->firstOrCreate([
                        'user_id' => $teacher->id,
                        'subject_id' => $subject->id,
                        'classroom_id' => $classroom->id,
                        'academic_year_id' => $year->id,
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, Subject>>  $subjectsByUnit
     */
    private function seedLearningObjectives(array $subjectsByUnit): void
    {
        $miUnit = Unit::query()->where('code', 'MI')->first();
        if ($miUnit === null || empty($subjectsByUnit[$miUnit->id])) {
            return;
        }

        $samples = [
            'MTK' => [
                ['1', 'TP-MTK-1.1', 'Membilang dan mengurutkan bilangan cacah sampai 100 dengan tepat.'],
                ['1', 'TP-MTK-1.2', 'Melakukan penjumlahan dan pengurangan bilangan dua angka dalam soal cerita.'],
                ['2', 'TP-MTK-2.1', 'Memahami konsep perkalian sebagai penjumlahan berulang.'],
            ],
            'BIN' => [
                ['1', 'TP-BIN-1.1', 'Membaca nyaring kata dan kalimat sederhana dengan lafal dan intonasi benar.'],
                ['1', 'TP-BIN-1.2', 'Menulis kalimat pendek dengan huruf kapital dan tanda baca titik yang tepat.'],
            ],
            'FQH' => [
                ['1', 'TP-FQH-1.1', 'Mempraktikkan tata cara bersuci (wudhu dan tayamum) secara tertib.'],
                ['1', 'TP-FQH-1.2', 'Menghafal rukun dan syarat sah sholat fardhu lima waktu.'],
            ],
            'BAR' => [
                ['1', 'TP-BAR-1.1', 'Mengenal dan melafalkan kosakata bahasa Arab tentang perkenalan dan alat sekolah.'],
            ],
        ];

        foreach ($subjectsByUnit[$miUnit->id] as $subject) {
            foreach ($samples[$subject->code] ?? [] as [$grade, $code, $desc]) {
                LearningObjective::query()->firstOrCreate(
                    ['subject_id' => $subject->id, 'grade' => $grade, 'code' => $code],
                    ['description' => $desc],
                );
            }
        }
    }

    /**
     * @param  array<int, User>  $teachers
     * @param  array<int, array<int, Subject>>  $subjectsByUnit
     */
    private function seedLessonSchedules(Unit $mi, Unit $ra, Unit $tpq, AcademicYear $year, array $teachers, array $subjectsByUnit): void
    {
        if ($teachers === []) {
            return;
        }

        foreach ([$mi, $ra, $tpq] as $unit) {
            $periods = LessonPeriod::query()
                ->where('unit_id', $unit->id)
                ->where('is_break', false)
                ->orderBy('sort_order')
                ->limit(4)
                ->get();
            $rooms = Room::query()->whereHas('building', fn ($q) => $q->where('unit_id', $unit->id))->get();
            $classrooms = Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $year->id)->limit(3)->get();
            $subjects = $subjectsByUnit[$unit->id] ?? [];

            if ($periods->isEmpty() || $subjects === []) {
                continue;
            }

            foreach ($classrooms as $cIdx => $classroom) {
                for ($weekday = 1; $weekday <= 5; $weekday++) {
                    foreach ($periods as $pIdx => $period) {
                        $subject = $subjects[($weekday + $pIdx + $cIdx) % count($subjects)];
                        // Offset teacher by classroom index so parallel classrooms don't collide on same teacher
                        $teacher = $teachers[($cIdx + $pIdx) % count($teachers)];

                        $alreadyTeacherBusy = LessonSchedule::query()
                            ->where('teacher_id', $teacher->id)
                            ->where('weekday', $weekday)
                            ->where('lesson_period_id', $period->id)
                            ->exists();

                        if ($alreadyTeacherBusy) {
                            $teacher = $teachers[($cIdx + $pIdx + 1) % count($teachers)];
                        }

                        $existsSlot = LessonSchedule::query()
                            ->where('classroom_id', $classroom->id)
                            ->where('weekday', $weekday)
                            ->where('lesson_period_id', $period->id)
                            ->exists();

                        if ($existsSlot) {
                            continue;
                        }

                        LessonSchedule::query()->create([
                            'classroom_id' => $classroom->id,
                            'weekday' => $weekday,
                            'lesson_period_id' => $period->id,
                            'subject_id' => $subject->id,
                            'teacher_id' => $teacher->id,
                            'room_id' => $rooms->isNotEmpty() ? $rooms[$cIdx % $rooms->count()]->id : null,
                        ]);
                    }
                }
            }
        }
    }

    private function seedExtracurricularMembers(Unit $mi, AcademicYear $year): void
    {
        $ekskuls = Extracurricular::query()->where('unit_id', $mi->id)->get();
        $students = Student::query()->where('unit_id', $mi->id)->where('status', StudentStatus::Active)->limit(12)->get();

        if ($ekskuls->isEmpty() || $students->isEmpty()) {
            return;
        }

        $grades = ['A', 'A', 'B', 'A', 'B'];
        $today = CarbonImmutable::now('Asia/Makassar');

        foreach ($ekskuls as $eIdx => $ekskul) {
            foreach ($students->slice($eIdx * 3, 5) as $sIdx => $student) {
                $member = ExtracurricularMember::query()->firstOrCreate(
                    [
                        'extracurricular_id' => $ekskul->id,
                        'student_id' => $student->id,
                        'academic_year_id' => $year->id,
                    ],
                    [
                        'grade' => $grades[$sIdx % count($grades)],
                        'notes' => 'Aktif mengikuti latihan mingguan.',
                    ],
                );

                foreach ([14, 7] as $daysAgo) {
                    ExtracurricularAttendance::query()->firstOrCreate(
                        [
                            'extracurricular_member_id' => $member->id,
                            'met_on' => $today->subDays($daysAgo)->toDateString(),
                        ],
                        [
                            'status' => $sIdx === 4 && $daysAgo === 7 ? 'izin' : 'hadir',
                        ],
                    );
                }
            }
        }
    }

    private function seedGraduationsAndAlumni(Unit $mi, AcademicYear $year, User $admin): void
    {
        $alumniStudents = Student::query()->where('status', StudentStatus::Graduated)->get();
        if ($alumniStudents->isEmpty()) {
            $alumni = Student::query()->firstOrCreate(
                ['nis' => '2001001'],
                [
                    'unit_id' => $mi->id,
                    'name' => 'Muhammad Ilham Alumni',
                    'nickname' => 'Ilham',
                    'gender' => Gender::Male,
                    'birth_place' => 'Kolaka',
                    'birth_date' => '2014-04-10',
                    'status' => StudentStatus::Graduated,
                ],
            );
            $alumniStudents = collect([$alumni]);
        }

        foreach ($alumniStudents as $idx => $student) {
            Graduation::query()->firstOrCreate(
                ['student_id' => $student->id, 'academic_year_id' => $year->id],
                [
                    'status' => 'passed',
                    'letter_number' => str_pad((string) ($idx + 10), 3, '0', STR_PAD_LEFT).'/SKL/MI/2026',
                    'decided_by' => $admin->id,
                    'decided_at' => CarbonImmutable::now('Asia/Makassar')->subDays(10),
                ],
            );

            AlumniTracerResponse::query()->firstOrCreate(
                ['student_id' => $student->id],
                [
                    'graduation_year' => 2026,
                    'activity' => AlumniActivity::Study,
                    'institution_name' => $idx % 2 === 0 ? 'MTsN 1 Kolaka' : 'SMPN 1 Kolaka',
                    'income_range' => AlumniIncomeRange::None,
                    'curriculum_relevance' => CurriculumRelevance::Very,
                    'suggestion' => 'Program tahfidz dan pembiasaan ibadah sangat membantu di jenjang berikutnya.',
                    'recorded_by' => $admin->id,
                ],
            );
        }
    }

    /**
     * @param  array<int, User>  $teachers
     */
    private function seedTeachingModules(Unit $mi, AcademicYear $year, array $teachers, User $reviewer): void
    {
        if ($teachers === []) {
            return;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists('teaching-modules/sample-modul-ajar.pdf')) {
            $disk->put('teaching-modules/sample-modul-ajar.pdf', "%PDF-1.4\n%Sample Modul Ajar\n");
        }

        $items = [
            [1, 'Modul Ajar Matematika Kelas 1 - Bilangan Cacah', 'approved', 'Sudah lengkap dengan LKPD dan asesmen formatif.'],
            [2, 'Modul Ajar Bahasa Arab - Perkenalan (Taaruf)', 'pending', null],
            [3, 'Modul Ajar Fiqih - Tata Cara Wudhu', 'revision', 'Mohon tambahkan rubrik penilaian praktik wudhu.'],
        ];

        foreach ($items as $idx => [$week, $title, $status, $notes]) {
            $teacher = $teachers[$idx % count($teachers)];
            TeachingModule::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'academic_year_id' => $year->id, 'title' => $title],
                [
                    'user_id' => $teacher->id,
                    'week_number' => $week,
                    'file_path' => 'teaching-modules/sample-modul-ajar.pdf',
                    'original_name' => 'modul-ajar-pekan-'.$week.'.pdf',
                    'status' => $status,
                    'reviewer_id' => $status !== 'pending' ? $reviewer->id : null,
                    'review_notes' => $notes,
                    'reviewed_at' => $status !== 'pending' ? CarbonImmutable::now('Asia/Makassar')->subDays(2) : null,
                ],
            );
        }
    }

    /**
     * @param  array<int, User>  $teachers
     */
    private function seedRoomBookings(Unit $mi, array $teachers): void
    {
        if ($teachers === []) {
            return;
        }

        $rooms = Room::query()->whereHas('building', fn ($q) => $q->where('unit_id', $mi->id))->limit(3)->get();
        if ($rooms->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Makassar');
        $bookings = [
            [$rooms[0], $today->addDays(1), '08:00', '10:00', 'Praktikum IPA Kelas 4-A'],
            [$rooms[min(1, $rooms->count() - 1)], $today->addDays(2), '13:00', '15:00', 'Rapat Persiapan Lomba KSM'],
            [$rooms[0], $today->addDays(4), '09:00', '11:30', 'Simulasi Ujian CBT Siswa'],
        ];

        foreach ($bookings as $idx => [$room, $date, $start, $end, $purpose]) {
            RoomBooking::query()->firstOrCreate(
                ['room_id' => $room->id, 'used_on' => $date->toDateString(), 'starts_at' => $start],
                [
                    'user_id' => $teachers[$idx % count($teachers)]->id,
                    'ends_at' => $end,
                    'purpose' => $purpose,
                ],
            );
        }
    }
}
