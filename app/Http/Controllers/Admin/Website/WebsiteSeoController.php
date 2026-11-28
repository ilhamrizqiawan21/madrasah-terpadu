<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Enums\SettingKey;
use App\Services\Settings\SettingsRepository;
use App\Services\Website\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Website Sekolah > SEO: judul, deskripsi, kata kunci, verifikasi mesin pencari, Google Analytics, nomor WhatsApp. */
class WebsiteSeoController extends WebsiteAdminController
{
    /** @var array<string, SettingKey> */
    private const FIELDS = [
        'site_title' => SettingKey::SiteTitle,
        'meta_description' => SettingKey::SiteDescription,
        'meta_keywords' => SettingKey::SiteKeywords,
        'whatsapp' => SettingKey::SiteWhatsapp,
        'google_verification' => SettingKey::SiteGoogleVerification,
        'bing_verification' => SettingKey::SiteBingVerification,
        'ga4_id' => SettingKey::SiteAnalyticsId,
    ];

    public function edit(SettingsRepository $settings, SiteContent $site): Response
    {
        $values = [];
        foreach (self::FIELDS as $field => $key) {
            $value = $settings->get($key);
            $values[$field] = is_string($value) ? $value : '';
        }

        return Inertia::render('admin/website/seo', [
            'values' => $values,
            'preview' => ['name' => $site->identity()['name'], 'url' => url('/')],
            'sitemapUrl' => url('/sitemap.xml'),
        ]);
    }

    public function update(Request $request, SettingsRepository $settings): RedirectResponse
    {
        $data = $request->validate([
            'site_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ ()-]*$/'],
            'google_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]*$/'],
            'bing_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]*$/'],
            'ga4_id' => ['nullable', 'string', 'regex:/^(G-[A-Z0-9]{4,20})?$/'],
        ], ['ga4_id.regex' => 'ID Google Analytics 4 berbentuk G-XXXXXXXXXX.'], [
            'site_title' => 'judul situs', 'meta_description' => 'deskripsi', 'meta_keywords' => 'kata kunci', 'whatsapp' => 'nomor WhatsApp',
            'google_verification' => 'kode verifikasi Google', 'bing_verification' => 'kode verifikasi Bing', 'ga4_id' => 'ID Google Analytics',
        ]);

        $values = [];
        foreach (self::FIELDS as $field => $key) {
            $value = trim((string) ($data[$field] ?? ''));
            $values[$key->value] = $value === '' ? null : $value;
        }
        $settings->setMany($values, $this->actor($request));

        return $this->done('Pengaturan SEO disimpan.');
    }
}
