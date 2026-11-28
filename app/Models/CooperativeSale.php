<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengambilan barang koperasi oleh siswa. Dibayar potong saldo dompet (`wallet`, langsung lunas)
 * atau dijadikan tagihan (`invoice`, dibayar di Kasir Sekolah). Batal = saldo dikembalikan atau
 * tagihan dibatalkan, dan stok dikembalikan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $student_id
 * @property int|null $cooperative_product_id
 * @property string $product_name
 * @property string $product_size
 * @property int $unit_price
 * @property int $qty
 * @property int $total
 * @property string $payment_method
 * @property int|null $wallet_entry_id
 * @property int|null $invoice_id
 * @property int $sold_by
 * @property CarbonImmutable $sold_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property-read Unit $unit
 * @property-read Student $student
 * @property-read CooperativeProduct|null $product
 * @property-read WalletEntry|null $walletEntry
 * @property-read Invoice|null $invoice
 * @property-read User $seller
 */
#[Fillable([
    'unit_id', 'student_id', 'cooperative_product_id', 'product_name', 'product_size', 'unit_price', 'qty', 'total',
    'payment_method', 'wallet_entry_id', 'invoice_id', 'sold_by', 'sold_at', 'cancelled_at', 'cancelled_by', 'cancel_reason',
])]
class CooperativeSale extends Model
{
    public const METHOD_WALLET = 'wallet';

    public const METHOD_INVOICE = 'invoice';

    /** @var array<string, string> */
    public const METHODS = [
        self::METHOD_WALLET => 'Potong saldo',
        self::METHOD_INVOICE => 'Jadi tagihan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'integer', 'qty' => 'integer', 'total' => 'integer',
            'sold_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<CooperativeProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(CooperativeProduct::class, 'cooperative_product_id');
    }

    /**
     * @return BelongsTo<WalletEntry, $this>
     */
    public function walletEntry(): BelongsTo
    {
        return $this->belongsTo(WalletEntry::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }
}
