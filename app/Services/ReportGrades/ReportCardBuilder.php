<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\AttendanceStatus;
use App\Enums\BehaviorRecordStatus;
use App\Enums\CharacterReviewStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Enums\ReportTerm;
use App\Enums\Semester;
use App\Enums\SubjectCategory;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\CharacterReview;
use App\Models\Classroom;
use App\Models\ExtracurricularMember;
use App\Models\Guardian;
use App\Models\HabitItem;
use App\Models\PromotionDecision;
use App\Models\ReportPrintSetting;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\LessonScheduleExport;
use App\Services\Character\CharacterInputService;
use App\Services\Character\CharacterReportService;
use App\Services\Documents\Letterhead;
use App\Services\Settings\SettingsRepository;
use App\Services\Students\StudentService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Data cetak rapor format RDM (ADR-043, T-1805): halaman 1 nilai + capaian kompetensi,
 * halaman 2 kokurikuler, ekstrakurikuler, prestasi, ketidakhadiran, catatan, kenaikan, tanda tangan.
 */
final class ReportCardBuilder
{
    public function __construct(
        private readonly GradeSheetBuilder $sheets,
        private readonly HomeroomReportService $homeroom,
        private readonly Letterhead $letterhead,
        private readonly SettingsRepository $settings,
        private readonly CharacterReportService $character,
        private readonly CharacterInputService $characterInputs,
        private readonly LessonScheduleExport $schedules,
    ) {}

