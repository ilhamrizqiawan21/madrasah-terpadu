<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Enums\ExamDeviceMode;
use App\Enums\ExamQuestionType;
use App\Enums\ExamResultStatus;
use App\Enums\ExamSessionStatus;
use App\Enums\ExamStatus;
use App\Enums\MemorizationKind;
use App\Enums\Semester;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceDay;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamQuestion;
use App\Models\ExamQuestionOption;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\Extracurricular;
use App\Models\HabitItem;
use App\Models\HabitLog;
use App\Models\HelpdeskTicket;
use App\Models\LeaveRequest;
use App\Models\LessonSchedule;
use App\Models\MemorizationMaterial;
use App\Models\MemorizationRecord;
use App\Models\PibMaterial;
use App\Models\PibScore;
use App\Models\PromotionRound;
use App\Models\ReportCard;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\RubricVersion;
use App\Models\StaffLeaveRequest;
use App\Models\Student;
use App\Models\StudentExamPin;
use App\Models\SubjectAttendance;
use App\Models\TeachingAssignment;
use App\Models\TeachingModule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Data demo yang DIMILIKI satu akun guru, agar setiap menu guru berisi saat dicek:
 * jadwal mengajar, modul ajar, pinjam ruangan, tugas, ujian (bank soal/pantau/hasil),
 * PIN, e-rapor, izin siswa & pegawai, absensi per mapel, hafalan, PIB, mutabaah, pengaduan.
 *
 * Bekerja di atas data demo yang sudah ada (rombel, siswa, mapel, jadwal).
 * Guru: env DEMO_TEACHER (bawaan `pratinjau.guru`), rombel = rombel perwaliannya.
 * Idempoten; menolak jalan di produksi.
 */
class TeacherMenusDemoSeeder extends Seeder
{
    private const string TAG = '[Demo Guru]';

