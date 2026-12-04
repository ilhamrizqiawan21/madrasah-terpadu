<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PpdbSelectionSessionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function configureFlow(PpdbWave $wave, PpdbFlow $flow, ?CarbonImmutable $deadline, User $actor): PpdbWave
    {
        return DB::transaction(function () use ($wave, $flow, $deadline, $actor): PpdbWave {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->announced_at !== null || $locked->applicants()->exists() || $locked->selectionSessions()->exists()) {
                throw ValidationException::withMessages(['flow' => 'Alur hanya dapat diatur sebelum ada sesi, pendaftar, atau pengumuman.']);
            }
            if ($flow === PpdbFlow::Staged && $deadline === null) {
                throw ValidationException::withMessages(['selection_booking_deadline' => 'Batas pilih sesi wajib diisi untuk alur bertahap.']);
            }
            $before = $locked->only(['flow', 'selection_booking_deadline']);
            $locked->fill([
                'flow' => $flow,
                'selection_booking_deadline' => $flow === PpdbFlow::Staged ? $deadline->setTimezone(AppTimezone::name()) : null,
            ])->save();
            $this->audit->record('ppdb.flow_configured', $locked, $before, $locked->only(['flow', 'selection_booking_deadline']), $actor->id);

            return $locked;
        });
    }

    private function authorize(PpdbWave $wave, User $actor): void
    {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak mengelola sesi seleksi di unit ini.');
        }
    }

    public function save(
        PpdbWave $wave,
        ?PpdbSelectionSession $session,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        bool $isActive,
        User $actor,
    ): PpdbSelectionSession {
        return DB::transaction(function () use ($wave, $session, $startsAt, $endsAt, $isActive, $actor): PpdbSelectionSession {
            $lockedWave = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($lockedWave, $actor);

            if (! $endsAt->gt($startsAt)) {
                throw ValidationException::withMessages(['ends_at' => 'Jam selesai harus sesudah jam mulai.']);
            }

            $locked = $session === null
                ? new PpdbSelectionSession
                : PpdbSelectionSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->exists && $locked->ppdb_wave_id !== $lockedWave->id) {
                throw ValidationException::withMessages(['session' => 'Sesi seleksi harus milik gelombang yang dipilih.']);
            }

            $before = $locked->exists ? $locked->only(['starts_at', 'ends_at', 'is_active']) : null;
            $locked->fill([
                'ppdb_wave_id' => $lockedWave->id,
                'starts_at' => $startsAt->setTimezone(AppTimezone::name()),
                'ends_at' => $endsAt->setTimezone(AppTimezone::name()),
                'is_active' => $isActive,
            ])->save();
            $this->audit->record('ppdb.session_saved', $locked, $before, $locked->only([
                'ppdb_wave_id', 'starts_at', 'ends_at', 'is_active',
            ]), $actor->id);

            return $locked;
        });
    }
}
