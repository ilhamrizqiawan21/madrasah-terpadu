<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PpdbApplicant;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda siswa (ADR-047). Baca-saja: status pendaftaran PPDB sampai diterima, lalu data siswa dan kelasnya.
 * Jadwal, tugas, dan nilai siswa belum ada di portal ini.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->with('unit')->where('user_id', $user->id)->first();
        $applicant = PpdbApplicant::query()->with(['wave', 'unit'])->where('user_id', $user->id)->first();

        $classroom = $student?->enrollments()->with('classroom')->latest('id')->first()?->classroom?->name;

        return Inertia::render('student/home', [
            'name' => $user->name,
            'student' => $student === null ? null : [
                'nis' => $student->nis,
                'unit' => $student->unit->name,
                'classroom' => $classroom,
            ],
            'applicant' => $applicant === null ? null : [
                'registration_number' => $applicant->registration_number,
                'wave' => $applicant->wave->name,
                'unit' => $applicant->unit->name,
                'form_fee' => $applicant->wave->form_fee,
                'paid' => $applicant->isPaid(),
                'decision' => PpdbApplicant::DECISIONS[$applicant->decision] ?? PpdbApplicant::DECISIONS['pending'],
                'converted' => $applicant->status === PpdbApplicant::CONVERTED,
            ],
        ]);
    }
}
