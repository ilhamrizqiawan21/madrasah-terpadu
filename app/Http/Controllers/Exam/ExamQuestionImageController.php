<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exam;

use App\Enums\ExamSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Student;
use App\Services\Cbt\ExamQuestionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamQuestionImageController extends Controller
{
    public function __invoke(Request $request, Exam $exam, ExamQuestion $question): StreamedResponse
    {
        $student = Auth::guard('student')->user();

        abort_unless(
            $student instanceof Student
                && $question->exam_id === $exam->id
                && $question->image_path !== null
                && ExamSession::query()
                    ->where('exam_id', $exam->id)
                    ->where('student_id', $student->id)
                    ->where('status', ExamSessionStatus::InProgress)
                    ->exists(),
            404,
        );

        $disk = Storage::disk(ExamQuestionService::DISK);
        abort_unless($disk->exists($question->image_path), 404);

        return $disk->response($question->image_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
