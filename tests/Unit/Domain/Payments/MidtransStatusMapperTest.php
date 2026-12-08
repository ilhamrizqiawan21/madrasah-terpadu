<?php

declare(strict_types=1);

use App\Domain\Payments\MidtransOutcome;
use App\Domain\Payments\MidtransStatusMapper;

it('memetakan status Midtrans sesuai tabel PAYMENTS §4', function (?string $status, ?string $fraud, MidtransOutcome $expected): void {
    expect(MidtransStatusMapper::map($status, $fraud))->toBe($expected);
})->with([
    'settlement' => ['settlement', null, MidtransOutcome::Paid],
    'settlement huruf besar' => ['SETTLEMENT', null, MidtransOutcome::Paid],
    'capture accept' => ['capture', 'accept', MidtransOutcome::Paid],
    'capture challenge' => ['capture', 'challenge', MidtransOutcome::Challenge],
    'capture tanpa fraud_status' => ['capture', null, MidtransOutcome::Challenge],
    'capture deny' => ['capture', 'deny', MidtransOutcome::Failed],
    'pending' => ['pending', null, MidtransOutcome::Pending],
    'expire' => ['expire', null, MidtransOutcome::Expired],
    'cancel' => ['cancel', null, MidtransOutcome::Failed],
    'deny' => ['deny', null, MidtransOutcome::Failed],
    'refund' => ['refund', null, MidtransOutcome::NeedsReview],
    'partial_refund' => ['partial_refund', null, MidtransOutcome::NeedsReview],
    'chargeback' => ['chargeback', null, MidtransOutcome::NeedsReview],
    'kosong' => [null, null, MidtransOutcome::Unknown],
    'tak dikenal' => ['aneh', null, MidtransOutcome::Unknown],
]);

it('mengubah gross_amount Midtrans menjadi rupiah utuh', function (mixed $input, ?int $expected): void {
    expect(MidtransStatusMapper::grossAmountToInt($input))->toBe($expected);
})->with([
    ['150000.00', 150000],
    ['150000', 150000],
    ['150000.0', 150000],
    [150000, 150000],
    ['150000.50', null],
    ['-1.00', null],
    ['abc', null],
    [null, null],
    [150000.0, null],
]);

/**
 * @return array<string, mixed>
 */
function feeStatus(string $gross, string $original, string $fee): array
{
    return [
        'gross_amount' => $gross,
        'metadata' => ['extra_info' => ['gross_amount_info' => [
            'original_amount' => $original,
            'gross_amount' => (string) (int) $gross,
            'customer_imposed_payment_fee' => $fee,
            'customer_imposed_fee_percentage' => '100.00',
        ]]],
    ];
}

it('menerima nominal order bila biaya transaksi dibebankan ke pembayar', function (array $status, int $orderAmount, bool $expected): void {
    expect(MidtransStatusMapper::paidAmountMatches($status, $orderAmount))->toBe($expected);
})->with([
    'nominal persis' => [['gross_amount' => '600000.00'], 600_000, true],
    'nominal beda tanpa info biaya' => [['gross_amount' => '603622.00'], 600_000, false],
    'QRIS + biaya pembayar' => [feeStatus('603622.00', '600000', '3622'), 600_000, true],
    'VA + biaya pembayar' => [feeStatus('304440.00', '300000', '4440'), 300_000, true],
    'nominal asli tidak sama dengan order' => [feeStatus('503622.00', '500000', '3622'), 600_000, false],
    'gross tidak sama dengan asli + biaya' => [feeStatus('610000.00', '600000', '3622'), 600_000, false],
    'biaya nol' => [feeStatus('600001.00', '600000', '0'), 600_000, false],
    'biaya bukan angka' => [feeStatus('603622.00', '600000', 'abc'), 600_000, false],
    'gross kurang dari order' => [['gross_amount' => '590000.00'], 600_000, false],
]);
