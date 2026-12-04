<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\GuardianRelation;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PpdbFlow;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbWave;
use App\Services\Payments\GatewayHealthService;
use App\Services\Payments\MidtransClient;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbService;
use App\Services\Website\SiteContent;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PPDB di situs publik (ADR-039): informasi gelombang, pendaftaran online, dan cek status.
 * Tanpa login. Data ditulis hanya lewat PpdbService::registerOnline.
 */
class SitePpdbController extends Controller
{
    public function __construct(
        private readonly SiteContent $site,
        private readonly PpdbService $ppdb,
        private readonly GatewayHealthService $gateway,
        private readonly PaymentOrderService $paymentOrders,
        private readonly MidtransClient $midtrans,
    ) {}

    public function index(): View
    {
        return view('site.ppdb.index', [
            'waves' => $this->site->ppdbWaves(),
            'today' => $this->ppdb->today(),
            'contact' => $this->site->ppdbContact(),
            'meta' => ['title' => 'Penerimaan Peserta Didik Baru', 'description' => 'Informasi gelombang, syarat berkas, dan pendaftaran online calon siswa baru.'],
        ] + $this->site->shared());
    }

    public function create(Request $request): View|RedirectResponse
    {
        $waves = $this->site->openPpdbWaves();
        if ($waves->isEmpty()) {
            return redirect()->route('site.ppdb.index');
        }

        return view('site.ppdb.register', [
            'waves' => $waves,
            'selected' => $request->integer('gelombang') ?: null,
            'relations' => GuardianRelation::cases(),
            'meta' => ['title' => 'Formulir pendaftaran PPDB', 'description' => null],
        ] + $this->site->shared());
    }

    public function store(Request $request): RedirectResponse
    {
        // Honeypot: kolom tersembunyi yang hanya diisi bot.
        if (trim($request->string('website')->toString()) !== '') {
            throw ValidationException::withMessages(['name' => 'Pendaftaran tidak dapat diproses.']);
        }

        $data = $this->registrationData($request);
        $documents = $this->documentsBySlot($request, (int) $data['ppdb_wave_id']);
        ['applicant' => $applicant, 'account' => $account, 'student_account' => $studentAccount] = $this->ppdb->registerOnline($data, $request->file('photo'), $documents);

        $request->session()->put('ppdb_verified_applicant_id', $applicant->id);

        return redirect()->route('site.ppdb.registered')->with('ppdb_registered', [
            'registration_number' => $applicant->registration_number,
            'name' => $applicant->name,
            'wave' => $applicant->wave->name,
            'flow' => $applicant->wave->flow->value,
            'unit' => $applicant->wave->unit->name,
            'form_fee' => $applicant->wave->form_fee,
            'paid' => $applicant->status === PpdbApplicant::PAID,
            'documents' => count($documents),
            'account' => $account,
            'student_account' => $studentAccount,
        ]);
    }

    public function registered(Request $request): View|RedirectResponse
    {
        /** @var array{registration_number: string, name: string, wave: string, unit: string, form_fee: int, paid: bool, documents: int, account: array{username: string, password: string|null}|null, student_account?: array{username: string, password: string}}|null $result */
        $result = $request->session()->get('ppdb_registered');
        if ($result === null) {
            return redirect()->route('site.ppdb.index');
        }

        return view('site.ppdb.registered', [
            'result' => $result,
            'online_payment_enabled' => $this->gateway->isConfigured(),
            'contact' => $this->site->ppdbContact(),
            'meta' => ['title' => 'Pendaftaran terkirim', 'description' => null],
        ] + $this->site->shared());
    }

