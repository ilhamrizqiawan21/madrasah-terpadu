<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AlumniActivity;
use App\Enums\AlumniIncomeRange;
use App\Enums\AttendanceDecider;
use App\Enums\AttendanceStatus;
use App\Enums\CurriculumRelevance;
use App\Enums\FeeRecurrence;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\LeaveRequestStatus;
use App\Enums\LeaveType;
use App\Enums\PaymentMethod;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AlumniTracerResponse;
use App\Models\AttendanceDay;
use App\Models\BehaviorRecord;
use App\Models\CanteenProduct;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\HelpdeskTicket;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\Payment;
use App\Models\PointRule;
use App\Models\StaffLeaveRequest;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\PayrollService;
use App\Services\Behavior\BehaviorRecordService;
use App\Services\Billing\BillingRunService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Wallet\CanteenPosService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Melengkapi data demo untuk SISWA AKTIF dan BULAN BERJALAN, setelah sebagian besar siswa demo lama
 * terhapus (soft delete) sehingga banyak menu tampil kosong. Hanya mengisi yang belum ada:
 * wali & identitas siswa, tagihan Jul–Des + proyeksi Jan–Mar, pembayaran, dompet & jajan kantin
 * (termasuk hari ini), presensi harian semester (termasuk terlambat & izin), pengajuan izin siswa,
 * izin pegawai, Buku Kas bulan ini, draf gaji bulan ini, pengaduan, dan data alumni.
 * Transaksi uang lewat layanan resmi (kuitansi, saldo, Buku Kas konsisten). Idempoten; menolak produksi.
 */
class ActiveStudentsDemoSeeder extends Seeder
{
    private const array FATHERS = ['Abdul Rahman', 'Muhammad Yusuf', 'Hasan Basri', 'Ahmad Fauzi', 'Syamsul Bahri', 'Ridwan Kamil', 'Imam Syafii', 'Sulaiman', 'Zainuddin', 'Burhanuddin'];

    private const array MOTHERS = ['Siti Aisyah', 'Nur Hasanah', 'Fatimah', 'Khadijah', 'Rahmawati', 'Nurul Huda', 'Halimah', 'Maryam', 'Zubaidah', 'Ummu Kalsum'];

    private const array JOBS = ['Petani', 'Pedagang', 'Wiraswasta', 'PNS', 'Guru', 'Nelayan', 'Karyawan Swasta', 'Buruh'];

    private User $treasurer;

    private User $admin;

