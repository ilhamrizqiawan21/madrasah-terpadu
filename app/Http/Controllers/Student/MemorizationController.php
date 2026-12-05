<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Surah;
use App\Models\User;
use App\Services\Quran\MemorizationProgressService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Hafalan siswa resmi baca-saja dan dibatasi pada akun yang masuk. */
class MemorizationController extends Controller
{
    public function __construct(private readonly MemorizationProgressService $progress) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = Student::query()->with('unit')->where('user_id', $user->id)->firstOrFail();
        $year = AcademicYear::query()->where('is_active', true)->first();
        $classroom = $year === null ? null : $student->enrollments()
            ->where('academic_year_id', $year->id)
            ->with('classroom:id,name')
            ->first()?->classroom;
        $surahNames = Surah::query()->pluck('name_latin', 'number')->all();

        $records = MemorizationRecord::query()
            ->with('material:id,title')
            ->where('student_id', $student->id)
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(function (MemorizationRecord $record) use ($surahNames): array {
                $summary = $record->material === null
                    ? '—'
                    : $record->material->title;
                if ($record->kind === 'quran' && $record->surah_from !== null && $record->surah_to !== null) {
                    $from = $surahNames[$record->surah_from] ?? "Surah {$record->surah_from}";
                    $to = $surahNames[$record->surah_to] ?? "Surah {$record->surah_to}";
                    $summary = $record->surah_from === $record->surah_to
                        ? "{$from}: {$record->ayah_from}–{$record->ayah_to}"
                        : "{$from}:{$record->ayah_from} – {$to}:{$record->ayah_to}";
                }

                return [
                    'id' => $record->id,
                    'summary' => $summary,
                    'passed' => $record->passed,
                    'recorded_on' => $record->recorded_on->toDateString(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('student/memorization', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit' => $student->unit->name,
                'classroom' => $classroom?->name,
            ],
            'progress' => $this->progress->progressForStudent($student, $year),
            'records' => $records,
        ]);
    }
}