    /** Kunci pencarian kolom date: SQLite menyimpannya `Y-m-d H:i:s`, MariaDB tetap cocok dengan format ini. */
    private const string DATE_KEY = 'Y-m-d 00:00:00';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('TeacherMenusDemoSeeder dilarang berjalan di produksi.');
        }

        $username = (string) config('sekolah.demo.teacher');
        $teacher = User::query()->where('username', $username)->first()
            ?? throw new RuntimeException("Akun guru {$username} tidak ditemukan.");
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $classroom = Classroom::query()
            ->where('homeroom_teacher_id', $teacher->id)
            ->where('academic_year_id', $year->id)
            ->first() ?? throw new RuntimeException("{$username} belum menjadi wali kelas di tahun ajaran aktif.");

        $students = Student::query()
            ->whereIn('id', Enrollment::query()->where('classroom_id', $classroom->id)->where('academic_year_id', $year->id)->select('student_id'))
            ->orderBy('name')
            ->get();
        if ($students->isEmpty()) {
            throw new RuntimeException("Rombel {$classroom->name} belum punya siswa.");
        }

        $now = CarbonImmutable::now('Asia/Makassar');
        $subjectIds = $this->assignTeaching($teacher, $classroom, $year);

        $this->seedTeachingModules($teacher, $classroom, $year, $now);
        $this->seedRoomBookings($teacher, $classroom, $now);
        $this->seedAssignments($teacher, $classroom, $subjectIds, $students, $now);
        $this->seedExams($teacher, $classroom, $subjectIds, $students, $now);
        $this->seedReportCards($teacher, $year, $students, $now);
        $this->seedLeaves($teacher, $students, $now);
        $this->seedSubjectAttendance($teacher, $classroom, $subjectIds, $students, $now);
        $this->seedMemorization($teacher, $classroom, $students, $year, $now);
        $this->seedHabits($teacher, $students, $now);
        $this->seedLateArrivals($students, $now);

        // U-15: periode keputusan kenaikan kelas dibuka agar wali kelas bisa mencoba.
        PromotionRound::query()->firstOrCreate(
            ['academic_year_id' => $year->id],
            ['opened_by' => User::role('admin')->orderBy('id')->value('id') ?? $teacher->id, 'opened_at' => $now],
        );

        // Pembina satu ekskul (menu Anggota & Nilai Ekskul hanya untuk pembina).
        Extracurricular::query()
            ->where('unit_id', $classroom->unit_id)
            ->where('name', 'Tahfidz')
            ->update(['coach_type' => 'internal', 'coach_user_id' => $teacher->id, 'coach_name' => null]);

        HelpdeskTicket::query()->firstOrCreate(
            ['ticket_code' => 'HD-DEMO-GURU-1'],
            [
                'unit_id' => $classroom->unit_id,
                'reporter_user_id' => $teacher->id,
                'category' => 'Fasilitas',
                'priority' => 'medium',
                'subject' => "Proyektor kelas {$classroom->name} berkedip",
                'description' => 'Gambar proyektor sering berkedip saat dipakai lebih dari 20 menit. Mohon dicek kabel HDMI-nya.',
                'status' => 'open',
            ],
        );
    }

    /**
     * Guru mengampu 3 mapel di rombel perwaliannya (mapel dengan jam terbanyak di jadwal).
     *
     * @return list<int>
     */
    private function assignTeaching(User $teacher, Classroom $classroom, AcademicYear $year): array
    {
        $subjectIds = LessonSchedule::query()
            ->where('classroom_id', $classroom->id)
            ->selectRaw('subject_id, count(*) as slots')
            ->groupBy('subject_id')
            ->orderByDesc('slots')
            ->orderBy('subject_id')
            ->limit(3)
            ->pluck('subject_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        if ($subjectIds === []) {
            throw new RuntimeException("Rombel {$classroom->name} belum punya jadwal pelajaran.");
        }

        foreach ($subjectIds as $subjectId) {
            TeachingAssignment::query()->updateOrCreate(
                ['classroom_id' => $classroom->id, 'subject_id' => $subjectId, 'academic_year_id' => $year->id],
                ['user_id' => $teacher->id],
            );
        }
        LessonSchedule::query()
            ->where('classroom_id', $classroom->id)
            ->whereIn('subject_id', $subjectIds)
            ->update(['teacher_id' => $teacher->id]);

        return array_values($subjectIds);
    }

    private function seedTeachingModules(User $teacher, Classroom $classroom, AcademicYear $year, CarbonImmutable $now): void
    {
        $path = 'teaching-modules/demo-modul-ajar.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%Modul ajar demo\n");
        $reviewer = User::role('admin')->orderBy('id')->first();

        $items = [
            [1, 'Modul Ajar Bahasa Arab: Perkenalan Diri', 'approved', 'Langkah kegiatan runtut, asesmen sudah sesuai TP.'],
            [2, 'Modul Ajar Fiqih: Tata Cara Wudhu', 'revision', 'Tambahkan asesmen praktik dan rubrik penilaiannya.'],
            [3, "Modul Ajar Al-Qur'an Hadits: Surah Al-Ikhlas", 'pending', null],
        ];
        foreach ($items as [$week, $title, $status, $notes]) {
            TeachingModule::query()->updateOrCreate(
                ['user_id' => $teacher->id, 'academic_year_id' => $year->id, 'week_number' => $week],
                [
                    'unit_id' => $classroom->unit_id,
                    'title' => $title,
                    'file_path' => $path,
                    'original_name' => str($title)->slug()->append('.pdf')->toString(),
                    'status' => $status,
                    'reviewer_id' => $status === 'pending' ? null : $reviewer?->id,
                    'review_notes' => $notes,
                    'reviewed_at' => $status === 'pending' ? null : $now->subDays(2),
                ],
            );
        }
    }

    private function seedRoomBookings(User $teacher, Classroom $classroom, CarbonImmutable $now): void
    {
        $rooms = Room::query()->orderBy('id')->limit(2)->get();
        $plans = [
            [1, '09:00', '10:30', "Praktik wudhu kelas {$classroom->name}"],
            [3, '10:00', '11:00', "Nonton video pembelajaran Bahasa Arab {$classroom->name}"],
        ];
        foreach ($plans as $i => [$days, $start, $end, $purpose]) {
            $room = $rooms[$i % max(1, $rooms->count())] ?? null;
            if ($room === null) {
                return;
            }
            RoomBooking::query()->firstOrCreate(
                ['user_id' => $teacher->id, 'purpose' => $purpose],
                ['room_id' => $room->id, 'used_on' => $now->addDays($days)->format(self::DATE_KEY), 'starts_at' => $start, 'ends_at' => $end],
            );
        }
    }

    /**
     * @param  list<int>  $subjectIds
     * @param  Collection<int, Student>  $students
     */
    private function seedAssignments(User $teacher, Classroom $classroom, array $subjectIds, Collection $students, CarbonImmutable $now): void
    {
        $items = [
            ['Menulis Mufradat Anggota Keluarga', 'Tulis 10 kosakata anggota keluarga dalam bahasa Arab beserta artinya.', $now->subDays(4)],
            ['Praktik Wudhu di Rumah', 'Minta orang tua merekam video praktik wudhu, lalu unggah di sini.', $now->addDays(2)],
            ['Hafalan Surah Al-Ikhlas', 'Setorkan hafalan Al-Ikhlas kepada orang tua, catat tanggal setoran.', $now->addDays(6)],
        ];
        foreach ($items as $i => [$title, $description, $dueAt]) {
            $assignment = Assignment::query()->firstOrCreate(
                ['classroom_id' => $classroom->id, 'teacher_id' => $teacher->id, 'title' => $title],
                ['subject_id' => $subjectIds[$i % count($subjectIds)], 'description' => $description, 'due_at' => $dueAt],
            );

            $past = $dueAt->isPast();
            foreach ($students->values() as $s => $student) {
                if (! $past && $s % 3 !== 0) {
                    continue;
                }
                if ($past && $s % 7 === 6) {
                    continue; // belum mengumpulkan
                }
                $graded = $past && $s % 4 !== 3;
                AssignmentSubmission::query()->firstOrCreate(
                    ['assignment_id' => $assignment->id, 'student_id' => $student->id],
                    [
                        'note' => 'Sudah dikerjakan bersama orang tua.',
                        'submitted_at' => $past ? $dueAt->subDay() : $now->subHours(5),
                        'submitted_by' => $teacher->id,
                        'score' => $graded ? 70 + ($s * 7) % 30 : null,
                        'feedback' => $graded ? 'Bagus, pertahankan.' : null,
                        'graded_at' => $graded ? $dueAt->addDay() : null,
                        'graded_by' => $graded ? $teacher->id : null,
                    ],
                );
            }
        }
    }

    /**
     * Dua ujian milik guru: satu selesai (berhasil dinilai), satu terjadwal; plus PIN siswa.
     *
     * @param  list<int>  $subjectIds
     * @param  Collection<int, Student>  $students
     */
    private function seedExams(User $teacher, Classroom $classroom, array $subjectIds, Collection $students, CarbonImmutable $now): void
    {
        $base = [
            'grade' => $classroom->grade,
            'classroom_ids' => [$classroom->id],
            'duration_minutes' => 45,
            'shuffle_questions' => true,
            'shuffle_options' => true,
            'weights' => ['mcq' => 100],
            'violation_limit' => 3,
            'device_modes' => [ExamDeviceMode::Lab->value, ExamDeviceMode::Tablet->value],
            'created_by' => $teacher->id,
            'teacher_id' => $teacher->id,
        ];

        $finished = Exam::query()->firstOrCreate(
            ['title' => self::TAG.' Ulangan Harian Bahasa Arab'],
            $base + [
                'subject_id' => $subjectIds[0],
                'opens_at' => $now->subDays(3)->setTime(8, 0),
                'closes_at' => $now->subDays(3)->setTime(12, 0),
                'access_token' => 'GURU01',
                'show_result_to_guardian' => true,
                'status' => ExamStatus::Finished,
                'locked_at' => $now->subDays(3)->setTime(8, 0),
            ],
        );
        $upcoming = Exam::query()->firstOrCreate(
            ['title' => self::TAG.' Ulangan Harian Fiqih'],
            $base + [
                'subject_id' => $subjectIds[1] ?? $subjectIds[0],
                'opens_at' => $now->addDays(2)->setTime(8, 0),
                'closes_at' => $now->addDays(2)->setTime(12, 0),
                'access_token' => 'GURU02',
                'show_result_to_guardian' => false,
                'status' => ExamStatus::Scheduled,
            ],
        );

        $this->addQuestions($finished, [
            ['Arti kata أَبٌ adalah ...', ['A' => 'Ibu', 'B' => 'Ayah', 'C' => 'Kakak', 'D' => 'Adik'], 'B'],
            ['Arti kata أُمٌّ adalah ...', ['A' => 'Ibu', 'B' => 'Nenek', 'C' => 'Paman', 'D' => 'Ayah'], 'A'],
            ['Bahasa Arab dari "saudara laki-laki" adalah ...', ['A' => 'أُخْتٌ', 'B' => 'جَدٌّ', 'C' => 'أَخٌ', 'D' => 'عَمٌّ'], 'C'],
            ['Arti kata جَدَّةٌ adalah ...', ['A' => 'Kakek', 'B' => 'Bibi', 'C' => 'Ibu', 'D' => 'Nenek'], 'D'],
            ['"Ini ayahku" dalam bahasa Arab adalah ...', ['A' => 'هٰذَا أَبِيْ', 'B' => 'هٰذِهِ أُمِّيْ', 'C' => 'هٰذَا أَخِيْ', 'D' => 'هٰذِهِ أُخْتِيْ'], 'A'],
        ]);
        $this->addQuestions($upcoming, [
            ['Rukun wudhu yang pertama adalah ...', ['A' => 'Niat', 'B' => 'Berkumur', 'C' => 'Membasuh telinga', 'D' => 'Membaca doa'], 'A'],
            ['Membasuh muka dalam wudhu dilakukan sebanyak ...', ['A' => '1 kali', 'B' => '2 kali', 'C' => '3 kali', 'D' => '4 kali'], 'C'],
            ['Berikut yang membatalkan wudhu adalah ...', ['A' => 'Makan', 'B' => 'Buang angin', 'C' => 'Minum', 'D' => 'Berbicara'], 'B'],
        ]);

        $questions = $finished->questions()->orderBy('sort_order')->get();
        foreach ($students->values() as $s => $student) {
            if ($s % 9 === 8) {
                continue; // tidak ikut ujian
            }
            $start = $now->subDays(3)->setTime(8, 5 + $s);
            $session = ExamSession::query()->firstOrCreate(
                ['exam_id' => $finished->id, 'student_id' => $student->id],
                [
                    'started_at' => $start,
                    'deadline_at' => $start->addMinutes(45),
                    'extra_minutes' => 0,
                    'status' => ExamSessionStatus::Submitted,
                    'device_type' => 'lab',
                    'device_token' => hash('sha256', 'demo-guru-'.$finished->id.'-'.$student->id),
                    'shuffle_seed' => 3000 + $s,
                    'last_seen_at' => $start->addMinutes(30),
                ],
            );
            $correct = 0;
            foreach ($questions as $q) {
                $key = (string) ($q->answer_key['label'] ?? 'A');
                $chosen = ($s + $q->sort_order) % 4 === 0 ? ($key === 'A' ? 'B' : 'A') : $key;
                $correct += $chosen === $key ? 1 : 0;
                ExamAnswer::query()->firstOrCreate(
                    ['exam_session_id' => $session->id, 'exam_question_id' => $q->id],
                    ['answer' => ['label' => $chosen], 'is_flagged' => false, 'client_ts' => $start->addMinutes(10), 'received_at' => $start->addMinutes(10)],
                );
            }
            $points = $correct * 20;
            ExamResult::query()->firstOrCreate(
                ['exam_session_id' => $session->id],
                ['auto_points' => $points, 'essay_points' => 0, 'max_points' => 100, 'score' => $points, 'status' => ExamResultStatus::Final, 'computed_at' => $start->addHour()],
            );
        }

        foreach ($students as $student) {
            StudentExamPin::query()->firstOrCreate(
                ['student_id' => $student->id],
                ['pin_hash' => Hash::make('123456'), 'reset_by' => $teacher->id, 'reset_at' => $now->subDays(5)],
            );
        }
    }

    /**
     * @param  list<array{0: string, 1: array<string, string>, 2: string}>  $items
     */
    private function addQuestions(Exam $exam, array $items): void
    {
        if ($exam->questions()->exists()) {
            return;
        }
        foreach ($items as $i => [$body, $options, $key]) {
            $question = ExamQuestion::query()->create([
                'exam_id' => $exam->id,
                'type' => ExamQuestionType::Mcq,
                'body' => $body,
                'is_rtl' => false,
                'sort_order' => $i + 1,
                'answer_key' => ['label' => $key],
            ]);
            $order = 1;
            foreach ($options as $label => $text) {
                ExamQuestionOption::query()->create(['exam_question_id' => $question->id, 'label' => $label, 'body' => $text, 'sort_order' => $order++]);
            }
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedReportCards(User $teacher, AcademicYear $year, Collection $students, CarbonImmutable $now): void
    {
        $path = 'report-cards/demo-erapor.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%E-Rapor demo\n");
        foreach ($students->values() as $s => $student) {
            ReportCard::query()->firstOrCreate(
                ['student_id' => $student->id, 'academic_year_id' => $year->id, 'semester' => Semester::Ganjil->value],
                ['file_path' => $path, 'published_at' => $s % 3 === 2 ? null : $now->subDay(), 'uploaded_by' => $teacher->id],
            );
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedLeaves(User $teacher, Collection $students, CarbonImmutable $now): void
    {
        /** @var list<array{int, string, int, int, string, string}> $plans */
        $plans = [
            [0, 'sick', 0, 1, 'Demam sejak semalam, sudah ke puskesmas.', 'pending'],
            [3, 'excused', 1, 1, 'Menghadiri pernikahan kakak di Kendari.', 'pending'],
            [5, 'sick', -6, -5, 'Batuk pilek.', 'approved'],
        ];
        foreach ($plans as [$idx, $type, $from, $to, $reason, $status]) {
            $student = $students->values()[$idx] ?? null;
            if ($student === null) {
                continue;
            }
            LeaveRequest::query()->firstOrCreate(
                ['student_id' => $student->id, 'starts_on' => $now->addDays($from)->format(self::DATE_KEY)],
                [
                    'requested_by' => $teacher->id,
                    'type' => $type,
                    'ends_on' => $now->addDays($to)->toDateString(),
                    'reason' => $reason,
                    'status' => $status,
                    'decided_by' => $status === 'pending' ? null : $teacher->id,
                    'decided_at' => $status === 'pending' ? null : $now->addDays($from - 1),
                ],
            );
        }

        foreach ([[5, 5, 'leave', 'Mengikuti KKG guru MI tingkat kabupaten.', 'pending'], [-9, -9, 'sick', 'Periksa gigi.', 'approved']] as [$from, $to, $type, $reason, $status]) {
            StaffLeaveRequest::query()->firstOrCreate(
                ['user_id' => $teacher->id, 'starts_on' => $now->addDays($from)->format(self::DATE_KEY)],
                [
                    'type' => $type,
                    'ends_on' => $now->addDays($to)->toDateString(),
                    'reason' => $reason,
                    'status' => $status,
                    'decided_by' => $status === 'pending' ? null : User::role('admin')->orderBy('id')->value('id'),
                    'decided_at' => $status === 'pending' ? null : $now->addDays($from - 1),
                ],
            );
        }
    }

    /**
     * Presensi per mapel 5 hari sekolah terakhir sesuai jadwal guru.
     *
     * @param  list<int>  $subjectIds
     * @param  Collection<int, Student>  $students
     */
    private function seedSubjectAttendance(User $teacher, Classroom $classroom, array $subjectIds, Collection $students, CarbonImmutable $now): void
    {
        $slots = LessonSchedule::query()
            ->where('classroom_id', $classroom->id)
            ->whereIn('subject_id', $subjectIds)
            ->get(['weekday', 'subject_id', 'lesson_period_id']);
        $statuses = ['present', 'present', 'present', 'present', 'present', 'late', 'sick', 'excused', 'present', 'absent'];

        for ($d = 1; $d <= 7; $d++) {
            $day = $now->subDays($d);
            foreach ($slots->where('weekday', $day->dayOfWeekIso) as $slot) {
                foreach ($students->values() as $s => $student) {
                    SubjectAttendance::query()->firstOrCreate(
                        ['classroom_id' => $classroom->id, 'subject_id' => $slot->subject_id, 'student_id' => $student->id, 'attendance_date' => $day->format(self::DATE_KEY)],
                        ['lesson_period_id' => $slot->lesson_period_id, 'status' => $statuses[($s * 3 + $d) % count($statuses)], 'recorded_by' => $teacher->id],
                    );
                }
            }
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedMemorization(User $teacher, Classroom $classroom, Collection $students, AcademicYear $year, CarbonImmutable $now): void
    {
        $rubric = RubricVersion::query()->orderByDesc('id')->first();
        // Form setoran hanya muncul bila ada rubrik terbit; di produksi admin yang menerbitkan.
        if ($rubric !== null && ! RubricVersion::query()->whereNotNull('published_at')->exists()) {
            $rubric->forceFill(['published_at' => $now->subWeek()])->save();
        }
        $hadith = MemorizationMaterial::query()->where('kind', MemorizationKind::Hadith->value)->orderBy('id')->get();
        $prayer = MemorizationMaterial::query()->where('kind', MemorizationKind::Prayer->value)->orderBy('id')->get();
        $surahs = [114, 113, 112, 111, 110];

        foreach ($students->values() as $s => $student) {
            $score = 65 + ($s * 9) % 33;
            $passed = $score >= 75;
            MemorizationRecord::query()->firstOrCreate(
                ['student_id' => $student->id, 'kind' => MemorizationKind::Quran->value, 'teacher_id' => $teacher->id, 'recorded_on' => $now->subDays($s % 6)->format(self::DATE_KEY)],
                [
                    'rubric_version_id' => $rubric?->id,
                    'type' => 'ziyadah',
                    'surah_from' => $surahs[$s % 5],
                    'ayah_from' => 1,
                    'surah_to' => $surahs[$s % 5],
                    'ayah_to' => 3,
                    'scores' => ['Kelancaran' => $score, 'Tajwid' => $score, 'Makhraj' => $score],
                    'final_score' => $score,
                    'predicate' => $score >= 90 ? 'A' : ($score >= 80 ? 'B' : ($score >= 75 ? 'C' : 'D')),
                    'passed' => $passed,
                    'note' => $passed ? 'Lancar.' : 'Ulangi panjang pendek bacaan.',
                ],
            );
            foreach ([[MemorizationKind::Hadith, $hadith, 2], [MemorizationKind::Prayer, $prayer, 1]] as [$kind, $materials, $ago]) {
                if ($materials->isEmpty()) {
                    continue;
                }
                MemorizationRecord::query()->firstOrCreate(
                    ['student_id' => $student->id, 'kind' => $kind->value, 'teacher_id' => $teacher->id, 'memorization_material_id' => $materials[$s % $materials->count()]->id],
                    [
                        'rubric_version_id' => $rubric?->id,
                        'scores' => ['Kelancaran' => 88, 'Tajwid' => 85, 'Makhraj' => 86],
                        'final_score' => 86.5,
                        'predicate' => 'B',
                        'passed' => true,
                        'recorded_on' => $now->subDays($ago + $s % 3)->toDateString(),
                    ],
                );
            }
        }

        $materials = PibMaterial::query()->orderBy('id')->limit(3)->get();
        foreach ($students->values() as $s => $student) {
            foreach ($materials as $m => $material) {
                $mistakes = ($s + $m) % 4;
                PibScore::query()->firstOrCreate(
                    ['student_id' => $student->id, 'pib_material_id' => $material->id, 'academic_year_id' => $year->id],
                    ['mistakes' => $mistakes, 'score' => 100 - $mistakes * 8, 'assessed_by' => $teacher->id],
                );
            }
        }
    }

    /**
     * Mutabaah 7 hari; 2 hari terakhir masih menunggu verifikasi wali kelas.
     *
     * @param  Collection<int, Student>  $students
     */
    private function seedHabits(User $teacher, Collection $students, CarbonImmutable $now): void
    {
        $items = HabitItem::query()->where('is_active', true)->orderBy('sort_order')->get();
        foreach ($students->values() as $s => $student) {
            $guardianId = $student->guardians()->value('guardians.user_id') ?? $teacher->id;
            for ($d = 0; $d < 7; $d++) {
                $day = $now->subDays($d);
                $verified = $d >= 2;
                foreach ($items as $i => $item) {
                    // whereDate: SQLite menyimpan kolom date sebagai `Y-m-d H:i:s`, firstOrCreate tidak akan cocok.
                    if (HabitLog::query()->where('student_id', $student->id)->where('habit_item_id', $item->id)->whereDate('log_date', $day->toDateString())->exists()) {
                        continue;
                    }
                    HabitLog::query()->create(
                        ['student_id' => $student->id, 'habit_item_id' => $item->id, 'log_date' => $day->toDateString(),
                            'done' => ($s + $d + $i) % 6 !== 0,
                            'submitted_by' => $guardianId,
                            'submitted_at' => $day->setTime(20, 0),
                            'verification' => $verified ? 'verified' : 'pending',
                            'verified_by' => $verified ? $teacher->id : null,
                            'verified_at' => $verified ? $day->addDay()->setTime(7, 30) : null,
                        ],
                    );
                }
            }
        }
    }

    /**
     * Siswa terlambat hari ini dan 3 hari sebelumnya (menu Keterlambatan membaca tanggal terpilih).
     *
     * @param  Collection<int, Student>  $students
     */
    private function seedLateArrivals(Collection $students, CarbonImmutable $now): void
    {
        $times = ['07:12', '07:18', '07:25', '07:34', '07:41'];
        for ($d = 0; $d <= 3; $d++) {
            $day = $now->subDays($d);
            foreach ($students->values() as $s => $student) {
                if (($s + $d) % 4 !== 0) {
                    continue;
                }
                [$h, $m] = explode(':', $times[($s + $d) % count($times)]);
                AttendanceDay::query()->updateOrCreate(
                    ['student_id' => $student->id, 'school_date' => $day->format(self::DATE_KEY)],
                    ['status' => AttendanceStatus::Late->value, 'decided_by' => AttendanceDecider::Scan->value, 'checked_in_at' => $day->setTime((int) $h, (int) $m)],
                );
            }
        }
    }
}
