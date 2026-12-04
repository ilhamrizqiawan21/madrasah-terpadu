<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Domain\Payments\MidtransChannel;
use App\Enums\PaymentMethod;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use Carbon\CarbonImmutable;

/**
 * Format keterangan baku entri Buku Kas baru (ADR-050 butir 7):
 * `<jenis tagihan> <periode ringkas, mis. Jul–Sep 2026> · <nama> (NIS, rombel) · <metode/kanal>`.
 */
final class CashEntryDescriber
{
    /** @var array<int, string> */
    private const array MONTHS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agt', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /**
     * @param  list<Invoice>  $invoices
     */
    public function forStudentPayment(
        FeeType $fee,
        array $invoices,
        Student $student,
        Payment $payment,
        ?string $classroomName = null,
    ): string {
        $period = $this->summarizePeriods($invoices);
        $head = $period !== '' ? "{$fee->name} {$period}" : $fee->name;
        $studentPart = $this->formatStudent($student, $classroomName);
        $methodPart = $this->formatMethod($payment);

        return mb_substr("{$head} · {$studentPart} · {$methodPart}", 0, 255);
    }

    public function forWalletTopup(
        Student $student,
        bool $online,
        ?string $channel = null,
        ?string $classroomName = null,
    ): string {
        $studentPart = $this->formatStudent($student, $classroomName);
        $methodPart = $online
            ? ($channel !== null && $channel !== '' ? 'Midtrans · '.MidtransChannel::label($channel) : 'Midtrans')
            : 'Tunai';

        return mb_substr("Isi Saldo Kantin · {$studentPart} · {$methodPart}", 0, 255);
    }

    public function forPpdbFee(
        string $waveName,
        string $registrationNumber,
        string $applicantName,
        string $methodLabel,
    ): string {
        return mb_substr("Biaya formulir PPDB {$waveName} · {$applicantName} ({$registrationNumber}) · {$methodLabel}", 0, 255);
    }

    /**
     * @param  list<Invoice>  $invoices
     */
    public function summarizePeriods(array $invoices): string
    {
        $months = [];
        foreach ($invoices as $inv) {
            if ($inv->period === null) {
                continue;
            }
            $d = CarbonImmutable::parse($inv->period);
            $ym = $d->format('Y-m');
            $months[$ym] = $d->startOfMonth();
        }

        if ($months === []) {
            return '';
        }

        ksort($months);
        $list = array_values($months);
        $first = $list[0];
        $last = $list[count($list) - 1];

        if (count($list) === 1) {
            return self::MONTHS[$first->month].' '.$first->year;
        }

        $contiguous = true;
        for ($i = 1; $i < count($list); $i++) {
            if (! $list[$i - 1]->addMonth()->isSameMonth($list[$i])) {
                $contiguous = false;
                break;
            }
        }

        if ($contiguous) {
            if ($first->year === $last->year) {
                return self::MONTHS[$first->month].'–'.self::MONTHS[$last->month].' '.$first->year;
            }

            return self::MONTHS[$first->month].' '.$first->year.'–'.self::MONTHS[$last->month].' '.$last->year;
        }

        if (count($list) <= 3 && $first->year === $last->year) {
            $names = array_map(static fn (CarbonImmutable $d): string => self::MONTHS[$d->month], $list);

            return implode(', ', $names).' '.$first->year;
        }

        if ($first->year === $last->year) {
            return self::MONTHS[$first->month].'–'.self::MONTHS[$last->month].' '.$first->year;
        }

        return self::MONTHS[$first->month].' '.$first->year.'–'.self::MONTHS[$last->month].' '.$last->year;
    }

    public function activeClassroomName(int $studentId): ?string
    {
        $enrollment = Enrollment::query()
            ->where('student_id', $studentId)
            ->activeStudents()
            ->whereHas('academicYear', fn ($query) => $query->where('is_active', true))
            ->latest('id')
            ->with('classroom:id,name')
            ->first();

        return $enrollment?->classroom?->name;
    }

    private function formatStudent(Student $student, ?string $classroomName): string
    {
        $classroom = $classroomName ?? $this->activeClassroomName($student->id);
        $meta = array_values(array_filter([
            $student->nis !== '' ? $student->nis : null,
            $classroom !== null && $classroom !== '' ? $classroom : null,
        ]));

        return $meta === []
            ? $student->name
            : "{$student->name} (".implode(', ', $meta).')';
    }

    private function formatMethod(Payment $payment): string
    {
        if ($payment->method === PaymentMethod::Midtrans && $payment->channel !== null && $payment->channel !== '') {
            return 'Midtrans · '.MidtransChannel::label($payment->channel);
        }

        return $payment->method->label();
    }
}
