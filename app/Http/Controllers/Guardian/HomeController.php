<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Http\Resources\GuardianHomeResource;
use App\Models\PpdbApplicant;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Guardian\GuardianHomeSummaryService;
use App\Services\Payments\GatewayHealthService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\ReportGrades\RemedialReportService;
use App\Support\GuardianContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __construct(
        private readonly GuardianHomeSummaryService $summary,
        private readonly PpdbPortalService $ppdbPortal,
        private readonly GatewayHealthService $gateway,
    ) {}

    public function __invoke(Request $request, FeatureFlags $features, RemedialReportService $remedialReports): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $student = GuardianContext::activeStudent($user, $request->session());
        $gatewayEnabled = $this->gateway->isConfigured();

        $ppdbApplicants = $this->ppdbPortal->applicantsForGuardian($user)
            ->map(function (PpdbApplicant $applicant) use ($gatewayEnabled): array {
                $selection = $this->ppdbPortal->selectionSummary($applicant);

                return [
                    'id' => $applicant->id,
                    'name' => $applicant->name,
                    'registration_number' => $applicant->registration_number,
                    'unit' => $applicant->unit->name,
                    'wave' => $applicant->wave->name,
                    'form_fee' => $applicant->wave->form_fee,
                    'paid' => $applicant->isPaid(),
                    'gateway_enabled' => $gatewayEnabled,
                    'converted' => $applicant->status === PpdbApplicant::CONVERTED,
                    'announced' => $selection['announced'],
                    'decision' => $selection['decision'],
                    'decision_label' => $selection['decision_label'],
                    'placement' => $selection['placement'],
                    'slots' => $this->ppdbPortal->documentSlots($applicant),
                    'current_step' => collect($this->ppdbPortal->homeSummary($applicant)['timeline'])->firstWhere('state', 'now'),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('guardian/home', [
            'home' => $student !== null
                ? (new GuardianHomeResource($this->summary->forStudent($student)))->resolve($request)
                : null,
            'ppdbApplicants' => $ppdbApplicants,
            'remedials' => ($student !== null && $features->enabled(Feature::ReportCards))
                ? $remedialReports->forStudent($student)
                : [],
        ]);
    }
}
