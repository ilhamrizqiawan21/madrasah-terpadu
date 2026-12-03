<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\UploadPpdbDocumentRequest;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\User;
use App\Services\Payments\GatewayHealthService;
use App\Services\Payments\MidtransClient;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Portal calon siswa PPDB (ADR-052 revisi 1): beranda 6 tahap, berkas, tagihan,
 * pengumuman, dan akun. Aktif sampai `converted` atau sampai `academic_years.starts_on`.
 */
class PpdbPortalController extends Controller
{
    public function __construct(
        private readonly PpdbPortalService $portal,
    ) {}

    public function home(Request $request, PpdbApplicant $applicant): Response
    {
        $paidOrder = $applicant->paymentOrders()
            ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
            ->where('status', PaymentOrderStatus::Paid->value)
            ->latest('id')
            ->first();

        return Inertia::render('student/portal/home', [
            'applicant' => $this->applicantHeader($applicant),
            'summary' => $this->portal->homeSummary($applicant, $paidOrder),
        ]);
    }

    public function documents(Request $request): Response|RedirectResponse
    {
        $applicant = $this->resolveApplicantOrRedirect($request);
        if ($applicant instanceof RedirectResponse) {
            return $applicant;
        }

        return Inertia::render('student/portal/documents', [
            'applicant' => $this->applicantHeader($applicant),
            'verificationDeadline' => $applicant->wave->verification_deadline?->toDateString(),
            'slots' => $this->portal->documentSlots($applicant),
        ]);
    }

    public function uploadDocument(UploadPpdbDocumentRequest $request): RedirectResponse
    {
        $applicant = $this->requireApplicant($request);
        $file = $request->file('document');
        abort_unless($file instanceof UploadedFile, 422);

        $doc = $this->portal->uploadDocument(
            $applicant,
            $request->string('requirement')->toString(),
            $file,
            $this->actor($request),
        );

        return back()->with('success', "{$doc->requirement} terkirim. Panitia akan memeriksanya.");
    }

