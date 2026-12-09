<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Academic\TeachingSessionService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Mencatat otomatis "hadir mengajar" untuk JP terjadwal yang sudah lewat (ADR-077). Idempoten.
 */
#[Signature('teaching-sessions:auto-record {--month= : Bulan Y-m; bawaan bulan ini dan bulan lalu}')]
#[Description('Catat otomatis hadir mengajar untuk JP terjadwal yang sudah lewat')]
class AutoRecordTeachingSessions extends Command
{
    public function handle(TeachingSessionService $sessions): int
    {
        $month = $this->option('month');
        $now = CarbonImmutable::now(AppTimezone::name());
        $periods = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? [CarbonImmutable::parse($month.'-01', AppTimezone::name())]
            : [$now->startOfMonth(), $now->subMonthNoOverflow()->startOfMonth()];

        $total = 0;
        foreach ($periods as $period) {
            $total += $sessions->autoRecord($period);
        }
        $this->info("{$total} JP dicatat otomatis.");

        return self::SUCCESS;
    }
}
