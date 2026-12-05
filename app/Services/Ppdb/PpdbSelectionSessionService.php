<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
use App\Models\Guardian;
use App\Models\PpdbApplicant;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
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
            // Gelombang bertahap tetap bertahap: panitia boleh mengubah batas pilih sesi sampai pengumuman,
            // selama batas baru di masa depan (keputusan pemilik 2026-12-05). Pendaftar yang sudah gugur tidak dipulihkan.
            if ($locked->flow === PpdbFlow::Staged && $flow === PpdbFlow::Staged) {
                if ($locked->announced_at !== null) {
                    throw ValidationException::withMessages(['selection_booking_deadline' => 'Batas pilih sesi tidak dapat diubah setelah pengumuman.']);
                }
                if ($deadline === null || $deadline->lessThanOrEqualTo(CarbonImmutable::now(AppTimezone::name()))) {
                    throw ValidationException::withMessages(['selection_booking_deadline' => 'Batas pilih sesi wajib diisi dan harus di masa depan.']);
                }
                $before = $locked->only(['selection_booking_deadline']);
                $locked->forceFill(['selection_booking_deadline' => $deadline->setTimezone(AppTimezone::name())])->save();
                $this->audit->record('ppdb.booking_deadline_changed', $locked, $before, $locked->only(['selection_booking_deadline']), $actor->id);

                return $locked;
            }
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

    /**
     * Mengalihkan gelombang legacy yang sudah berpendaftar ke alur bertahap (T-2406, keputusan pemilik
     * 2026-12-05). Hanya untuk gelombang yang belum diumumkan, belum punya sesi, tanpa pendaftar yang
     * sudah dikonversi, dan tahun ajarannya belum dimulai. Data pendaftar tidak diubah; mereka
     * melanjutkan dari tahap yang sesuai statusnya (formulir belum/sudah lunas → pilih sesi).
     */
    public function switchLegacyWaveToStaged(PpdbWave $wave, CarbonImmutable $deadline, User $actor, string $reason): PpdbWave
    {
        return DB::transaction(function () use ($wave, $deadline, $actor, $reason): PpdbWave {
            $locked = PpdbWave::query()->with('academicYear')->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan pengalihan alur wajib diisi.']);
            }
            if ($locked->flow !== PpdbFlow::Legacy) {
                throw ValidationException::withMessages(['flow' => 'Gelombang ini sudah memakai alur bertahap.']);
            }
            if ($locked->announced_at !== null || $locked->selectionSessions()->exists()) {
                throw ValidationException::withMessages(['flow' => 'Gelombang yang sudah diumumkan atau sudah punya sesi tidak dapat dialihkan.']);
            }
            if ($locked->hasAcademicYearStarted()) {
                throw ValidationException::withMessages(['flow' => 'Tahun ajaran gelombang ini sudah dimulai.']);
            }
            if ($locked->applicants()->where('status', PpdbApplicant::CONVERTED)->exists()) {
                throw ValidationException::withMessages(['flow' => 'Gelombang yang pendaftarnya sudah menjadi siswa tidak dapat dialihkan.']);
            }
            $deadline = $deadline->setTimezone(AppTimezone::name());
            if ($deadline->lessThanOrEqualTo(CarbonImmutable::now(AppTimezone::name()))) {
                throw ValidationException::withMessages(['selection_booking_deadline' => 'Batas pilih sesi harus di masa depan.']);
            }

            $before = $locked->only(['flow', 'selection_booking_deadline']);
            $locked->forceFill(['flow' => PpdbFlow::Staged, 'selection_booking_deadline' => $deadline])->save();
            $this->audit->record('ppdb.flow_switched_to_staged', $locked, $before, [
                ...$locked->only(['flow', 'selection_booking_deadline']),
                'applicants' => $locked->applicants()->count(),
                'reason' => trim($reason),
            ], $actor->id);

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
        ?int $capacity = null,
    ): PpdbSelectionSession {
        return DB::transaction(function () use ($wave, $session, $startsAt, $endsAt, $isActive, $actor, $capacity): PpdbSelectionSession {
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

            if ($capacity !== null && ($capacity < 1 || ($locked->exists && PpdbApplicant::query()->where('selection_session_id', $locked->id)->whereNull('disqualified_at')->count() > $capacity))) {
                throw ValidationException::withMessages(['capacity' => 'Kuota harus positif dan tidak boleh kurang dari jumlah peserta terjadwal.']);
            }

            $before = $locked->exists ? $locked->only(['starts_at', 'ends_at', 'is_active', 'capacity']) : null;
            $locked->fill([
                'ppdb_wave_id' => $lockedWave->id,
                'starts_at' => $startsAt->setTimezone(AppTimezone::name()),
                'ends_at' => $endsAt->setTimezone(AppTimezone::name()),
                'is_active' => $isActive,
                'capacity' => $capacity ?? $locked->capacity,
            ])->save();
            $this->audit->record('ppdb.session_saved', $locked, $before, $locked->only([
                'ppdb_wave_id', 'starts_at', 'ends_at', 'is_active', 'capacity',
            ]), $actor->id);

            return $locked;
        });
    }

    public function book(PpdbApplicant $applicant, PpdbSelectionSession $session, User $actor): PpdbApplicant
    {
        return $this->assign($applicant, $session, $actor, null);
    }

    public function reschedule(PpdbApplicant $applicant, PpdbSelectionSession $session, string $reason, User $actor): PpdbApplicant
    {
        if (trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Alasan penjadwalan ulang wajib diisi, maksimal 1000 karakter.']);
        }

        return $this->assign($applicant, $session, $actor, trim($reason));
    }

    private function assign(PpdbApplicant $applicant, PpdbSelectionSession $session, User $actor, ?string $reason): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $session, $actor, $reason): PpdbApplicant {
            // Satu kunci gelombang menyerialkan pemesanan, ganti sesi, perubahan kuota, dan gugur.
            $wave = PpdbWave::query()->whereKey($applicant->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $locked = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $portal = app(PpdbPortalService::class);
            if ($reason !== null) {
                $this->authorize($wave, $actor);
            } else {
                $portal->assertCanAccessApplicant($locked, $actor);
            }
            $wave->loadMissing('academicYear');
            if ($wave->hasAcademicYearStarted()) {
                throw ValidationException::withMessages(['session' => 'Tahun ajaran sudah dimulai; sesi pendaftaran tidak dapat dipilih atau diubah.']);
            }
            $this->assertEditable($locked, $wave);
            $now = CarbonImmutable::now(AppTimezone::name());
            if ($locked->status !== PpdbApplicant::PAID || ($reason === null && ($wave->selection_booking_deadline === null || $now->gte($wave->selection_booking_deadline)))) {
                throw ValidationException::withMessages(['session' => 'Pemilihan sesi hanya setelah formulir lunas dan sebelum batas pilih sesi.']);
            }
            if ($reason !== null && $locked->selection_session_id === null) {
                throw ValidationException::withMessages(['session' => 'Penjadwalan ulang hanya untuk pendaftar yang sudah memilih sesi.']);
            }
            $target = PpdbSelectionSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($target->ppdb_wave_id !== $wave->id || ! $target->is_active || $target->starts_at->lte($now) || $target->capacity === null) {
                throw ValidationException::withMessages(['session' => 'Pilih sesi aktif berkuota yang belum dimulai pada gelombang ini.']);
            }
            if ($locked->selection_session_id === $target->id) {
                return $locked;
            }
            if (PpdbApplicant::query()->where('selection_session_id', $target->id)->whereNull('disqualified_at')->count() >= $target->capacity) {
                throw ValidationException::withMessages(['session' => 'Kuota sesi sudah penuh. Pilih sesi lain.']);
            }
            $before = $locked->only(['selection_session_id', 'selection_booked_at', 'selection_attendance', 'selection_attended_at']);
            $locked->forceFill([
                'selection_session_id' => $target->id, 'selection_booked_at' => $now,
                'selection_attendance' => SelectionAttendance::Scheduled, 'selection_attended_at' => null,
            ])->save();
            $this->audit->record($reason === null ? 'ppdb.session_booked' : 'ppdb.session_rescheduled', $locked, $before,
                [...$locked->only(['selection_session_id', 'selection_booked_at', 'selection_attendance', 'selection_attended_at']), 'reason' => $reason], $actor->id);
            $portal->notifyApplicantAndGuardian($locked, new PpdbStatusNotification(
                'Jadwal seleksi', 'Jadwal seleksi tercatat. Periksa jadwal di portal pendaftar.',
                route('student.home'), 'ppdb-session-'.$locked->id,
            ));

            return $locked;
        });
    }

    public function recordAttendance(PpdbApplicant $applicant, SelectionAttendance $attendance, User $actor): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $attendance, $actor): PpdbApplicant {
            $wave = PpdbWave::query()->whereKey($applicant->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $this->authorize($wave, $actor);
            $locked = PpdbApplicant::query()->with('selectionSession')->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked, $wave);
            $now = CarbonImmutable::now(AppTimezone::name());
            if ($attendance === SelectionAttendance::Scheduled || $locked->selectionSession === null || $locked->selectionSession->starts_at->gt($now)) {
                throw ValidationException::withMessages(['attendance' => 'Kehadiran hanya dapat dicatat setelah sesi terpilih dimulai.']);
            }
            if ($locked->selection_attendance === $attendance) {
                return $locked;
            }
            $before = $locked->only(['selection_attendance', 'selection_attended_at']);
            $locked->forceFill(['selection_attendance' => $attendance, 'selection_attended_at' => $attendance === SelectionAttendance::Present ? $now : null])->save();
            $this->audit->record('ppdb.attendance_recorded', $locked, $before, $locked->only(['selection_attendance', 'selection_attended_at']), $actor->id);

            return $locked;
        });
    }

    /**
     * Catat kehadiran beberapa peserta dalam satu transaksi.
     *
     * Setiap peserta tetap melewati aturan `recordAttendance`; transaksi luar
     * memastikan kegagalan satu peserta membatalkan seluruh batch.
     *
     * @param  list<int>  $applicantIds
     */
    public function recordAttendanceBulk(array $applicantIds, SelectionAttendance $attendance, User $actor): int
    {
        return DB::transaction(function () use ($applicantIds, $attendance, $actor): int {
            $applicants = PpdbApplicant::query()->whereKey($applicantIds)->orderBy('id')->get();
            if ($applicants->count() !== count($applicantIds)) {
                throw ValidationException::withMessages([
                    'applicant_ids' => 'Sebagian pendaftar tidak ditemukan.',
                ]);
            }

            $sessionId = $applicants->first()?->selection_session_id;
            foreach ($applicants as $applicant) {
                if ($applicant->selection_session_id !== $sessionId) {
                    throw ValidationException::withMessages([
                        'applicant_ids' => "{$applicant->name}: peserta harus berasal dari sesi yang sama.",
                    ]);
                }

                try {
                    $this->recordAttendance($applicant, $attendance, $actor);
                } catch (ValidationException $exception) {
                    $message = collect($exception->errors())->flatten()->first() ?? 'Kehadiran tidak dapat dicatat.';
                    throw ValidationException::withMessages([
                        'applicant_ids' => "{$applicant->name}: {$message}",
                    ]);
                }
            }

            return $applicants->count();
        });
    }

    private function assertEditable(PpdbApplicant $applicant, PpdbWave $wave): void
    {
        $applicant->assertNotDisqualified();
        if ($applicant->ppdb_wave_id !== $wave->id || $applicant->unit_id !== $wave->unit_id || $wave->flow !== PpdbFlow::Staged || $wave->announced_at !== null || $applicant->status === PpdbApplicant::CONVERTED || $applicant->decision !== 'pending') {
            throw ValidationException::withMessages(['session' => 'Jadwal hanya dapat diubah pada alur bertahap sebelum penilaian dan pengumuman.']);
        }
    }

    public function disqualifyUnbooked(): int
    {
        $total = 0;
        PpdbWave::query()->where('flow', PpdbFlow::Staged->value)
            ->where('selection_booking_deadline', '<=', CarbonImmutable::now(AppTimezone::name()))
            ->whereNull('announced_at')->orderBy('id')
            ->chunkById(100, function ($waves) use (&$total): void {
                foreach ($waves as $wave) {
                    PpdbApplicant::query()->where('ppdb_wave_id', $wave->id)->whereNull('selection_session_id')
                        ->whereNull('disqualified_at')->whereIn('status', [PpdbApplicant::REGISTERED, PpdbApplicant::PAID])
                        ->orderBy('id')->chunkById(100, function ($applicants) use ($wave, &$total): void {
                            $total += DB::transaction(function () use ($wave, $applicants): int {
                                $lockedWave = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
                                $now = CarbonImmutable::now(AppTimezone::name());
                                if ($lockedWave->flow !== PpdbFlow::Staged || $lockedWave->announced_at !== null || $lockedWave->selection_booking_deadline === null || $lockedWave->selection_booking_deadline->gt($now)) {
                                    return 0;
                                }
                                $eligible = PpdbApplicant::query()->with(['user', 'student.guardians.user'])
                                    ->where('ppdb_wave_id', $lockedWave->id)->whereKey($applicants->modelKeys())->whereNull('selection_session_id')
                                    ->whereNull('disqualified_at')->whereIn('status', [PpdbApplicant::REGISTERED, PpdbApplicant::PAID])
                                    ->orderBy('id')->lockForUpdate()->get();
                                $guardians = $eligible->isEmpty() ? new Collection : Guardian::query()->with('user')->get();
                                foreach ($eligible as $applicant) {
                                    $applicant->forceFill(['disqualified_at' => $now, 'disqualification_reason' => 'Tidak memilih sesi sampai batas waktu.'])->save();
                                    $this->audit->record('ppdb.disqualified', $applicant, null, $applicant->only(['disqualified_at', 'disqualification_reason']));
                                    app(PpdbPortalService::class)->notifyApplicantAndGuardian($applicant, new PpdbStatusNotification(
                                        'Pendaftaran gugur', 'Batas pemilihan sesi sudah lewat. Periksa status pendaftaran di portal.',
                                        route('student.home'), 'ppdb-disqualified-'.$applicant->id,
                                    ), $guardians);
                                }

                                return $eligible->count();
                            });
                        });
                }
            });

        return $total;
    }
}
