<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\GuardianRelation;
use App\Enums\Permission;
use App\Enums\PpdbDocumentStatus;
use App\Enums\PpdbFlow;
use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\FeeType;
use App\Models\PpdbAnnouncement;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\PpdbWaveRequirement;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbPortalService;
use App\Services\Ppdb\PpdbRequirementPreset;
use App\Services\Ppdb\PpdbRequirementService;
use App\Services\Ppdb\PpdbReregistrationPolicy;
use App\Services\Ppdb\PpdbService;
use App\Services\Reports\ReportExportService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use App\Support\Money;
use App\Support\SchoolContext;
use App\Support\TableExport;
use App\Support\Terbilang;
use App\Support\UnitScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Penerimaan Siswa (PPDB): Pengaturan gelombang, Data Pendaftar, Hasil Seleksi, Kasir PPDB, dan laporan.
 */
class PpdbController extends Controller
{
    public function __construct(
        private readonly PpdbService $service,
        private readonly PpdbPortalService $portal,
        private readonly CashBoxService $cashBoxes,
    ) {}

    // ---------------------------------------------------------------- Pengaturan gelombang

    public function waves(Request $request, SettingsRepository $settings): Response
    {
        $today = $this->service->today();
        $unitId = UnitScope::boundUnitId($this->actor($request)) ?? ($request->integer('unit') ?: null);
        $search = trim($request->string('search')->toString());
        $paginator = $this->waveQuery()
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderByDesc('academic_year_id')->orderBy('unit_id')->orderBy('name')
            ->paginate(25)->withQueryString();

        $legacyName = (string) ($settings->get(SettingKey::PpdbContactName) ?? '');
        $legacyPhone = (string) ($settings->get(SettingKey::PpdbWhatsapp) ?? '');
        $miName = $settings->get(SettingKey::PpdbContactNameMi);
        $miPhone = $settings->get(SettingKey::PpdbWhatsappMi);
        if ($miName === null && $miPhone === null) {
            $miName = $legacyName;
            $miPhone = $legacyPhone;
        }

        return Inertia::render('admin/ppdb/waves', [
            'canManage' => $this->actor($request)->can(Permission::StudentsManage->value),
            'waves' => $this->page($paginator, fn (PpdbWave $w): array => $this->waveRow($w, $today)),
            'publicStatuses' => PpdbWave::PUBLIC_STATUSES,
            'contact' => [
                'school_whatsapp' => (string) ($settings->get(SettingKey::SiteWhatsapp) ?? ''),
                'units' => [
                    [
                        'code' => 'MI',
                        'label' => 'MI — Madrasah Ibtidaiyah',
                        'contact_name' => (string) ($miName ?? ''),
                        'whatsapp' => (string) ($miPhone ?? ''),
                    ],
                    [
                        'code' => 'RA',
                        'label' => 'RA — Raudhatul Athfal',
                        'contact_name' => (string) ($settings->get(SettingKey::PpdbContactNameRa) ?? ''),
                        'whatsapp' => (string) ($settings->get(SettingKey::PpdbWhatsappRa) ?? ''),
                    ],
                    [
                        'code' => 'TPQ',
                        'label' => 'TPQ — Taman Pendidikan Al-Qur\'an',
                        'contact_name' => (string) ($settings->get(SettingKey::PpdbContactNameTpq) ?? ''),
                        'whatsapp' => (string) ($settings->get(SettingKey::PpdbWhatsappTpq) ?? ''),
                    ],
                ],
            ],
            'filters' => ['search' => $search, 'unit' => $unitId],
            'unitOptions' => $this->unitOptions(),
            'yearOptions' => AcademicYear::query()->orderByDesc('starts_on')->get(['id', 'name', 'is_active'])
                ->map(fn (AcademicYear $y): array => ['value' => (string) $y->id, 'label' => $y->name.($y->is_active ? ' (aktif)' : '')])->values()->all(),
        ]);
    }

    /** Pengaturan satu gelombang, bertab sesuai urutan kerja panitia (ADR-055). */
    public function showWave(Request $request, PpdbWave $wave, PpdbEntranceBillService $bills): Response
    {
        abort_unless(UnitScope::allows($this->actor($request), $wave->unit_id), 403);

        $canManage = $this->actor($request)->can(Permission::StudentsManage->value);

        return Inertia::render('admin/ppdb/wave-detail', [
            'canManage' => $canManage,
            'wave' => $this->waveRow($this->waveQuery()->findOrFail($wave->id), $this->service->today()),
            'publicStatuses' => PpdbWave::PUBLIC_STATUSES,
            'tab' => $request->string('tab')->toString(),
            'interview' => $wave->interviewSettings(),
            'canEditInterview' => $canManage && $wave->flow === PpdbFlow::Staged && $wave->announced_at === null,
            'sppTypes' => $bills->selectableSppTypes($wave->unit_id)->orderBy('name')
                ->get(['id', 'name', 'default_amount'])
                ->map(fn (FeeType $fee): array => ['id' => $fee->id, 'name' => $fee->name, 'amount' => $fee->default_amount])
                ->all(),
            'selectedSppName' => $wave->spp_fee_type_id !== null
                ? FeeType::query()->find($wave->spp_fee_type_id)?->name
                : null,
            'canViewSchoolCalendar' => $this->actor($request)->can(Permission::AttendanceView->value),
        ]);
    }

