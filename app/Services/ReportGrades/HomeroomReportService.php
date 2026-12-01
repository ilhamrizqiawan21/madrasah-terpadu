<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\AttendanceStatus;
use App\Enums\ReportTerm;
use App\Enums\StudentStatus;
use App\Models\AttendanceDay;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\ReportHomeroomRecord;
use App\Models\ReportLock;
use App\Models\ReportPrintSetting;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bagian wali kelas di e-rapor (ADR-043, T-1804): ketidakhadiran & catatan per siswa,
 * status kiriman nilai tiap mapel, dan kunci rapor rombel.
 */
final class HomeroomReportService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GradeSheetBuilder $sheets,
    ) {}

    /**
     * Siswa aktif rombel, urut nama.
     *
     * @return Collection<int, Student>
     */
    public function students(Classroom $classroom): Collection
    {
        return Enrollment::query()
            ->with('student:id,nis,nisn,name,status')
            ->where('classroom_id', $classroom->id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->whereHas('student', fn ($q) => $q->where('status', StudentStatus::Active->value))
            ->get()
            ->map(fn (Enrollment $e): Student => $e->student)
            ->sortBy(fn (Student $s): string => mb_strtoupper($s->name))
            ->values();
    }

    /**
     * Status kiriman nilai tiap mapel rombel.
     *
     * @return list<array{id: int, subject: string, teacher: string, submitted: bool}>
     */
    public function subjects(Classroom $classroom, ReportTerm $term): array
    {
        $assignments = $this->assignments($classroom);
        $submitted = GradeSubmission::query()
            ->whereIn('teaching_assignment_id', $assignments->pluck('id'))
            ->where('term', $term->value)
            ->pluck('teaching_assignment_id')
            ->all();

        return array_values($assignments->map(fn (TeachingAssignment $a): array => [
            'id' => $a->id,
            'subject' => $a->subject->name,
            'teacher' => $a->teacher->name,
            'submitted' => in_array($a->id, $submitted, true),
        ])->all());
    }

    /**
     * Status Nilai (rapor-sts layar 06): per mapel jumlah LM, sumatif & tes terisi, terkirim;
     * plus progres kelas (persentase mapel yang sumatif/tesnya lengkap).
     *
     * @return array{rows: list<array{id: int, subject: string, code: string, group: string|null, teacher: string, scopes: int, summative_filled: bool, test_filled: bool, test_weight: int, submitted: bool, submitted_at: string|null}>, progress: array{summative: int, test: int, submitted: int}}
     */
    public function status(Classroom $classroom, ReportTerm $term): array
    {
        $assignments = $this->assignments($classroom);
        $sheets = $this->sheets->buildMany($assignments, $term);
        $rows = [];

        foreach ($assignments as $a) {
            $sheet = $sheets[$a->id];
            $rows[] = [
                'id' => $a->id,
                'subject' => $a->subject->name,
                'code' => $a->subject->code,
                'group' => $a->subject->report_group,
                'teacher' => $a->teacher->name,
                'scopes' => count(array_filter($sheet['scopes'], fn (array $s): bool => $s['counted'])),
                'summative_filled' => $sheet['summative_filled'],
                'test_filled' => $sheet['test_filled'],
                'test_weight' => $term === ReportTerm::Mid ? $sheet['weights']['mid_test'] : $sheet['weights']['final_test'],
                'submitted' => $sheet['submitted_at'] !== null,
                'submitted_at' => $sheet['submitted_at'],
            ];
        }

        $percent = fn (string $key): int => $rows === [] ? 0 : (int) round(100 * count(array_filter($rows, fn (array $r): bool => $r[$key] === true)) / count($rows));

        return [
            'rows' => $rows,
            'progress' => ['summative' => $percent('summative_filled'), 'test' => $percent('test_filled'), 'submitted' => $percent('submitted')],
        ];
    }

    /**
     * Isi catatan massal (FR-WAL-03): hanya siswa yang catatannya masih kosong.
     */
    public function fillEmptyNotes(User $actor, Classroom $classroom, ReportTerm $term, string $note): int
    {
        $note = trim($note);
        $empty = array_values(array_filter($this->rows($classroom, $term), fn (array $r): bool => trim($r['note']) === ''));
        if ($empty === []) {
            return 0;
        }

        return $this->saveRecords($actor, $classroom, $term, array_map(fn (array $r): array => [
            'student_id' => $r['student_id'],
            'sick' => $r['sick'],
            'permit' => $r['permit'],
            'absent' => $r['absent'],
            'note' => $note,
        ], $empty));
    }

    /**
     * Baris kehadiran & catatan: data tersimpan, atau usulan dari presensi harian bila belum disimpan.
     *
     * @return list<array{student_id: int, nis: string, nisn: string|null, name: string, sick: int, permit: int, absent: int, note: string, saved: bool, from_attendance: array{sick: int, permit: int, absent: int}}>
     */
    public function rows(Classroom $classroom, ReportTerm $term): array
    {
        $students = $this->students($classroom);
        $saved = ReportHomeroomRecord::query()
            ->where('classroom_id', $classroom->id)
            ->where('term', $term->value)
            ->get()
            ->keyBy('student_id');
        $attendance = $this->attendanceCounts($classroom, $term, array_values($students->map(fn (Student $s): int => $s->id)->all()));

        return array_values($students->map(function (Student $s) use ($saved, $attendance): array {
            $record = $saved->get($s->id);
            $counted = $attendance[$s->id] ?? ['sick' => 0, 'permit' => 0, 'absent' => 0];

            return [
                'student_id' => $s->id,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'name' => $s->name,
                'sick' => $record->sick ?? $counted['sick'],
                'permit' => $record->permit ?? $counted['permit'],
                'absent' => $record->absent ?? $counted['absent'],
                'note' => $record === null ? '' : ($record->note ?? ''),
                'saved' => $record !== null,
                'from_attendance' => $counted,
            ];
        })->all());
    }

    /**
     * Rentang presensi yang dihitung: awal semester s.d. tanggal cetak rapor (bila diatur),
     * dibatasi akhir semester dan hari ini.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable}
     */
    public function attendanceRange(Classroom $classroom, ReportTerm $term): array
    {
        $year = $classroom->academicYear()->firstOrFail();
        $printedOn = ReportPrintSetting::query()
            ->where('unit_id', $classroom->unit_id)
            ->where('academic_year_id', $year->id)
            ->where('term', $term->value)
            ->value('printed_on');
        $today = CarbonImmutable::now(AppTimezone::name())->startOfDay();
        $end = CarbonImmutable::parse($year->ends_on);
        $to = $printedOn !== null ? CarbonImmutable::parse($printedOn) : $today;

        return ['from' => CarbonImmutable::parse($year->starts_on), 'to' => $to->min($end)->min($today)];
    }

    /**
     * @param  list<array{student_id: int, sick: int, permit: int, absent: int, note: string|null}>  $entries
     */
    public function saveRecords(User $actor, Classroom $classroom, ReportTerm $term, array $entries): int
    {
        $this->guardUnlocked($classroom, $term);
        $roster = $this->students($classroom)->pluck('id')->all();

        foreach ($entries as $entry) {
            if (! in_array($entry['student_id'], $roster, true)) {
                throw ValidationException::withMessages(['entries' => 'Ada siswa yang bukan anggota aktif rombel ini.']);
            }
        }

        $now = now();
        $rows = array_map(fn (array $e): array => [
            'classroom_id' => $classroom->id,
            'student_id' => $e['student_id'],
            'term' => $term->value,
            'sick' => $e['sick'],
            'permit' => $e['permit'],
            'absent' => $e['absent'],
            'note' => $e['note'] === null || trim($e['note']) === '' ? null : trim($e['note']),
            'updated_by' => $actor->id,
            'created_at' => $now,
            'updated_at' => $now,
        ], $entries);

        DB::transaction(function () use ($actor, $classroom, $term, $rows): void {
            foreach (array_chunk($rows, 200) as $chunk) {
                ReportHomeroomRecord::query()->upsert($chunk, ['classroom_id', 'student_id', 'term'], ['sick', 'permit', 'absent', 'note', 'updated_by', 'updated_at']);
            }
            $this->audit->record('report_homeroom.saved', $classroom, null, ['term' => $term->value, 'students' => count($rows)], $actor->id);
        });

        return count($rows);
    }

    public function lock(User $actor, Classroom $classroom, ReportTerm $term): ReportLock
    {
        $this->guardUnlocked($classroom, $term);
        $subjects = $this->subjects($classroom, $term);
        $pending = array_filter($subjects, fn (array $s): bool => ! $s['submitted']);

        if ($subjects === []) {
            throw ValidationException::withMessages(['lock' => 'Rombel ini belum punya penugasan mengajar.']);
        }
        if ($pending !== []) {
            throw ValidationException::withMessages(['lock' => 'Belum semua mapel mengirim nilai: '.implode(', ', array_column($pending, 'subject')).'.']);
        }

        return DB::transaction(function () use ($actor, $classroom, $term): ReportLock {
            $lock = ReportLock::query()->create([
                'classroom_id' => $classroom->id,
                'term' => $term->value,
                'locked_by' => $actor->id,
                'locked_at' => now(),
            ]);
            $this->audit->record('report.locked', $classroom, null, ['term' => $term->value], $actor->id);

            return $lock;
        });
    }

    public function unlock(User $actor, Classroom $classroom, ReportTerm $term): void
    {
        DB::transaction(function () use ($actor, $classroom, $term): void {
            $deleted = ReportLock::query()->where('classroom_id', $classroom->id)->where('term', $term->value)->delete();

            if ($deleted === 0) {
                throw ValidationException::withMessages(['lock' => 'Rapor rombel ini belum dikunci.']);
            }
            $this->audit->record('report.unlocked', $classroom, null, ['term' => $term->value], $actor->id);
        });
    }

    public function lockOf(Classroom $classroom, ReportTerm $term): ?ReportLock
    {
        return ReportLock::query()->with('locker:id,name')->where('classroom_id', $classroom->id)->where('term', $term->value)->first();
    }

    /**
     * @return EloquentCollection<int, TeachingAssignment>
     */
    public function assignments(Classroom $classroom): EloquentCollection
    {
        return TeachingAssignment::query()
            ->with(['subject:id,code,name,category,report_group,report_position', 'teacher:id,name'])
            ->where('classroom_id', $classroom->id)
            ->where('academic_year_id', $classroom->academic_year_id)
            ->get()
            ->sortBy(fn (TeachingAssignment $a): string => sprintf('%05d %s', $a->subject->report_position, mb_strtoupper($a->subject->name)))
            ->values();
    }

    private function guardUnlocked(Classroom $classroom, ReportTerm $term): void
    {
        if (ReportLock::query()->where('classroom_id', $classroom->id)->where('term', $term->value)->exists()) {
            throw ValidationException::withMessages(['lock' => 'Rapor rombel ini sudah dikunci. Buka kunci di Status Nilai untuk mengubah.']);
        }
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{sick: int, permit: int, absent: int}>
     */
    private function attendanceCounts(Classroom $classroom, ReportTerm $term, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $range = $this->attendanceRange($classroom, $term);
        $map = [AttendanceStatus::Sick->value => 'sick', AttendanceStatus::Excused->value => 'permit', AttendanceStatus::Absent->value => 'absent'];
        $counts = [];

        AttendanceDay::query()
            ->whereIn('student_id', $studentIds)
            ->whereBetween('school_date', [$range['from']->toDateString(), $range['to']->toDateString()])
            ->whereIn('status', array_keys($map))
            ->selectRaw('student_id, status, count(*) as total')
            ->groupBy('student_id', 'status')
            ->get()
            ->each(function (AttendanceDay $row) use (&$counts, $map): void {
                $key = $map[$row->status->value] ?? null;
                if ($key === null) {
                    return;
                }
                $counts[$row->student_id] ??= ['sick' => 0, 'permit' => 0, 'absent' => 0];
                $counts[$row->student_id][$key] = (int) $row->getAttribute('total');
            });

        return $counts;
    }
}
