<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Enums\ExamDeviceMode;
use App\Enums\ExamQuestionType;
use App\Enums\ExamResultStatus;
use App\Enums\ExamSessionStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamViolationKind;
use App\Enums\GateScanResult;
use App\Enums\Role as RoleEnum;
use App\Enums\Semester;
use App\Enums\StudentCardKind;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceDay;
use App\Models\BiometricLog;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamEssayScore;
use App\Models\ExamQuestion;
use App\Models\ExamQuestionOption;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\ExamViolation;
use App\Models\GateScan;
use App\Models\GuestBookEntry;
use App\Models\ReportCard;
use App\Models\SchoolHoliday;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePenalty;
use App\Models\StaffLeaveRequest;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\StudentExamPin;
use App\Models\Subject;
use App\Models\SubjectAttendance;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ElearningAndAttendanceDemoSeeder extends Seeder
{
    public function run(): void
    {
        $mi = Unit::query()->where('code', 'MI')->firstOrFail();
        $ra = Unit::query()->where('code', 'RA')->firstOrFail();
        $tpq = Unit::query()->where('code', 'TPQ')->firstOrFail();

        $activeYear = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $admin = User::query()->where('username', 'admin.uji')->first()
            ?? User::role(RoleEnum::Admin->value)->orderBy('id')->firstOrFail();
        $teacher = User::query()->where('username', 'guru.uji')->first()
            ?? User::role(RoleEnum::Teacher->value)->orderBy('id')->firstOrFail();
        $gateOfficer = User::query()->where('username', 'gerbang.uji')->first() ?? $admin;

        $miClassrooms = Classroom::query()->where('unit_id', $mi->id)->where('academic_year_id', $activeYear->id)->get();
        $miStudents = Student::query()
            ->where('unit_id', $mi->id)
            ->where('status', StudentStatus::Active)
            ->orderBy('id')
            ->limit(25)
            ->get();

        // 1. Tugas & PR + Pengumpulan
        $this->seedAssignments($mi, $miClassrooms->first(), $miStudents, $teacher);

        // 2. Ujian CBT, Bank Soal, Sesi, Jawaban, Hasil, Pelanggaran, PIN
        $this->seedCbt($mi, $miClassrooms, $miStudents, $teacher, $admin);

        // 3. E-Rapor
        $this->seedReportCards($miStudents, $activeYear, $teacher);

        // 4. Jam Absensi Unit
        $this->seedUnitAttendanceHours($mi, $ra, $tpq);

        // 5. Kartu RFID & Scan Gerbang & Kehadiran Harian
        $this->seedCardsAndGateScans($miStudents, $gateOfficer);

        // 6. Absensi per Mapel
        $this->seedSubjectAttendances($mi, $miClassrooms->first(), $activeYear, $teacher);

        // 7. Absensi Pegawai, Izin Pegawai, Denda & Potongan, Log Biometrik
        $this->seedStaffAttendance($mi, $admin);

        // 8. Buku Tamu & Kalender Sekolah
        $this->seedGuestBookAndHolidays($mi, $ra, $admin);
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedAssignments(Unit $mi, ?Classroom $classroom, Collection $students, User $teacher): void
    {
        if ($classroom === null || $students->isEmpty()) {
            return;
        }

        $subjects = Subject::query()->where('unit_id', $mi->id)->limit(4)->get();
        if ($subjects->isEmpty()) {
            return;
        }

        $now = CarbonImmutable::now('Asia/Makassar');
        $items = [
            ['Latihan Penjumlahan Bilangan Cacah', 'Kerjakan soal halaman 24-25 di buku tulis lalu foto hasilnya.', $now->addDays(3)],
            ['Menulis Kalimat Sederhana', 'Buatlah 5 kalimat tentang kegiatan di rumah pada pagi hari.', $now->addDays(5)],
            ['Praktik Hafalan Doa Sebelum Belajar', 'Rekam atau catat hasil hafalan bersama orang tua di rumah.', $now->subDays(2)],
            ['Mengenal Nama-Nama Malaikat', 'Tuliskan 10 nama malaikat beserta tugasnya secara rapi.', $now->subDays(6)],
        ];

        foreach ($items as $idx => [$title, $desc, $dueAt]) {
            $subject = $subjects[$idx % $subjects->count()];
            $assignment = Assignment::query()->firstOrCreate(
                ['classroom_id' => $classroom->id, 'subject_id' => $subject->id, 'title' => $title],
                [
                    'teacher_id' => $teacher->id,
                    'description' => $desc,
                    'due_at' => $dueAt,
                ],
            );

            foreach ($students->take(8) as $sIdx => $student) {
                $isGraded = $dueAt->isPast() || $sIdx < 4;
                $isSubmitted = $isGraded || $sIdx < 6;
                if (! $isSubmitted) {
                    continue;
                }

                AssignmentSubmission::query()->firstOrCreate(
                    ['assignment_id' => $assignment->id, 'student_id' => $student->id],
                    [
                        'note' => 'Sudah dikerjakan dengan bimbingan orang tua.',
                        'submitted_at' => $now->subDays(1),
                        'submitted_by' => $teacher->id,
                        'score' => $isGraded ? (80 + (($sIdx * 3) % 19)) : null,
                        'feedback' => $isGraded ? 'Bagus, tulisan rapi dan jawaban tepat.' : null,
                        'graded_at' => $isGraded ? $now : null,
                        'graded_by' => $isGraded ? $teacher->id : null,
                    ],
                );
            }
        }
    }

    /**
     * @param  Collection<int, Classroom>  $classrooms
     * @param  Collection<int, Student>  $students
     */
    private function seedCbt(Unit $mi, Collection $classrooms, Collection $students, User $teacher, User $admin): void
    {
        if ($classrooms->isEmpty() || $students->isEmpty()) {
            return;
        }

        $subjects = Subject::query()->where('unit_id', $mi->id)->get();
        if ($subjects->isEmpty()) {
            return;
        }

        $classroomIds = $classrooms->pluck('id')->values()->all();
        $now = CarbonImmutable::now('Asia/Makassar');

        $mtkId = ($subjects->firstWhere('code', 'MTK') ?? $subjects->firstOrFail())->id;
        $fqhId = ($subjects->firstWhere('code', 'FQH') ?? $subjects->firstOrFail())->id;
        $barId = ($subjects->firstWhere('code', 'BAR') ?? $subjects->firstOrFail())->id;

        // Finished exam with full results & charts
        $finishedExam = Exam::query()->firstOrCreate(
            ['title' => 'Penilaian Tengah Semester (PTS) Matematika'],
            [
                'subject_id' => $mtkId,
                'grade' => '1',
                'classroom_ids' => $classroomIds,
                'opens_at' => $now->subDays(5),
                'closes_at' => $now->subDays(4),
                'duration_minutes' => 60,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'weights' => ['mcq' => 80, 'essay_paper' => 20],
                'access_token' => 'MTK2026',
                'violation_limit' => 3,
                'device_modes' => [ExamDeviceMode::Lab->value, ExamDeviceMode::Tablet->value],
                'show_result_to_guardian' => true,
                'status' => ExamStatus::Finished,
                'locked_at' => $now->subDays(5),
                'created_by' => $teacher->id,
            ],
        );

        // Running exam for monitoring
        $runningExam = Exam::query()->firstOrCreate(
            ['title' => 'Ujian Harian Fiqih Ibadah'],
            [
                'subject_id' => $fqhId,
                'grade' => '1',
                'classroom_ids' => $classroomIds,
                'opens_at' => $now->subHour(),
                'closes_at' => $now->addHours(3),
                'duration_minutes' => 45,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'weights' => ['mcq' => 100],
                'access_token' => 'FQH2026',
                'violation_limit' => 3,
                'device_modes' => [ExamDeviceMode::Lab->value, ExamDeviceMode::Phone->value],
                'show_result_to_guardian' => true,
                'status' => ExamStatus::Running,
                'locked_at' => $now->subHour(),
                'created_by' => $teacher->id,
            ],
        );

        // Scheduled upcoming exam
        Exam::query()->firstOrCreate(
            ['title' => 'Penilaian Akhir Semester Bahasa Arab'],
            [
                'subject_id' => $barId,
                'grade' => '1',
                'classroom_ids' => $classroomIds,
                'opens_at' => $now->addDays(4),
                'closes_at' => $now->addDays(5),
                'duration_minutes' => 60,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'weights' => ['mcq' => 100],
                'access_token' => 'BAR2026',
                'violation_limit' => 3,
                'device_modes' => [ExamDeviceMode::Lab->value],
                'show_result_to_guardian' => false,
                'status' => ExamStatus::Scheduled,
                'created_by' => $teacher->id,
            ],
        );

        // Questions for finishedExam
        if ($finishedExam->questions()->count() === 0) {
            $mcqItems = [
                ['Hasil dari 14 + 18 adalah ...', ['A' => '30', 'B' => '32', 'C' => '34', 'D' => '28'], 'B'],
                ['Bilangan yang terletak di antara 45 dan 47 adalah ...', ['A' => '44', 'B' => '45', 'C' => '46', 'D' => '48'], 'C'],
                ['Ibu membeli 25 jeruk lalu diberikan ke nenek 9 buah. Sisa jeruk ibu adalah ...', ['A' => '14', 'B' => '15', 'C' => '16', 'D' => '17'], 'C'],
                ['Angka 7 pada bilangan 74 menempati nilai tempat ...', ['A' => 'Satuan', 'B' => 'Puluhan', 'C' => 'Ratusan', 'D' => 'Ribuan'], 'B'],
            ];

            foreach ($mcqItems as $qIdx => [$body, $options, $correct]) {
                $q = ExamQuestion::query()->create([
                    'exam_id' => $finishedExam->id,
                    'type' => ExamQuestionType::Mcq,
                    'body' => $body,
                    'is_rtl' => false,
                    'sort_order' => $qIdx + 1,
                    'answer_key' => ['label' => $correct],
                ]);

                $optOrder = 1;
                foreach ($options as $label => $text) {
                    ExamQuestionOption::query()->create([
                        'exam_question_id' => $q->id,
                        'label' => $label,
                        'body' => $text,
                        'sort_order' => $optOrder++,
                    ]);
                }
            }

            $essayQ = ExamQuestion::query()->create([
                'exam_id' => $finishedExam->id,
                'type' => ExamQuestionType::EssayPaper,
                'body' => 'Tuliskan langkah penyelesaian: Ahmad memiliki 18 kelereng, lalu mendapat 15 kelereng lagi dari kakaknya. Berapa total kelereng Ahmad sekarang?',
                'is_rtl' => false,
                'sort_order' => 5,
                'answer_key' => null,
            ]);

            $questions = $finishedExam->questions()->orderBy('sort_order')->get();
            foreach ($students->take(15) as $sIdx => $student) {
                $session = ExamSession::query()->firstOrCreate(
                    ['exam_id' => $finishedExam->id, 'student_id' => $student->id],
                    [
                        'started_at' => $now->subDays(5)->addMinutes(5),
                        'deadline_at' => $now->subDays(5)->addMinutes(65),
                        'extra_minutes' => 0,
                        'status' => ExamSessionStatus::Submitted,
                        'device_type' => 'lab',
                        'device_token' => hash('sha256', 'demo-device-'.$finishedExam->id.'-'.$student->id),
                        'shuffle_seed' => 1000 + $sIdx,
                        'last_seen_at' => $now->subDays(5)->addMinutes(45),
                    ],
                );

                $autoPoints = 0;
                foreach ($questions as $q) {
                    if ($q->type === ExamQuestionType::Mcq) {
                        $chosen = ($sIdx + $q->sort_order) % 5 === 0 ? 'A' : ($q->answer_key['label'] ?? 'B');
                        if ($chosen === ($q->answer_key['label'] ?? '')) {
                            $autoPoints += 20;
                        }
                        ExamAnswer::query()->firstOrCreate(
                            ['exam_session_id' => $session->id, 'exam_question_id' => $q->id],
                            [
                                'answer' => ['label' => $chosen],
                                'is_flagged' => false,
                                'client_ts' => $now->subDays(5)->addMinutes(20),
                                'received_at' => $now->subDays(5)->addMinutes(20),
                            ],
                        );
                    }
                }

                $essayScore = 15 + ($sIdx % 6);
                ExamEssayScore::query()->firstOrCreate(
                    ['exam_session_id' => $session->id, 'exam_question_id' => $essayQ->id],
                    ['score' => $essayScore, 'scored_by' => $teacher->id],
                );

                $totalScore = min(100, $autoPoints + $essayScore);
                ExamResult::query()->firstOrCreate(
                    ['exam_session_id' => $session->id],
                    [
                        'auto_points' => $autoPoints,
                        'essay_points' => $essayScore,
                        'max_points' => 100,
                        'score' => $totalScore,
                        'status' => ExamResultStatus::Final,
                        'computed_at' => $now->subDays(4),
                    ],
                );

                if ($sIdx === 2 || $sIdx === 7) {
                    ExamViolation::query()->firstOrCreate(
                        [
                            'exam_session_id' => $session->id,
                            'kind' => ExamViolationKind::TabHidden,
                            'occurred_at' => $now->subDays(5)->addMinutes(18),
                        ],
                        ['counted' => true],
                    );
                }
            }
        }

        // Questions & active sessions for runningExam
        if ($runningExam->questions()->count() === 0) {
            $q1 = ExamQuestion::query()->create([
                'exam_id' => $runningExam->id,
                'type' => ExamQuestionType::Mcq,
                'body' => 'Rukun wudhu yang pertama adalah ...',
                'is_rtl' => false,
                'sort_order' => 1,
                'answer_key' => ['label' => 'A'],
            ]);
            foreach (['A' => 'Niat', 'B' => 'Membasuh telinga', 'C' => 'Berkumur', 'D' => 'Membaca doa selesai wudhu'] as $lbl => $txt) {
                ExamQuestionOption::query()->create(['exam_question_id' => $q1->id, 'label' => $lbl, 'body' => $txt, 'sort_order' => ord($lbl) - 64]);
            }

            foreach ($students->take(6) as $sIdx => $student) {
                ExamSession::query()->firstOrCreate(
                    ['exam_id' => $runningExam->id, 'student_id' => $student->id],
                    [
                        'started_at' => $now->subMinutes(20),
                        'deadline_at' => $now->addMinutes(25),
                        'extra_minutes' => 0,
                        'status' => $sIdx < 4 ? ExamSessionStatus::InProgress : ExamSessionStatus::Submitted,
                        'device_type' => 'tablet',
                        'device_token' => hash('sha256', 'demo-device-'.$runningExam->id.'-'.$student->id),
                        'shuffle_seed' => 2000 + $sIdx,
                        'last_seen_at' => $now->subMinutes(1),
                    ],
                );
            }
        }

        // Student Exam PINs
        foreach ($students->take(20) as $student) {
            StudentExamPin::query()->firstOrCreate(
                ['student_id' => $student->id],
                [
                    'pin_hash' => Hash::make('123456'),
                    'reset_by' => $admin->id,
                    'reset_at' => $now->subDays(3),
                ],
            );
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedReportCards(Collection $students, AcademicYear $year, User $teacher): void
    {
        $disk = Storage::disk('local');
        if (! $disk->exists('report-cards/sample-erapor.pdf')) {
            $disk->put('report-cards/sample-erapor.pdf', "%PDF-1.4\n%Sample E-Rapor\n");
        }

        foreach ($students->take(10) as $idx => $student) {
            ReportCard::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'academic_year_id' => $year->id,
                    'semester' => Semester::Ganjil->value,
                ],
                [
                    'file_path' => 'report-cards/sample-erapor.pdf',
                    'published_at' => $idx < 7 ? CarbonImmutable::now('Asia/Makassar')->subDays(1) : null,
                    'uploaded_by' => $teacher->id,
                ],
            );
        }
    }

    private function seedUnitAttendanceHours(Unit $mi, Unit $ra, Unit $tpq): void
    {
        $schedules = [
            [$mi, '06:30', '07:15', '08:30', '13:30'],
            [$ra, '07:00', '08:00', '09:00', '11:30'],
            [$tpq, '15:00', '15:45', '16:30', '17:30'],
        ];

        foreach ($schedules as [$unit, $open, $late, $absent, $out]) {
            $current = $unit->attendance_settings;
            $unit->update([
                'attendance_settings' => array_merge($current, [
                    'check_in_opens_at' => $open,
                    'late_after' => $late,
                    'absent_after' => $absent,
                    'check_out_opens_at' => $out,
                ]),
            ]);
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedCardsAndGateScans(Collection $students, User $gateOfficer): void
    {
        $now = CarbonImmutable::now('Asia/Makassar');

        foreach ($students as $idx => $student) {
            $rfidHex = 'RF'.str_pad((string) ($student->id + 10000), 8, '0', STR_PAD_LEFT);
            StudentCard::query()->firstOrCreate(
                ['student_id' => $student->id, 'kind' => StudentCardKind::Rfid->value, 'revoked_at' => null],
                [
                    'token_hash' => hash('sha256', $rfidHex),
                    'issued_at' => $now->subDays(30),
                    'issued_by' => $gateOfficer->id,
                ],
            );

            // Seed gate scans & attendance days for past 5 school days
            for ($d = 0; $d < 5; $d++) {
                $day = $now->subDays($d);
                if ($day->isSunday()) {
                    continue;
                }

                $isLate = ($idx + $d) % 6 === 0;
                $scanTime = $day->setTime($isLate ? 7 : 6, $isLate ? 28 : 52);

                if (! GateScan::query()->where('student_id', $student->id)->where('school_date', $day->toDateString())->exists()) {
                    GateScan::query()->create([
                        'student_id' => $student->id,
                        'scanned_at' => $scanTime,
                        'school_date' => $day->toDateString(),
                        'direction' => 'in',
                        'result' => $isLate ? GateScanResult::Late : GateScanResult::OnTime,
                        'device_label' => 'Gerbang Utama MI',
                        'scanned_by' => $gateOfficer->id,
                        'created_at' => $scanTime,
                    ]);
                }

                AttendanceDay::query()->firstOrCreate(
                    ['student_id' => $student->id, 'school_date' => $day->toDateString()],
                    [
                        'status' => $isLate ? AttendanceStatus::Late : AttendanceStatus::Present,
                        'checked_in_at' => $scanTime,
                        'checked_out_at' => $d > 0 ? $day->setTime(13, 40) : null,
                        'decided_by' => AttendanceDecider::Scan,
                    ],
                );
            }
        }
    }

    private function seedSubjectAttendances(Unit $mi, ?Classroom $classroom, AcademicYear $year, User $teacher): void
    {
        if ($classroom === null) {
            return;
        }

        $subjects = Subject::query()->where('unit_id', $mi->id)->limit(3)->get();
        $studentIds = Enrollment::query()
            ->where('classroom_id', $classroom->id)
            ->where('academic_year_id', $year->id)
            ->limit(10)
            ->pluck('student_id');

        $today = CarbonImmutable::now('Asia/Makassar');
        $statuses = ['present', 'present', 'present', 'present', 'late', 'sick', 'excused'];

        foreach ($subjects as $sIdx => $subject) {
            foreach ($studentIds as $stIdx => $studentId) {
                SubjectAttendance::query()->firstOrCreate(
                    [
                        'classroom_id' => $classroom->id,
                        'subject_id' => $subject->id,
                        'student_id' => $studentId,
                        'attendance_date' => $today->subDays($sIdx)->toDateString(),
                    ],
                    [
                        'status' => $statuses[($stIdx + $sIdx) % count($statuses)],
                        'notes' => null,
                        'recorded_by' => $teacher->id,
                    ],
                );
            }
        }
    }

    private function seedStaffAttendance(Unit $mi, User $admin): void
    {
        $penalties = [
            ['Terlambat > 15 Menit', 'late', 15, 15_000, 'Potongan keterlambatan masuk pagi'],
            ['Tidak Hadir Tanpa Keterangan (Alpa)', 'absent', 0, 50_000, 'Potongan ketidakhadiran tanpa izin'],
            ['Izin Pribadi Melebihi Kuota', 'leave', 0, 25_000, 'Potongan izin di luar ketentuan'],
        ];

        foreach ($penalties as [$name, $kind, $minMinutes, $amount, $notes]) {
            StaffAttendancePenalty::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'name' => $name],
                [
                    'kind' => $kind,
                    'min_minutes' => $minMinutes,
                    'amount' => $amount,
                    'is_active' => true,
                    'notes' => $notes,
                ],
            );
        }

        $staffUsers = User::query()
            ->whereIn('id', StaffProfile::query()->pluck('user_id'))
            ->get();

        $today = CarbonImmutable::now('Asia/Makassar');

        foreach ($staffUsers as $uIdx => $staff) {
            for ($d = 0; $d < 10; $d++) {
                $day = $today->subDays($d);
                if ($day->isSunday()) {
                    continue;
                }

                $isLate = ($uIdx + $d) % 7 === 0;
                $checkIn = $day->setTime($isLate ? 7 : 6, $isLate ? 25 : 48);
                $checkOut = $day->setTime(14, 15);

                StaffAttendance::query()->firstOrCreate(
                    ['user_id' => $staff->id, 'work_date' => $day->toDateString()],
                    [
                        'check_in_at' => $checkIn,
                        'check_out_at' => $d > 0 ? $checkOut : null,
                        'status' => $isLate ? 'late' : 'present',
                        'source' => 'fingerprint',
                        'note' => $isLate ? 'Terlambat 10 menit' : null,
                    ],
                );

                if ($d < 3) {
                    BiometricLog::query()->firstOrCreate(
                        [
                            'unit_id' => $mi->id,
                            'device_pin' => '100'.($uIdx + 1),
                            'scanned_at' => $checkIn,
                        ],
                        [
                            'device_name' => 'ZKTeco Gerbang Kantor',
                            'person_name' => $staff->name,
                            'person_type' => 'staff',
                            'user_id' => $staff->id,
                            'direction' => 'in',
                            'verify_mode' => 'fingerprint',
                            'sync_status' => 'synced',
                        ],
                    );
                }
            }
        }

        // Staff leave requests
        if ($staffUsers->count() >= 3) {
            $leaves = [
                [$staffUsers[0], 'sick', $today->addDays(1), $today->addDays(2), 'Kontrol kesehatan rutin di RSUD Kolaka', 'pending'],
                [$staffUsers[1], 'leave', $today->subDays(4), $today->subDays(4), 'Menghadiri acara keluarga di Kendari', 'approved'],
                [$staffUsers[2], 'leave', $today->addDays(7), $today->addDays(8), 'Mengikuti workshop kurikulum daerah', 'pending'],
            ];

            foreach ($leaves as [$user, $type, $start, $end, $reason, $status]) {
                StaffLeaveRequest::query()->firstOrCreate(
                    ['user_id' => $user->id, 'starts_on' => $start->toDateString()],
                    [
                        'type' => $type,
                        'ends_on' => $end->toDateString(),
                        'reason' => $reason,
                        'status' => $status,
                        'decided_by' => $status !== 'pending' ? $admin->id : null,
                        'decided_at' => $status !== 'pending' ? $today->subDays(5) : null,
                    ],
                );
            }
        }
    }

    private function seedGuestBookAndHolidays(Unit $mi, Unit $ra, User $admin): void
    {
        $today = CarbonImmutable::now('Asia/Makassar');
        $guests = [
            [$mi->id, $today->toDateString(), 'Drs. H. Kamaruddin', 'Kemenag Kab. Kolaka', '08114022334', 'Monitoring pelaksanaan kurikulum madrasah', 'Kepala Madrasah', '09:15', '11:00'],
            [$mi->id, $today->toDateString(), 'Ibu Rahmawati', 'Orang Tua Siswa', '085241112233', 'Konsultasi administrasi & seragam siswa baru', 'Staf Tata Usaha', '10:05', null],
            [$ra->id, $today->subDays(1)->toDateString(), 'Andi Pratama', 'Penerbit Erlangga', '081244556677', 'Penawaran buku paket pembelajaran semester genap', 'Waka Kurikulum', '13:30', '14:20'],
        ];

        foreach ($guests as [$unitId, $date, $name, $inst, $phone, $purpose, $meet, $arrived, $left]) {
            GuestBookEntry::query()->firstOrCreate(
                ['unit_id' => $unitId, 'visit_date' => $date, 'visitor_name' => $name],
                [
                    'institution' => $inst,
                    'phone' => $phone,
                    'purpose' => $purpose,
                    'meet_with' => $meet,
                    'arrived_at' => $arrived,
                    'left_at' => $left,
                    'recorded_by' => $admin->id,
                ],
            );
        }

        $holidays = [
            ['2026-08-17', 'Hari Kemerdekaan RI ke-81'],
            ['2026-08-25', 'Maulid Nabi Muhammad SAW'],
            ['2026-12-25', 'Libur Akhir Semester Ganjil'],
            ['2027-01-01', 'Tahun Baru Masehi 2027'],
        ];

        foreach ($holidays as [$date, $title]) {
            SchoolHoliday::query()->firstOrCreate(
                ['unit_id' => null, 'holiday_date' => $date],
                [
                    'title' => $title,
                    'is_day_off' => true,
                    'created_by' => $admin->id,
                ],
            );
        }
    }
}