    private CarbonImmutable $today;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ActiveStudentsDemoSeeder dilarang berjalan di produksi.');
        }

        $this->admin = User::query()->where('username', 'admin.uji')->firstOrFail();
        $this->treasurer = User::query()->where('username', 'bendahara.uji')->first() ?? $this->admin;
        $this->today = CarbonImmutable::now('Asia/Makassar')->startOfDay();
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $mi = Unit::query()->where('code', 'MI')->firstOrFail();
        $students = Student::query()->where('status', StudentStatus::Active->value)
            ->whereIn('id', Enrollment::query()->where('academic_year_id', $year->id)->select('student_id'))
            ->orderBy('id')->get();

        try {
            foreach ([
                'guardians' => fn () => $this->guardians($students),
                'tagihan' => fn () => $this->billing($year),
                'pembayaran' => fn () => $this->payments($students),
                'kantin' => fn () => $this->canteen($students->where('unit_id', $mi->id)->values()),
                'presensi' => fn () => $this->attendance($students, $year),
                'izin siswa' => fn () => $this->leaveRequests($students),
                'izin pegawai' => fn () => $this->staffLeave(),
                'buku kas' => fn () => $this->cashBook($mi),
                'gaji' => fn () => $this->payroll($mi),
                'pengaduan' => fn () => $this->helpdesk($mi),
                'alumni' => fn () => $this->alumni($mi),
                'hari ini' => fn () => $this->today($students, $mi),
            ] as $name => $step) {
                $started = microtime(true);
                $step();
                $this->command?->info(sprintf('  %-14s ok (%.1f dtk)', $name, microtime(true) - $started));
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    private function at(CarbonImmutable|string $moment): void
    {
        Carbon::setTestNow(is_string($moment) ? CarbonImmutable::parse($moment, 'Asia/Makassar') : $moment);
    }

    /**
     * Wali (ayah) + identitas orang tua untuk siswa aktif yang belum punya wali.
     *
     * @param  EloquentCollection<int, Student>  $students
     */
    private function guardians(EloquentCollection $students): void
    {
        foreach ($students as $i => $student) {
            if ($student->guardians()->exists()) {
                continue;
            }
            $father = self::FATHERS[$i % count(self::FATHERS)];
            $surname = Str::of($student->name)->explode(' ')->last();
            $fatherName = Str::title($father.' '.($surname ?: ''));
            $phone = sprintf('0812%08d', 70000000 + $student->id);
            $user = User::query()->firstOrCreate(['username' => $phone], [
                'name' => $fatherName, 'phone' => $phone, 'password' => 'password-uji-lokal', 'is_active' => true,
            ]);
            if (! $user->hasRole(RoleEnum::Guardian->value)) {
                $user->assignRole(RoleEnum::Guardian->value);
            }
            $address = 'Jl. '.['Pemuda', 'Merdeka', 'Pahlawan', 'Masjid Raya', 'Pendidikan'][$i % 5].' No. '.(($i % 40) + 1);
            $guardian = Guardian::query()->firstOrCreate(['user_id' => $user->id], [
                'name' => $fatherName, 'phone' => $phone, 'relation' => GuardianRelation::Father, 'address' => $address,
            ]);
            $guardian->students()->syncWithoutDetaching([$student->id => ['relation' => GuardianRelation::Father->value, 'is_primary' => true]]);

            $student->forceFill([
                'father_name' => $student->father_name ?? $fatherName,
                'mother_name' => $student->mother_name ?? self::MOTHERS[$i % count(self::MOTHERS)],
                'father_occupation' => $student->father_occupation ?? self::JOBS[$i % count(self::JOBS)],
                'mother_occupation' => $student->mother_occupation ?? ['Ibu Rumah Tangga', 'Pedagang', 'Guru'][$i % 3],
                'religion' => $student->religion ?? 'Islam',
                'address' => $student->address ?? $address,
                'birth_place' => $student->birth_place ?? 'Kolaka',
                'birth_date' => $student->birth_date ?? CarbonImmutable::create(2020 - ((int) preg_replace('/\D/', '', (string) $student->enrollments()->latest('id')->first()?->classroom?->grade) ?: 1), 1 + $i % 12, 1 + $i % 27),
            ])->save();
        }
    }

    /** Terbitkan tagihan Jul–Des (yang belum ada saja) + SPP Jan–Mar 2027 sebagai proyeksi pemasukan. */
    private function billing(AcademicYear $year): void
    {
        $runs = app(BillingRunService::class);
        $this->at('2026-07-13 08:00');
        foreach (FeeType::query()->where('is_active', true)->whereIn('recurrence', [FeeRecurrence::Monthly->value, FeeRecurrence::Once->value])->get() as $fee) {
            if ($fee->category === 'Koperasi') {
                continue;
            }
            $runs->execute($this->treasurer, [
                'fee_type_id' => $fee->id, 'target_type' => 'unit', 'unit_id' => $fee->unit_id,
                'period_from' => '2026-07', 'period_to' => '2026-12', 'due_mode' => 'day', 'due_day' => 10,
            ]);
            if ($fee->recurrence === FeeRecurrence::Monthly) {
                $runs->execute($this->treasurer, [
                    'fee_type_id' => $fee->id, 'target_type' => 'unit', 'unit_id' => $fee->unit_id,
                    'period_from' => '2027-01', 'period_to' => '2027-03', 'due_mode' => 'day', 'due_day' => 10,
                ]);
            }
        }
        Carbon::setTestNow();
    }

    /**
     * Pola bayar: lunas s.d. Nov, menunggak 1–3 bulan, atau belum bayar.
     *
     * @param  EloquentCollection<int, Student>  $students
     */
    private function payments(EloquentCollection $students): void
    {
        $payments = app(ManualPaymentService::class);
        foreach ($students as $i => $student) {
            if (Payment::query()->where('student_id', $student->id)->exists()) {
                continue;
            }
            $paidUntil = match ($i % 6) {
                0, 1, 2 => '2026-11-01',
                3 => '2026-10-01',
                4 => '2026-09-01',
                default => null,
            };
            if ($paidUntil === null) {
                continue;
            }
            $invoices = Invoice::query()->with('feeType')->where('student_id', $student->id)->where('status', '!=', 'cancelled')
                ->whereDate('period', '<=', $paidUntil)->orderBy('period')->orderBy('id')->get();
            foreach ($invoices as $invoice) {
                $amount = $invoice->remaining();
                if ($amount <= 0) {
                    continue;
                }
                $period = CarbonImmutable::parse($invoice->period ?? '2026-07-01');
                $this->at($period->addDays(2 + ($i % 7))->setTime(8 + $i % 3, ($i * 7) % 60));
                $method = $i % 4 === 3 ? PaymentMethod::Transfer : PaymentMethod::Cash;
                $payments->receive($this->treasurer, $student, $method, [['invoice_id' => $invoice->id, 'amount' => $amount]],
                    $method === PaymentMethod::Transfer ? 'TRF-'.Str::upper(Str::random(8)) : null);
            }
        }
        // Beberapa pembayaran SPP Desember hari ini (kasir & laporan harian terisi).
        foreach ($students->take(6) as $k => $student) {
            $invoice = Invoice::query()->where('student_id', $student->id)->whereDate('period', '2026-12-01')->where('status', '!=', 'cancelled')->first();
            if ($invoice === null || $invoice->remaining() <= 0) {
                continue;
            }
            $this->at($this->today->setTime(8, 10 + $k * 7));
            $payments->receive($this->treasurer, $student, PaymentMethod::Cash, [['invoice_id' => $invoice->id, 'amount' => $invoice->remaining()]]);
        }
        Carbon::setTestNow();
    }

    /**
     * Dompet, isi saldo Sep–Des, dan jajan kantin 3 minggu terakhir termasuk hari ini.
     *
     * @param  EloquentCollection<int, Student>  $students
     */
    private function canteen(EloquentCollection $students): void
    {
        $wallets = app(WalletService::class);
        $pos = app(CanteenPosService::class);
        $cashier = User::query()->where('username', 'kantin.uji')->first() ?? $this->admin;
        $products = CanteenProduct::query()->where('is_active', true)->whereNull('stock')->orderBy('id')->get()->values();
        if ($products->isEmpty()) {
            $products = CanteenProduct::query()->where('is_active', true)->orderBy('id')->get()->values();
        }
        foreach ($students as $i => $student) {
            if (Wallet::query()->where('student_id', $student->id)->exists()) {
                continue;
            }
            $w = $wallets->ensureWallet($student);
            $w->forceFill(['daily_limit' => [15_000, 20_000, 25_000][$i % 3]])->save();
            foreach (['2026-09-02', '2026-10-01', '2026-11-02', '2026-12-01'] as $m => $date) {
                $this->at($date.' 07:'.str_pad((string) (10 + $i % 45), 2, '0', STR_PAD_LEFT));
                $method = $m === 3 && $i % 2 === 0 ? 'Transfer wali' : 'Setor tunai di bendahara';
                $wallets->topUp($student, [50_000, 75_000, 100_000][($i + $m) % 3], "topup-demo2:{$student->id}:{$m}", $this->treasurer, $method);
            }
            if ($products->isEmpty()) {
                continue;
            }
            foreach (range(0, 20) as $d) {
                $day = $this->today->subDays($d);
                if ($day->isWeekend() || ($i + $d) % 3 === 0) {
                    continue;
                }
                $this->at($day->setTime(9, 15 + $i % 40));
                $lines = [['product_id' => $products[($i + $d) % $products->count()]->id, 'qty' => 1]];
                try {
                    $pos->purchaseCart($cashier, $student, $lines, 0, null, (string) Str::uuid());
                } catch (Throwable) {
                    // Saldo/stok/batas harian tidak cukup: dilewati seperti di kasir.
                }
            }
        }
        Carbon::setTestNow();
    }

    /**
     * Presensi harian hari sekolah 13 Jul s.d. hari ini: hadir, terlambat, izin, sakit, alpa.
     *
     * @param  EloquentCollection<int, Student>  $students
     */
    private function attendance(EloquentCollection $students, AcademicYear $year): void
    {
        $existing = AttendanceDay::query()->whereIn('student_id', $students->modelKeys())->get(['student_id', 'school_date'])
            ->mapWithKeys(fn (AttendanceDay $d): array => [$d->student_id.':'.$d->school_date->toDateString() => true]);
        $rows = [];
        $now = now();
        for ($day = CarbonImmutable::parse($year->starts_on); $day->lte($this->today); $day = $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }
            $date = $day->toDateString();
            foreach ($students as $student) {
                if (isset($existing[$student->id.':'.$date])) {
                    continue;
                }
                $roll = crc32($student->id.$date) % 100;
                [$status, $in] = match (true) {
                    $roll < 3 => [AttendanceStatus::Sick, null],
                    $roll < 5 => [AttendanceStatus::Excused, null],
                    $roll < 6 => [AttendanceStatus::Absent, null],
                    $roll < 13 => [AttendanceStatus::Late, $day->setTime(7, 16 + $roll % 25)],
                    default => [AttendanceStatus::Present, $day->setTime(6, 45 + $roll % 14)],
                };
                $rows[] = [
                    'student_id' => $student->id, 'school_date' => $date, 'status' => $status->value,
                    'checked_in_at' => $in, 'checked_out_at' => $in?->setTime(13, 5 + $roll % 20),
                    'decided_by' => $in === null ? AttendanceDecider::Manual->value : AttendanceDecider::Scan->value,
                    'created_at' => $now, 'updated_at' => $now,
                ];
                if (count($rows) >= 500) {
                    AttendanceDay::query()->insert($rows);
                    $rows = [];
                }
            }
        }
        if ($rows !== []) {
            AttendanceDay::query()->insert($rows);
        }
    }

    /**
     * Pengajuan izin/sakit dari wali: disetujui, ditolak, menunggu.
     *
     * @param  EloquentCollection<int, Student>  $students
     */
    private function leaveRequests(EloquentCollection $students): void
    {
        foreach ($students->take(14)->values() as $i => $student) {
            $guardianUser = $student->guardians()->first()?->user_id;
            if ($guardianUser === null || LeaveRequest::query()->where('student_id', $student->id)->exists()) {
                continue;
            }
            $start = $this->today->subDays(2 + $i * 3);
            $status = [LeaveRequestStatus::Approved, LeaveRequestStatus::Approved, LeaveRequestStatus::Pending, LeaveRequestStatus::Rejected][$i % 4];
            LeaveRequest::query()->create([
                'student_id' => $student->id, 'requested_by' => $guardianUser,
                'type' => $i % 2 === 0 ? LeaveType::Sick : LeaveType::Excused,
                'starts_on' => $start->toDateString(), 'ends_on' => $start->addDays($i % 3)->toDateString(),
                'reason' => $i % 2 === 0 ? 'Demam dan batuk, istirahat di rumah.' : 'Menghadiri acara keluarga di luar kota.',
                'status' => $status,
                'decided_by' => $status === LeaveRequestStatus::Pending ? null : $this->admin->id,
                'decided_at' => $status === LeaveRequestStatus::Pending ? null : $start->subDay(),
                'decision_note' => $status === LeaveRequestStatus::Rejected ? 'Mohon lampirkan surat keterangan.' : null,
            ]);
        }
    }

    private function staffLeave(): void
    {
        if (StaffLeaveRequest::query()->exists()) {
            return;
        }
        $teachers = User::role(RoleEnum::Teacher->value)->orderBy('id')->take(4)->get();
        foreach ($teachers as $i => $teacher) {
            $start = $this->today->addDays([-10, -3, 4, 9][$i]);
            StaffLeaveRequest::query()->create([
                'user_id' => $teacher->id, 'type' => ['sick', 'leave', 'leave', 'duty'][$i],
                'starts_on' => $start->toDateString(), 'ends_on' => $start->addDays($i % 2)->toDateString(),
                'reason' => ['Sakit tipes, rawat jalan.', 'Mengurus administrasi keluarga.', 'Cuti menikah saudara kandung.', 'Mengikuti KKG kecamatan.'][$i],
                'status' => $i < 2 ? 'approved' : 'pending',
                'decided_by' => $i < 2 ? $this->admin->id : null,
                'decided_at' => $i < 2 ? $start->subDay() : null,
            ]);
        }
    }

    /** Pemasukan & pengeluaran kas bulan berjalan (Buku Kas Umum, Pemasukan Lain). */
    private function cashBook(Unit $mi): void
    {
        $month = $this->today->startOfMonth();
        if (CashEntry::query()->whereNull('source_type')->where('unit_id', $mi->id)->whereDate('entry_date', '>=', $month->toDateString())->exists()
            || CashEntry::query()->where('source_type', 'external_income')->whereDate('entry_date', '>=', $month->toDateString())->exists()) {
            return;
        }
        $ledger = app(CashLedgerService::class);
        $in = CashAccount::query()->where('unit_id', $mi->id)->where('direction', CashAccount::IN)->whereNull('system_key')->get()->keyBy('name');
        $out = CashAccount::query()->where('unit_id', $mi->id)->where('direction', CashAccount::OUT)->whereNull('system_key')->get()->keyBy('name');
        $entries = [
            [$in->get('Hibah & donasi'), 2_500_000, 'bank', 'Donatur tetap', 'Donasi pembangunan musala', 'external_income'],
            [$in->get('Sewa gedung'), 750_000, 'cash', 'Panitia pengajian RT 03', 'Sewa aula untuk pengajian', 'external_income'],
            [$in->get('Subsidi yayasan'), 5_000_000, 'bank', 'Yayasan', 'Subsidi operasional Desember', 'external_income'],
            [$out->get('Biaya listrik, air & internet'), 1_150_000, 'bank', 'PLN & ISP', 'Tagihan listrik dan internet', null],
            [$out->get('Biaya operasional'), 420_000, 'cash', 'Toko ATK Sumber Ilmu', 'Kertas, tinta, dan spidol', null],
            [$out->get('Biaya program'), 600_000, 'cash', 'Panitia lomba', 'Konsumsi lomba kebersihan kelas', null],
        ];
        foreach ($entries as $k => [$account, $amount, $box, $party, $desc, $source]) {
            if ($account === null) {
                continue;
            }
            $date = $month->addDays(min($k * 2, max(0, $this->today->day - 1)));
            $ledger->record([
                'unit_id' => $mi->id, 'entry_date' => $date->toDateString(), 'cash_account_id' => $account->id,
                'amount' => $amount, 'cash_box_id' => app(CashBoxService::class)->defaultFor($mi->id, $box)->id, 'reference_no' => null, 'counterparty' => $party,
                'description' => $desc, 'source_type' => $source,
                // Pengeluaran dibiayai dari pos subsidi yayasan (dicatat lebih dulu di atas).
                'funding_account_id' => $account->direction === CashAccount::OUT ? $in->get('Subsidi yayasan')?->id : null,
            ], $this->treasurer);
        }
    }

    /** Draf gaji bulan berjalan (JP dari jadwal mengajar). */
    private function payroll(Unit $mi): void
    {
        app(PayrollService::class)->generateDrafts($mi->id, $this->today->startOfMonth(), $this->treasurer);
    }

    private function helpdesk(Unit $mi): void
    {
        $tickets = [
            ['bendahara.uji', 'fasilitas', 'normal', 'Printer ruang TU macet', 'Printer di ruang TU sering macet saat mencetak kuitansi.', 'open'],
            ['guru.uji', 'akademik', 'high', 'Proyektor kelas 1-A mati', 'Proyektor tidak menyala sejak Senin, mohon diperbaiki sebelum PAS.', 'in_progress'],
            ['bk.uji', 'fasilitas', 'low', 'Toilet siswa putra bocor', 'Keran toilet putra lantai 1 bocor.', 'resolved'],
        ];
        foreach ($tickets as $k => [$username, $category, $priority, $subject, $description, $status]) {
            $reporter = User::query()->where('username', $username)->first();
            if ($reporter === null || HelpdeskTicket::query()->where('reporter_user_id', $reporter->id)->where('subject', $subject)->exists()) {
                continue;
            }
            $resolved = $k === 2;
            HelpdeskTicket::query()->create([
                'unit_id' => $mi->id, 'ticket_code' => 'TKT-'.$this->today->format('ym').'-'.str_pad((string) (900 + $k), 3, '0', STR_PAD_LEFT),
                'reporter_user_id' => $reporter->id, 'category' => $category, 'priority' => $priority,
                'subject' => $subject, 'description' => $description, 'status' => $status,
                'response' => $resolved ? 'Sudah diperbaiki teknisi, terima kasih.' : null,
                'responded_by' => $resolved ? $this->admin->id : null,
                'responded_at' => $resolved ? now() : null,
            ]);
        }
    }

    /**
     * Data bertanggal hari ini/bulan ini agar laporan "bulan ini" langsung terisi walau hari ini tanggal 1:
     * izin siswa, catatan perilaku BK, pengeluaran kas, dan pengaduan dari admin.
     *
     * @param  EloquentCollection<int, Student>  $students
     */
    private function today(EloquentCollection $students, Unit $mi): void
    {
        $date = $this->today->toDateString();
        foreach ($students->slice(20, 3)->values() as $k => $student) {
            $guardianUser = $student->guardians()->first()?->user_id;
            if ($guardianUser !== null && ! LeaveRequest::query()->where('student_id', $student->id)->whereDate('starts_on', $date)->exists()) {
                LeaveRequest::query()->create([
                    'student_id' => $student->id, 'requested_by' => $guardianUser, 'type' => $k === 1 ? LeaveType::Excused : LeaveType::Sick,
                    'starts_on' => $date, 'ends_on' => $this->today->addDays($k)->toDateString(),
                    'reason' => $k === 1 ? 'Mengantar nenek berobat.' : 'Demam sejak semalam.',
                    'status' => $k === 2 ? LeaveRequestStatus::Pending : LeaveRequestStatus::Approved,
                    'decided_by' => $k === 2 ? null : $this->admin->id, 'decided_at' => $k === 2 ? null : now(),
                ]);
            }
        }

        $bk = User::query()->where('username', 'bk.uji')->first() ?? $this->admin;
        $rule = PointRule::query()->where('is_active', true)->where('name', 'like', '%Terlambat%')->first() ?? PointRule::query()->where('is_active', true)->first();
        $ids = array_values($students->where('unit_id', $mi->id)->slice(30, 4)->map(fn (Student $s): int => $s->id)->all());
        if ($rule !== null && $ids !== [] && ! BehaviorRecord::query()->whereIn('student_id', $ids)->whereDate('occurred_on', $date)->exists()) {
            app(BehaviorRecordService::class)->recordMany($bk, $ids, $rule, $date, 'Terlambat apel pagi.');
        }

        $ledger = app(CashLedgerService::class);
        $funding = CashAccount::query()->where('unit_id', $mi->id)->where('direction', CashAccount::IN)->where('name', 'Subsidi yayasan')->first();
        foreach ([['Biaya listrik, air & internet', 1_150_000, 'PLN & ISP', 'Tagihan listrik dan internet Desember'], ['Biaya operasional', 420_000, 'Toko ATK Sumber Ilmu', 'Kertas, tinta, dan spidol']] as [$name, $amount, $party, $desc]) {
            $account = CashAccount::query()->where('unit_id', $mi->id)->where('direction', CashAccount::OUT)->where('name', $name)->first();
            if ($account === null || $funding === null || CashEntry::query()->where('cash_account_id', $account->id)->whereDate('entry_date', $date)->exists()) {
                continue;
            }
            $ledger->record([
                'unit_id' => $mi->id, 'entry_date' => $date, 'cash_account_id' => $account->id, 'amount' => $amount, 'cash_box_id' => app(CashBoxService::class)->defaultFor($mi->id, 'bank')->id,
                'reference_no' => null, 'counterparty' => $party, 'description' => $desc, 'source_type' => null, 'funding_account_id' => $funding->id,
            ], $this->treasurer);
        }

        if (! HelpdeskTicket::query()->where('reporter_user_id', $this->admin->id)->exists()) {
            HelpdeskTicket::query()->create([
                'unit_id' => $mi->id, 'ticket_code' => 'TKT-'.$this->today->format('ym').'-903', 'reporter_user_id' => $this->admin->id,
                'category' => 'layanan', 'priority' => 'normal', 'subject' => 'Akun wali belum menerima notifikasi',
                'description' => 'Beberapa wali kelas 2-A melaporkan belum menerima notifikasi tagihan Desember.', 'status' => 'open',
            ]);
        }
    }

    /** Alumni lulusan 2025/2026 beserta tracer study. */
    private function alumni(Unit $mi): void
    {
        if (AlumniTracerResponse::query()->exists()) {
            return;
        }
        $plans = [
            ['Muhammad Raihan', Gender::Male, AlumniActivity::Study, 'MTsN 1 Sukamaju', 'Kelas VII'],
            ['Aisyah Zahira', Gender::Female, AlumniActivity::Study, 'Pondok Pesantren Darul Huffaz', 'Tahfidz'],
            ['Fikri Ramadhan', Gender::Male, AlumniActivity::Study, 'SMP Islam Terpadu Al-Fikri', 'Kelas VII'],
            ['Nadia Salsabila', Gender::Female, AlumniActivity::Study, 'MTs Negeri 2 Sukamaju', 'Kelas VII'],
            ['Rizal Pratama', Gender::Male, AlumniActivity::Study, 'SMP Negeri 3 Sukamaju', 'Kelas VII'],
        ];
        foreach ($plans as $k => [$name, $gender, $activity, $institution, $program]) {
            $student = Student::query()->firstOrCreate(['nis' => sprintf('25%05d', 901 + $k)], [
                'unit_id' => $mi->id, 'nisn' => sprintf('01%08d', 90100 + $k), 'name' => mb_strtoupper($name),
                'gender' => $gender, 'birth_place' => 'Kolaka', 'status' => StudentStatus::Graduated,
            ]);
            AlumniTracerResponse::query()->create([
                'student_id' => $student->id, 'graduation_year' => 2026, 'activity' => $activity,
                'institution' => $institution, 'program' => $program, 'income_range' => AlumniIncomeRange::None,
                'relevance' => [CurriculumRelevance::Very, CurriculumRelevance::Fair][$k % 2],
                'feedback' => ['Hafalan Juz 30 sangat membantu di sekolah baru.', 'Perbanyak latihan bahasa Arab.', 'Pembiasaan salat duha berkesan.'][$k % 3],
                'recorded_by' => $this->admin->id,
            ]);
        }
    }
}
