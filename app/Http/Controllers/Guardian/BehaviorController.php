<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Enums\BehaviorRecordStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\DisciplineFollowup;
use App\Models\RewardOffer;
use App\Models\RewardRedemption;
use App\Models\Student;
use App\Models\User;
use App\Services\Behavior\RewardRedemptionService;
use App\Services\Behavior\StudentPointSummaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BehaviorController extends Controller
{
    public function __construct(
        private readonly RewardRedemptionService $redemptions,
        private readonly StudentPointSummaryService $points,
    ) {}

    public function index(Student $student): Response
    {
        $activeYear = AcademicYear::query()->where('is_active', true)->first();

        $balances = $this->points->balances($student, $activeYear);

        $records = BehaviorRecord::query()
            ->with('pointRule:id,code,name,severity')
            ->where('student_id', $student->id)
            ->when($activeYear !== null, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->where('status', BehaviorRecordStatus::Active->value)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (BehaviorRecord $rec): array => [
                'id' => $rec->id,
                'rule_name' => $rec->pointRule->name,
                'category' => $rec->category->value,
                'category_label' => $rec->category->label(),
                'severity' => $rec->pointRule->severity?->value,
                'severity_label' => $rec->pointRule->severity?->label(),
                'points' => $rec->points,
                'occurred_on' => $rec->occurred_on->toDateString(),
                'note' => $rec->note,
                'evidence_url' => $rec->evidence_path !== null
                    ? route('guardian.students.behavior.evidence', ['student' => $student->id, 'behaviorRecord' => $rec->id], false)
                    : null,
            ])
            ->values()
            ->all();

        $followups = DisciplineFollowup::query()
            ->with('threshold:id,points,action_name,notify_guardian')
            ->where('student_id', $student->id)
            ->when($activeYear !== null, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->whereHas('threshold', fn ($q) => $q->where('notify_guardian', true))
            ->orderByDesc('triggered_at')
            ->get()
            ->map(fn (DisciplineFollowup $f): array => [
                'id' => $f->id,
                'action_name' => $f->threshold->action_name,
                'threshold_points' => $f->threshold->points,
                'status' => $f->status,
                'triggered_at' => $f->triggered_at->toDateString(),
            ])
            ->values()
            ->all();

        $offers = $this->points->offers($student, $balances['merit']);
        $vouchers = $this->points->vouchers($student);

        $recentRedemptions = RewardRedemption::query()
            ->with('offer:id,name')
            ->where('student_id', $student->id)
            ->when($activeYear !== null, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (RewardRedemption $r): array => [
                'id' => $r->id,
                'offer_name' => $r->offer->name,
                'cost_points' => $r->cost_points,
                'status' => $r->status,
                'decision_note' => $r->decision_note,
            ])
            ->values()
            ->all();

        return Inertia::render('guardian/behavior', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
            ],
            'summary' => [
                'violation_points' => $balances['violation'],
                'merit_points' => $balances['merit'],
                'academic_year' => $balances['academic_year'],
            ],
            'monthly' => $this->points->monthly($student, $activeYear),
            'records' => $records,
            'followups' => $followups,
            'offers' => $offers,
            'vouchers' => $vouchers,
            'redemptions' => $recentRedemptions,
        ]);
    }

    public function requestRedemption(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'reward_offer_id' => ['required', 'integer', 'exists:reward_offers,id'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $offer = RewardOffer::query()->findOrFail((int) $validated['reward_offer_id']);
        // Penawaran kantin ditukar langsung di kasir (ADR-031), bukan lewat pengajuan ke BK.
        if ($offer->redeem_at_canteen) {
            throw ValidationException::withMessages(['reward_offer_id' => 'Penawaran ini ditukar langsung di kasir kantin.']);
        }

        $this->redemptions->request($actor, $student, $offer);

        return back()->with('success', 'Pengajuan penukaran reward berhasil dikirim ke BK.');
    }

    public function evidence(Student $student, BehaviorRecord $behaviorRecord): StreamedResponse
    {
        abort_unless(
            $behaviorRecord->student_id === $student->id
            && $behaviorRecord->status === BehaviorRecordStatus::Active,
            404,
        );

        if ($behaviorRecord->evidence_path === null || ! Storage::disk('local')->exists($behaviorRecord->evidence_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($behaviorRecord->evidence_path, headers: [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