    public function storeWave(Request $request): RedirectResponse
    {
        $wave = $this->service->saveWave(null, $this->waveData($request), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gelombang dibuat. Lanjutkan dengan mengatur jadwal seleksi.']);

        return redirect()->route('admin.ppdb.waves.show', ['wave' => $wave, 'tab' => 'jadwal']);
    }

    public function updateWave(Request $request, PpdbWave $wave): RedirectResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $wave->unit_id), 403);

        $this->service->saveWave($wave, $this->waveData($request, $wave), $this->actor($request));

        return $this->done('Gelombang PPDB diperbarui.');
    }

    /** Kontak panitia PPDB per unit (MI, RA, TPQ) yang tampil di situs publik (ADR-039). */
    public function updateContact(Request $request, SettingsRepository $settings): RedirectResponse
    {
        $clean = fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;

        if ($request->has('contacts')) {
            $data = $request->validate([
                'contacts' => ['required', 'array'],
                'contacts.MI.contact_name' => ['nullable', 'string', 'max:60'],
                'contacts.MI.whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'],
                'contacts.RA.contact_name' => ['nullable', 'string', 'max:60'],
                'contacts.RA.whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'],
                'contacts.TPQ.contact_name' => ['nullable', 'string', 'max:60'],
                'contacts.TPQ.whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'],
            ], [], [
                'contacts.MI.contact_name' => 'nama narahubung MI',
                'contacts.MI.whatsapp' => 'nomor WhatsApp panitia MI',
                'contacts.RA.contact_name' => 'nama narahubung RA',
                'contacts.RA.whatsapp' => 'nomor WhatsApp panitia RA',
                'contacts.TPQ.contact_name' => 'nama narahubung TPQ',
                'contacts.TPQ.whatsapp' => 'nomor WhatsApp panitia TPQ',
            ]);

            /** @var array<string, array{contact_name?: ?string, whatsapp?: ?string}> $contacts */
            $contacts = $data['contacts'];
            $miName = $clean($contacts['MI']['contact_name'] ?? null);
            $miWa = $clean($contacts['MI']['whatsapp'] ?? null);

            $settings->setMany([
                SettingKey::PpdbContactName->value => $miName,
                SettingKey::PpdbWhatsapp->value => $miWa,
                SettingKey::PpdbContactNameMi->value => $miName,
                SettingKey::PpdbWhatsappMi->value => $miWa,
                SettingKey::PpdbContactNameRa->value => $clean($contacts['RA']['contact_name'] ?? null),
                SettingKey::PpdbWhatsappRa->value => $clean($contacts['RA']['whatsapp'] ?? null),
                SettingKey::PpdbContactNameTpq->value => $clean($contacts['TPQ']['contact_name'] ?? null),
                SettingKey::PpdbWhatsappTpq->value => $clean($contacts['TPQ']['whatsapp'] ?? null),
            ], $this->actor($request));

            return $this->done('Kontak panitia PPDB disimpan.');
        }

        $data = $request->validate([
            'contact_name' => ['nullable', 'string', 'max:60'],
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'],
        ], [], ['contact_name' => 'nama narahubung', 'whatsapp' => 'nomor WhatsApp panitia']);

        $name = $clean($data['contact_name'] ?? null);
        $wa = $clean($data['whatsapp'] ?? null);
        $settings->setMany([
            SettingKey::PpdbContactName->value => $name,
            SettingKey::PpdbWhatsapp->value => $wa,
            SettingKey::PpdbContactNameMi->value => $name,
            SettingKey::PpdbWhatsappMi->value => $wa,
        ], $this->actor($request));

        return $this->done('Kontak panitia PPDB disimpan.');
    }

    public function destroyWave(Request $request, PpdbWave $wave): RedirectResponse
    {
        $this->service->deleteWave($wave, $this->actor($request));

        return $this->done('Gelombang PPDB dihapus.');
    }

    /** Panitia mengumumkan hasil seleksi per gelombang (T-2205). */
    public function announceWave(Request $request, PpdbWave $wave): RedirectResponse
    {
        $data = $request->validate([
            'show_scores' => ['sometimes', 'boolean'],
            'reregistration_deadline' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $this->portal->announceWave(
            $wave,
            (bool) ($data['show_scores'] ?? false),
            isset($data['reregistration_deadline']) ? (string) $data['reregistration_deadline'] : null,
            $this->actor($request),
        );

        return $this->done("Hasil seleksi {$wave->name} berhasil diumumkan.");
    }

    /** Panitia menambahkan pengumuman umum gelombang (T-2205). */
    public function storeAnnouncement(Request $request, PpdbWave $wave): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $this->portal->createAnnouncement($wave, [
            'title' => (string) $data['title'],
            'body' => (string) $data['body'],
        ], $this->actor($request));

        return $this->done('Informasi dikirim ke pendaftar.');
    }

    /** Panitia menghapus pengumuman umum gelombang (T-2205). */
    public function destroyAnnouncement(Request $request, PpdbAnnouncement $announcement): RedirectResponse
    {
        $this->portal->deleteAnnouncement($announcement, $this->actor($request));

        return $this->done('Informasi dihapus.');
    }

    // ---------------------------------------------------------------- Data pendaftar

    public function applicants(Request $request): Response|SymfonyResponse
    {
        [$unitId, $search] = $this->unitAndSearch($request);
        $status = $request->string('status')->toString();
        $gender = $request->string('gender')->toString();
        $needsDocReview = $request->boolean('needs_doc_review');
        $expired = $request->string('expired')->toString();
        $expiredWaveIds = PpdbWave::query()->with('academicYear:id,starts_on')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->get()->filter(static fn (PpdbWave $wave): bool => $wave->hasAcademicYearStarted())->modelKeys();

        $base = $this->applicantQuery($unitId, $search)
            ->when($expired === '1', fn (Builder $q) => $q->whereIn('ppdb_wave_id', $expiredWaveIds)->where('status', '!=', PpdbApplicant::CONVERTED))
            ->when(array_key_exists($status, PpdbApplicant::STATUSES), fn (Builder $q) => $q->where('status', $status))
            ->when(in_array($gender, ['L', 'P'], true), fn (Builder $q) => $q->where('gender', $gender))
            ->when($needsDocReview, fn (Builder $q) => $q->whereHas('documents', fn (Builder $d) => $d->whereIn('status', [
                PpdbDocumentStatus::Pending->value,
                PpdbDocumentStatus::Revision->value,
            ])));

        $export = TableExport::respond(
            $request,
            'Data Pendaftar PPDB',
            array_key_exists($status, PpdbApplicant::STATUSES) ? 'Status: '.PpdbApplicant::STATUSES[$status] : 'Semua status',
            ['No', 'No. daftar', 'Nama', 'L/P', 'Tempat, tgl lahir', 'NISN', 'Orang tua', 'Telepon', 'Gelombang', 'Status'],
            fn (): array => TableExport::numbered((clone $base)->with('wave:id,name')->orderBy('registration_number')->get()->map(fn (PpdbApplicant $a): array => [
                $a->registration_number, $a->name, $a->gender, trim(($a->birth_place ?? '').', '.($a->birth_date?->format('d/m/Y') ?? ''), ', '),
                $a->nisn, $a->father_name ?: $a->mother_name ?: $a->guardian_name, $a->parent_phone ?: $a->guardian_phone, $a->wave->name, PpdbApplicant::STATUSES[$a->status] ?? $a->status,
            ])),
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = (clone $base)->orderByDesc('id')->paginate(25)->withQueryString();
        [$activeFeeCashIds, $activeEntranceCashBillIds] = $this->activeCashLookups($paginator->getCollection());

        $waves = PpdbWave::query()->with(['unit:id,code', 'academicYear:id,name'])->where('is_active', true)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))->orderBy('unit_id')->orderBy('name')->get();

        $sessionsByWave = PpdbSelectionSession::query()
            ->whereIn('ppdb_wave_id', $waves->pluck('id'))
            ->where('is_active', true)
            ->orderBy('starts_at')
            ->get()
            ->groupBy('ppdb_wave_id')
            ->map(static fn ($list): array => $list->map(static fn (PpdbSelectionSession $s): array => [
                'value' => (string) $s->id,
                'label' => $s->starts_at->setTimezone(AppTimezone::name())->format('d/m/Y H:i').'–'.$s->ends_at->setTimezone(AppTimezone::name())->format('H:i').' WITA',
            ])->values()->all())
            ->all();

        return Inertia::render('admin/ppdb/applicants', [
            'canManage' => $this->actor($request)->can(Permission::StudentsManage->value),
            'applicants' => $this->page($paginator, fn (PpdbApplicant $a): array => $this->applicantRow($a, $activeFeeCashIds, $activeEntranceCashBillIds)),
            'filters' => ['unit_id' => $unitId, 'status' => $status, 'gender' => $gender, 'search' => $search, 'needs_doc_review' => $needsDocReview, 'expired' => $expired === '1'],
            'units' => $this->unitOptions(),
            'waves' => $waves->map(fn (PpdbWave $w): array => [
                'value' => (string) $w->id, 'unit_id' => $w->unit_id,
                'label' => "{$w->unit->code} · {$w->name} · {$w->academicYear->name}".($w->form_fee > 0 ? ' · '.Money::format($w->form_fee) : ' · gratis'),
                'requirements' => $w->requirements,
            ])->values()->all(),
            'sessionsByWave' => $sessionsByWave,
            'statuses' => $this->options(PpdbApplicant::STATUSES),
            'relations' => array_map(fn (GuardianRelation $r): array => ['value' => $r->value, 'label' => $r->label()], GuardianRelation::cases()),
            'siblingOptions' => Student::query()->where('status', 'active')->when($unitId !== null, fn (Builder $q) => $q)
                ->orderBy('name')->limit(2000)->get(['id', 'nis', 'name'])
                ->map(fn (Student $s): array => ['value' => (string) $s->id, 'label' => "{$s->name} ({$s->nis})"])->values()->all(),
        ]);
    }

    public function storeApplicant(Request $request): RedirectResponse
    {
        $this->service->saveApplicant(null, $this->applicantData($request), $request->file('photo'), $this->actor($request));

        return $this->done('Calon siswa terdaftar.');
    }

    public function updateApplicant(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $this->service->saveApplicant($applicant, $this->applicantData($request, $applicant), $request->file('photo'), $this->actor($request));

        return $this->done('Data pendaftar diperbarui.');
    }

    public function destroyApplicant(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [], [
            'reason' => 'alasan penghapusan',
        ]);

        $this->service->deleteApplicant($applicant, (string) $data['reason'], $this->actor($request));

        return $this->done('Data pendaftar diarsipkan.');
    }

    public function voidEntranceBill(Request $request, PpdbApplicant $applicant, PpdbEntranceBillService $entranceBills): RedirectResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [], [
            'reason' => 'alasan pembatalan',
        ]);

        $bill = $applicant->entranceBill;
        if ($bill === null) {
            throw ValidationException::withMessages([
                'bill' => $entranceBills->voidBlockedReason($applicant, null) ?? 'Pendaftar tidak memiliki tagihan daftar ulang aktif.',
            ]);
        }

        $entranceBills->voidBill($bill, (string) $data['reason'], $this->actor($request));

        return $this->done('Tagihan daftar ulang dibatalkan.');
    }

    public function reissueEntranceBill(Request $request, PpdbApplicant $applicant, PpdbEntranceBillService $entranceBills): RedirectResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [], [
            'reason' => 'alasan penerbitan ulang',
        ]);

        $bill = $applicant->entranceBill;
        if ($bill === null) {
            throw ValidationException::withMessages([
                'bill' => $entranceBills->reissueBlockedReason($applicant, null) ?? 'Pendaftar tidak memiliki tagihan daftar ulang aktif.',
            ]);
        }

        $entranceBills->reissueBill($bill, (string) $data['reason'], $this->actor($request));

        return $this->done('Tagihan daftar ulang diterbitkan ulang.');
    }

    public function resetApplicantDecision(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [], [
            'reason' => 'alasan pengembalian keputusan',
        ]);

        $this->service->resetDecision($applicant, (string) $data['reason'], $this->actor($request));

        return $this->done('Keputusan seleksi dikembalikan ke Belum dinilai.');
    }

    public function photo(Request $request, PpdbApplicant $applicant): StreamedResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);
        abort_if($applicant->photo_path === null || ! Storage::disk('local')->exists($applicant->photo_path), 404);

        return Storage::disk('local')->response($applicant->photo_path, null, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Berkas persyaratan dari formulir online (ADR-040). PDF dibuka di tab, gambar ditampilkan. */
    public function document(Request $request, PpdbApplicant $applicant, PpdbApplicantDocument $document): StreamedResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Panitia mengunggah berkas atas nama pendaftar (T-2204). */
    public function uploadApplicantDocument(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless(UnitScope::allows($actor, $applicant->unit_id), 403);

        $data = $request->validate([
            'requirement' => ['required', 'string', 'max:100'],
            'document' => ['required', 'file', 'mimes:'.implode(',', PpdbApplicantDocument::MIMES), 'max:'.PpdbApplicantDocument::MAX_KB],
        ]);

        $file = $request->file('document');
        abort_unless($file instanceof UploadedFile, 422);

        $this->portal->uploadDocument($applicant, (string) $data['requirement'], $file, $actor);

        return $this->done('Berkas persyaratan pendaftar disimpan.');
    }

    /** Panitia menerima atau meminta perbaikan berkas persyaratan (T-2204). */
    public function reviewDocument(Request $request, PpdbApplicantDocument $document): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([PpdbDocumentStatus::Accepted->value, PpdbDocumentStatus::Revision->value])],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $status = PpdbDocumentStatus::from((string) $data['status']);
        $this->portal->reviewDocument($document, $status, isset($data['review_note']) ? (string) $data['review_note'] : null, $this->actor($request));

        return $this->done($status === PpdbDocumentStatus::Accepted ? 'Berkas diterima.' : 'Permintaan perbaikan berkas dikirim.');
    }

    /** Panitia membuat akun portal untuk pendaftar yang diinput di kantor (T-2204). */
    public function createAccount(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $credentials = $this->portal->createApplicantAccount($applicant, $this->actor($request));

        Inertia::flash('created_account', [
            'name' => $applicant->name,
            'registration_number' => $applicant->registration_number,
            'username' => $credentials['username'],
            'password' => $credentials['password'],
        ]);

        return $this->done('Akun portal pendaftar dibuat.');
    }

    // ---------------------------------------------------------------- Seleksi

    public function selection(Request $request): Response|SymfonyResponse
    {
        [$unitId, $search] = $this->unitAndSearch($request);
        $decision = $request->string('decision')->toString();
        $waveId = $request->integer('wave') ?: null;
        $selectedWave = null;
        if ($waveId !== null) {
            $selectedWave = PpdbWave::query()->findOrFail($waveId);
            abort_unless(UnitScope::allows($this->actor($request), $selectedWave->unit_id), 403);
            abort_unless($selectedWave->flow === PpdbFlow::Staged, 404);
            if (UnitScope::boundUnitId($this->actor($request)) === null) {
                $unitId = $selectedWave->unit_id;
            }
        }
        $waves = PpdbWave::query()->where('flow', PpdbFlow::Staged->value)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderBy('name')->get();
        $announcement = null;
        if ($selectedWave !== null) {
            $participants = $selectedWave->applicants()->whereNull('disqualified_at');
            $passed = (clone $participants)->where('decision', 'passed')->count();
            $failed = (clone $participants)->where('decision', 'failed')->count();
            $pending = (clone $participants)->where('decision', 'pending')->count();
            $notRecorded = (clone $participants)
                ->where('selection_attendance', 'scheduled')
                ->whereNotNull('selection_session_id')
                ->count();
            $reason = $pending > 0 ? "Masih ada {$pending} pendaftar belum dinilai."
                : ($selectedWave->announced_at === null && $notRecorded > 0
                    ? "Masih ada {$notRecorded} pendaftar yang kehadirannya belum dicatat."
                    : null);
            $announcement = [
                'id' => $selectedWave->id, 'name' => $selectedWave->name,
                'announced' => $selectedWave->announced_at !== null,
                'show_scores' => $selectedWave->show_scores,
                'reregistration_deadline' => $selectedWave->reregistration_deadline?->toDateString(),
                'passed' => $passed, 'failed' => $failed, 'pending' => $pending,
                'not_recorded' => $notRecorded, 'disabled_reason' => $reason,
                // ADR-060: gelombang bertahap yang belum diumumkan per gelombang memakai pengumuman per pendaftar.
                'per_applicant' => $selectedWave->announced_at === null,
                'announced_applicants' => (clone $participants)->whereNotNull('result_announced_at')->count(),
            ];
        }

        $base = $this->applicantQuery($unitId, $search)
            ->when($waveId !== null, fn (Builder $q) => $q->where('ppdb_wave_id', $waveId))
            ->when(array_key_exists($decision, PpdbApplicant::DECISIONS), fn (Builder $q) => $q->where('decision', $decision))
            ->orderBy('registration_number');

        $export = TableExport::respond(
            $request,
            'Hasil Seleksi PPDB',
            array_key_exists($decision, PpdbApplicant::DECISIONS) ? PpdbApplicant::DECISIONS[$decision] : 'Semua peserta',
            ['No', 'No. daftar', 'Nama', 'L/P', 'Nilai akademik', 'Nilai wawancara', 'Keputusan', 'Catatan'],
            fn (): array => TableExport::numbered((clone $base)->get()->map(fn (PpdbApplicant $a): array => [
                $a->registration_number, $a->name, $a->gender, $a->academic_score, $a->interview_score,
                PpdbApplicant::decisionLabel($a->decision), $a->decision_note,
            ])),
            'portrait',
        );
        if ($export !== null) {
            return $export;
        }

        $paginator = (clone $base)->paginate(50)->withQueryString();
        [$activeFeeCashIds, $activeEntranceCashBillIds] = $this->activeCashLookups($paginator->getCollection());

        $activeYear = AcademicYear::query()->where('is_active', true)->value('id');

        return Inertia::render('admin/ppdb/selection', [
            'canManage' => $this->actor($request)->can(Permission::StudentsManage->value),
            'applicants' => $this->page($paginator, fn (PpdbApplicant $a): array => $this->applicantRow($a, $activeFeeCashIds, $activeEntranceCashBillIds)),
            'filters' => ['unit_id' => $unitId, 'decision' => $decision, 'search' => $search, 'wave' => $waveId],
            'waves' => $waves->map(fn (PpdbWave $wave): array => ['value' => (string) $wave->id, 'label' => $wave->name])->all(),
            'announcement' => $announcement,
            'units' => $this->unitOptions(),
            'decisions' => $this->options(PpdbApplicant::DECISIONS),
            'readyCount' => PpdbApplicant::query()->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
                ->with(['wave.requirementDefinitions', 'answers', 'documents', 'entranceBill'])
                ->where('decision', 'passed')->where('status', PpdbApplicant::PAID)->whereNull('disqualified_at')->get()
                ->filter(fn (PpdbApplicant $a): bool => app(PpdbRequirementService::class)->missingConversionReasons($a) === [])->count(),
            'classrooms' => Classroom::query()->with(['unit:id,code', 'academicYear:id,name'])->where('is_active', true)
                ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))->orderBy('unit_id')->orderBy('grade')->orderBy('name')
                ->get(['id', 'unit_id', 'academic_year_id', 'name'])->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'unit_id' => $c->unit_id, 'academic_year_id' => $c->academic_year_id, 'is_current_year' => $c->academic_year_id === $activeYear, 'label' => "{$c->unit->code} · {$c->name} · {$c->academicYear->name}"])->values()->all(),
        ]);
    }

    public function score(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $data = $request->validate([
            'academic_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'interview_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'decision' => ['required', Rule::in(array_keys(PpdbApplicant::DECISIONS))],
            'decision_note' => ['nullable', 'string', 'max:500'],
        ], [], ['academic_score' => 'nilai tes akademik', 'interview_score' => 'nilai wawancara', 'decision' => 'keputusan']);

        $this->service->score(
            $applicant,
            isset($data['academic_score']) ? (int) $data['academic_score'] : null,
            isset($data['interview_score']) ? (int) $data['interview_score'] : null,
            (string) $data['decision'],
            $data['decision_note'] ?? null,
            $this->actor($request),
        );

        return $this->done("Hasil seleksi {$applicant->name} disimpan.");
    }

    /** Keputusan massal Lulus/Tidak lulus (ADR-060); pada alur bertahap langsung diumumkan per pendaftar. */
    public function decideMany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'applicant_ids' => ['required', 'array', 'min:1', 'max:200'],
            'applicant_ids.*' => ['integer', 'distinct'],
            'decision' => ['required', Rule::in(['passed', 'failed'])],
            'decision_note' => ['nullable', 'string', 'max:500'],
        ], [], ['applicant_ids' => 'pendaftar', 'decision' => 'keputusan']);

        $ids = array_values(array_map('intval', (array) $data['applicant_ids']));
        $changed = $this->service->decideMany($ids, (string) $data['decision'], $data['decision_note'] ?? null, $this->actor($request));
        $label = $data['decision'] === 'passed' ? 'lulus' : 'tidak lulus';

        return $this->done("{$changed} pendaftar dinyatakan {$label}.");
    }

    public function convert(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'applicant_ids' => ['required', 'array', 'min:1', 'max:200'],
            'applicant_ids.*' => ['integer', 'distinct'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
        ], [], ['applicant_ids' => 'pendaftar', 'classroom_id' => 'rombel']);

        $result = $this->service->convert(
            array_values(array_map('intval', $data['applicant_ids'])),
            isset($data['classroom_id']) ? (int) $data['classroom_id'] : null,
            $this->actor($request),
        );

        $msg = "{$result['converted']} pendaftar kini menjadi siswa aktif.";
        if ($result['new_guardian_accounts'] > 0) {
            $msg .= " {$result['new_guardian_accounts']} akun wali baru dibuat; cetak surat akunnya lewat menu Orang Tua / Wali (Reset kata sandi & cetak surat akun).";
        }

        return $this->done($msg);
    }

    // ---------------------------------------------------------------- Kasir

    public function cashier(Request $request): Response
    {
        [$unitId, $search] = $this->unitAndSearch($request);

        $unpaid = $this->applicantQuery($unitId, $search)->where('status', PpdbApplicant::REGISTERED)->orderBy('registration_number')->limit(30)->get();
        $paid = PpdbApplicant::query()->with(['wave:id,name', 'feeReceiver:id,name'])->whereNotNull('fee_paid_at')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->orderByDesc('fee_paid_at')->limit(20)->get();

        $tz = AppTimezone::name();

        $reregistration = app(PpdbReregistrationPolicy::class);
        $now = CarbonImmutable::now($tz);
        $entranceBills = PpdbEntranceBill::query()
            ->active()
            ->with(['applicant.unit:id,code', 'applicant.wave:id,name,reregistration_final_on'])
            ->whereHas('applicant', function (Builder $q) use ($unitId, $search): void {
                $q->when($unitId !== null, fn (Builder $u) => $u->where('unit_id', $unitId))
                    ->when($search !== '', fn (Builder $s) => $s->where(fn (Builder $w) => $w->where('name', 'like', "%{$search}%")->orWhere('registration_number', 'like', "%{$search}%")));
            })
            ->orderByRaw('paid_at IS NOT NULL')
            ->orderBy('due_at')
            ->limit(40)
            ->get()
            ->map(static fn (PpdbEntranceBill $b): array => [
                'id' => $b->id,
                'unit_id' => $b->applicant->unit_id,
                'unit' => $b->applicant->unit->code,
                'wave' => $b->applicant->wave->name,
                'registration_number' => $b->applicant->registration_number,
                'name' => $b->applicant->name,
                'amount' => $b->amount,
                'lines' => $b->lines(),
                'due_at' => $b->due_at->setTimezone($tz)->toIso8601String(),
                'paid_at' => $b->paid_at?->setTimezone($tz)->toIso8601String(),
                'is_overdue' => $b->isOverdue(),
                'has_final_date' => $b->applicant->wave->reregistration_final_on !== null,
                'payment_blocked_reason' => $b->applicant->disqualified_at !== null
                    ? ($b->applicant->disqualification_reason ?? 'Pendaftaran sudah gugur')
                    : ($reregistration->pastFinalDate($b->applicant->wave, $now) ? PpdbReregistrationPolicy::AFTER_DEADLINE : null),
                'late_approved_at' => $b->late_approved_at?->setTimezone($tz)->toIso8601String(),
                'late_approval_reason' => $b->late_approval_reason,
            ])
            ->values()
            ->all();

        $actor = $this->actor($request);

        return Inertia::render('admin/ppdb/cashier', [
            'canManage' => $actor->can(Permission::StudentsManage->value) || $actor->can(Permission::PaymentsReceive->value),
            'unpaid' => $unpaid->map(fn (PpdbApplicant $a): array => [
                'id' => $a->id, 'unit_id' => $a->unit_id, 'registration_number' => $a->registration_number, 'name' => $a->name,
                'wave' => $a->wave->name, 'unit' => $a->unit->code, 'fee' => $a->wave->form_fee,
            ])->values()->all(),
            'payments' => $paid->map(fn (PpdbApplicant $a): array => [
                'id' => $a->id, 'registration_number' => $a->registration_number, 'name' => $a->name, 'wave' => $a->wave->name,
                'amount' => $a->fee_amount, 'paid_at' => $a->fee_paid_at?->setTimezone($tz)->toIso8601String(),
                'received_by' => $a->feeReceiver->name ?? ($a->fee_paid_at !== null ? 'Midtrans' : null), 'can_cancel' => $a->status === PpdbApplicant::PAID && $a->fee_received_by !== null,
            ])->values()->all(),
            'entranceBills' => $entranceBills,
            'filters' => ['unit_id' => $unitId, 'search' => $search],
            'units' => $this->unitOptions(),
            'cashBoxesByUnit' => $this->cashBoxes->activeOptionsByUnit($unitId),
        ]);
    }

    public function pay(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $data = $request->validate(['cash_box_id' => ['required', 'integer']], [], ['cash_box_id' => 'rekening penerima']);
        $paid = $this->service->pay($applicant, (int) $data['cash_box_id'], $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Biaya formulir {$paid->name} lunas."]);

        return back();
    }

    public function cancelPayment(Request $request, PpdbApplicant $applicant): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']], [], ['reason' => 'alasan']);
        $this->service->cancelPayment($applicant, (string) $data['reason'], $this->actor($request));

        return $this->done('Pembayaran formulir dibatalkan dan dicatat entri pembalik di Buku Kas.');
    }

    public function receipt(Request $request, PpdbApplicant $applicant, SettingsRepository $settings): HttpResponse
    {
        abort_unless(UnitScope::allows($this->actor($request), $applicant->unit_id), 403);
        abort_if($applicant->fee_paid_at === null, 404);
        $applicant->load(['wave.academicYear', 'unit', 'feeReceiver:id,name']);
        $identity = $settings->identity();

        $pdf = Pdf::loadView('pdf.ppdb-receipt', [
            'schoolName' => $identity['foundation_name'] ?: $identity['app_name'],
            'a' => $applicant,
            'paidAt' => $applicant->fee_paid_at->setTimezone(AppTimezone::name()),
            'words' => Terbilang::rupiah($applicant->fee_amount),
        ])->setPaper('a5', 'landscape');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="kuitansi-ppdb-'.$applicant->registration_number.'.pdf"',
        ]);
    }

    // ---------------------------------------------------------------- Laporan

    public function report(Request $request, ReportExportService $exports): Response|HttpResponse|BinaryFileResponse
    {
        $unitId = $request->integer('unit_id') ?: null;
        $yearId = $request->integer('academic_year_id') ?: AcademicYear::query()->orderByDesc('starts_on')->value('id');

        $waves = PpdbWave::query()->with('unit:id,code')->where('academic_year_id', $yearId)
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))->orderBy('unit_id')->orderBy('name')->get();
        $base = PpdbApplicant::query()->whereIn('ppdb_wave_id', $waves->pluck('id'));

        $statsByWave = $waves->isEmpty() ? collect() : (clone $base)
            ->selectRaw('ppdb_wave_id')
            ->selectRaw('COUNT(*) as registered')
            ->selectRaw('SUM(CASE WHEN status != ? THEN 1 ELSE 0 END) as paid', [PpdbApplicant::REGISTERED])
            ->selectRaw("SUM(CASE WHEN decision = 'passed' THEN 1 ELSE 0 END) as passed")
            ->selectRaw("SUM(CASE WHEN decision = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as converted', [PpdbApplicant::CONVERTED])
            ->selectRaw("SUM(CASE WHEN gender = 'L' THEN 1 ELSE 0 END) as male")
            ->selectRaw("SUM(CASE WHEN gender = 'P' THEN 1 ELSE 0 END) as female")
            ->selectRaw('COALESCE(SUM(fee_amount), 0) as fee_total')
            ->groupBy('ppdb_wave_id')
            ->toBase()
            ->get()
            ->keyBy('ppdb_wave_id');

        $rows = $waves->map(function (PpdbWave $w) use ($statsByWave): array {
            /** @var object{registered: int|string, paid: int|string, passed: int|string, failed: int|string, converted: int|string, male: int|string, female: int|string, fee_total: int|string}|null $s */
            $s = $statsByWave->get($w->id);

            return [
                'unit' => $w->unit->code, 'wave' => $w->name, 'quota' => $w->quota,
                'registered' => (int) ($s->registered ?? 0), 'paid' => (int) ($s->paid ?? 0),
                'passed' => (int) ($s->passed ?? 0), 'failed' => (int) ($s->failed ?? 0),
                'converted' => (int) ($s->converted ?? 0),
                'male' => (int) ($s->male ?? 0), 'female' => (int) ($s->female ?? 0),
                'fee_total' => (int) ($s->fee_total ?? 0),
            ];
        })->values()->all();

        $sum = fn (string $k): int => (int) array_sum(array_column($rows, $k));
        $summary = [
            'registered' => $sum('registered'), 'paid' => $sum('paid'), 'passed' => $sum('passed'), 'converted' => $sum('converted'),
            'male' => $sum('male'), 'female' => $sum('female'), 'fee_total' => $sum('fee_total'), 'quota' => $sum('quota'),
        ];
        $ages = (clone $base)->whereNotNull('birth_date')->get(['birth_date'])
            ->groupBy(fn (PpdbApplicant $a): string => (string) $a->birth_date?->age)->map->count()->sortKeys()->all();

        $export = $request->string('export')->toString();
        if ($export === 'pdf' || $export === 'excel') {
            $headers = ['Unit', 'Gelombang', 'Kuota', 'Pendaftar', 'Lunas formulir', 'Lulus', 'Tidak lulus', 'Jadi siswa', 'L', 'P', 'Biaya formulir (Rp)'];
            $table = array_values(array_map(fn (array $r): array => array_values($r), $rows));
            $year = AcademicYear::query()->whereKey($yearId)->value('name') ?? '-';

            return $export === 'excel'
                ? $exports->toXlsxResponse('laporan-ppdb.xlsx', $headers, $table)
                : $exports->toPdfResponse('laporan-ppdb.pdf', 'Laporan Konversi & Demografi PPDB', "Tahun ajaran {$year} · {$summary['registered']} pendaftar · {$summary['converted']} jadi siswa", $headers, $table);
        }

        return Inertia::render('admin/ppdb/report', [
            'rows' => $rows,
            'summary' => $summary,
            'ages' => collect($ages)->map(fn (int $n, string $age): array => ['label' => "{$age} th", 'value' => $n])->values()->all(),
            'filters' => ['unit_id' => $unitId, 'academic_year_id' => $yearId],
            'units' => $this->unitOptions(),
            'years' => AcademicYear::query()->orderByDesc('starts_on')->get(['id', 'name'])
                ->map(fn (AcademicYear $y): array => ['value' => (string) $y->id, 'label' => $y->name])->values()->all(),
        ]);
    }

    // ---------------------------------------------------------------- Bantuan

    /**
     * @return Builder<PpdbWave>
     */
    private function waveQuery(): Builder
    {
        return PpdbWave::query()->with([
            'unit:id,code',
            'academicYear:id,name,starts_on',
            'announcements',
            'selectionSessions' => fn ($q) => $q->withCount(['applicants as booked_count' => fn (Builder $aq) => $aq->whereNull('disqualified_at')]),
            'requirementDefinitions',
        ])->withCount([
            'applicants',
            'applicants as passed_count' => fn (Builder $q) => $q->where('decision', 'passed'),
            'applicants as pending_count' => fn (Builder $q) => $q->where('decision', 'pending')->whereNull('disqualified_at'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function waveRow(PpdbWave $w, CarbonImmutable $today): array
    {
        $tz = AppTimezone::name();

        return [
            'id' => $w->id, 'unit_id' => $w->unit_id, 'unit' => $w->unit->code, 'academic_year_id' => $w->academic_year_id,
            'academic_year' => $w->academicYear->name, 'name' => $w->name, 'quota' => $w->quota, 'form_fee' => $w->form_fee,
            'flow' => $w->flow->value,
            'selection_booking_deadline' => $w->selection_booking_deadline?->setTimezone($tz)->format('Y-m-d\TH:i'),
            'entrance_fee' => $w->entrance_fee,
            'requirement_preset' => PpdbRequirementPreset::forUnit($w->unit->code),
            'min_age_months' => $w->min_age_months,
            'max_age_months' => $w->max_age_months,
            'entrance_fee_male' => $w->entrance_fee_male,
            'spp_fee_type_id' => $w->spp_fee_type_id,
            'spp_amount' => $w->spp_amount,
            'spp_period' => $w->academicYear->starts_on->toImmutable()->startOfMonth()->toDateString(),
            'entrance_components' => $w->entrance_components,
            'entrance_fee_female' => $w->entrance_fee_female,
            'entrance_fee_due_at' => $w->entrance_fee_due_at?->setTimezone($tz)->toIso8601String(),
            'requirement_version' => (int) $w->requirement_version,
            'requirements' => $w->requirements, 'is_active' => $w->is_active,
            'opens_on' => $w->opens_on?->toDateString(), 'closes_on' => $w->closes_on?->toDateString(),
            'verification_deadline' => $w->verification_deadline?->toDateString(),
            'test_schedule' => $w->test_schedule,
            'announcement_on' => $w->announcement_on?->toDateString(),
            'contact' => $w->contact,
            'announced_at' => $w->announced_at?->toIso8601String(),
            'show_scores' => $w->show_scores,
            'reregistration_deadline' => $w->reregistration_deadline?->toDateString(),
            'reregistration_final_on' => $w->reregistration_final_on?->toDateString(),
            'public_status' => $w->publicStatus((int) $w->getAttribute('passed_count'), $today),
            'applicants_count' => (int) $w->getAttribute('applicants_count'), 'passed_count' => (int) $w->getAttribute('passed_count'),
            'pending_count' => (int) $w->getAttribute('pending_count'),
            'sessions' => $w->selectionSessions->map(static fn (PpdbSelectionSession $s): array => [
                'id' => $s->id,
                'starts_at' => $s->starts_at->setTimezone($tz)->format('Y-m-d\TH:i'),
                'ends_at' => $s->ends_at->setTimezone($tz)->format('Y-m-d\TH:i'),
                'capacity' => $s->capacity,
                'booked_count' => (int) $s->getAttribute('booked_count'),
                'is_active' => $s->is_active,
            ])->values()->all(),
            'requirement_definitions' => $w->requirementDefinitions
                ->where('version', max(1, (int) $w->requirement_version))
                ->map(static fn (PpdbWaveRequirement $r): array => [
                    'id' => $r->id,
                    'key' => $r->key,
                    'label' => $r->label,
                    'type' => $r->type->value,
                    'is_required' => $r->is_required,
                    'help_text' => $r->help_text,
                ])->values()->all(),
            'announcements' => $w->announcements->map(static fn (PpdbAnnouncement $a): array => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'published_at' => $a->published_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * @return Builder<PpdbApplicant>
     */
    private function applicantQuery(?int $unitId, string $search): Builder
    {
        return PpdbApplicant::query()->with([
            'unit:id,code',
            'wave:id,unit_id,name,academic_year_id,form_fee,requirements,flow,announced_at,reregistration_deadline,requirement_version,entrance_fee,entrance_fee_male,entrance_fee_female,entrance_components,spp_fee_type_id,spp_amount',
            'wave.academicYear:id,starts_on',
            'student:id,nis',
            'user:id,username',
            'documents',
            'answers',
            'selectionSession',
            'entranceBill',
            'entranceBills',
            'paymentOrders',
        ])
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $s) => $s
                ->where('name', 'like', "%{$search}%")->orWhere('registration_number', 'like', "%{$search}%")
                ->orWhere('family_card_number', 'like', "%{$search}%")->orWhere('nisn', 'like', "%{$search}%")));
    }

    /**
     * @param  Collection<int, PpdbApplicant>  $applicants
     * @return array{0: array<int, true>, 1: array<int, true>}
     */
    private function activeCashLookups(Collection $applicants): array
    {
        $applicantIds = $applicants->pluck('id')->all();
        $billIds = $applicants->flatMap(static fn (PpdbApplicant $a) => $a->entranceBills->pluck('id'))->all();

        $activeFeeCashIds = $applicantIds === [] ? [] : array_fill_keys(
            array_map('intval', CashEntry::query()
                ->where('source_type', PpdbService::SOURCE)
                ->whereIn('source_id', $applicantIds)
                ->whereNull('reverses_entry_id')
                ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
                ->pluck('source_id')
                ->all()),
            true,
        );

        $activeEntranceCashBillIds = $billIds === [] ? [] : array_fill_keys(
            array_map('intval', CashEntry::query()
                ->whereIn('source_type', ['ppdb_entrance_fee', 'ppdb_first_month_spp'])
                ->whereIn('source_id', $billIds)
                ->whereNull('reverses_entry_id')
                ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
                ->pluck('source_id')
                ->all()),
            true,
        );

        return [$activeFeeCashIds, $activeEntranceCashBillIds];
    }

    /**
     * @param  array<int, true>|null  $activeFeeCashIds
     * @param  array<int, true>|null  $activeEntranceCashBillIds
     * @return array<string, mixed>
     */
    private function applicantRow(PpdbApplicant $a, ?array $activeFeeCashIds = null, ?array $activeEntranceCashBillIds = null): array
    {
        $tz = AppTimezone::name();
        $isStaged = $a->wave->flow === PpdbFlow::Staged;
        $reqSummary = $isStaged ? app(PpdbRequirementService::class)->summaryForApplicant($a) : null;
        $entranceBills = app(PpdbEntranceBillService::class);

        $activeBill = $a->entranceBill;
        $hasActiveBillCash = $activeEntranceCashBillIds !== null
            ? ($activeBill !== null && isset($activeEntranceCashBillIds[$activeBill->id]))
            : null;
        $hasAnyActiveEntranceCash = $activeEntranceCashBillIds !== null
            ? $a->entranceBills->contains(static fn (PpdbEntranceBill $b): bool => isset($activeEntranceCashBillIds[$b->id]))
            : null;
        $hasActiveFeeCash = $activeFeeCashIds !== null ? isset($activeFeeCashIds[$a->id]) : null;

        $voidReason = $entranceBills->voidBlockedReason($a, $activeBill, $hasActiveBillCash);
        $reissueReason = $entranceBills->reissueBlockedReason($a, $activeBill, $hasActiveBillCash);
        $reissuePreview = $reissueReason === null ? $entranceBills->previewReissueSummary($a, $activeBill) : null;
        $resetReason = $this->service->resetDecisionBlockedReason($a, forUi: true, hasActiveEntranceCash: $hasAnyActiveEntranceCash);
        $archiveReason = $this->service->archiveBlockedReason($a, $hasActiveFeeCash, $hasAnyActiveEntranceCash);

        return [
            ...$a->only(['id', 'unit_id', 'ppdb_wave_id', 'registration_number', 'nisn', 'name', 'gender', 'birth_place', 'religion',
                'family_card_number', 'address', 'father_name', 'father_occupation', 'mother_name', 'mother_occupation', 'parent_phone',
                'guardian_type', 'guardian_name', 'guardian_relation', 'guardian_phone', 'status', 'academic_score', 'interview_score',
                'decision', 'decision_note', 'fee_amount', 'source']),
            'can_void_bill' => $voidReason === null,
            'void_bill_blocked_reason' => $voidReason,
            'can_reissue_bill' => $reissueReason === null,
            'reissue_bill_blocked_reason' => $reissueReason,
            'reissue_preview' => $reissuePreview,
            'can_reset_decision' => $resetReason === null,
            'reset_decision_blocked_reason' => $resetReason,
            'can_archive' => $archiveReason === null,
            'archive_blocked_reason' => $archiveReason,
            'flow' => $a->wave->flow->value,
            'academic_year_id' => $a->wave->academic_year_id,
            'selection_session_id' => $a->selection_session_id,
            'selection_session_label' => $a->selectionSession !== null
                ? $a->selectionSession->starts_at->setTimezone($tz)->format('d/m/Y H:i').'–'.$a->selectionSession->ends_at->setTimezone($tz)->format('H:i').' WITA'
                : null,
            'selection_attendance' => $a->selection_attendance->value,
            'selection_attendance_label' => $a->selection_attendance->label(),
            'disqualified_at' => $a->disqualified_at?->setTimezone($tz)->toIso8601String(),
            'disqualification_reason' => $a->disqualification_reason,
            'result_announced' => $a->isResultAnnounced(),
            'entrance_bill_paid' => $a->entranceBill?->isPaid() ?? false,
            'requirements_summary' => $reqSummary,
            'birth_date' => $a->birth_date?->toDateString(),
            'sibling_student_ids' => array_map('strval', $a->sibling_student_ids ?? []),
            'unit' => $a->unit->code,
            'wave' => $a->wave->name,
            'status_label' => PpdbApplicant::STATUSES[$a->status] ?? $a->status,
            'expired' => $a->isExpired(),
            'decision_label' => PpdbApplicant::decisionLabel($a->decision),
            'average' => $a->average(),
            'photo_url' => $a->photo_path !== null ? route('admin.ppdb.applicants.photo', $a) : null,
            'has_account' => $a->user_id !== null,
            'account_username' => $a->user?->username,
            'stage' => $this->portal->committeeStage($a, $reqSummary),
            'missing_summary' => $reqSummary !== null && $a->decision === 'passed' ? PpdbRequirementService::shortMissing($reqSummary, $a->entranceBill?->isPaid() ?? false) : null,
            // Pada alur bertahap kotak unggah berasal dari persyaratan terstruktur, bukan teks syarat gelombang.
            'wave_slots' => $reqSummary !== null
                ? ($reqSummary['unlocked'] ? array_map(static fn (array $f, int $i): array => ['key' => $i, 'label' => $f['label'], 'required' => $f['required']], $reqSummary['file_items'], array_keys($reqSummary['file_items'])) : [])
                : $a->wave->requirementSlots(),
            'pending_docs_count' => $a->relationLoaded('documents') ? $a->documents->whereIn('status', [PpdbDocumentStatus::Pending, PpdbDocumentStatus::Revision])->count() : 0,
            'documents' => $a->relationLoaded('documents') ? $a->documents->map(fn (PpdbApplicantDocument $d): array => [
                'id' => $d->id, 'requirement' => $d->requirement, 'name' => $d->original_name, 'size' => $d->size,
                'status' => $d->status->value, 'status_label' => $d->status->label(), 'review_note' => $d->review_note,
                'url' => route('admin.ppdb.applicants.document', [$a, $d]),
            ])->values()->all() : [],
            'student_nis' => $a->student?->nis,
            'whatsapp' => $a->guardian_type === 'other' ? $a->guardian_phone : $a->parent_phone,
            'guardian_display' => match ($a->guardian_type) {
                'mother' => $a->mother_name,
                'other' => $a->guardian_name,
                default => $a->father_name,
            },
        ];
    }

    /**
     * @return array{unit_id: int, academic_year_id: int, name: string, quota: int, form_fee: int, requirements: ?string, opens_on: ?string, closes_on: ?string, verification_deadline: ?string, test_schedule: ?string, announcement_on: ?string, contact: ?string, reregistration_deadline: ?string, reregistration_final_on?: ?string, is_active: bool}
     */
    private function waveData(Request $request, ?PpdbWave $wave = null): array
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:100', Rule::unique('ppdb_waves')->where('unit_id', $request->integer('unit_id'))
                ->where('academic_year_id', $request->integer('academic_year_id'))->ignore($wave?->id)],
            'quota' => ['required', 'integer', 'min:1', 'max:5000'],
            'form_fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'requirements' => ['nullable', 'string', 'max:1000'],
            'opens_on' => ['nullable', 'date_format:Y-m-d'],
            'closes_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:opens_on'],
            'verification_deadline' => ['nullable', 'date_format:Y-m-d'],
            'test_schedule' => ['nullable', 'string', 'max:255'],
            'announcement_on' => ['nullable', 'date_format:Y-m-d'],
            'contact' => ['nullable', 'string', 'max:150'],
            'reregistration_deadline' => ['nullable', 'date_format:Y-m-d'],
            'reregistration_final_on' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['required', Rule::in(['1', '0', 1, 0, true, false])],
            'min_age_years' => ['nullable', 'integer', 'min:0', 'max:25'],
            'min_age_extra_months' => ['nullable', 'integer', 'min:0', 'max:11'],
            'max_age_years' => ['nullable', 'integer', 'min:1', 'max:25'],
        ], [], ['min_age_years' => 'usia minimal', 'min_age_extra_months' => 'bulan usia minimal', 'max_age_years' => 'usia maksimal', 'unit_id' => 'unit', 'academic_year_id' => 'tahun ajaran', 'name' => 'nama gelombang', 'quota' => 'kuota', 'form_fee' => 'biaya formulir', 'requirements' => 'syarat berkas', 'opens_on' => 'tanggal buka', 'closes_on' => 'tanggal tutup']);

        $clean = static fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;

        return [
            'unit_id' => (int) $data['unit_id'], 'academic_year_id' => (int) $data['academic_year_id'], 'name' => trim((string) $data['name']),
            'quota' => (int) $data['quota'], 'form_fee' => (int) $data['form_fee'],
            'requirements' => $clean($data['requirements'] ?? null),
            'opens_on' => $clean($data['opens_on'] ?? null),
            'closes_on' => $clean($data['closes_on'] ?? null),
            'verification_deadline' => $clean($data['verification_deadline'] ?? null),
            'test_schedule' => $clean($data['test_schedule'] ?? null),
            'announcement_on' => $clean($data['announcement_on'] ?? null),
            'contact' => $clean($data['contact'] ?? null),
            'reregistration_deadline' => $clean($data['reregistration_deadline'] ?? null),
            ...(array_key_exists('reregistration_final_on', $data)
                ? ['reregistration_final_on' => $clean($data['reregistration_final_on'])]
                : []),
            'is_active' => in_array($data['is_active'], ['1', 1, true], true),
            'min_age_months' => isset($data['min_age_years']) ? (int) $data['min_age_years'] * 12 + (int) ($data['min_age_extra_months'] ?? 0) : null,
            'max_age_months' => isset($data['max_age_years']) ? (int) $data['max_age_years'] * 12 + 11 : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function applicantData(Request $request, ?PpdbApplicant $applicant = null): array
    {
        $data = $request->validate([
            'ppdb_wave_id' => ['required', 'integer', 'exists:ppdb_waves,id'],
            'registration_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9.\/-]+$/', Rule::unique('ppdb_applicants')->ignore($applicant?->id)],
            'nisn' => ['nullable', 'digits:10'],
            'name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'birth_place' => ['nullable', 'string', 'max:60'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'religion' => ['nullable', 'string', 'max:20'],
            'family_card_number' => ['nullable', 'digits:16'],
            'address' => ['nullable', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:100'],
            'father_occupation' => ['nullable', 'string', 'max:60'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'mother_occupation' => ['nullable', 'string', 'max:60'],
            'parent_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ -]{8,20}$/'],
            'guardian_type' => ['required', Rule::in(['father', 'mother', 'other'])],
            'guardian_name' => ['nullable', 'required_if:guardian_type,other', 'string', 'max:100'],
            'guardian_relation' => ['nullable', 'required_if:guardian_type,other', Rule::enum(GuardianRelation::class)],
            'guardian_phone' => ['nullable', 'required_if:guardian_type,other', 'string', 'max:20', 'regex:/^[0-9+ -]{8,20}$/'],
            'sibling_student_ids' => ['nullable', 'array', 'max:10'],
            'sibling_student_ids.*' => ['integer', 'exists:students,id'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [], [
            'ppdb_wave_id' => 'gelombang', 'registration_number' => 'nomor pendaftaran', 'name' => 'nama lengkap', 'gender' => 'jenis kelamin',
            'birth_date' => 'tanggal lahir', 'family_card_number' => 'nomor KK', 'parent_phone' => 'nomor HP orang tua',
            'guardian_type' => 'penanggung jawab', 'guardian_name' => 'nama wali', 'guardian_relation' => 'hubungan wali', 'guardian_phone' => 'nomor HP wali',
        ]);

        unset($data['photo']);
        $data['sibling_student_ids'] = array_values(array_map('intval', $data['sibling_student_ids'] ?? []));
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

    /**
     * @return array{0: ?int, 1: string}
     */
    private function unitAndSearch(Request $request): array
    {
        $bound = UnitScope::boundUnitId($this->actor($request));
        $unitId = $bound ?? ($request->has('unit_id')
            ? ($request->integer('unit_id') ?: null)
            : Unit::query()->where('code', SchoolContext::resolve($request->session())['unit'])->value('id'));

        return [$unitId, trim($request->string('search')->toString())];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function unitOptions(): array
    {
        return array_values(Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => "{$u->code} · {$u->name}"])->all());
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    private function options(array $map): array
    {
        return array_map(fn (string $k, string $v): array => ['value' => $k, 'label' => $v], array_keys($map), $map);
    }

    /**
     * @template TModel
     *
     * @param  LengthAwarePaginator<int, TModel>  $p
     * @param  callable(TModel): array<string, mixed>  $map
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    private function page(LengthAwarePaginator $p, callable $map): array
    {
        return [
            'data' => array_values(array_map($map, $p->items())),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(),
                'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()],
        ];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
