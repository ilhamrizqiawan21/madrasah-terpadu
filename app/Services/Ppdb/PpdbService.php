<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Domain\Payments\MidtransChannel;
use App\Enums\GuardianRelation;
use App\Enums\NotificationCategory;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Exceptions\GuardianAccountException;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashEntryDescriber;
use App\Services\Accounting\CashLedgerService;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingRunService;
use App\Services\Guardians\GuardianService;
use App\Services\Students\StudentService;
use App\Support\AppTimezone;
use App\Support\InitialPassword;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Penulis tunggal PPDB: gelombang, pendaftar, pembayaran formulir (masuk Buku Kas), seleksi, dan
 * konversi pendaftar lulus menjadi siswa + wali lewat service yang sudah ada.
 */
final class PpdbService
{
    public const SOURCE = 'ppdb_fee';

    private const PHOTO_DIR = 'ppdb/photos';

    private const DOCUMENT_DIR = 'ppdb/documents';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CashLedgerService $ledger,
        private readonly CashBoxService $cashBoxes,
        private readonly StudentService $students,
        private readonly GuardianService $guardians,
    ) {}

    /**
     * @param  array{unit_id: int, academic_year_id: int, name: string, quota: int, form_fee: int, requirements: ?string, opens_on: ?string, closes_on: ?string, verification_deadline?: ?string, test_schedule?: ?string, announcement_on?: ?string, contact?: ?string, show_scores?: bool, reregistration_deadline?: ?string, reregistration_final_on?: ?string, is_active: bool, min_age_months?: ?int, max_age_months?: ?int}  $data
     */
    public function saveWave(?PpdbWave $wave, array $data, User $actor): PpdbWave
    {
        return DB::transaction(function () use ($wave, $data, $actor): PpdbWave {
            if ($wave !== null) {
                $wave = PpdbWave::query()->lockForUpdate()->findOrFail($wave->id);
            }
            if ($wave !== null && $wave->applicants()->withTrashed()->exists() && ($wave->unit_id !== $data['unit_id'] || $wave->academic_year_id !== $data['academic_year_id'])) {
                throw ValidationException::withMessages(['unit_id' => 'Unit dan tahun ajaran tidak bisa diubah setelah ada pendaftar.']);
            }
            $fields = [
                'name', 'quota', 'form_fee', 'opens_on', 'closes_on', 'verification_deadline',
                'test_schedule', 'announcement_on', 'contact', 'show_scores', 'reregistration_deadline', 'reregistration_final_on', 'is_active',
                'min_age_months', 'max_age_months',
            ];
            $before = $wave?->only($fields);
            if (($data['min_age_months'] ?? null) !== null && ($data['max_age_months'] ?? null) !== null && $data['max_age_months'] < $data['min_age_months']) {
                throw ValidationException::withMessages(['max_age_years' => 'Usia maksimal tidak boleh lebih kecil dari usia minimal.']);
            }
            $wave ??= new PpdbWave(['flow' => PpdbFlow::Staged]);
            $wave->fill($data)->save();
            $this->audit->record($before === null ? 'ppdb.wave_created' : 'ppdb.wave_updated', $wave, $before, $wave->only($fields), $actor->id);

            return $wave;
        });
    }

    /**
     * Gelombang aktif yang sedang dibuka atau akan dibuka, untuk situs publik (ADR-039).
     * Gelombang yang kuotanya penuh atau lewat batas tanggal tidak ikut.
     *
     * @return Collection<int, PpdbWave>
     */
    public function publicWaves(): Collection
    {
        $today = $this->today();

        return PpdbWave::query()->with(['unit:id,code,name', 'academicYear:id,name,starts_on'])->where('is_active', true)
            ->withCount(['applicants as passed_count' => fn (Builder $q) => $q->where('decision', 'passed')])
            ->orderBy('unit_id')->orderBy('name')->get()
            ->filter(fn (PpdbWave $w): bool => in_array(
                $w->publicStatus((int) $w->getAttribute('passed_count'), $today),
                [PpdbWave::STATUS_OPEN, PpdbWave::STATUS_UPCOMING],
                true,
            ))
            ->values();
    }

    public function isOpen(PpdbWave $wave): bool
    {
        $passed = PpdbApplicant::query()->where('ppdb_wave_id', $wave->id)->where('decision', 'passed')->count();

        return $wave->publicStatus($passed, $this->today()) === PpdbWave::STATUS_OPEN;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(AppTimezone::name())->startOfDay();
    }

    public function deleteWave(PpdbWave $wave, User $actor): void
    {
        if ($wave->applicants()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['wave' => 'Gelombang sudah memiliki pendaftar sehingga tidak dapat dihapus. Tutup gelombang untuk menghentikan pendaftaran baru.']);
        }
        $this->audit->record('ppdb.wave_deleted', $wave, $wave->only(['name', 'unit_id']), null, $actor->id);
        $wave->delete();
    }

    /**
     * @param  array<string, mixed>  $data  isian form pendaftar (sudah divalidasi)
     */
    public function saveApplicant(?PpdbApplicant $applicant, array $data, ?UploadedFile $photo, User $actor): PpdbApplicant
    {
        if ($applicant?->status === PpdbApplicant::CONVERTED) {
            throw ValidationException::withMessages(['name' => 'Pendaftar ini sudah menjadi siswa. Ubah datanya di menu Siswa.']);
        }
        $wave = PpdbWave::query()->with(['unit', 'academicYear'])->findOrFail((int) $data['ppdb_wave_id']);
        if ($applicant === null && $wave->hasAcademicYearStarted()) {
            throw ValidationException::withMessages(['ppdb_wave_id' => 'Tahun ajaran sudah dimulai. Silakan mendaftar pada tahun ajaran berikutnya.']);
        }
        if ($applicant !== null && $applicant->ppdb_wave_id !== $wave->id && $applicant->unit_id !== $wave->unit_id) {
            throw ValidationException::withMessages(['ppdb_wave_id' => 'Gelombang pengganti harus di unit yang sama.']);
        }
        $birthDate = isset($data['birth_date']) && $data['birth_date'] !== '' ? CarbonImmutable::parse((string) $data['birth_date'], AppTimezone::name()) : null;
        if ($applicant === null || $applicant->ppdb_wave_id !== $wave->id || $applicant->birth_date?->toDateString() !== $birthDate?->toDateString()) {
            $wave->assertEligibleAge($birthDate);
        }

        $path = $photo !== null ? Storage::disk('local')->putFile(self::PHOTO_DIR, $photo) : false;

        return DB::transaction(function () use ($applicant, $data, $wave, $path, $actor): PpdbApplicant {
            $isNew = $applicant === null;
            PpdbWave::query()->whereIn('id', [$wave->id, $applicant->ppdb_wave_id ?? $wave->id])->orderBy('id')->lockForUpdate()->get();
            $wave->loadMissing('academicYear');
            if ($isNew && $wave->hasAcademicYearStarted()) {
                throw ValidationException::withMessages(['ppdb_wave_id' => 'Tahun ajaran sudah dimulai. Silakan mendaftar pada tahun ajaran berikutnya.']);
            }
            if ($applicant !== null) {
                $applicant = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
                if ($applicant->ppdb_wave_id !== $wave->id && ($applicant->selection_session_id !== null || $applicant->disqualified_at !== null || ($applicant->wave->flow === PpdbFlow::Staged && $applicant->entranceBill()->exists()))) {
                    throw ValidationException::withMessages(['ppdb_wave_id' => 'Pendaftaran dengan riwayat sesi, gugur, atau uang pangkal tidak dapat dipindahkan ke gelombang lain.']);
                }
            }
            $applicant ??= new PpdbApplicant(['created_by' => $actor->id]);
            $number = trim((string) ($data['registration_number'] ?? ''));
            unset($data['registration_number']);

            $old = $applicant->photo_path;
            $applicant->fill([...$data, 'unit_id' => $wave->unit_id]);
            if ($path !== false) {
                $applicant->photo_path = $path;
            }
            if ($number !== '') {
                $applicant->registration_number = mb_strtoupper($number);
            } elseif ($isNew) {
                $applicant->registration_number = $this->nextNumber($wave);
            }
            if ($isNew) {
                // Gelombang tanpa biaya formulir langsung lunas administrasi.
                $applicant->status = $wave->form_fee === 0 ? PpdbApplicant::PAID : PpdbApplicant::REGISTERED;
            }
            $applicant->save();

            if ($path !== false && $old !== null) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }
            $this->audit->record($isNew ? 'ppdb.applicant_created' : 'ppdb.applicant_updated', $applicant, null, ['registration_number' => $applicant->registration_number, 'name' => $applicant->name], $actor->id);

            return $applicant;
        });
    }

    /**
     * Pendaftaran mandiri dari situs publik (ADR-039). Gelombang dikunci lalu diperiksa ulang di dalam
     * transaksi, agar pendaftaran tidak lolos tepat saat kuota penuh atau batas tanggal lewat.
     *
     * @param  array<string, mixed>  $data  isian formulir publik (sudah divalidasi)
     * @param  array<string, UploadedFile>  $documents  berkas persyaratan per nama persyaratan (ADR-040/045, sudah divalidasi)
     * @return array{applicant: PpdbApplicant, account: array{username: string, password: string|null}|null, student_account: array{username: string, password: string}} account = akun portal wali yang dibuat (ADR-045); password null = nomor HP sudah punya akun. student_account = akun masuk siswa (ADR-047)
     */
    public function registerOnline(array $data, ?UploadedFile $photo, array $documents = []): array
    {
        $disk = Storage::disk('local');
        $path = $photo !== null ? $disk->putFile(self::PHOTO_DIR, $photo) : false;
        $stored = [];

        try {
            foreach ($documents as $requirement => $file) {
                $docPath = $disk->putFile(self::DOCUMENT_DIR, $file);
                if ($docPath === false) {
                    throw ValidationException::withMessages(['documents' => 'Berkas persyaratan gagal disimpan. Coba kirim ulang.']);
                }
                $stored[] = [
                    'requirement' => mb_substr((string) $requirement, 0, 100),
                    'path' => $docPath,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                    'mime_type' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                ];
            }

            return DB::transaction(function () use ($data, $path, $stored): array {
                $wave = PpdbWave::query()->with(['unit', 'academicYear'])->whereKey((int) $data['ppdb_wave_id'])->lockForUpdate()->first();
                if ($wave === null || ! $this->isOpen($wave)) {
                    throw ValidationException::withMessages(['ppdb_wave_id' => 'Pendaftaran untuk gelombang ini sudah ditutup.']);
                }
                if ($wave->hasAcademicYearStarted()) {
                    throw ValidationException::withMessages(['ppdb_wave_id' => 'Tahun ajaran sudah dimulai. Silakan mendaftar pada tahun ajaran berikutnya.']);
                }
                $wave->assertEligibleAge(isset($data['birth_date']) ? CarbonImmutable::parse((string) $data['birth_date'], AppTimezone::name()) : null);
                if ($wave->flow === PpdbFlow::Staged && $stored !== []) {
                    throw ValidationException::withMessages(['documents' => 'Persyaratan berkas pada gelombang bertahap hanya dapat diunggah setelah uang pangkal lunas.']);
                }

                $name = (string) preg_replace('/\s+/', ' ', trim((string) $data['name']));
                $duplicate = PpdbApplicant::query()->where('ppdb_wave_id', $wave->id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->whereDate('birth_date', (string) $data['birth_date'])
                    ->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['name' => 'Calon siswa dengan nama dan tanggal lahir ini sudah terdaftar di gelombang ini. Hubungi panitia PPDB bila lupa nomor pendaftaran.']);
                }

                $applicant = new PpdbApplicant;
                $applicant->fill([...array_intersect_key($data, array_flip($applicant->getFillable())), 'name' => $name, 'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id]);
                $applicant->forceFill([
                    'registration_number' => $this->nextNumber($wave),
                    'status' => $wave->form_fee === 0 ? PpdbApplicant::PAID : PpdbApplicant::REGISTERED,
                    'source' => PpdbApplicant::SOURCE_ONLINE,
                    'photo_path' => $path !== false ? $path : null,
                    'created_by' => null,
                ])->save();
                foreach ($stored as $doc) {
                    $applicant->documents()->create($doc);
                }

                $account = $this->createGuardianAccount($applicant);
                $studentAccount = $this->createStudentAccount($applicant);

                $this->audit->record('ppdb.applicant_registered_online', $applicant, null, ['registration_number' => $applicant->registration_number, 'name' => $applicant->name, 'documents' => count($stored)]);

                return ['applicant' => $applicant->setRelation('wave', $wave), 'account' => $account, 'student_account' => $studentAccount];
            });
        } catch (\Throwable $e) {
            $disk->delete([...($path !== false ? [$path] : []), ...array_column($stored, 'path')]);
            throw $e;
        }
    }

    /**
     * Arsipkan pendaftar (soft delete, ADR-067 butir 4). Hanya diizinkan bila belum menjadi siswa
     * dan tidak ada uang yang benar-benar diterima. Tagihan aktif dan order pending dibatalkan otomatis;
     * riwayat tagihan/order dan berkas di disk tetap tersimpan.
     */
    public function deleteApplicant(PpdbApplicant $applicant, string $reason, User $actor): void
    {
        DB::transaction(function () use ($applicant, $reason, $actor): void {
            PpdbWave::query()->whereKey($applicant->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $locked = PpdbApplicant::withTrashed()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

            if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $locked->unit_id)) {
                throw new AuthorizationException('Anda tidak berhak menghapus pendaftar di unit ini.');
            }

            $trimmed = trim($reason);
            if ($trimmed === '' || mb_strlen($trimmed) > 1000) {
                throw ValidationException::withMessages(['reason' => 'Alasan penghapusan pendaftar wajib diisi (maksimal 1000 karakter).']);
            }

            if ($locked->trashed()) {
                return;
            }

            $bills = PpdbEntranceBill::query()
                ->where('ppdb_applicant_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $orders = PaymentOrder::query()
                ->where('ppdb_applicant_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $blocked = $this->archiveBlockedReasonWithCollections(
                $locked,
                $bills,
                $orders,
            );
            if ($blocked !== null) {
                throw ValidationException::withMessages(['applicant' => $blocked]);
            }

            $entranceBillService = app(PpdbEntranceBillService::class);
            $voidedOrderIds = [];
            foreach ($bills as $bill) {
                if (! $bill->isVoided()) {
                    $billOrders = $orders->filter(static fn (PaymentOrder $o): bool => $o->purpose === PaymentOrderPurpose::PpdbEntranceFee && $o->ppdb_entrance_bill_id === $bill->id)->values();
                    $entranceBillService->voidLockedBill($locked, $bill, $billOrders, $trimmed, $actor);
                    foreach ($billOrders as $bo) {
                        $voidedOrderIds[$bo->id] = true;
                    }
                }
            }

            foreach ($orders as $order) {
                if ($order->status === PaymentOrderStatus::Pending && ! isset($voidedOrderIds[$order->id])) {
                    $order->forceFill(['status' => PaymentOrderStatus::Cancelled])->save();
                    $this->audit->record(
                        'payment_order.cancelled',
                        $order,
                        ['status' => PaymentOrderStatus::Pending->value],
                        [
                            'status' => PaymentOrderStatus::Cancelled->value,
                            'reason' => $trimmed,
                            'ppdb_applicant_id' => $locked->id,
                        ],
                        $actor->id,
                    );
                }
            }

            $studentUserId = $locked->user_id;
            if ($studentUserId !== null) {
                $locked->forceFill(['user_id' => null])->save();
                $this->deactivateOrphanApplicantUser($studentUserId, $locked->id);
            }

            $this->deactivateOrphanGuardianAccount($locked, $studentUserId);

            $before = [
                'registration_number' => $locked->registration_number,
                'name' => $locked->name,
                'status' => $locked->status,
                'decision' => $locked->decision,
            ];
            $locked->forceFill([
                'deleted_by' => $actor->id,
                'delete_reason' => $trimmed,
            ])->save();
            $locked->delete();

            $this->audit->record(
                'ppdb.applicant_archived',
                $locked,
                $before,
                [
                    'deleted_at' => $locked->deleted_at?->toIso8601String(),
                    'deleted_by' => $actor->id,
                    'delete_reason' => $trimmed,
                ],
                $actor->id,
            );
        });
    }

    private function deactivateOrphanApplicantUser(int $userId, int $applicantId): void
    {
        $user = User::withTrashed()->whereKey($userId)->lockForUpdate()->first();
        if (! $user instanceof User) {
            return;
        }

        $usedElsewhere = Student::withTrashed()->where('user_id', $user->id)->exists()
            || Guardian::withTrashed()->where('user_id', $user->id)->exists()
            || StaffProfile::query()->where('user_id', $user->id)->exists()
            || PpdbApplicant::withTrashed()->where('id', '!=', $applicantId)->where('user_id', $user->id)->exists()
            || $user->roles()->where('name', '!=', Role::Student->value)->exists();

        if ($usedElsewhere) {
            return;
        }

        $user->forceFill([
            'is_active' => false,
            'username' => null,
            'phone' => null,
            'email' => null,
        ])->save();
    }

    private function deactivateOrphanGuardianAccount(PpdbApplicant $archivedApplicant, ?int $alreadyHandledUserId): void
    {
        $phone = self::normalizedGuardianPhone($archivedApplicant);
        if ($phone === null) {
            return;
        }

        $guardianUser = User::withTrashed()
            ->where(fn (Builder $q) => $q->where('phone', $phone)->orWhere('username', $phone))
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (! $guardianUser instanceof User || $guardianUser->id === $alreadyHandledUserId) {
            return;
        }

        $guardian = $guardianUser->guardian()->withTrashed()->first();
        $hasOtherApplicant = PpdbApplicant::query()
            ->where('id', '!=', $archivedApplicant->id)
            ->whereNull('student_id')
            ->where(fn (Builder $q) => $q->whereNotNull('parent_phone')->orWhereNotNull('guardian_phone'))
            ->get(['id', 'guardian_type', 'parent_phone', 'guardian_phone'])
            ->contains(static fn (PpdbApplicant $other): bool => self::normalizedGuardianPhone($other) === $phone);

        $usedElsewhere = StaffProfile::query()->where('user_id', $guardianUser->id)->exists()
            || $guardianUser->roles()->where('name', '!=', Role::Guardian->value)->exists()
            || $hasOtherApplicant
            || ($guardian !== null && (
                DB::table('guardian_student')->where('guardian_id', $guardian->id)->exists()
                || PaymentOrder::query()->where('guardian_id', $guardian->id)->exists()
                || DB::table('transfer_proofs')->where('guardian_id', $guardian->id)->exists()
            ));

        if ($usedElsewhere) {
            return;
        }

        $guardianUser->forceFill([
            'is_active' => false,
            'username' => null,
            'phone' => null,
            'email' => null,
        ])->save();

        if ($guardian !== null && ! $guardian->trashed()) {
            $guardian->delete();
        }
    }

    /**
     * Kasir PPDB: terima biaya formulir, catat ke Buku Kas Umum unit (pos sistem "Pendaftaran PPDB").
     */
    public function pay(PpdbApplicant $applicant, int $cashBoxId, User $actor): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $cashBoxId, $actor): PpdbApplicant {
            $locked = PpdbApplicant::query()->with('wave.academicYear')->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $locked->assertNotDisqualified();
            $locked->assertNotExpired();
            if ($locked->status !== PpdbApplicant::REGISTERED) {
                throw ValidationException::withMessages(['applicant' => 'Biaya formulir pendaftar ini sudah lunas.']);
            }
            if (PaymentOrder::query()->where('ppdb_applicant_id', $locked->id)
                ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
                ->where('status', PaymentOrderStatus::Paid->value)->exists()) {
                throw ValidationException::withMessages(['applicant' => 'Dana online sudah tercatat dan menunggu tindak lanjut panitia. Jangan menerima pembayaran kedua.']);
            }
            $fee = $locked->wave->form_fee;
            $now = CarbonImmutable::now(AppTimezone::name());
            $locked->forceFill(['status' => PpdbApplicant::PAID, 'fee_amount' => $fee, 'fee_paid_at' => $now, 'fee_received_by' => $actor->id])->save();

            if ($fee > 0) {
                $this->ledger->record([
                    'unit_id' => $locked->unit_id,
                    'entry_date' => $now->toDateString(),
                    'cash_account_id' => $this->ledger->systemAccount($locked->unit_id, self::SOURCE, 'Pendaftaran PPDB', 'in')->id,
                    'amount' => $fee,
                    'cash_box_id' => $cashBoxId,
                    'reference_no' => 'PPDB-'.$locked->registration_number,
                    'counterparty' => $locked->name,
                    'description' => app(CashEntryDescriber::class)->forPpdbFee($locked->wave->name, $locked->registration_number, $locked->name, self::cashierMethodLabel($cashBoxId)),
                    'source_type' => self::SOURCE,
                    'source_id' => $locked->id,
                ], $actor);
            }
            $this->audit->record('ppdb.fee_paid', $locked, null, ['amount' => $fee, 'cash_box_id' => $cashBoxId], $actor->id);
            $this->cancelPendingFeeOrders($locked, $actor);

            app(PpdbPortalService::class)->notifyApplicantAndGuardian($locked, new PpdbStatusNotification(
                titleText: 'Biaya Formulir PPDB Lunas',
                bodyText: "Biaya formulir PPDB ananda {$locked->name} ({$locked->wave->name}) sebesar ".Money::format($fee).' telah lunas.',
                targetUrl: '/siswa/tagihan',
                tagKey: "ppdb-fee-paid-{$locked->id}",
                notificationCategory: NotificationCategory::Billing,
            ));

            return $locked;
        });
    }

    /**
     * Formulir lunas di kasir: order Midtrans formulir yang masih menunggu dibatalkan
     * agar tombol bayar online hilang dan tidak ada pembayaran kedua. Bila Midtrans
     * tetap melaporkan lunas, pemroses webhook menandainya overpaid untuk ditinjau.
     * Dipanggil di dalam transaksi setelah baris pendaftar dikunci (urutan kunci applicant → order).
     */
    private function cancelPendingFeeOrders(PpdbApplicant $applicant, User $actor): void
    {
        PaymentOrder::query()
            ->where('ppdb_applicant_id', $applicant->id)
            ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
            ->where('status', PaymentOrderStatus::Pending->value)
            ->lockForUpdate()
            ->get()
            ->each(function (PaymentOrder $order) use ($actor): void {
                $order->forceFill(['status' => PaymentOrderStatus::Cancelled])->save();
                $this->audit->record('payment_order.cancelled', $order, ['status' => PaymentOrderStatus::Pending->value], [
                    'status' => PaymentOrderStatus::Cancelled->value,
                    'reason' => 'ppdb_fee_paid_cash',
                ], $actor->id);
            });
    }

    /**
     * Pembayaran biaya formulir PPDB lewat Midtrans (ADR-041): catat ke Buku Kas unit (rekening bank),
     * status lunas tanpa petugas kasir. Idempoten untuk order yang sama; bila kasir sudah menerima
     * tunai lebih dulu, mengembalikan 'overpaid' tanpa mencatat kas ganda.
     */
    public function payByGateway(PpdbApplicant $applicant, PaymentOrder $order): string
    {
        return DB::transaction(function () use ($applicant, $order): string {
            $locked = PpdbApplicant::withTrashed()->with('wave')->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

            $alreadyRecorded = CashEntry::query()
                ->where('source_type', self::SOURCE)
                ->where('source_id', $locked->id)
                ->where('reference_no', $order->order_id)
                ->exists();

            if ($alreadyRecorded) {
                return 'duplicate';
            }

            if ($locked->trashed() || $locked->status !== PpdbApplicant::REGISTERED) {
                return 'overpaid';
            }

            $now = $this->gatewayPaidAt($order);
            $amount = $order->gross_amount;
            $expiredPayment = $locked->wave->hasAcademicYearStartedAt($now);

            if (! $expiredPayment) {
                $locked->forceFill([
                    'status' => PpdbApplicant::PAID,
                    'fee_amount' => $amount,
                    'fee_paid_at' => $now,
                    'fee_received_by' => null,
                ])->save();
            }

            if ($amount > 0) {
                $this->ledger->record([
                    'unit_id' => $locked->unit_id,
                    'entry_date' => $now->toDateString(),
                    'cash_account_id' => $this->ledger->systemAccount($locked->unit_id, self::SOURCE, 'Pendaftaran PPDB', 'in')->id,
                    'amount' => $amount,
                    'cash_box_id' => $this->cashBoxes->resolveForChannel(
                        $locked->unit_id,
                        $channel = MidtransChannel::fromStatus($order->last_status_payload ?? []),
                        'bank',
                    )->id,
                    'reference_no' => $order->order_id,
                    'counterparty' => $locked->name,
                    'description' => app(CashEntryDescriber::class)->forPpdbFee(
                        $locked->wave->name,
                        $locked->registration_number,
                        $locked->name,
                        $channel !== null ? 'Midtrans · '.MidtransChannel::label($channel) : 'Midtrans',
                    ),
                    'source_type' => self::SOURCE,
                    'source_id' => $locked->id,
                ], null);
            }

            $this->audit->record('ppdb.fee_paid_gateway', $locked, null, [
                'amount' => $amount,
                'cash_box' => 'bank',
                'order_id' => $order->order_id,
            ]);

            if ($expiredPayment) {
                $this->audit->record('ppdb.payment_after_expiry', $locked, null, ['payment_order_id' => $order->id, 'paid_at' => $now]);

                return 'expired_payment';
            }

            app(PpdbPortalService::class)->notifyApplicantAndGuardian($locked, new PpdbStatusNotification(
                titleText: 'Biaya Formulir PPDB Lunas',
                bodyText: "Biaya formulir PPDB ananda {$locked->name} ({$locked->wave->name}) sebesar ".Money::format($amount).' telah lunas.',
                targetUrl: '/siswa/tagihan',
                tagKey: "ppdb-fee-paid-{$locked->id}-{$order->order_id}",
                notificationCategory: NotificationCategory::Billing,
            ));

            return 'paid';
        });
    }

    private function gatewayPaidAt(PaymentOrder $order): CarbonImmutable
    {
        $payload = $order->last_status_payload ?? [];
        $key = ($payload['transaction_status'] ?? null) === 'capture' ? 'transaction_time' : 'settlement_time';
        $value = $payload[$key] ?? null;
        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d H:i:s')) {
            $paidAt = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $value, 'Asia/Jakarta');
            if ($paidAt instanceof CarbonImmutable && $paidAt->format('Y-m-d H:i:s') === $value && $paidAt->lte(CarbonImmutable::now())) {
                return $paidAt->setTimezone(AppTimezone::name());
            }
        }

        return CarbonImmutable::now(AppTimezone::name());
    }

    public function cancelPayment(PpdbApplicant $applicant, string $reason, User $actor): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $reason, $actor): PpdbApplicant {
            $locked = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PpdbApplicant::PAID || $locked->fee_paid_at === null) {
                throw ValidationException::withMessages(['reason' => 'Hanya pembayaran yang belum dikonversi menjadi siswa yang bisa dibatalkan.']);
            }
            $paidViaGateway = $locked->fee_received_by === null
                || $locked->paymentOrders()->where('purpose', PaymentOrderPurpose::PpdbFee->value)->where('status', PaymentOrderStatus::Paid->value)->exists();
            if ($paidViaGateway) {
                throw ValidationException::withMessages([
                    'reason' => 'Pembayaran formulir melalui Midtrans tidak dapat dibatalkan dari kasir. Lakukan pengembalian dana melalui dasbor Midtrans.',
                ]);
            }
            $entry = CashEntry::query()->where('source_type', self::SOURCE)->where('source_id', $locked->id)->whereNull('reverses_entry_id')
                ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
                ->latest('id')->first();
            if ($entry !== null) {
                $this->ledger->reverse($entry, 'Batal bayar formulir PPDB: '.$reason, $actor, allowNegative: true);
            }
            $locked->forceFill(['status' => PpdbApplicant::REGISTERED, 'fee_amount' => 0, 'fee_paid_at' => null, 'fee_received_by' => null])->save();
            $this->audit->record('ppdb.fee_cancelled', $locked, null, ['reason' => $reason], $actor->id);

            return $locked;
        });
    }

    public function score(PpdbApplicant $applicant, ?int $academic, ?int $interview, string $decision, ?string $note, User $actor): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $academic, $interview, $decision, $note, $actor): PpdbApplicant {
            $wave = PpdbWave::query()->whereKey($applicant->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $locked = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('wave', $wave);
            if (! UnitScope::allows($actor, $locked->unit_id)) {
                throw new AuthorizationException('Anda tidak berhak menilai pendaftar di unit ini.');
            }
            $locked->assertNotDisqualified();
            if ($locked->status === PpdbApplicant::CONVERTED) {
                throw ValidationException::withMessages(['decision' => 'Pendaftar sudah menjadi siswa; nilai seleksi tidak bisa diubah.']);
            }
            $staged = $wave->flow === PpdbFlow::Staged;
            $wasAnnounced = $locked->isResultAnnounced();
            if ($wasAnnounced && $staged && $decision === 'pending') {
                throw ValidationException::withMessages(['decision' => 'Hasil sudah diumumkan ke pendaftar; keputusan tidak dapat dikembalikan ke "Belum dinilai".']);
            }
            // ADR-060: di alur bertahap keputusan Lulus/Tidak lulus langsung diumumkan per pendaftar.
            $announcingNow = $staged && ! $wasAnnounced && $decision !== 'pending';
            if ($announcingNow && $decision === 'passed' && ! $locked->isPaid()) {
                throw ValidationException::withMessages(['decision' => "{$locked->name} belum melunasi biaya formulir."]);
            }
            $decisionChangedAfterAnnounce = $wasAnnounced && $locked->decision !== $decision;
            if ($decisionChangedAfterAnnounce && $staged && ($locked->entranceBill()->whereNotNull('paid_at')->exists() || $locked->paymentOrders()->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)->exists())) {
                throw ValidationException::withMessages(['decision' => 'Keputusan tidak dapat diubah setelah ada order atau pelunasan uang pangkal. Hubungi penanggung jawab keuangan.']);
            }
            if ($decisionChangedAfterAnnounce && ($note === null || trim($note) === '')) {
                throw ValidationException::withMessages(['decision_note' => 'Alasan perubahan keputusan wajib diisi setelah hasil diumumkan.']);
            }
            if ($decision === 'passed' && $locked->decision !== 'passed') {
                $passed = PpdbApplicant::query()->where('ppdb_wave_id', $wave->id)->where('decision', 'passed')->whereNull('disqualified_at')->count();
                if ($passed >= $wave->quota) {
                    throw ValidationException::withMessages(['decision' => "Kuota gelombang {$wave->name} ({$wave->quota} siswa) sudah penuh."]);
                }
            }
            $before = $locked->only(['academic_score', 'interview_score', 'decision', 'decision_note']);
            $locked->forceFill([
                'academic_score' => $academic, 'interview_score' => $interview, 'decision' => $decision,
                'decision_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();
            $this->audit->record(
                $decisionChangedAfterAnnounce ? 'ppdb.decision_changed' : 'ppdb.scored',
                $locked,
                $before,
                $locked->only(['academic_score', 'interview_score', 'decision', 'decision_note']),
                $actor->id,
            );

            $perApplicant = $staged && ! $wave->isAnnounced();
            if ($announcingNow || ($perApplicant && $decisionChangedAfterAnnounce && $decision === 'passed')) {
                // Koreksi ke Lulus dihitung sebagai pengumuman baru agar tenggat uang pangkal tetap satu bulan penuh.
                $locked->forceFill(['result_announced_at' => CarbonImmutable::now(AppTimezone::name())])->save();
                $this->audit->record('ppdb.result_announced', $locked, null, [
                    'decision' => $decision,
                    'result_announced_at' => $locked->result_announced_at?->toIso8601String(),
                ], $actor->id);
            }
            if ($decision === 'passed' && ($announcingNow || $decisionChangedAfterAnnounce)) {
                $perApplicant
                    ? app(PpdbEntranceBillService::class)->issueForApplicant($wave, $locked, $actor)
                    : app(PpdbEntranceBillService::class)->issueForWave($wave, $actor);
            }

            if ($announcingNow) {
                app(PpdbPortalService::class)->notifyApplicantAndGuardian($locked->loadMissing(['user', 'student.guardians.user']), new PpdbStatusNotification(
                    titleText: 'Hasil Seleksi PPDB Diumumkan',
                    bodyText: "Hasil seleksi {$wave->name} untuk ananda {$locked->name} sudah diumumkan. Buka portal untuk melihatnya.",
                    targetUrl: '/siswa/pengumuman',
                    tagKey: "ppdb-result-{$locked->id}",
                ));
            } elseif ($decisionChangedAfterAnnounce) {
                app(PpdbPortalService::class)->notifyApplicantAndGuardian($locked, new PpdbStatusNotification(
                    titleText: 'Pembaruan Hasil Seleksi PPDB',
                    bodyText: "Hasil seleksi {$wave->name} untuk ananda {$locked->name} telah diperbarui panitia.",
                    targetUrl: '/siswa/pengumuman',
                    tagKey: "ppdb-decision-changed-{$locked->id}",
                ));
            }

            return $locked;
        });
    }

    /**
     * Kembalikan keputusan seleksi ke "Belum dinilai" (pengecualian terbatas ADR-060, ADR-067 butir 3).
     * Hanya diizinkan bila tidak ada tagihan daftar ulang aktif, order uang pangkal pending/paid,
     * maupun pembayaran uang pangkal. Mengikuti urutan kunci wave → applicant.
     */
    public function resetDecision(PpdbApplicant $applicant, string $reason, User $actor): PpdbApplicant
    {
        return DB::transaction(function () use ($applicant, $reason, $actor): PpdbApplicant {
            $wave = PpdbWave::query()->whereKey($applicant->ppdb_wave_id)->lockForUpdate()->firstOrFail();
            $locked = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('wave', $wave);

            if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $locked->unit_id)) {
                throw new AuthorizationException('Anda tidak berhak mengubah keputusan pendaftar di unit ini.');
            }

            $trimmed = trim($reason);
            if ($trimmed === '' || mb_strlen($trimmed) > 1000) {
                throw ValidationException::withMessages(['reason' => 'Alasan pengembalian keputusan wajib diisi (maksimal 1000 karakter).']);
            }

            $blocked = $this->resetDecisionBlockedReason($locked);
            if ($blocked !== null) {
                throw ValidationException::withMessages(['applicant' => $blocked]);
            }

            if ($locked->decision === 'pending' && $locked->result_announced_at === null) {
                return $locked;
            }

            $before = $locked->only(['decision', 'result_announced_at', 'decision_note']);
            $locked->forceFill([
                'decision' => 'pending',
                'result_announced_at' => null,
                'decision_note' => null,
            ])->save();

            $this->audit->record(
                'ppdb.decision_reset',
                $locked,
                $before,
                [
                    'decision' => 'pending',
                    'result_announced_at' => null,
                    'decision_note' => null,
                    'reason' => $trimmed,
                ],
                $actor->id,
            );

            return $locked;
        });
    }

    /**
     * Hitung alasan mengapa keputusan pendaftar tidak dapat dikembalikan ke Belum dinilai (satu sumber kebenaran server & UI).
     */
    public function resetDecisionBlockedReason(PpdbApplicant $applicant, bool $forUi = false, ?bool $hasActiveEntranceCash = null): ?string
    {
        if ($applicant->disqualified_at !== null) {
            return 'Pendaftaran ini sudah gugur. Silakan membuat pendaftaran baru.';
        }

        if ($applicant->status === PpdbApplicant::CONVERTED) {
            return 'Pendaftar yang sudah menjadi siswa tidak dapat dikembalikan ke "Belum dinilai".';
        }

        $applicant->loadMissing('wave');
        if ($applicant->wave->flow !== PpdbFlow::Staged || $applicant->wave->isAnnounced()) {
            return 'Hasil gelombang ini diumumkan serentak; keputusan tidak dapat dikembalikan per pendaftar.';
        }

        $hasActiveBill = $applicant->relationLoaded('entranceBill')
            ? $applicant->entranceBill !== null
            : $applicant->entranceBill()->exists();
        if ($hasActiveBill) {
            return 'Batalkan tagihan daftar ulang yang aktif terlebih dahulu sebelum mengembalikan keputusan.';
        }

        $hasBlockingOrder = $applicant->relationLoaded('paymentOrders')
            ? $applicant->paymentOrders->contains(static fn (PaymentOrder $o): bool => $o->purpose === PaymentOrderPurpose::PpdbEntranceFee
                && in_array($o->status, [PaymentOrderStatus::Pending, PaymentOrderStatus::Paid], true))
            : $applicant->paymentOrders()
                ->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)
                ->whereIn('status', [PaymentOrderStatus::Pending->value, PaymentOrderStatus::Paid->value])
                ->exists();
        if ($hasBlockingOrder) {
            return 'Pendaftar masih memiliki order pembayaran uang pangkal berstatus menunggu atau lunas.';
        }

        $bills = $applicant->relationLoaded('entranceBills') ? $applicant->entranceBills : $applicant->entranceBills()->get();
        $hasPaidBill = $bills->contains(static fn (PpdbEntranceBill $b): bool => $b->paid_at !== null);
        $billIds = $bills->pluck('id')->all();
        $activeEntranceCash = $hasActiveEntranceCash ?? ($billIds !== [] && CashEntry::query()
            ->whereIn('source_type', ['ppdb_entrance_fee', 'ppdb_first_month_spp'])
            ->whereIn('source_id', $billIds)
            ->whereNull('reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
            ->exists());
        if ($hasPaidBill || $activeEntranceCash) {
            return 'Pendaftar sudah memiliki pembayaran uang pangkal sehingga keputusan tidak dapat dikembalikan.';
        }

        if ($forUi && $applicant->decision === 'pending' && $applicant->result_announced_at === null) {
            return 'Keputusan pendaftar saat ini masih Belum dinilai.';
        }

        return null;
    }

    /**
     * Hitung alasan mengapa pendaftar tidak dapat diarsipkan (satu sumber kebenaran server & UI).
     */
    public function archiveBlockedReason(PpdbApplicant $applicant, ?bool $hasActiveFeeCash = null, ?bool $hasActiveEntranceCash = null): ?string
    {
        $bills = $applicant->relationLoaded('entranceBills') ? $applicant->entranceBills : $applicant->entranceBills()->get();
        $orders = $applicant->relationLoaded('paymentOrders') ? $applicant->paymentOrders : $applicant->paymentOrders()->get();

        return $this->archiveBlockedReasonWithCollections($applicant, $bills, $orders, $hasActiveFeeCash, $hasActiveEntranceCash);
    }

    /**
     * @param  Collection<int, PpdbEntranceBill>  $bills
     * @param  Collection<int, PaymentOrder>  $orders
     */
    private function archiveBlockedReasonWithCollections(
        PpdbApplicant $applicant,
        Collection $bills,
        Collection $orders,
        ?bool $hasActiveFeeCash = null,
        ?bool $hasActiveEntranceCash = null,
    ): ?string {
        if ($applicant->status === PpdbApplicant::CONVERTED || $applicant->student_id !== null) {
            return 'Pendaftar yang sudah menjadi siswa tidak dapat dihapus.';
        }

        $hasPaidBill = $bills->contains(static fn (PpdbEntranceBill $b): bool => $b->paid_at !== null || $b->cash_entry_id !== null || $b->payment_order_id !== null);
        $hasPaidOrder = $orders->contains(static fn (PaymentOrder $o): bool => $o->status === PaymentOrderStatus::Paid);
        $hasPaidFee = $applicant->fee_paid_at !== null
            || ($applicant->status === PpdbApplicant::PAID && $applicant->fee_amount > 0)
            || $applicant->fee_received_by !== null;

        $billIds = $bills->pluck('id')->all();
        $activeFeeCash = $hasActiveFeeCash ?? CashEntry::query()
            ->where('source_type', self::SOURCE)
            ->where('source_id', $applicant->id)
            ->whereNull('reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
            ->exists();
        $activeEntranceCash = $hasActiveEntranceCash ?? ($billIds !== [] && CashEntry::query()
            ->whereIn('source_type', ['ppdb_entrance_fee', 'ppdb_first_month_spp'])
            ->whereIn('source_id', $billIds)
            ->whereNull('reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->from('cash_entries as r')->whereColumn('r.reverses_entry_id', 'cash_entries.id'))
            ->exists());

        if ($hasPaidBill || $hasPaidOrder || $hasPaidFee || $activeFeeCash || $activeEntranceCash) {
            return 'Pendaftar sudah memiliki pembayaran atau uang masuk yang diterima sehingga tidak dapat dihapus. Gunakan opsi Gugurkan atau lakukan tinjauan keuangan terlebih dahulu.';
        }

        return null;
    }

    /**
     * Keputusan massal dari layar Seleksi & Penerimaan (ADR-060 butir 4): semua atau tidak sama sekali.
     * Nilai yang sudah ada dipertahankan; kuota diperiksa berurutan di bawah kunci gelombang yang sama.
     *
     * @param  list<int>  $ids
     */
    public function decideMany(array $ids, string $decision, ?string $note, User $actor): int
    {
        if (! in_array($decision, ['passed', 'failed'], true)) {
            throw ValidationException::withMessages(['decision' => 'Pilih Lulus atau Tidak lulus.']);
        }

        return DB::transaction(function () use ($ids, $decision, $note, $actor): int {
            $applicants = PpdbApplicant::query()->with('wave')->whereKey($ids)->orderBy('id')->get();
            if ($applicants->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['applicant_ids' => 'Sebagian pendaftar tidak ditemukan.']);
            }
            // Kunci gelombang lebih dulu dengan urutan tetap, sama seperti alur lain.
            PpdbWave::query()->whereKey($applicants->pluck('ppdb_wave_id')->unique()->sort()->values()->all())
                ->orderBy('id')->lockForUpdate()->get();
            $changed = 0;
            foreach ($applicants as $applicant) {
                // Keputusan sama dilewati, kecuali di alur bertahap yang belum diumumkan: simpan ulang = umumkan.
                if ($applicant->decision === $decision && ($applicant->wave->flow !== PpdbFlow::Staged || $applicant->isResultAnnounced())) {
                    continue;
                }
                try {
                    $this->score($applicant, $applicant->academic_score, $applicant->interview_score, $decision, $note ?? $applicant->decision_note, $actor);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        'applicant_ids' => "{$applicant->name} ({$applicant->registration_number}): ".collect($e->errors())->flatten()->first(),
                    ]);
                }
                $changed++;
            }

            return $changed;
        });
    }

    /**
     * Konversi pendaftar lulus + lunas menjadi siswa aktif (NIS = nomor pendaftaran), lengkap dengan akun wali.
     *
     * @param  list<int>  $ids
     * @return array{converted: int, new_guardian_accounts: int}
     */
    public function convert(array $ids, ?int $classroomId, User $actor): array
    {
        $applicants = PpdbApplicant::query()->with('wave.academicYear')->whereIn('id', $ids)->orderBy('id')->get();
        if ($applicants->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['applicant_ids' => 'Pilih pendaftar yang akan dikonversi.']);
        }
        foreach ($applicants as $a) {
            $a->assertNotDisqualified();
            $a->assertNotExpired();
            if ($a->status === PpdbApplicant::CONVERTED) {
                throw ValidationException::withMessages(['applicant_ids' => "{$a->name} sudah menjadi siswa."]);
            }
            if ($a->decision !== 'passed' || $a->status !== PpdbApplicant::PAID) {
                throw ValidationException::withMessages(['applicant_ids' => "{$a->name} belum lulus seleksi atau belum lunas biaya formulir."]);
            }
            if ($classroomId !== null && Classroom::query()->whereKey($classroomId)->value('unit_id') !== $a->unit_id) {
                throw ValidationException::withMessages(['classroom_id' => 'Rombel harus dari unit yang sama dengan pendaftar.']);
            }
            if ($classroomId !== null && $a->wave->flow === PpdbFlow::Staged && Classroom::query()->whereKey($classroomId)->value('academic_year_id') !== $a->wave->academic_year_id) {
                throw ValidationException::withMessages(['classroom_id' => 'Rombel harus sesuai tahun ajaran gelombang PPDB.']);
            }
            if (Student::query()->where('nis', $a->registration_number)->exists()) {
                throw ValidationException::withMessages(['applicant_ids' => "NIS {$a->registration_number} sudah dipakai siswa lain. Ubah nomor pendaftaran {$a->name} dulu."]);
            }
        }

        return DB::transaction(function () use ($applicants, $classroomId, $actor): array {
            PpdbWave::query()->whereIn('id', $applicants->pluck('ppdb_wave_id'))->orderBy('id')->lockForUpdate()->get();
            $applicants = PpdbApplicant::query()->with(['wave.academicYear', 'entranceBill'])->whereKey($applicants->modelKeys())->orderBy('id')->lockForUpdate()->get();
            $requirementService = app(PpdbRequirementService::class);
            $converted = 0;
            $newAccounts = 0;
            foreach ($applicants as $a) {
                $a->assertNotDisqualified();
                $a->assertNotExpired();
                $requirementService->assertReadyForConversion($a);
                if ($a->wave->flow === PpdbFlow::Staged && $classroomId === null) {
                    throw ValidationException::withMessages(['classroom_id' => 'Pilih rombel tujuan sebelum mengonversi calon siswa.']);
                }
                $photo = $a->photo_path !== null && Storage::disk('local')->exists($a->photo_path)
                    ? new UploadedFile(Storage::disk('local')->path($a->photo_path), basename($a->photo_path), null, null, true)
                    : null;

                $student = $this->students->create($a->unit_id, [
                    'nis' => $a->registration_number, 'nisn' => $a->nisn, 'name' => $a->name, 'nickname' => null,
                    'gender' => $a->gender, 'birth_place' => $a->birth_place, 'birth_date' => $a->birth_date?->toDateString(),
                    'address' => $a->address, 'family_card_number' => $a->family_card_number, 'religion' => $a->religion,
                    'father_name' => $a->father_name, 'father_occupation' => $a->father_occupation,
                    'mother_name' => $a->mother_name, 'mother_occupation' => $a->mother_occupation,
                    'status' => StudentStatus::Active->value, 'classroom_id' => $classroomId,
                ], $photo, $actor, $a->wave->flow === PpdbFlow::Staged ? $a->wave->academicYear : null);

                $guardian = $this->guardianOf($a);
                if ($guardian !== null) {
                    try {
                        $result = $this->guardians->create([...$guardian, 'address' => $a->address, 'family_card_number' => $a->family_card_number,
                            'children' => [['student_id' => $student->id, 'is_primary' => true]]], $actor);
                    } catch (GuardianAccountException $e) {
                        throw ValidationException::withMessages(['applicant_ids' => "Akun wali {$a->name}: {$e->getMessage()}"]);
                    }
                    if ($result['outcome'] === GuardianService::OUTCOME_CREATED) {
                        $newAccounts++;
                    }
                }

                // ADR-047: akun siswa dari pendaftaran ikut menjadi akun siswa (username `siswa.<NIS>`).
                if ($a->user_id !== null) {
                    $student->forceFill(['user_id' => $a->user_id])->save();
                }

                if ($a->entranceBill !== null) {
                    app(BillingRunService::class)->recordPpdbFirstMonthSpp($student, $a->entranceBill, $actor);
                }

                $a->forceFill(['status' => PpdbApplicant::CONVERTED, 'student_id' => $student->id, 'converted_at' => CarbonImmutable::now()])->save();
                $this->audit->record('ppdb.converted', $a, null, ['student_id' => $student->id], $actor->id);
                $converted++;
            }

            return ['converted' => $converted, 'new_guardian_accounts' => $newAccounts];
        });
    }

    public static function normalizedGuardianPhone(PpdbApplicant $a): ?string
    {
        $raw = match ($a->guardian_type) {
            'other' => $a->guardian_phone,
            default => $a->parent_phone,
        };

        $phone = $raw !== null ? PhoneNumber::normalize($raw) : null;

        return $phone !== null && $phone !== '' ? $phone : null;
    }

    /**
     * @return array{name: string, phone: string, relation: GuardianRelation}|null
     */
    private function guardianOf(PpdbApplicant $a): ?array
    {
        [$name, $relation] = match ($a->guardian_type) {
            'mother' => [$a->mother_name, GuardianRelation::Mother],
            'other' => [$a->guardian_name, GuardianRelation::tryFrom((string) $a->guardian_relation) ?? GuardianRelation::Guardian],
            default => [$a->father_name, GuardianRelation::Father],
        };
        $phone = self::normalizedGuardianPhone($a);

        return $name !== null && trim($name) !== '' && $phone !== null
            ? ['name' => trim($name), 'phone' => $phone, 'relation' => $relation]
            : null;
    }

    /**
     * Akun portal wali dibuat saat pendaftaran online (ADR-045): masuk memakai nomor HP, dan saat lulus
     * serta dikonversi, anaknya ditautkan ke akun yang sama. Gagal membuat akun tidak menggagalkan pendaftaran.
     *
     * @return array{username: string, password: string|null}|null
     */
    private function createGuardianAccount(PpdbApplicant $applicant): ?array
    {
        $guardian = $this->guardianOf($applicant);
        if ($guardian === null) {
            return null;
        }
        try {
            $result = $this->guardians->create([
                ...$guardian,
                'password' => InitialPassword::GUARDIAN_DEFAULT,
                'address' => $applicant->address,
                'family_card_number' => $applicant->family_card_number,
                'children' => [],
            ], null);
        } catch (GuardianAccountException) {
            return null;
        }

        return ['username' => $guardian['phone'], 'password' => $result['outcome'] === GuardianService::OUTCOME_CREATED ? $result['password'] : null];
    }

    /**
     * Akun masuk siswa (ADR-047): username `siswa.<nomor pendaftaran>` huruf kecil, sandi acak yang ditampilkan sekali.
     * Sengaja bukan NIS polos: login dengan NIS dipetakan ke wali utama (ARCHITECTURE §9) dan form login menurunkan
     * huruf identitas. Peran `siswa` tanpa izin staf; hanya membuka beranda siswa.
     *
     * @return array{username: string, password: string}
     */
    private function createStudentAccount(PpdbApplicant $applicant): array
    {
        $password = InitialPassword::STUDENT_DEFAULT;
        $username = self::studentUsername($applicant->registration_number);
        $user = User::query()->create([
            'name' => $applicant->name,
            'username' => $username,
            'password' => $password,
            'is_active' => true,
        ]);
        $user->assignRole(Role::Student->value);
        $applicant->forceFill(['user_id' => $user->id])->save();

        return ['username' => $username, 'password' => $password];
    }

    public static function studentUsername(string $registrationNumber): string
    {
        return 'siswa.'.mb_strtolower($registrationNumber);
    }

    private function nextNumber(PpdbWave $wave): string
    {
        $prefix = mb_strtoupper($wave->unit->code).'-';
        $last = PpdbApplicant::withTrashed()->where('registration_number', 'like', $prefix.'%')->lockForUpdate()
            ->pluck('registration_number')
            ->map(fn (string $n): int => (int) substr($n, strlen($prefix)))
            ->max() ?? 0;

        do {
            $candidate = $prefix.str_pad((string) ++$last, 4, '0', STR_PAD_LEFT);
        } while (PpdbApplicant::withTrashed()->where('registration_number', $candidate)->exists() || Student::query()->where('nis', $candidate)->exists()
            || User::withTrashed()->where('username', self::studentUsername($candidate))->exists());

        return $candidate;
    }

    /** Label metode kasir PPDB: "Tunai" untuk kas tunai, selain itu nama rekening yang dipilih. */
    private static function cashierMethodLabel(int $cashBoxId): string
    {
        $box = CashBox::query()->find($cashBoxId);

        return ! $box instanceof CashBox || $box->kind === CashBox::KIND_CASH ? 'Tunai' : 'Transfer · '.$box->name;
    }
}
