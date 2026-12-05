<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\SelectionAttendance;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PpdbSelectionSessionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PpdbInterviewCalendar $calendar,
    ) {}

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
     * Simpan pengaturan wawancara otomatis gelombang (ADR-058): jam per hari kerja, kuota per jam,
     * dan panjang jendela pilih. Berlaku untuk pilihan berikutnya; peserta yang sudah terjadwal tetap.
     * Kuota jadwal mendatang pada jam tetap ikut disesuaikan agar layar panitia dan portal sama.
     *
     * @param  array<int, list<string>>  $hours  Hari ISO 1–5 → jam mulai "HH:00".
     */
    public function configureInterview(PpdbWave $wave, array $hours, int $capacity, int $windowDays, User $actor): PpdbWave
    {
        return DB::transaction(function () use ($wave, $hours, $capacity, $windowDays, $actor): PpdbWave {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
            $this->authorize($locked, $actor);
            if ($locked->flow !== PpdbFlow::Staged || $locked->announced_at !== null) {
                throw ValidationException::withMessages(['hours' => 'Pengaturan wawancara hanya untuk gelombang bertahap yang belum diumumkan.']);
            }

            $clean = [];
            foreach (range(1, 5) as $day) {
                $times = array_values(array_unique(array_map('strval', $hours[$day] ?? [])));
                foreach ($times as $time) {
                    if (preg_match('/^(0[6-9]|1[0-6]):00$/', $time) !== 1) {
                        throw ValidationException::withMessages(['hours' => 'Jam wawancara harus jam bulat antara 06.00 dan 16.00.']);
                    }
                }
                sort($times);
                $clean[$day] = $times;
            }
            if (array_filter($clean) === []) {
                throw ValidationException::withMessages(['hours' => 'Pilih minimal satu jam wawancara.']);
            }
            if ($capacity < 1 || $capacity > 50) {
                throw ValidationException::withMessages(['capacity' => 'Kuota per jam antara 1 dan 50 peserta.']);
            }
            if ($windowDays < 1 || $windowDays > 15) {
                throw ValidationException::withMessages(['window_days' => 'Lama waktu memilih antara 1 dan 15 hari kerja.']);
            }

            $before = $locked->interviewSettings();
            $locked->forceFill([
                'interview_hours' => $clean,
                'interview_capacity' => $capacity,
                'interview_window_days' => $windowDays,
            ])->save();
            $after = $locked->interviewSettings();

            $now = CarbonImmutable::now(AppTimezone::name());
            $synced = 0;
            foreach ($locked->selectionSessions()->where('starts_at', '>', $now)->get() as $session) {
                $local = $session->starts_at->setTimezone(PpdbInterviewCalendar::TIMEZONE);
                $fixed = in_array($local->format('H:i'), $this->calendar->hours($locked, $local), true);
                if ($fixed && $session->capacity !== $capacity) {
                    $session->forceFill(['capacity' => $capacity])->save();
                    $synced++;
                }
            }

            unset($before['duration_minutes'], $after['duration_minutes']);
            $this->audit->record('ppdb.interview_configured', $locked, $before, [...$after, 'synced_sessions' => $synced], $actor->id);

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

    public function book(PpdbApplicant $applicant, string $date, string $time, User $actor): PpdbApplicant
    {
        return $this->assign($applicant, [$date, $time], $actor, null);
    }

    /** @param  PpdbSelectionSession|array{string, string}  $slot */
    public function place(PpdbApplicant $applicant, PpdbSelectionSession|array $slot, string $reason, User $actor): PpdbApplicant
    {
        return $this->assign($applicant, $slot, $actor, $this->validatedReason($reason), placing: true);
    }

    /** @param  PpdbSelectionSession|array{string, string}  $slot */
    public function reschedule(PpdbApplicant $applicant, PpdbSelectionSession|array $slot, string $reason, User $actor): PpdbApplicant
    {
        return $this->assign($applicant, $slot, $actor, $this->validatedReason($reason));
    }

    private function validatedReason(string $reason): string
    {
        if (trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Alasan penjadwalan wajib diisi, maksimal 1000 karakter.']);
        }

        return trim($reason);
    }

    /** @param  PpdbSelectionSession|array{string, string}  $slot */
    private function assign(PpdbApplicant $applicant, PpdbSelectionSession|array $slot, User $actor, ?string $reason, bool $placing = false): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $slot, $actor, $reason, $placing): PpdbApplicant {
            // Kunci gelombang melindungi pembuatan slot dan pemakaian kursi sekaligus.
            $wave = PpdbWave::query()->whereKey($applicant->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $locked = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('wave', $wave);
            $portal = app(PpdbPortalService::class);
            if ($reason !== null) {
                $this->authorize($wave, $actor);
            } else {
                $portal->assertCanAccessApplicant($locked, $actor);
                if ($locked->selection_session_id !== null) {
                    throw ValidationException::withMessages(['session' => 'Jadwal sudah dipilih. Hubungi panitia untuk mengganti.']);
                }
            }
            $wave->loadMissing('academicYear');
            if ($wave->hasAcademicYearStarted()) {
                throw ValidationException::withMessages(['session' => 'Tahun ajaran sudah dimulai. Jadwal seleksi tidak dapat dipilih atau diubah.']);
            }
            $this->assertEditable($locked, $wave);
            if ($locked->status !== PpdbApplicant::PAID || ($reason === null && $locked->fee_paid_at === null)) {
                throw ValidationException::withMessages(['session' => 'Jadwal seleksi hanya dapat dipilih setelah formulir lunas.']);
            }
            if ($placing && $locked->selection_session_id !== null) {
                throw ValidationException::withMessages(['session' => 'Pendaftar sudah memiliki jadwal. Gunakan penjadwalan ulang.']);
            }
            if ($reason !== null && ! $placing && $locked->selection_session_id === null) {
                throw ValidationException::withMessages(['session' => 'Penjadwalan ulang hanya untuk pendaftar yang sudah memiliki jadwal.']);
            }

            $now = CarbonImmutable::now(AppTimezone::name());
            if (is_array($slot)) {
                $startsAt = $this->calendar->startsAt($locked, $slot[0], $slot[1], $reason === null)
                    ->setTimezone(AppTimezone::name());
                if ($startsAt->lte($now)) {
                    throw ValidationException::withMessages(['time' => 'Pilih jam wawancara yang belum dimulai.']);
                }
                $target = $this->findOrCreateSlot($wave, $startsAt, $actor);
            } else {
                $target = PpdbSelectionSession::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
            }
            if ($target->ppdb_wave_id !== $wave->id || ! $target->is_active || $target->starts_at->lte($now) || $target->capacity === null) {
                throw ValidationException::withMessages(['session' => 'Pilih sesi aktif berkuota yang belum dimulai pada gelombang ini.']);
            }
            if ($locked->selection_session_id === $target->id) {
                return $locked;
            }
            $localStart = $target->starts_at->setTimezone(PpdbInterviewCalendar::TIMEZONE);
            $fixedHour = in_array($localStart->format('H:i:s'), array_map(
                fn (string $time): string => $time.':00',
                $this->calendar->hours($wave, $localStart),
            ), true);
            $capacity = $target->capacity;
            $booked = PpdbApplicant::query()->whereNull('disqualified_at');
            if ($fixedHour) {
                // Kuota sesi yang diturunkan panitia tetap dihormati (mis. pewawancara berkurang).
                $capacity = min($capacity, $wave->interviewSettings()['capacity']);
                $booked->whereIn('selection_session_id', PpdbSelectionSession::query()
                    ->select('id')->where('ppdb_wave_id', $wave->id)->where('starts_at', $target->starts_at));
                $booked->whereKeyNot($locked->id);
            } else {
                $booked->where('selection_session_id', $target->id);
            }
            if ($booked->count() >= $capacity) {
                throw ValidationException::withMessages(['session' => 'Kuota sesi sudah penuh. Pilih sesi lain.']);
            }
            $before = $locked->only(['selection_session_id', 'selection_booked_at', 'selection_attendance', 'selection_attended_at']);
            $locked->forceFill([
                'selection_session_id' => $target->id, 'selection_booked_at' => $now,
                'selection_attendance' => SelectionAttendance::Scheduled, 'selection_attended_at' => null,
            ])->save();
            $action = match (true) {
                $placing => 'ppdb.session_placed',
                $reason !== null => 'ppdb.session_rescheduled',
                default => 'ppdb.session_booked',
            };
            $this->audit->record($action, $locked, $before,
                [...$locked->only(['selection_session_id', 'selection_booked_at', 'selection_attendance', 'selection_attended_at']), 'reason' => $reason], $actor->id);
            $portal->notifyApplicantAndGuardian($locked, new PpdbStatusNotification(
                'Jadwal seleksi', 'Jadwal seleksi tercatat. Periksa jadwal di portal pendaftar.',
                route('student.home'), 'ppdb-session-'.$locked->id,
            ));

            return $locked;
        });
    }

    private function findOrCreateSlot(PpdbWave $wave, CarbonImmutable $startsAt, User $actor): PpdbSelectionSession
    {
        $session = $wave->selectionSessions()->where('starts_at', $startsAt)
            ->reorder()->orderByDesc('is_active')->orderBy('id')->lockForUpdate()->first()
            ?? new PpdbSelectionSession;
        $fields = ['ends_at', 'capacity'];
        $before = $session->exists ? $session->only($fields) : null;
        $session->fill([
            'ppdb_wave_id' => $wave->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($wave->interviewSettings()['duration_minutes']),
            'capacity' => $wave->interviewSettings()['capacity'],
            'is_active' => $session->exists ? $session->is_active : true,
        ]);

        if ($session->isDirty()) {
            $session->save();
            $this->audit->record('ppdb.session_saved', $session, $before, $session->only($fields), $actor->id);
        }

        return $session;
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
        if ($applicant->ppdb_wave_id !== $wave->id || $applicant->unit_id !== $wave->unit_id || $wave->flow !== PpdbFlow::Staged || $wave->announced_at !== null || $applicant->result_announced_at !== null || $applicant->status === PpdbApplicant::CONVERTED || $applicant->decision !== 'pending') {
            throw ValidationException::withMessages(['session' => 'Jadwal hanya dapat diubah pada alur bertahap sebelum penilaian dan pengumuman.']);
        }
    }
}
