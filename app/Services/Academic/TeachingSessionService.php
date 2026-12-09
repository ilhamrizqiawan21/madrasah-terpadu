<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\Permission;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\TeachingSession;
use App\Models\User;
use App\Notifications\TeachingSessionNotification;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * JP bertanggal (ADR-074): presensi guru per JP, guru pengganti, cek bentrok, lepas/ambil JP.
 * Honor mode `presence` menghitung JP dari sesi `taught` (guru asal) dan `substituted` (pengganti).
 */
final class TeachingSessionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Pesan bentrok bila guru sudah mengajar pada jam yang beririsan di tanggal itu (semua unit), selain JP
     * miliknya yang sedang dilepas/diganti/tidak diajar; null bila bebas.
     */
    public function conflictFor(User $teacher, CarbonImmutable $date, LessonPeriod $period, ?int $ignoreSessionId = null): ?string
    {
        $own = LessonScheduleTeacher::query()->where('user_id', $teacher->id)->where('weekday', $date->dayOfWeekIso)
            ->with(['schedule.classroom:id,name', 'schedule.subject:id,name', 'schedule.period'])->get();
        $handedOver = TeachingSession::query()->where('original_teacher_id', $teacher->id)->whereDate('session_date', $date->toDateString())
            ->whereIn('status', [TeachingSession::OPEN, TeachingSession::SUBSTITUTED, TeachingSession::ABSENT])
            ->pluck('lesson_schedule_id')->all();
        foreach ($own as $row) {
            if (in_array($row->lesson_schedule_id, $handedOver, true) || ! self::overlaps($row->schedule->period, $period)) {
                continue;
            }

            return "{$teacher->name} sudah mengajar {$row->schedule->subject->name} di {$row->schedule->classroom->name} pada jam yang sama ({$row->schedule->period->starts_at}–{$row->schedule->period->ends_at}).";
        }

        $covering = TeachingSession::query()->with(['period', 'classroom:id,name', 'subject:id,name'])->where('actual_teacher_id', $teacher->id)
            ->where('status', TeachingSession::SUBSTITUTED)->whereDate('session_date', $date->toDateString())
            ->when($ignoreSessionId !== null, fn ($q) => $q->whereKeyNot($ignoreSessionId))->get();
        foreach ($covering as $s) {
            if (self::overlaps($s->period, $period)) {
                return "{$teacher->name} sudah menjadi pengganti {$s->subject->name} di {$s->classroom->name} pada jam yang sama.";
            }
        }

        return null;
    }

    /** Admin mencatat guru asal hadir mengajar atau tidak mengajar pada satu JP. */
    public function record(LessonSchedule $cell, User $teacher, CarbonImmutable $date, string $status, User $actor): TeachingSession
    {
        if (! in_array($status, [TeachingSession::TAUGHT, TeachingSession::ABSENT], true)) {
            throw ValidationException::withMessages(['status' => 'Status presensi tidak dikenal.']);
        }

        return DB::transaction(function () use ($cell, $teacher, $date, $status, $actor): TeachingSession {
            $this->assertCell($cell, $teacher, $date);
            $session = $this->lockOrNew($cell, $teacher, $date);
            if ($session->exists && $session->status === TeachingSession::OPEN) {
                throw ValidationException::withMessages(['status' => 'JP ini sedang dilepas. Tetapkan pengganti atau minta guru menariknya kembali.']);
            }
            $session->fill([
                'status' => $status, 'actual_teacher_id' => $status === TeachingSession::TAUGHT ? $teacher->id : null,
                'released_at' => null, 'claimed_at' => null, 'recorded_by' => $actor->id,
            ])->save();
            $this->audit->record('teaching_session.recorded', $session, null, ['status' => $status], $actor->id);

            return $session;
        });
    }

    /** Admin menetapkan guru pengganti; honor JP ini dihitung untuk pengganti, bukan guru asal. */
    public function assignSubstitute(LessonSchedule $cell, User $original, CarbonImmutable $date, User $substitute, User $actor): TeachingSession
    {
        if ($substitute->id === $original->id) {
            throw ValidationException::withMessages(['substitute_id' => 'Pengganti harus guru lain.']);
        }

        return DB::transaction(function () use ($cell, $original, $date, $substitute, $actor): TeachingSession {
            $this->assertCell($cell, $original, $date);
            $this->assertEligible($substitute);
            $session = $this->lockOrNew($cell, $original, $date);
            $conflict = $this->conflictFor($substitute, $date, $cell->period, $session->exists ? $session->id : null);
            if ($conflict !== null) {
                throw ValidationException::withMessages(['substitute_id' => $conflict]);
            }
            $session->fill([
                'status' => TeachingSession::SUBSTITUTED, 'actual_teacher_id' => $substitute->id,
                'claimed_at' => now(), 'recorded_by' => $actor->id,
            ])->save();
            $this->audit->record('teaching_session.substituted', $session, null, ['substitute' => $substitute->id], $actor->id);

            return $session;
        });
    }

    /** Admin menghapus catatan (JP kembali belum dicatat, belum dihitung honor). */
    public function clear(TeachingSession $session, User $actor): void
    {
        $this->audit->record('teaching_session.cleared', $session, ['status' => $session->status], null, $actor->id);
        $session->delete();
    }

    /** Menandai hadir semua JP unit pada tanggal itu yang belum punya catatan. */
    public function markAllTaught(int $unitId, CarbonImmutable $date, User $actor): int
    {
        $cells = LessonSchedule::query()->with('teachers:id')->where('weekday', $date->dayOfWeekIso)
            ->whereIn('classroom_id', Classroom::query()->where('unit_id', $unitId)->where('is_active', true)->select('id'))->get();
        $existing = TeachingSession::query()->whereDate('session_date', $date->toDateString())
            ->whereIn('lesson_schedule_id', $cells->pluck('id'))->get(['lesson_schedule_id', 'original_teacher_id'])
            ->map(fn (TeachingSession $s): string => $s->lesson_schedule_id.':'.$s->original_teacher_id)->flip();

        $rows = [];
        foreach ($cells as $cell) {
            foreach ($cell->teachers as $t) {
                if ($existing->has($cell->id.':'.$t->id)) {
                    continue;
                }
                $rows[] = [
                    'lesson_schedule_id' => $cell->id, 'session_date' => $date->toDateString(), 'classroom_id' => $cell->classroom_id,
                    'subject_id' => $cell->subject_id, 'lesson_period_id' => $cell->lesson_period_id, 'original_teacher_id' => $t->id,
                    'actual_teacher_id' => $t->id, 'status' => TeachingSession::TAUGHT, 'recorded_by' => $actor->id,
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            TeachingSession::query()->insert($chunk);
        }
        $this->audit->record('teaching_session.bulk_taught', 'teaching_sessions', null, ['unit_id' => $unitId, 'date' => $date->toDateString(), 'count' => count($rows)], $actor->id);

        return count($rows);
    }

    /** Guru melepas JP miliknya (hari ini atau mendatang) dan guru lain yang bebas diberi tahu. */
    public function release(LessonSchedule $cell, User $teacher, CarbonImmutable $date, ?string $note = null): TeachingSession
    {
        $session = DB::transaction(function () use ($cell, $teacher, $date, $note): TeachingSession {
            $this->assertCell($cell, $teacher, $date);
            $this->assertNotPast($date);
            $session = $this->lockOrNew($cell, $teacher, $date);
            if ($session->exists) {
                throw ValidationException::withMessages(['cell' => 'JP ini sudah dicatat, dilepas, atau diganti.']);
            }
            $session->fill(['status' => TeachingSession::OPEN, 'actual_teacher_id' => null, 'released_at' => now(), 'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null])->save();
            $this->audit->record('teaching_session.released', $session, null, ['date' => $date->toDateString()], $teacher->id);

            return $session;
        });

        $session->load(['classroom:id,name', 'subject:id,name', 'period']);
        $message = "{$teacher->name} melepas JP {$session->subject->name} {$session->classroom->name}, {$date->translatedFormat('l, d F Y')} pukul {$session->period->starts_at}–{$session->period->ends_at}. Buka JP Pengganti untuk mengambil.";
        foreach ($this->eligibleRecipients($teacher, $date, $session->period) as $user) {
            $user->notify(new TeachingSessionNotification($session->id, 'JP tersedia untuk diganti', $message, route('admin.teaching-sessions.mine', absolute: false)));
        }

        return $session;
    }

    /** Guru menarik kembali JP yang dilepas selama belum diambil. */
    public function withdraw(TeachingSession $session, User $teacher): void
    {
        DB::transaction(function () use ($session, $teacher): void {
            $locked = TeachingSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->original_teacher_id !== $teacher->id) {
                throw ValidationException::withMessages(['session' => 'JP ini bukan milik Anda.']);
            }
            if ($locked->status !== TeachingSession::OPEN) {
                throw ValidationException::withMessages(['session' => 'JP ini sudah diambil guru lain, tidak bisa ditarik.']);
            }
            $this->audit->record('teaching_session.withdrawn', $locked, null, null, $teacher->id);
            $locked->delete();
        });
    }

    /**
     * Mengambil JP yang dilepas (war JP): kunci baris + cek ulang status; bila banyak guru bersamaan,
     * hanya satu yang berhasil.
     */
    public function claim(TeachingSession $session, User $claimer): TeachingSession
    {
        $claimed = DB::transaction(function () use ($session, $claimer): TeachingSession {
            $locked = TeachingSession::query()->with('period')->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== TeachingSession::OPEN) {
                throw ValidationException::withMessages(['session' => 'JP ini sudah diambil guru lain atau ditarik kembali.']);
            }
            if ($locked->original_teacher_id === $claimer->id) {
                throw ValidationException::withMessages(['session' => 'Ini JP Anda sendiri. Gunakan Tarik kembali bila tidak jadi dilepas.']);
            }
            $this->assertEligible($claimer);
            $this->assertNotPast($locked->session_date);
            $conflict = $this->conflictFor($claimer, $locked->session_date, $locked->period, $locked->id);
            if ($conflict !== null) {
                throw ValidationException::withMessages(['session' => $conflict]);
            }
            $locked->update(['status' => TeachingSession::SUBSTITUTED, 'actual_teacher_id' => $claimer->id, 'claimed_at' => now()]);
            $this->audit->record('teaching_session.claimed', $locked, null, ['claimer' => $claimer->id], $claimer->id);

            return $locked;
        });

        $claimed->load(['classroom:id,name', 'subject:id,name', 'originalTeacher']);
        $claimed->originalTeacher->notify(new TeachingSessionNotification(
            $claimed->id, 'JP Anda sudah diambil',
            "{$claimer->name} mengambil JP {$claimed->subject->name} {$claimed->classroom->name}, {$claimed->session_date->translatedFormat('l, d F Y')}.",
            route('admin.teaching-sessions.mine', absolute: false),
        ));

        return $claimed;
    }

    /**
     * Jumlah JP yang benar-benar diajar per guru dalam satu bulan (user_id → JP).
     *
     * @return array<int, int>
     */
    public function taughtCounts(CarbonImmutable $period): array
    {
        return TeachingSession::query()->whereBetween('session_date', [$period->startOfMonth()->toDateString(), $period->endOfMonth()->toDateString()])
            ->whereIn('status', [TeachingSession::TAUGHT, TeachingSession::SUBSTITUTED])->whereNotNull('actual_teacher_id')
            ->selectRaw('actual_teacher_id, count(*) as jp')->groupBy('actual_teacher_id')->pluck('jp', 'actual_teacher_id')
            ->map(fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * @return list<User>
     */
    private function eligibleRecipients(User $releaser, CarbonImmutable $date, LessonPeriod $period): array
    {
        $out = [];
        $users = User::query()->permission(Permission::TeachingSessionsClaim->value)->where('is_active', true)
            ->whereKeyNot($releaser->id)->whereHas('staffProfile')->get();
        foreach ($users as $user) {
            if ($this->conflictFor($user, $date, $period) === null) {
                $out[] = $user;
            }
        }

        return $out;
    }

    private function assertEligible(User $user): void
    {
        if (! $user->is_active || $user->staffProfile === null) {
            throw ValidationException::withMessages(['session' => 'Hanya guru/pegawai aktif yang bisa menjadi pengganti.']);
        }
    }

    private function assertCell(LessonSchedule $cell, User $teacher, CarbonImmutable $date): void
    {
        if ($cell->weekday !== $date->dayOfWeekIso) {
            throw ValidationException::withMessages(['date' => 'Tanggal tidak sesuai hari jadwal JP ini.']);
        }
        if (! $cell->teachers()->whereKey($teacher->id)->exists()) {
            throw ValidationException::withMessages(['cell' => 'Guru ini tidak mengajar pada JP tersebut.']);
        }
    }

    private function assertNotPast(CarbonImmutable $date): void
    {
        if ($date->toDateString() < CarbonImmutable::now(AppTimezone::name())->toDateString()) {
            throw ValidationException::withMessages(['date' => 'JP yang sudah lewat tidak bisa dilepas atau diambil. Minta admin mencatat pengganti.']);
        }
    }

    private function lockOrNew(LessonSchedule $cell, User $teacher, CarbonImmutable $date): TeachingSession
    {
        $session = TeachingSession::query()->where('lesson_schedule_id', $cell->id)->whereDate('session_date', $date->toDateString())
            ->where('original_teacher_id', $teacher->id)->lockForUpdate()->first();

        return $session ?? new TeachingSession([
            'lesson_schedule_id' => $cell->id, 'session_date' => $date->toDateString(), 'classroom_id' => $cell->classroom_id,
            'subject_id' => $cell->subject_id, 'lesson_period_id' => $cell->lesson_period_id, 'original_teacher_id' => $teacher->id,
        ]);
    }

    private static function overlaps(LessonPeriod $a, LessonPeriod $b): bool
    {
        return $a->starts_at < $b->ends_at && $b->starts_at < $a->ends_at;
    }
}
