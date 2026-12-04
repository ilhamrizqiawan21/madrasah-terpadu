<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tujuan order Midtrans (PAYMENTS §1): pelunasan tagihan, isi saldo kantin, atau biaya formulir PPDB.
 */
enum PaymentOrderPurpose: string
{
    case Invoices = 'invoices';
    case WalletTopup = 'wallet_topup';
    case PpdbFee = 'ppdb_fee';
    case PpdbEntranceFee = 'ppdb_entrance_fee';

    public function label(): string
    {
        return match ($this) {
            self::Invoices => 'Tagihan',
            self::WalletTopup => 'Isi saldo kantin',
            self::PpdbFee => 'Biaya formulir PPDB',
            self::PpdbEntranceFee => 'Uang pangkal PPDB',
        };
    }

    public function orderPrefix(): string
    {
        return match ($this) {
            self::Invoices => 'INV-',
            self::WalletTopup => 'TOP-',
            self::PpdbFee => 'PPD-',
            self::PpdbEntranceFee => 'PPE-',
        };
    }
}
