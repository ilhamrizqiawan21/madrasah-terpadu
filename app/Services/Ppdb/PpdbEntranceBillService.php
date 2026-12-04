<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PpdbEntranceBillService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function configureFee(PpdbWave $wave, int $amount, User $actor, ?int $maleAmount = null, ?int $femaleAmount = null): PpdbWave
    {
        return DB::transaction(function () use ($wave, $amount, $actor, $maleAmount, $femaleAmount): PpdbWave {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->flow !== PpdbFlow::Staged || $locked->announced_at !== null || $amount <= 0) {
                throw ValidationException::withMessages(['entrance_fee' => 'Nominal uang pangkal harus positif dan hanya dapat diatur sebelum pengumuman alur bertahap.']);
            }
            if (($maleAmount !== null && $maleAmount <= 0) || ($femaleAmount !== null && $femaleAmount <= 0)) {
                throw ValidationException::withMessages(['entrance_fee' => 'Nominal uang pangkal harus positif.']);
            }
            $fields = ['entrance_fee', 'entrance_fee_male', 'entrance_fee_female'];
            $before = $locked->only($fields);
            $locked->forceFill(['entrance_fee' => $amount, 'entrance_fee_male' => $maleAmount, 'entrance_fee_female' => $femaleAmount])->save();
            $this->audit->record('ppdb.entrance_fee_configured', $locked, $before, $locked->only($fields), $actor->id);

            return $locked;
        });
    }

    /** Dipanggil dalam transaksi pengumuman atau koreksi kelulusan; kunci gelombang selalu lebih dulu. */
    public function issueForWave(PpdbWave $wave, User $actor): int
    {
        return DB::transaction(function () use ($wave, $actor): int {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->flow !== PpdbFlow::Staged) {
                return 0;
            }
            $locked->loadMissing('academicYear');
            if ($locked->hasAcademicYearStarted()) {
                return 0;
            }
            if ($locked->announced_at === null) {
                throw ValidationException::withMessages(['wave' => 'Uang pangkal hanya ditagihkan setelah hasil diumumkan.']);
            }
            $eligible = PpdbApplicant::query()->where('ppdb_wave_id', $locked->id)
                ->where('decision', 'passed')->whereNull('disqualified_at')->whereDoesntHave('entranceBill');
            if ($locked->entrance_fee === null && $eligible->exists()) {
                throw ValidationException::withMessages(['entrance_fee' => 'Atur nominal uang pangkal sebelum mengumumkan pendaftar lulus.']);
            }
            if ($locked->entrance_fee_due_at === null) {
                $locked->forceFill(['entrance_fee_due_at' => $locked->announced_at->setTimezone(AppTimezone::name())->addMonthNoOverflow()])->save();
            }
            $count = 0;
            $eligible->orderBy('id')->lockForUpdate()->chunkById(100, function ($applicants) use ($locked, $actor, &$count): void {
                foreach ($applicants as $applicant) {
                    $bill = PpdbEntranceBill::query()->create([
                        'ppdb_applicant_id' => $applicant->id, 'amount' => (match ($applicant->gender) {
                            'L' => $locked->entrance_fee_male,
                            'P' => $locked->entrance_fee_female,
                            default => null,
                        }) ?? $locked->entrance_fee,
                        'issued_at' => CarbonImmutable::now(AppTimezone::name()), 'due_at' => $locked->entrance_fee_due_at,
                    ]);
                    $this->audit->record('ppdb.entrance_bill_issued', $bill, null, $bill->only(['ppdb_applicant_id', 'amount', 'issued_at', 'due_at']), $actor->id);
                    $count++;
                }
            });

            return $count;
        });
    }

    public function forApplicant(PpdbApplicant $applicant, User $actor): ?PpdbEntranceBill
    {
        $fresh = PpdbApplicant::query()->with('wave')->whereKey($applicant->id)->firstOrFail();
        app(PpdbPortalService::class)->assertCanAccessApplicant($fresh, $actor);
        if ($fresh->wave->flow !== PpdbFlow::Staged || $fresh->wave->announced_at === null || $fresh->decision !== 'passed' || $fresh->disqualified_at !== null) {
            return null;
        }

        return $fresh->entranceBill()->first();
    }

    /** @return array{id: int, amount: int, issued_at: string, due_at: string, paid_at: string|null, overdue: bool}|null */
    public function summaryForApplicant(PpdbApplicant $applicant, User $actor): ?array
    {
        $bill = $this->forApplicant($applicant, $actor);

        return $bill === null ? null : [
            'id' => $bill->id, 'amount' => $bill->amount, 'issued_at' => $bill->issued_at->toIso8601String(),
            'due_at' => $bill->due_at->toIso8601String(), 'paid_at' => $bill->paid_at?->toIso8601String(), 'overdue' => $bill->isOverdue(),
        ];
    }

    private function authorize(PpdbWave $wave, User $actor): void
    {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak mengelola tagihan uang pangkal di unit ini.');
        }
    }
}
