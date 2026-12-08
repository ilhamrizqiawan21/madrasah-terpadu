<?php

declare(strict_types=1);

namespace App\Services\Website;

use App\Enums\Role;
use App\Enums\SettingKey;
use App\Enums\StudentStatus;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\WebsiteDownload;
use App\Models\WebsiteEvent;
use App\Models\WebsiteGalleryItem;
use App\Models\WebsiteMenu;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use App\Services\Ppdb\PpdbService;
use App\Services\Settings\SettingsRepository;
use App\Support\Branding;
use App\Support\ThemeColor;
use App\Support\Website\PrayerTimes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use IntlDateFormatter;

/**
 * Data bersama untuk semua halaman situs publik: identitas, SEO, menu, dan strip "Hari ini".
 * Menu bawaan hanya memuat tujuan yang benar-benar berisi, sehingga tidak ada tautan mati.
 */
final class SiteContent
{
    /** @var array<string, mixed>|null */
    private ?array $identity = null;

    /** @var array<string, string> */
    private const ARABIC_NAMES = ['Subuh' => 'الصبح', 'Terbit' => 'الشروق', 'Zuhur' => 'الظهر', 'Asar' => 'العصر', 'Magrib' => 'المغرب', 'Isya' => 'العشاء'];

    /** @var Collection<int, PpdbWave>|null */
    private ?Collection $ppdbWaves = null;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly PpdbService $ppdb,
    ) {}

    /**
     * Data yang dipakai layout situs di setiap halaman.
     *
     * @return array{site: array<string, mixed>, seo: array<string, mixed>, menu: list<array<string, mixed>>, policies: list<array{label: string, url: string}>}
     */
    public function shared(): array
    {
        return [
            'site' => $this->identity(),
            'seo' => $this->seo(),
            'menu' => $this->withPpdbLink($this->menu()),
            'policies' => $this->policyLinks(),
        ];
    }

    /**
     * Gelombang PPDB yang sedang atau akan dibuka (ADR-039). Kuota tidak ikut ditampilkan di situs.
     *
     * @return Collection<int, PpdbWave>
     */
    public function ppdbWaves(): Collection
    {
        return $this->ppdbWaves ??= $this->ppdb->publicWaves();
    }

    /**
     * @return Collection<int, PpdbWave>
     */
    public function openPpdbWaves(): Collection
    {
        $today = $this->ppdb->today();

        return $this->ppdbWaves()->filter(fn (PpdbWave $w): bool => $w->publicStatus((int) $w->getAttribute('passed_count'), $today) === PpdbWave::STATUS_OPEN)->values();
    }

    /**
     * Kontak panitia PPDB per unit (MI, RA, TPQ) untuk situs (ADR-039 butir 6).
     *
     * @return array{
     *     name: string|null,
     *     phone: string|null,
     *     whatsapp_url: string|null,
     *     items: list<array{unit: string, label: string, name: string|null, phone: string|null, whatsapp_url: string}>
     * }
     */
    public function ppdbContact(): array
    {
        $legacyName = $this->text(SettingKey::PpdbContactName);
        $legacyPhone = $this->text(SettingKey::PpdbWhatsapp);

        $slots = [
            ['unit' => 'MI', 'label' => 'Panitia PPDB MI', 'name_key' => SettingKey::PpdbContactNameMi, 'phone_key' => SettingKey::PpdbWhatsappMi, 'fallback_legacy' => true],
            ['unit' => 'RA', 'label' => 'Panitia PPDB RA', 'name_key' => SettingKey::PpdbContactNameRa, 'phone_key' => SettingKey::PpdbWhatsappRa, 'fallback_legacy' => false],
            ['unit' => 'TPQ', 'label' => 'Panitia PPDB TPQ', 'name_key' => SettingKey::PpdbContactNameTpq, 'phone_key' => SettingKey::PpdbWhatsappTpq, 'fallback_legacy' => false],
        ];

        $items = [];
        foreach ($slots as $slot) {
            $name = $this->text($slot['name_key']);
            $phone = $this->text($slot['phone_key']);
            if ($slot['fallback_legacy'] && $name === null && $phone === null) {
                $name = $legacyName;
                $phone = $legacyPhone;
            }
            $url = $this->whatsappUrl($phone);
            if ($url !== null) {
                $items[] = [
                    'unit' => $slot['unit'],
                    'label' => $slot['label'],
                    'name' => $name,
                    'phone' => $phone,
                    'whatsapp_url' => $url,
                ];
            }
        }

        $first = $items[0] ?? null;

        return [
            'name' => $first['name'] ?? $legacyName,
            'phone' => $first['phone'] ?? $legacyPhone,
            'whatsapp_url' => $first['whatsapp_url'] ?? $this->whatsappUrl($legacyPhone),
            'items' => $items,
        ];
    }

    /**
     * Tautan PPDB di menu situs hanya selama ada gelombang yang terbuka, dan tidak dobel bila admin sudah menambahkannya.
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array<string, mixed>>
     */
    private function withPpdbLink(array $menu): array
    {
        $url = self::siteUrl('/ppdb');
        foreach ($menu as $item) {
            $children = is_array($item['children'] ?? null) ? $item['children'] : [];
            foreach ([$item, ...$children] as $link) {
                if (is_array($link) && is_string($link['url'] ?? null) && rtrim($link['url'], '/') === $url) {
                    return $menu;
                }
            }
        }
        if ($this->openPpdbWaves()->isEmpty()) {
            return $menu;
        }
        $menu[] = ['label' => 'PPDB', 'url' => $url, 'new_tab' => false, 'children' => []];

        return $menu;
    }

    /**
     * @return array{name: string, foundation: string, city: string|null, address: string|null, phone: string|null, email: string|null, logo_url: string|null, whatsapp: string|null, whatsapp_url: string|null, primary: string, units: list<string>}
     */
    public function identity(): array
    {
        if ($this->identity !== null) {
            /** @var array{name: string, foundation: string, city: string|null, address: string|null, phone: string|null, email: string|null, logo_url: string|null, whatsapp: string|null, whatsapp_url: string|null, primary: string, units: list<string>} */
            return $this->identity;
        }
        $base = $this->settings->identity();
        $siteTitle = $this->text(SettingKey::SiteTitle);
        $whatsapp = $this->text(SettingKey::SiteWhatsapp) ?? $base['phone'];

        return $this->identity = [
            'name' => $siteTitle ?? $base['foundation_name'],
            'foundation' => $base['foundation_name'],
            'city' => $base['city'],
            'address' => $base['address'],
            'phone' => $base['phone'],
            'email' => $base['email'],
            'logo_url' => Branding::assetUrl('logo', $base['logo_path']),
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $this->whatsappUrl($whatsapp),
            'primary' => $base['primary_color'] ?? ThemeColor::DEFAULT_HEX,
            'units' => array_values(Unit::query()->where('is_active', true)->orderBy('id')->pluck('name')->all()),
        ];
    }

    /**
     * @return array{description: string|null, keywords: string|null, google: string|null, bing: string|null, analytics: string|null}
     */
    public function seo(): array
    {
        $analytics = $this->text(SettingKey::SiteAnalyticsId);

        return [
            'description' => $this->text(SettingKey::SiteDescription),
            'keywords' => $this->text(SettingKey::SiteKeywords),
            'google' => $this->text(SettingKey::SiteGoogleVerification),
            'bing' => $this->text(SettingKey::SiteBingVerification),
            'analytics' => $analytics !== null && preg_match('/^G-[A-Z0-9]{4,20}$/', $analytics) ? $analytics : null,
        ];
    }

    /**
     * @return list<array{label: string, url: string, new_tab: bool, children: list<array{label: string, url: string, new_tab: bool}>}>
     */
    public function menu(): array
    {
        $items = WebsiteMenu::query()->whereNull('parent_id')->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')->orderBy('id')->get();

        if ($items->isNotEmpty()) {
            return array_values($items->map(fn (WebsiteMenu $m): array => [
                'label' => $m->label, 'url' => self::siteUrl($m->url), 'new_tab' => $m->open_new_tab,
                'children' => array_values($m->children->map(fn (WebsiteMenu $c): array => [
                    'label' => $c->label, 'url' => self::siteUrl($c->url), 'new_tab' => $c->open_new_tab,
                ])->all()),
            ])->all());
        }

        // Menu bawaan: hanya bagian yang sudah berisi.
        $pages = WebsitePage::query()->where('is_published', true)->pluck('slug')->all();
        $menu = [];
        foreach ([['profil-sekolah', 'Profil'], ['visi-misi', 'Visi & Misi']] as [$slug, $label]) {
            if (in_array($slug, $pages, true)) {
                $menu[] = ['label' => $label, 'url' => self::siteUrl('/'.$slug), 'new_tab' => false, 'children' => []];
            }
        }
        if (WebsitePost::query()->published()->exists()) {
            $menu[] = ['label' => 'Berita', 'url' => self::siteUrl('/berita'), 'new_tab' => false, 'children' => []];
        }
        if (WebsiteEvent::query()->where('is_published', true)->exists()) {
            $menu[] = ['label' => 'Agenda', 'url' => self::siteUrl('/agenda'), 'new_tab' => false, 'children' => []];
        }
        if (WebsiteGalleryItem::query()->exists()) {
            $menu[] = ['label' => 'Galeri', 'url' => self::siteUrl('/galeri'), 'new_tab' => false, 'children' => []];
        }
        if (WebsiteDownload::query()->where('is_published', true)->exists()) {
            $menu[] = ['label' => 'Unduhan', 'url' => self::siteUrl('/unduhan'), 'new_tab' => false, 'children' => []];
        }
        foreach (['hubungi-kami-peta-lokasi', 'hubungi-kami', 'kontak'] as $slug) {
            if (in_array($slug, $pages, true)) {
                $menu[] = ['label' => 'Kontak', 'url' => self::siteUrl('/'.$slug), 'new_tab' => false, 'children' => []];
                break;
            }
        }

        return $menu;
    }

    /**
     * Halaman kebijakan yang terbit, untuk kaki situs.
     *
     * @return list<array{label: string, url: string}>
     */
    public function policyLinks(): array
    {
        return array_values(WebsitePage::query()->where('is_published', true)
            ->whereIn('slug', ['kebijakan-privasi', 'kebijakan-pembayaran-pengembalian-dana', 'kebijakan-pembayaran', 'syarat-ketentuan'])
            ->orderBy('title')->get(['title', 'slug'])
            ->map(fn (WebsitePage $p): array => ['label' => $p->title, 'url' => self::siteUrl('/'.$p->slug)])->all());
    }

    /**
     * Angka nyata dari data sekolah untuk baris fakta di beranda. Nilai nol tidak ditampilkan.
     *
     * @return list<array{value: int, label: string}>
     */
    public function facts(): array
    {
        $facts = [
            ['value' => Student::query()->where('status', StudentStatus::Active->value)->count(), 'label' => 'siswa aktif'],
            ['value' => User::query()->where('is_active', true)->whereHas('roles', fn ($q) => $q->where('name', Role::Teacher->value))->count(), 'label' => 'guru'],
            ['value' => Unit::query()->where('is_active', true)->count(), 'label' => 'jenjang pendidikan'],
        ];

        return array_values(array_filter($facts, fn (array $f): bool => $f['value'] > 0));
    }

    /**
     * Strip "Hari ini": tanggal Masehi & Hijriah dan jadwal salat kota sekolah.
     *
     * @return array{date: string, hijri: string, city: string, times: list<array{name: string, arabic: string, time: string, iso: string}>, next: string|null}
     */
    public function today(?CarbonImmutable $now = null): array
    {
        $tz = (string) config('sekolah.website.timezone', 'Asia/Makassar');
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        $times = PrayerTimes::forDate($now, (float) config('sekolah.website.latitude'), (float) config('sekolah.website.longitude'), $tz);

        $list = [];
        $next = null;
        foreach ($times as $name => $at) {
            $list[] = ['name' => $name, 'arabic' => self::ARABIC_NAMES[$name] ?? '', 'time' => $at->format('H.i'), 'iso' => $at->toIso8601String()];
            if ($next === null && $name !== 'Terbit' && $at->greaterThan($now)) {
                $next = $name;
            }
        }

        $hijri = new IntlDateFormatter('id_ID@calendar=islamic-umalqura', IntlDateFormatter::NONE, IntlDateFormatter::NONE, $tz, IntlDateFormatter::TRADITIONAL, 'd MMMM y');

        return [
            'date' => $now->translatedFormat('l, j F Y'),
            'hijri' => trim((string) $hijri->format($now->toDateTime())).' H',
            'city' => $this->identity()['city'] ?? 'Kolaka',
            'times' => $list,
            'next' => $next ?? 'Subuh',
        ];
    }

    public static function siteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '//')) {
            return $url;
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $matches) === 1) {
            return in_array(strtolower($matches[1]), ['http', 'https', 'mailto', 'tel'], true)
                ? $url
                : '#';
        }

        $base = rtrim((string) (parse_url(url('/'), PHP_URL_PATH) ?? ''), '/');
        $path = str_starts_with($url, '/') ? $url : '/'.$url;

        if ($base !== '' && ($path === $base || str_starts_with($path, $base.'/') || str_starts_with($path, $base.'?') || str_starts_with($path, $base.'#'))) {
            return $path;
        }

        return $path === '/' ? ($base !== '' ? $base : '/') : $base.$path;
    }

    public static function imageUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        // Path relatif agar gambar tetap tampil di domain apa pun (APP_URL bisa berbeda dari alamat akses).
        return (string) (parse_url(Storage::disk('public')->url($path), PHP_URL_PATH) ?: '/storage/'.$path);
    }

    private function whatsappUrl(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';
        if (strlen($digits) < 9) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits;
    }

    private function text(SettingKey $key): ?string
    {
        $value = $this->settings->get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
