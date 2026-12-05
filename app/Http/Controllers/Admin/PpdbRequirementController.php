<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppdb\SavePpdbAnswersRequest;
use App\Http\Requests\Ppdb\SavePpdbRequirementsRequest;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\User;
use App\Services\Ppdb\PpdbRequirementService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class PpdbRequirementController extends Controller
{
    public function __construct(
        private readonly PpdbRequirementService $requirements,
    ) {}

    public function updateDefinitions(SavePpdbRequirementsRequest $request, PpdbWave $wave): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var list<array{key: string, label: string, type: string, is_required?: bool, help_text?: string|null}> $items */
        $items = $request->validated('items');

        $this->requirements->saveDefinitions($wave, $items, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Persyaratan disimpan.']);

        return back();
    }

    public function storeAnswers(SavePpdbAnswersRequest $request, PpdbApplicant $applicant): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, string|null> $answers */
        $answers = $request->validated('answers');

        $this->requirements->saveAnswers($applicant, $answers, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Isian data disimpan.']);

        return back();
    }
}
