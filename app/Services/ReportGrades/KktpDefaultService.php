<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Models\ReportKktpDefault;
use App\Models\Subject;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Nilai KKTP bawaan per mapel per tingkat (rapor-sts FR-RAP-02). Nilai kosong menghapus baris.
 */
final class KktpDefaultService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{subject_id: int, grade: string, kktp: int|null}>  $entries
     * @return int jumlah baris terisi
     */
    public function save(User $actor, int $unitId, array $entries): int
    {
        $subjectIds = Subject::query()->where('unit_id', $unitId)->pluck('id')->flip();
        foreach ($entries as $entry) {
            abort_unless($subjectIds->has($entry['subject_id']), 422);
        }

        return DB::transaction(function () use ($actor, $unitId, $entries): int {
            $saved = 0;
            foreach ($entries as $entry) {
                $key = ['subject_id' => $entry['subject_id'], 'grade' => $entry['grade']];
                if ($entry['kktp'] === null) {
                    ReportKktpDefault::query()->where($key)->delete();

                    continue;
                }
                ReportKktpDefault::query()->updateOrCreate($key, ['kktp' => $entry['kktp'], 'updated_by' => $actor->id]);
                $saved++;
            }
            $this->audit->record('report_kktp.saved', 'report_kktp_defaults', null, ['unit_id' => $unitId, 'filled' => $saved], $actor->id);

            return $saved;
        });
    }
}
