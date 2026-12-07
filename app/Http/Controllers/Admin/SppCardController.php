<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Billing\BulkPaymentService;
use App\Services\Ppdb\PpdbStudentPaymentHistory;
use App\Services\Reports\ReportExportService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Keuangan Siswa > Kartu SPP: cari siswa dengan ringkasan tagihan, buka kartu tagihan + riwayat
 * pembayaran, dan cetak kartu (A4). Halaman kartu per siswa memakai InvoiceController::studentCard.
 */
class SppCardController extends Controller
{
    public const array STATUSES = ['all' => 'Semua siswa', 'overdue' => 'Menunggak (lewat tempo)', 'upcoming' => 'Belum jatuh tempo', 'paid' => 'Lunas semua'];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ReportExportService $exports,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Invoice::class);

        $f = $this->filters($request);
        $students = $this->studentQuery($f)->paginate(25)->withQueryString();
        $bulk = $this->bulkCandidates($request, $f);
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        return Inertia::render('admin/billing/spp-cards', [
            'rows' => [
                'data' => array_map(fn (Student $s): array => $this->present($s), $students->items()),
                'meta' => [
                    'current_page' => $students->currentPage(), 'last_page' => $students->lastPage(), 'per_page' => $students->perPage(),
                    'total' => $students->total(), 'from' => $students->firstItem(), 'to' => $students->lastItem(),
                ],
            ],
            'counts' => $this->statusCounts($f),
            'filters' => [...$f, 'bulk_fee' => $bulk['fee'], 'bulk_period' => $bulk['period']],
            'bulk' => $bulk['rows'],
            'unitOptions' => Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
                ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'classroomOptions' => $yearId === null ? [] : Classroom::query()->where('academic_year_id', $yearId)
                ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))->orderBy('name')->get(['id', 'name'])
                ->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name])->values()->all(),
            'feeTypeOptions' => FeeType::query()->where('is_active', true)
                ->when($f['unit'] !== null, fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereNull('unit_id')->orWhere('unit_id', $f['unit'])))
                ->orderBy('name')->get(['id', 'name'])->map(fn (FeeType $t): array => ['value' => (string) $t->id, 'label' => $t->name])->values()->all(),
            'methodOptions' => [
                ['value' => PaymentMethod::Cash->value, 'label' => PaymentMethod::Cash->label()],
                ['value' => PaymentMethod::Transfer->value, 'label' => PaymentMethod::Transfer->label()],
            ],
            'canPay' => $request->user() instanceof User && $request->user()->can(Permission::PaymentsReceive->value),
        ]);
    }

    public function recapPdf(Request $request): HttpResponse
    {
        Gate::authorize('viewAny', Invoice::class);
        $f = $this->filters($request);
        $rows = [];
        $sum = [0, 0, 0];
        $no = 0;
        foreach ($this->studentQuery($f)->limit(5000)->get() as $s) {
            $r = $this->present($s);
            $sum[0] += $r['billed'];
            $sum[1] += $r['paid'];
            $sum[2] += $r['remaining'];
            $rows[] = [(string) ++$no, $r['nis'], $r['name'], $r['unit'], $r['billed'], $r['paid'], $r['remaining'], $r['overdue_count'] > 0 ? 'Menunggak' : ($r['open_count'] > 0 ? 'Belum jatuh tempo' : 'Lunas')];
        }
        $rows[] = ['', '', 'JUMLAH', '', $sum[0], $sum[1], $sum[2], ''];

        return $this->exports->toPdfResponse('rekap-spp.pdf', 'Rekapitulasi Realisasi & Piutang SPP Siswa', self::STATUSES[$f['status']].' · '.count($rows) - 1 .' siswa',
            ['No', 'NIS', 'Nama siswa', 'Unit', 'Total beban (Rp)', 'Terbayar (Rp)', 'Sisa piutang (Rp)', 'Status'], $rows);
    }

    public function bulkPay(Request $request, BulkPaymentService $bulk): RedirectResponse
    {
        $data = $request->validate([
            'fee_type_id' => ['required', 'integer', 'exists:fee_types,id'],
            'period' => ['nullable', 'date_format:Y-m'],
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer'],
            'method' => ['required', 'in:'.PaymentMethod::Cash->value.','.PaymentMethod::Transfer->value],
            'reference' => ['nullable', 'string', 'max:120'],
        ], [], ['fee_type_id' => 'pos biaya', 'student_ids' => 'siswa', 'method' => 'metode pembayaran']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $result = $bulk->pay($user, array_values(array_map('intval', $data['student_ids'])), (int) $data['fee_type_id'],
            isset($data['period']) ? CarbonImmutable::createFromFormat('!Y-m', (string) $data['period'], AppTimezone::name()) : null,
            PaymentMethod::from((string) $data['method']), $data['reference'] ?? null);

        $message = "{$result['paid']} siswa dilunasi, total ".Money::format($result['total']).'. Kuitansi tersimpan di kartu tiap siswa.';
        if ($result['failed'] !== []) {
            $message .= ' Gagal: '.implode('; ', array_slice($result['failed'], 0, 3)).(count($result['failed']) > 3 ? '…' : '');
        }
        Inertia::flash('toast', ['type' => $result['failed'] === [] ? 'success' : 'warning', 'message' => $message]);

        return back();
    }

    /**
     * @return array{search: string, unit: int|null, classroom: int|null, status: string}
     */
    private function filters(Request $request): array
    {
        $status = $request->string('status')->toString();
        if ($request->boolean('arrears') && $status === '') {
            $status = 'overdue';
        }

        return [
            'search' => trim($request->string('search')->toString()),
            'unit' => $request->integer('unit') ?: null,
            'classroom' => $request->integer('classroom') ?: null,
            'status' => isset(self::STATUSES[$status]) ? $status : 'all',
        ];
    }

    /**
     * @param  array{search: string, unit: int|null, classroom: int|null, status: string}  $f
     * @return Builder<Student>
     */
    private function studentQuery(array $f, bool $withStatus = true): Builder
    {
        $search = $f['search'];
        $unit = $f['unit'];
        $today = CarbonImmutable::now(AppTimezone::name())->toDateString();
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        $billed = Invoice::query()->whereColumn('invoices.student_id', 'students.id')->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(amount - adjustment_total), 0)');
        $paid = Invoice::query()->whereColumn('invoices.student_id', 'students.id')->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(paid_total), 0)');
        $open = Invoice::query()->whereColumn('invoices.student_id', 'students.id')
            ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])->selectRaw('COUNT(*)');

        $overdue = Invoice::query()->whereColumn('invoices.student_id', 'students.id')
            ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])->whereDate('due_date', '<', $today)->selectRaw('COUNT(*)');
        $openIds = fn () => Invoice::query()->select('student_id')->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value]);
        $overdueIds = fn () => $openIds()->whereDate('due_date', '<', $today);

        return Student::query()->with('unit:id,code')
            ->select(['students.id', 'students.nis', 'students.name', 'students.unit_id', 'students.status'])
            ->selectSub($billed, 'billed')->selectSub($paid, 'paid')->selectSub($open, 'open_count')->selectSub($overdue, 'overdue_count')
            ->where('students.status', StudentStatus::Active)
            ->when($unit !== null, fn (Builder $q) => $q->where('students.unit_id', $unit))
            ->when($f['classroom'] !== null, fn (Builder $q) => $q->whereIn('students.id', Enrollment::query()->select('student_id')
                ->where('classroom_id', $f['classroom'])->when($yearId !== null, fn (Builder $e) => $e->where('academic_year_id', $yearId))))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('students.name', "%{$search}%")->orWhereLike('students.nis', "%{$search}%")))
            ->when($withStatus && $f['status'] === 'overdue', fn (Builder $q) => $q->whereIn('students.id', $overdueIds()))
            ->when($withStatus && $f['status'] === 'upcoming', fn (Builder $q) => $q->whereIn('students.id', $openIds())->whereNotIn('students.id', $overdueIds()))
            ->when($withStatus && $f['status'] === 'paid', fn (Builder $q) => $q->whereNotIn('students.id', $openIds())
                ->whereIn('students.id', Invoice::query()->select('student_id')->where('status', InvoiceStatus::Paid->value)))
            ->orderBy('students.name');
    }

    /**
     * @param  array{search: string, unit: int|null, classroom: int|null, status: string}  $f
     * @return array<string, int>
     */
    private function statusCounts(array $f): array
    {
        $out = [];
        foreach (array_keys(self::STATUSES) as $status) {
            $out[$status] = $this->studentQuery([...$f, 'status' => $status])->reorder()->count();
        }

        return $out;
    }

    /**
     * Daftar siswa (sesuai saringan) yang punya tagihan terbuka pada pos biaya + periode yang dipilih.
     *
     * @param  array{search: string, unit: int|null, classroom: int|null, status: string}  $f
     * @return array{fee: int|null, period: string|null, rows: list<array{id: int, nis: string, name: string, invoices: int, amount: int}>}
     */
    private function bulkCandidates(Request $request, array $f): array
    {
        $fee = $request->integer('bulk_fee') ?: null;
        $periodRaw = $request->string('bulk_period')->toString();
        $period = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodRaw) === 1 ? $periodRaw : null;
        if ($fee === null) {
            return ['fee' => null, 'period' => $period, 'rows' => []];
        }

        $students = $this->studentQuery([...$f, 'status' => 'all'], false)->limit(500)->get(['students.id', 'students.nis', 'students.name'])->keyBy('id');
        $open = app(BulkPaymentService::class)->openInvoices(array_values($students->keys()->map(fn (mixed $id): int => (int) $id)->all()), $fee,
            $period === null ? null : CarbonImmutable::createFromFormat('!Y-m', $period, AppTimezone::name()));
        $rows = [];
        foreach ($open as $studentId => $invoices) {
            $s = $students[$studentId];
            $rows[] = ['id' => (int) $studentId, 'nis' => (string) $s->nis, 'name' => (string) $s->name, 'invoices' => count($invoices),
                'amount' => array_sum(array_map(fn (Invoice $i): int => $i->remaining(), $invoices))];
        }
        usort($rows, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return ['fee' => $fee, 'period' => $period, 'rows' => $rows];
    }

    /**
     * @return array{id: int, nis: string, name: string, unit: string, billed: int, paid: int, remaining: int, open_count: int, overdue_count: int}
     */
    private function present(Student $s): array
    {
        return [
            'id' => $s->id, 'nis' => $s->nis, 'name' => $s->name, 'unit' => $s->unit->code,
            'billed' => (int) $s->getAttribute('billed'), 'paid' => (int) $s->getAttribute('paid'),
            'remaining' => max(0, (int) $s->getAttribute('billed') - (int) $s->getAttribute('paid')),
            'open_count' => (int) $s->getAttribute('open_count'), 'overdue_count' => (int) $s->getAttribute('overdue_count'),
        ];
    }

    public function pdf(Student $student, PpdbStudentPaymentHistory $ppdbHistory): HttpResponse
    {
        Gate::authorize('viewAny', Invoice::class);
        $student->load('unit:id,name');
        $identity = $this->settings->identity();

        $invoices = Invoice::query()->with('feeType:id,name')->where('student_id', $student->id)
            ->orderBy('due_date')->orderBy('id')->get();
        $billed = $paid = 0;
        $invoiceRows = [];
        foreach ($invoices as $i) {
            $cancelled = $i->status === InvoiceStatus::Cancelled;
            if (! $cancelled) {
                $billed += max(0, $i->amount - $i->adjustment_total);
                $paid += $i->paid_total;
            }
            $invoiceRows[] = [
                $i->description, $i->feeType->name, $i->due_date->format('d/m/Y'),
                Money::format(max(0, $i->amount - $i->adjustment_total)), Money::format($i->paid_total),
                Money::format($cancelled ? 0 : $i->remaining()), $i->status->label(),
            ];
        }

        $payments = Payment::query()->where('student_id', $student->id)->orderBy('paid_at')->get();

        $date = static fn (?string $iso): string => $iso === null ? '-' : CarbonImmutable::parse($iso)->timezone(AppTimezone::name())->format('d/m/Y');
        $ppdbRows = [];
        foreach ($ppdbHistory->forStudent($student) as $h) {
            if ($h['fee'] !== null) {
                $ppdbRows[] = ['Biaya formulir pendaftaran · '.$h['registration_number'], $date($h['fee']['paid_at']), $h['fee']['method'],
                    Money::format($h['fee']['amount']), $h['fee']['reference'] ?? 'Lunas'];
            }
            foreach ($h['entrance_bills'] as $b) {
                $lines = implode('; ', array_map(static fn (array $l): string => $l['label'].' '.Money::format($l['amount']), $b['lines']));
                $ppdbRows[] = ['Uang pangkal · '.$h['registration_number'].' ('.$lines.')', $date($b['paid_at']), $b['method'] ?? '-',
                    Money::format($b['amount']), match (true) {
                        $b['voided'] => 'Dibatalkan'.($b['void_reason'] !== null ? ': '.$b['void_reason'] : ''),
                        $b['paid_at'] !== null => $b['reference'] ?? 'Lunas',
                        default => 'Belum lunas',
                    }];
            }
        }

        $pdf = Pdf::loadView('pdf.spp-card', [
            'foundationName' => $identity['foundation_name'] ?: $identity['app_name'],
            'address' => $identity['address'],
            'student' => ['name' => $student->name, 'nis' => $student->nis, 'unit' => $student->unit->name],
            'invoices' => $invoiceRows,
            'payments' => $payments->map(fn (Payment $p): array => [
                $p->paid_at->timezone(AppTimezone::name())->format('d/m/Y'), $p->receipt_number, $p->method->label(),
                Money::format($p->amount), $p->reversed_at !== null ? 'Dibatalkan: '.$p->reversal_reason : 'Sah',
            ])->all(),
            'ppdb' => $ppdbRows,
            'billed' => Money::format($billed), 'paid' => Money::format($paid), 'remaining' => Money::format(max(0, $billed - $paid)),
            'printedAt' => CarbonImmutable::now(AppTimezone::name())->translatedFormat('d F Y H.i').' WITA',
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="kartu-spp-'.$student->nis.'.pdf"',
        ]);
    }
}
