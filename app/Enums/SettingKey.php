<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Kunci yang boleh disimpan di tabel `settings`. Kunci di luar daftar ini ditolak
 * agar tabel tidak menjadi tempat sampah konfigurasi.
 */
enum SettingKey: string
{
    case AppName = 'identity.app_name';
    case FoundationName = 'identity.foundation_name';
    case Address = 'identity.address';
    case City = 'identity.city';
    case Phone = 'identity.phone';
    case GuardianServiceHours = 'identity.guardian_service_hours';
    case Email = 'identity.email';
    case LogoPath = 'identity.logo_path';
    case FaviconPath = 'identity.favicon_path';
    case PrimaryColor = 'appearance.primary_color';
    case HabitStreakEnabled = 'habits.streak_enabled';
    case HabitStreakDays = 'habits.streak_days';
    case HabitStreakPoints = 'habits.streak_points';
    case WhatsappEnabled = 'whatsapp.enabled';
    case WhatsappProvider = 'whatsapp.provider';
    case WhatsappEndpoint = 'whatsapp.endpoint';
    case SiteTitle = 'website.site_title';
    case SiteDescription = 'website.meta_description';
    case SiteKeywords = 'website.meta_keywords';
    case SiteGoogleVerification = 'website.google_verification';
    case SiteBingVerification = 'website.bing_verification';
    case SiteAnalyticsId = 'website.ga4_id';
    case SiteWhatsapp = 'website.whatsapp';
    case PpdbContactName = 'ppdb.contact_name';
    case PpdbWhatsapp = 'ppdb.whatsapp';
    case PpdbContactNameMi = 'ppdb.contact_name_mi';
    case PpdbWhatsappMi = 'ppdb.whatsapp_mi';
    case PpdbContactNameRa = 'ppdb.contact_name_ra';
    case PpdbWhatsappRa = 'ppdb.whatsapp_ra';
    case PpdbContactNameTpq = 'ppdb.contact_name_tpq';
    case PpdbWhatsappTpq = 'ppdb.whatsapp_tpq';
    case LetterheadMode = 'letterhead.mode';
    case LetterheadImagePath = 'letterhead.image_path';
    case LetterheadLine1 = 'letterhead.line1';
    case LetterheadLine2 = 'letterhead.line2';
    case LetterheadLine3 = 'letterhead.line3';
    case LetterheadAddress = 'letterhead.address';
    case LetterheadContact = 'letterhead.contact';
    case LetterheadRightLogoPath = 'letterhead.right_logo_path';
    case LetterheadSigner = 'letterhead.signer_title';
    case PayrollHonorBasis = 'payroll.honor_basis';

    public function label(): string
    {
        return match ($this) {
            self::AppName => 'Nama aplikasi',
            self::FoundationName => 'Nama yayasan',
            self::Address => 'Alamat',
            self::City => 'Kota/kabupaten',
            self::Phone => 'Telepon',
            self::GuardianServiceHours => 'Jam layanan wali',
            self::Email => 'Email',
            self::LogoPath => 'Logo',
            self::FaviconPath => 'Favicon',
            self::PrimaryColor => 'Warna utama',
            self::HabitStreakEnabled => 'Aktifkan poin streak mutabaah',
            self::HabitStreakDays => 'Jumlah hari streak mutabaah',
            self::HabitStreakPoints => 'Poin streak mutabaah',
            self::WhatsappEnabled => 'Aktifkan gateway WhatsApp',
            self::WhatsappProvider => 'Penyedia gateway WhatsApp',
            self::WhatsappEndpoint => 'URL endpoint WhatsApp',
            self::SiteTitle => 'Judul situs',
            self::SiteDescription => 'Deskripsi situs',
            self::SiteKeywords => 'Kata kunci situs',
            self::SiteGoogleVerification => 'Kode verifikasi Google',
            self::SiteBingVerification => 'Kode verifikasi Bing',
            self::SiteAnalyticsId => 'ID Google Analytics 4',
            self::SiteWhatsapp => 'Nomor WhatsApp situs',
            self::PpdbContactName => 'Narahubung panitia PPDB',
            self::PpdbWhatsapp => 'WhatsApp panitia PPDB',
            self::PpdbContactNameMi => 'Narahubung panitia PPDB MI',
            self::PpdbWhatsappMi => 'WhatsApp panitia PPDB MI',
            self::PpdbContactNameRa => 'Narahubung panitia PPDB RA',
            self::PpdbWhatsappRa => 'WhatsApp panitia PPDB RA',
            self::PpdbContactNameTpq => 'Narahubung panitia PPDB TPQ',
            self::PpdbWhatsappTpq => 'WhatsApp panitia PPDB TPQ',
            self::LetterheadMode => 'Jenis kop surat',
            self::LetterheadImagePath => 'Gambar kop surat',
            self::LetterheadLine1 => 'Kop baris 1',
            self::LetterheadLine2 => 'Kop baris 2',
            self::LetterheadLine3 => 'Kop baris 3',
            self::LetterheadAddress => 'Alamat kop',
            self::LetterheadContact => 'Kontak kop',
            self::LetterheadRightLogoPath => 'Logo kanan kop',
            self::LetterheadSigner => 'Jabatan penanda tangan',
            self::PayrollHonorBasis => 'Dasar honor JP (jadwal atau presensi)',
        };
    }
}
