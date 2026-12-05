<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Models\Student;
use App\Services\Guardian\ChildInformation;
use Inertia\Inertia;
use Inertia\Response;

final class ChildInformationController
{
    public function __invoke(Student $student, ChildInformation $information): Response
    {
        $key = request()->route()?->getName();
        $section = substr((string) $key, strlen('guardian.students.'));
        abort_unless(array_key_exists($section, ChildInformation::MENUS), 404);

        return Inertia::render('guardian/child-information', [
            'title' => ChildInformation::MENUS[$section][0],
            'studentName' => $student->name,
            ...$information->page($student, $section),
        ]);
    }
}
