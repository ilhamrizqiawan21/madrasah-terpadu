<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Akun siswa resmi: biodata baca-saja dan akses keamanan akun. */
class AccountController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->with('unit')->where('user_id', $user->id)->firstOrFail();
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        $classroom = $yearId === null ? null : $student->enrollments()
            ->where('academic_year_id', $yearId)
            ->with('classroom.homeroomTeacher:id,name')
            ->first()?->classroom;

        return Inertia::render('student/account', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit' => $student->unit->name,
                'classroom' => $classroom?->name,
                'homeroom_teacher' => $classroom?->homeroomTeacher?->name,
            ],
            'account' => [
                'username' => $user->username,
            ],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }
}
