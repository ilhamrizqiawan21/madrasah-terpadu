<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Support\AppTimezone;
use App\Support\SchoolContext;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Keuangan Siswa > Data SPP (ADR-050 butir 1, T-2001).
 * Hanya baca: menampilkan alokasi pembayaran kategori SPP dan rekap status per siswa per bulan.
 */
class SppDataController extends Controller
{
    public function index(Request $request): Response|SymfonyResponse
    {
        Gate::authorize('viewAny', Invoice::class);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $boundUnitId = $this->boundUnitId($user);
        $requestedUnitId = $request->filled('unit_id') ? $request->integer('unit_id') : null;

        if ($boundUnitId !== null && $requestedUnitId !== null && $requestedUnitId !== $boundUnitId) {
            abort(403);
        }

        $units = Unit::query()
            ->when($boundUnitId !== null, fn (Builder $q) => $q->where('id', $boundUnitId))
            ->when($boundUnitId === null, fn (Builder $q) => $q->where('is_active', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $selectedUnit = $this->resolveSelectedUnit($request, $units, $boundUnitId, $requestedUnitId);
        $unitId = $selectedUnit?->id ?? ($boundUnitId ?? -1);

        $allYears = AcademicYear::query()
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get();

        $yearNames = $allYears->pluck('name')->unique()->values()->all();
        $selectedYearName = $this->resolveSelectedYearName($request, $allYears, $yearNames);

        /** @var Collection<int, AcademicYear> $selectedYearRows */
        $selectedYearRows = $selectedYearName !== null
            ? $allYears->where('name', $selectedYearName)->sortBy('starts_on')->values()
            : collect();

        /** @var list<int> $yearIds */
        $yearIds = $selectedYearRows->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        $minStart = $selectedYearRows->min('starts_on');
        $maxEnd = $selectedYearRows->max('ends_on');
        $yearStart = $minStart instanceof CarbonImmutable ? $minStart->startOfMonth()->toDateString() : null;
        $yearEnd = $maxEnd instanceof CarbonImmutable ? $maxEnd->endOfMonth()->toDateString() : null;
        $yearMonths = ($minStart instanceof CarbonImmutable && $maxEnd instanceof CarbonImmutable)
            ? $this->monthsInRange($minStart, $maxEnd)
            : [];

        $tab = $request->string('tab')->toString() === 'recap' ? 'recap' : 'payments';
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $rawMonth = $request->string('month')->toString();
        $validMonthValues = array_column($yearMonths, 'value');
        $month = in_array($rawMonth, $validMonthValues, true) ? $rawMonth : '';

        $classrooms = ($yearIds !== [] && $unitId > 0)
            ? Classroom::query()
                ->whereIn('academic_year_id', $yearIds)
                ->where('unit_id', $unitId)
                ->where('is_active', true)
                ->orderBy('grade')
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        $requestedClassroomId = $request->filled('classroom_id') ? $request->integer('classroom_id') : null;
        $classroomId = ($requestedClassroomId !== null && $classrooms->contains('id', $requestedClassroomId))
            ? $requestedClassroomId
            : null;

        $summary = $this->computeSummary($unitId, $yearIds, $yearStart, $yearEnd, $month, $classroomId, $search);

        $subtitleParts = array_filter([
            $selectedUnit?->name,
            $selectedYearName !== null ? 'TA '.$selectedYearName : null,
            $month !== '' ? $this->monthLabel($month) : null,
            'Dicetak '.now(AppTimezone::name())->format('d/m/Y'),
        ]);
        $subtitle = implode(' · ', $subtitleParts);

        $academicYearOptions = array_map(
            static fn (string $name): array => ['value' => $name, 'label' => $name],
            $yearNames,
        );

        if ($tab === 'recap') {
            $recapQuery = $this->recapQuery($unitId, $yearIds, $yearStart, $yearEnd, $month, $classroomId, $status, $search);

            $exportRecapTotals = ['billed' => 0, 'paid' => 0, 'remaining' => 0];
            $export = TableExport::respond(
                $request,
                'Rekap SPP per Siswa',
                $subtitle,
                ['No', 'NIS', 'Nama siswa', 'Rombel', ...array_column($yearMonths, 'short'), 'Tertagih (Rp)', 'Terbayar (Rp)', 'Sisa (Rp)'],
                function () use ($recapQuery, $yearIds, $yearStart, $yearEnd, $month, $yearMonths, &$exportRecapTotals): array {
                    $students = (clone $recapQuery)->limit(5000)->get();
                    $rows = $this->formatRecapRows($students, $yearIds, $yearStart, $yearEnd, $month, $yearMonths);

                    foreach ($rows as $r) {
                        $exportRecapTotals['billed'] += (int) $r['total_billed'];
                        $exportRecapTotals['paid'] += (int) $r['total_paid'];
                        $exportRecapTotals['remaining'] += (int) $r['total_remaining'];
                    }

                    return TableExport::numbered(array_map(static function (array $r) use ($yearMonths): array {
                        $monthCells = array_map(static function (array $m) use ($r): string {
                            return match ($r['months'][$m['value']]['status'] ?? 'none') {
                                'paid' => 'Lunas',
                                'partial' => 'Sebagian',
                                'unpaid' => 'Belum',
                                default => '-',
                            };
                        }, $yearMonths);

                        return [
                            $r['student_nis'],
                            $r['student_name'],
                            $r['classroom_name'],
                            ...$monthCells,
                            (int) $r['total_billed'],
                            (int) $r['total_paid'],
                            (int) $r['total_remaining'],
                        ];
                    }, $rows));
                },
                footer: static function () use ($yearMonths, &$exportRecapTotals): array {
                    return [
                        '',
                        '',
                        'JUMLAH',
                        ...array_fill(0, 1 + count($yearMonths), ''),
                        $exportRecapTotals['billed'],
                        $exportRecapTotals['paid'],
                        $exportRecapTotals['remaining'],
                    ];
                },
            );
            if ($export !== null) {
                return $export;
            }

            $paginator = $recapQuery->paginate(20)->withQueryString();
            $recapRows = $this->formatRecapRows(
                collect($paginator->items()),
                $yearIds,
                $yearStart,
                $yearEnd,
                $month,
                $yearMonths,
            );

            return Inertia::render('admin/billing/spp-data', [
                'tab' => $tab,
                'payments' => null,
                'recap' => [
                    'data' => $recapRows,
                    'meta' => $this->paginationMeta($paginator),
                ],
                'summary' => $summary,
                'months' => $yearMonths,
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])->values()->all(),
                'academicYears' => $academicYearOptions,
                'classrooms' => $classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
                'unitLocked' => $boundUnitId !== null,
                'filters' => [
                    'tab' => $tab,
                    'unit_id' => $unitId > 0 ? (string) $unitId : '',
                    'academic_year' => $selectedYearName ?? '',
                    'classroom_id' => $classroomId !== null ? (string) $classroomId : '',
                    'month' => $month,
                    'status' => $status,
                    'search' => $search,
                ],
            ]);
        }

        $paymentsQuery = $this->paymentsQuery($unitId, $yearIds, $yearStart, $yearEnd, $month, $classroomId, $status, $search);

        $export = TableExport::respond(
            $request,
            'Data Pembayaran SPP',
            $subtitle,
            ['No', 'Tanggal', 'No. Kuitansi', 'NIS', 'Nama siswa', 'Rombel', 'Bulan tagihan', 'Nominal (Rp)', 'Metode', 'Penerima', 'Status'],
            function () use ($paymentsQuery, $yearIds): array {
                $allocations = (clone $paymentsQuery)->limit(5000)->get();
                $rows = $this->formatPaymentRows($allocations, $yearIds);

                return TableExport::numbered(array_map(static fn (array $r): array => [
                    CarbonImmutable::parse($r['paid_at'])->timezone(AppTimezone::name())->format('d/m/Y H:i'),
                    $r['receipt_number'],
                    $r['student_nis'],
                    $r['student_name'],
                    $r['classroom_name'],
                    $r['period_label'],
                    (int) $r['amount'],
                    $r['method_label'],
                    $r['receiver_name'],
                    $r['is_reversed'] ? 'Dibatalkan' : 'Sah',
                ], $rows));
            },
            // Dihitung dari baris ekspor (kolom 7 = nominal, 10 = status), bukan dari variabel luar:
            // arrow function menyalin nilai saat dibuat sehingga totalnya selalu 0.
            footer: static fn (array $rows): array => ['', '', '', '', 'JUMLAH (SAH)', '', '', array_sum(array_map(
                static fn (array $r): int => ($r[10] ?? '') === 'Dibatalkan' ? 0 : (int) ($r[7] ?? 0),
                $rows,
            )), '', '', ''],
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = $paymentsQuery->paginate(20)->withQueryString();
        $paymentRows = $this->formatPaymentRows(collect($paginator->items()), $yearIds);

        return Inertia::render('admin/billing/spp-data', [
            'tab' => $tab,
            'payments' => [
                'data' => $paymentRows,
                'meta' => $this->paginationMeta($paginator),
            ],
            'recap' => null,
            'summary' => $summary,
            'months' => $yearMonths,
            'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])->values()->all(),
            'academicYears' => $academicYearOptions,
            'classrooms' => $classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'unitLocked' => $boundUnitId !== null,
            'filters' => [
                'tab' => $tab,
                'unit_id' => $unitId > 0 ? (string) $unitId : '',
                'academic_year' => $selectedYearName ?? '',
                'classroom_id' => $classroomId !== null ? (string) $classroomId : '',
                'month' => $month,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    private function boundUnitId(User $user): ?int
    {
        if ($user->hasAnyRole([Role::Admin->value, Role::FoundationAdvisor->value])) {
            return null;
        }

        $profileUnitId = $user->staffProfile()->value('unit_id');
        if ($profileUnitId !== null) {
            return (int) $profileUnitId;
        }

        if ($user->hasRole(Role::UnitHead->value)) {
            return -1;
        }

        return null;
    }

    /**
     * @param  Collection<int, Unit>  $units
     */
    private function resolveSelectedUnit(Request $request, Collection $units, ?int $boundUnitId, ?int $requestedUnitId): ?Unit
    {
        if ($boundUnitId !== null) {
            return $units->firstWhere('id', $boundUnitId);
        }

        if ($requestedUnitId !== null) {
            $found = $units->firstWhere('id', $requestedUnitId);
            if ($found !== null) {
                return $found;
            }
        }

        $contextCode = SchoolContext::resolve($request->session())['unit'];

        return ($contextCode !== null ? $units->firstWhere('code', $contextCode) : null)
            ?? $units->first();
    }

    /**
     * @param  Collection<int, AcademicYear>  $allYears
     * @param  list<string>  $yearNames
     */
    private function resolveSelectedYearName(Request $request, Collection $allYears, array $yearNames): ?string
    {
        $requestedName = trim($request->string('academic_year')->toString());
        if ($requestedName !== '' && in_array($requestedName, $yearNames, true)) {
            return $requestedName;
        }

        $contextYearId = SchoolContext::resolve($request->session())['academicYearId'];
        if ($contextYearId !== null) {
            $contextYear = $allYears->firstWhere('id', $contextYearId);
            if ($contextYear !== null) {
                return $contextYear->name;
            }
        }

        $activeYear = $allYears->firstWhere('is_active', true);

        return $activeYear?->name ?? ($yearNames[0] ?? null);
    }

    /**
     * @return list<array{value: string, label: string, short: string}>
     */
    private function monthsInRange(CarbonImmutable $startsOn, CarbonImmutable $endsOn): array
    {
        $months = [];
        $cursor = $startsOn->startOfMonth();
        $end = $endsOn->startOfMonth();

        while ($cursor->lte($end) && count($months) < 24) {
            $months[] = [
                'value' => $cursor->format('Y-m'),
                'label' => $cursor->locale('id')->translatedFormat('M Y'),
                'short' => $cursor->locale('id')->translatedFormat('M'),
            ];
            $cursor = $cursor->addMonth();
        }

        return $months;
    }

    private function monthLabel(string $yearMonth): string
    {
        $parsed = CarbonImmutable::createFromFormat('!Y-m', $yearMonth, AppTimezone::name());

        return $parsed !== false ? $parsed->locale('id')->translatedFormat('M Y') : $yearMonth;
    }

    /**
     * @param  list<int>  $yearIds
     * @return array{total_billed: int, total_paid: int, total_remaining: int}
     */
    private function computeSummary(
        int $unitId,
        array $yearIds,
        ?string $yearStart,
        ?string $yearEnd,
        string $month,
        ?int $classroomId,
        string $search,
    ): array {
        if ($unitId <= 0 || $yearStart === null || $yearEnd === null) {
            return ['total_billed' => 0, 'total_paid' => 0, 'total_remaining' => 0];
        }

        $row = Invoice::query()
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->whereHas('feeType', fn (Builder $q) => $q->where('category', 'spp'))
            ->whereHas('student', function (Builder $q) use ($unitId, $search): void {
                $q->where('unit_id', $unitId);
                if ($search !== '') {
                    $q->where(fn (Builder $sq) => $sq->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"));
                }
            })
            ->whereBetween('period', [$yearStart, $yearEnd])
            ->when($month !== '', fn (Builder $q) => $q->whereDate('period', "{$month}-01"))
            ->when($classroomId !== null && $yearIds !== [], function (Builder $q) use ($classroomId, $yearIds): void {
                $q->whereHas('student.enrollments', function (Builder $eq) use ($classroomId, $yearIds): void {
                    $eq->where('classroom_id', $classroomId)->whereIn('academic_year_id', $yearIds);
                });
            })
            ->selectRaw('COALESCE(SUM(amount - adjustment_total), 0) as total_billed, COALESCE(SUM(paid_total), 0) as total_paid')
            ->first();

        $totalBilled = (int) ($row->total_billed ?? 0);
        $totalPaid = (int) ($row->total_paid ?? 0);

        return [
            'total_billed' => $totalBilled,
            'total_paid' => $totalPaid,
            'total_remaining' => max(0, $totalBilled - $totalPaid),
        ];
    }

    /**
     * @param  list<int>  $yearIds
     * @return Builder<PaymentAllocation>
     */
    private function paymentsQuery(
        int $unitId,
        array $yearIds,
        ?string $yearStart,
        ?string $yearEnd,
        string $month,
        ?int $classroomId,
        string $status,
        string $search,
    ): Builder {
        $query = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->join('invoices', 'invoices.id', '=', 'payment_allocations.invoice_id')
            ->join('fee_types', 'fee_types.id', '=', 'invoices.fee_type_id')
            ->join('students', 'students.id', '=', 'invoices.student_id')
            ->select('payment_allocations.*')
            ->with([
                'payment:id,student_id,method,amount,paid_at,received_by,reference,receipt_number,reversed_at,reversal_reason',
                'payment.receiver:id,name',
                'invoice:id,student_id,fee_type_id,period,description',
                'invoice.student:id,unit_id,nis,name',
            ])
            ->where('fee_types.category', 'spp')
            ->where('students.unit_id', $unitId);

        if ($yearStart !== null && $yearEnd !== null) {
            $query->whereBetween('invoices.period', [$yearStart, $yearEnd]);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query
            ->when($month !== '', fn (Builder $q) => $q->whereDate('invoices.period', "{$month}-01"))
            ->when($classroomId !== null && $yearIds !== [], function (Builder $q) use ($classroomId, $yearIds): void {
                $q->whereExists(function ($sub) use ($classroomId, $yearIds): void {
                    $sub->selectRaw('1')
                        ->from('enrollments')
                        ->whereColumn('enrollments.student_id', 'students.id')
                        ->where('enrollments.classroom_id', $classroomId)
                        ->whereIn('enrollments.academic_year_id', $yearIds);
                });
            })
            ->when($status === 'active', fn (Builder $q) => $q->whereNull('payments.reversed_at'))
            ->when($status === 'reversed', fn (Builder $q) => $q->whereNotNull('payments.reversed_at'))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sq) use ($search): void {
                    $sq->where('students.name', 'like', "%{$search}%")
                        ->orWhere('students.nis', 'like', "%{$search}%")
                        ->orWhere('payments.receipt_number', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payment_allocations.id');
    }

    /**
     * @param  Collection<int, PaymentAllocation>  $allocations
     * @param  list<int>  $yearIds
     * @return list<array<string, mixed>>
     */
    private function formatPaymentRows(Collection $allocations, array $yearIds): array
    {
        $studentIds = $allocations
            ->map(static fn (PaymentAllocation $a): int => $a->invoice->student_id)
            ->unique()
            ->values()
            ->all();

        $classroomsByStudent = $this->classroomsForStudents($studentIds, $yearIds);

        return $allocations->map(function (PaymentAllocation $a) use ($classroomsByStudent): array {
            $payment = $a->payment;
            $invoice = $a->invoice;
            $student = $invoice->student;
            $methodLabel = $payment->method->label();
            if ($payment->reference !== null && $payment->reference !== '') {
                $methodLabel .= ' · '.$payment->reference;
            }

            return [
                'id' => $a->id,
                'payment_id' => $payment->id,
                'student_id' => $student->id,
                'student_name' => $student->name,
                'student_nis' => $student->nis,
                'classroom_name' => $classroomsByStudent[$student->id] ?? '-',
                'receipt_number' => $payment->receipt_number,
                'paid_at' => $payment->paid_at->toIso8601String(),
                'period' => $invoice->period?->format('Y-m'),
                'period_label' => $invoice->period !== null
                    ? $invoice->period->locale('id')->translatedFormat('M Y')
                    : $invoice->description,
                'amount' => $a->amount,
                'method_label' => $methodLabel,
                'receiver_name' => $payment->receiver?->name ?? 'Sistem',
                'is_reversed' => $payment->reversed_at !== null,
                'reversed_at' => $payment->reversed_at?->toIso8601String(),
                'reversal_reason' => $payment->reversal_reason,
            ];
        })->values()->all();
    }

    /**
     * @param  list<int>  $yearIds
     * @return Builder<Student>
     */
    private function recapQuery(
        int $unitId,
        array $yearIds,
        ?string $yearStart,
        ?string $yearEnd,
        string $month,
        ?int $classroomId,
        string $status,
        string $search,
    ): Builder {
        if ($unitId <= 0 || $yearIds === [] || $yearStart === null || $yearEnd === null) {
            return Student::query()->whereRaw('1 = 0');
        }

        $invoiceAgg = Invoice::query()
            ->join('fee_types', 'fee_types.id', '=', 'invoices.fee_type_id')
            ->where('fee_types.category', 'spp')
            ->where('invoices.status', '!=', InvoiceStatus::Cancelled->value)
            ->whereBetween('invoices.period', [$yearStart, $yearEnd])
            ->when($month !== '', fn (Builder $q) => $q->whereDate('invoices.period', "{$month}-01"))
            ->groupBy('invoices.student_id')
            ->selectRaw('invoices.student_id, COALESCE(SUM(invoices.amount - invoices.adjustment_total), 0) as spp_billed, COALESCE(SUM(invoices.paid_total), 0) as spp_paid');

        return Student::query()
            ->leftJoinSub($invoiceAgg, 'spp_agg', 'spp_agg.student_id', '=', 'students.id')
            ->select([
                'students.id',
                'students.nis',
                'students.name',
                'students.unit_id',
            ])
            ->where('students.unit_id', $unitId)
            ->when($classroomId !== null, function (Builder $q) use ($classroomId, $yearIds): void {
                $q->whereHas('enrollments', fn (Builder $eq) => $eq->where('classroom_id', $classroomId)->whereIn('academic_year_id', $yearIds));
            }, function (Builder $q) use ($yearIds): void {
                $q->where(function (Builder $sub) use ($yearIds): void {
                    $sub->whereHas('enrollments', fn (Builder $eq) => $eq->whereIn('academic_year_id', $yearIds))
                        ->orWhereNotNull('spp_agg.student_id');
                });
            })
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $sq) => $sq->where('students.name', 'like', "%{$search}%")->orWhere('students.nis', 'like', "%{$search}%")))
            ->when($status === 'paid', fn (Builder $q) => $q->whereRaw('COALESCE(spp_agg.spp_billed, 0) > 0 AND COALESCE(spp_agg.spp_billed, 0) - COALESCE(spp_agg.spp_paid, 0) <= 0'))
            ->when($status === 'partial', fn (Builder $q) => $q->whereRaw('COALESCE(spp_agg.spp_paid, 0) > 0 AND COALESCE(spp_agg.spp_billed, 0) - COALESCE(spp_agg.spp_paid, 0) > 0'))
            ->when($status === 'unpaid', fn (Builder $q) => $q->whereRaw('COALESCE(spp_agg.spp_billed, 0) > 0 AND COALESCE(spp_agg.spp_paid, 0) = 0'))
            ->orderBy('students.name')
            ->orderBy('students.id');
    }

    /**
     * @param  Collection<int, Student>  $students
     * @param  list<int>  $yearIds
     * @param  list<array{value: string, label: string, short: string}>  $yearMonths
     * @return list<array<string, mixed>>
     */
    private function formatRecapRows(
        Collection $students,
        array $yearIds,
        ?string $yearStart,
        ?string $yearEnd,
        string $month,
        array $yearMonths,
    ): array {
        $studentIds = $students->pluck('id')->all();
        if ($studentIds === [] || $yearStart === null || $yearEnd === null) {
            return [];
        }

        $classroomsByStudent = $this->classroomsForStudents($studentIds, $yearIds);

        $invoices = Invoice::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->whereHas('feeType', fn (Builder $q) => $q->where('category', 'spp'))
            ->whereBetween('period', [$yearStart, $yearEnd])
            ->when($month !== '', fn (Builder $q) => $q->whereDate('period', "{$month}-01"))
            ->get(['id', 'student_id', 'period', 'amount', 'adjustment_total', 'paid_total']);

        /** @var array<int, array<string, array{billed: int, paid: int}>> $byStudentMonth */
        $byStudentMonth = [];
        foreach ($invoices as $inv) {
            $ym = $inv->period?->format('Y-m');
            if ($ym === null) {
                continue;
            }
            $byStudentMonth[$inv->student_id][$ym] ??= ['billed' => 0, 'paid' => 0];
            $byStudentMonth[$inv->student_id][$ym]['billed'] += max(0, $inv->amount - $inv->adjustment_total);
            $byStudentMonth[$inv->student_id][$ym]['paid'] += $inv->paid_total;
        }

        return $students->map(function (Student $s) use ($classroomsByStudent, $byStudentMonth, $yearMonths): array {
            $months = [];
            $totalBilled = 0;
            $totalPaid = 0;

            foreach ($yearMonths as $m) {
                $ym = $m['value'];
                $cell = $byStudentMonth[$s->id][$ym] ?? null;
                if ($cell === null) {
                    $months[$ym] = ['status' => 'none', 'billed' => 0, 'paid' => 0, 'remaining' => 0];

                    continue;
                }

                $billed = $cell['billed'];
                $paid = $cell['paid'];
                $remaining = max(0, $billed - $paid);
                $totalBilled += $billed;
                $totalPaid += $paid;

                $cellStatus = match (true) {
                    $remaining === 0 => 'paid',
                    $paid > 0 => 'partial',
                    default => 'unpaid',
                };

                $months[$ym] = [
                    'status' => $cellStatus,
                    'billed' => $billed,
                    'paid' => $paid,
                    'remaining' => $remaining,
                ];
            }

            return [
                'student_id' => $s->id,
                'student_nis' => $s->nis,
                'student_name' => $s->name,
                'classroom_name' => $classroomsByStudent[$s->id] ?? '-',
                'months' => $months,
                'total_billed' => $totalBilled,
                'total_paid' => $totalPaid,
                'total_remaining' => max(0, $totalBilled - $totalPaid),
            ];
        })->values()->all();
    }

    /**
     * @param  list<int>  $studentIds
     * @param  list<int>  $yearIds
     * @return array<int, string>
     */
    private function classroomsForStudents(array $studentIds, array $yearIds): array
    {
        if ($studentIds === [] || $yearIds === []) {
            return [];
        }

        return Enrollment::query()
            ->join('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
            ->with('classroom:id,name')
            ->whereIn('enrollments.academic_year_id', $yearIds)
            ->whereIn('enrollments.student_id', $studentIds)
            ->orderBy('academic_years.starts_on')
            ->orderBy('enrollments.id')
            ->get(['enrollments.*'])
            ->mapWithKeys(static fn (Enrollment $e): array => [$e->student_id => $e->classroom->name])
            ->all();
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @return array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    private function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
