<?php

declare(strict_types=1);

namespace App\Services\Behavior;

use App\Models\CounselingSession;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Arsip catatan konseling (ADR-062): disembunyikan dengan alasan, tidak dihapus permanen. */
final class CounselingArchiveService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function archive(User $actor, CounselingSession $session, string $reason): void
    {
        DB::transaction(function () use ($actor, $session, $reason): void {
            $session->forceFill(['archived_by' => $actor->id, 'archive_reason' => trim($reason)])->save();
            $session->delete();
            $this->audit->record('counseling.archived', $session, null, ['student_id' => $session->student_id, 'reason' => $session->archive_reason], $actor->id);
        });
    }

    public function restore(User $actor, CounselingSession $session): void
    {
        DB::transaction(function () use ($actor, $session): void {
            $session->restore();
            $session->forceFill(['archived_by' => null, 'archive_reason' => null])->save();
            $this->audit->record('counseling.restored', $session, null, ['student_id' => $session->student_id], $actor->id);
        });
    }
}
