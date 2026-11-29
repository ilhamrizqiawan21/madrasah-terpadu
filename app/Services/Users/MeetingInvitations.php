<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Enums\MeetingAudience;
use App\Enums\Permission;
use App\Enums\StaffAssignmentType;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Meeting;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Undangan rapat untuk beranda pegawai. Pengganti "Simpan & Siarkan WA" aplikasi lama:
 * kanal WhatsApp sengaja mati (ADR-005), jadi undangan tampil di beranda pegawai sasaran.
 */
final class MeetingInvitations
{
    /** Hari ke belakang yang masih ditampilkan agar notulen rapat terbaru bisa dibaca. */
    private const PAST_DAYS = 7;

    private const AHEAD_DAYS = 30;

    /**
     * @return list<array{id: int, title: string, held_on: string, audience: string, unit: ?string, minutes: ?string, upcoming: bool}>
     */
    public function for(User $user): array
    {
        $today = CarbonImmutable::now('Asia/Makassar')->startOfDay();
        $profile = $user->staffProfile;
        $seesAll = $user->can(Permission::UsersManage->value);

        if (! $seesAll && $profile === null) {
            return [];
        }

        $audiences = $seesAll ? MeetingAudience::cases() : $this->audiencesOf($user, $profile->assignment_type);

        $query = Meeting::query()
            ->with('unit:id,name')
            ->whereIn('audience', array_map(static fn (MeetingAudience $a): string => $a->value, $audiences))
            ->whereDate('held_on', '>=', $today->subDays(self::PAST_DAYS)->toDateString())
            ->whereDate('held_on', '<=', $today->addDays(self::AHEAD_DAYS)->toDateString());

        if (! $seesAll) {
            $query->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $profile->unit_id));
        }

        return array_values($query->orderBy('held_on')->orderBy('id')->limit(8)->get()
            ->map(static fn (Meeting $m): array => [
                'id' => $m->id,
                'title' => $m->title,
                'held_on' => $m->held_on->toDateString(),
                'audience' => $m->audience->label(),
                'unit' => $m->unit?->name,
                'minutes' => $m->minutes,
                'upcoming' => $m->held_on->greaterThanOrEqualTo($today),
            ])
            ->all());
    }

    /**
     * @return list<MeetingAudience>
     */
    private function audiencesOf(User $user, ?StaffAssignmentType $type): array
    {
        $audiences = [MeetingAudience::AllStaff];

        if ($type === StaffAssignmentType::Teacher) {
            $audiences[] = MeetingAudience::Teachers;
        }
        if ($type === StaffAssignmentType::Staff || $type === StaffAssignmentType::UnitAdmin) {
            $audiences[] = MeetingAudience::Administration;
        }
        if ($type === StaffAssignmentType::Musyrif) {
            $audiences[] = MeetingAudience::Musyrif;
        }

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');
        $isHomeroom = $activeYearId !== null && Classroom::query()
            ->where('academic_year_id', $activeYearId)
            ->where('homeroom_teacher_id', $user->id)
            ->exists();
        if ($isHomeroom) {
            $audiences[] = MeetingAudience::Homeroom;
        }

        return $audiences;
    }
}
