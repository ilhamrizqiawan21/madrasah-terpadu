<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ExamSession;
use App\Services\Cbt\ExamScoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Antrean: menilai satu sesi ujian CBT setelah siswa mengumpulkan atau waktu habis.
 *
 * Penilaian dijalankan di antrean agar penutupan ratusan sesi sekaligus tidak membuat
 * server lambat (ADR-020). Logika nilai ada di ExamScoringService; job ini hanya pemicu,
 * dan aman dijalankan ulang.
 */
class ScoreExamSession implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $examSessionId) {}

    public function handle(ExamScoringService $scoringService): void
    {
        $session = ExamSession::query()->find($this->examSessionId);
        if (! $session instanceof ExamSession) {
            return;
        }

        $scoringService->scoreSession($session);
    }
}
