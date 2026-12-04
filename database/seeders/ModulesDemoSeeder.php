<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Feature;
use App\Enums\FeeRecurrence;
use App\Enums\Gender;
use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\BiometricLog;
use App\Models\BoardingPass;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\BookLoan;
use App\Models\BosTranche;
use App\Models\CanteenProduct;
use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Classroom;
use App\Models\CooperativeProduct;
use App\Models\DormitoryPlacement;
use App\Models\DormitoryRoom;
use App\Models\Enrollment;
use App\Models\ExamEligibilityOverride;
use App\Models\ExamPeriod;
use App\Models\ExamPeriodRequirement;
use App\Models\Extracurricular;
use App\Models\ExtracurricularAttendance;
use App\Models\ExtracurricularMember;
use App\Models\FeatureFlag;
use App\Models\FeeType;
use App\Models\Graduation;
use App\Models\GuestBookEntry;
use App\Models\HelpdeskTicket;
use App\Models\InventoryAsset;
use App\Models\Invoice;
use App\Models\Journal;
use App\Models\LearningObjective;
use App\Models\LedgerAccount;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PayrollSlip;
use App\Models\PpdbWave;
use App\Models\ProductCategory;
use App\Models\PromotionDecision;
use App\Models\PromotionSubmission;
use App\Models\Room;
use App\Models\Setting;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePenalty;
use App\Models\StaffLeaveRequest;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\Subject;
use App\Models\TransferProof;
use App\Models\TransportRoute;
use App\Models\TransportRouteStudent;
use App\Models\TransportVehicle;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WebsiteMenu;
use App\Models\ZisTransaction;
use App\Services\Accounting\BosService;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerAccountService;
use App\Services\Accounting\PayrollService;
use App\Services\Accounting\ZisService;
use App\Services\Billing\BillingRunService;
use App\Services\Billing\ManualPaymentService;
use App\Services\Cooperative\CooperativeSaleService;
use App\Services\Ppdb\PpdbService;
use App\Services\Wallet\CanteenPosService;
use App\Services\Wallet\WalletService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Mengisi data dummy untuk semua menu yang masih kosong setelah DemoSeeder + LegacyMenusDemoSeeder:
 * keuangan (tagihan, kasir, saldo, kantin, kas, BOS, ZIS, gaji, koperasi, pembayaran online), jadwal,
 * ekskul, kelulusan, kepegawaian, asrama, fasilitas, pengaduan, buku tamu, PPDB, dan menu website.
 *
 * Transaksi uang dibuat lewat service (dengan waktu dimundurkan memakai Carbon::setTestNow) agar buku kas,
 * saldo, dan kuitansi tetap konsisten. Setiap bagian dilewati bila datanya sudah ada (aman diulang).
 * Hanya lokal/staging.
 */
class ModulesDemoSeeder extends Seeder
{
    private User $admin;

    private User $treasurer;

    private User $cashier;

    private AcademicYear $year;

    /** @var Collection<int, Unit> */
    private Collection $units;