    public function downloadDocument(Request $request, PpdbApplicantDocument $document): BinaryFileResponse
    {
        $applicant = $this->requireApplicant($request);
        abort_unless($document->ppdb_applicant_id === $applicant->id, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Disposition' => 'inline; filename="'.$document->original_name.'"',
        ]);
    }

    public function billing(Request $request, GatewayHealthService $gateway): Response|RedirectResponse
    {
        $applicant = $this->resolveApplicantOrRedirect($request);
        if ($applicant instanceof RedirectResponse) {
            return $applicant;
        }

        $orders = $applicant->paymentOrders()
            ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(static fn (PaymentOrder $order): array => [
                'order_id' => $order->order_id,
                'gross_amount' => $order->gross_amount,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'awaiting_payment' => $order->isAwaitingPayment(),
                'payment_type' => $order->payment_type,
                'created_at' => $order->created_at->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
            ])
            ->all();

        $studentInvoices = $applicant->student_id !== null
            ? Invoice::query()
                ->with('feeType:id,name')
                ->where('student_id', $applicant->student_id)
                ->orderByDesc('due_date')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (Invoice $inv): array => [
                    'id' => $inv->id,
                    'description' => $inv->description,
                    'fee_type' => $inv->feeType->name,
                    'amount' => $inv->amount,
                    'paid_total' => $inv->paid_total,
                    'remaining' => $inv->remaining(),
                    'status' => $inv->status->value,
                    'status_label' => $inv->status->label(),
                    'due_date' => $inv->due_date->toDateString(),
                ])
                ->all()
            : [];

        return Inertia::render('student/portal/billing', [
            'applicant' => $this->applicantHeader($applicant),
            'formFee' => [
                'amount' => $applicant->wave->form_fee,
                'paid' => $applicant->isPaid(),
                'paid_amount' => $applicant->fee_amount,
                'paid_at' => $applicant->fee_paid_at?->toIso8601String(),
                'gateway_enabled' => $gateway->isConfigured(),
            ],
            'orders' => $orders,
            'studentInvoices' => $studentInvoices,
        ]);
    }

    public function payFormFee(Request $request, PaymentOrderService $paymentOrders, GatewayHealthService $gateway): RedirectResponse
    {
        abort_unless($gateway->isConfigured(), 404);
        $applicant = $this->requireApplicant($request);

        $order = $paymentOrders->createForPpdb($applicant);

        return to_route('student.portal.payment.show', $order);
    }

    public function showPayment(
        Request $request,
        PaymentOrder $paymentOrder,
        GatewayHealthService $gateway,
        MidtransClient $midtrans,
    ): Response|RedirectResponse {
        abort_unless($gateway->isConfigured(), 404);
        $applicant = $this->requireApplicant($request);
        abort_unless(
            $paymentOrder->purpose === PaymentOrderPurpose::PpdbFee
            && $paymentOrder->ppdb_applicant_id === $applicant->id,
            404,
        );

        if (! $paymentOrder->isAwaitingPayment() || $paymentOrder->snap_token === null) {
            return to_route('student.portal.payment.finish', $paymentOrder);
        }

        return $this->renderPayment($applicant, $paymentOrder, 'confirm', $midtrans);
    }

    public function finishPayment(Request $request, PaymentOrder $paymentOrder, MidtransClient $midtrans): Response
    {
        $applicant = $this->requireApplicant($request);
        abort_unless(
            $paymentOrder->purpose === PaymentOrderPurpose::PpdbFee
            && $paymentOrder->ppdb_applicant_id === $applicant->id,
            404,
        );

        return $this->renderPayment($applicant, $paymentOrder, 'status', $midtrans);
    }

    public function announcements(Request $request): Response|RedirectResponse
    {
        $applicant = $this->resolveApplicantOrRedirect($request);
        if ($applicant instanceof RedirectResponse) {
            return $applicant;
        }

        return Inertia::render('student/portal/announcements', [
            'applicant' => $this->applicantHeader($applicant),
            'selection' => $this->portal->selectionSummary($applicant),
            // Kerangka T-2203: daftar pengumuman umum per gelombang akan diisi dari `ppdb_announcements` di T-2205.
            'announcements' => [],
        ]);
    }

    public function account(Request $request): Response|RedirectResponse
    {
        $applicant = $this->resolveApplicantOrRedirect($request);
        if ($applicant instanceof RedirectResponse) {
            return $applicant;
        }

        $user = $this->actor($request);

        return Inertia::render('student/portal/account', [
            'applicant' => $this->applicantHeader($applicant),
            'account' => [
                'name' => $user->name,
                'username' => $user->username,
            ],
        ]);
    }

    private function renderPayment(PpdbApplicant $applicant, PaymentOrder $order, string $view, MidtransClient $midtrans): Response
    {
        $order->loadMissing('items');

        return Inertia::render('student/portal/payment', [
            'applicant' => $this->applicantHeader($applicant),
            'view' => $view,
            'order' => [
                'order_id' => $order->order_id,
                'purpose_label' => $order->purpose->label(),
                'gross_amount' => $order->gross_amount,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'awaiting_payment' => $order->isAwaitingPayment(),
                'expires_at' => $order->expires_at->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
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

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     registration_number: string,
     *     unit: string,
     *     wave: string,
     *     academic_year: string,
     *     status: string,
     *     converted: bool
     * }
     */
    private function applicantHeader(PpdbApplicant $applicant): array
    {
        return [
            'id' => $applicant->id,
            'name' => $applicant->name,
            'registration_number' => $applicant->registration_number,
            'unit' => $applicant->unit->name,
            'wave' => $applicant->wave->name,
            'academic_year' => $applicant->wave->academicYear->name,
            'status' => $applicant->status,
            'converted' => $applicant->status === PpdbApplicant::CONVERTED,
        ];
    }

    private function resolveApplicantOrRedirect(Request $request): PpdbApplicant|RedirectResponse
    {
        $applicant = $this->portal->applicantForStudentUser($this->actor($request));
        if (! $this->portal->shouldShowPpdbPortal($applicant)) {
            return to_route('student.home');
        }
        assert($applicant instanceof PpdbApplicant);

        return $applicant;
    }

    private function requireApplicant(Request $request): PpdbApplicant
    {
        $applicant = $this->portal->applicantForStudentUser($this->actor($request));
        abort_unless($applicant instanceof PpdbApplicant && $this->portal->shouldShowPpdbPortal($applicant), 404);

        return $applicant;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
