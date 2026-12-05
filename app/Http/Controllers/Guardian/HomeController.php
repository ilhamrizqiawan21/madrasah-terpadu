<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Enums\Feature;
use App\Enums\PpdbFlow;
use App\Http\Controllers\Controller;
use App\Http\Resources\GuardianHomeResource;
use App\Models\PpdbApplicant;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Guardian\GuardianHomeSummaryService;
use App\Services\Payments\GatewayHealthService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementService;
use App\Services\Ppdb\PpdbReregistrationPolicy;
use App\Services\ReportGrades\RemedialReportService;
use App\Support\AppTimezone;
use App\Support\GuardianContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __construct(
        private readonly GuardianHomeSummaryService $summary,
        private readonly PpdbPortalService $ppdbPortal,
        private readonly GatewayHealthService $gateway,
        private readonly PpdbRequirementService $requirements,
        private readonly PpdbReregistrationPolicy $reregistration,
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
                $staged = $applicant->wave->flow === PpdbFlow::Staged;
                $bill = $applicant->entranceBill;
                $now = CarbonImmutable::now(AppTimezone::name());
                $pastFinalDate = $bill !== null && $this->reregistration->pastFinalDate($applicant->wave, $now);
                $reregistrationBill = $bill !== null && ! $bill->isPaid()
                    ? [
                        'amount' => $bill->amount,
                        'due_at' => $bill->due_at->setTimezone(AppTimezone::name())->toIso8601String(),
                        'overdue' => $bill->due_at->lessThan($now),
                        'can_pay' => $gatewayEnabled
                            && $applicant->disqualified_at === null
                            && ! $applicant->isExpired()
                            && ! $pastFinalDate,
                        'final_deadline_passed' => $pastFinalDate,
                    ]
                    : null;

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
                    // Alur bertahap: persyaratan memakai definisi gelombang dan baru terbuka setelah lulus
                    // + uang pangkal lunas, jadi slot berkas model lama tidak ditampilkan (unggahannya pasti ditolak).
                    'staged' => $staged,
                    'requirements_unlocked' => $staged && $this->requirements->isUnlocked($applicant),
                    'slots' => $staged ? [] : $this->ppdbPortal->documentSlots($applicant),
                    'current_step' => collect($this->ppdbPortal->homeSummary($applicant)['timeline'])->firstWhere('state', 'now'),
                    'reregistration_bill' => $reregistrationBill,
                    'selection' => $this->ppdbPortal->selectionBooking($applicant),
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
