<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Alasan order masuk antrean "Perlu ditinjau" bendahara (PAYMENTS §4, ADR-009).
 */
enum PaymentReviewReason: string
{
    case AmountMismatch = 'amount_mismatch';
    case NeedsReview = 'needs_review';
    case Overpaid = 'overpaid';
    case Challenge = 'challenge';
    case LatePayment = 'late_payment';
    case AfterExpiry = 'after_expiry';
    case PpdbQuotaFull = 'ppdb_quota_full';
    case PpdbFinalDeadline = 'ppdb_final_deadline';

    public function label(): string
    {
        return match ($this) {
            self::AmountMismatch => 'Nominal tidak cocok',
            self::NeedsReview => 'Refund/chargeback',
            self::Overpaid => 'Kelebihan bayar',
            self::Challenge => 'Ditahan fraud check',
            self::LatePayment => 'Pembayaran melewati tenggat',
            self::AfterExpiry => 'Bayar setelah kedaluwarsa',
            self::PpdbQuotaFull => 'PPDB: kuota terpenuhi',
            self::PpdbFinalDeadline => 'PPDB: lewat batas akhir daftar ulang',
        };
    }
}
