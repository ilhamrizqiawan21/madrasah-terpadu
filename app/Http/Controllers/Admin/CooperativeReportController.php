<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\CooperativeSale;
use App\Models\Enrollment;
use App\Models\Unit;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\PeriodRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan > Penjualan Koperasi & Seragam: realisasi penjualan per periode (penjualan yang dibatalkan
 * tidak dihitung), saringan unit/rombel/jalur bayar, ringkasan omzet, dan barang terlaris.
 */
class CooperativeReportController extends Controller
{
    public function __construct(private readonly ReportExportService $exports) {}

    public function index(Request $request): Response|HttpResponse|BinaryFileResponse
    {
        $f = $this->filters($request);
        $export = $request->string('export')->toString();
        if ($export === 'pdf' || $export === 'excel') {
            return $this->export($f, $export);
        }

        $paginator = $this->query($f)->with(['student:id,nis,name', 'unit:id,code'])
            ->orderByDesc('sold_at')->orderByDesc('id')->paginate(50)->withQueryString();
        $classes = $this->classesOf(array_map(fn (CooperativeSale $s): int => $s->student_id, $paginator->items()));
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        return Inertia::render('admin/reports/cooperative', [
            'rows' => [
                'data' => array_values(array_map(fn (CooperativeSale $s): array => [
                    'id' => $s->id,
                    'sold_at' => $s->sold_at->timezone(AppTimezone::name())->toIso8601String(),
                    'nis' => $s->student->nis, 'student_name' => $s->student->name,
                    'classroom' => $classes[$s->student_id] ?? '-', 'unit_code' => $s->unit->code,
                    'item' => trim("{$s->product_name} {$s->product_size}"), 'qty' => $s->qty,
                    'unit_price' => $s->unit_price, 'total' => $s->total,
                    'payment_label' => CooperativeSale::METHODS[$s->payment_method] ?? $s->payment_method,
                    'payment_method' => $s->payment_method,
                ], $paginator->items())),
                'meta' => [
                    'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
                ],
            ],
            'summary' => $this->summary($f),
            'topItems' => $this->topItems($f),
            'filters' => [
                'period' => $f['period'], 'from' => $f['fromInput'], 'to' => $f['toInput'],
                'unit' => $f['unit'], 'classroom' => $f['classroom'], 'method' => $f['method'], 'search' => $f['search'],
            ],
            'periodLabel' => $f['label'],
            'periodOptions' => PeriodRange::options(),
            'unitOptions' => array_values(Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
                ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all()),
            'classroomOptions' => $yearId === null ? [] : array_values(Classroom::query()->where('academic_year_id', $yearId)->where('is_active', true)
                ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))
                ->orderBy('unit_id')->orderBy('grade')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name])->all()),
            'methodOptions' => array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys(CooperativeSale::METHODS), CooperativeSale::METHODS),
        ]);
    }

    /**
     * @param  array{period: string, label: string, start: ?CarbonImmutable, end: ?CarbonImmutable, fromInput: ?string, toInput: ?string, unit: ?int, classroom: ?int, method: ?string, search: string}  $f
     */
    private function export(array $f, string $format): HttpResponse|BinaryFileResponse
    {
        $sales = $this->query($f)->with(['student:id,nis,name', 'unit:id,code'])->orderBy('sold_at')->orderBy('id')->limit(5000)->get();
        $classes = $this->classesOf($sales->pluck('student_id')->map(fn (mixed $id): int => (int) $id)->all());
        $headers = ['No', 'Tanggal', 'NIS', 'Nama siswa', 'Rombel', 'Barang & ukuran', 'Qty', 'Harga satuan (Rp)', 'Total (Rp)', 'Metode bayar'];
        $rows = [];
        foreach ($sales->values() as $i => $s) {
            $rows[] = [
                $i + 1, $s->sold_at->timezone(AppTimezone::name())->format('d/m/Y H.i'), $s->student->nis, $s->student->name,
                $classes[$s->student_id] ?? '-', trim("{$s->product_name} {$s->product_size}"), $s->qty, $s->unit_price, $s->total,
                CooperativeSale::METHODS[$s->payment_method] ?? $s->payment_method,
            ];
        }

        if ($format === 'excel') {
            return $this->exports->toXlsxResponse('penjualan-koperasi.xlsx', $headers, $rows);
        }
        $sum = $this->summary($f);

        return $this->exports->toPdfResponse(
            'penjualan-koperasi.pdf',
            'Laporan Penjualan Koperasi & Seragam',
            "{$f['label']} · Omzet ".Money::format($sum['revenue'])." · {$sum['qty']} barang · {$sum['count']} transaksi",
            $headers,
            $rows,
        );
    }

    /**
     * @param  array{start: ?CarbonImmutable, end: ?CarbonImmutable, unit: ?int, classroom: ?int, method: ?string, search: string}  $f
     * @return array{revenue: int, qty: int, count: int, wallet: int, invoice: int}
     */
    private function summary(array $f): array
    {
        $rows = $this->query($f)->get(['qty', 'total', 'payment_method']);

        return [
            'revenue' => (int) $rows->sum('total'),
            'qty' => (int) $rows->sum('qty'),
            'count' => $rows->count(),
            'wallet' => (int) $rows->where('payment_method', CooperativeSale::METHOD_WALLET)->sum('total'),
            'invoice' => (int) $rows->where('payment_method', CooperativeSale::METHOD_INVOICE)->sum('total'),
        ];
    }

    /**
     * @param  array{start: ?CarbonImmutable, end: ?CarbonImmutable, unit: ?int, classroom: ?int, method: ?string, search: string}  $f
     * @return list<array{label: string, qty: int, revenue: int}>
     */
    private function topItems(array $f): array
    {
        $groups = $this->query($f)->get(['product_name', 'product_size', 'qty', 'total'])
            ->groupBy(fn (CooperativeSale $s): string => trim("{$s->product_name} {$s->product_size}"));

        $items = [];
        foreach ($groups as $label => $g) {
            $items[] = ['label' => (string) $label, 'qty' => (int) $g->sum('qty'), 'revenue' => (int) $g->sum('total')];
        }
        usort($items, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return array_slice($items, 0, 8);
    }

    /**
     * @return array{period: string, label: string, start: ?CarbonImmutable, end: ?CarbonImmutable, fromInput: ?string, toInput: ?string, unit: ?int, classroom: ?int, method: ?string, search: string}
     */
    private function filters(Request $request): array
    {
        $range = PeriodRange::fromRequest($request);
        $method = array_key_exists($request->string('method')->toString(), CooperativeSale::METHODS) ? $request->string('method')->toString() : null;

        return [
            'period' => $range->period, 'label' => $range->label, 'start' => $range->start, 'end' => $range->end,
            'fromInput' => $range->fromInput, 'toInput' => $range->toInput,
            'unit' => $request->integer('unit') ?: null, 'classroom' => $request->integer('classroom') ?: null,
            'method' => $method, 'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * @param  array{start: ?CarbonImmutable, end: ?CarbonImmutable, unit: ?int, classroom: ?int, method: ?string, search: string}  $f
     * @return Builder<CooperativeSale>
     */
    private function query(array $f): Builder
    {
        $yearId = $f['classroom'] === null ? null : AcademicYear::query()->where('is_active', true)->value('id');

        return CooperativeSale::query()
            ->whereNull('cancelled_at')
            ->when($f['start'] !== null, fn (Builder $q) => $q->where('sold_at', '>=', $f['start']))
            ->when($f['end'] !== null, fn (Builder $q) => $q->where('sold_at', '<=', $f['end']))
            ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))
            ->when($f['method'] !== null, fn (Builder $q) => $q->where('payment_method', $f['method']))
            ->when($f['classroom'] !== null, fn (Builder $q) => $q->whereHas('student.enrollments', fn (Builder $e) => $e
                ->where('classroom_id', $f['classroom'])->where('academic_year_id', $yearId)))
            ->when($f['search'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereLike('product_name', "%{$f['search']}%")
                ->orWhereHas('student', fn (Builder $s) => $s->whereLike('name', "%{$f['search']}%")->orWhereLike('nis', "%{$f['search']}%"))));
    }

    /**
     * @param  array<int>  $studentIds
     * @return array<int, string>
     */
    private function classesOf(array $studentIds): array
    {
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        if ($studentIds === [] || $yearId === null) {
            return [];
        }

        return Enrollment::query()->with('classroom:id,name')->where('academic_year_id', $yearId)
            ->whereIn('student_id', array_unique($studentIds))->get()
            ->mapWithKeys(fn (Enrollment $e): array => [$e->student_id => $e->classroom->name])->all();
    }
}
