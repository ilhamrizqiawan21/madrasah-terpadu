<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Exceptions\Payments\MidtransRequestException;
use App\Exceptions\Payments\MidtransTransactionNotFoundException;
use App\Exceptions\Payments\MidtransUnavailableException;
use App\Models\PaymentNotification;
use Illuminate\Support\Str;

/**
 * Ringkasan kesehatan payment gateway untuk halaman Pengaturan > Payment Gateway.
 *
 * Keamanan: pesan untuk antarmuka web tidak boleh menyebut lokasi penyimpanan kunci
 * maupun nama variabel konfigurasi (PAYMENTS §2). Kunci tidak pernah dikirim ke browser.
 */
final class GatewayHealthService
{
    public function __construct(private readonly MidtransClient $client) {}

    /**
     * Masalah konfigurasi dalam bahasa netral (padanan web untuk `payments:check-config`).
     *
     * @return list<string>
     */
    public function configProblems(): array
    {
        if (! $this->isConfigured()) {
            return ['Kunci akses Midtrans belum dipasang. Hubungi pengelola server.'];
        }

        $isProduction = (bool) config('services.midtrans.is_production');
        $serverKey = (string) config('services.midtrans.server_key');
        $clientKey = (string) config('services.midtrans.client_key');
        $problems = [];

        $matches = $isProduction
            ? str_starts_with($serverKey, 'Mid-server-') && str_starts_with($clientKey, 'Mid-client-')
            : str_starts_with($serverKey, 'SB-Mid-server-') && str_starts_with($clientKey, 'SB-Mid-client-');
        if (! $matches) {
            $problems[] = $isProduction
                ? 'Mode produksi aktif tetapi kunci yang terpasang bukan kunci produksi. Pembayaran wali tidak akan berhasil.'
                : 'Mode uji coba aktif tetapi kunci yang terpasang bukan kunci uji coba (sandbox).';
        }
        if ($isProduction && ! str_starts_with((string) config('app.url'), 'https://')) {
            $problems[] = 'Alamat aplikasi belum memakai HTTPS. Mode produksi mewajibkan HTTPS.';
        }

        return $problems;
    }

    public function isConfigured(): bool
    {
        return (string) config('services.midtrans.server_key') !== ''
            && (string) config('services.midtrans.client_key') !== '';
    }

    /**
     * Uji koneksi: minta status order fiktif. Jawaban "transaksi tidak ditemukan" berarti
     * server Midtrans terjangkau dan kunci diterima.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'Kunci akses Midtrans belum dipasang. Hubungi pengelola server.'];
        }

        try {
            $this->client->getStatus('CEK-'.Str::upper((string) Str::ulid()));

            return ['ok' => true, 'message' => 'Terhubung ke Midtrans.'];
        } catch (MidtransTransactionNotFoundException) {
            return ['ok' => true, 'message' => 'Terhubung ke Midtrans dan kunci akses diterima.'];
        } catch (MidtransRequestException $e) {
            return ['ok' => false, 'message' => in_array($e->statusCode, [401, 403], true)
                ? 'Midtrans menolak kunci akses. Periksa kecocokan kunci dengan mode yang aktif.'
                : "Midtrans menjawab galat {$e->statusCode}."];
        } catch (MidtransUnavailableException) {
            return ['ok' => false, 'message' => 'Server Midtrans tidak dapat dihubungi. Periksa koneksi internet server.'];
        }
    }

    /**
     * @return array{last_received_at: string|null, last_valid: bool|null, last_24h: int, invalid_24h: int, unknown_24h: int}
     */
    public function webhookStats(): array
    {
        $last = PaymentNotification::query()->latest('received_at')->first(['received_at', 'signature_valid']);
        $recent = PaymentNotification::query()->where('received_at', '>=', now()->subDay());

        return [
            'last_received_at' => $last?->received_at->toIso8601String(),
            'last_valid' => $last?->signature_valid,
            'last_24h' => (clone $recent)->count(),
            'invalid_24h' => (clone $recent)->where('signature_valid', false)->count(),
            'unknown_24h' => (clone $recent)->where('process_result', 'unknown_order')->count(),
        ];
    }
}
