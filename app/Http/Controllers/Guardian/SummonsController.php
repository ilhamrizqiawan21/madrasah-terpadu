<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\GuardianSummons;
use App\Models\Student;
use App\Models\User;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Surat panggilan orang tua dari BK. Catatan konseling tetap rahasia; wali hanya melihat suratnya. */
class SummonsController extends Controller
{
    public function index(Student $student): Response
    {
        $now = now();

        $letters = GuardianSummons::query()
            ->where('student_id', $student->id)
            ->orderByDesc('meeting_at')
            ->get()
            ->map(fn (GuardianSummons $s): array => [
                'id' => $s->id,
                'letter_number' => $s->letter_number,
                'subject' => $s->subject,
                'meeting_at' => $s->meeting_at->toIso8601String(),
                'place' => $s->place,
                'note' => $s->note,
                'is_upcoming' => $s->meeting_at->gte($now),
                'pdf_url' => route('guardian.students.summons.pdf', ['student' => $student->id, 'summons' => $s->id]),
            ])
            ->all();

        return Inertia::render('guardian/summons', [
            'student' => ['id' => $student->id, 'name' => $student->name],
            'letters' => $letters,
        ]);
    }

    public function pdf(Request $request, Student $student, GuardianSummons $summons, Letterhead $letterhead, PdfRenderer $pdf): HttpResponse
    {
        abort_unless($summons->student_id === $student->id, 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $summons->load(['student.unit', 'issuer:id,name']);
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');
        $classroom = $yearId === null ? null : Enrollment::query()->with('classroom:id,name')
            ->where('student_id', $student->id)->where('academic_year_id', $yearId)->first()?->classroom->name;

        return $pdf->download('surat-panggilan-'.Str::slug($summons->letter_number).'.pdf', 'pdf.guardian-summons', [
            'kop' => $letterhead->forUnit($summons->student->unit),
            'title' => 'Surat Panggilan '.$summons->letter_number,
            'summons' => $summons,
            'classroom' => $classroom,
            'guardianName' => $user->guardian->name ?? $user->name,
            'meeting' => $summons->meeting_at->setTimezone('Asia/Makassar'),
        ], inline: true, pageNumbers: false);
    }

    /**
     * Untuk beranda: surat panggilan yang pertemuannya belum lewat.
     *
     * @return array{subject: string, meeting_at: string, place: string, href: string}|null
     */
    public static function upcoming(Student $student): ?array
    {
        $s = GuardianSummons::query()
            ->where('student_id', $student->id)
            ->where('meeting_at', '>=', now())
            ->orderBy('meeting_at')
            ->first();

        return $s === null ? null : [
            'subject' => $s->subject,
            'meeting_at' => $s->meeting_at->toIso8601String(),
            'place' => $s->place,
            'href' => route('guardian.students.summons.index', ['student' => $student->id]),
        ];
    }
}
