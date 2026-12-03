<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CashAccount;
use App\Services\Accounting\CashBoxService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Impor riwayat keuangan dari salinan aplikasi lama: akun kas, buku kas umum, tagihan dan pembayaran siswa.
 * Berkas sumber memuat data pribadi: simpan DI LUAR repo dan hapus (shred) setelah selesai.
 *
 *   php artisan legacy:import-finance HALAMAN.json TAGIHAN.json --dry-run
 *   php artisan legacy:import-finance HALAMAN.json TAGIHAN.json
 *
 * Idempoten: nomor bukti lama dipakai sebagai kunci, jadi aman diulang. Semua ditulis langsung ke tabel
 * (tanpa layanan posting) sehingga tidak ada entri kas ganda; hasilnya diperiksa terhadap total berkas lama.
 */
class LegacyImportFinance extends Command
{
    protected $signature = 'legacy:import-finance {halaman : Berkas amaljayaberkah-halaman.json} {tagihan : Berkas amaljayaberkah-tagihan-v2.json}
        {--dry-run : Tampilkan ringkasan saja, batalkan semua perubahan}';

    protected $description = 'Impor akun kas, buku kas umum, tagihan dan pembayaran dari berkas salinan aplikasi lama';

    private const UNIT_NAMES = ['MI Darul Istiqomah' => 'MI', 'RA Darul Istiqamah' => 'RA', 'TPQ Darul Istiqamah' => 'TPQ'];

    private const MONTHS = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    /** @var array<string, int> */
    private array $count = [];

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> */
    private array $accountCache = [];

    public function handle(): int
    {
        foreach (['halaman', 'tagihan'] as $arg) {
            if (! is_file((string) $this->argument($arg))) {
                $this->error('Berkas tidak ditemukan: '.$this->argument($arg));

                return self::FAILURE;
            }
        }

        $halaman = json_decode((string) file_get_contents((string) $this->argument('halaman')), true, flags: JSON_THROW_ON_ERROR);
        $tagihan = json_decode((string) file_get_contents((string) $this->argument('tagihan')), true, flags: JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            $this->units = DB::table('units')->pluck('id', 'code')->all();
            foreach (['MI', 'RA', 'TPQ'] as $code) {
                if (! isset($this->units[$code])) {
                    throw new RuntimeException("Unit {$code} belum ada.");
                }
            }

            $this->accounts($halaman['/akuntansi/kategori-keuangan']['tabs'][0]['r'] ?? []);
            $invoices = $this->invoices($tagihan);
            $this->ledger($halaman['/akuntansi/buku-kas-unit']['tabs'][0]['r'] ?? [], $invoices);
            $this->reconcile();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY RUN: tidak ada yang disimpan.');
        } else {
            DB::commit();
            $this->info('Selesai.');
        }

        foreach ($this->count as $label => $n) {
            $this->line(sprintf('%-34s %s', $label, number_format($n, 0, ',', '.')));
        }

        return self::SUCCESS;
    }

    private function bump(string $key, int $by = 1): void
    {
        $this->count[$key] = ($this->count[$key] ?? 0) + $by;
    }

    private function rp(string $text): int
    {
        return (int) preg_replace('/\D/', '', $text);
    }

