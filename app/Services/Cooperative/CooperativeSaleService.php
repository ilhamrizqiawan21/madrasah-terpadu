<?php

declare(strict_types=1);

namespace App\Services\Cooperative;

use App\Enums\FeeRecurrence;
use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Wallet\FrozenWalletException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\CooperativeProduct;
use App\Models\CooperativeSale;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\InvoiceAdjustmentService;
use App\Services\Wallet\WalletService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penjualan koperasi ke siswa: stok dikunci dan dikurangi dalam transaksi yang sama dengan
 * pembayarannya (potong saldo atau tagihan baru). Batal mengembalikan saldo/membatalkan tagihan
 * dan stok; tagihan yang sudah dibayar tidak bisa dibatalkan dari sini.
 */
final class CooperativeSaleService
{
    /** Jenis tagihan sistem untuk penjualan koperasi yang dibayar lewat tagihan. */
    public const FEE_TYPE_NAME = 'Koperasi & Seragam';

    /** Jatuh tempo tagihan koperasi, dihitung dari tanggal pengambilan barang. */
    public const INVOICE_DUE_DAYS = 30;

    public function __construct(
        private readonly WalletService $wallets,
        private readonly InvoiceAdjustmentService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    public function sell(User $actor, Student $student, CooperativeProduct $product, int $qty, string $method): CooperativeSale
    {
        if (! array_key_exists($method, CooperativeSale::METHODS)) {
            throw ValidationException::withMessages(['payment_method' => 'Pilih jalur pembayaran.']);
        }
        if ($student->status !== StudentStatus::Active) {
            throw ValidationException::withMessages(['student_id' => 'Siswa tidak aktif.']);
        }
        if ($student->unit_id !== $product->unit_id) {
            throw ValidationException::withMessages(['cooperative_product_id' => 'Barang ini milik unit lain dari unit siswa.']);
        }

        return DB::transaction(function () use ($actor, $student, $product, $qty, $method): CooperativeSale {
            /** @var CooperativeProduct $locked */
            $locked = CooperativeProduct::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            if (! $locked->is_active) {
                throw ValidationException::withMessages(['cooperative_product_id' => 'Barang ini sedang tidak dijual.']);
            }
            if ($locked->stock < $qty) {
                throw ValidationException::withMessages(['qty' => "Stok tidak cukup. Sisa stok {$locked->stock}."]);
            }

            $now = CarbonImmutable::now(AppTimezone::name());
            $total = $locked->price * $qty;
            $label = trim("{$locked->name} {$locked->size}");

            $sale = CooperativeSale::query()->create([
                'unit_id' => $locked->unit_id,
                'student_id' => $student->id,
                'cooperative_product_id' => $locked->id,
                'product_name' => $locked->name,
                'product_size' => $locked->size,
                'unit_price' => $locked->price,
                'qty' => $qty,
                'total' => $total,
                'payment_method' => $method,
                'sold_by' => $actor->id,
                'sold_at' => $now,
            ]);

            if ($method === CooperativeSale::METHOD_WALLET) {
                try {
                    $entry = $this->wallets->cooperativePurchase(
                        $student, $total, "cooperative-sale-{$sale->id}", $actor, "Koperasi: {$label} × {$qty}", $sale->id,
                    );
                } catch (InsufficientBalanceException) {
                    throw ValidationException::withMessages(['payment_method' => 'Saldo siswa tidak cukup. Pilih "Jadi tagihan" atau isi saldo dulu.']);
                } catch (FrozenWalletException) {
                    throw ValidationException::withMessages(['payment_method' => 'Dompet siswa sedang dibekukan.']);
                }
                $sale->wallet_entry_id = $entry->id;
            } else {
                $invoice = Invoice::query()->create([
                    'student_id' => $student->id,
                    'fee_type_id' => $this->feeType()->id,
                    'billing_run_id' => null,
                    'period' => null,
                    'description' => "Koperasi: {$label} × {$qty}",
                    'amount' => $total,
                    'adjustment_total' => 0,
                    'paid_total' => 0,
                    'due_date' => $now->addDays(self::INVOICE_DUE_DAYS)->toDateString(),
                    'status' => InvoiceStatus::Unpaid,
                ]);
                $sale->invoice_id = $invoice->id;
            }
            $sale->save();

            $locked->decrement('stock', $qty);
            $this->audit->record('cooperative_sale.created', $sale, null, $sale->only([
                'student_id', 'product_name', 'product_size', 'qty', 'total', 'payment_method', 'wallet_entry_id', 'invoice_id',
            ]), $actor->id);

            return $sale;
        });
    }

    public function cancel(User $actor, CooperativeSale $sale, string $reason): CooperativeSale
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);
        }

        return DB::transaction(function () use ($actor, $sale, $reason): CooperativeSale {
            /** @var CooperativeSale $locked */
            $locked = CooperativeSale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['sale' => 'Penjualan ini sudah dibatalkan.']);
            }

            if ($locked->payment_method === CooperativeSale::METHOD_WALLET && $locked->wallet_entry_id !== null) {
                $entry = WalletEntry::query()->findOrFail($locked->wallet_entry_id);
                $this->wallets->reverse($entry, "cooperative-sale-{$locked->id}-cancel", $actor, "Batal koperasi: {$reason}");
            } elseif ($locked->invoice_id !== null) {
                $invoice = Invoice::query()->findOrFail($locked->invoice_id);
                if ($invoice->paid_total > 0) {
                    throw ValidationException::withMessages(['sale' => 'Tagihannya sudah dibayar. Batalkan pembayarannya dulu di Kasir Sekolah.']);
                }
                if ($invoice->status !== InvoiceStatus::Cancelled) {
                    $this->invoices->cancel($actor, $invoice, "Batal koperasi: {$reason}");
                }
            }

            $locked->update(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
            if ($locked->cooperative_product_id !== null) {
                CooperativeProduct::query()->whereKey($locked->cooperative_product_id)->lockForUpdate()->first()?->increment('stock', $locked->qty);
            }
            $this->audit->record('cooperative_sale.cancelled', $locked, null, ['reason' => $reason], $actor->id);

            return $locked;
        });
    }

    private function feeType(): FeeType
    {
        return FeeType::query()->firstOrCreate(
            ['unit_id' => null, 'name' => self::FEE_TYPE_NAME],
            ['category' => 'Koperasi', 'recurrence' => FeeRecurrence::Once, 'default_amount' => 0, 'is_active' => true],
        );
    }
}
