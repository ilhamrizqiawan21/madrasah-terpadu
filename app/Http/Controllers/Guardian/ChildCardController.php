<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Models\Student;
use App\Services\Attendance\StudentCardPdfService;
use App\Services\Guardian\ChildInformation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;

final class ChildCardController
{
    public function __invoke(Student $student, ChildInformation $information, StudentCardPdfService $pdf): Response
    {
        abort_unless($information->hasCard($student), 404);

        return response($pdf->renderForStudents(new Collection([$student]), null))
            ->header('Content-Type', 'application/pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
