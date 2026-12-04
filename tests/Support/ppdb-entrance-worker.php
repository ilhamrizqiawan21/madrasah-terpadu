<?php

declare(strict_types=1);

use App\Models\PaymentOrder;
use App\Models\PpdbEntranceBill;
use App\Models\User;
use App\Services\Payments\PaymentReconciliationService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('app.env') !== 'testing' || ! str_ends_with((string) DB::connection()->getDatabaseName(), '_testing')) {
    throw new RuntimeException('Worker hanya untuk database testing.');
}
Carbon::setTestNow(CarbonImmutable::parse('2027-01-10 10:00:00', 'Asia/Makassar'));
Notification::fake();
[$script, $mode, $billId, $actorId, $cashBoxId, $orderId, $barrier, $workerId] = $argv;
$waitMs = 0.0;
$delayed = false;
DB::listen(static function (QueryExecuted $event) use (&$waitMs, &$delayed): void {
    if (str_contains(strtolower($event->sql), 'for update')) {
        $waitMs = max($waitMs, $event->time);
        if (! $delayed && str_contains($event->sql, 'ppdb_waves')) {
            $delayed = true;
            usleep(250000);
        }
    }
});
touch($barrier.'.'.$workerId.'.ready');
$deadline = microtime(true) + 10;
while (! is_file($barrier.'.go')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Barrier timeout.');
    }
    usleep(10000);
}
try {
    if ($mode === 'cash') {
        app(PpdbEntrancePaymentService::class)->payCash(PpdbEntranceBill::query()->findOrFail($billId), (int) $cashBoxId, User::query()->findOrFail($actorId));
    } else {
        Http::fake(['https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'transaction_status' => 'settlement', 'gross_amount' => '2500000.00', 'payment_type' => 'qris',
            'settlement_time' => '2027-01-10 09:00:00',
        ])]);
        app(PaymentReconciliationService::class)->reconcileOrder(PaymentOrder::query()->findOrFail($orderId));
    }
    file_put_contents($barrier.'.'.$workerId.'.result', json_encode(['wait_ms' => $waitMs], JSON_THROW_ON_ERROR));
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage()."\n");
    exit(1);
}
