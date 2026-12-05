<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\BehaviorRecordStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\Student;
use App\Models\User;
use App\Services\Behavior\StudentPointSummaryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Poin Saya (ADR-061): siswa melihat saldo, perkembangan per bulan, riwayat, voucher, dan penawaran
 * yang bisa ditukar di kasir kantin. Baca-saja; penukaran tetap di kasir atau lewat wali/BK.
 */
class PointController extends Controller
{
    public function __invoke(Request $request, StudentPointSummaryService $points): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $student = Student::query()->with('unit')->where('user_id', $user->id)->first();
        abort_if($student === null, 404);

        $year = AcademicYear::query()->where('is_active', true)->first();
        $classroom = $year === null ? null : $student->enrollments()
            ->where('academic_year_id', $year->id)
            ->with('classroom:id,name')
            ->first()?->classroom;
        $balances = $points->balances($student, $year);

        $records = $year === null ? [] : BehaviorRecord::query()
            ->with('pointRule:id,name')
            ->where('student_id', $student->id)->where('academic_year_id', $year->id)
            ->where('status', BehaviorRecordStatus::Active->value)
            ->orderByDesc('occurred_on')->orderByDesc('id')->limit(30)->get()
            ->map(fn (BehaviorRecord $record): array => [
                'id' => $record->id,
                'rule_name' => $record->pointRule->name,
                'category' => $record->category->value,
                'category_label' => $record->category->label(),
                'points' => $record->points,
                'occurred_on' => $record->occurred_on->toDateString(),
                'note' => $record->note,
            ])->values()->all();

        return Inertia::render('student/points', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit' => $student->unit->name,
                'classroom' => $classroom?->name,
            ],
            'summary' => $balances,
            'monthly' => $points->monthly($student, $year),
            'records' => $records,
            'offers' => $points->offers($student, $balances['merit']),
            'vouchers' => $points->vouchers($student),
        ]);
    }
}
