<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\NotificationCategory;
use App\Enums\PpdbFlow;
use App\Models\Guardian;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Notifications\PpdbStatusNotification;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PpdbReregistrationPolicy
{
    public const string QUOTA_FULL = 'Kuota terpenuhi';

    public const string AFTER_DEADLINE = 'Lewat batas akhir daftar ulang';

    public function __construct(private readonly AuditLogger $audit) {}

    public function pastFinalDate(PpdbWave $wave, CarbonImmutable $at): bool
    {
        return $wave->reregistration_final_on !== null
            && $at->setTimezone(PpdbInterviewCalendar::TIMEZONE)->toDateString() > $wave->reregistration_final_on->toDateString();
    }

    /** Dipanggil dengan kunci baris gelombang. */
    public function rejectionReason(PpdbWave $wave, PpdbEntranceBill $bill, CarbonImmutable $paidAt): ?string
    {
        if ($wave->reregistration_final_on === null) {
            return null;
        }
        if ($this->pastFinalDate($wave, $paidAt)) {
            return self::AFTER_DEADLINE;
        }
        if ($paidAt->gt($bill->due_at) && $this->occupiedSeats($wave, CarbonImmutable::now(PpdbInterviewCalendar::TIMEZONE)) >= $wave->quota) {
            return self::QUOTA_FULL;
        }

        return null;
    }

    public function disqualifyOutstanding(): int
    {
        $count = 0;
        PpdbWave::query()
            ->where('flow', PpdbFlow::Staged->value)
            ->whereNotNull('reregistration_final_on')
            // ADR-060: pengumuman per pendaftar; cukup gelombang yang sudah punya tagihan daftar ulang.
            ->whereHas('applicants', fn (Builder $query) => $query->whereHas('entranceBill'))
            ->select('id')
            ->chunkById(100, function ($waves) use (&$count): void {
                foreach ($waves as $wave) {
                    $count += DB::transaction(function () use ($wave): int {
                        $locked = PpdbWave::query()->lockForUpdate()->findOrFail($wave->id);

                        return $this->disqualifyLocked($locked);
                    }, 3);
                }
            });

        return $count;
    }

    /** Dipanggil dalam transaksi yang memegang kunci gelombang. */
    public function disqualifyLocked(PpdbWave $wave): int
    {
        if ($wave->reregistration_final_on === null || $wave->flow !== PpdbFlow::Staged) {
            return 0;
        }
        $now = CarbonImmutable::now(PpdbInterviewCalendar::TIMEZONE);
        $afterDeadline = $this->pastFinalDate($wave, $now);
        if (! $afterDeadline && $this->occupiedSeats($wave, $now) < $wave->quota) {
            return 0;
        }

        $reason = $afterDeadline ? self::AFTER_DEADLINE : self::QUOTA_FULL;
        $applicants = $this->billApplicants($wave)
            ->whereNull('ppdb_entrance_bills.paid_at')
            ->when(! $afterDeadline, fn (Builder $query) => $query->where('ppdb_entrance_bills.due_at', '<', $now))
            ->orderBy('ppdb_applicants.id')
            ->lockForUpdate()
            ->with(['user', 'student.guardians.user'])
            ->get(['ppdb_applicants.*']);

        if ($applicants->isEmpty()) {
            return 0;
        }
        $guardians = Guardian::query()->with('user')->get();
        $portal = app(PpdbPortalService::class);
        foreach ($applicants as $applicant) {
            $applicant->forceFill(['disqualified_at' => $now, 'disqualification_reason' => $reason])->save();
            $this->audit->record('ppdb.reregistration_disqualified', $applicant, null, [
                'disqualified_at' => $now,
                'disqualification_reason' => $reason,
            ], null);
            $portal->notifyApplicantAndGuardian($applicant, new PpdbStatusNotification(
                'Pendaftaran PPDB gugur',
                "Pendaftaran {$applicant->name} dinyatakan gugur. {$reason}.",
                route('student.portal.billing'),
                'ppdb-reregistration-disqualified-'.$applicant->id,
                NotificationCategory::Billing,
            ), $guardians);
        }

        return $applicants->count();
    }

    private function occupiedSeats(PpdbWave $wave, CarbonImmutable $now): int
    {
        // Pembacaan berkunci tetap melihat pelunasan terbaru bila transaksi gateway sudah memiliki snapshot.
        $occupied = $this->billApplicants($wave)->where(function (Builder $query) use ($now): void {
            $query->whereNotNull('ppdb_entrance_bills.paid_at')->orWhere('ppdb_entrance_bills.due_at', '>=', $now);
        })->toBase()->lockForUpdate()->pluck('ppdb_applicants.id')->all();

        return count($occupied);
    }

    /** @return Builder<PpdbApplicant> */
    private function billApplicants(PpdbWave $wave): Builder
    {
        return PpdbApplicant::query()
            ->join('ppdb_entrance_bills', 'ppdb_entrance_bills.ppdb_applicant_id', '=', 'ppdb_applicants.id')
            ->where('ppdb_applicants.ppdb_wave_id', $wave->id)
            ->where('ppdb_applicants.decision', 'passed')
            ->whereNull('ppdb_applicants.disqualified_at')
            ->whereNull('ppdb_entrance_bills.voided_at');
    }
}
