<?php

declare(strict_types=1);

/*
| Domain configuration. Values here are defaults; anything a school admin
| must change at runtime lives in the `settings` table (docs/SCHEMA.md) and
| overrides these. Never read env() outside config files.
*/

return [

    'foundation_name' => 'Yayasan Amal Jaya Berkah',

    // Aplikasi lama yang masih memegang keuangan selama masa paralel (ADR-021); kosong = tanpa tautan.
    'legacy_finance_url' => env('LEGACY_FINANCE_URL', ''),

    'security' => [
        // Wajib 2FA untuk Admin & Bendahara (T-104). Dimatikan sementara atas
        // keputusan pemilik (ADR-025); nyalakan sebelum produksi.
        'require_two_factor' => (bool) env('REQUIRE_TWO_FACTOR', false),
        // Fitur 2FA secara keseluruhan (ADR-026). false = tanpa tantangan kode saat login
        // dan tanpa menu 2FA di Keamanan, termasuk untuk akun yang sudah pernah mengaktifkannya.
        'two_factor_enabled' => (bool) env('TWO_FACTOR_ENABLED', false),
    ],

    // Akun yang dipakai seeder demo lokal (DemoSeeder tidak berjalan di produksi).
    'demo' => [
        'counselor' => env('DEMO_COUNSELOR', 'bk.uji'),
        'teacher' => env('DEMO_TEACHER', 'pratinjau.guru'),
    ],

    'attendance' => [
        // Default gate times per unit, overridable in Pengaturan > Presensi.
        'defaults' => [
            'check_in_opens_at' => '05:30',
            'late_after' => '07:00',
            'check_out_opens_at' => '11:00',
            'absent_after' => '09:00',
        ],
        // A second scan of the same student within this window is ignored.
        'duplicate_scan_window_seconds' => 120,
        // How many days back a guardian may submit a leave request.
        'leave_backdate_days' => 3,
    ],

    'wallet' => [
        // Upper bound a guardian may set as a daily spending limit (rupiah).
        'max_daily_limit' => 100_000,
        'default_daily_limit' => 20_000,
        'min_top_up' => 10_000,
        'max_top_up' => 1_000_000,
        // A cashier may reverse their own purchase within this window.
        'cashier_reversal_window_minutes' => 15,
    ],

    'habits' => [
        'guardian_backdate_days' => 3,
    ],

    'payments' => [
        // Pending Snap orders expire after this many hours.
        'order_expiry_hours' => 24,
        // ADR-009/U-05 (pemilik, 2026-11-28: dimatikan dulu): kelebihan bayar online saat tagihan sudah
        // lunas di kasir hanya ditandai tinjau dan dikembalikan manual oleh bendahara.
        // true = kelebihan otomatis masuk saldo kantin siswa.
        'overpayment_to_wallet' => (bool) env('PAYMENTS_OVERPAYMENT_TO_WALLET', false),
        'enabled_payments' => [
            'other_qris', 'gopay', 'shopeepay',
            'bca_va', 'bni_va', 'bri_va', 'permata_va', 'echannel',
        ],
    ],

    'notifications' => [
        // Categories a guardian can toggle. `billing` and `account` are always on.
        'categories' => ['attendance', 'canteen', 'behavior', 'habit', 'quran', 'billing', 'account'],
        'always_on' => ['billing', 'account'],
    ],

    // Situs publik (Website Sekolah): koordinat untuk jadwal salat harian di beranda. Bawaan: Kolaka.
    'website' => [
        'latitude' => (float) env('SITE_LATITUDE', -4.0495),
        'longitude' => (float) env('SITE_LONGITUDE', 121.5937),
        'timezone' => env('SITE_TIMEZONE', 'Asia/Makassar'),
    ],

    // Aplikasi Android (TWA) yang diunduh dari situs publik. Berkas APK disimpan di luar
    // public/ dan di luar git; hanya rute /aplikasi/unduh yang menyajikannya.
    'android_app' => [
        'path' => env('ANDROID_APK_PATH', storage_path('app/android/MadrasahTerpadu.apk')),
        'version' => env('ANDROID_APK_VERSION', '1.0.0'),
        'package' => 'com.dikolaka.madrasah',
        'min_android' => '7.0',
    ],

    // Perpustakaan: denda keterlambatan per hari per buku (aplikasi lama Rp 2.000/hari).
    'library' => [
        'fine_per_day' => (int) env('LIBRARY_FINE_PER_DAY', 2000),
    ],

];
