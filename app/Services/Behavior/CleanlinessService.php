<?php

declare(strict_types=1);

namespace App\Services\Behavior;

use App\Models\AcademicYear;
use App\Models\ClassCleanlinessAward;
use App\Models\ClassCleanlinessScore;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\PointRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kebersihan kelas: nilai harian, peringkat bulanan, poin kelompok (ADR-036). */
class CleanlinessService
{
    public const RULE_TOP = 'KBR-KELAS-TOP';

    public const RULE_LOW = 'KBR-KELAS-LOW';

    public function __construct(private readonly BehaviorRecordService $records) {}

    /**
     * @param  list<array{classroom_id: int, floor: int, trash: int, shelf: int, arrangement: int, note?: ?string}>  $rows
     */
    public function saveDay(User $actor, string $date, array $rows): int
    {
        $year = $this->activeYear();

        return DB::transaction(function () use ($actor, $date, $rows, $year): int {
            foreach ($rows as $row) {
                ClassCleanlinessScore::query()->updateOrCreate(
                    ['classroom_id' => $row['classroom_id'], 'scored_on' => $date],
                    [
                        'academic_year_id' => $year->id,
                        'floor' => $row['floor'],
                        'trash' => $row['trash'],
                        'shelf' => $row['shelf'],
                        'arrangement' => $row['arrangement'],
                        'total' => $row['floor'] + $row['trash'] + $row['shelf'] + $row['arrangement'],
                        'note' => isset($row['note']) && trim($row['note']) !== '' ? trim($row['note']) : null,
                        'recorded_by' => $actor->id,
                    ],
                );
            }

            return count($rows);
        });
    }

    /**
     * Peringkat rata-rata nilai per kelas untuk satu bulan.
     *
     * @param  list<int>|null  $classroomIds
     * @return list<array{classroom_id: int, average: float, days: int}>
     */
    public function ranking(string $period, ?array $classroomIds = null): array
    {
        $start = CarbonImmutable::parse($period.'-01')->startOfMonth();

        return array_values(ClassCleanlinessScore::query()
            ->toBase()
            ->selectRaw('classroom_id, avg(total) as average, count(*) as days')
            ->where('scored_on', '>=', $start->toDateString())
            ->where('scored_on', '<', $start->addMonth()->toDateString())
            ->when($classroomIds !== null, fn ($q) => $q->whereIn('classroom_id', $classroomIds))
            ->groupBy('classroom_id')
            ->orderByDesc('average')
            ->get()
            ->map(fn (object $r): array => ['classroom_id' => (int) $r->classroom_id, 'average' => round((float) $r->average, 1), 'days' => (int) $r->days])
            ->all());
    }

    /** Beri poin ke semua siswa satu kelas untuk satu bulan; sekali per kelas/bulan/jenis. */
    public function award(User $actor, Classroom $classroom, string $period, string $kind): int
    {
        $code = $kind === 'top' ? self::RULE_TOP : self::RULE_LOW;
        $rule = PointRule::query()->active()->where('code', $code)
            ->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $classroom->unit_id))
            ->orderByRaw('unit_id is null')->first()
            ?? throw ValidationException::withMessages(['kind' => "Aturan poin {$code} tidak aktif."]);

        if (ClassCleanlinessAward::query()->where(['classroom_id' => $classroom->id, 'period' => $period, 'kind' => $kind])->exists()) {
            throw ValidationException::withMessages(['kind' => 'Poin kelas ini untuk bulan tersebut sudah diberikan.']);
        }

        $studentIds = array_values(Enrollment::query()->activeStudents()->where('classroom_id', $classroom->id)->pluck('student_id')->map(fn (mixed $id): int => (int) $id)->all());
        if ($studentIds === []) {
            throw ValidationException::withMessages(['kind' => 'Kelas ini belum punya siswa.']);
        }

        $monthEnd = CarbonImmutable::parse($period.'-01')->endOfMonth();
        $today = CarbonImmutable::now('Asia/Makassar');
        $label = $monthEnd->translatedFormat('F Y');

        return DB::transaction(function () use ($actor, $classroom, $period, $kind, $rule, $studentIds, $monthEnd, $today, $label): int {
            $records = $this->records->recordMany(
                actor: $actor,
                studentIds: $studentIds,
                rule: $rule,
                occurredOn: ($monthEnd->lt($today) ? $monthEnd : $today)->toDateString(),
                note: ($kind === 'top' ? 'Kelas terbersih ' : 'Kebersihan kelas kurang, ').$classroom->name.' bulan '.$label.'.',
            );

            ClassCleanlinessAward::query()->create([
                'classroom_id' => $classroom->id,
                'period' => $period,
                'kind' => $kind,
                'point_rule_id' => $rule->id,
                'students_count' => $records->count(),
                'awarded_by' => $actor->id,
            ]);

            return $records->count();
        });
    }

    private function activeYear(): AcademicYear
    {
        return AcademicYear::query()->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['date' => 'Belum ada tahun ajaran aktif.']);
    }
}