    /**
     * Pengaturan cetak tersimpan atau bawaan.
     *
     * @return array{title: string, score_label: string, place: string, printed_on: string, paper: string, show_competency: bool, show_attendance: bool, show_homeroom_note: bool, show_parent_response: bool, show_extracurricular: bool, show_achievement: bool, show_total_row: bool, saved: bool}
     */
    public function settings(Classroom $classroom, ReportTerm $term): array
    {
        $stored = ReportPrintSetting::query()
            ->where('unit_id', $classroom->unit_id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('term', $term->value)
            ->first();

        return [
            'title' => $stored->title ?? self::defaultTitle($term),
            'score_label' => $stored->score_label ?? self::defaultScoreLabel($term, $classroom),
            'place' => $stored->place ?? ($this->settings->identity()['city'] ?? ''),
            'printed_on' => ($stored->printed_on ?? CarbonImmutable::now(AppTimezone::name()))->toDateString(),
            'paper' => $stored->paper ?? 'a4',
            'show_competency' => $stored->show_competency ?? true,
            'show_attendance' => $stored->show_attendance ?? true,
            'show_homeroom_note' => $stored->show_homeroom_note ?? true,
            'show_parent_response' => $stored->show_parent_response ?? true,
            'show_extracurricular' => $stored->show_extracurricular ?? true,
            'show_achievement' => $stored->show_achievement ?? true,
            'show_total_row' => $stored->show_total_row ?? false,
            'saved' => $stored !== null,
        ];
    }

    public static function defaultScoreLabel(ReportTerm $term, Classroom $classroom): string
    {
        $semester = $classroom->academicYear()->first()?->semester;

        return 'Nilai '.($semester === null ? ($term === ReportTerm::Mid ? 'STS' : 'Akhir') : $term->code($semester));
    }

    public static function defaultTitle(ReportTerm $term): string
    {
        return $term === ReportTerm::Mid ? 'LAPORAN HASIL SUMATIF TENGAH SEMESTER' : 'LAPORAN HASIL BELAJAR';
    }

    /** Fase Kurikulum Merdeka dari tingkat kelas (1–2 A, 3–4 B, 5–6 C, 7–9 D, 10 E, 11–12 F). */
    public static function phase(string $grade): string
    {
        $level = (int) preg_replace('/\D/', '', $grade);

        return match (true) {
            $level <= 0 => '-',
            $level <= 2 => 'A',
            $level <= 4 => 'B',
            $level <= 6 => 'C',
            $level <= 9 => 'D',
            $level === 10 => 'E',
            default => 'F',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Classroom $classroom, ReportTerm $term, ?int $onlyStudentId = null): array
    {
        $classroom->loadMissing(['unit', 'academicYear', 'homeroomTeacher:id,name']);
        /** @var Unit $unit */
        $unit = $classroom->unit;
        /** @var AcademicYear $year */
        $year = $classroom->academicYear;
        $settings = $this->settings($classroom, $term);

        $assignments = $this->homeroom->assignments($classroom)
            ->sortBy(fn (TeachingAssignment $a): string => sprintf(
                '%d %05d %s',
                $a->subject->category === SubjectCategory::Local ? 1 : 0,
                $a->subject->report_position,
                mb_strtoupper($a->subject->name),
            ))
            ->values();
        $sheets = [];
        $built = $this->sheets->buildMany($assignments, $term);
        foreach ($assignments as $assignment) {
            foreach ($built[$assignment->id]['students'] as $row) {
                $sheets[$assignment->id][$row['student_id']] = ['score' => $row['report_score'], 'description' => $row['description']];
            }
        }

        $students = $this->homeroom->students($classroom)
            ->when($onlyStudentId !== null, fn (Collection $c) => $c->where('id', $onlyStudentId))
            ->values();
        $ids = array_values($students->map(fn (Student $s): int => $s->id)->all());
        $records = collect($this->homeroom->rows($classroom, $term))->keyBy('student_id');

        $extracurriculars = ExtracurricularMember::query()
            ->with('extracurricular:id,name')
            ->whereIn('student_id', $ids)
            ->where('academic_year_id', $year->id)
            ->orderBy('id')
            ->get()
            ->groupBy('student_id');
        $achievements = StudentAchievement::query()
            ->whereIn('student_id', $ids)
            ->where('academic_year_id', $year->id)
            ->orderBy('achieved_on')
            ->get()
            ->groupBy('student_id');
        $character = $this->characterRows($classroom, $term);
        $disciplines = $this->disciplineSummaries($classroom, $year, $ids);
        $promotions = $term === ReportTerm::Final && $year->semester === Semester::Genap
            ? PromotionDecision::query()->where('classroom_id', $classroom->id)->whereIn('student_id', $ids)->pluck('decision', 'student_id')
            : collect();

        $homeroomTeacher = $classroom->homeroomTeacher;
        $kop = $this->letterhead->forUnit($unit);

        return [
            'kop' => $kop,
            'settings' => $settings,
            'printedOn' => CarbonImmutable::parse($settings['printed_on'])->translatedFormat('j F Y'),
            'school' => ['name' => $unit->name, 'address' => $kop['address']],
            'classroom' => ['name' => $classroom->name, 'phase' => self::phase($classroom->grade)],
            'semester' => $year->semester->label(),
            'yearName' => $year->name,
            'termCode' => $term->code($year->semester),
            'homeroom' => ['name' => $homeroomTeacher?->name, 'nip' => $homeroomTeacher === null ? null : $this->nip($homeroomTeacher)],
            'head' => ['title' => $kop['signer_title'], 'name' => $kop['signer_name'], 'nip' => $this->schedules->headNip($unit)],
            'students' => array_values($students->map(fn (Student $s): array => [
                'name' => $s->name,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'subjects' => $this->subjectRows($assignments, $sheets, $s->id),
                'attendance' => $records->get($s->id) ?? ['sick' => 0, 'permit' => 0, 'absent' => 0, 'note' => ''],
                'extracurriculars' => ($extracurriculars->get($s->id) ?? collect())->map(fn (ExtracurricularMember $m): array => [
                    'name' => $m->extracurricular->name,
                    'grade' => $m->grade,
                    'notes' => $m->notes,
                ])->values()->all(),
                'achievements' => ($achievements->get($s->id) ?? collect())->map(fn (StudentAchievement $a): array => [
                    'title' => $a->title,
                    'level' => $a->level,
                    'rank' => $a->rank,
                    'organizer' => $a->organizer,
                ])->values()->all(),
                'character' => $character[$s->id] ?? [],
                'discipline' => $disciplines[$s->id] ?? [
                    'late' => 0,
                    'merit_points' => 0,
                    'violation_points' => 0,
                    'severity' => ['ringan' => 0, 'sedang' => 0, 'berat' => 0],
                    'highlights' => [],
                    'habit_pct' => null,
                    'habit_log_days' => 0,
                    'habit_days' => 0,
                ],
                'promotion' => $this->promotionText($promotions->get($s->id), $classroom->grade),
            ])->all()),
        ];
    }

    /**
     * Data Sampul & Identitas Peserta Didik (rapor RDM, rapor-sts layar 07) untuk satu siswa
     * (`$onlyStudentId`) atau seluruh rombel.
     *
     * @return array<string, mixed>
     */
    public function identity(Classroom $classroom, ReportTerm $term, ?int $onlyStudentId = null): array
    {
        $classroom->loadMissing(['unit', 'academicYear']);
        /** @var Unit $unit */
        $unit = $classroom->unit;
        $kop = $this->letterhead->forUnit($unit);
        $settings = $this->settings($classroom, $term);
        $students = $this->homeroom->students($classroom)
            ->when($onlyStudentId !== null, fn (Collection $c) => $c->where('id', $onlyStudentId))
            ->values();
        $full = Student::query()
            ->with('guardians')
            ->whereIn('id', $students->map(fn (Student $s): int => $s->id)->all())
            ->get()
            ->keyBy('id');
        $photos = Storage::disk(StudentService::DISK);

        return [
            'kop' => $kop,
            'unitName' => $unit->name,
            'school' => ['name' => $kop['line2'] !== '' ? $kop['line2'] : $unit->name, 'address' => $kop['address']],
            'place' => $settings['place'],
            'printedOn' => CarbonImmutable::parse($settings['printed_on'])->translatedFormat('j F Y'),
            'head' => ['title' => $kop['signer_title'], 'name' => $kop['signer_name'], 'nip' => $this->schedules->headNip($unit)],
            'students' => array_values($students->map(function (Student $s) use ($full, $photos): array {
                /** @var Student $st */
                $st = $full->get($s->id) ?? $s;
                $guardian = $st->guardians->first(fn (Guardian $g): bool => $g->relation === GuardianRelation::Guardian) ?? $st->guardians->first();
                $photo = null;
                if ($st->photo_path !== null && $photos->exists($st->photo_path)) {
                    $mime = $photos->mimeType($st->photo_path);
                    $photo = is_string($mime) && str_starts_with($mime, 'image/') ? "data:{$mime};base64,".base64_encode((string) $photos->get($st->photo_path)) : null;
                }

                return [
                    'name' => $st->name,
                    'nis' => $st->nis,
                    'nisn' => $st->nisn,
                    'birth' => trim(($st->birth_place ?? '').($st->birth_date !== null ? ', '.$st->birth_date->translatedFormat('j F Y') : ''), ', '),
                    'gender' => $st->gender === Gender::Male ? 'Laki-laki' : 'Perempuan',
                    'religion' => $st->religion ?? 'Islam',
                    'address' => $st->address,
                    'father' => $st->father_name,
                    'mother' => $st->mother_name,
                    'father_job' => $st->father_occupation,
                    'mother_job' => $st->mother_occupation,
                    'guardian' => $guardian === null ? null : ['name' => $guardian->name, 'address' => $guardian->address, 'phone' => $guardian->phone],
                    'photo' => $photo,
                ];
            })->all()),
        ];
    }

    /**
     * Mapel dengan `report_group` sama dicetak sebagai baris induk bernomor + sub-mapel A., B., ...
     *
     * @param  Collection<int, TeachingAssignment>  $assignments
     * @param  array<int, array<int, array{score: int|null, description: string|null}>>  $sheets
     * @return list<array{number: string, letter: string|null, name: string, score: int|null, description: string|null, header: bool}>
     */
    private function subjectRows(Collection $assignments, array $sheets, int $studentId): array
    {
        $rows = [];
        $number = 0;
        $groups = [];

        foreach ($assignments as $assignment) {
            $group = $assignment->subject->report_group;
            $score = $sheets[$assignment->id][$studentId]['score'] ?? null;
            $description = $sheets[$assignment->id][$studentId]['description'] ?? null;

            if ($group === null || $group === '') {
                $rows[] = ['number' => (string) ++$number, 'letter' => null, 'name' => $assignment->subject->name, 'score' => $score, 'description' => $description, 'header' => false];

                continue;
            }

            if (! isset($groups[$group])) {
                $groups[$group] = 0;
                $rows[] = ['number' => (string) ++$number, 'letter' => null, 'name' => $group, 'score' => null, 'description' => null, 'header' => true];
            }
            // Huruf sub-mapel A–Z (PAI hanya 4 sub-mapel); modulo menjaga chr() tetap di rentang huruf.
            $rows[] = ['number' => '', 'letter' => chr(65 + ($groups[$group]++ % 26)).'.', 'name' => $assignment->subject->name, 'score' => $score, 'description' => $description, 'header' => false];
        }

        // Sub-mapel diletakkan tepat di bawah induknya walau urutan cetaknya terpisah.
        $ordered = [];
        foreach ($rows as $row) {
            if ($row['letter'] !== null) {
                continue;
            }
            $ordered[] = $row;
            if ($row['header']) {
                foreach ($rows as $child) {
                    if ($child['letter'] !== null && $this->groupOf($assignments, $child['name']) === $row['name']) {
                        $ordered[] = $child;
                    }
                }
            }
        }

        return $ordered;
    }

    /**
     * @param  Collection<int, TeachingAssignment>  $assignments
     */
    private function groupOf(Collection $assignments, string $subjectName): ?string
    {
        return $assignments->first(fn (TeachingAssignment $a): bool => $a->subject->name === $subjectName)?->subject->report_group;
    }

    /**
     * Ringkasan kedisiplinan (terlambat), buku saku (poin kebaikan/pelanggaran & tingkat),
     * dan mutabaah pembiasaan agar menjadi perhatian orang tua di rapor.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{
     *     late: int,
     *     merit_points: int,
     *     violation_points: int,
     *     severity: array{ringan: int, sedang: int, berat: int},
     *     highlights: list<array{date: string, category: string, points: int, title: string}>,
     *     habit_pct: int|null,
     *     habit_log_days: int,
     *     habit_days: int,
     * }>
     */
    private function disciplineSummaries(Classroom $classroom, AcademicYear $year, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $inputs = collect($this->characterInputs->forClassroom($classroom, $year))->keyBy('student_id');
        $activeHabitItems = HabitItem::query()
            ->where('unit_id', $classroom->unit_id)
            ->where('is_active', true)
            ->count();

        $behaviorRows = BehaviorRecord::query()
            ->with('pointRule:id,name,severity')
            ->whereIn('student_id', $studentIds)
            ->where('academic_year_id', $year->id)
            ->where('status', BehaviorRecordStatus::Active->value)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id');

        $summaries = [];

        foreach ($studentIds as $studentId) {
            $input = $inputs->get($studentId);
            $records = $behaviorRows->get($studentId) ?? collect();

            $severity = ['ringan' => 0, 'sedang' => 0, 'berat' => 0];
            $highlights = [];

            foreach ($records as $record) {
                if ($record->category === PointCategory::Violation) {
                    $ruleSeverity = $record->pointRule->severity ?? null;
                    match ($ruleSeverity instanceof PointSeverity ? $ruleSeverity : PointSeverity::Ringan) {
                        PointSeverity::Ringan => $severity['ringan']++,
                        PointSeverity::Sedang => $severity['sedang']++,
                        PointSeverity::Berat => $severity['berat']++,
                    };
                }

                if (count($highlights) < 3) {
                    $ruleName = $record->pointRule->name ?? ($record->category === PointCategory::Violation ? 'Pelanggaran' : 'Kebaikan');
                    $note = trim((string) ($record->note ?? ''));
                    $highlights[] = [
                        'date' => $record->occurred_on->translatedFormat('j M Y'),
                        'category' => $record->category->value,
                        'points' => (int) $record->points,
                        'title' => $note !== '' ? "{$ruleName} ({$note})" : $ruleName,
                    ];
                }
            }

            $habitDays = (int) ($input['habit_days'] ?? 0);
            $verifiedTotal = array_sum($input['verified'] ?? []);
            $habitPct = ($activeHabitItems > 0 && $habitDays > 0)
                ? min(100, (int) round(($verifiedTotal / ($habitDays * $activeHabitItems)) * 100))
                : null;

            $summaries[$studentId] = [
                'late' => (int) ($input['attendance'][AttendanceStatus::Late->value] ?? 0),
                'merit_points' => (int) ($input['merit_points'] ?? 0),
                'violation_points' => (int) ($input['violation_points'] ?? 0),
                'severity' => $severity,
                'highlights' => $highlights,
                'habit_pct' => $habitPct,
                'habit_log_days' => (int) ($input['habit_log_days'] ?? 0),
                'habit_days' => $habitDays,
            ];
        }

        return $summaries;
    }

    /**
     * Penilaian kokurikuler (ADR-029) hanya dicetak di rapor akhir dan bila sudah disetujui.
     *
     * @return array<int, list<array{name: string, level: string|null, level_label: string, description: string|null}>>
     */
    private function characterRows(Classroom $classroom, ReportTerm $term): array
    {
        if ($term !== ReportTerm::Final) {
            return [];
        }

        $review = CharacterReview::query()
            ->where('classroom_id', $classroom->id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('status', CharacterReviewStatus::Approved->value)
            ->first();

        if ($review === null) {
            return [];
        }

        $rows = [];
        foreach ($this->character->rows($review) as $row) {
            $rows[$row['student_id']] = $row['dimensions'];
        }

        return $rows;
    }

    private function promotionText(?string $decision, string $grade): ?string
    {
        $level = (int) preg_replace('/\D/', '', $grade);

        return match ($decision) {
            'promote' => $level > 0 ? 'Naik ke kelas '.($level + 1) : 'Naik kelas',
            'retain' => $level > 0 ? "Tinggal di kelas {$level}" : 'Tinggal kelas',
            'graduate' => 'Lulus',
            'not_graduate' => 'Tidak lulus',
            default => null,
        };
    }

    private function nip(User $user): ?string
    {
        $nip = StaffProfile::query()->where('user_id', $user->id)->value('nip');

        return is_string($nip) && $nip !== '' ? $nip : null;
    }
}
