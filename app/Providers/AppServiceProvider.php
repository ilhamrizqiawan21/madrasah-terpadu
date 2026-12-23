<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Payments\MidtransSignature;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\Documents\Letterhead;
use App\Services\Payments\MidtransClient;
use App\Services\Settings\SettingsRepository;
use App\Support\Branding;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Kunci Midtrans hanya dibaca dari config (PAYMENTS §1.6); dibuat saat dipakai agar aplikasi tetap
        // berjalan ketika kunci belum diisi dan fitur pembayaran online nonaktif.
        // Sejak 2026-10-28 Midtrans menandatangani notifikasi dengan Signature Secret Key, terpisah dari Server Key.
        // Nilainya sama hanya untuk akun lama yang belum mengganti kunci, jadi Server Key cukup sebagai cadangan.
        $this->app->bind(MidtransSignature::class, static fn (): MidtransSignature => new MidtransSignature(
            (string) (config('services.midtrans.signature_key') ?: config('services.midtrans.server_key')),
        ));

        $this->app->bind(MidtransClient::class, static fn (): MidtransClient => new MidtransClient(
            serverKey: (string) config('services.midtrans.server_key'),
            isProduction: (bool) config('services.midtrans.is_production'),
            notificationUrl: rtrim((string) config('app.url'), '/').'/webhooks/midtrans',
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Semua dokumen PDF mendapat kop bersama; pemanggil yang tahu unit dokumen mengirim `kop` sendiri.
        View::composer('pdf.*', static function (ViewContract $view): void {
            if (! array_key_exists('kop', $view->getData())) {
                $view->with('kop', app(Letterhead::class)->forUnit());
            }
        });

        // Kanal WhatsApp cadangan no-op (ADR-005, T-404): terdaftar tetapi tidak dipakai di via().
        Notification::extend('whatsapp', static fn (): WhatsAppChannel => new WhatsAppChannel);

        // Favicon & warna utama unggahan (T-201/T-208) dipasang di root view.
        View::composer('app', function (ViewContract $view): void {
            $identity = app(SettingsRepository::class)->identity();
            $view->with('brandingFaviconUrl', Branding::assetUrl('favicon', $identity['favicon_path']));
            $view->with('brandingPrimaryColor', $identity['primary_color']);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Strict mode catches N+1 queries, silently dropped attributes, and
        // typos in attribute names during development and tests. Production
        // stays lenient so a missed eager load degrades instead of crashing.
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
