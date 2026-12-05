<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CashBox;
use App\Models\CashEntry;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbPortalService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('dua proses pelunasan memperebutkan kunci dan hanya membuat satu kas', function (string $first, string $second): void {
    if (DB::getDriverName() !== 'mysql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_testing')) {
        throw new RuntimeException('Uji konkurensi harus memakai database MySQL khusus testing.');
    }
    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'Asia/Makassar'));
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    config(['services.midtrans.server_key' => 'SB-Mid-server-entrance-test', 'services.midtrans.is_production' => false]);
    Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'race', 'redirect_url' => 'https://app.sandbox.midtrans.com/race'], 201)]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);
    $student = User::factory()->create();
    $student->assignRole(Role::Student->value);
    $wave = PpdbWave::query()->create(['unit_id' => Unit::factory()->create()->id, 'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2030-07-01'])->id, 'name' => 'Balapan kas', 'quota' => 10, 'form_fee' => 100000, 'flow' => PpdbFlow::Staged, 'is_active' => true]);
    $applicant = new PpdbApplicant;
    $applicant->forceFill(['unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id, 'name' => 'Pendaftar', 'gender' => 'L', 'registration_number' => 'RACE-1', 'status' => PpdbApplicant::PAID, 'decision' => 'passed', 'user_id' => $student->id])->save();
    app(PpdbEntranceBillService::class)->configureFee($wave, 2500000, $admin);
    app(PpdbPortalService::class)->announceWave($wave, false, null, $admin);
    $bill = PpdbEntranceBill::query()->sole();
    $box = app(CashBoxService::class)->defaultFor($wave->unit_id, CashBox::KIND_CASH);
    $order = app(PaymentOrderService::class)->createForPpdbEntrance($bill, $student);
    $results = runEntrancePaymentWorkers([
        [$first, $bill->id, $order->id],
        [$second, $bill->id, $order->id],
    ], $admin, $box);
    expect(max(array_column($results, 'wait_ms')))->toBeGreaterThan(100)
        ->and($bill->fresh()->paid_at)->not->toBeNull()
        ->and(CashEntry::where('source_type', 'ppdb_entrance_fee')->count())->toBe(1)
        ->and((int) CashEntry::where('source_type', 'ppdb_entrance_fee')->sum('amount'))->toBe(2500000)
        ->and(AuditLog::where('action', 'ppdb.entrance_paid')->count())->toBe(1);
})->with([['cash', 'cash'], ['cash', 'gateway'], ['gateway', 'gateway']])->group('mysql');

function runEntrancePaymentWorkers(array $attempts, User $admin, CashBox $box): array
{
    $db = DB::connection()->getConfig();
    $env = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_HOST' => (string) $db['host'],
        'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => (string) $db['database'], 'DB_USERNAME' => (string) $db['username'], 'DB_PASSWORD' => (string) $db['password'],
        'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'MIDTRANS_SERVER_KEY' => 'SB-Mid-server-entrance-test', 'MIDTRANS_IS_PRODUCTION' => 'false',
    ];
    $barrier = sys_get_temp_dir().'/ppdb-entrance-'.bin2hex(random_bytes(8));
    $workers = [];
    foreach ($attempts as $index => [$mode, $billId, $orderId]) {
        $worker = new Process([PHP_BINARY, base_path('tests/Support/ppdb-entrance-worker.php'), $mode, (string) $billId, (string) $admin->id, (string) $box->id, (string) $orderId, $barrier, (string) $index], base_path(), $env);
        $worker->setTimeout(20);
        $worker->start();
        $workers[] = $worker;
    }

    try {
        $deadline = microtime(true) + 10;
        while (! is_file($barrier.'.0.ready') || ! is_file($barrier.'.1.ready')) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Worker tidak siap: '.implode(' ', array_map(fn (Process $p): string => $p->getErrorOutput().$p->getOutput(), $workers)));
            }
            usleep(10000);
        }
        touch($barrier.'.go');
        $results = [];
        foreach ($workers as $index => $worker) {
            expect($worker->wait())->toBe(0, $worker->getErrorOutput().$worker->getOutput());
            $results[] = json_decode((string) file_get_contents($barrier.'.'.$index.'.result'), true, flags: JSON_THROW_ON_ERROR);
        }

        return $results;
    } finally {
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
        foreach (glob($barrier.'.*') ?: [] as $file) {
            unlink($file);
        }
    }
}

test('dua pembayaran terlambat bersamaan hanya mendapatkan satu kursi tersisa', function (string $first, string $second): void {
    if (DB::getDriverName() !== 'mysql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_testing')) {
        throw new RuntimeException('Uji konkurensi harus memakai database MySQL khusus testing.');
    }
    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'Asia/Makassar'));
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    config(['services.midtrans.server_key' => 'SB-Mid-server-entrance-test', 'services.midtrans.is_production' => false]);
    Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'race', 'redirect_url' => 'https://app.sandbox.midtrans.com/race'], 201)]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);
    $wave = PpdbWave::query()->create([
        'unit_id' => Unit::factory()->create()->id, 'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2030-07-01'])->id,
        'name' => 'Balapan daftar ulang', 'quota' => 1, 'form_fee' => 100000, 'flow' => PpdbFlow::Staged,
        'reregistration_final_on' => '2027-03-10', 'is_active' => true,
    ]);
    foreach ([1, 2] as $number) {
        $user = User::factory()->create();
        $user->assignRole(Role::Student->value);
        PpdbApplicant::query()->forceCreate([
            'unit_id' => $wave->unit_id, 'ppdb_wave_id' => $wave->id,
            'name' => 'Pendaftar '.$number, 'registration_number' => 'LATE-'.$number,
            'gender' => 'L', 'status' => PpdbApplicant::PAID, 'decision' => 'passed', 'user_id' => $user->id,
        ]);
    }
    app(PpdbEntranceBillService::class)->configureFee($wave, 2500000, $admin);
    app(PpdbPortalService::class)->announceWave($wave, false, null, $admin);
    $bills = PpdbEntranceBill::query()->with('applicant.user')->orderBy('id')->get();
    $attempts = [];
    foreach ([$first, $second] as $index => $mode) {
        $bill = $bills[$index];
        $order = $mode === 'late_gateway'
            ? app(PaymentOrderService::class)->createForPpdbEntrance($bill, $bill->applicant->user)
            : null;
        $attempts[] = [$mode, $bill->id, $order?->id ?? 0];
    }
    $box = app(CashBoxService::class)->defaultFor($wave->unit_id, CashBox::KIND_CASH);

    $results = runEntrancePaymentWorkers($attempts, $admin, $box);
    expect(max(array_column($results, 'wait_ms')))->toBeGreaterThan(100)
        ->and(array_column($results, 'outcome'))->toEqualCanonicalizing(['paid', 'rejected'])
        ->and(PpdbEntranceBill::query()->whereNotNull('paid_at')->count())->toBe(1)
        ->and(PpdbApplicant::query()->where('disqualification_reason', 'Kuota terpenuhi')->count())->toBe(1)
        ->and(CashEntry::where('source_type', 'ppdb_entrance_fee')->count())->toBe(1);
})->with([['late_cash', 'late_cash'], ['late_cash', 'late_gateway'], ['late_gateway', 'late_gateway']])->group('mysql');
