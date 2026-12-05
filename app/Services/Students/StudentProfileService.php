<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\Domain\Attendance\AttendanceClassifier;
use App\Enums\AttendanceStatus;
use App\Enums\BehaviorRecordStatus;
use App\Enums\CharacterReviewStatus;
use App\Enums\ExamResultStatus;
use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Enums\PointCategory;
use App\Models\AcademicYear;
use App\Models\AttendanceDay;
use App\Models\BehaviorRecord;
use App\Models\CharacterReview;
use App\Models\DisciplineFollowup;
use App\Models\Enrollment;
use App\Models\ExamResult;
use App\Models\Guardian;
use App\Models\HabitLog;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Services\Character\CharacterReportService;
use App\Services\Features\FeatureFlags;
use App\Services\Quran\MemorizationProgressService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Profil siswa terpadu untuk staf (mockup 03). Hanya-baca; bagian modul yang dimatikan bernilai null.
 */
final class StudentProfileService
{
    public function __construct(
        private readonly FeatureFlags $features,
        private readonly MemorizationProgressService $memorization,
        private readonly CharacterReportService $character,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Student $student): array
    {
        $tz = AttendanceClassifier::BUSINESS_TIMEZONE;
        $now = CarbonImmutable::now($tz);
        $year = AcademicYear::query()->where('is_active', true)->first();
        $student->load(['unit:id,code,name', 'guardians', 'enrollments.classroom:id,name', 'enrollments.academicYear:id,name,semester,is_active']);

        $current = $student->enrollments->firstWhere('academic_year_id', $year?->id);

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nickname' => $student->nickname,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'gender' => $student->gender->label(),
                'birth' => trim(($student->birth_place ?? '').($student->birth_date !== null ? ', '.$student->birth_date->translatedFormat('j F Y') : ''), ', '),
                'address' => $student->address,
                'status' => $student->status->value,
                'status_label' => $student->status->label(),
                'unit' => $student->unit->code,
                'unit_name' => $student->unit->name,
                'classroom' => $current?->classroom->name,
                'photo_url' => $student->photo_path !== null ? route('admin.students.photo', $student) : null,
            ],
            'guardians' => array_values($student->guardians->map(fn (Guardian $g): array => [
                'name' => $g->name,
                'phone' => $g->phone,
                'relation' => $g->relation->label(),
                'is_primary' => (bool) $g->getRelation('link')->getAttribute('is_primary'),
            ])->all()),
            'enrollments' => array_values($student->enrollments
                ->sortByDesc('academic_year_id')
                ->map(fn (Enrollment $e): array => [
                    'year' => $e->academicYear->name.' '.$e->academicYear->semester->label(),
                    'classroom' => $e->classroom->name,
                    'is_active' => $e->academicYear->is_active,
                ])->all()),
            'attendance' => $this->features->enabled(Feature::Attendance) ? $this->attendance($student, $now) : null,
            'behavior' => $this->features->enabled(Feature::Behavior) && $year !== null ? $this->behavior($student, $year) : null,
            'behavior_history' => $this->features->enabled(Feature::Behavior) ? $this->behaviorHistory($student) : [],
            'habits' => $this->features->enabled(Feature::Habits) ? $this->habits($student, $now) : null,
            'quran' => $this->features->enabled(Feature::Quran) ? $this->memorization->progressForStudent($student, $year) : null,
            'character' => $this->features->enabled(Feature::Attitude) ? $this->characterSection($student) : null,
            'exams' => $this->features->enabled(Feature::Cbt) ? $this->exams($student) : null,
            'family' => [
                'family_card_number' => $student->family_card_number,
                'religion' => $student->religion,
                'father_name' => $student->father_name,
                'father_occupation' => $student->father_occupation,
                'mother_name' => $student->mother_name,
                'mother_occupation' => $student->mother_occupation,
            ],
            'siblings' => $this->siblings($student),
        ];
    }

    /**
     * Saudara = siswa lain yang berbagi wali (menggantikan "Tambah Kerabat" manual aplikasi lama).
     *
     * @return list<array{id: int, name: string, nis: string, unit: string, status: string}>
     */
    private function siblings(Student $student): array
    {
        $guardianIds = $student->guardians->pluck('id')->all();
        if ($guardianIds === []) {
            return [];
        }

        return array_values(Student::query()
            ->with('unit:id,code')
            ->whereKeyNot($student->id)
            ->whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $guardianIds))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'unit_id', 'name', 'nis', 'status'])
            ->map(fn (Student $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'nis' => $s->nis,
                'unit' => $s->unit->code,
                'status' => $s->status->label(),
            ])
            ->all());
    }

    /**
     * Rincian tagihan siswa (tab "Rincian Biaya & Status Tagihan" aplikasi lama). Tagihan batal tidak dihitung.
     *
     * @return array{total: int, paid: int, remaining: int, items: list<array{id: int, description: string, due_date: string, amount: int, paid: int, remaining: int, status: string, status_label: string}>}
     */
    public function billing(Student $student): array
    {
        $invoices = Invoice::query()
            ->where('student_id', $student->id)
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();

        $items = $invoices->map(fn (Invoice $i): array => [
            'id' => $i->id,
            'description' => $i->description,
            'due_date' => $i->due_date->toDateString(),
            'amount' => $i->amount + $i->adjustment_total,
            'paid' => $i->paid_total,
            'remaining' => $i->remaining(),
            'status' => $i->status->value,
            'status_label' => $i->status->label(),
        ]);

        return [
            'total' => (int) $items->sum('amount'),
            'paid' => (int) $items->sum('paid'),
            'remaining' => (int) $items->sum('remaining'),
            'items' => array_values($items->take(24)->all()),
        ];
    }

    /**
     * @return array{month: string, counts: array<string, int>, days: list<array{date: string, status: string, label: string, in: string|null, out: string|null}>}
     */
    private function attendance(Student $student, CarbonImmutable $now): array
    {
        $tz = AttendanceClassifier::BUSINESS_TIMEZONE;
        $days = AttendanceDay::query()
            ->where('student_id', $student->id)
            ->whereDate('school_date', '>=', $now->startOfMonth()->toDateString())
            ->whereDate('school_date', '<=', $now->toDateString())
            ->orderBy('school_date')
            ->get();

        $counts = array_fill_keys(array_map(fn (AttendanceStatus $s): string => $s->value, AttendanceStatus::cases()), 0);

        foreach ($days as $day) {
            $counts[$day->status->value]++;
        }

        return [
            'month' => $now->translatedFormat('F Y'),
            'counts' => $counts,
            'days' => array_values($days->map(fn (AttendanceDay $d): array => [
                'date' => $d->school_date->toDateString(),
                'status' => $d->status->value,
                'label' => $d->status->label(),
                'in' => $d->checked_in_at?->setTimezone($tz)->format('H.i'),
                'out' => $d->checked_out_at?->setTimezone($tz)->format('H.i'),
            ])->all()),
        ];
    }

    /**
     * Poin dihitung dari catatan aktif tahun ini (bukan saldo; penukaran reward tidak mengurangi).
     *
     * @return array{merit: int, violation: int, records: list<array{id: int, date: string, rule: string, category: string, category_label: string, points: int, voided: bool}>}
     */
    private function behavior(Student $student, AcademicYear $year): array
    {
        $records = BehaviorRecord::query()
            ->with('pointRule:id,name')
            ->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get();

        $active = $records->where('status', BehaviorRecordStatus::Active);

        return [
            'merit' => (int) $active->filter(fn (BehaviorRecord $r): bool => $r->category !== PointCategory::Violation)->sum('points'),
            'violation' => (int) $active->filter(fn (BehaviorRecord $r): bool => $r->category === PointCategory::Violation)->sum('points'),
            'records' => array_values($records->take(15)->map(fn (BehaviorRecord $r): array => [
                'id' => $r->id,
                'date' => $r->occurred_on->toDateString(),
                'rule' => $r->pointRule->name,
                'category' => $r->category->value,
                'category_label' => $r->category->label(),
                'points' => $r->points,
                'voided' => $r->status === BehaviorRecordStatus::Voided,
            ])->all()),
        ];
    }

    /**
     * Arsip perilaku dari tahun ke tahun (ADR-062): satu baris per tahun ajaran yang punya catatan,
     * prestasi, atau tindak lanjut. Catatan yang dibatalkan tidak dihitung ke poin.
     *
     * @return list<array{year_id: int, year: string, is_active: bool, merit: int, violation: int, records: int, voided: int, achievements: int, followups: list<array{action: string, points: int, status: string, note: string|null, done_at: string|null}>}>
     */
    private function behaviorHistory(Student $student): array
    {
        $records = BehaviorRecord::query()->where('student_id', $student->id)->get(['academic_year_id', 'category', 'points', 'status'])->groupBy('academic_year_id');
        $followups = DisciplineFollowup::query()->with('threshold:id,action_name,points')
            ->where('student_id', $student->id)->orderBy('triggered_at')->get()->groupBy('academic_year_id');
        $achievements = StudentAchievement::query()->withTrashed()->where('student_id', $student->id)
            ->whereNotNull('academic_year_id')->get(['academic_year_id'])->countBy('academic_year_id');
        $yearIds = $records->keys()->merge($followups->keys())->merge($achievements->keys())->unique()->all();

        return array_values(AcademicYear::query()->whereIn('id', $yearIds)->orderByDesc('starts_on')->orderByDesc('id')->get()
            ->map(function (AcademicYear $year) use ($records, $followups, $achievements): array {
                /** @var Collection<int, BehaviorRecord> $rows */
                $rows = $records->get($year->id, new Collection);
                $active = $rows->where('status', BehaviorRecordStatus::Active);

                return [
                    'year_id' => $year->id,
                    'year' => $year->label(),
                    'is_active' => $year->is_active,
                    'merit' => (int) $active->filter(fn (BehaviorRecord $r): bool => $r->category !== PointCategory::Violation)->sum('points'),
                    'violation' => (int) $active->filter(fn (BehaviorRecord $r): bool => $r->category === PointCategory::Violation)->sum('points'),
                    'records' => $active->count(),
                    'voided' => $rows->count() - $active->count(),
                    'achievements' => (int) $achievements->get($year->id, 0),
                    'followups' => array_values($followups->get($year->id, new Collection)
                        ->map(fn (DisciplineFollowup $f): array => [
                            'action' => $f->threshold->action_name,
                            'points' => $f->threshold->points,
                            'status' => $f->status,
                            'note' => $f->note,
                            'done_at' => $f->done_at?->toDateString(),
                        ])->all()),
                ];
            })->all());
    }

    /**
     * @return array{verified: int, pending: int, rejected: int, days_logged: int}
     */
    private function habits(Student $student, CarbonImmutable $now): array
    {
        $logs = HabitLog::query()
            ->where('student_id', $student->id)
            ->whereDate('log_date', '>=', $now->startOfMonth()->toDateString())
            ->where('done', true)
            ->get(['id', 'log_date', 'verification']);

        return [
            'verified' => $logs->where('verification', 'verified')->count(),
            'pending' => $logs->where('verification', 'pending')->count(),
            'rejected' => $logs->where('verification', 'rejected')->count(),
            'days_logged' => $logs->map(fn (HabitLog $l): string => $l->log_date->toDateString())->unique()->count(),
        ];
    }

    /**
     * @return array{status: string, status_label: string, semester: string, dimensions: list<array{name: string, level: string|null, level_label: string, description: string|null}>}|null
     */
    private function characterSection(Student $student): ?array
    {
        $review = CharacterReview::query()
            ->with('academicYear')
            ->whereHas('assessments', fn ($q) => $q->where('student_id', $student->id))
            ->orderByDesc('academic_year_id')
            ->first();

        if ($review === null) {
            return null;
        }

        return [
            'status' => $review->status->value,
            'status_label' => $review->status === CharacterReviewStatus::Approved ? 'Disetujui' : $review->status->label(),
            'semester' => $review->academicYear->name.' '.$review->academicYear->semester->label(),
            'dimensions' => $this->character->rows($review, $student->id)[0]['dimensions'] ?? [],
        ];
    }

    /**
     * @return list<array{title: string, subject: string, score: int, date: string}>
     */
    private function exams(Student $student): array
    {
        return array_values(ExamResult::query()
            ->with('session.exam.subject')
            ->where('status', ExamResultStatus::Final->value)
            ->whereHas('session', fn ($q) => $q->where('student_id', $student->id))
            ->orderByDesc('computed_at')
            ->limit(10)
            ->get()
            ->map(fn (ExamResult $r): array => [
                'title' => $r->session->exam->title,
                'subject' => $r->session->exam->subject->name,
                'score' => $r->score,
                'date' => $r->computed_at->toIso8601String(),
            ])->all());
    }
}
