<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WalletEntryType;
use App\Models\Payment;
use App\Models\WalletEntry;
use App\Services\Accounting\CashPostingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sekali jalan setelah deploy ADR-030 §9: memposting pembayaran dan isi saldo yang terjadi sebelum
 * posting otomatis ada. Idempoten; yang sudah dibatalkan dilewati (tidak pernah masuk kas).
 */
class PostCashHistory extends Command
{
    protected $signature = 'accounting:post-history {--dry-run : Hanya hitung, tanpa menulis}';

    protected $description = 'Posting pembayaran tagihan dan isi saldo lama ke Buku Kas Umum';

    public function handle(CashPostingService $posting): int
    {
        $payments = Payment::query()->whereNull('reversed_at')
            ->whereNotIn('id', DB::table('cash_entries')->where('source_type', CashPostingService::SOURCE_PAYMENT)->whereNotNull('source_id')->select('source_id'));
        $topUps = WalletEntry::query()->where('type', WalletEntryType::Topup->value)
            ->whereNotIn('id', WalletEntry::query()->where('type', WalletEntryType::Reversal->value)->where('reference_type', WalletEntry::class)->whereNotNull('reference_id')->select('reference_id'))
            ->whereNotIn('id', DB::table('cash_entries')->where('source_type', CashPostingService::SOURCE_TOPUP)->whereNotNull('source_id')->select('source_id'));

        $this->info("Pembayaran belum diposting: {$payments->count()} · Isi saldo belum diposting: {$topUps->count()}");
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $done = 0;
        $payments->orderBy('id')->each(function (Payment $p) use ($posting, &$done): void {
            DB::transaction(fn () => $posting->postPayment($p));
            $done++;
        });
        $topUps->orderBy('id')->each(function (WalletEntry $e) use ($posting, &$done): void {
            DB::transaction(fn () => $posting->postTopUp($e));
            $done++;
        });
        $this->info("{$done} transaksi diposting ke Buku Kas Umum.");

        return self::SUCCESS;
    }
}