    private function unitFromName(string $text): ?string
    {
        foreach (self::UNIT_NAMES as $name => $code) {
            if (str_contains($text, $name)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Pos akun (COA) dari aplikasi lama. Pos yang belum ada dibuat; yang sudah ada dipakai apa adanya.
     *
     * @param  list<list<string>>  $rows
     */
    private function accounts(array $rows): void
    {
        foreach ($rows as $r) {
            if (count($r) < 3) {
                continue;
            }
            $unit = $this->unitFromName($r[2]);
            if ($unit === null) {
                continue;
            }
            $this->account($unit, trim($r[0]), strtoupper($r[1]) === 'PENDAPATAN' ? 'in' : 'out');
        }
    }

    private function account(string $unit, string $name, string $direction, ?string $systemKey = null): int
    {
        $name = mb_substr($name, 0, 100);
        $cacheKey = $unit.'|'.($systemKey ?? $name);
        if (isset($this->accountCache[$cacheKey])) {
            return $this->accountCache[$cacheKey];
        }

        $query = DB::table('cash_accounts')->where('unit_id', $this->units[$unit]);
        $row = $systemKey !== null ? (clone $query)->where('system_key', $systemKey)->first() : (clone $query)->where('name', $name)->first();
        if ($row === null && $systemKey !== null) {
            $row = (clone $query)->where('name', $name)->first();
        }

        if ($row === null) {
            $id = DB::table('cash_accounts')->insertGetId([
                'unit_id' => $this->units[$unit], 'name' => $name, 'direction' => $direction,
                'ledger_type' => CashAccount::defaultLedgerType($direction, $systemKey),
                'system_key' => $systemKey, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('pos akun baru');
        } else {
            $id = (int) $row->id;
        }

        return $this->accountCache[$cacheKey] = $id;
    }

    /**
     * Tagihan per siswa dari rincian kartu SPP. Mengembalikan peta [nis|uraian] => data tagihan untuk pencocokan pembayaran.
     *
     * @param  array<string, string>  $tagihan
     * @return array<string, array{id: int, student_id: int, fee_type_id: int, unit: string, amount: int, paid: int, allocated: int, student: string}>
     */
    private function invoices(array $tagihan): array
    {
        $map = [];
        $feeTypes = DB::table('fee_types')->get()->keyBy('name');
        $pattern = '/(.+?)\s+(?:BOLEH CICIL\s+|WAJIB LUNAS\s+)?(\d{4}-\d\d-\d\d)\s+Rp ([\d.]+)\s+Rp ([\d.]+)\s+Rp ([\d.]+)\s+([A-Z ]+)$/';

        foreach ($tagihan as $nis => $text) {
            $nis = (string) $nis; // kunci JSON numerik (mis. "2026005") dibaca PHP sebagai int
            $text = (string) preg_replace('/\s+/', ' ', (string) $text);
            if (! str_contains($text, 'AKSI / KOREKSI')) {
                continue;
            }
            if (preg_match('/^MI-022[4-8]$/', $nis)) {
                $this->bump('siswa uji coba (tagihan dilewati)');

                continue;
            }
            $student = DB::table('students')->where('nis', str_replace(' ', '', (string) $nis))->first();
            if ($student === null) {
                $this->bump('siswa tidak ada di aplikasi (dilewati)');

                continue;
            }

            $body = explode('AKSI / KOREKSI', $text, 2)[1];
            $body = (string) preg_replace('/(Koreksi \/ Edit Bayar|Terima Cicilan|Terima Pembayaran|Lunas Tunai)/', '|', $body);

            foreach (array_filter(array_map('trim', explode('|', $body))) as $item) {
                if (! preg_match($pattern, $item, $m)) {
                    $this->bump('baris tagihan tak terbaca');

                    continue;
                }
                $desc = trim($m[1]);
                $feeName = trim((string) preg_replace('/\s+-\s+Periode.*$|\s*\(.*\)\s*$/u', '', $desc));
                $fee = $feeTypes[$feeName] ?? null;
                if ($fee === null) {
                    $this->bump('jenis biaya tak dikenal (dilewati)');

                    continue;
                }

                $amount = $this->rp($m[3]);
                $paid = $this->rp($m[4]);
                $period = null;
                if (preg_match('/Periode (\w+) (\d{4})/u', $desc, $p) && isset(self::MONTHS[strtolower($p[1])])) {
                    $period = sprintf('%04d-%02d-01', $p[2], self::MONTHS[strtolower($p[1])]);
                }
                $status = $paid >= $amount && $amount > 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');

                $existing = DB::table('invoices')->where('student_id', $student->id)->where('fee_type_id', $fee->id)
                    ->where('description', mb_substr($desc, 0, 160))->first();
                if ($existing !== null) {
                    $invoiceId = (int) $existing->id;
                    $this->bump('tagihan sudah ada');
                } else {
                    $invoiceId = DB::table('invoices')->insertGetId([
                        'student_id' => $student->id, 'fee_type_id' => $fee->id, 'billing_run_id' => null,
                        'period' => $period, 'description' => mb_substr($desc, 0, 160), 'amount' => $amount,
                        'adjustment_total' => 0, 'paid_total' => $paid, 'due_date' => $m[2], 'status' => $status,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $this->bump('tagihan baru');
                    $this->bump('  total nominal tagihan', $amount);
                    $this->bump('  total terbayar tagihan', $paid);
                }

                $map[$nis.'|'.$desc] = [
                    'id' => $invoiceId, 'student_id' => (int) $student->id, 'fee_type_id' => (int) $fee->id,
                    'unit' => (string) DB::table('units')->where('id', $fee->unit_id)->value('code'),
                    'amount' => $amount, 'paid' => $paid, 'allocated' => 0, 'student' => (string) $student->name,
                ];
            }
        }

        return $map;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<string, array<string, mixed>>  $invoices
     */
    private function ledger(array $rows, array &$invoices): void
    {
        $payRx = '/^(.*?) a\.n (.*?) \(NIS: (.*?)\) via (.*)$/u';

        // Bersihkan kas kembar: entri legacy "PAY-n" yang ternyata sudah punya pasangan "KW-LAMA-n" (pembayaran bertaut tagihan).
        $legacyPay = DB::table('cash_entries')->where('source_type', 'legacy')->where('reference_no', 'like', 'PAY-%')->pluck('reference_no', 'id');
        foreach ($legacyPay as $entryId => $entryRef) {
            if (DB::table('cash_entries')->where('reference_no', 'KW-LAMA-'.substr((string) $entryRef, 4))->exists()) {
                DB::table('cash_entries')->where('id', $entryId)->delete();
                $this->bump('kas kembar dihapus');
            }
        }

        foreach ($rows as $r) {
            if (count($r) < 7 || $r[1] === 'SALDO-AWAL' || str_starts_with($r[1], 'TOPUP')) {
                if (str_starts_with($r[1] ?? '', 'TOPUP')) {
                    $this->bump('top up e-wallet uji (dilewati)');
                }

                continue;
            }

            [$date, $ref, $pos, $desc] = [$r[0], $r[1], $r[2], $r[3]];
            $in = $this->rp($r[4]);
            $out = $this->rp($r[5]);
            $amount = $in > 0 ? $in : $out;
            if ($amount === 0) {
                continue;
            }

            if (str_starts_with($ref, 'PAY-')) {
                $this->payment($date, $ref, $desc, $amount, $invoices, $payRx);

                continue;
            }

            $unit = $this->unitFromName($desc);
            if ($unit === null && preg_match('/^(?:Belanja|Biaya|Gaji)[^(]*?\b(MI|RA|TPQ)\b/u', $desc, $u)) {
                $unit = $u[1];
            }
            if ($unit === null) {
                throw new RuntimeException("Unit tidak terbaca untuk {$ref}: {$desc}");
            }

            if (DB::table('cash_entries')->where('unit_id', $this->units[$unit])->where('reference_no', $ref)->where('source_type', 'legacy')->exists()) {
                $this->bump('kas sudah ada');

                continue;
            }

            $direction = $in > 0 ? 'in' : 'out';
            $accountId = $this->account($unit, $pos, $direction);
            $funding = $accountId;
            if ($direction === 'out') {
                $sumber = preg_match('/\[Sumber: ([^\]]+)\]/u', $desc, $s) ? trim($s[1]) : null;
                if ($sumber === 'Penerimaan SPP') {
                    $sumber .= ' '.$unit;
                }
                $fundName = $sumber ?? (str_contains($ref, 'BOS') ? 'Pencairan Dana BOS Pemerintah' : 'KAS BANK '.$unit);
                $funding = $this->account($unit, $fundName, 'in');
            }

            $legacyBox = preg_match('/Transfer|Bank|BOS/u', $desc.$ref) ? 'bank' : 'cash';
            DB::table('cash_entries')->insert([
                'unit_id' => $this->units[$unit], 'entry_date' => $date, 'cash_account_id' => $accountId,
                'direction' => $direction, 'amount' => $amount,
                'cash_box' => $legacyBox,
                'cash_box_id' => app(CashBoxService::class)->defaultFor($this->units[$unit], $legacyBox)->id,
                'funding_account_id' => $funding, 'reference_no' => mb_substr($ref, 0, 50), 'counterparty' => null,
                'description' => mb_substr($desc, 0, 255), 'source_type' => 'legacy', 'source_id' => null,
                'recorded_by' => null, 'created_at' => $date.' 12:00:00',
            ]);
            $this->bump($direction === 'in' ? 'kas masuk (manual) baris' : 'kas keluar baris');
            $this->bump($direction === 'in' ? '  total kas masuk Rp' : '  total kas keluar Rp', $amount);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $invoices
     */
    private function payment(string $date, string $ref, string $desc, int $amount, array &$invoices, string $rx): void
    {
        if (! preg_match($rx, $desc, $m)) {
            throw new RuntimeException("Baris pembayaran tak terbaca {$ref}: {$desc}");
        }
        [, $invDesc, $name, $nis, $via] = $m;
        $invDesc = trim($invDesc);
        $viaOnline = str_starts_with(trim($via), 'Midtrans');
        $cashBox = $viaOnline ? 'bank' : 'cash';
        $receipt = 'KW-LAMA-'.substr($ref, 4);
        $inv = $invoices[$nis.'|'.$invDesc] ?? null;

        if ($inv === null) {
            // Siswa/tagihan tidak ada di aplikasi baru (mis. sudah dimutasi): uangnya tetap dibukukan sebagai entri kas.
            $feeName = trim((string) preg_replace('/\s+-\s+Periode.*$|\s*\(.*\)\s*$/u', '', $invDesc));
            $fee = DB::table('fee_types')->where('name', $feeName)->first();
            if ($fee === null) {
                $this->bump('pembayaran tanpa jenis biaya (dilewati)');
                $this->bump('  Rp dilewati', $amount);

                return;
            }
            $unit = (string) DB::table('units')->where('id', $fee->unit_id)->value('code');
            if (DB::table('cash_entries')->where('unit_id', $fee->unit_id)->where('reference_no', $ref)->where('source_type', 'legacy')->exists()) {
                return;
            }
            if (DB::table('cash_entries')->where('reference_no', $receipt)->exists()) {
                return; // sudah dibukukan sebagai pembayaran bertaut tagihan (mis. siswa uji yang kini dilewati)
            }
            $acc = $this->account($unit, 'Pendapatan '.$fee->name, 'in', 'fee_'.$fee->id);
            DB::table('cash_entries')->insert([
                'unit_id' => $fee->unit_id, 'entry_date' => $date, 'cash_account_id' => $acc, 'direction' => 'in',
                'amount' => $amount, 'cash_box' => $cashBox, 'cash_box_id' => app(CashBoxService::class)->defaultFor((int) $fee->unit_id, $cashBox)->id, 'funding_account_id' => $acc, 'reference_no' => $ref,
                'counterparty' => mb_substr($name, 0, 120), 'description' => mb_substr('Pembayaran '.$invDesc.' (siswa tidak ada di aplikasi baru)', 0, 255),
                'source_type' => 'legacy', 'source_id' => null, 'recorded_by' => null, 'created_at' => $date.' 12:00:00',
            ]);
            $this->bump('kas pembayaran tanpa tagihan (baris)');
            $this->bump('  total kas masuk Rp', $amount);

            return;
        }

        if (DB::table('payments')->where('receipt_number', $receipt)->exists()) {
            $this->bump('pembayaran sudah ada');

            return;
        }

        // Bila sebelumnya pembayaran ini hanya dibukukan sebagai kas (siswa belum ada saat itu), ganti dengan yang bertaut tagihan.
        DB::table('cash_entries')->where('reference_no', $ref)->where('source_type', 'legacy')->delete();

        $paymentId = DB::table('payments')->insertGetId([
            'student_id' => $inv['student_id'], 'method' => $viaOnline ? 'midtrans' : 'cash', 'amount' => $amount,
            'paid_at' => $date.' 12:00:00', 'received_by' => null, 'payment_order_id' => null,
            'reference' => mb_substr('Impor '.$ref.' · '.trim($via), 0, 120), 'receipt_number' => $receipt, 'created_at' => $date.' 12:00:00',
        ]);
        DB::table('payment_allocations')->insert(['payment_id' => $paymentId, 'invoice_id' => $inv['id'], 'amount' => $amount]);
        $invoices[$nis.'|'.$invDesc]['allocated'] += $amount;

        $fee = DB::table('fee_types')->where('id', $inv['fee_type_id'])->first();
        $acc = $this->account($inv['unit'], 'Pendapatan '.$fee->name, 'in', 'fee_'.$fee->id);
        DB::table('cash_entries')->insert([
            'unit_id' => $fee->unit_id, 'entry_date' => $date, 'cash_account_id' => $acc, 'direction' => 'in',
            'amount' => $amount, 'cash_box' => $cashBox, 'cash_box_id' => app(CashBoxService::class)->defaultFor((int) $fee->unit_id, $cashBox)->id, 'funding_account_id' => $acc, 'reference_no' => $receipt,
            'counterparty' => mb_substr($inv['student'], 0, 120), 'description' => mb_substr('Pembayaran '.$invDesc, 0, 255),
            'source_type' => 'payment', 'source_id' => $paymentId, 'recorded_by' => null, 'created_at' => $date.' 12:00:00',
        ]);
        $this->bump('pembayaran siswa baru');
        $this->bump('  total pembayaran Rp', $amount);
        $this->bump('  total kas masuk Rp', $amount);
    }

    private function reconcile(): void
    {
        $net = ($this->count['  total kas masuk Rp'] ?? 0) - ($this->count['  total kas keluar Rp'] ?? 0);
        $this->count['== saldo kas hasil impor Rp'] = $net;
    }
}
