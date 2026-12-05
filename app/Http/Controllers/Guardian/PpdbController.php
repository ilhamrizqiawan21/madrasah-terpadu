<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Enums\PaymentOrderPurpose;
use App\Enums\PpdbFlow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppdb\SavePpdbAnswersRequest;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbSelectionSession;
use App\Models\User;
use App\Services\Payments\GatewayHealthService;
use App\Services\Payments\MidtransClient;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementService;
use App\Services\Ppdb\PpdbSelectionSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Aksi PPDB dari portal wali atas nama anak pendaftar (ADR-052 butir 7, T-2206):
 * unggah/ganti berkas, pilih jadwal seleksi, dan bayar biaya formulir lewat Midtrans.
 */
class PpdbController extends Controller
{
    public function __construct(
        private readonly PpdbPortalService $portal,
    ) {}

    public function uploadDocument(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->portal->assertCanAccessApplicant($applicant, $actor);

        $data = $request->validate([
            'requirement' => ['required', 'string', 'max:100'],
            'document' => [
                'required',
                'file',
                'mimes:'.implode(',', PpdbApplicantDocument::MIMES),
                'max:'.PpdbApplicantDocument::MAX_KB,
            ],
        ]);

        $file = $request->file('document');
        abort_unless($file instanceof UploadedFile, 422);

        $doc = $this->portal->uploadDocument($applicant, (string) $data['requirement'], $file, $actor);

        return back()->with('success', "{$doc->requirement} untuk {$applicant->name} terkirim.");
    }

    /**
     * Persyaratan bertahap (isian data + unggah berkas) atas nama anak (ADR-056 butir 3).
     * Halaman tetap tampil saat terkunci agar wali melihat alasannya; penyimpanan dijaga service.
     */
    public function requirements(Request $request, PpdbApplicant $applicant, PpdbRequirementService $requirements): Response
    {
        $this->portal->assertCanAccessApplicant($applicant, $this->actor($request));
        $applicant->loadMissing('wave', 'unit');
        abort_unless($applicant->wave->flow === PpdbFlow::Staged, 404);

        return Inertia::render('guardian/ppdb-requirements', [
            'applicant' => [
                'id' => $applicant->id,
                'name' => $applicant->name,
                'registration_number' => $applicant->registration_number,
                'unit' => $applicant->unit->name,
                'wave' => $applicant->wave->name,
                'converted' => $applicant->status === PpdbApplicant::CONVERTED,
            ],
            'requirementsSummary' => $requirements->summaryForApplicant($applicant),
        ]);
    }

