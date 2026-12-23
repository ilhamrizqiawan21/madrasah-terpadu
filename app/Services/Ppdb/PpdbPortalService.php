<?php

declare(strict_types=1);

namespace App\Services\Ppdb;

use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Permission;
use App\Enums\PpdbDocumentStatus;
use App\Enums\PpdbFlow;
use App\Enums\PpdbRequirementType;
use App\Enums\Role;
use App\Enums\SelectionAttendance;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\PaymentOrder;
use App\Models\PpdbAnnouncement;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbSelectionSession;
use App\Models\PpdbWave;
use App\Models\User;
use App\Notifications\PpdbStatusNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\GuardianNotifier;
use App\Support\AppTimezone;
use App\Support\InitialPassword;
use App\Support\PhoneNumber;
use App\Support\UnitScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Penulis alur Portal Pendaftar PPDB (ADR-052): unggah/ganti berkas persyaratan
 * oleh pendaftar/wali/panitia serta verifikasi berkas oleh panitia.
 */
final class PpdbPortalService
{
    private const DOCUMENT_DIR = 'ppdb/documents';

    /** @var list<string> */
    private const ALLOWED_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PpdbInterviewCalendar $calendar,
    ) {}

    public function applicantForStudentUser(User $user): ?PpdbApplicant
    {
        return PpdbApplicant::query()
            ->with([
                'unit:id,code,name',
                'wave.academicYear:id,name,starts_on',
                'wave.unit:id,code,name',
                'documents',
                'student.enrollments.classroom.homeroomTeacher:id,name',
                'feeReceiver:id,name',
            ])
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * Masa transisi (ADR-052 revisi 1 butir 6): portal pendaftar tetap tampil selama belum `converted`,
     * atau sudah `converted` tetapi tanggal hari ini (WITA) masih sebelum `academic_years.starts_on`.
     */
    public function shouldShowPpdbPortal(?PpdbApplicant $applicant): bool
    {
        if ($applicant === null) {
            return false;
        }

        if ($applicant->status !== PpdbApplicant::CONVERTED) {
            return true;
        }

        if ($applicant->wave->flow === PpdbFlow::Staged) {
            return false;
        }

        $startsOn = $applicant->wave->academicYear->starts_on;

        return $this->today()->lt($startsOn);
    }

    /**
     * @return list<array{
     *     key: int,
     *     label: string,
     *     required: bool,
     *     document_id: int|null,
     *     status: string,
     *     status_label: string,
     *     original_name: string|null,
     *     size: int|null,
     *     review_note: string|null,
     *     updated_at: string|null,
     *     can_upload: bool
     * }>
     */
    public function documentSlots(PpdbApplicant $applicant, bool $forStaff = false): array
    {
        $applicant->loadMissing(['wave', 'documents']);
        $docsByRequirement = $applicant->documents->keyBy(
            static fn (PpdbApplicantDocument $doc): string => mb_strtolower((string) $doc->requirement),
        );

        $beforeDeadline = $forStaff
            || $applicant->wave->verification_deadline === null
            || ! $this->today()->gt($applicant->wave->verification_deadline);
        $notConverted = $applicant->status !== PpdbApplicant::CONVERTED;

        $slots = [];
        foreach ($applicant->wave->requirementSlots() as $slot) {
            /** @var PpdbApplicantDocument|null $doc */
            $doc = $docsByRequirement->get(mb_strtolower($slot['label']));
            $status = $doc !== null ? $doc->status->value : 'unuploaded';
            $statusLabel = $doc !== null ? $doc->status->label() : 'Belum diunggah';

            $slots[] = [
                'key' => $slot['key'],
                'label' => $slot['label'],
                'required' => $slot['required'],
                'document_id' => $doc?->id,
                'status' => $status,
                'status_label' => $statusLabel,
                'original_name' => $doc?->original_name,
                'size' => $doc?->size,
                'review_note' => $doc?->review_note,
                'updated_at' => $doc?->updated_at?->toIso8601String(),
                'can_upload' => $notConverted && ! $applicant->isExpired() && $beforeDeadline && ($doc === null || $doc->status !== PpdbDocumentStatus::Accepted),
            ];
        }

        // ADR-052 revisi 1 butir 3: berkas "Perlu perbaikan" tampil paling atas.
        usort($slots, static function (array $a, array $b): int {
            $aRev = $a['status'] === PpdbDocumentStatus::Revision->value ? 0 : 1;
            $bRev = $b['status'] === PpdbDocumentStatus::Revision->value ? 0 : 1;

            return $aRev <=> $bRev ?: $a['key'] <=> $b['key'];
        });

        return $slots;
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
    public function applicantHeader(PpdbApplicant $applicant): array
    {
        $applicant->loadMissing(['unit:id,code,name', 'wave.academicYear:id,name,starts_on']);

        return [
            'id' => $applicant->id,
            'name' => $applicant->name,
            'registration_number' => $applicant->registration_number,
            'unit' => $applicant->unit->name,
            'wave' => $applicant->wave->name,
            'flow' => $applicant->wave->flow->value,
            'academic_year' => $applicant->wave->academicYear->name,
            'status' => $applicant->status,
            'converted' => $applicant->status === PpdbApplicant::CONVERTED,
            'expired' => $applicant->isExpired(),
            'access' => [
                'documents' => app(PpdbRequirementService::class)->isUnlocked($applicant),
                'announcements' => $applicant->wave->flow === PpdbFlow::Legacy || $applicant->isResultAnnounced(),
            ],
        ];
    }

    public function paidFormOrder(PpdbApplicant $applicant): ?PaymentOrder
    {
        return $applicant->paymentOrders()
            ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
            ->where('status', PaymentOrderStatus::Paid->value)
            ->latest('id')
            ->first();
    }

    /**
     * Ringkasan beranda portal: kartu "Perlu tindakan", linimasa 6 tahap, dan kontak panitia.
     *
     * @return array{
     *     action_needed: array{title: string, description: string, action_label: string, target: string}|null,
     *     timeline: list<array{step: int, title: string, meta: string, state: 'done'|'now'|'upcoming'|'skip'}>,
     *     contact: string|null
     * }
     */
    public function homeSummary(PpdbApplicant $applicant, ?PaymentOrder $paidOrder = null): array
    {
        if ($applicant->isExpired()) {
            return [
                'action_needed' => ['title' => 'Pendaftaran berakhir', 'description' => 'Tahun ajaran sudah dimulai. Silakan mendaftar pada tahun ajaran berikutnya.', 'action_label' => 'Lihat informasi PPDB', 'target' => 'announcements'],
                'timeline' => [],
                'contact' => $applicant->wave->contact,
            ];
        }
        if ($applicant->wave->flow === PpdbFlow::Staged) {
            return $this->stagedHomeSummary($applicant);
        }
        $applicant->loadMissing(['wave.academicYear', 'documents', 'student.enrollments.classroom']);
        $wave = $applicant->wave;
        $slots = $this->documentSlots($applicant);

        $requiredSlots = array_values(array_filter($slots, static fn (array $s): bool => $s['required']));
        $revisionSlots = array_values(array_filter($slots, static fn (array $s): bool => $s['status'] === PpdbDocumentStatus::Revision->value));
        $acceptedCount = count(array_filter($slots, static fn (array $s): bool => $s['status'] === PpdbDocumentStatus::Accepted->value));
        $totalSlots = count($slots);

        $allRequiredAccepted = count($requiredSlots) > 0
            ? count(array_filter($requiredSlots, static fn (array $s): bool => $s['status'] === PpdbDocumentStatus::Accepted->value)) === count($requiredSlots)
            : ($totalSlots === 0 || $acceptedCount === $totalSlots);

        $missingRequired = array_values(array_filter($requiredSlots, static fn (array $s): bool => $s['status'] === 'unuploaded'));

        // Satu kartu "Perlu tindakan" paling mendesak (ADR-052 revisi 1 butir 2).
        $actionNeeded = null;
        if ($applicant->status === PpdbApplicant::REGISTERED && $wave->form_fee > 0) {
            $actionNeeded = [
                'title' => 'Biaya formulir belum dibayar',
                'description' => 'Selesaikan pembayaran biaya formulir agar verifikasi berkas dapat diproses.',
                'action_label' => 'Bayar sekarang',
                'target' => 'billing',
            ];
        } elseif ($revisionSlots !== []) {
            $first = $revisionSlots[0];
            $count = count($revisionSlots);
            $actionNeeded = [
                'title' => "{$count} berkas perlu diunggah ulang",
                'description' => $first['label'].($first['review_note'] ? ': '.$first['review_note'] : ''),
                'action_label' => 'Unggah',
                'target' => 'documents',
            ];
        } elseif ($missingRequired !== [] && ($wave->verification_deadline === null || ! $this->today()->gt($wave->verification_deadline))) {
            $count = count($missingRequired);
            $actionNeeded = [
                'title' => "{$count} berkas wajib belum diunggah",
                'description' => 'Lengkapi berkas persyaratan sebelum batas verifikasi.',
                'action_label' => 'Lengkapi',
                'target' => 'documents',
            ];
        } elseif ($applicant->isResultAnnounced() && $applicant->decision === 'passed' && $applicant->reregistered_at === null && $applicant->status !== PpdbApplicant::CONVERTED) {
            $actionNeeded = [
                'title' => 'Hasil seleksi sudah diumumkan',
                'description' => 'Lihat hasil seleksi dan lakukan konfirmasi daftar ulang.',
                'action_label' => 'Buka pengumuman',
                'target' => 'announcements',
            ];
        }

        $feeMeta = $wave->form_fee === 0
            ? 'Tanpa biaya formulir'
            : ($applicant->isPaid()
                ? 'Lunas · Rp '.number_format($applicant->fee_amount ?: $wave->form_fee, 0, ',', '.').($paidOrder?->payment_type ? ' · '.strtoupper($paidOrder->payment_type) : '')
                : 'Belum dibayar · Rp '.number_format($wave->form_fee, 0, ',', '.'));

        $docsDone = $totalSlots === 0 || ($allRequiredAccepted && $revisionSlots === []);
        $docsMeta = $totalSlots === 0
            ? 'Tidak ada syarat berkas unggah'
            : "{$acceptedCount} dari {$totalSlots} diterima".($revisionSlots !== [] ? ' · '.count($revisionSlots).' perlu perbaikan' : '');

        $testDone = $applicant->academic_score !== null || $applicant->interview_score !== null || $applicant->isResultAnnounced();
        $testMeta = $wave->test_schedule ?: 'Menunggu jadwal dari panitia';

        $announced = $applicant->isResultAnnounced();
        $resultMeta = $announced
            ? (PpdbApplicant::DECISIONS[$applicant->decision] ?? $applicant->decision)
            : ($wave->announcement_on !== null
                ? 'Diumumkan '.$wave->announcement_on->translatedFormat('d M Y')
                : 'Menunggu pengumuman panitia');

        $classroomName = $this->activeClassroomName($applicant);
        $placementDone = $applicant->status === PpdbApplicant::CONVERTED;
        $placementMeta = $placementDone
            ? ($classroomName ?? 'Menunggu penempatan rombel')
            : 'Setelah daftar ulang';

        $timeline = [
            [
                'step' => 1,
                'title' => 'Formulir terkirim',
                'meta' => $applicant->created_at->timezone(AppTimezone::name())->translatedFormat('d M Y'),
                'state' => 'done',
            ],
            [
                'step' => 2,
                'title' => $applicant->isPaid() || $wave->form_fee === 0 ? 'Biaya formulir lunas' : 'Biaya formulir',
                'meta' => $feeMeta,
                'state' => $applicant->isPaid() || $wave->form_fee === 0 ? 'done' : 'now',
            ],
            [
                'step' => 3,
                'title' => 'Verifikasi berkas',
                'meta' => $docsMeta,
                'state' => $docsDone ? 'done' : (($applicant->isPaid() || $wave->form_fee === 0) ? 'now' : 'upcoming'),
            ],
            [
                'step' => 4,
                'title' => 'Tes & wawancara',
                'meta' => $testMeta,
                'state' => $testDone ? 'done' : ($docsDone ? 'now' : 'upcoming'),
            ],
            [
                'step' => 5,
                'title' => 'Hasil seleksi',
                'meta' => $resultMeta,
                'state' => $announced ? 'done' : ($testDone ? 'now' : 'upcoming'),
            ],
            [
                'step' => 6,
                'title' => 'Penempatan rombel',
                'meta' => $placementMeta,
                'state' => $placementDone ? 'done' : ($announced && $applicant->decision === 'passed' ? 'now' : 'upcoming'),
            ],
        ];

        return [
            'action_needed' => $actionNeeded,
            'timeline' => $timeline,
            'contact' => $wave->contact,
        ];
    }

    /**
     * Tahap pendaftar saat ini dengan kata yang dipakai panitia.
     *
     * @param  array{ready_for_conversion: bool}|null  $requirements  ringkasan persyaratan (alur bertahap)
     * @return array{label: string, tone: string}
     */
    public function committeeStage(PpdbApplicant $applicant, ?array $requirements): array
    {
        $wave = $applicant->wave;
        [$label, $tone] = match (true) {
            $applicant->status === PpdbApplicant::CONVERTED => ['Sudah jadi siswa', 'default'],
            $applicant->disqualified_at !== null => ['Gugur', 'destructive'],
            $applicant->isExpired() => ['Kedaluwarsa', 'muted'],
            ! $applicant->isPaid() => ['Belum bayar formulir', 'attention'],
            $wave->flow === PpdbFlow::Legacy || $applicant->isResultAnnounced() => match (true) {
                $applicant->decision === 'failed' => ['Tidak lulus', 'muted'],
                $applicant->decision !== 'passed' => ['Menunggu penilaian', 'attention'],
                $wave->flow === PpdbFlow::Legacy => ['Lulus seleksi', 'success'],
                ! ($applicant->entranceBill?->isPaid() ?? false) => ['Belum bayar uang pangkal', 'attention'],
                ! ($requirements['ready_for_conversion'] ?? false) => ['Melengkapi persyaratan', 'attention'],
                default => ['Siap jadi siswa', 'success'],
            },
            $applicant->decision !== 'pending' => ['Menunggu pengumuman', 'muted'],
            $applicant->selection_session_id === null => ['Belum pilih jadwal tes', 'attention'],
            $applicant->selection_attendance === SelectionAttendance::Present => ['Menunggu penilaian', 'attention'],
            $applicant->selection_attendance === SelectionAttendance::Absent => ['Tidak hadir tes', 'destructive'],
            default => ['Menunggu hari tes', 'muted'],
        };

        return ['label' => $label, 'tone' => $tone];
    }

    /** @return array{action_needed: array{title: string, description: string, action_label: string, target: string}|null, timeline: list<array{step: int, title: string, meta: string, state: 'done'|'now'|'upcoming'|'skip'}>, contact: string|null} */
    private function stagedHomeSummary(PpdbApplicant $applicant): array
    {
        $applicant->loadMissing(['wave', 'selectionSession', 'entranceBill']);
        $wave = $applicant->wave;
        $formPaid = $applicant->isPaid() || $wave->form_fee === 0;
        $announced = $applicant->isResultAnnounced();
        $passed = $announced && $applicant->decision === 'passed' && $applicant->disqualified_at === null;
        $active = $applicant->disqualified_at === null && (! $announced || $passed);
        $bill = $applicant->entranceBill;
        $entrancePaid = $passed && $bill !== null && $bill->isPaid();
        $requirements = app(PpdbRequirementService::class);
        $complete = $entrancePaid && $requirements->missingConversionReasons($applicant) === [];
        $converted = $applicant->status === PpdbApplicant::CONVERTED;
        $attended = $applicant->selection_attendance === SelectionAttendance::Present;
        $skipMeta = 'Diputuskan panitia tanpa jadwal';
        $hasSelectionSession = $applicant->selection_session_id !== null;
        $stage4Done = $attended || ($announced && $hasSelectionSession);
        $stage4Meta = $attended ? 'Kehadiran telah dicatat' : ($stage4Done ? 'Sudah dinilai panitia' : ($announced ? $skipMeta : 'Ikuti jadwal yang dipilih'));
        $action = null;
        if (! $formPaid) {
            $action = ['title' => 'Bayar biaya formulir', 'description' => 'Lunasi formulir untuk memilih jadwal seleksi dan wawancara.', 'action_label' => 'Bayar formulir', 'target' => 'billing'];
        } elseif ($passed && ! $entrancePaid) {
            $action = ['title' => 'Lunasi uang pangkal', 'description' => 'Bayar sekaligus'.($bill !== null ? ' paling lambat '.$bill->due_at->setTimezone(AppTimezone::name())->translatedFormat('j F Y') : '').'. Setelah lunas, menu Berkas terbuka.', 'action_label' => 'Lihat tagihan', 'target' => 'billing'];
        } elseif ($entrancePaid && ! $complete) {
            $action = ['title' => 'Lengkapi persyaratan', 'description' => 'Isi data dan unggah berkas untuk diverifikasi panitia.', 'action_label' => 'Lengkapi persyaratan', 'target' => 'documents'];
        }
        if ($applicant->disqualified_at !== null || $converted || ($announced && ! $passed)) {
            $action = null;
        }

        return [
            'action_needed' => $action,
            'contact' => $wave->contact,
            'timeline' => [
                ['step' => 1, 'title' => 'Pendaftaran dan akun', 'meta' => $applicant->registration_number, 'state' => 'done'],
                ['step' => 2, 'title' => 'Pembayaran formulir', 'meta' => $formPaid ? 'Lunas' : 'Belum lunas', 'state' => $formPaid ? 'done' : 'now'],
                ['step' => 3, 'title' => 'Pilih jadwal seleksi', 'meta' => $applicant->selectionSession !== null ? $applicant->selectionSession->starts_at->setTimezone(AppTimezone::name())->translatedFormat('l, j F Y, H.i').' WITA' : ($announced ? $skipMeta : 'Pilih dari jadwal yang disediakan sekolah'), 'state' => $applicant->selection_session_id !== null ? 'done' : ($announced ? 'skip' : ($formPaid && $active ? 'now' : 'upcoming'))],
                ['step' => 4, 'title' => 'Seleksi dan wawancara', 'meta' => $stage4Meta, 'state' => $stage4Done ? 'done' : ($announced ? 'skip' : ($hasSelectionSession && $active ? 'now' : 'upcoming'))],
                ['step' => 5, 'title' => 'Pengumuman penerimaan', 'meta' => $announced ? (PpdbApplicant::DECISIONS[$applicant->decision] ?? $applicant->decision) : 'Menunggu keputusan sekolah', 'state' => $announced ? 'done' : ($attended ? 'now' : 'upcoming')],
                ['step' => 6, 'title' => 'Pembayaran uang pangkal', 'meta' => $entrancePaid ? 'Lunas' : ($passed ? 'Bayar lunas paling lambat '.($bill?->due_at->setTimezone(AppTimezone::name())->translatedFormat('j F Y') ?? 'satu bulan setelah pengumuman') : 'Terbuka setelah diterima'), 'state' => $entrancePaid ? 'done' : ($passed ? 'now' : 'upcoming')],
                ['step' => 7, 'title' => 'Lengkapi persyaratan', 'meta' => $complete ? 'Persyaratan lengkap' : 'Isian data dan unggah berkas', 'state' => $complete ? 'done' : ($entrancePaid ? 'now' : 'upcoming')],
                ['step' => 8, 'title' => 'Resmi menjadi siswa', 'meta' => $converted ? ($this->activeClassroomName($applicant) ?? 'Sudah menjadi siswa') : 'Diproses panitia setelah persyaratan lengkap', 'state' => $converted ? 'done' : ($complete ? 'now' : 'upcoming')],
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public function selectionBooking(PpdbApplicant $applicant): ?array
    {
        $applicant->loadMissing(['wave.academicYear', 'selectionSession']);
        $wave = $applicant->wave;
        if ($wave->flow !== PpdbFlow::Staged) {
            return null;
        }

        $now = CarbonImmutable::now(PpdbInterviewCalendar::TIMEZONE);
        $window = $this->calendar->window($applicant);
        $lastDay = $window === [] ? null : $window[array_key_last($window)];
        $settings = $wave->interviewSettings();
        $capacity = $settings['capacity'];
        $duration = $settings['duration_minutes'];
        $sessions = $window === [] || $lastDay === null
            ? new Collection
            : $wave->selectionSessions()
                ->whereBetween('starts_at', [
                    $window[0]->setTimezone(AppTimezone::name()),
                    $lastDay->endOfDay()->setTimezone(AppTimezone::name()),
                ])
                ->withCount(['applicants as booked_count' => fn ($query) => $query->whereNull('disqualified_at')])
                ->get();
        $sessionsByTime = $sessions->groupBy(
            fn (PpdbSelectionSession $session): string => $session->starts_at->setTimezone(PpdbInterviewCalendar::TIMEZONE)->toDateTimeString(),
        );

        $days = [];
        foreach ($window as $day) {
            $slots = [];
            foreach ($this->calendar->hours($wave, $day) as $time) {
                $start = $day->setTimeFromTimeString($time);
                $matches = $sessionsByTime->get($start->toDateTimeString());
                $booked = (int) ($matches?->sum('booked_count') ?? 0);
                $remaining = max(0, $capacity - $booked);
                $slots[] = [
                    'time' => $time,
                    'starts_at' => $start->toIso8601String(),
                    'ends_at' => $start->addMinutes($duration)->toIso8601String(),
                    'capacity' => $capacity,
                    'booked_count' => $booked,
                    'remaining' => $remaining,
                    'status' => $remaining === 0 ? 'full' : ($booked === 0 ? 'available' : 'partial'),
                    'bookable' => $remaining > 0 && $start->gt($now) && ($matches === null || $matches->contains('is_active', true)),
                ];
            }
            $days[] = ['date' => $day->toDateString(), 'slots' => $slots];
        }

        $current = $applicant->selectionSession;
        $locked = $applicant->selection_session_id !== null;
        $bookingOpen = ! $locked
            && $applicant->status === PpdbApplicant::PAID
            && $applicant->disqualified_at === null
            && $applicant->decision === 'pending'
            && $applicant->selection_attendance === SelectionAttendance::Scheduled
            && ! $applicant->isResultAnnounced()
            && ! $wave->hasAcademicYearStarted()
            && $lastDay !== null
            && $now->lt($lastDay->setTimeFromTimeString((string) last($this->calendar->hours($wave, $lastDay))));

        return [
            'flow' => $wave->flow->value,
            'booking_open' => $bookingOpen,
            'locked' => $locked,
            'contact' => $wave->contact,
            // Jadwal ditampilkan sampai hasil diumumkan; sesudahnya yang penting tahap berikutnya.
            'finished' => $applicant->isResultAnnounced() || $applicant->selection_attendance !== SelectionAttendance::Scheduled,
            'form_paid' => $applicant->isPaid(),
            'disqualified_at' => $applicant->disqualified_at?->setTimezone(AppTimezone::name())->toIso8601String(),
            'disqualification_reason' => $applicant->disqualification_reason,
            'attendance' => $applicant->selection_attendance->value,
            'attendance_label' => $applicant->selection_attendance->label(),
            'current_session' => $current !== null ? [
                'id' => $current->id,
                'starts_at' => $current->starts_at->setTimezone(AppTimezone::name())->toIso8601String(),
                'ends_at' => $current->ends_at->setTimezone(AppTimezone::name())->toIso8601String(),
            ] : null,
            'days' => $days,
        ];
    }

    /**
     * Data hasil seleksi & penempatan rombel. Hasil seleksi disembunyikan sebelum `announced_at`.
     *
     * @return array<string, mixed>
     */
    public function selectionSummary(PpdbApplicant $applicant): array
    {
        $applicant->loadMissing(['wave.academicYear', 'student.enrollments.classroom.homeroomTeacher:id,name']);
        $wave = $applicant->wave;
        $announced = $applicant->isResultAnnounced();
        $enrollment = $this->activeEnrollment($applicant);

        return [
            'announced' => $announced,
            'announcement_on' => $wave->announcement_on?->toDateString(),
            'decision' => $announced ? $applicant->decision : null,
            'decision_label' => $announced ? (PpdbApplicant::DECISIONS[$applicant->decision] ?? $applicant->decision) : null,
            'decision_note' => $announced ? $applicant->decision_note : null,
            'show_scores' => $announced && $wave->show_scores,
            'academic_score' => ($announced && $wave->show_scores) ? $applicant->academic_score : null,
            'interview_score' => ($announced && $wave->show_scores) ? $applicant->interview_score : null,
            'reregistration_deadline' => $wave->reregistration_deadline?->toDateString(),
            'reregistered_at' => $applicant->reregistered_at?->toIso8601String(),
            'converted' => $applicant->status === PpdbApplicant::CONVERTED,
            'next_wave' => ($announced && $applicant->decision === 'failed') ? $this->nextOpenWave($wave) : null,
            'placement' => $applicant->status === PpdbApplicant::CONVERTED ? [
                'nis' => $applicant->student->nis ?? $applicant->registration_number,
                'classroom' => $enrollment?->classroom?->name,
                'homeroom_teacher' => $enrollment?->classroom?->homeroomTeacher?->name,
                'starts_on' => $wave->academicYear->starts_on->toDateString(),
            ] : null,
        ];
    }

    private function activeEnrollment(PpdbApplicant $applicant): ?Enrollment
    {
        if ($applicant->student === null) {
            return null;
        }

        $waveYearId = $applicant->wave->academic_year_id;

        return $applicant->student->enrollments
            ->sortByDesc('id')
            ->firstWhere('academic_year_id', $waveYearId)
            ?? $applicant->student->enrollments->sortByDesc('id')->first();
    }

    private function activeClassroomName(PpdbApplicant $applicant): ?string
    {
        return $this->activeEnrollment($applicant)?->classroom?->name;
    }

    /**
     * Pastikan pengguna berhak mengakses data pendaftar (akun siswa terkait, wali terhubung,
     * atau panitia dengan izin `ppdb.manage` pada unit yang sesuai).
     *
     * @throws ModelNotFoundException<PpdbApplicant>
     */
    public function assertCanAccessApplicant(PpdbApplicant $applicant, User $actor): void
    {
        if ($actor->hasRole(Role::Student->value) && $applicant->user_id !== null && $applicant->user_id === $actor->id) {
            return;
        }

        if ($actor->hasRole(Role::Guardian->value) && $this->guardianOwnsApplicant($applicant, $actor)) {
            return;
        }

        if ($actor->can(Permission::StudentsManage->value) && UnitScope::allows($actor, $applicant->unit_id)) {
            return;
        }

        throw (new ModelNotFoundException)->setModel(PpdbApplicant::class, [$applicant->id]);
    }

    /**
     * Unggah atau ganti berkas persyaratan pada slot tertentu.
     * Hanya slot yang belum berstatus `accepted` yang dapat diganti, dan tidak melewati `verification_deadline`
     * (kecuali oleh panitia). Berkas lama dihapus dari disk setelah commit.
     */
    public function uploadDocument(PpdbApplicant $applicant, string $requirement, UploadedFile $file, User $actor): PpdbApplicantDocument
    {
        $this->assertCanAccessApplicant($applicant, $actor);

        if ($applicant->status === PpdbApplicant::CONVERTED) {
            throw ValidationException::withMessages(['document' => 'Pendaftar sudah menjadi siswa; berkas tidak dapat diubah.']);
        }

        $wave = $applicant->wave;
        $requirementKey = null;

        if ($wave->flow === PpdbFlow::Staged) {
            $reqService = app(PpdbRequirementService::class);
            $reqService->assertCanSubmit($applicant, $actor);

            $fileDefs = $reqService->definitionsForApplicant($applicant)
                ->where('type', PpdbRequirementType::File);

            $matchedDef = $fileDefs->first(static fn ($d): bool => $d->key === trim($requirement)
                || mb_strtolower($d->label) === mb_strtolower(trim($requirement)));

            if ($matchedDef === null) {
                throw ValidationException::withMessages(['requirement' => 'Slot persyaratan berkas tidak ditemukan pada versi persyaratan pendaftar.']);
            }

            $canonicalRequirement = $matchedDef->label;
            $requirementKey = $matchedDef->key;
        } else {
            $matchedSlot = $this->findRequirementSlot($wave->requirementSlots(), $requirement);
            if ($matchedSlot === null) {
                throw ValidationException::withMessages(['requirement' => 'Slot persyaratan berkas tidak ditemukan pada gelombang ini.']);
            }

            if (! $actor->can(Permission::StudentsManage->value) && $wave->verification_deadline !== null && $this->today()->gt($wave->verification_deadline)) {
                throw ValidationException::withMessages(['document' => 'Batas waktu unggah dan perbaikan berkas telah berakhir.']);
            }

            $canonicalRequirement = $matchedSlot['label'];
        }

        $this->validateDocumentFile($file);

        $disk = Storage::disk('local');
        $newPath = $disk->putFile(self::DOCUMENT_DIR, $file);
        if ($newPath === false) {
            throw ValidationException::withMessages(['document' => 'Berkas persyaratan gagal disimpan. Coba kirim ulang.']);
        }

        try {
            return DB::transaction(function () use ($applicant, $wave, $canonicalRequirement, $requirementKey, $file, $newPath, $actor, $disk): PpdbApplicantDocument {
                /** @var PpdbApplicant $lockedApplicant */
                $lockedApplicant = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

                if ($wave->flow === PpdbFlow::Staged) {
                    app(PpdbRequirementService::class)->pinVersion($lockedApplicant);
                }

                $existingQuery = PpdbApplicantDocument::query()
                    ->where('ppdb_applicant_id', $applicant->id);

                if ($requirementKey !== null) {
                    $existingQuery->where(function ($q) use ($requirementKey, $canonicalRequirement): void {
                        $q->where('requirement_key', $requirementKey)
                            ->orWhere(function ($legacy) use ($canonicalRequirement): void {
                                $legacy->whereNull('requirement_key')->where('requirement', $canonicalRequirement);
                            });
                    });
                } else {
                    $existingQuery->where('requirement', $canonicalRequirement);
                }

                $existing = $existingQuery->lockForUpdate()->first();

                if ($existing !== null) {
                    if ($existing->status === PpdbDocumentStatus::Accepted) {
                        throw ValidationException::withMessages(['document' => 'Berkas yang sudah diterima tidak dapat diganti.']);
                    }

                    $oldPath = $existing->path;
                    $before = [
                        'original_name' => $existing->original_name,
                        'status' => $existing->status->value,
                    ];

                    $existing->forceFill([
                        'requirement' => $canonicalRequirement,
                        'requirement_key' => $requirementKey ?? $existing->requirement_key,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'path' => $newPath,
                        'mime_type' => (string) $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                        'status' => PpdbDocumentStatus::Pending,
                        'review_note' => null,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                    ])->save();

                    DB::afterCommit(static fn () => $disk->delete($oldPath));

                    $document = $existing;
                } else {
                    $count = PpdbApplicantDocument::query()->where('ppdb_applicant_id', $applicant->id)->count();
                    if ($count >= PpdbApplicantDocument::MAX_FILES) {
                        throw ValidationException::withMessages(['document' => 'Jumlah maksimal berkas telah tercapai.']);
                    }

                    $before = null;
                    $document = PpdbApplicantDocument::query()->create([
                        'ppdb_applicant_id' => $applicant->id,
                        'requirement' => $canonicalRequirement,
                        'requirement_key' => $requirementKey,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'path' => $newPath,
                        'mime_type' => (string) $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                        'status' => PpdbDocumentStatus::Pending,
                    ]);
                }

                $this->audit->record(
                    'ppdb.document_uploaded',
                    $document,
                    $before,
                    [
                        'ppdb_applicant_id' => $applicant->id,
                        'requirement' => $canonicalRequirement,
                        'original_name' => $document->original_name,
                        'status' => $document->status->value,
                    ],
                    $actor->id,
                );

                return $document;
            });
        } catch (\Throwable $e) {
            $disk->delete($newPath);
            throw $e;
        }
    }

    /**
     * Panitia menerima atau meminta perbaikan berkas persyaratan. Alasan wajib bila meminta perbaikan.
     *
     * @throws AuthorizationException
     */
    public function reviewDocument(PpdbApplicantDocument $document, PpdbDocumentStatus $status, ?string $note, User $actor): PpdbApplicantDocument
    {
        $document->loadMissing('applicant');

        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $document->applicant->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak memverifikasi berkas pendaftar di unit ini.');
        }

        if ($document->applicant->status === PpdbApplicant::CONVERTED) {
            throw ValidationException::withMessages(['document' => 'Pendaftar sudah menjadi siswa; status berkas tidak dapat diubah.']);
        }

        if (! in_array($status, [PpdbDocumentStatus::Accepted, PpdbDocumentStatus::Revision], true)) {
            throw ValidationException::withMessages(['status' => 'Status verifikasi berkas tidak valid.']);
        }

        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;
        if ($status === PpdbDocumentStatus::Revision && $cleanNote === null) {
            throw ValidationException::withMessages(['review_note' => 'Alasan perbaikan berkas wajib diisi.']);
        }

        return DB::transaction(function () use ($document, $status, $cleanNote, $actor): PpdbApplicantDocument {
            $locked = PpdbApplicantDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            $before = [
                'status' => $locked->status->value,
                'review_note' => $locked->review_note,
            ];

            $locked->forceFill([
                'status' => $status,
                'review_note' => $cleanNote,
                'reviewed_by' => $actor->id,
                'reviewed_at' => CarbonImmutable::now(AppTimezone::name()),
            ])->save();

            $this->audit->record(
                $status === PpdbDocumentStatus::Accepted ? 'ppdb.document_accepted' : 'ppdb.document_revision',
                $locked,
                $before,
                [
                    'status' => $locked->status->value,
                    'review_note' => $locked->review_note,
                ],
                $actor->id,
            );

            $requirementLabel = $locked->requirement ?? $locked->original_name;
            $applicant = $document->applicant;
            $notification = $status === PpdbDocumentStatus::Accepted
                ? new PpdbStatusNotification(
                    titleText: 'Berkas PPDB Diterima',
                    bodyText: "Berkas {$requirementLabel} ananda {$applicant->name} telah diterima panitia.",
                    targetUrl: '/siswa/berkas',
                    tagKey: "ppdb-doc-accepted-{$locked->id}",
                )
                : new PpdbStatusNotification(
                    titleText: 'Berkas PPDB Perlu Diperbaiki',
                    bodyText: "Berkas {$requirementLabel} ananda {$applicant->name} perlu diperbaiki: {$cleanNote}",
                    targetUrl: '/siswa/berkas',
                    tagKey: "ppdb-doc-revision-{$locked->id}",
                );
            $this->notifyApplicantAndGuardian($applicant, $notification);

            return $locked;
        });
    }

    /**
     * Buat akun portal calon siswa untuk pendaftar yang diinput panitia di kantor (ADR-052 butir 1, T-2204).
     * Akun tidak dibuat dua kali; sandi awal dikembalikan sekali untuk diserahkan ke pendaftar.
     *
     * @return array{username: string, password: string}
     *
     * @throws AuthorizationException
     */
    public function createApplicantAccount(PpdbApplicant $applicant, User $actor): array
    {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $applicant->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak membuat akun pendaftar di unit ini.');
        }

        return DB::transaction(function () use ($applicant, $actor): array {
            $locked = PpdbApplicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

            if ($locked->user_id !== null) {
                throw ValidationException::withMessages(['applicant' => 'Pendaftar ini sudah memiliki akun portal.']);
            }

            $username = PpdbService::studentUsername($locked->registration_number);
            if (User::withTrashed()->where('username', $username)->exists()) {
                throw ValidationException::withMessages(['applicant' => "Username {$username} sudah digunakan akun lain."]);
            }

            $password = InitialPassword::STUDENT_DEFAULT;
            $user = User::query()->create([
                'name' => $locked->name,
                'username' => $username,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->assignRole(Role::Student->value);

            $locked->forceFill(['user_id' => $user->id])->save();

            if ($locked->student_id !== null) {
                $locked->student?->whereNull('user_id')->whereKey($locked->student_id)->update(['user_id' => $user->id]);
            }

            $this->audit->record('ppdb.applicant_account_created', $locked, null, [
                'user_id' => $user->id,
                'username' => $username,
            ], $actor->id);

            return ['username' => $username, 'password' => $password];
        });
    }

    /**
     * Umumkan hasil seleksi per gelombang (ADR-052 butir 6, T-2205).
     * Ditolak bila masih ada pendaftar pada gelombang tersebut yang belum dinilai (`decision = pending`).
     *
     * @throws AuthorizationException
     */
    public function announceWave(
        PpdbWave $wave,
        bool $showScores,
        ?string $reregistrationDeadline,
        User $actor,
    ): PpdbWave {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak mengumumkan hasil gelombang di unit ini.');
        }

        return DB::transaction(function () use ($wave, $showScores, $reregistrationDeadline, $actor): PpdbWave {
            $locked = PpdbWave::query()->whereKey($wave->id)->lockForUpdate()->firstOrFail();

            $pendingCount = PpdbApplicant::query()
                ->where('ppdb_wave_id', $locked->id)
                ->whereNull('disqualified_at')
                ->where('decision', 'pending')
                ->count();

            if ($pendingCount > 0) {
                throw ValidationException::withMessages([
                    'wave' => "Masih ada {$pendingCount} pendaftar yang belum dinilai pada gelombang ini. Selesaikan penilaian terlebih dahulu.",
                ]);
            }

            $wasAnnounced = $locked->announced_at !== null;
            $before = [
                'announced_at' => $locked->announced_at?->toIso8601String(),
                'show_scores' => $locked->show_scores,
                'reregistration_deadline' => $locked->reregistration_deadline?->toDateString(),
            ];

            $locked->forceFill([
                'announced_at' => $locked->announced_at ?? CarbonImmutable::now(AppTimezone::name()),
                'show_scores' => $showScores,
                'reregistration_deadline' => $reregistrationDeadline !== null && trim($reregistrationDeadline) !== ''
                    ? trim($reregistrationDeadline)
                    : $locked->reregistration_deadline?->toDateString(),
            ])->save();

            $this->audit->record('ppdb.wave_announced', $locked, $before, [
                'announced_at' => $locked->announced_at?->toIso8601String(),
                'show_scores' => $locked->show_scores,
                'reregistration_deadline' => $locked->reregistration_deadline?->toDateString(),
            ], $actor->id);

            app(PpdbEntranceBillService::class)->issueForWave($locked, $actor);

            if (! $wasAnnounced) {
                PpdbApplicant::query()
                    ->with(['user', 'student.guardians.user'])
                    ->where('ppdb_wave_id', $locked->id)
                    ->whereNull('disqualified_at')
                    ->orderBy('id')
                    ->get()
                    ->each(function (PpdbApplicant $applicant) use ($locked): void {
                        $this->notifyApplicantAndGuardian($applicant, new PpdbStatusNotification(
                            titleText: 'Hasil Seleksi PPDB Diumumkan',
                            bodyText: "Hasil seleksi {$locked->name} untuk ananda {$applicant->name} sudah diumumkan. Buka portal untuk melihatnya.",
                            targetUrl: '/siswa/pengumuman',
                            tagKey: "ppdb-announced-{$locked->id}-{$applicant->id}",
                        ));
                    });
            }

            return $locked;
        });
    }

    /**
     * Buat atau ubah pengumuman umum gelombang dari panitia (ADR-052 revisi 1, T-2205).
     *
     * @param  array{title: string, body: string}  $data
     *
     * @throws AuthorizationException
     */
    public function createAnnouncement(PpdbWave $wave, array $data, User $actor): PpdbAnnouncement
    {
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak membuat pengumuman untuk unit ini.');
        }

        return DB::transaction(function () use ($wave, $data, $actor): PpdbAnnouncement {
            $announcement = PpdbAnnouncement::query()->create([
                'ppdb_wave_id' => $wave->id,
                'title' => trim($data['title']),
                'body' => trim($data['body']),
                'published_at' => CarbonImmutable::now(AppTimezone::name()),
                'created_by' => $actor->id,
            ]);

            $this->audit->record('ppdb.announcement_created', $announcement, null, [
                'ppdb_wave_id' => $wave->id,
                'title' => $announcement->title,
            ], $actor->id);

            return $announcement;
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function deleteAnnouncement(PpdbAnnouncement $announcement, User $actor): void
    {
        $announcement->loadMissing('wave');
        if (! $actor->can(Permission::StudentsManage->value) || ! UnitScope::allows($actor, $announcement->wave->unit_id)) {
            throw new AuthorizationException('Anda tidak berhak menghapus pengumuman untuk unit ini.');
        }

        DB::transaction(function () use ($announcement, $actor): void {
            $this->audit->record('ppdb.announcement_deleted', $announcement, [
                'ppdb_wave_id' => $announcement->ppdb_wave_id,
                'title' => $announcement->title,
            ], null, $actor->id);
            $announcement->delete();
        });
    }

    /**
     * Konfirmasi daftar ulang oleh pendaftar lulus atau walinya sebelum `reregistration_deadline`.
     */
    public function confirmReregistration(PpdbApplicant $applicant, User $actor): PpdbApplicant
    {
        $this->assertCanAccessApplicant($applicant, $actor);

        return DB::transaction(function () use ($applicant, $actor): PpdbApplicant {
            $locked = PpdbApplicant::query()->with('wave')->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isResultAnnounced() || $locked->decision !== 'passed') {
                throw ValidationException::withMessages(['reregistration' => 'Konfirmasi daftar ulang hanya untuk pendaftar yang dinyatakan lulus setelah pengumuman.']);
            }

            if ($locked->status === PpdbApplicant::CONVERTED) {
                throw ValidationException::withMessages(['reregistration' => 'Pendaftar ini sudah menjadi siswa.']);
            }

            if ($locked->wave->reregistration_deadline !== null && $this->today()->gt($locked->wave->reregistration_deadline)) {
                throw ValidationException::withMessages(['reregistration' => 'Batas waktu konfirmasi daftar ulang telah berakhir.']);
            }

            if ($locked->reregistered_at !== null) {
                return $locked;
            }

            $locked->forceFill(['reregistered_at' => CarbonImmutable::now(AppTimezone::name())])->save();

            $this->audit->record('ppdb.reregistered', $locked, null, [
                'reregistered_at' => $locked->reregistered_at?->toIso8601String(),
            ], $actor->id);

            return $locked;
        });
    }

    /**
     * @return list<array{id: int, title: string, body: string, published_at: string}>
     */
    public function announcementsForWave(int $waveId): array
    {
        return array_values(PpdbAnnouncement::query()
            ->where('ppdb_wave_id', $waveId)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (PpdbAnnouncement $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'body' => $item->body,
                'published_at' => $item->published_at->toIso8601String(),
            ])
            ->all());
    }

    /**
     * Gelombang lain yang sedang dibuka / akan dibuka di unit yang sama untuk ajakan bagi yang tidak lulus.
     *
     * @return array{id: int, name: string, opens_on: string|null, register_url: string}|null
     */
    private function nextOpenWave(PpdbWave $currentWave): ?array
    {
        $today = $this->today();
        $candidates = PpdbWave::query()->with('academicYear:id,starts_on')
            ->where('unit_id', $currentWave->unit_id)
            ->where('is_active', true)
            ->whereKeyNot($currentWave->id)
            ->withCount(['applicants as passed_count' => static fn ($q) => $q->where('decision', 'passed')])
            ->orderBy('opens_on')
            ->orderBy('id')
            ->get();

        foreach ($candidates as $wave) {
            $status = $wave->publicStatus((int) $wave->getAttribute('passed_count'), $today);
            if (in_array($status, [PpdbWave::STATUS_OPEN, PpdbWave::STATUS_UPCOMING], true)) {
                return [
                    'id' => $wave->id,
                    'name' => $wave->name,
                    'opens_on' => $wave->opens_on?->toDateString(),
                    'register_url' => route('site.ppdb.create', ['gelombang' => $wave->id]),
                ];
            }
        }

        return null;
    }

    /**
     * Daftar pendaftar PPDB milik akun wali yang masih berada dalam masa portal/transisi (T-2206).
     *
     * @return Collection<int, PpdbApplicant>
     */
    public function applicantsForGuardian(User $guardianUser): Collection
    {
        $guardian = $guardianUser->guardian;
        if (! $guardian instanceof Guardian) {
            return new Collection;
        }

        $studentIds = $guardian->students()->pluck('students.id')->all();
        $normalizedPhone = PhoneNumber::normalize($guardian->phone);

        $candidates = PpdbApplicant::query()
            ->with([
                'unit:id,code,name',
                'wave.academicYear:id,name,starts_on',
                'documents',
                'entranceBill',
                'student.enrollments.classroom.homeroomTeacher:id,name',
            ])
            ->where(function ($query) use ($studentIds, $normalizedPhone): void {
                if ($studentIds !== []) {
                    $query->whereIn('student_id', $studentIds);
                }
                if ($normalizedPhone !== null) {
                    $query->orWhereNull('student_id');
                }
            })
            ->orderByDesc('id')
            ->get();

        return $candidates
            ->filter(fn (PpdbApplicant $applicant): bool => $this->guardianOwnsApplicant($applicant, $guardianUser)
                && $this->shouldShowPpdbPortal($applicant))
            ->values();
    }

    /**
     * Ringkasan PPDB untuk menu Tagihan dan Riwayat portal wali (T-2405): calon siswa yang belum menjadi
     * siswa tampil sebagai anak, beserta biaya formulir, uang pangkal, dan tahapan pendaftarannya.
     * Pembayaran memakai rute PPDB wali yang sudah ada; kelayakan bayar tetap diperiksa server.
     *
     * @return list<array{
     *     id: int, name: string, registration_number: string, unit: string, wave: string, expired: bool, disqualified: bool,
     *     bills: list<array{key: string, label: string, amount: int, paid: bool, paid_at: string|null, due_at: string|null, overdue: bool, can_pay: bool, lines?: list<array{label: string, amount: int}>, late_reregistration?: bool, final_deadline_passed?: bool}>,
     *     timeline: list<array<string, mixed>>
     * }>
     */
    public function guardianOverview(User $guardianUser, bool $gatewayEnabled): array
    {
        $tz = AppTimezone::name();
        $now = CarbonImmutable::now($tz);

        return array_values($this->applicantsForGuardian($guardianUser)
            ->filter(fn (PpdbApplicant $a): bool => $a->status !== PpdbApplicant::CONVERTED)
            ->map(function (PpdbApplicant $a) use ($gatewayEnabled, $tz, $now): array {
                $a->loadMissing(['entranceBill', 'selectionSession']);
                $expired = $a->isExpired();
                $active = ! $expired && $a->disqualified_at === null;
                $bills = [];
                $formPaid = $a->isPaid();
                // Paid applicants retain the recorded amount even when the wave tariff changes.
                $formAmount = $formPaid && $a->fee_amount > 0 ? $a->fee_amount : $a->wave->form_fee;
                if ($formAmount > 0) {
                    $bills[] = [
                        'key' => 'form', 'label' => 'Biaya formulir pendaftaran', 'amount' => $formAmount,
                        'paid' => $formPaid, 'paid_at' => $a->fee_paid_at?->setTimezone($tz)->toIso8601String(),
                        'due_at' => null, 'overdue' => false,
                        'can_pay' => $gatewayEnabled && $active && ! $formPaid,
                    ];
                }
                $bill = $a->entranceBill;
                if ($bill !== null) {
                    $pastFinalDate = app(PpdbReregistrationPolicy::class)->pastFinalDate($a->wave, $now);
                    $bills[] = [
                        'key' => 'entrance', 'label' => $bill->spp_amount > 0 ? 'Daftar ulang' : 'Uang pangkal',
                        'amount' => $bill->amount, 'lines' => $bill->lines(),
                        'paid' => $bill->paid_at !== null, 'paid_at' => $bill->paid_at?->setTimezone($tz)->toIso8601String(),
                        'due_at' => $bill->due_at->setTimezone($tz)->toIso8601String(),
                        'overdue' => $bill->paid_at === null && $bill->due_at->lessThan($now),
                        'late_reregistration' => $bill->isOverdue() && $a->wave->reregistration_final_on !== null,
                        'final_deadline_passed' => ! $bill->isPaid() && $pastFinalDate,
                        'can_pay' => $gatewayEnabled && $active && ! $bill->isPaid() && ! $pastFinalDate,
                    ];
                }

                return [
                    'id' => $a->id,
                    'name' => $a->name,
                    'registration_number' => $a->registration_number,
                    'unit' => $a->unit->name,
                    'wave' => $a->wave->name,
                    'expired' => $expired,
                    'disqualified' => $a->disqualified_at !== null,
                    'bills' => $bills,
                    'timeline' => $this->homeSummary($a)['timeline'],
                ];
            })
            ->all());
    }

    /**
     * Kirim notifikasi push + kotak masuk ke akun pendaftar dan wali terhubung (sekali per user per kejadian).
     *
     * @param  Collection<int, Guardian>|null  $guardians
     */
    public function notifyApplicantAndGuardian(PpdbApplicant $applicant, PpdbStatusNotification $notification, ?Collection $guardians = null): void
    {
        $applicant->loadMissing(['user', 'student.guardians.user']);

        /** @var array<int, User> $recipients */
        $recipients = [];

        if ($applicant->user instanceof User && $applicant->user->is_active) {
            $recipients[$applicant->user->id] = $applicant->user;
        }

        if ($applicant->student !== null) {
            foreach ($applicant->student->guardians as $guardian) {
                if ($guardian->user->is_active) {
                    $recipients[$guardian->user->id] = $guardian->user;
                }
            }
        } else {
            $applicantPhone = PpdbService::normalizedGuardianPhone($applicant);
            if ($applicantPhone !== null) {
                ($guardians ?? Guardian::query()->with('user')->get())
                    ->each(static function (Guardian $g) use ($applicantPhone, &$recipients): void {
                        if (
                            PhoneNumber::normalize($g->phone) === $applicantPhone
                            && $g->user->is_active
                        ) {
                            $recipients[$g->user->id] = $g->user;
                        }
                    });
            }
        }

        foreach ($recipients as $recipient) {
            app(GuardianNotifier::class)->notifyUser($recipient, $notification);
        }
    }

    private function guardianOwnsApplicant(PpdbApplicant $applicant, User $actor): bool
    {
        $guardian = $actor->guardian;
        if ($guardian === null) {
            return false;
        }

        if ($applicant->student_id !== null) {
            return $guardian->students()->whereKey($applicant->student_id)->exists();
        }

        $applicantPhone = PpdbService::normalizedGuardianPhone($applicant);
        $guardianPhone = PhoneNumber::normalize($guardian->phone);

        return $applicantPhone !== null && $guardianPhone !== null && $applicantPhone === $guardianPhone;
    }

    private function validateDocumentFile(UploadedFile $file): void
    {
        $size = $file->getSize();
        if ($size === false || $size <= 0 || $size > PpdbApplicantDocument::MAX_KB * 1024) {
            throw ValidationException::withMessages(['document' => 'Ukuran berkas maksimal 5 MB.']);
        }

        $extension = mb_strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $mimeType = mb_strtolower((string) $file->getMimeType());

        if (! in_array($extension, PpdbApplicantDocument::MIMES, true) || ! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['document' => 'Format berkas harus PDF, JPG, atau PNG.']);
        }
    }

    /**
     * @param  list<array{key: int, label: string, required: bool}>  $slots
     * @return array{key: int, label: string, required: bool}|null
     */
    private function findRequirementSlot(array $slots, string $requirement): ?array
    {
        $needle = mb_strtolower(trim($requirement));
        if ($needle === '') {
            return null;
        }

        foreach ($slots as $slot) {
            if (mb_strtolower($slot['label']) === $needle) {
                return $slot;
            }
        }

        return null;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(AppTimezone::name())->startOfDay();
    }
}
