<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Unit;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    public function __construct(private readonly SettingsRepository $settings) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Invoice::class);

        $search = trim($request->string('search')->toString());
        $unit = $request->integer('unit') ?: null;
        $arrearsOnly = $request->boolean('arrears');

        $billed = Invoice::query()->whereColumn('invoices.student_id', 'students.id')->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(amount - adjustment_total), 0)');
        $paid = Invoice::query()->whereColumn('invoices.student_id', 'students.id')->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(paid_total), 0)');
        $open = Invoice::query()->whereColumn('invoices.student_id', 'students.id')
            ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])->selectRaw('COUNT(*)');

        $students = Student::query()->with('unit:id,code')
            ->select(['students.id', 'students.nis', 'students.name', 'students.unit_id', 'students.status'])
            ->selectSub($billed, 'billed')->selectSub($paid, 'paid')->selectSub($open, 'open_count')
            ->where('students.status', StudentStatus::Active)
            ->when($unit !== null, fn (Builder $q) => $q->where('students.unit_id', $unit))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->whereLike('students.name', "%{$search}%")->orWhereLike('students.nis', "%{$search}%")))
            ->when($arrearsOnly, fn (Builder $q) => $q->whereExists(
                Invoice::query()->select(DB::raw(1))->whereColumn('invoices.student_id', 'students.id')
                    ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ))
            ->orderBy('students.name')
            ->paginate(25)->withQueryString();

        return Inertia::render('admin/billing/spp-cards', [
            'rows' => [
                'data' => array_map(fn (Student $s): array => [
                    'id' => $s->id, 'nis' => $s->nis, 'name' => $s->name, 'unit' => $s->unit->code,
                    'billed' => (int) $s->getAttribute('billed'), 'paid' => (int) $s->getAttribute('paid'),
                    'remaining' => max(0, (int) $s->getAttribute('billed') - (int) $s->getAttribute('paid')),
                    'open_count' => (int) $s->getAttribute('open_count'),
                ], $students->items()),
                'meta' => [
                    'current_page' => $students->currentPage(), 'last_page' => $students->lastPage(), 'per_page' => $students->perPage(),
                    'total' => $students->total(), 'from' => $students->firstItem(), 'to' => $students->lastItem(),
                ],
            ],
            'filters' => ['search' => $search, 'unit' => $unit, 'arrears' => $arrearsOnly],
            'unitOptions' => Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
                ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
        ]);
    }

    public function pdf(Student $student): HttpResponse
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

        $pdf = Pdf::loadView('pdf.spp-card', [
            'foundationName' => $identity['foundation_name'] ?: $identity['app_name'],
            'address' => $identity['address'],
            'student' => ['name' => $student->name, 'nis' => $student->nis, 'unit' => $student->unit->name],
            'invoices' => $invoiceRows,
            'payments' => $payments->map(fn (Payment $p): array => [
                $p->paid_at->timezone(AppTimezone::name())->format('d/m/Y'), $p->receipt_number, $p->method->label(),
                Money::format($p->amount), $p->reversed_at !== null ? 'Dibatalkan: '.$p->reversal_reason : 'Sah',
            ])->all(),
            'billed' => Money::format($billed), 'paid' => Money::format($paid), 'remaining' => Money::format(max(0, $billed - $paid)),
            'printedAt' => CarbonImmutable::now(AppTimezone::name())->translatedFormat('d F Y H.i').' WITA',
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="kartu-spp-'.$student->nis.'.pdf"',
        ]);
    }
}