    public function check(Request $request): View
    {
        /** @var array<string, mixed>|null $result */
        $result = $request->session()->get('ppdb_check');

        if ($result === null && $request->query('order_id') !== null && $request->session()->has('ppdb_verified_applicant_id')) {
            $applicant = PpdbApplicant::query()
                ->with('wave.academicYear', 'wave.unit')
                ->find((int) $request->session()->get('ppdb_verified_applicant_id'));
            if ($applicant !== null) {
                $result = $this->checkPayload($applicant);
            }
        }

        return view('site.ppdb.check', [
            'result' => $result,
            'online_payment_enabled' => $this->gateway->isConfigured(),
            'contact' => $this->site->ppdbContact(),
            'meta' => ['title' => 'Cek status pendaftaran PPDB', 'description' => null],
        ] + $this->site->shared());
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'registration_number' => ['required', 'string', 'max:20'],
            'birth_date' => ['required', 'date_format:Y-m-d'],
        ], [], ['registration_number' => 'nomor pendaftaran', 'birth_date' => 'tanggal lahir']);

        $applicant = PpdbApplicant::query()->with('wave.academicYear', 'wave.unit')
            ->where('registration_number', mb_strtoupper(trim((string) $data['registration_number'])))
            ->whereDate('birth_date', (string) $data['birth_date'])
            ->first();

        // Pesan yang sama untuk nomor salah atau tanggal lahir salah, agar nomor pendaftaran tidak bisa ditebak.
        if ($applicant === null) {
            throw ValidationException::withMessages(['registration_number' => 'Data tidak ditemukan. Periksa kembali nomor pendaftaran dan tanggal lahir.']);
        }

        $request->session()->put('ppdb_verified_applicant_id', $applicant->id);

        return redirect()->route('site.ppdb.check')->with('ppdb_check', $this->checkPayload($applicant));
    }

    public function pay(Request $request): RedirectResponse
    {
        abort_unless($this->gateway->isConfigured(), 404);

        $applicantId = (int) $request->session()->get('ppdb_verified_applicant_id');
        if ($applicantId <= 0) {
            return redirect()->route('site.ppdb.check')
                ->withErrors(['registration_number' => 'Masukkan nomor pendaftaran dan tanggal lahir terlebih dahulu untuk membayar.']);
        }

        $applicant = PpdbApplicant::query()->with('wave')->find($applicantId);
        if ($applicant === null) {
            return redirect()->route('site.ppdb.check')
                ->withErrors(['registration_number' => 'Data pendaftar tidak ditemukan.']);
        }

        $order = $this->paymentOrders->createForPpdb($applicant);

        return redirect()->route('site.ppdb.pay.show', $order);
    }

    public function showPayment(Request $request, PaymentOrder $paymentOrder): View|RedirectResponse
    {
        abort_unless($this->gateway->isConfigured(), 404);
        abort_unless(
            $paymentOrder->purpose === PaymentOrderPurpose::PpdbFee
            && $paymentOrder->ppdb_applicant_id !== null
            && $paymentOrder->ppdb_applicant_id === (int) $request->session()->get('ppdb_verified_applicant_id'),
            404,
        );

        if (! $paymentOrder->isAwaitingPayment() || $paymentOrder->snap_token === null) {
            return redirect()->route('site.ppdb.check');
        }

        $paymentOrder->loadMissing('ppdbApplicant.wave.unit');

        return view('site.ppdb.pay', [
            'order' => $paymentOrder,
            'applicant' => $paymentOrder->ppdbApplicant,
            'snap' => [
                'token' => $paymentOrder->snap_token,
                'redirect_url' => $paymentOrder->snap_redirect_url,
                'client_key' => (string) config('services.midtrans.client_key'),
                'script_url' => $this->midtrans->snapJsUrl(),
            ],
            'contact' => $this->site->ppdbContact(),
            'meta' => ['title' => 'Pembayaran biaya formulir PPDB', 'description' => null],
        ] + $this->site->shared());
    }

    /**
     * @return array<string, mixed>
     */
    private function checkPayload(PpdbApplicant $applicant): array
    {
        return [
            'registration_number' => $applicant->registration_number,
            'name' => $applicant->name,
            'wave' => $applicant->wave->label(),
            'unit' => $applicant->wave->unit->name,
            'form_fee' => $applicant->wave->form_fee,
            'status' => PpdbApplicant::STATUSES[$applicant->status] ?? $applicant->status,
            'status_key' => $applicant->status,
            'decision' => $applicant->decision === 'pending' ? 'Belum diumumkan' : (PpdbApplicant::DECISIONS[$applicant->decision] ?? $applicant->decision),
            'decision_key' => $applicant->decision,
        ];
    }

    /**
     * Berkas per slot persyaratan gelombang (ADR-045): `documents[<nomor slot>]` → nama persyaratan.
     * Slot bertanda wajib harus terisi; slot di luar daftar gelombang diabaikan.
     *
     * @return array<string, UploadedFile>
     */
    private function documentsBySlot(Request $request, int $waveId): array
    {
        $wave = PpdbWave::query()->findOrFail($waveId);
        $files = (array) $request->file('documents', []);
        if ($wave->flow === PpdbFlow::Staged) {
            if ($files !== []) {
                throw ValidationException::withMessages(['documents' => 'Persyaratan baru dapat diunggah setelah diterima dan uang pangkal lunas.']);
            }

            return [];
        }
        $result = [];
        $errors = [];
        foreach ($wave->requirementSlots() as $slot) {
            $file = $files[$slot['key']] ?? null;
            if ($file instanceof UploadedFile) {
                $result[$slot['label']] = $file;
            } elseif ($slot['required']) {
                $errors['documents.'.$slot['key']] = "Berkas {$slot['label']} wajib diunggah.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function registrationData(Request $request): array
    {
        $openIds = $this->site->openPpdbWaves()->map(fn (PpdbWave $w): int => $w->id)->all();
        $phone = ['string', 'max:20', 'regex:/^[0-9+ -]{8,20}$/'];

        $data = $request->validate([
            'ppdb_wave_id' => ['required', 'integer', Rule::in($openIds)],
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'nisn' => ['nullable', 'digits:10'],
            'birth_place' => ['required', 'string', 'max:60'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today', 'after:'.now()->subYears(25)->toDateString()],
            'religion' => ['nullable', 'string', 'max:20'],
            'family_card_number' => ['nullable', 'digits:16'],
            'address' => ['required', 'string', 'max:255'],
            'father_name' => ['required', 'string', 'max:100'],
            'father_occupation' => ['nullable', 'string', 'max:60'],
            'mother_name' => ['required', 'string', 'max:100'],
            'mother_occupation' => ['nullable', 'string', 'max:60'],
            'parent_phone' => ['required', ...$phone],
            'guardian_type' => ['required', Rule::in(['father', 'mother', 'other'])],
            'guardian_name' => ['nullable', 'required_if:guardian_type,other', 'string', 'max:100'],
            'guardian_relation' => ['nullable', 'required_if:guardian_type,other', Rule::enum(GuardianRelation::class)],
            'guardian_phone' => ['nullable', 'required_if:guardian_type,other', ...$phone],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'documents' => ['nullable', 'array', 'max:'.PpdbApplicantDocument::MAX_FILES],
            'documents.*' => ['file', 'mimes:'.implode(',', PpdbApplicantDocument::MIMES), 'max:'.PpdbApplicantDocument::MAX_KB],
            'consent' => ['accepted'],
        ], [
            'ppdb_wave_id.in' => 'Pendaftaran untuk gelombang ini sudah ditutup.',
            'consent.accepted' => 'Centang persetujuan pemrosesan data untuk melanjutkan.',
            'documents.max' => 'Paling banyak '.PpdbApplicantDocument::MAX_FILES.' berkas persyaratan.',
            'documents.*.mimes' => 'Berkas persyaratan harus PDF, JPG, atau PNG.',
            'documents.*.max' => 'Setiap berkas persyaratan paling besar 5 MB.',
            'documents.*.uploaded' => 'Berkas persyaratan gagal diunggah. Pastikan ukurannya tidak lebih dari 5 MB.',
        ], [
            'ppdb_wave_id' => 'gelombang', 'name' => 'nama lengkap', 'gender' => 'jenis kelamin', 'birth_place' => 'tempat lahir',
            'birth_date' => 'tanggal lahir', 'family_card_number' => 'nomor KK', 'address' => 'alamat', 'father_name' => 'nama ayah',
            'mother_name' => 'nama ibu', 'parent_phone' => 'nomor HP orang tua', 'guardian_type' => 'penanggung jawab',
            'guardian_name' => 'nama wali', 'guardian_relation' => 'hubungan wali', 'guardian_phone' => 'nomor HP wali', 'photo' => 'foto',
        ]);

        unset($data['photo'], $data['documents'], $data['consent']);
        foreach ($data as $k => $v) {
            if (is_string($v)) {
                $data[$k] = trim($v) === '' ? null : trim($v);
            }
        }
        if ($data['guardian_type'] !== 'other') {
            $data['guardian_name'] = $data['guardian_relation'] = $data['guardian_phone'] = null;
        }

        return $data;
    }
}
