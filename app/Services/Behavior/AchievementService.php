<?php

declare(strict_types=1);

namespace App\Services\Behavior;

use App\Enums\BehaviorRecordStatus;
use App\Models\AcademicYear;
use App\Models\PointRule;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Prestasi siswa yang otomatis menjadi poin prestasi (ADR-036). */
class AchievementService
{
    public function __construct(
        private readonly BehaviorRecordService $records,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{student_id: int, title: string, level: string, rank: string, organizer?: ?string, achieved_on: string, note?: ?string}  $data
     */
    public function create(User $actor, array $data, ?UploadedFile $certificate): StudentAchievement
    {
        $year = AcademicYear::query()->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['student_id' => 'Belum ada tahun ajaran aktif.']);
        $student = Student::query()->findOrFail($data['student_id']);

        $code = "PRS-{$data['level']}-{$data['rank']}";
        $rule = PointRule::query()
            ->active()
            ->where('code', $code)
            ->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $student->unit_id))
            ->orderByRaw('unit_id is null')
            ->first();

        return DB::transaction(function () use ($actor, $data, $certificate, $year, $student, $rule): StudentAchievement {
            $title = trim($data['title']);
            $label = StudentAchievement::RANKS[$data['rank']].' '.$title.' (tingkat '.StudentAchievement::LEVELS[$data['level']].')';

            $record = $rule === null ? null : $this->records->recordMany(
                actor: $actor,
                studentIds: [$student->id],
                rule: $rule,
                occurredOn: $data['achieved_on'],
                note: $label,
                evidence: $certificate,
                academicYear: $year,
            )->first();

            return StudentAchievement::query()->create([
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'title' => $title,
                'level' => $data['level'],
                'rank' => $data['rank'],
                'organizer' => isset($data['organizer']) && trim($data['organizer']) !== '' ? trim($data['organizer']) : null,
                'achieved_on' => $data['achieved_on'],
                'certificate_path' => $record?->evidence_path,
                'note' => isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null,
                'behavior_record_id' => $record?->id,
                'recorded_by' => $actor->id,
            ]);
        });
    }

    /** Menghapus prestasi sekaligus membatalkan poinnya. */
    /**
     * Arsipkan prestasi (ADR-061): poinnya dibatalkan lewat entri pembalik, datanya tetap tersimpan
     * beserta alasan dan pengarsip.
     */
    public function archive(User $actor, StudentAchievement $achievement, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan pengarsipan wajib diisi.']);
        }
        DB::transaction(function () use ($actor, $achievement, $reason): void {
            $locked = StudentAchievement::query()->whereKey($achievement->id)->lockForUpdate()->firstOrFail();
            $record = $locked->behaviorRecord;
            if ($record !== null && $record->status === BehaviorRecordStatus::Active) {
                $this->records->void($actor, $record, 'Prestasi diarsipkan: '.$reason);
            }
            $locked->forceFill(['archived_by' => $actor->id, 'archive_reason' => $reason])->save();
            $locked->delete();
            $this->audit->record('achievement.archived', $locked, null, ['reason' => $reason], $actor->id);
        });
    }
}
