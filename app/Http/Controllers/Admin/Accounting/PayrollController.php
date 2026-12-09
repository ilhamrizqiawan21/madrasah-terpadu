<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Models\PayrollSlip;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Services\Academic\TeachingLoadService;
use App\Services\Accounting\AllowanceService;
use App\Services\Accounting\CashBoxService;
use App\Services\Accounting\CashLedgerService;
use App\Services\Accounting\JpRateService;
use App\Services\Accounting\PayrollService;
use App\Services\Reports\ReportExportService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi & Kas > Penggajian: slip per pegawai per bulan, bayar satuan/massal, cetak slip (ADR-030 §7).
 */
class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payroll,
        private readonly CashLedgerService $ledger,
        private readonly CashBoxService $cashBoxes,
        private readonly ReportExportService $exports,
        private readonly SettingsRepository $settings,
        private readonly TeachingLoadService $loads,
        private readonly AllowanceService $allowances,
        private readonly JpRateService $jpRates,
    ) {}

    public function index(Request $request): Response
    {
        [$unitId, $period] = $this->scope($request);
        $staff = $unitId === 0 ? collect() : StaffProfile::query()->with('user:id,name,is_active')->where('unit_id', $unitId)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))->get()
            ->sortBy(fn (StaffProfile $s): string => mb_strtolower($s->user->name))->values();
        $slips = $this->slipsFor($unitId, $period);
        $schedule = $unitId === 0 ? [] : $this->loads->weeklyHoursByUnit($period);

        $hoursDefault = $unitId === 0 ? [] : $this->payroll->defaultHours($period);
        $lineMap = $unitId === 0 ? [] : $this->allowances->forMonthMany($staff, $period);
        $rateMap = $this->jpRates->effectiveRates($staff);
        $rows = [];
        foreach ($staff as $s) {
            $lines = $lineMap[$s->id] ?? [];
            $active = $slips->first(fn (PayrollSlip $p): bool => $p->staff_profile_id === $s->id && $p->status !== PayrollSlip::CANCELLED);
            $rows[] = [
                'staff_id' => $s->id, 'name' => $s->user->name, 'position' => $s->position, 'nip' => $s->nip,
                'defaults' => [
                    'base_salary' => $s->base_salary, 'allowance' => $s->allowance + (int) array_sum(array_column($lines, 'amount')), 'hourly_rate' => $rateMap[$s->id] ?? $s->hourly_rate,
                    'teaching_hours' => $hoursDefault[$s->user_id]['hours'] ?? 0, 'hours_source' => $hoursDefault[$s->user_id]['source'] ?? null,
                    'allowance_lines' => $lines,
                ],
                'slip' => $active === null ? null : self::presentSlip($active),
                'cancelled' => $slips->where('staff_profile_id', $s->id)->where('status', PayrollSlip::CANCELLED)->count(),
                ...self::teachingCheck($schedule[$s->user_id] ?? null, $active, $rateMap[$s->id] ?? $s->hourly_rate),
            ];
        }
        // Slip pegawai yang sudah pindah unit / nonaktif tetap terlihat.
        $listed = $staff->pluck('id')->all();
        foreach ($slips->where('status', '!=', PayrollSlip::CANCELLED)->whereNotIn('staff_profile_id', $listed) as $p) {
            $rows[] = ['staff_id' => $p->staff_profile_id, 'name' => $p->staff->user->name, 'position' => $p->staff->position, 'nip' => $p->staff->nip,
                'defaults' => null, 'slip' => self::presentSlip($p), 'cancelled' => 0,
                ...self::teachingCheck($schedule[$p->staff->user_id] ?? null, $p, $p->hourly_rate)];
        }

        $active = $slips->where('status', '!=', PayrollSlip::CANCELLED);
        $readiness = $unitId === 0 ? [] : $this->readiness($rows, $unitId, $period);
        $balances = $unitId === 0 ? [] : $this->ledger->fundingBalances($unitId);

        return Inertia::render('admin/accounting/payroll', [
            'rows' => $rows,
            'cancelledSlips' => $slips->where('status', PayrollSlip::CANCELLED)->map(fn (PayrollSlip $p): array => [
                ...self::presentSlip($p), 'name' => $p->staff->user->name,
            ])->values()->all(),
            'summary' => [
                'staff' => $staff->count(),
                'draft' => $active->where('status', PayrollSlip::DRAFT)->count(),
                'draft_total' => $active->where('status', PayrollSlip::DRAFT)->sum(fn (PayrollSlip $p): int => $p->net()),
                'paid' => $active->where('status', PayrollSlip::PAID)->count(),
                'paid_total' => $active->where('status', PayrollSlip::PAID)->sum(fn (PayrollSlip $p): int => $p->net()),
            ],
            'filters' => ['unit' => $unitId, 'month' => $period->format('Y-m')],
            'monthLabel' => $period->translatedFormat('F Y'),
            'unitOptions' => CashAccountController::unitOptions(),
            'honorBasis' => $this->payroll->honorBasis(),
            'readiness' => $readiness,
            'fundingAccounts' => $unitId === 0 ? [] : CashAccount::query()->where('unit_id', $unitId)->where('direction', CashAccount::IN)
                ->where('is_active', true)->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', CashAccount::RESTRICTED_FUNDING))
                ->orderBy('code')->orderBy('name')->get()
                ->map(fn (CashAccount $a): array => ['id' => $a->id, 'name' => $a->label(), 'balance' => $balances[$a->id] ?? 0])->values()->all(),
            'cashBoxOptions' => $unitId === 0 ? [] : $this->cashBoxes->activeOptionsForUnit($unitId),
            'today' => CarbonImmutable::now(AppTimezone::name())->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateSlip($request, true);
        $staff = StaffProfile::query()->findOrFail((int) $data['staff_profile_id']);
        $period = self::month((string) $data['month']);
        // Rincian tunjangan dan sumber JP dihitung server (ADR-076), bukan dari kiriman klien.
        $data['allowance_lines'] = $this->allowances->forMonth($staff, $period);
        $default = $this->payroll->defaultHours($period)[$staff->user_id] ?? null;
        if ($default !== null && $default['hours'] > 0 && $default['hours'] === (int) $data['teaching_hours']) {
            $data['teaching_hours_source'] = $default['source'];
        }
        $this->payroll->saveDraft($staff, $period, $data, CashAccountController::actor($request));

        return CashAccountController::done('Draf slip gaji disimpan.');
    }

    public function update(Request $request, PayrollSlip $slip): RedirectResponse
    {
        $data = $this->validateSlip($request, false);
        $this->payroll->saveDraft($slip->staff, $slip->period, $data, CashAccountController::actor($request), $slip);

        return CashAccountController::done('Draf slip gaji diperbarui.');
    }

    public function destroy(Request $request, PayrollSlip $slip): RedirectResponse
    {
        $this->payroll->deleteDraft($slip, CashAccountController::actor($request));

        return CashAccountController::done('Draf slip dihapus.');
    }

    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $count = $this->payroll->generateDrafts((int) $data['unit_id'], self::month((string) $data['month']), CashAccountController::actor($request));

        return CashAccountController::done($count === 0 ? 'Semua pegawai sudah punya slip bulan ini.' : "{$count} draf slip dibuat dari data pegawai.");
    }

    /** "Siapkan gaji bulan ini": buat draf, perbarui JP, lalu tunjangan (ADR-076). */
    public function prepare(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $result = $this->payroll->prepare((int) $data['unit_id'], self::month((string) $data['month']), CashAccountController::actor($request));
        $parts = array_filter([
            $result['created'] > 0 ? "{$result['created']} draf dibuat" : null,
            $result['hours'] > 0 ? "JP {$result['hours']} draf diperbarui" : null,
            $result['allowances'] > 0 ? "tunjangan {$result['allowances']} draf diperbarui" : null,
            $result['rates'] > 0 ? "tarif JP {$result['rates']} draf diperbarui" : null,
        ]);

        return CashAccountController::done($parts === [] ? 'Semua draf sudah sesuai data terkini.' : 'Gaji disiapkan: '.implode(', ', $parts).'.');
    }

    /**
     * Daftar cek kesiapan gaji bulan ini (ADR-076): tiap butir berisi teks dan, bila ada, aksi atau tautan perbaikan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{key: string, level: string, text: string, action: string|null, href: string|null, href_label: string|null}>
     */
    private function readiness(array $rows, int $unitId, CarbonImmutable $period): array
    {
        $items = [];
        $add = function (string $key, string $level, string $text, ?string $action = null, ?string $href = null, ?string $hrefLabel = null) use (&$items): void {
            $items[] = ['key' => $key, 'level' => $level, 'text' => $text, 'action' => $action, 'href' => $href, 'href_label' => $hrefLabel];
        };

        $missing = count(array_filter($rows, fn (array $r): bool => $r['slip'] === null && $r['defaults'] !== null));
        $stale = count($this->payroll->staleDraftIds($unitId, $period));
        $noRate = count(array_filter($rows, fn (array $r): bool => array_filter($r['warnings'], fn (string $w): bool => str_contains($w, 'tarif per JP masih Rp 0')) !== []));
        $noUnit = StaffProfile::query()->whereNull('unit_id')->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->where(fn ($q) => $q->where('base_salary', '>', 0)->orWhere('hourly_rate', '>', 0)->orWhereHas('allowances'))->count();

        if ($this->payroll->honorBasis() === 'presence' && $this->payroll->presenceRecorded($period) === 0) {
            $add('presence_empty', 'warn', 'Dasar honor "presensi per JP" aktif, tetapi belum ada JP yang tercatat bulan ini (jadwal mengajar kosong atau belum ada hari sekolah yang lewat). Honor JP semua guru akan Rp 0.', 'use_schedule', route('admin.teaching-sessions.index'), 'Buka Presensi Guru per JP');
        }
        if ($noRate > 0) {
            $add('no_rate', 'warn', "{$noRate} guru mengajar tetapi tarif per JP masih Rp 0.", null, route('admin.jp-rates.index'), 'Buka Master Tarif JP');
        }
        if ($noUnit > 0) {
            $add('no_unit', 'warn', "{$noUnit} pegawai aktif bergaji belum punya unit sehingga tidak bisa digaji. Pilih unitnya di Guru & Staf.", null, route('admin.users.index'), 'Buka Guru & Staf');
        }
        if ($missing > 0) {
            $add('missing', 'info', "{$missing} pegawai belum punya slip bulan ini.", 'prepare');
        }
        if ($stale > 0) {
            $add('stale', 'info', "{$stale} draf belum memuat JP atau tunjangan terbaru.", 'prepare');
        }

        return $items;
    }

    /** Isi ulang Jumlah JP draf bulan ini dari jadwal mengajar (honor = JP/minggu × tarif per JP). */
    public function refreshHours(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $count = $this->payroll->refreshTeachingHours((int) $data['unit_id'], self::month((string) $data['month']), CashAccountController::actor($request));

        return CashAccountController::done($count === 0 ? 'Jumlah JP draf sudah sesuai jadwal mengajar.' : "Jumlah JP {$count} draf diperbarui dari jadwal mengajar.");
    }

    /** Ubah dasar honor JP (jadwal atau presensi per JP). */
    public function setHonorBasis(Request $request): RedirectResponse
    {
        $data = $request->validate(['basis' => ['required', Rule::in(['schedule', 'presence'])]], [], ['basis' => 'dasar honor']);
        $this->settings->setMany([SettingKey::PayrollHonorBasis->value => $data['basis']], CashAccountController::actor($request));

        return CashAccountController::done($data['basis'] === 'presence'
            ? 'Honor JP kini dihitung dari JP yang benar-benar diajar (presensi per JP). Tekan "Ambil JP" untuk memperbarui draf.'
            : 'Honor JP kembali dihitung dari JP/minggu di jadwal mengajar.');
    }

    /** Hitung ulang rincian tunjangan draf bulan ini dari Master Tunjangan. */
    public function refreshAllowances(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $count = $this->payroll->refreshAllowances((int) $data['unit_id'], self::month((string) $data['month']), CashAccountController::actor($request));

        return CashAccountController::done($count === 0 ? 'Rincian tunjangan draf sudah sesuai Master Tunjangan.' : "Rincian tunjangan {$count} draf diperbarui dari Master Tunjangan.");
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'slip_ids' => ['required', 'array', 'min:1', 'max:500'],
            'slip_ids.*' => ['integer'],
            'funding_account_id' => ['required', 'integer', Rule::exists('cash_accounts', 'id')->where('direction', CashAccount::IN),
                Rule::notIn(CashAccount::query()->whereIn('system_key', CashAccount::RESTRICTED_FUNDING)->pluck('id')->all())],
            'cash_box_id' => ['required', 'integer'],
            'paid_date' => ['required', 'date_format:Y-m-d'],
        ], [], ['slip_ids' => 'slip', 'funding_account_id' => 'sumber dana', 'cash_box_id' => 'rekening', 'paid_date' => 'tanggal bayar']);

        $total = $this->payroll->pay(array_values(array_map('intval', $data['slip_ids'])), (int) $data['funding_account_id'], (int) $data['cash_box_id'], (string) $data['paid_date'], CashAccountController::actor($request));

        return CashAccountController::done(count($data['slip_ids']).' slip dibayar, total '.Money::format($total).'. Tercatat di Buku Kas Umum.');
    }

    public function cancel(Request $request, PayrollSlip $slip): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'alasan']);
        $this->payroll->cancel($slip, (string) $data['reason'], CashAccountController::actor($request));

        return CashAccountController::done('Slip dibatalkan dengan entri pembalik. Buat draf baru bila perlu dibayar ulang.');
    }

    public function slipPdf(PayrollSlip $slip): HttpResponse
    {
        $slip->load(['staff.user', 'unit']);
        $identity = $this->settings->identity();

        $slip->load('allowanceLines');
        $lines = $slip->allowanceLines;
        $fixed = $slip->allowance - (int) $lines->sum('amount');
        $earnings = [['Gaji pokok', $slip->base_salary]];
        if ($lines->isEmpty() || $fixed > 0) {
            $earnings[] = [$lines->isEmpty() ? 'Tunjangan' : 'Tunjangan tetap', $fixed];
        }
        foreach ($lines as $line) {
            $earnings[] = ['Tunjangan '.$line->name, $line->amount];
        }
        if ($slip->teaching_hours > 0) {
            $earnings[] = ["Honor mengajar ({$slip->teaching_hours} JP × ".Money::format($slip->hourly_rate).')', $slip->teachingPay()];
        }
        $earnings[] = ['Bonus / insentif', $slip->bonus];
        $deductions = [['Potongan absensi', $slip->attendance_deduction], ['Potongan kasbon', $slip->loan_deduction], ['Potongan lain', $slip->other_deduction]];

        $pdf = Pdf::loadView('pdf.payroll-slip', [
            'foundationName' => $identity['foundation_name'] ?: $identity['app_name'],
            'address' => $identity['address'], 'city' => $identity['city'],
            'number' => $slip->number(), 'period' => $slip->period->translatedFormat('F Y'),
            'name' => $slip->staff->user->name, 'nip' => $slip->staff->nip, 'position' => $slip->staff->position,
            'unit' => $slip->unit->name,
            'earnings' => array_map(fn (array $r): array => [$r[0], Money::format($r[1])], $earnings),
            'deductions' => array_map(fn (array $r): array => [$r[0], Money::format($r[1])], $deductions),
            'gross' => Money::format($slip->gross()), 'totalDeductions' => Money::format($slip->deductions()), 'net' => Money::format($slip->net()),
            'status' => match ($slip->status) {
                PayrollSlip::PAID => 'Dibayar '.$slip->paid_date?->format('d/m/Y'),
                PayrollSlip::CANCELLED => 'DIBATALKAN: '.$slip->cancel_reason,
                default => 'DRAF — belum dibayar',
            },
            'notes' => $slip->notes,
            'printedAt' => CarbonImmutable::now(AppTimezone::name())->translatedFormat('d F Y'),
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $slip->number()).'.pdf"',
        ]);
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$headers, $rows, $subtitle, $file] = $this->recap($request);

        return $this->exports->toPdfResponse("{$file}.pdf", 'Rekap Penggajian', $subtitle, $headers, $rows);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$headers, $rows, , $file] = $this->recap($request);

        return $this->exports->toXlsxResponse("{$file}.xlsx", $headers, $rows);
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|int|null>>, 2: string, 3: string}
     */
    private function recap(Request $request): array
    {
        [$unitId, $period] = $this->scope($request);
        $rows = [];
        $sum = array_fill(0, 6, 0);
        foreach ($this->slipsFor($unitId, $period)->where('status', '!=', PayrollSlip::CANCELLED) as $p) {
            $vals = [$p->base_salary + $p->allowance, $p->teachingPay(), $p->bonus, $p->deductions(), $p->net()];
            foreach ($vals as $i => $v) {
                $sum[$i] += $v;
            }
            $rows[] = [$p->staff->user->name, (string) $p->staff->position, ...$vals, $p->status === PayrollSlip::PAID ? 'Dibayar '.$p->paid_date?->format('d/m/Y') : 'Draf'];
        }
        $rows[] = ['JUMLAH', '', $sum[0], $sum[1], $sum[2], $sum[3], $sum[4], ''];
        $unit = (string) Unit::query()->whereKey($unitId)->value('name');

        return [
            ['Pegawai', 'Jabatan', 'Gaji & tunjangan (Rp)', 'Honor JP (Rp)', 'Bonus (Rp)', 'Potongan (Rp)', 'Gaji bersih (Rp)', 'Status'],
            $rows,
            "{$unit} · ".$period->translatedFormat('F Y'),
            'rekap-gaji-'.$period->format('Y-m'),
        ];
    }

    /**
     * JP jadwal (dengan rincian per unit) dan peringatan honor mengajar untuk satu baris pegawai:
     * tarif per JP kosong, JP draf berbeda dengan jadwal, atau JP disalin dari bulan lalu.
     *
     * @param  array<string, int>|null  $perUnit  kode unit → JP/minggu; null = tidak ada di jadwal
     * @return array{schedule_jp: int|null, schedule_units: list<array{unit: string, jp: int}>, warnings: list<string>}
     */
    private static function teachingCheck(?array $perUnit, ?PayrollSlip $slip, int $profileRate): array
    {
        $scheduleJp = $perUnit === null ? null : array_sum($perUnit);
        $warnings = [];
        $jp = $slip !== null ? $slip->teaching_hours : ($scheduleJp ?? 0);
        $rate = $slip !== null ? $slip->hourly_rate : $profileRate;
        if ($jp > 0 && $rate === 0) {
            $warnings[] = "Mengajar {$jp} JP/minggu tetapi tarif per JP masih Rp 0.";
        }
        if ($slip !== null && $slip->status === PayrollSlip::DRAFT) {
            if ($slip->teaching_hours_source === PayrollSlip::HOURS_PRESENCE) {
                // Honor dari presensi per JP: JP/minggu jadwal hanya informasi.
            } elseif ($scheduleJp !== null && $slip->teaching_hours !== $scheduleJp) {
                $warnings[] = "JP di slip {$slip->teaching_hours}, jadwal {$scheduleJp} JP/minggu.";
            } elseif ($scheduleJp === null && $slip->teaching_hours_source === PayrollSlip::HOURS_PREVIOUS && $slip->teaching_hours > 0) {
                $warnings[] = 'JP disalin dari slip bulan lalu; tidak ada di jadwal mengajar.';
            }
        }

        return [
            'schedule_jp' => $scheduleJp,
            'schedule_units' => $perUnit === null ? [] : array_map(fn (string $unit, int $hours): array => ['unit' => $unit, 'jp' => $hours], array_keys($perUnit), array_values($perUnit)),
            'warnings' => $warnings,
        ];
    }

    /**
     * @return Collection<int, PayrollSlip>
     */
    private function slipsFor(int $unitId, CarbonImmutable $period): Collection
    {
        return PayrollSlip::query()->with(['staff.user:id,name', 'allowanceLines'])->where('unit_id', $unitId)->whereDate('period', $period->toDateString())
            ->orderBy('id')->get()->toBase();
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentSlip(PayrollSlip $p): array
    {
        return [
            'id' => $p->id, 'number' => $p->number(), 'status' => $p->status,
            'base_salary' => $p->base_salary, 'allowance' => $p->allowance, 'allowance_lines' => $p->allowanceLines->map(fn ($l): array => ['name' => $l->name, 'amount' => $l->amount])->all(), 'teaching_hours' => $p->teaching_hours,
            'hourly_rate' => $p->hourly_rate, 'bonus' => $p->bonus, 'attendance_deduction' => $p->attendance_deduction,
            'loan_deduction' => $p->loan_deduction, 'other_deduction' => $p->other_deduction, 'notes' => $p->notes,
            'gross' => $p->gross(), 'deductions' => $p->deductions(), 'net' => $p->net(),
            'paid_date' => $p->paid_date?->toDateString(), 'cash_box' => $p->cash_box, 'cancel_reason' => $p->cancel_reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSlip(Request $request, bool $creating): array
    {
        $money = ['required', 'integer', 'min:0', 'max:1000000000'];

        return $request->validate([
            ...($creating ? ['staff_profile_id' => ['required', 'integer', Rule::exists('staff_profiles', 'id')], 'month' => ['required', 'date_format:Y-m']] : []),
            'base_salary' => $money, 'allowance' => $money, 'bonus' => $money,
            'teaching_hours' => ['required', 'integer', 'min:0', 'max:1000'], 'hourly_rate' => $money,
            'attendance_deduction' => $money, 'loan_deduction' => $money, 'other_deduction' => $money,
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'staff_profile_id' => 'pegawai', 'month' => 'bulan', 'base_salary' => 'gaji pokok', 'allowance' => 'tunjangan', 'bonus' => 'bonus',
            'teaching_hours' => 'jumlah JP', 'hourly_rate' => 'tarif per JP', 'attendance_deduction' => 'potongan absensi',
            'loan_deduction' => 'potongan kasbon', 'other_deduction' => 'potongan lain', 'notes' => 'catatan',
        ]);
    }

    /**
     * @return array{0: int, 1: CarbonImmutable}
     */
    private function scope(Request $request): array
    {
        $units = Unit::query()->where('is_active', true)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $unit = $request->integer('unit');
        $month = $request->string('month')->toString();

        return [
            in_array($unit, $units, true) ? $unit : ($units[0] ?? 0),
            preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? self::month($month) : CarbonImmutable::now(AppTimezone::name())->startOfMonth()->startOfDay(),
        ];
    }

    private static function month(string $ym): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $ym, AppTimezone::name())->startOfMonth();
    }
}
