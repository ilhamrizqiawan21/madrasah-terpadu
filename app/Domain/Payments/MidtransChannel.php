<?php

declare(strict_types=1);

namespace App\Domain\Payments;

/**
 * Normalisasi dan label kanal pembayaran dari respons Get Status API Midtrans (ADR-050 butir 3).
 *
 * Hanya menerima data yang sudah terverifikasi lewat Get Status API (bukan payload webhook mentah).
 */
final class MidtransChannel
{
    public const array LABELS = [
        'bca_va' => 'BCA VA',
        'bni_va' => 'BNI VA',
        'bri_va' => 'BRI VA',
        'cimb_va' => 'CIMB Niaga VA',
        'permata_va' => 'Permata VA',
        'echannel' => 'Mandiri Bill',
        'bank_transfer' => 'Transfer Bank',
        'qris' => 'QRIS',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'dana' => 'DANA',
        'ovo' => 'OVO',
        'credit_card' => 'Kartu Kredit',
        'cstore' => 'Gerai Retail',
    ];

    /**
     * Ekstrak kode kanal baku dari payload Get Status Midtrans.
     *
     * @param  array<string, mixed>  $status
     */
    public static function fromStatus(array $status): ?string
    {
        $type = is_string($status['payment_type'] ?? null)
            ? strtolower(trim($status['payment_type']))
            : '';

        if ($type === '') {
            return null;
        }

        if ($type === 'permata') {
            return 'permata_va';
        }

        if ($type === 'bank_transfer') {
            $permata = $status['permata_va_number'] ?? null;
            if (is_string($permata) && trim($permata) !== '') {
                return 'permata_va';
            }

            $vaNumbers = $status['va_numbers'] ?? null;
            if (is_array($vaNumbers) && isset($vaNumbers[0]) && is_array($vaNumbers[0])) {
                $bank = is_string($vaNumbers[0]['bank'] ?? null)
                    ? strtolower(trim($vaNumbers[0]['bank']))
                    : '';
                if ($bank !== '') {
                    return mb_substr("{$bank}_va", 0, 50);
                }
            }

            return 'bank_transfer';
        }

        return mb_substr($type, 0, 50);
    }

    public static function label(string $channel): string
    {
        $normalized = strtolower(trim($channel));

        return self::LABELS[$normalized] ?? strtoupper(str_replace('_', ' ', $normalized));
    }
}
