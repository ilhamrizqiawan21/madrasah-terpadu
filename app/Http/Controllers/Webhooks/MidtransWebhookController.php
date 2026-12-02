<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Payments\MidtransSignature;
use App\Enums\PaymentOrderStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessMidtransNotification;
use App\Models\PaymentNotification;
use App\Models\PaymentOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Penerima HTTP Notification Midtrans (T-703, PAYMENTS §4). Tanpa CSRF dan sesi pengguna;
 * signature yang valid memicu konfirmasi; signature tidak valid hanya memicu konfirmasi ulang untuk order
 * yang masih menunggu (ADR-046). Status akhir selalu dari Get Status di job.
 */
class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransSignature $signature): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();

        $valid = $signature->isValid($payload);
        $orderId = is_string($payload['order_id'] ?? null) ? Str::limit($payload['order_id'], 64, '') : null;

        $notification = PaymentNotification::query()->create([
            'order_id' => $orderId,
            'transaction_status' => is_string($payload['transaction_status'] ?? null) ? Str::limit($payload['transaction_status'], 30, '') : null,
            'status_code' => is_string($payload['status_code'] ?? null) ? Str::limit($payload['status_code'], 5, '') : null,
            'signature_valid' => $valid,
            'payload' => $payload,
            'received_at' => now(),
        ]);

        if (! $valid) {
            // Jangan catat payload lengkap: cukup penanda untuk penelusuran.
            Log::warning('Webhook Midtrans dengan signature tidak valid.', [
                'notification_id' => $notification->id,
                'order_id' => $orderId,
                'ip' => $request->ip(),
            ]);

            // ADR-046: signature tidak valid tidak lagi menghentikan konfirmasi. Isi webhook diabaikan; status
            // dan nominal tetap diambil dari Get Status. Hanya untuk order yang ada dan masih menunggu, paling
            // banyak sekali per 30 detik per order, agar webhook palsu tidak membanjiri API Midtrans.
            if ($orderId !== null && $this->shouldConfirmWithoutSignature($orderId)) {
                ProcessMidtransNotification::dispatch($notification->id);

                return response()->json(['status' => 'confirming']);
            }

            return response()->json(['status' => 'invalid signature'], 403);
        }

        ProcessMidtransNotification::dispatch($notification->id);

        return response()->json(['status' => 'ok']);
    }

    private function shouldConfirmWithoutSignature(string $orderId): bool
    {
        $pending = PaymentOrder::query()
            ->where('order_id', $orderId)
            ->where('status', PaymentOrderStatus::Pending)
            ->exists();

        return $pending && Cache::add('midtrans-unsigned:'.$orderId, true, now()->addSeconds(30));
    }
}