    public function downloadDocument(Request $request, PpdbApplicantDocument $document): BinaryFileResponse
    {
        $applicant = $document->applicant;
        $this->portal->assertCanAccessApplicant($applicant, $this->actor($request));
        abort_unless(app(PpdbRequirementService::class)->isUnlocked($applicant), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Disposition' => 'inline; filename="'.$document->original_name.'"',
        ]);
    }

    /** Wali memilih atau mengganti jadwal seleksi anak; aturan sama dengan portal pendaftar. */
    public function bookSession(Request $request, PpdbApplicant $applicant, PpdbSelectionSessionService $sessions): RedirectResponse
    {
        $data = $request->validate([
            'selection_session_id' => ['required', 'integer', 'exists:ppdb_selection_sessions,id'],
        ]);

        $session = PpdbSelectionSession::query()->findOrFail((int) $data['selection_session_id']);
        $sessions->book($applicant, $session, $this->actor($request));

        return back()->with('success', "Jadwal seleksi {$applicant->name} tersimpan.");
    }

    public function storeAnswers(
        SavePpdbAnswersRequest $request,
        PpdbApplicant $applicant,
        PpdbRequirementService $requirements,
    ): RedirectResponse {
        $actor = $this->actor($request);
        /** @var array<string, string|null> $answers */
        $answers = $request->validated('answers');

        $requirements->saveAnswers($applicant, $answers, $actor);

        return back()->with('success', "Isian persyaratan untuk {$applicant->name} berhasil disimpan.");
    }

    public function pay(
        Request $request,
        PpdbApplicant $applicant,
        PaymentOrderService $paymentOrders,
        GatewayHealthService $gateway,
    ): RedirectResponse {
        abort_unless($gateway->isConfigured(), 404);
        $this->portal->assertCanAccessApplicant($applicant, $this->actor($request));

        $order = $paymentOrders->createForPpdb($applicant);

        return to_route('guardian.ppdb.payment.show', $order);
    }

    public function showPayment(
        Request $request,
        PaymentOrder $paymentOrder,
        GatewayHealthService $gateway,
        MidtransClient $midtrans,
    ): Response|RedirectResponse {
        abort_unless($gateway->isConfigured(), 404);
        $applicant = $this->ownedOrderApplicant($request, $paymentOrder);

        if (! $paymentOrder->isAwaitingPayment() || $paymentOrder->snap_token === null) {
            return to_route('guardian.ppdb.payment.finish', $paymentOrder);
        }

        if ($paymentOrder->purpose === PaymentOrderPurpose::PpdbEntranceFee) {
            abort_if($paymentOrder->snap_redirect_url === null, 404);

            return redirect()->away($paymentOrder->snap_redirect_url);
        }

        return $this->renderPayment($applicant, $paymentOrder, 'confirm', $midtrans);
    }

    public function finishPayment(Request $request, PaymentOrder $paymentOrder, MidtransClient $midtrans): Response|RedirectResponse
    {
        $applicant = $this->ownedOrderApplicant($request, $paymentOrder);
        if ($paymentOrder->purpose === PaymentOrderPurpose::PpdbEntranceFee) {
            return to_route('guardian.home');
        }

        return $this->renderPayment($applicant, $paymentOrder, 'status', $midtrans);
    }

    private function renderPayment(PpdbApplicant $applicant, PaymentOrder $order, string $view, MidtransClient $midtrans): Response
    {
        $order->loadMissing('items');

        return Inertia::render('guardian/payment', [
            'view' => $view,
            'order' => [
                'order_id' => $order->order_id,
                'purpose' => $order->purpose->value,
                'purpose_label' => $order->purpose->label(),
                'student_id' => $applicant->student_id ?? 0,
                'student_name' => $applicant->name,
                'gross_amount' => $order->gross_amount,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'awaiting_payment' => $order->isAwaitingPayment(),
                'expires_at' => $order->expires_at->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
                'payment_id' => null,
                'items' => $order->items
                    ->sortBy('id')
                    ->map(static fn (PaymentOrderItem $item): array => [
                        'id' => $item->id,
                        'description' => $item->description,
                        'amount' => $item->amount,
                    ])
                    ->values()
                    ->all(),
            ],
            'snap' => $view === 'confirm' ? [
                'token' => $order->snap_token,
                'redirect_url' => $order->snap_redirect_url,
                'client_key' => (string) config('services.midtrans.client_key'),
                'script_url' => $midtrans->snapJsUrl(),
            ] : null,
        ]);
    }

    private function ownedOrderApplicant(Request $request, PaymentOrder $order): PpdbApplicant
    {
        abort_unless(
            in_array($order->purpose, [PaymentOrderPurpose::PpdbFee, PaymentOrderPurpose::PpdbEntranceFee], true) && $order->ppdb_applicant_id !== null,
            404,
        );

        $order->loadMissing('ppdbApplicant');
        $applicant = $order->ppdbApplicant;

        $this->portal->assertCanAccessApplicant($applicant, $this->actor($request));

        if ($order->purpose === PaymentOrderPurpose::PpdbEntranceFee) {
            abort_unless($applicant->entranceBill()->whereKey($order->ppdb_entrance_bill_id)->exists(), 404);
        }

        return $applicant;
    }

    public function payEntranceFee(Request $request, PpdbApplicant $applicant, PpdbEntranceBillService $bills, PaymentOrderService $orders, GatewayHealthService $gateway): RedirectResponse
    {
        abort_unless($gateway->isConfigured(), 404);
        $bill = $bills->forApplicant($applicant, $this->actor($request));
        abort_if($bill === null, 404);
        $order = $orders->createForPpdbEntrance($bill, $this->actor($request));

        return to_route('guardian.ppdb.payment.show', $order);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
