<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Bayar Cepat Massal (paritas Kartu SPP aplikasi lama): melunasi sisa tagihan satu pos biaya untuk
 * banyak siswa sekaligus. Setiap siswa = satu pembayaran + kuitansi sendiri lewat ManualPaymentService,
 * jadi posting Buku Kas Umum, notifikasi wali, dan audit tetap sama dengan kasir satuan.
 * Siswa diproses satu per satu; yang gagal dilaporkan tanpa membatalkan yang lain.
 */
final class BulkPaymentService
{
    public function __construct(private readonly ManualPaymentService $payments) {}

    /**
     * Tagihan terbuka satu pos biaya (opsional satu periode) per siswa.
     *
     * @param  list<int>  $studentIds
     * @return array<int, list<Invoice>>
     */
    public function openInvoices(array $studentIds, int $feeTypeId, ?CarbonImmutable $period): array
    {
        return Invoice::query()->whereIn('student_id', $studentIds)->where('fee_type_id', $feeTypeId)
            ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ->when($period !== null, fn ($q) => $q->whereYear('period', (string) $period->year)->whereMonth('period', (string) $period->month))
            ->orderBy('due_date')->orderBy('id')->get()
            ->groupBy('student_id')->map(fn ($g) => array_values($g->all()))->all();
    }

    /**
     * @param  list<int>  $studentIds
     * @return array{paid: int, total: int, failed: list<string>}
     */
    public function pay(User $actor, array $studentIds, int $feeTypeId, ?CarbonImmutable $period, PaymentMethod $method, ?string $reference): array
    {
        $byStudent = $this->openInvoices($studentIds, $feeTypeId, $period);
        if ($byStudent === []) {
            throw ValidationException::withMessages(['student_ids' => 'Siswa yang dipilih tidak punya tagihan terbuka untuk pos biaya ini.']);
        }

        $students = Student::query()->whereIn('id', array_keys($byStudent))->get()->keyBy('id');
        $paid = $total = 0;
        $failed = [];
        foreach ($byStudent as $studentId => $invoices) {
            $student = $students[$studentId];
            try {
                $payment = $this->payments->receive($actor, $student, $method, array_map(
                    fn (Invoice $i): array => ['invoice_id' => $i->id, 'amount' => $i->remaining()],
                    array_values(array_filter($invoices, fn (Invoice $i): bool => $i->remaining() > 0)),
                ), $reference);
                $paid++;
                $total += $payment->amount;
            } catch (ValidationException $e) {
                $failed[] = $student->name.': '.collect($e->errors())->flatten()->first();
            }
        }

        return ['paid' => $paid, 'total' => $total, 'failed' => $failed];
    }
}
