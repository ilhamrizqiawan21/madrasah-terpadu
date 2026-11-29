<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\GatewayHealthService;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan > Midtrans, WhatsApp, Cadangan Data, dan Impor Data.
 */
class SystemSettingController extends Controller
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function paymentGateway(GatewayHealthService $health): Response
    {
        $isProduction = (bool) config('services.midtrans.is_production', false);
        $methodLabels = [
            'other_qris' => 'QRIS (semua e-wallet & m-banking)', 'gopay' => 'GoPay', 'shopeepay' => 'ShopeePay',
            'bca_va' => 'Virtual Account BCA', 'bni_va' => 'Virtual Account BNI', 'bri_va' => 'Virtual Account BRI',
            'permata_va' => 'Virtual Account Permata', 'echannel' => 'Mandiri Bill Payment',
        ];

        return Inertia::render('admin/settings/payment-gateway', [
            'midtrans' => [
                'is_production' => $isProduction,
                'configured' => $health->isConfigured(),
                'problems' => $health->configProblems(),
                'webhook_url' => url('/webhooks/midtrans'),
                'methods' => array_values(array_map(
                    fn (string $m): string => $methodLabels[$m] ?? $m,
                    (array) config('sekolah.payments.enabled_payments', []),
                )),
                'order_expiry_hours' => (int) config('sekolah.payments.order_expiry_hours', 24),
                'min_top_up' => (int) config('sekolah.wallet.min_top_up', 10_000),
                'max_top_up' => (int) config('sekolah.wallet.max_top_up', 1_000_000),
                'overpayment_to_wallet' => (bool) config('sekolah.payments.overpayment_to_wallet', false),
            ],
            'webhooks' => $health->webhookStats(),
        ]);
    }

    /** Tombol "Tes koneksi": hasilnya ditampilkan sebagai toast. */
    public function testGateway(GatewayHealthService $health): RedirectResponse
    {
        $result = $health->testConnection();
        Inertia::flash('toast', ['type' => $result['ok'] ? 'success' : 'error', 'message' => $result['message']]);

        return back();
    }

    public function whatsapp(): Response
    {
        return Inertia::render('admin/settings/whatsapp', [
            'whatsapp' => [
                'enabled' => (bool) $this->settings->get(SettingKey::WhatsappEnabled, false),
                'provider' => (string) $this->settings->get(SettingKey::WhatsappProvider, 'fonnte'),
                'endpoint' => (string) $this->settings->get(SettingKey::WhatsappEndpoint, ''),
            ],
        ]);
    }

    public function updateWhatsapp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'provider' => ['required', Rule::in(['fonnte', 'wablas', 'meta_cloud', 'custom'])],
            'endpoint' => ['nullable', 'url', 'max:255'],
        ], [], [
            'enabled' => 'status aktif',
            'provider' => 'penyedia gateway',
            'endpoint' => 'URL endpoint',
        ]);

        $this->settings->setMany([
            SettingKey::WhatsappEnabled->value => (bool) $validated['enabled'],
            SettingKey::WhatsappProvider->value => (string) $validated['provider'],
            SettingKey::WhatsappEndpoint->value => isset($validated['endpoint']) ? (string) $validated['endpoint'] : '',
        ], $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan gateway WhatsApp disimpan.']);

        return back();
    }

    public function backup(): Response
    {
        $disk = Storage::disk('local');
        $files = $disk->exists('backups') ? $disk->files('backups') : [];
        $tz = AppTimezone::name();

        $backups = array_values(array_map(fn (string $path): array => [
            'name' => basename($path),
            'size_kb' => (int) ceil($disk->size($path) / 1024),
            'created_at' => CarbonImmutable::createFromTimestamp($disk->lastModified($path), $tz)->format('d/m/Y H.i'),
        ], array_reverse(array_slice($files, -10))));

        return Inertia::render('admin/settings/backup', [
            'database' => [
                'connection' => (string) config('database.default'),
                'units_count' => Unit::query()->count(),
                'students_count' => Student::query()->count(),
                'users_count' => User::query()->count(),
            ],
            'backups' => $backups,
        ]);
    }

    public function createBackup(Request $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $now = CarbonImmutable::now(AppTimezone::name());
        $filename = 'backups/snapshot-'.$now->format('Ymd-His').'.json';

        $payload = [
            'generated_at' => $now->toIso8601String(),
            'generated_by' => $actor->username,
            'units' => Unit::query()->orderBy('id')->get()->toArray(),
            'academic_years' => AcademicYear::query()->orderBy('id')->get()->toArray(),
            'settings' => Setting::query()->orderBy('key')->get(['key', 'value'])->toArray(),
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        Storage::disk('local')->put($filename, is_string($json) ? $json : '{}');

        DB::transaction(function () use ($filename, $actor): void {
            $this->auditLogger->record(
                action: 'created_backup',
                subject: Setting::class,
                after: ['file' => basename($filename)],
                userId: $actor->id,
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cadangan snapshot berhasil dibuat.']);

        return back();
    }

    public function importHub(): Response
    {
        return Inertia::render('admin/settings/import-hub');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
