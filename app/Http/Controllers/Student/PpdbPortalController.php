<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\PaymentOrderPurpose;
use App\Enums\PpdbFlow;
use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppdb\BookPpdbInterviewRequest;
use App\Http\Requests\Ppdb\SavePpdbAnswersRequest;
use App\Http\Requests\Student\UploadPpdbDocumentRequest;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\Student;
use App\Models\User;
use App\Services\Payments\GatewayHealthService;
use App\Services\Payments\MidtransClient;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementService;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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

    public function bookSession(BookPpdbInterviewRequest $request, PpdbSelectionSessionService $sessions): RedirectResponse
    {
        $applicant = $this->requireApplicant($request);
        $data = $request->validated();
        $sessions->book($applicant, (string) $data['date'], (string) $data['time'], $this->actor($request));

        return back()->with('success', 'Jadwal sesi seleksi berhasil dipilih.');
    }

    public function documents(Request $request, PpdbRequirementService $requirements): Response|RedirectResponse
    {
        $applicant = $this->resolveApplicantOrRedirect($request);
        if ($applicant instanceof RedirectResponse) {
            return $applicant;
        }

        abort_unless($requirements->isUnlocked($applicant), 403, 'Persyaratan terbuka setelah diterima dan uang pangkal lunas.');

        return Inertia::render('student/portal/documents', [
            'applicant' => $this->portal->applicantHeader($applicant),
            'verificationDeadline' => $applicant->wave->verification_deadline?->toDateString(),
            'slots' => $this->portal->documentSlots($applicant),
            'requirementsSummary' => $requirements->summaryForApplicant($applicant),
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

    public function storeAnswers(SavePpdbAnswersRequest $request, PpdbRequirementService $requirements): RedirectResponse
    {
        $applicant = $this->requireApplicant($request);
        /** @var array<string, string|null> $answers */
        $answers = $request->validated('answers');

        $requirements->saveAnswers($applicant, $answers, $this->actor($request));

        return back()->with('success', 'Isian persyaratan berhasil disimpan.');
    }

    public function downloadDocument(Request $request, PpdbApplicantDocument $document): BinaryFileResponse
    {
        $applicant = $this->requireApplicant($request);
        abort_unless($document->ppdb_applicant_id === $applicant->id, 404);
        abort_unless(app(PpdbRequirementService::class)->isUnlocked($applicant), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Disposition' => 'inline; filename="'.$document->original_name.'"',
        ]);
    }

    public function billing(Request $request, GatewayHealthService $gateway, PpdbEntranceBillService $entranceBills): Response|RedirectResponse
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
            'applicant' => $this->portal->applicantHeader($applicant),
            'formFee' => [
                'amount' => $applicant->wave->form_fee,
                'paid' => $applicant->isPaid(),
                'paid_amount' => $applicant->fee_amount,
                'paid_at' => $applicant->fee_paid_at?->toIso8601String(),
                'gateway_enabled' => $gateway->isConfigured(),
            ],
            'orders' => $orders,
            'studentInvoices' => $studentInvoices,
            'entranceBill' => $entranceBills->summaryForApplicant($applicant, $this->actor($request)),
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
            in_array($paymentOrder->purpose, [PaymentOrderPurpose::PpdbFee, PaymentOrderPurpose::PpdbEntranceFee], true)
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
            in_array($paymentOrder->purpose, [PaymentOrderPurpose::PpdbFee, PaymentOrderPurpose::PpdbEntranceFee], true)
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

        abort_unless($applicant->wave->flow === PpdbFlow::Legacy || $applicant->isResultAnnounced(), 403, 'Hasil seleksi belum diumumkan.');

        return Inertia::render('student/portal/announcements', [
            'applicant' => $this->portal->applicantHeader($applicant),
            'selection' => $this->portal->selectionSummary($applicant),
            'announcements' => $this->portal->announcementsForWave($applicant->ppdb_wave_id),
        ]);
    }

    public function confirmReregistration(Request $request): RedirectResponse
    {
        $applicant = $this->requireApplicant($request);
        $this->portal->confirmReregistration($applicant, $this->actor($request));

        return back()->with('success', 'Konfirmasi daftar ulang tercatat.');
    }

    public function acceptanceLetter(Request $request, SettingsRepository $settings): HttpResponse
    {
        $applicant = $this->requireApplicant($request);
        abort_unless($applicant->isResultAnnounced() && $applicant->decision === 'passed', 403);

        $applicant->loadMissing(['unit', 'wave.academicYear']);
        $foundationName = (string) ($settings->get(SettingKey::FoundationName) ?? config('sekolah.foundation_name', 'Yayasan Amal Jaya Berkah'));
        $city = (string) ($settings->get(SettingKey::City) ?? 'Kolaka');

        $pdf = Pdf::loadView('pdf.ppdb-acceptance', [
            'applicant' => $applicant,
            'foundationName' => $foundationName,
            'city' => $city,
            'printedOn' => CarbonImmutable::now(AppTimezone::name())->translatedFormat('d F Y'),
        ])->setPaper('a4');

        return $pdf->download("surat-penerimaan-{$applicant->registration_number}.pdf");
    }

    public function account(Request $request): Response|RedirectResponse
    {
        $applicant = $this->resolveApplicantOrRedirect($request);
        if ($applicant instanceof RedirectResponse) {
            $user = $this->actor($request);
            $student = Student::query()->where('user_id', $user->id)->first();

            if ($student !== null) {
                return app(AccountController::class)($request);
            }

            return $applicant;
        }

        $user = $this->actor($request);

        return Inertia::render('student/portal/account', [
            'applicant' => $this->portal->applicantHeader($applicant),
            'account' => [
                'name' => $user->name,
                'username' => $user->username,
            ],
        ]);
    }

    private function renderPayment(PpdbApplicant $applicant, PaymentOrder $order, string $view, MidtransClient $midtrans): Response
    {
        if ($order->purpose === PaymentOrderPurpose::PpdbEntranceFee) {
            abort_unless($applicant->entranceBill()->whereKey($order->ppdb_entrance_bill_id)->exists(), 404);
        }
        $order->loadMissing('items');

        return Inertia::render('student/portal/payment', [
            'applicant' => $this->portal->applicantHeader($applicant),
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

    public function payEntranceFee(Request $request, PpdbEntranceBillService $bills, PaymentOrderService $orders, GatewayHealthService $gateway): RedirectResponse
    {
        abort_unless($gateway->isConfigured(), 404);
        $applicant = $this->requireApplicant($request);
        $bill = $bills->forApplicant($applicant, $this->actor($request));
        abort_if($bill === null, 404);
        $order = $orders->createForPpdbEntrance($bill, $this->actor($request));

        return to_route('student.portal.payment.show', $order);
    }
}
