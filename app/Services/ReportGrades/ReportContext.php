<?php

declare(strict_types=1);

namespace App\Services\ReportGrades;

use App\Enums\Permission;
use App\Enums\ReportTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Unit;
use App\Models\User;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Konteks halaman e-rapor: semester & unit dari pemilih sekolah, jenis rapor (`term`),
 * dan rombel yang boleh dilihat pengguna (wali kelas: rombelnya; operator/kepala: semua).
 */
final class ReportContext
{
    public function __construct(
        public readonly ?int $academicYearId,
        public readonly ?int $unitId,
        public readonly ReportTerm $term,
    ) {}

    public static function from(Request $request): self
    {
        $context = SchoolContext::resolve($request->session());

        return new self(
            $context['academicYearId'] ?? AcademicYear::query()->where('is_active', true)->value('id'),
            $context['unit'] !== null ? Unit::query()->where('code', $context['unit'])->value('id') : null,
            ReportTerm::tryFrom($request->string('term')->toString()) ?? ReportTerm::Mid,
        );
    }

    public static function seesAllClassrooms(User $user): bool
    {
        return $user->can(Permission::GradesManage->value) || $user->can(Permission::GradesMonitor->value);
    }

    /**
     * Rombel aktif semester ini yang boleh dibuka pengguna, urut tingkat lalu nama.
     *
     * @return Collection<int, Classroom>
     */
    public function classrooms(User $user, bool $homeroomOnly = false): Collection
    {
        return Classroom::query()
            ->with('homeroomTeacher:id,name')
            ->where('academic_year_id', $this->academicYearId)
            ->where('is_active', true)
            ->when($this->unitId !== null, fn (Builder $q) => $q->where('unit_id', $this->unitId))
            ->when($homeroomOnly || ! self::seesAllClassrooms($user), fn (Builder $q) => $q->where('homeroom_teacher_id', $user->id))
            ->orderBy('grade')
            ->orderBy('name')
            ->get();
    }

    /**
     * Daftar jenis rapor untuk pemilih (STS, lalu SAS/SAT sesuai semester).
     *
     * @return list<array{value: string, label: string, code: string}>
     */
    public function terms(): array
    {
        $semester = $this->academicYearId === null ? null : AcademicYear::query()->find($this->academicYearId)?->semester;

        return array_map(fn (ReportTerm $t): array => [
            'value' => $t->value,
            'label' => $t->label($semester),
            'code' => $t->code($semester),
        ], ReportTerm::cases());
    }
}
