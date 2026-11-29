<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CounselingSession;
use App\Models\DisciplineFollowup;
use App\Models\GuardianSummons;
use App\Models\Student;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Students\StudentProfileService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Profil siswa terpadu (mockup 03): identitas, wali, dan ringkasan semua modul dalam tab.
 */
class StudentProfileController extends Controller
{
    public function __invoke(Request $request, Student $student, StudentProfileService $profile, FeatureFlags $features): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('admin/students/show', [
            ...$profile->build($student),
            'billing' => $features->enabled(Feature::Billing) && $user->can(Permission::InvoicesView->value)
                ? $profile->billing($student)
                : null,
            // Riwayat BK (rahasia): BK, kepala unit, dan wali kelas siswa ini.
            'counseling' => $user->canAny([Permission::CounselingManage->value, Permission::CounselingView->value])
                || $student->enrollments()->whereHas('classroom', fn ($q) => $q->where('homeroom_teacher_id', $user->id))
                    ->whereIn('academic_year_id', AcademicYear::query()->where('is_active', true)->select('id'))->exists()
                ? [
                    'sessions' => CounselingSession::query()->with('counselor:id,name')->where('student_id', $student->id)
                        ->orderByDesc('session_date')->limit(20)->get()
                        ->map(fn (CounselingSession $c): array => [
                            'id' => $c->id, 'date' => $c->session_date->toDateString(),
                            'kind' => CounselingSession::KINDS[$c->kind] ?? $c->kind,
                            'category' => CounselingSession::CATEGORIES[$c->category] ?? $c->category,
                            'problem' => $c->problem, 'action' => $c->action, 'follow_up' => $c->follow_up,
                            'status' => $c->status, 'counselor' => $c->counselor->name,
                        ])->all(),
                    'summons' => GuardianSummons::query()->where('student_id', $student->id)->orderByDesc('meeting_at')->get()
                        ->map(fn (GuardianSummons $g): array => [
                            'id' => $g->id, 'letter_number' => $g->letter_number, 'subject' => $g->subject,
                            'meeting_at' => $g->meeting_at->setTimezone('Asia/Makassar')->toIso8601String(),
                            'pdf_url' => route('admin.counseling.summons.pdf', $g->id, absolute: false),
                        ])->all(),
                    'open_followups' => DisciplineFollowup::query()->with('threshold:id,action_name,points')
                        ->where('student_id', $student->id)->where('status', 'open')->get()
                        ->map(fn (DisciplineFollowup $f): string => "{$f->threshold->action_name} ({$f->threshold->points} poin)")->all(),
                ]
                : null,
            'can' => [
                'manage' => $user->can(Permission::StudentsManage->value),
            ],
        ]);
    }
}
