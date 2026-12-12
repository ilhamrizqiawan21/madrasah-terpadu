<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing\ReceiptPdfService;
use App\Support\UnitScope;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReceiptController extends Controller
{
    public function __construct(
        private readonly ReceiptPdfService $pdf,
    ) {}

    public function staff(Request $request, Payment $payment): Response
    {
        Gate::authorize('viewAny', Payment::class);

        // Pengguna terikat unit hanya mengunduh kuitansi siswa unitnya (ADR-050 butir 8).
        $user = $request->user();
        if ($user instanceof User && UnitScope::boundUnitId($user) !== null) {
            $unitId = Student::withTrashed()->whereKey($payment->student_id)->value('unit_id');
            abort_unless(UnitScope::allows($user, $unitId === null ? null : (int) $unitId), 403, 'Anda hanya dapat mengakses data unit Anda sendiri.');
        }

        return $this->pdf->download($payment);
    }

    public function guardian(Student $student, Payment $payment): Response
    {
        if ($payment->student_id !== $student->id) {
            abort(404);
        }

        return $this->pdf->download($payment);
    }
}
