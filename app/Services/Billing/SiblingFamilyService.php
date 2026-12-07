<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\DiscountKind;
use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

/**
 * Pengelompokan keluarga siswa bersaudara dari relasi `guardian_student` (ADR-066 / T-2427).
 * Baca-saja: komponen terhubung wali ↔ siswa aktif, urutan anak berdasarkan tanggal lahir.
 *
 * @phpstan-type GuardianEntry array{
 *   id: int,
 *   name: string,
 *   phone: string,
 *   relation: string,
 *   relation_label: string,
 *   is_primary: bool
 * }
 * @phpstan-type ChildDiscountEntry array{
 *   id: int,
 *   fee_type_name: string,
 *   label: string,
 *   reason: string
 * }
 * @phpstan-type ChildEntry array{
 *   id: int,
 *   nis: string,
 *   name: string,
 *   unit_id: int,
 *   unit_code: string,
 *   unit_name: string,
 *   classroom_name: string|null,
 *   birth_date: string|null,
 *   rank: int|null,
 *   missing_birth_date: bool,
 *   manual_discounts: list<ChildDiscountEntry>,
 *   arrears_total: int
 * }
 * @phpstan-type FamilyEntry array{
 *   id: int,
 *   primary_guardian_id: int,
 *   primary_guardian_name: string,
 *   primary_guardian_phone: string,
 *   primary_guardian_relation_label: string,
 *   guardians: list<GuardianEntry>,
 *   children_count: int,
 *   children: list<ChildEntry>,
 *   unit_ids: list<int>,
 *   has_incomplete_data: bool,
 *   has_manual_discount: bool,
 *   discount_status: 'incomplete'|'manual_discount'|'rule_inactive',
 *   discount_status_label: string,
 *   total_arrears: int
 * }
 */
final class SiblingFamilyService
{
    /**
     * @param  array{search?: string, unit_id?: int|null, children_count?: string, status?: string, page?: int, per_page?: int}  $filters
     * @return array{
     *   summary: array{
     *     family_count: int,
     *     student_count: int,
     *     four_plus_count: int,
     *     students_without_guardian_count: int
     *   },
     *   families: array{
     *     data: list<FamilyEntry>,
     *     meta: array{
     *       current_page: int,
     *       last_page: int,
     *       per_page: int,
     *       total: int,
     *       from: int|null,
     *       to: int|null
     *     }
     *   }
     * }
     */
    public function list(User $actor, array $filters = []): array
    {
        $all = $this->buildScopedFamilies($actor);
        $summary = [
            'family_count' => count($all),
            'student_count' => array_sum(array_column($all, 'children_count')),
            'four_plus_count' => count(array_filter($all, static fn (array $f): bool => $f['children_count'] >= 4)),
            'students_without_guardian_count' => $this->countStudentsWithoutGuardian($actor),
        ];

        $filtered = $this->applyFilters($all, $filters);
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $currentPage = max(1, (int) ($filters['page'] ?? Paginator::resolveCurrentPage()));
        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $lastPage);
        $offset = ($currentPage - 1) * $perPage;
        $items = array_slice($filtered, $offset, $perPage);