    private CarbonImmutable $today;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ModulesDemoSeeder dilarang berjalan di lingkungan produksi.');
        }

        $this->admin = User::query()->where('username', 'admin.uji')->first()
            ?? User::role('admin')->orderBy('id')->firstOrFail();
        $this->treasurer = User::query()->where('username', 'bendahara.uji')->first() ?? $this->admin;
        $this->cashier = User::query()->where('username', 'kantin.uji')->first() ?? $this->admin;
        $this->year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $this->units = Unit::query()->where('is_active', true)->orderBy('id')->get();
        $this->today = CarbonImmutable::now('Asia/Makassar');

        Model::unguard();

        try {
            $sections = [
                'featureFlags', 'settings', 'lessonSchedules', 'extracurriculars', 'learningObjectives', 'graduations',
                'billing', 'payments', 'examPeriods', 'wallets', 'cashBook', 'bos', 'zis', 'payroll', 'ledger', 'cooperative', 'paymentOrders',
                'staffAttendance', 'dormitory', 'guestBook', 'helpdesk', 'facilities', 'ppdb', 'websiteMenus', 'extras',
            ];
            // `app:demo-fill` membatasi bagian lewat config `sekolah.demo.sections` (dipisah koma) agar data asli tidak tercampur.
            $only = array_filter(array_map('trim', explode(',', (string) config('sekolah.demo.sections', ''))));
            if ($only !== []) {
                $sections = array_values(array_intersect($sections, $only));
            }
            foreach ($sections as $section) {
                $this->section($section);
            }
        } finally {
            Carbon::setTestNow();
            Model::reguard();
        }
    }

    private function section(string $name): void
    {
        $started = microtime(true);
        try {
            $this->{$name}();
            $this->command?->info(sprintf('  %-20s ok (%.1f dtk)', $name, microtime(true) - $started));
        } catch (Throwable $e) {
            Carbon::setTestNow();
            $this->command?->error("  {$name} gagal: ".$e->getMessage());
        }
    }

    private function at(string $dateTime): void
    {
        Carbon::setTestNow(CarbonImmutable::parse($dateTime, 'Asia/Makassar'));
    }

    /** @return Collection<int, Student> */
    private function activeStudents(?int $unitId = null): Collection
    {
        return Student::query()
            ->where('status', StudentStatus::Active->value)
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->whereIn('id', Enrollment::query()->where('academic_year_id', $this->year->id)->select('student_id'))
            ->orderBy('id')
            ->get();
    }

    private function unit(string $code): Unit
    {
        return $this->units->firstWhere('code', $code) ?? $this->units->first();
    }

    // ---------------------------------------------------------------- Pengaturan

    private function featureFlags(): void
    {
        foreach (Feature::cases() as $feature) {
            FeatureFlag::query()->updateOrCreate(['key' => $feature->value], ['enabled' => true, 'updated_by' => $this->admin->id]);
        }
        Cache::forget('feature_flags.values');
    }

    private function settings(): void
    {
        $values = [
            'identity.foundation_name' => 'Yayasan Pendidikan Islam Amal Jaya Berkah',
            'identity.address' => 'Jl. Pemuda No. 12, Kel. Lamokato',
            'identity.city' => 'Kolaka',
            'identity.phone' => '0405-2321234',
            'identity.email' => 'info@madrasah-terpadu.test',
            'whatsapp.enabled' => false,
            'whatsapp.provider' => 'fonnte',
            'letterhead.line1' => 'YAYASAN PENDIDIKAN ISLAM AMAL JAYA BERKAH',
            'letterhead.line2' => 'MADRASAH TERPADU KOLAKA',
            'letterhead.address' => 'Jl. Pemuda No. 12, Kolaka, Sulawesi Tenggara 93511',
            'letterhead.contact' => 'Telp. 0405-2321234 · info@madrasah-terpadu.test',
        ];
        foreach ($values as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $this->admin->id]);
        }
        Cache::flush();
    }

    // ---------------------------------------------------------------- Akademik

    private function lessonSchedules(): void
    {
        if (LessonSchedule::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $classrooms = Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $this->year->id)->orderBy('name')->get();
        $periods = LessonPeriod::query()->where('unit_id', $unit->id)->where('is_break', false)->orderBy('sort_order')->get();
        $subjects = Subject::query()->where('unit_id', $unit->id)->orderBy('id')->pluck('id')->values();
        $teachers = User::query()->whereIn('username', ['guru.uji', 'ust.rahman', 'ust.ilham', 'ust.fajar', 'ustzh.aminah', 'ustzh.fatimah', 'kepala.uji'])
            ->orderBy('id')->pluck('id')->values();
        if ($teachers->count() < $classrooms->count()) {
            // Data asli tanpa akun guru demo: pakai akun berperan guru.
            $teachers = User::role('guru')->where('is_active', true)->orderBy('id')->limit(max(1, $classrooms->count()))->pluck('id')->values();
        }
        $rooms = Room::query()->whereHas('building', fn ($q) => $q->where('unit_id', $unit->id))->pluck('id')->values();

        if ($classrooms->isEmpty() || $periods->isEmpty() || $subjects->isEmpty() || $teachers->count() < $classrooms->count()) {
            throw new RuntimeException('Butuh rombel, jam pelajaran, mapel, dan guru yang cukup.');
        }

        foreach ($classrooms as $c => $classroom) {
            foreach (range(1, 5) as $weekday) {
                foreach ($periods as $p => $period) {
                    $slot = ($weekday - 1) * $periods->count() + $p;
                    LessonSchedule::query()->create([
                        'classroom_id' => $classroom->id,
                        'weekday' => $weekday,
                        'lesson_period_id' => $period->id,
                        'subject_id' => $subjects[($slot + $c) % $subjects->count()],
                        // Guru diputar per rombel sehingga tidak ada guru yang bentrok di jam yang sama.
                        'teacher_id' => $teachers[($c + $slot) % $classrooms->count()],
                        'room_id' => $rooms->isEmpty() ? null : $rooms[$c % $rooms->count()],
                    ]);
                }
            }
        }
    }

    private function extracurriculars(): void
    {
        if (ExtracurricularMember::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $students = $this->activeStudents($unit->id)->values();
        $grades = ['A', 'A', 'B', 'B', 'B', 'C'];
        $statuses = ['present', 'present', 'present', 'present', 'excused', 'absent'];
        if (! Extracurricular::query()->where('unit_id', $unit->id)->exists()) {
            foreach (['Pramuka', 'Tahfidz', 'Kaligrafi', 'Futsal'] as $name) {
                Extracurricular::query()->create(['unit_id' => $unit->id, 'name' => $name, 'coach_type' => 'external', 'coach_name' => 'Pembina (contoh)']);
            }
        }

        foreach (Extracurricular::query()->where('unit_id', $unit->id)->orderBy('id')->get() as $e => $ekskul) {
            foreach ($students as $i => $student) {
                if (($i + $e) % 3 !== 0) {
                    continue;
                }
                $member = ExtracurricularMember::query()->create([
                    'extracurricular_id' => $ekskul->id,
                    'student_id' => $student->id,
                    'academic_year_id' => $this->year->id,
                    'grade' => $grades[($i + $e) % count($grades)],
                    'notes' => $i % 2 === 0 ? 'Aktif dan disiplin mengikuti latihan.' : null,
                ]);
                foreach (range(0, 5) as $week) {
                    ExtracurricularAttendance::query()->create([
                        'extracurricular_member_id' => $member->id,
                        'met_on' => $this->today->subWeeks($week + 1)->startOfWeek()->addDays(4)->toDateString(),
                        'status' => $statuses[($i + $week) % count($statuses)],
                    ]);
                }
            }
        }
    }

    private function learningObjectives(): void
    {
        if (LearningObjective::query()->exists()) {
            return;
        }
        $templates = [
            'Matematika' => ['Membilang dan membandingkan bilangan sampai 100', 'Melakukan penjumlahan dan pengurangan bilangan cacah', 'Mengenal bangun datar dan sifat-sifatnya'],
            'Bahasa Indonesia' => ['Membaca nyaring teks pendek dengan lafal yang tepat', 'Menulis kalimat sederhana dengan huruf kapital dan tanda titik', 'Menceritakan kembali isi cerita secara lisan'],
            'Ilmu Pengetahuan Alam' => ['Mengidentifikasi bagian tubuh tumbuhan dan fungsinya', 'Menjelaskan perubahan wujud benda', 'Mengamati siklus air di lingkungan sekitar'],
            'Akidah Akhlak' => ['Melafalkan kalimat thayyibah dalam kehidupan sehari-hari', 'Meneladani sifat jujur Rasulullah', 'Membiasakan adab kepada orang tua dan guru'],
            'Fiqih' => ['Mempraktikkan tata cara wudu dengan benar', 'Menjelaskan rukun dan syarat sah salat', 'Mempraktikkan salat fardu berjamaah'],
            'Bahasa Arab' => ['Mengenal kosakata anggota tubuh dalam bahasa Arab', 'Memperkenalkan diri dengan ungkapan sederhana', 'Menyebutkan nama-nama hari dalam bahasa Arab'],
        ];
        foreach (Subject::query()->get() as $subject) {
            foreach (['1', '2', '3', '4', '5', '6'] as $grade) {
                foreach ($templates[$subject->name] ?? [] as $n => $description) {
                    LearningObjective::query()->create([
                        'subject_id' => $subject->id,
                        'grade' => $grade,
                        'code' => 'TP '.$grade.'.'.($n + 1),
                        'description' => $description,
                    ]);
                }
            }
        }
    }

    private function graduations(): void
    {
        if (Graduation::query()->exists()) {
            return;
        }
        $classroom = Classroom::query()->where('academic_year_id', $this->year->id)->where('name', '6-A')->first();
        if ($classroom === null) {
            return;
        }
        $students = Student::query()->whereIn('id', Enrollment::query()->where('classroom_id', $classroom->id)->select('student_id'))->orderBy('name')->get();
        foreach ($students as $i => $student) {
            $passed = $i !== $students->count() - 1;
            Graduation::query()->create([
                'student_id' => $student->id,
                'academic_year_id' => $this->year->id,
                'status' => $passed ? Graduation::PASSED : Graduation::FAILED,
                'letter_number' => $passed ? sprintf('%03d/SKL/MI/2026', $i + 1) : null,
                'decided_by' => $this->admin->id,
                'decided_at' => $this->today->subDays(2),
            ]);
        }
    }

    // ---------------------------------------------------------------- Keuangan siswa

    private function billing(): void
    {
        if (FeeType::query()->exists()) {
            return;
        }
        $fees = [
            ['MI', 'SPP MI', 'SPP', FeeRecurrence::Monthly, 150_000],
            ['MI', 'Uang Kegiatan MI', 'Kegiatan', FeeRecurrence::Once, 350_000],
            ['MI', 'Uang Buku & LKS', 'Buku', FeeRecurrence::Once, 275_000],
            ['RA', 'SPP RA', 'SPP', FeeRecurrence::Monthly, 100_000],
            ['TPQ', 'Infaq Bulanan TPQ', 'SPP', FeeRecurrence::Monthly, 50_000],
        ];

        $this->at('2026-07-13 08:00');
        $feeTypes = [];
        foreach ($fees as [$code, $name, $category, $recurrence, $amount]) {
            $feeTypes[$name] = FeeType::query()->create([
                'unit_id' => $this->unit($code)->id, 'name' => $name, 'category' => $category,
                'recurrence' => $recurrence->value, 'default_amount' => $amount, 'is_active' => true,
            ]);
        }

        // Keringanan: diberikan sebelum penerbitan agar ikut terhitung di tagihan.
        $sppMi = FeeType::query()->where('name', 'SPP MI')->firstOrFail();
        $mi = $this->activeStudents($this->unit('MI')->id)->values();
        foreach ([[0, 'percent', 50, 'Anak yatim'], [5, 'fixed', 50_000, 'Saudara kandung bersekolah di MI']] as [$idx, $kind, $value, $reason]) {
            if (isset($mi[$idx])) {
                StudentDiscount::query()->create([
                    'student_id' => $mi[$idx]->id, 'fee_type_id' => $sppMi->id, 'kind' => $kind, 'value' => $value,
                    'valid_from' => '2026-07-01', 'valid_until' => '2027-06-30', 'reason' => $reason, 'is_active' => true,
                    'created_by' => $this->treasurer->id,
                ]);
            }
        }

        $runs = app(BillingRunService::class);
        foreach ($feeTypes as $fee) {
            $runs->execute($this->treasurer, [
                'fee_type_id' => $fee->id, 'target_type' => 'unit', 'unit_id' => $fee->unit_id,
                'period_from' => '2026-07', 'period_to' => '2026-12', 'due_mode' => 'day', 'due_day' => 10,
            ]);
        }

    }

    private function payments(): void
    {
        if (Payment::query()->exists()) {
            return;
        }
        // Pembayaran: pola berbeda per siswa agar ada yang lunas, menunggak 1–3 bulan, dan belum bayar sama sekali.
        $payments = app(ManualPaymentService::class);
        $students = $this->activeStudents();
        foreach ($students as $i => $student) {
            $paidUntil = match ($i % 6) {
                0, 1 => '2026-11-01',
                2 => '2026-10-01',
                3 => '2026-09-01',
                4 => '2026-08-01',
                default => null,
            };
            if ($paidUntil === null) {
                continue;
            }

            $invoices = Invoice::query()->with('feeType')->where('student_id', $student->id)->whereHas('feeType', fn ($q) => $q->where('category', '!=', 'Koperasi'))->orderBy('period')->orderBy('id')->get();
            foreach ($invoices as $invoice) {
                $period = CarbonImmutable::parse($invoice->period ?? '2026-07-01');
                if ($period->toDateString() > $paidUntil) {
                    continue;
                }
                // Tagihan sekali dicicil siswa genap: separuh dulu.
                $isOnce = $invoice->feeType->recurrence === FeeRecurrence::Once;
                $amount = $isOnce && $i % 2 === 0 ? intdiv($invoice->remaining(), 2) : $invoice->remaining();
                if ($amount <= 0) {
                    continue;
                }
                $this->at($period->addDays(2 + ($i % 7))->format('Y-m-d').' 0'.(8 + $i % 2).':'.str_pad((string) (($i * 7) % 60), 2, '0', STR_PAD_LEFT));
                $method = $i % 4 === 3 ? PaymentMethod::Transfer : PaymentMethod::Cash;
                $payments->receive($this->treasurer, $student, $method, [['invoice_id' => $invoice->id, 'amount' => $amount]],
                    $method === PaymentMethod::Transfer ? 'TRF-'.Str::upper(Str::random(8)) : null);
            }
        }
        Carbon::setTestNow();

        // Bukti transfer dari wali yang menunggu diperiksa bendahara.
        $unpaid = Invoice::query()->where('paid_total', 0)->where('status', '!=', 'cancelled')
            ->whereDate('due_date', '<', $this->today->toDateString())->with('student.guardians')->orderBy('id')->limit(4)->get();
        foreach ($unpaid as $invoice) {
            $guardian = $invoice->student->guardians->first();
            if ($guardian === null) {
                continue;
            }
            TransferProof::query()->create([
                'invoice_id' => $invoice->id, 'student_id' => $invoice->student_id, 'guardian_id' => $guardian->id,
                'amount' => $invoice->remaining(), 'proof_path' => 'transfer-proofs/demo-bukti-transfer.jpg',
                'notes' => 'Transfer via BSI a.n. '.$guardian->name, 'status' => 'pending',
            ]);
        }
    }

    private function examPeriods(): void
    {
        if (ExamPeriod::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $spp = FeeType::query()->where('unit_id', $unit->id)->where('name', 'SPP MI')->first();
        $rows = [
            ['Penilaian Tengah Semester Ganjil', 'cbt', '2026-09-21', '2026-09-26', 'closed'],
            ['Penilaian Akhir Semester Ganjil', 'cbt', '2026-12-07', '2026-12-12', 'active'],
            ['Asesmen Madrasah Kelas 6', 'paper', '2027-03-15', '2027-03-20', 'draft'],
        ];
        foreach ($rows as [$name, $delivery, $from, $to, $status]) {
            $period = ExamPeriod::query()->create([
                'unit_id' => $unit->id, 'name' => $name, 'delivery' => $delivery, 'starts_on' => $from, 'ends_on' => $to,
                'status' => $status, 'created_by' => $this->treasurer->id,
            ]);
            if ($spp !== null) {
                ExamPeriodRequirement::query()->create([
                    'exam_period_id' => $period->id, 'fee_type_id' => $spp->id,
                    'period_until' => CarbonImmutable::parse($from)->subMonth()->startOfMonth()->toDateString(), 'invoice_scope' => 'up_to_period',
                ]);
            }
        }
    }

    private function wallets(): void
    {
        if (CanteenProduct::query()->whereHas('category')->doesntExist() || Wallet::query()->exists()) {
            return;
        }
        $wallet = app(WalletService::class);
        $pos = app(CanteenPosService::class);
        $students = $this->activeStudents($this->unit('MI')->id)->values();
        $products = CanteenProduct::query()->where('unit_id', $this->unit('MI')->id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))->orderBy('id')->get()->values();

        foreach ($students as $i => $student) {
            $w = $wallet->ensureWallet($student);
            $w->forceFill(['daily_limit' => [15_000, 20_000, 25_000][$i % 3]])->save();

            // Isi saldo tunai tiap awal bulan Sep–Nov.
            foreach (['2026-09-02', '2026-10-01', '2026-11-02'] as $m => $date) {
                $this->at($date.' 07:'.str_pad((string) (10 + $i), 2, '0', STR_PAD_LEFT));
                $wallet->topUp($student, [50_000, 75_000, 100_000][($i + $m) % 3], 'topup-cash:demo-'.$student->id.'-'.$m, $this->treasurer, 'Setor tunai di bendahara');
            }

            // Jajan kantin beberapa hari terakhir.
            foreach (range(1, 12) as $d) {
                $day = $this->today->subDays($d);
                if ($day->isWeekend() || ($i + $d) % 3 === 0) {
                    continue;
                }
                $this->at($day->format('Y-m-d').' 09:'.str_pad((string) (15 + $i % 40), 2, '0', STR_PAD_LEFT));
                $lines = [['product_id' => $products[($i + $d) % $products->count()]->id, 'qty' => 1]];
                if ($d % 2 === 0) {
                    $lines[] = ['product_id' => $products[($i + $d + 3) % $products->count()]->id, 'qty' => 1];
                }
                try {
                    $pos->purchaseCart($this->cashier, $student, $lines, 0, null, (string) Str::uuid());
                } catch (Throwable) {
                    // Stok habis atau saldo tidak cukup: dilewati, sama seperti di kasir.
                }
            }
        }
        $students->first() && Wallet::query()->where('student_id', $students->last()->id)->update(['is_frozen' => true]);
        Carbon::setTestNow();
    }

    // ---------------------------------------------------------------- Akuntansi & kas

    private function cashBook(): void
    {
        $unit = $this->unit('MI');
        if (CashEntry::query()->whereNull('source_type')->where('unit_id', $unit->id)->exists()) {
            return;
        }
        $ledger = app(CashLedgerService::class);
        $cashBoxes = app(CashBoxService::class);
        $acc = CashAccount::query()->where('unit_id', $unit->id)->get()->keyBy('name');
        $need = ['Hibah & donasi', 'Sewa gedung', 'Biaya operasional', 'Biaya listrik, air & internet', 'Biaya program', 'Biaya pembangunan'];
        foreach ($need as $n) {
            if (! $acc->has($n)) {
                throw new RuntimeException("Pos akun {$n} belum ada (jalankan LegacyMenusDemoSeeder).");
            }
        }

        // Alokasi dana: biaya program hanya boleh dari hibah, pembangunan dari hibah & sewa.
        $acc['Biaya program']->allowedFundingAccounts()->syncWithoutDetaching([$acc['Hibah & donasi']->id]);
        $acc['Biaya pembangunan']->allowedFundingAccounts()->syncWithoutDetaching([$acc['Hibah & donasi']->id, $acc['Sewa gedung']->id]);

        $incomes = [
            ['2026-07-20', 'Hibah & donasi', 15_000_000, 'bank', 'Donatur Hamba Allah', 'Hibah renovasi musala'],
            ['2026-08-05', 'Sewa gedung', 1_500_000, 'cash', 'Panitia Walimah Bpk. Arif', 'Sewa aula Agustus'],
            ['2026-09-10', 'Hibah & donasi', 5_000_000, 'bank', 'PT Antam UBPN Kolaka', 'CSR perlengkapan kelas'],
            ['2026-10-03', 'Sewa gedung', 1_500_000, 'cash', 'Majelis Taklim Al-Ikhlas', 'Sewa aula Oktober'],
            ['2026-11-07', 'Sewa gedung', 750_000, 'cash', 'Remaja Masjid', 'Sewa ruang kelas pelatihan'],
        ];
        foreach ($incomes as [$date, $account, $amount, $box, $party, $desc]) {
            $this->at($date.' 10:00');
            $ledger->record(['unit_id' => $unit->id, 'entry_date' => $date, 'cash_account_id' => $acc[$account]->id, 'amount' => $amount,
                'cash_box_id' => $cashBoxes->defaultFor($unit->id, $box)->id, 'counterparty' => $party, 'description' => $desc], $this->treasurer);
        }

        $spp = CashAccount::query()->where('unit_id', $unit->id)->where('direction', 'in')->where('name', 'like', 'Tagihan · SPP%')->value('name') ?? 'Sewa gedung';
        $expenses = [
            ['2026-07-25', 'Biaya pembangunan', 'Hibah & donasi', 9_500_000, 'bank', 'TB Sinar Jaya', 'Material renovasi musala'],
            ['2026-08-10', 'Biaya listrik, air & internet', $spp, 850_000, 'cash', 'PLN / PDAM / Telkom', 'Tagihan utilitas Juli'],
            ['2026-09-11', 'Biaya program', 'Hibah & donasi', 3_200_000, 'bank', 'CV Edu Media', 'Pengadaan proyektor kelas 5 & 6'],
            ['2026-09-12', 'Biaya listrik, air & internet', $spp, 910_000, 'cash', 'PLN / PDAM / Telkom', 'Tagihan utilitas Agustus'],
            ['2026-10-08', 'Biaya operasional', $spp, 640_000, 'cash', 'Toko ATK Berkah', 'ATK dan kertas ujian PTS'],
            ['2026-10-12', 'Biaya listrik, air & internet', $spp, 880_000, 'cash', 'PLN / PDAM / Telkom', 'Tagihan utilitas September'],
            ['2026-11-10', 'Biaya listrik, air & internet', $spp, 905_000, 'cash', 'PLN / PDAM / Telkom', 'Tagihan utilitas Oktober'],
            ['2026-11-18', 'Biaya operasional', 'Sewa gedung', 450_000, 'cash', 'Bengkel Pak Udin', 'Servis pompa air'],
        ];
        foreach ($expenses as [$date, $account, $funding, $amount, $box, $party, $desc]) {
            $fund = $acc[$funding] ?? CashAccount::query()->where('unit_id', $unit->id)->where('name', $funding)->first();
            if ($fund === null) {
                continue;
            }
            $this->at($date.' 13:00');
            try {
                $ledger->record(['unit_id' => $unit->id, 'entry_date' => $date, 'cash_account_id' => $acc[$account]->id, 'amount' => $amount,
                    'cash_box_id' => $cashBoxes->defaultFor($unit->id, $box)->id, 'funding_account_id' => $fund->id, 'counterparty' => $party, 'description' => $desc], $this->treasurer);
            } catch (Throwable $e) {
                $this->command?->warn("    lewati pengeluaran {$desc}: ".$e->getMessage());
            }
        }
        Carbon::setTestNow();
    }

    private function bos(): void
    {
        if (BosTranche::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $bos = app(BosService::class);
        $bankBoxId = app(CashBoxService::class)->defaultFor($unit->id, 'bank')->id;

        $this->at('2026-02-16 10:00');
        $t1 = $bos->receiveTranche(['unit_id' => $unit->id, 'fiscal_year' => 2026, 'fund_type' => 'reguler', 'name' => 'Tahap 1',
            'received_date' => '2026-02-16', 'amount' => 48_600_000, 'cash_box_id' => $bankBoxId, 'reference_no' => 'SP2D/BOS/2026/01'], $this->treasurer);
        $this->at('2026-08-14 10:00');
        $t2 = $bos->receiveTranche(['unit_id' => $unit->id, 'fiscal_year' => 2026, 'fund_type' => 'reguler', 'name' => 'Tahap 2',
            'received_date' => '2026-08-14', 'amount' => 48_600_000, 'cash_box_id' => $bankBoxId, 'reference_no' => 'SP2D/BOS/2026/02'], $this->treasurer);

        $plan = [
            [$t1, '01', 'Pengembangan perpustakaan', 9_000_000, [['2026-03-10', 4_250_000, 'CV Pustaka Ilmu', 'Pembelian buku teks utama kelas 1–6']]],
            [$t1, '03', 'Kegiatan pembelajaran & ekstrakurikuler', 12_000_000, [['2026-04-02', 3_600_000, 'Toko Olahraga Jaya', 'Perlengkapan futsal & pramuka'], ['2026-05-20', 2_750_000, 'Panitia PAS', 'Konsumsi & ATK PAS genap']]],
            [$t1, '07', 'Langganan daya & jasa', 8_400_000, [['2026-03-05', 1_400_000, 'PLN', 'Listrik Februari'], ['2026-04-05', 1_400_000, 'PLN', 'Listrik Maret'], ['2026-05-05', 1_400_000, 'PLN', 'Listrik April']]],
            [$t1, '12', 'Pembayaran honor', 19_200_000, [['2026-03-28', 6_400_000, 'Guru honorer', 'Honor GTT Januari–Februari'], ['2026-05-29', 6_400_000, 'Guru honorer', 'Honor GTT Maret–April']]],
            [$t2, '05', 'Pemeliharaan sarana & prasarana', 15_000_000, [['2026-08-28', 6_850_000, 'UD Bangun Mandiri', 'Pengecatan ruang kelas'], ['2026-10-15', 2_300_000, 'Servis AC Barokah', 'Servis AC dan kipas']]],
            [$t2, '06', 'Penyediaan alat multimedia', 18_000_000, [['2026-09-22', 11_500_000, 'CV Digital Edu', 'Laptop guru 2 unit']]],
            [$t2, '07', 'Langganan daya & jasa', 8_400_000, [['2026-09-05', 1_400_000, 'PLN', 'Listrik Agustus'], ['2026-10-05', 1_400_000, 'PLN', 'Listrik September'], ['2026-11-05', 1_400_000, 'PLN', 'Listrik Oktober']]],
        ];
        foreach ($plan as [$tranche, $code, $name, $budget, $expenses]) {
            $activity = $bos->saveActivity($tranche, ['code' => $code, 'name' => $name, 'budget' => $budget], $this->treasurer);
            foreach ($expenses as $n => [$date, $amount, $vendor, $desc]) {
                $this->at($date.' 11:00');
                $bos->recordExpense($activity, ['spent_date' => $date, 'amount' => $amount, 'cash_box_id' => $bankBoxId, 'vendor' => $vendor,
                    'description' => $desc, 'reference_no' => 'BKU-BOS-'.str_replace('-', '', $date).'-'.($n + 1)], $this->treasurer);
            }
        }
        Carbon::setTestNow();
    }

    private function zis(): void
    {
        if (ZisTransaction::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $zis = app(ZisService::class);
        $cashBoxes = app(CashBoxService::class);
        $rows = [
            ['2026-08-07', 'receipt', 'infaq', 1_250_000, 'cash', 'student', 'Infaq Jumat siswa kelas 1–6'],
            ['2026-08-21', 'receipt', 'shodaqoh', 2_000_000, 'bank', 'guardian', 'Hj. Nurhayati (wali kelas 4-A)'],
            ['2026-09-04', 'receipt', 'infaq', 1_340_000, 'cash', 'student', 'Infaq Jumat siswa kelas 1–6'],
            ['2026-09-15', 'receipt', 'zakat_mal', 5_000_000, 'bank', 'public', 'H. Muhammad Saleh'],
            ['2026-10-02', 'receipt', 'infaq', 1_180_000, 'cash', 'student', 'Infaq Jumat siswa kelas 1–6'],
            ['2026-10-10', 'receipt', 'shodaqoh', 600_000, 'cash', 'staff', 'Dewan guru MI'],
            ['2026-09-20', 'distribution', 'zakat_mal', 2_500_000, 'bank', 'student_aid', 'Bantuan 5 siswa yatim'],
            ['2026-09-20', 'distribution', 'zakat_mal', 500_000, 'cash', 'amil', 'Panitia ZIS madrasah'],
            ['2026-10-14', 'distribution', 'infaq', 1_500_000, 'cash', 'social', 'Santunan korban banjir Wolo'],
            ['2026-11-06', 'distribution', 'shodaqoh', 800_000, 'cash', 'fakir', 'Paket sembako 8 keluarga'],
        ];
        foreach ($rows as [$date, $kind, $category, $amount, $box, $party, $name]) {
            $this->at($date.' 10:30');
            $zis->record(['unit_id' => $unit->id, 'kind' => $kind, 'category' => $category, 'transaction_date' => $date, 'amount' => $amount,
                'cash_box_id' => $cashBoxes->defaultFor($unit->id, $box)->id, 'party_type' => $party, 'party_name' => $name], $this->treasurer);
        }
        Carbon::setTestNow();
    }

    private function payroll(): void
    {
        $unit = $this->unit('MI');
        if (PayrollSlip::query()->exists()) {
            $this->payPayroll($unit);

            return;
        }
        StaffProfile::query()->where('unit_id', $unit->id)->where('base_salary', 0)->update(['base_salary' => 1_250_000, 'allowance' => 200_000, 'hourly_rate' => 20_000]);

        $payroll = app(PayrollService::class);
        foreach (['2026-09-01', '2026-10-01', '2026-11-01'] as $m => $period) {
            $p = CarbonImmutable::parse($period);
            $this->at($p->addDays(24)->format('Y-m-d').' 09:00');
            $payroll->generateDrafts($unit->id, $p, $this->treasurer);
            foreach (PayrollSlip::query()->whereDate('period', $period)->with('staff')->get() as $i => $slip) {
                $payroll->saveDraft($slip->staff, $p, [
                    'base_salary' => $slip->base_salary, 'allowance' => $slip->allowance, 'hourly_rate' => $slip->hourly_rate,
                    'teaching_hours' => $slip->hourly_rate > 0 ? 24 + (($i + $m) % 4) * 2 : 0,
                    'bonus' => $m === 2 && $i % 2 === 0 ? 100_000 : 0,
                    'attendance_deduction' => $slip->attendance_deduction, 'loan_deduction' => $i === 1 ? 150_000 : 0,
                    'other_deduction' => 0, 'notes' => $slip->notes,
                ], $this->treasurer, $slip);
            }
        }
        Carbon::setTestNow();
        $this->payPayroll($unit);
    }

    /** Gaji September & Oktober dibayar dari kas SPP; November tetap draf. */
    private function payPayroll(Unit $unit): void
    {
        if (PayrollSlip::query()->where('status', PayrollSlip::PAID)->exists()) {
            return;
        }
        $payroll = app(PayrollService::class);
        // Gaji ditalangi yayasan: SPP satu unit tidak cukup menutup gaji semua pegawai.
        $funding = CashAccount::query()->firstOrCreate(['unit_id' => $unit->id, 'name' => 'Subsidi yayasan'], ['code' => '4.5', 'direction' => 'in', 'is_active' => true]);
        foreach (['2026-09-01', '2026-10-01'] as $period) {
            $paidOn = CarbonImmutable::parse($period)->addDays(27);
            $this->at($paidOn->format('Y-m-d').' 08:00');
            $total = PayrollSlip::query()->whereDate('period', $period)->where('status', PayrollSlip::DRAFT)->get()->sum(fn (PayrollSlip $s): int => $s->net());
            app(CashLedgerService::class)->record(['unit_id' => $unit->id, 'entry_date' => $paidOn->toDateString(), 'cash_account_id' => $funding->id,
                'amount' => $total, 'cash_box_id' => app(CashBoxService::class)->defaultFor($unit->id, 'bank')->id, 'counterparty' => 'Yayasan', 'reference_no' => 'YYS/GJ/'.$paidOn->format('Ym'),
                'description' => 'Subsidi gaji pegawai '.$paidOn->translatedFormat('F Y')], $this->treasurer);
            $this->at($paidOn->format('Y-m-d').' 10:00');
            $payroll->pay(array_values(PayrollSlip::query()->whereDate('period', $period)->where('status', PayrollSlip::DRAFT)->pluck('id')->map(fn ($id): int => (int) $id)->all()),
                $funding->id, app(CashBoxService::class)->defaultFor($unit->id, 'cash')->id, $paidOn->toDateString(), $this->treasurer);
        }
        Carbon::setTestNow();
    }

    /**
     * Pembukuan berpasangan (ADR-037): bagan akun rinci, pemetaan pos kas, jurnal saldo awal & penyesuaian.
     * Jurnal transaksi kas tidak disimpan; diturunkan dari Buku Kas saat laporan dibuat.
     */
    private function ledger(): void
    {
        if (Journal::query()->exists()) {
            return;
        }
        $accounts = app(LedgerAccountService::class);
        $journals = app(JournalService::class);

        foreach ($this->units as $unit) {
            $sys = $accounts->ensureDefaults($unit->id);
            $extra = [];
            foreach ([
                ['1-200', 'Piutang Tagihan Siswa', 'asset'],
                ['1-300', 'Perlengkapan & ATK', 'asset'],
                ['1-400', 'Peralatan & Multimedia', 'asset'],
                ['1-410', 'Akumulasi Penyusutan Peralatan', 'asset'],
                ['1-500', 'Gedung & Bangunan', 'asset'],
                ['2-300', 'Utang Usaha', 'liability'],
                ['2-400', 'Pendapatan Diterima di Muka', 'liability'],
                ['4-200', 'Pendapatan Hibah & Donasi', 'income'],
                ['4-400', 'Pendapatan Sewa Aset', 'income'],
                ['4-500', 'Subsidi Yayasan', 'income'],
                ['5-100', 'Beban Operasional Kantor', 'expense'],
                ['5-400', 'Beban Listrik, Air & Internet', 'expense'],
                ['5-500', 'Beban Program Pendidikan', 'expense'],
                ['5-600', 'Beban Penyusutan', 'expense'],
                ['5-700', 'Beban Pemakaian Perlengkapan', 'expense'],
            ] as [$code, $name, $type]) {
                $extra[$code] = LedgerAccount::query()->firstOrCreate(
                    ['unit_id' => $unit->id, 'code' => $code],
                    ['name' => $name, 'type' => $type, 'is_active' => true],
                )->id;
            }

            $x = static fn (string $code): int => $extra[$code] ?? throw new RuntimeException("Akun {$code} tidak ada.");

            // ADR-050 butir 5: setiap pos kas otomatis punya akun pembukuan sendiri (1:1), tanpa pemetaan.
            foreach (CashAccount::query()->where('unit_id', $unit->id)->get() as $cash) {
                $accounts->ensureCashAccountLedger($cash);
            }

            $scale = $unit->code === 'MI' ? 1 : ($unit->code === 'RA' ? 0.3 : 0.15);
            $amt = static fn (int $v): int => (int) (round($v * $scale / 1000) * 1000);
            $line = static fn (int $id, int $d, int $c, ?string $memo = null): array => ['ledger_account_id' => $id, 'debit' => $d, 'credit' => $c, 'memo' => $memo];
            $entries = [
                ['2026-07-01', 'Saldo awal tahun pelajaran 2026/2027', [
                    $line($sys['kas'], $amt(125_000_000), 0, 'Saldo kas tunai per 30 Juni'),
                    $line($sys['bank'], $amt(210_000_000), 0, 'Saldo rekening per 30 Juni'),
                    $line($x('1-200'), $amt(18_500_000), 0, 'Tunggakan tagihan tahun lalu'),
                    $line($x('1-300'), $amt(4_200_000), 0, 'Stok ATK & kertas'),
                    $line($x('1-400'), $amt(96_000_000), 0, 'Laptop, proyektor, printer'),
                    $line($x('1-410'), 0, $amt(24_000_000), 'Penyusutan s.d. Juni'),
                    $line($x('1-500'), $amt(850_000_000), 0, 'Gedung kelas & musala'),
                    $line($x('2-300'), 0, $amt(6_700_000), 'Utang ke TB Sinar Jaya'),
                    $line($sys['equity'], 0, $amt(125_000_000) + $amt(210_000_000) + $amt(18_500_000) + $amt(4_200_000) + $amt(96_000_000) - $amt(24_000_000) + $amt(850_000_000) - $amt(6_700_000), 'Ekuitas awal'),
                ]],
                ['2026-07-31', 'Penyusutan peralatan Juli', [$line($x('5-600'), $amt(2_000_000), 0), $line($x('1-410'), 0, $amt(2_000_000))]],
                ['2026-08-31', 'Penyusutan peralatan Agustus', [$line($x('5-600'), $amt(2_000_000), 0), $line($x('1-410'), 0, $amt(2_000_000))]],
                ['2026-09-30', 'Penyusutan peralatan September', [$line($x('5-600'), $amt(2_000_000), 0), $line($x('1-410'), 0, $amt(2_000_000))]],
                ['2026-10-31', 'Penyusutan peralatan Oktober', [$line($x('5-600'), $amt(2_000_000), 0), $line($x('1-410'), 0, $amt(2_000_000))]],
                ['2026-09-30', 'Pemakaian ATK triwulan I', [$line($x('5-700'), $amt(1_650_000), 0, 'Hasil stok opname'), $line($x('1-300'), 0, $amt(1_650_000))]],
                ['2026-10-20', 'Pelunasan utang material ke TB Sinar Jaya', [$line($x('2-300'), $amt(6_700_000), 0), $line($sys['bank'], 0, $amt(6_700_000), 'Transfer BRI')]],
                ['2026-11-15', 'Pemindahan kas tunai ke rekening bank', [$line($sys['bank'], $amt(20_000_000), 0, 'Setoran tunai'), $line($sys['kas'], 0, $amt(20_000_000))]],
                ['2026-11-20', 'Pengakuan piutang SPP November belum dibayar', [$line($x('1-200'), $amt(7_800_000), 0), $line($sys['fees'], 0, $amt(7_800_000))]],
            ];
            $toFix = null;
            foreach ($entries as $i => [$date, $desc, $lines]) {
                $this->at($date.' 15:00');
                $journal = $journals->create($unit->id, $date, $desc, $lines, $this->treasurer);
                if ($i === 8) {
                    $toFix = $journal;
                }
            }
            if ($unit->code === 'MI' && $toFix !== null) {
                $this->at('2026-11-22 09:00');
                $journals->reverse($toFix, 'Salah nominal, piutang SPP November dicatat ulang', $this->treasurer);
                $this->at('2026-11-22 09:10');
                $journals->create($unit->id, '2026-11-22', 'Pengakuan piutang SPP November (perbaikan)', [
                    $line($x('1-200'), 7_150_000, 0), $line($sys['fees'], 0, 7_150_000),
                ], $this->treasurer);
            }
        }
        Carbon::setTestNow();
    }

    private function cooperative(): void
    {
        if (CooperativeProduct::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $cats = ProductCategory::query()->where('unit_id', $unit->id)->where('module', 'cooperative')->get()->keyBy('name');
        $uniform = $cats['Seragam & atribut'] ?? null;
        $stationery = $cats['Alat tulis & buku'] ?? null;
        if ($uniform === null || $stationery === null) {
            throw new RuntimeException('Kategori koperasi belum ada (jalankan LegacyMenusDemoSeeder).');
        }
        $items = [
            [$uniform, 'Seragam batik madrasah', ['S' => 95_000, 'M' => 105_000, 'L' => 115_000], 20],
            [$uniform, 'Seragam olahraga', ['S' => 85_000, 'M' => 90_000, 'L' => 95_000], 15],
            [$uniform, 'Jilbab putih', ['M' => 35_000, 'L' => 40_000], 30],
            [$uniform, 'Dasi & topi', ['-' => 25_000], 40],
            [$stationery, 'Buku tulis isi 38 (1 pak)', ['-' => 32_000], 50],
            [$stationery, 'LKS Tematik semester ganjil', ['-' => 45_000], 60],
            [$stationery, "Iqro' jilid 1–6", ['-' => 30_000], 25],
        ];
        $products = collect();
        foreach ($items as [$cat, $name, $sizes, $stock]) {
            foreach ($sizes as $size => $price) {
                $products->push(CooperativeProduct::query()->create([
                    'unit_id' => $unit->id, 'product_category_id' => $cat->id, 'name' => $name, 'size' => $size,
                    'price' => $price, 'stock' => $stock, 'is_active' => true,
                ]));
            }
        }

        $sales = app(CooperativeSaleService::class);
        foreach ($this->activeStudents($unit->id)->values() as $i => $student) {
            if ($i % 2 !== 0) {
                continue;
            }
            $this->at($this->today->subDays(3 + $i)->format('Y-m-d').' 10:00');
            try {
                $sales->sell($this->treasurer, $student, $products[$i % $products->count()], 1 + $i % 2, $i % 4 === 0 ? 'wallet' : 'invoice');
            } catch (Throwable) {
                // Saldo kurang: dilewati.
            }
        }
        Carbon::setTestNow();
    }

    private function paymentOrders(): void
    {
        if (PaymentOrder::query()->exists()) {
            return;
        }
        $statuses = ['pending', 'expired', 'pending', 'failed', 'cancelled'];
        $invoices = Invoice::query()->whereColumn('paid_total', '<', 'amount')->where('status', '!=', 'cancelled')
            ->with('student.guardians')->orderBy('student_id')->orderBy('period')->get()->groupBy('student_id')->take(5);
        $n = 0;
        foreach ($invoices as $studentInvoices) {
            $student = $studentInvoices->first()->student;
            $guardian = $student->guardians->first();
            if ($guardian === null) {
                continue;
            }
            $items = $studentInvoices->take(2);
            $status = $statuses[$n % count($statuses)];
            $created = $this->today->subDays(1 + $n * 2)->setTime(19, 30);
            $order = PaymentOrder::query()->create([
                'order_id' => 'INV-DEMO-'.$created->format('Ymd').'-'.Str::upper(Str::random(6)),
                'purpose' => 'invoices', 'student_id' => $student->id, 'guardian_id' => $guardian->id,
                'gross_amount' => $items->sum(fn (Invoice $i): int => $i->remaining()), 'status' => $status,
                'snap_token' => $status === 'pending' ? (string) Str::uuid() : null,
                'expires_at' => $created->addDay(), 'payment_type' => ['bank_transfer', 'qris', 'echannel'][$n % 3],
                'created_at' => $created, 'updated_at' => $created,
            ]);
            foreach ($items as $invoice) {
                PaymentOrderItem::query()->create(['payment_order_id' => $order->id, 'invoice_id' => $invoice->id,
                    'description' => $invoice->description, 'amount' => $invoice->remaining()]);
            }
            $n++;
        }
    }

    // ---------------------------------------------------------------- Kepegawaian

    private function staffAttendance(): void
    {
        $unit = $this->unit('MI');
        if (StaffAttendancePenalty::query()->doesntExist()) {
            foreach ([['Terlambat > 15 menit', 'late', 15, 10_000], ['Alpa tanpa keterangan', 'absent', 0, 50_000], ['Pulang sebelum waktunya', 'early_leave', 30, 15_000], ['Izin pribadi', 'leave', 0, 0]] as [$name, $kind, $min, $amount]) {
                StaffAttendancePenalty::query()->create(['unit_id' => $unit->id, 'name' => $name, 'kind' => $kind, 'min_minutes' => $min, 'amount' => $amount, 'is_active' => true]);
            }
        }
        if (StaffAttendance::query()->exists()) {
            return;
        }
        $staff = User::query()->whereIn('id', StaffProfile::query()->select('user_id'))->where('is_active', true)->orderBy('id')->get();
        foreach ($staff as $s => $user) {
            foreach (range(1, 25) as $d) {
                $day = $this->today->subDays($d);
                if ($day->isWeekend()) {
                    continue;
                }
                $roll = ($s * 7 + $d) % 20;
                $status = match (true) {
                    $roll === 0 => 'absent', $roll === 1 => 'sick', $roll === 2 => 'leave', $roll < 6 => 'late', default => 'present',
                };
                $in = in_array($status, ['present', 'late'], true)
                    ? $day->setTime(6, 50)->addMinutes($status === 'late' ? 20 + $roll * 3 : ($s + $d) % 25) : null;
                StaffAttendance::query()->create([
                    'user_id' => $user->id, 'work_date' => $day->toDateString(), 'check_in_at' => $in,
                    'check_out_at' => $in?->setTime(14, 5)->addMinutes(($s * 3 + $d) % 40), 'status' => $status,
                    'source' => $in !== null && $d % 3 === 0 ? 'biometric' : 'manual', 'note' => $status === 'sick' ? 'Surat dokter' : null,
                ]);
                if ($in !== null && $d <= 5) {
                    BiometricLog::query()->create([
                        'unit_id' => $unit->id, 'device_name' => 'Solution X100C Ruang Guru', 'device_pin' => (string) (100 + $user->id),
                        'person_name' => $user->name, 'person_type' => 'staff', 'user_id' => $user->id, 'scanned_at' => $in,
                        'direction' => 'in', 'verify_mode' => $s % 3 === 0 ? 'face' : 'fingerprint', 'sync_status' => 'matched',
                    ]);
                }
            }
        }
        BiometricLog::query()->create(['unit_id' => $unit->id, 'device_name' => 'Solution X100C Ruang Guru', 'device_pin' => '999',
            'person_name' => 'Tidak dikenal', 'person_type' => 'staff', 'scanned_at' => $this->today->subDay()->setTime(7, 2),
            'direction' => 'in', 'verify_mode' => 'card', 'sync_status' => 'recorded']);

        $leaves = [['guru.uji', 'sick', 4, 3, 'Demam dan flu, istirahat sesuai saran dokter', 'approved'], ['ust.rahman', 'duty', -1, -2, 'Diklat Kurikulum Merdeka di Kemenag Kolaka', 'pending'],
            ['ustzh.aminah', 'leave', 10, 10, 'Menghadiri pernikahan keluarga di Kendari', 'approved'], ['gerbang.uji', 'leave', -5, -5, 'Urusan keluarga', 'rejected']];
        foreach ($leaves as [$username, $type, $from, $to, $reason, $status]) {
            $user = User::query()->where('username', $username)->first();
            if ($user === null) {
                continue;
            }
            StaffLeaveRequest::query()->create(['user_id' => $user->id, 'type' => $type, 'starts_on' => $this->today->subDays($from)->toDateString(),
                'ends_on' => $this->today->subDays($to)->toDateString(), 'reason' => $reason, 'status' => $status,
                'decided_by' => $status === 'pending' ? null : $this->admin->id, 'decided_at' => $status === 'pending' ? null : $this->today->subDays(max($from, 0) + 1)]);
        }
    }

    // ---------------------------------------------------------------- Kesiswaan & layanan

    private function dormitory(): void
    {
        if (DormitoryRoom::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $rooms = [
            'L' => [DormitoryRoom::query()->create(['unit_id' => $unit->id, 'name' => 'Kamar Abu Bakar', 'building' => 'Asrama Putra', 'gender' => 'L', 'capacity' => 8, 'is_active' => true]),
                DormitoryRoom::query()->create(['unit_id' => $unit->id, 'name' => 'Kamar Umar', 'building' => 'Asrama Putra', 'gender' => 'L', 'capacity' => 8, 'is_active' => true])],
            'P' => [DormitoryRoom::query()->create(['unit_id' => $unit->id, 'name' => 'Kamar Khadijah', 'building' => 'Asrama Putri', 'gender' => 'P', 'capacity' => 8, 'is_active' => true]),
                DormitoryRoom::query()->create(['unit_id' => $unit->id, 'name' => 'Kamar Aisyah', 'building' => 'Asrama Putri', 'gender' => 'P', 'capacity' => 6, 'is_active' => true])],
        ];
        $students = $this->activeStudents($unit->id)->values();
        $placed = collect();
        foreach ($students as $i => $student) {
            if ($i % 2 !== 0) {
                continue;
            }
            $g = $student->gender === Gender::Female ? 'P' : 'L';
            DormitoryPlacement::query()->create(['dormitory_room_id' => $rooms[$g][intdiv($i, 2) % 2]->id, 'student_id' => $student->id,
                'placed_on' => '2026-07-12', 'placed_by' => $this->admin->id]);
            $placed->push($student);
        }

        $reasons = ['Libur akhir pekan bersama keluarga', 'Sakit, dirawat di rumah', 'Menghadiri pernikahan kakak', 'Kontrol gigi ke dokter'];
        foreach ($placed->take(6) as $i => $student) {
            $out = $this->today->subDays(2 + $i * 3);
            $status = $i < 2 ? 'out' : ($i === 5 ? 'cancelled' : 'returned');
            BoardingPass::query()->create(['unit_id' => $unit->id, 'student_id' => $student->id, 'reason' => $reasons[$i % 4],
                'pickup_name' => 'Wali '.$student->name, 'pickup_relation' => $i % 2 === 0 ? 'Ayah' : 'Ibu', 'departure_date' => $out->toDateString(),
                'expected_return_date' => $out->addDays(2)->toDateString(), 'returned_at' => $status === 'returned' ? $out->addDays(2)->setTime(16, 0) : null,
                'status' => $status, 'recorded_by' => $this->admin->id]);
        }
    }

    private function guestBook(): void
    {
        if (GuestBookEntry::query()->exists()) {
            return;
        }
        $unit = $this->unit('MI');
        $rows = [
            ['Drs. H. Baharuddin', 'Kemenag Kab. Kolaka', '081245678901', 'Monitoring akreditasi madrasah', 'Kepala Madrasah', 1],
            ['Sitti Rahmah', 'Wali murid kelas 3-A', '085241112233', 'Konsultasi perkembangan belajar anak', 'Wali kelas 3-A', 2],
            ['Andi Firman', 'CV Digital Edu', '081355667788', 'Pengantaran laptop pesanan BOS', 'Bendahara', 5],
            ['Nur Aisyah, S.Pd', 'MI Negeri 1 Kolaka', '082190908080', 'Studi banding program tahfidz', 'Koordinator tahfidz', 8],
            ['Bripka Hasanuddin', 'Polsek Kolaka', '081343210987', 'Sosialisasi keselamatan berlalu lintas', 'Kepala Madrasah', 12],
            ['Muh. Yusuf', 'Wali murid kelas 1-A', '085299887766', 'Mengurus surat pindah sekolah', 'Tata usaha', 0],
        ];
        foreach ($rows as [$name, $institution, $phone, $purpose, $meet, $daysAgo]) {
            $arrived = $this->today->subDays($daysAgo)->setTime(8 + $daysAgo % 4, 15);
            GuestBookEntry::query()->create(['unit_id' => $unit->id, 'visit_date' => $arrived->toDateString(), 'visitor_name' => $name,
                'institution' => $institution, 'phone' => $phone, 'purpose' => $purpose, 'meet_with' => $meet, 'arrived_at' => $arrived->format('H:i'),
                'left_at' => $daysAgo === 0 ? null : $arrived->addMinutes(45)->format('H:i'), 'recorded_by' => $this->admin->id]);
        }
    }

    private function helpdesk(): void
    {
        if (HelpdeskTicket::query()->where('ticket_code', 'like', 'HD-DEMO-0%')->exists()) {
            return;
        }
        $wali = User::query()->role('wali')->orderBy('id')->limit(4)->get()->values();
        $rows = [
            ['fasilitas', 'high', 'Atap kelas 2-A bocor saat hujan', 'Air menetes di meja siswa barisan belakang saat hujan deras kemarin siang.', 'in_progress', 'Sudah dicek tukang, perbaikan dijadwalkan Sabtu ini.'],
            ['keuangan', 'normal', 'Kuitansi SPP Oktober belum diterima', 'Sudah bayar tunai tanggal 5 Oktober tetapi kuitansi belum muncul di aplikasi.', 'resolved', 'Kuitansi sudah terbit, silakan cek menu Tagihan.'],
            ['akademik', 'normal', 'Jadwal remedial Matematika', 'Mohon informasi jadwal remedial PTS Matematika kelas 4.', 'open', null],
            ['layanan', 'low', 'Permohonan surat keterangan aktif', 'Untuk keperluan beasiswa dari kantor ayah.', 'closed', 'Surat dapat diambil di tata usaha.'],
            ['lainnya', 'low', 'Usul kegiatan market day', 'Bagaimana kalau ada market day setiap akhir bulan untuk melatih wirausaha anak?', 'open', null],
        ];
        foreach ($rows as $i => [$category, $priority, $subject, $description, $status, $response]) {
            $reporter = $wali[$i % max(1, $wali->count())] ?? $this->admin;
            $answered = $status !== 'open';
            HelpdeskTicket::query()->create(['unit_id' => $this->unit('MI')->id, 'ticket_code' => sprintf('HD-DEMO-%03d', $i + 1),
                'reporter_user_id' => $reporter->id, 'category' => $category, 'priority' => $priority, 'subject' => $subject, 'description' => $description,
                'status' => $status, 'response' => $response, 'responded_by' => $answered ? $this->admin->id : null,
                'responded_at' => $answered ? $this->today->subDays($i) : null, 'created_at' => $this->today->subDays($i * 2 + 1), 'updated_at' => $this->today->subDays($i)]);
        }
    }

    private function facilities(): void
    {
        $unit = $this->unit('MI');
        if (InventoryAsset::query()->doesntExist()) {
            $assets = [
                ['INV-001', 'Meja siswa', 'Mebel', 'Ruang kelas', 180, 'good', '2023-07-10'], ['INV-002', 'Kursi siswa', 'Mebel', 'Ruang kelas', 180, 'good', '2023-07-10'],
                ['INV-003', 'Papan tulis whiteboard', 'Mebel', 'Ruang kelas', 9, 'fair', '2021-06-01'], ['INV-004', 'Proyektor Epson EB-X51', 'Elektronik', 'Ruang kelas 5 & 6', 2, 'good', '2026-09-11'],
                ['INV-005', 'Laptop guru Lenovo', 'Elektronik', 'Ruang guru', 2, 'good', '2026-09-22'], ['INV-006', 'Komputer lab', 'Elektronik', 'Laboratorium komputer', 20, 'fair', '2020-08-15'],
                ['INV-007', 'AC 1 PK', 'Elektronik', 'Ruang kepala & guru', 3, 'damaged', '2019-03-20'], ['INV-008', 'Lemari arsip besi', 'Mebel', 'Tata usaha', 4, 'good', '2022-01-12'],
                ['INV-009', 'Sound system portable', 'Elektronik', 'Aula', 1, 'good', '2024-05-02'], ['INV-010', 'Rak buku perpustakaan', 'Mebel', 'Perpustakaan', 8, 'good', '2023-02-14'],
            ];
            foreach ($assets as [$code, $name, $category, $location, $qty, $condition, $acquired]) {
                InventoryAsset::query()->create(['unit_id' => $unit->id, 'code' => $code, 'name' => $name, 'category' => $category, 'location' => $location,
                    'quantity' => $qty, 'condition' => $condition, 'acquired_on' => $acquired, 'notes' => $condition === 'damaged' ? 'Tidak dingin, perlu isi freon' : null]);
            }
        }

        if (Book::query()->doesntExist()) {
            $cats = collect(['Buku Pelajaran', 'Agama Islam', 'Cerita Anak', 'Ensiklopedia & Referensi'])
                ->mapWithKeys(fn (string $n): array => [$n => BookCategory::query()->firstOrCreate(['name' => $n])]);
            $books = [
                ['BK-001', 'Buku Siswa Matematika Kelas 4', 'Kemendikbudristek', 'Pusbuk', 2022, 'Buku Pelajaran', 30], ['BK-002', 'Bahasa Indonesia: Lihat Sekitar Kelas 4', 'Kemendikbudristek', 'Pusbuk', 2022, 'Buku Pelajaran', 30],
                ['BK-003', 'Kisah 25 Nabi dan Rasul', 'Ustadz Arif', 'Gema Insani', 2019, 'Agama Islam', 6], ['BK-004', 'Fiqih Ibadah untuk Anak', 'Dr. Ahmad Sarwat', 'Rumah Fiqih', 2020, 'Agama Islam', 5],
                ['BK-005', 'Si Kancil dan Buaya', 'Tim Bintang', 'Bintang Indonesia', 2018, 'Cerita Anak', 4], ['BK-006', 'Laskar Pelangi (edisi anak)', 'Andrea Hirata', 'Bentang', 2017, 'Cerita Anak', 3],
                ['BK-007', 'Ensiklopedia Sains Anak Muslim', 'Tim Penulis', 'Mizan', 2021, 'Ensiklopedia & Referensi', 2], ['BK-008', 'Kamus Bahasa Arab–Indonesia Bergambar', 'Tim Pustaka', 'Erlangga', 2019, 'Ensiklopedia & Referensi', 3],
            ];
            $created = collect();
            foreach ($books as [$code, $title, $author, $publisher, $yearPub, $cat, $stock]) {
                $created->push(Book::query()->create(['unit_id' => $unit->id, 'book_category_id' => $cats[$cat]->id, 'code' => $code, 'title' => $title,
                    'author' => $author, 'publisher' => $publisher, 'publish_year' => $yearPub, 'stock' => $stock, 'available_stock' => $stock]));
            }
            foreach ($this->activeStudents($unit->id)->values()->take(10) as $i => $student) {
                $book = $created[($i + 2) % $created->count()];
                $borrowed = $this->today->subDays(3 + $i * 2);
                $returned = $i % 3 === 0 ? $borrowed->addDays(5) : null;
                $late = $returned === null && $borrowed->addDays(7)->lessThan($this->today);
                BookLoan::query()->create(['unit_id' => $unit->id, 'book_id' => $book->id, 'student_id' => $student->id, 'borrowed_on' => $borrowed->toDateString(),
                    'due_on' => $borrowed->addDays(7)->toDateString(), 'returned_on' => $returned?->toDateString(), 'status' => $returned ? 'returned' : 'borrowed',
                    'fine_amount' => 0, 'notes' => $late ? 'Sudah diingatkan wali kelas' : null, 'recorded_by' => $this->admin->id]);
                if ($returned === null) {
                    $book->decrement('available_stock');
                }
            }
        }

        if (TransportVehicle::query()->doesntExist()) {
            $v1 = TransportVehicle::query()->create(['unit_id' => $unit->id, 'code' => 'BUS-01', 'plate_number' => 'DT 7123 KA', 'name' => 'Toyota HiAce', 'driver_name' => 'Pak Rusli', 'driver_phone' => '081245001122', 'capacity' => 14, 'is_active' => true]);
            $v2 = TransportVehicle::query()->create(['unit_id' => $unit->id, 'code' => 'BUS-02', 'plate_number' => 'DT 1456 KB', 'name' => 'Suzuki APV', 'driver_name' => 'Pak Amir', 'driver_phone' => '085255334411', 'capacity' => 8, 'is_active' => true]);
            $r1 = TransportRoute::query()->create(['unit_id' => $unit->id, 'vehicle_id' => $v1->id, 'name' => 'Rute Latambaga', 'pickup_area' => 'Latambaga – Sabilambo – Lamokato', 'departure_time' => '06:15', 'return_time' => '13:30', 'monthly_fee' => 250_000, 'is_active' => true]);
            $r2 = TransportRoute::query()->create(['unit_id' => $unit->id, 'vehicle_id' => $v2->id, 'name' => 'Rute Pomalaa', 'pickup_area' => 'Pomalaa – Huko-huko – Tambea', 'departure_time' => '05:50', 'return_time' => '13:30', 'monthly_fee' => 350_000, 'is_active' => true]);
            $points = ['Depan Masjid Raya', 'Simpang Pasar Sentral', 'Pertigaan Puskesmas', 'Depan Kantor Lurah'];
            foreach ($this->activeStudents($unit->id)->values()->take(12) as $i => $student) {
                TransportRouteStudent::query()->create(['route_id' => $i % 3 === 0 ? $r2->id : $r1->id, 'student_id' => $student->id, 'pickup_point' => $points[$i % 4]]);
            }
        }
    }

    private function ppdb(): void
    {
        if (PpdbWave::query()->exists()) {
            return;
        }
        $service = app(PpdbService::class);
        $cashBoxes = app(CashBoxService::class);
        $next = AcademicYear::query()->firstOrCreate(['name' => '2027/2028', 'semester' => 'ganjil'], ['starts_on' => '2027-07-12', 'ends_on' => '2027-12-18', 'is_active' => false]);
        $unit = $this->unit('MI');
        $cashBoxId = $cashBoxes->defaultFor($unit->id, 'cash')->id;
        $bankBoxId = $cashBoxes->defaultFor($unit->id, 'bank')->id;
        // Masa pendaftaran relatif ke hari seeder dijalankan, agar PPDB tampil terbuka di situs demo (ADR-039).
        $period = ['opens_on' => now()->startOfMonth()->toDateString(), 'closes_on' => now()->addMonths(4)->endOfMonth()->toDateString()];
        $wave1 = PpdbWave::query()->create(['unit_id' => $unit->id, 'academic_year_id' => $next->id, 'name' => 'Gelombang 1', 'quota' => 56, 'form_fee' => 150_000,
            'requirements' => "Fotokopi akta kelahiran\nFotokopi kartu keluarga\nPas foto 3x4 (2 lembar)\nUsia minimal 6 tahun per 1 Juli 2027", ...$period, 'is_active' => true]);
        PpdbWave::query()->create(['unit_id' => $this->unit('RA')->id, 'academic_year_id' => $next->id, 'name' => 'Gelombang 1 RA', 'quota' => 30, 'form_fee' => 100_000,
            'requirements' => "Fotokopi akta kelahiran\nFotokopi kartu keluarga", ...$period, 'is_active' => true]);

        $names = [['Ahmad Fauzan', 'L'], ['Nayla Putri Ramadhani', 'P'], ['Muhammad Rizky', 'L'], ['Zahra Aulia', 'P'], ['Fathir Al-Ghifari', 'L'],
            ['Khumaira Salsabila', 'P'], ['Arkan Maulana', 'L'], ['Syifa Nur Azizah', 'P'], ['Daffa Pratama', 'L'], ['Alesha Kirana', 'P']];
        foreach ($names as $i => [$name, $gender]) {
            $this->at($this->today->subDays(20 - $i * 2)->format('Y-m-d').' 09:00');
            $applicant = $service->saveApplicant(null, [
                'unit_id' => $unit->id, 'ppdb_wave_id' => $wave1->id, 'nisn' => null, 'name' => $name, 'gender' => $gender,
                'birth_place' => 'Kolaka', 'birth_date' => '2020-'.str_pad((string) (1 + $i), 2, '0', STR_PAD_LEFT).'-15', 'religion' => 'Islam',
                'family_card_number' => '74010120'.str_pad((string) ($i + 1), 8, '0', STR_PAD_LEFT), 'address' => 'Jl. Poros Kolaka No. '.(10 + $i),
                'father_name' => 'Bapak '.explode(' ', $name)[0], 'father_occupation' => ['Wiraswasta', 'PNS', 'Petani'][$i % 3],
                'mother_name' => 'Ibu '.explode(' ', $name)[0], 'mother_occupation' => 'Ibu rumah tangga',
                'parent_phone' => '08524'.str_pad((string) (100000 + $i), 7, '0', STR_PAD_LEFT), 'guardian_type' => 'father',
                'guardian_name' => null, 'guardian_relation' => null, 'guardian_phone' => null, 'sibling_student_ids' => null,
            ], null, $this->admin);
            if ($i < 7) {
                $service->pay($applicant, $i % 2 === 0 ? $cashBoxId : $bankBoxId, $this->treasurer);
            }
            if ($i < 5) {
                $service->score($applicant, 70 + $i * 5, 75 + $i * 3, $i === 3 ? 'failed' : 'passed', $i === 3 ? 'Usia belum mencukupi' : null, $this->admin);
            }
        }
        Carbon::setTestNow();
    }

    private function websiteMenus(): void
    {
        if (WebsiteMenu::query()->exists()) {
            return;
        }
        $items = [
            ['Beranda', '/'],
            ['Profil', '/profil-sekolah'],
            ['Berita', '/berita'],
            ['Agenda', '/agenda'],
            ['Galeri', '/galeri'],
            ['Unduhan', '/unduhan'],
            ['Kontak', '/hubungi-kami-peta-lokasi'],
        ];
        foreach ($items as $i => [$label, $url]) {
            WebsiteMenu::query()->create(['label' => $label, 'url' => $url, 'sort_order' => $i + 1, 'open_new_tab' => false, 'is_active' => true]);
        }
    }

    /** Sisa tabel kecil: dispensasi ujian, pengingat tagihan, log webhook Midtrans, kenaikan kelas satu rombel. */
    private function extras(): void
    {
        $period = ExamPeriod::query()->where('status', 'active')->first();
        if ($period !== null && ExamEligibilityOverride::query()->doesntExist()) {
            $debtors = Invoice::query()->where('status', '!=', 'cancelled')->whereColumn('paid_total', '<', 'amount')
                ->whereHas('student', fn ($q) => $q->where('unit_id', $period->unit_id))->distinct()->limit(2)->pluck('student_id');
            foreach ($debtors as $studentId) {
                ExamEligibilityOverride::query()->create(['exam_period_id' => $period->id, 'student_id' => $studentId,
                    'reason' => 'Orang tua berjanji melunasi setelah panen, disetujui kepala madrasah', 'granted_by' => $this->admin->id, 'granted_at' => $this->today->subDays(2)]);
            }
        }

        if (DB::table('invoice_reminders')->doesntExist()) {
            Invoice::query()->where('status', '!=', 'cancelled')->whereColumn('paid_total', '<', 'amount')
                ->whereDate('due_date', '<', $this->today->toDateString())->orderBy('id')->limit(15)->get()
                ->each(fn (Invoice $i) => DB::table('invoice_reminders')->insertOrIgnore([
                    'invoice_id' => $i->id, 'kind' => 'overdue', 'sent_at' => $i->due_date->addDay()->setTime(8, 0)]));
        }

        if (PaymentNotification::query()->doesntExist()) {
            foreach (PaymentOrder::query()->orderBy('id')->get() as $order) {
                $status = ['pending' => 'pending', 'expired' => 'expire', 'failed' => 'deny', 'cancelled' => 'cancel'][$order->status->value] ?? 'pending';
                PaymentNotification::query()->create(['order_id' => $order->order_id, 'transaction_status' => $status,
                    'status_code' => $status === 'pending' ? '201' : '202', 'signature_valid' => true,
                    'payload' => ['order_id' => $order->order_id, 'transaction_status' => $status, 'gross_amount' => $order->gross_amount.'.00', 'payment_type' => $order->payment_type],
                    'processed_at' => $order->created_at->addMinutes(2), 'process_result' => 'ok', 'received_at' => $order->created_at->addMinutes(1)]);
            }
        }

        $classroom = Classroom::query()->where('academic_year_id', $this->year->id)->where('name', '2-A')->first();
        if ($classroom !== null && PromotionDecision::query()->where('classroom_id', $classroom->id)->doesntExist()) {
            $teacherId = $classroom->homeroom_teacher_id ?? $this->admin->id;
            $students = Student::query()->whereIn('id', Enrollment::query()->where('classroom_id', $classroom->id)->select('student_id'))->orderBy('name')->get();
            foreach ($students as $i => $student) {
                $retain = $i === $students->count() - 1 && $students->count() > 2;
                PromotionDecision::query()->create(['student_id' => $student->id, 'academic_year_id' => $this->year->id, 'classroom_id' => $classroom->id,
                    'decision' => $retain ? 'retain' : 'promote', 'note' => $retain ? 'Belum tuntas membaca dan berhitung dasar' : null,
                    'decided_by' => $teacherId, 'decided_at' => $this->today->subDay()]);
            }
            PromotionSubmission::query()->create(['classroom_id' => $classroom->id, 'submitted_by' => $teacherId, 'submitted_at' => $this->today->subDay()]);
        }
    }
}