        return [
            'summary' => $summary,
            'families' => [
                'data' => $items,
                'meta' => [
                    'current_page' => $currentPage,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                    'from' => $total > 0 ? $offset + 1 : null,
                    'to' => $total > 0 ? $offset + count($items) : null,
                ],
            ],
        ];
    }

    /**
     * @param  array{search?: string, unit_id?: int|null, children_count?: string, status?: string}  $filters
     * @return list<FamilyEntry>
     */
    public function exportRows(User $actor, array $filters = []): array
    {
        return $this->applyFilters($this->buildScopedFamilies($actor), $filters);
    }

    /**
     * Mencari satu keluarga berdasarkan ID wali mana pun yang terhubung di komponen keluarga tersebut.
     *
     * @return FamilyEntry|null
     */
    public function findByGuardian(User $actor, int $guardianId): ?array
    {
        foreach ($this->buildScopedFamilies($actor) as $family) {
            foreach ($family['guardians'] as $guardian) {
                if ($guardian['id'] === $guardianId) {
                    return $family;
                }
            }
        }

        return null;
    }

    /**
     * @return list<FamilyEntry>
     */
    private function buildScopedFamilies(User $actor): array
    {
        $boundUnitId = UnitScope::boundUnitId($actor);
        if ($boundUnitId === UnitScope::NONE) {
            return [];
        }

        $activeYearId = AcademicYear::query()->where('is_active', true)->value('id');

        $students = Student::query()
            ->with([
                'unit:id,code,name',
                'enrollments' => fn ($q) => $activeYearId !== null
                    ? $q->where('academic_year_id', $activeYearId)->with('classroom:id,name')
                    : $q->whereRaw('1 = 0'),
            ])
            ->where('status', StudentStatus::Active->value)
            ->orderBy('id')
            ->get(['id', 'unit_id', 'nis', 'name', 'birth_date', 'status'])
            ->keyBy('id');

        if ($students->isEmpty()) {
            return [];
        }

        $studentIds = $students->keys()->map(intval(...))->all();

        $links = DB::table('guardian_student')
            ->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
            ->whereNull('guardians.deleted_at')
            ->whereIn('guardian_student.student_id', $studentIds)
            ->orderBy('guardian_student.guardian_id')
            ->orderBy('guardian_student.student_id')
            ->get([
                'guardian_student.guardian_id',
                'guardian_student.student_id',
                'guardian_student.is_primary',
                'guardians.name as guardian_name',
                'guardians.phone as guardian_phone',
                'guardians.relation as guardian_relation',
            ]);

        if ($links->isEmpty()) {
            return [];
        }

        // Komponen terhubung (Union-Find) pada node siswa aktif agar keluarga tidak terpecah saat memiliki >1 wali.
        /** @var array<int, int> $parent */
        $parent = [];
        foreach ($studentIds as $sid) {
            $parent[$sid] = $sid;
        }

        $find = static function (int $x) use (&$parent): int {
            while ($parent[$x] !== $x) {
                $parent[$x] = $parent[$parent[$x]];
                $x = $parent[$x];
            }

            return $x;
        };

        $union = static function (int $a, int $b) use (&$parent, $find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                if ($ra < $rb) {
                    $parent[$rb] = $ra;
                } else {
                    $parent[$ra] = $rb;
                }
            }
        };

        /** @var array<int, list<int>> $studentsByGuardian */
        $studentsByGuardian = [];
        /** @var array<int, array{id: int, name: string, phone: string, relation: string, primary_count: int}> $guardianMeta */
        $guardianMeta = [];

        foreach ($links as $link) {
            $gid = (int) $link->guardian_id;
            $sid = (int) $link->student_id;

            $studentsByGuardian[$gid][] = $sid;

            if (! isset($guardianMeta[$gid])) {
                $guardianMeta[$gid] = [
                    'id' => $gid,
                    'name' => (string) $link->guardian_name,
                    'phone' => (string) $link->guardian_phone,
                    'relation' => (string) $link->guardian_relation,
                    'primary_count' => 0,
                ];
            }

            if ((bool) $link->is_primary) {
                $guardianMeta[$gid]['primary_count']++;
            }
        }

        foreach ($studentsByGuardian as $gStudents) {
            $first = $gStudents[0];
            for ($i = 1, $n = count($gStudents); $i < $n; $i++) {
                $union($first, $gStudents[$i]);
            }
        }

        /** @var array<int, list<int>> $componentStudents */
        $componentStudents = [];
        foreach ($studentsByGuardian as $gStudents) {
            foreach ($gStudents as $sid) {
                $root = $find($sid);
                $componentStudents[$root][$sid] = $sid;
            }
        }

        // Hanya komponen dengan >= 2 siswa aktif yang masuk daftar bersaudara.
        $eligibleComponents = [];
        $eligibleStudentIds = [];
        foreach ($componentStudents as $root => $sMap) {
            if (count($sMap) < 2) {
                continue;
            }

            $sList = array_values($sMap);
            if ($boundUnitId !== null) {
                $inUnit = false;
                foreach ($sList as $sid) {
                    $st = $students->get($sid);
                    if ($st instanceof Student && $st->unit_id === $boundUnitId) {
                        $inUnit = true;
                        break;
                    }
                }
                if (! $inUnit) {
                    continue;
                }
            }

            $eligibleComponents[$root] = $sList;
            foreach ($sList as $sid) {
                $eligibleStudentIds[$sid] = $sid;
            }
        }

        if ($eligibleComponents === []) {
            return [];
        }

        /** @var array<int, list<int>> $componentGuardians */
        $componentGuardians = [];
        foreach ($studentsByGuardian as $gid => $gStudents) {
            $root = $find($gStudents[0]);
            if (isset($eligibleComponents[$root])) {
                $componentGuardians[$root][$gid] = $gid;
            }
        }

        $eligibleIdList = array_values($eligibleStudentIds);
        $todayWita = CarbonImmutable::now('Asia/Makassar');

        $discountsByStudent = StudentDiscount::query()
            ->with('feeType:id,name')
            ->whereIn('student_id', $eligibleIdList)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->filter(static fn (StudentDiscount $d): bool => $d->isValidOn($todayWita))
            ->groupBy('student_id');

        /** @var array<int, int> $arrearsByStudent */
        $arrearsByStudent = Invoice::query()
            ->whereIn('student_id', $eligibleIdList)
            ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ->groupBy('student_id')
            ->selectRaw('student_id, COALESCE(SUM(CASE WHEN (amount - adjustment_total - paid_total) > 0 THEN (amount - adjustment_total - paid_total) ELSE 0 END), 0) as arrears')
            ->pluck('arrears', 'student_id')
            ->map(intval(...))
            ->all();

        $guardianModels = Guardian::query()
            ->whereIn('id', array_keys($guardianMeta))
            ->get(['id', 'relation'])
            ->keyBy('id');

        $families = [];

        foreach ($eligibleComponents as $root => $sList) {
            $gIds = array_values($componentGuardians[$root] ?? []);
            usort($gIds, static function (int $a, int $b) use ($guardianMeta): int {
                $pa = $guardianMeta[$a]['primary_count'];
                $pb = $guardianMeta[$b]['primary_count'];
                if ($pa !== $pb) {
                    return $pb <=> $pa;
                }

                return $a <=> $b;
            });

            $guardians = array_map(static function (int $gid, int $index) use ($guardianMeta, $guardianModels): array {
                $meta = $guardianMeta[$gid];
                $model = $guardianModels->get($gid);
                $relationLabel = $model instanceof Guardian ? $model->relation->label() : ucfirst($meta['relation']);

                return [
                    'id' => $gid,
                    'name' => $meta['name'],
                    'phone' => $meta['phone'],
                    'relation' => $meta['relation'],
                    'relation_label' => $relationLabel,
                    'is_primary' => $index === 0 || $meta['primary_count'] > 0,
                ];
            }, $gIds, array_keys($gIds));

            $primary = $guardians[0];

            // Urutkan anak: punya tanggal lahir lebih dulu (tertua ASC, seri id ASC), tanpa tanggal lahir di akhir.
            /** @var list<Student> $withBirth */
            $withBirth = [];
            /** @var list<Student> $withoutBirth */
            $withoutBirth = [];

            foreach ($sList as $sid) {
                $student = $students->get($sid);
                if (! $student instanceof Student) {
                    continue;
                }
                if ($student->birth_date !== null) {
                    $withBirth[] = $student;
                } else {
                    $withoutBirth[] = $student;
                }
            }

            usort($withBirth, static function (Student $a, Student $b): int {
                $da = $a->birth_date?->toDateString() ?? '';
                $db = $b->birth_date?->toDateString() ?? '';
                if ($da !== $db) {
                    return $da <=> $db;
                }

                return $a->id <=> $b->id;
            });
            usort($withoutBirth, static fn (Student $a, Student $b): int => $a->id <=> $b->id);

            $children = [];
            $unitIds = [];
            $hasIncomplete = $withoutBirth !== [];
            $hasManualDiscount = false;
            $totalArrears = 0;

            foreach ($withBirth as $idx => $student) {
                $entry = $this->formatChild($student, $idx + 1, $discountsByStudent->get($student->id, collect()), $arrearsByStudent[$student->id] ?? 0);
                $children[] = $entry;
                $unitIds[$student->unit_id] = $student->unit_id;
                if ($entry['manual_discounts'] !== []) {
                    $hasManualDiscount = true;
                }
                $totalArrears += $entry['arrears_total'];
            }

            foreach ($withoutBirth as $student) {
                $entry = $this->formatChild($student, null, $discountsByStudent->get($student->id, collect()), $arrearsByStudent[$student->id] ?? 0);
                $children[] = $entry;
                $unitIds[$student->unit_id] = $student->unit_id;
                if ($entry['manual_discounts'] !== []) {
                    $hasManualDiscount = true;
                }
                $totalArrears += $entry['arrears_total'];
            }

            $discountStatus = match (true) {
                $hasIncomplete => 'incomplete',
                $hasManualDiscount => 'manual_discount',
                default => 'rule_inactive',
            };

            $discountStatusLabel = match ($discountStatus) {
                'incomplete' => 'Perlu dilengkapi',
                'manual_discount' => 'Diskon manual aktif',
                'rule_inactive' => 'Aturan belum aktif',
            };

            $families[] = [
                'id' => $primary['id'],
                'primary_guardian_id' => $primary['id'],
                'primary_guardian_name' => $primary['name'],
                'primary_guardian_phone' => $primary['phone'],
                'primary_guardian_relation_label' => $primary['relation_label'],
                'guardians' => $guardians,
                'children_count' => count($children),
                'children' => $children,
                'unit_ids' => array_values($unitIds),
                'has_incomplete_data' => $hasIncomplete,
                'has_manual_discount' => $hasManualDiscount,
                'discount_status' => $discountStatus,
                'discount_status_label' => $discountStatusLabel,
                'total_arrears' => $totalArrears,
            ];
        }

        usort($families, static function (array $a, array $b): int {
            $cmp = strcasecmp($a['primary_guardian_name'], $b['primary_guardian_name']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return $a['id'] <=> $b['id'];
        });

        return $families;
    }

    /**
     * @param  iterable<int, StudentDiscount>  $discounts
     * @return ChildEntry
     */
    private function formatChild(Student $student, ?int $rank, iterable $discounts, int $arrears): array
    {
        $manualDiscounts = [];
        foreach ($discounts as $discount) {
            $valueText = $discount->kind === DiscountKind::Percent
                ? "{$discount->value}%"
                : Money::format($discount->value);

            $manualDiscounts[] = [
                'id' => $discount->id,
                'fee_type_name' => $discount->feeType->name,
                'label' => "{$discount->feeType->name} · {$valueText}",
                'reason' => $discount->reason,
            ];
        }

        $classroomName = $student->enrollments->first()?->classroom->name;

        return [
            'id' => $student->id,
            'nis' => $student->nis,
            'name' => $student->name,
            'unit_id' => $student->unit_id,
            'unit_code' => $student->unit->code,
            'unit_name' => $student->unit->name,
            'classroom_name' => $classroomName,
            'birth_date' => $student->birth_date?->toDateString(),
            'rank' => $rank,
            'missing_birth_date' => $student->birth_date === null,
            'manual_discounts' => $manualDiscounts,
            'arrears_total' => $arrears,
        ];
    }

    /**
     * @param  list<FamilyEntry>  $families
     * @param  array{search?: string, unit_id?: int|null, children_count?: string, status?: string}  $filters
     * @return list<FamilyEntry>
     */
    private function applyFilters(array $families, array $filters): array
    {
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $normalizedPhone = $search !== '' ? (PhoneNumber::normalize($search) ?? $search) : '';
        $unitId = isset($filters['unit_id']) && (int) $filters['unit_id'] > 0 ? (int) $filters['unit_id'] : null;
        $childrenCount = (string) ($filters['children_count'] ?? '');
        $status = (string) ($filters['status'] ?? '');

        return array_values(array_filter($families, static function (array $family) use ($search, $normalizedPhone, $unitId, $childrenCount, $status): bool {
            if ($unitId !== null && ! in_array($unitId, $family['unit_ids'], true)) {
                return false;
            }

            if ($childrenCount === '2' && $family['children_count'] !== 2) {
                return false;
            }
            if ($childrenCount === '3' && $family['children_count'] !== 3) {
                return false;
            }
            if ($childrenCount === '4_plus' && $family['children_count'] < 4) {
                return false;
            }

            if ($status !== '' && $family['discount_status'] !== $status) {
                return false;
            }

            if ($search !== '') {
                $matched = false;
                foreach ($family['guardians'] as $g) {
                    if (str_contains(mb_strtolower($g['name']), $search)
                        || str_contains(mb_strtolower($g['phone']), $search)
                        || ($normalizedPhone !== '' && str_contains(mb_strtolower($g['phone']), $normalizedPhone))) {
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    foreach ($family['children'] as $c) {
                        if (str_contains(mb_strtolower($c['name']), $search)
                            || str_contains(mb_strtolower($c['nis']), $search)) {
                            $matched = true;
                            break;
                        }
                    }
                }
                if (! $matched) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function countStudentsWithoutGuardian(User $actor): int
    {
        $boundUnitId = UnitScope::boundUnitId($actor);
        if ($boundUnitId === UnitScope::NONE) {
            return 0;
        }

        return Student::query()
            ->where('status', StudentStatus::Active->value)
            ->when($boundUnitId !== null, fn ($q) => $q->where('unit_id', $boundUnitId))
            ->whereDoesntHave('guardians')
            ->count();
    }
}
