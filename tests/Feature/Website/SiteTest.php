<?php

declare(strict_types=1);

use App\Enums\SettingKey;
use App\Models\Unit;
use App\Models\User;
use App\Models\WebsiteDownload;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use App\Services\Settings\SettingsRepository;
use App\Services\Website\SiteContent;
use App\Support\Website\Blocks;
use App\Support\Website\PrayerTimes;
use Carbon\CarbonImmutable;
use Database\Seeders\WebsiteLegacyPagesSeeder;
use Illuminate\Support\Facades\Storage;

test('halaman terbit tampil lewat slug, draf dan slug tak dikenal 404, rute bawaan tidak tertimpa', function (): void {
    WebsitePage::query()->create(['title' => 'Profil Sekolah', 'slug' => 'profil-sekolah', 'is_published' => true, 'blocks' => [
        ['type' => 'heading', 'text' => 'Sejarah singkat', 'level' => 'h2'],
        ['type' => 'paragraph', 'text' => "Berawal dari **pengajian** sore.\n\n<script>alert(1)</script>"],
    ]]);
    WebsitePage::query()->create(['title' => 'Draf', 'slug' => 'draf', 'is_published' => false, 'blocks' => []]);

    $this->get('/profil-sekolah')->assertOk()->assertSee('Sejarah singkat')->assertSee('<strong>pengajian</strong>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
    $this->get('/draf')->assertNotFound();
    $this->get('/tidak-ada')->assertNotFound();
    $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('auth/login'));
});

test('berita hanya tampil setelah terbit; menu bawaan hanya berisi bagian yang ada; sitemap', function (): void {
    $author = User::factory()->create();
    WebsitePost::query()->create(['title' => 'Juara MHQ', 'slug' => 'juara-mhq', 'category' => 'achievement', 'body' => 'Isi', 'author_id' => $author->id, 'published_at' => now()->subDay()]);
    WebsitePost::query()->create(['title' => 'Terjadwal', 'slug' => 'terjadwal', 'category' => 'news', 'body' => 'Isi', 'author_id' => $author->id, 'published_at' => now()->addDay()]);

    $this->get('/berita')->assertOk()->assertSee('Juara MHQ')->assertDontSee('Terjadwal');
    $this->get('/berita/juara-mhq')->assertOk();
    $this->get('/berita/terjadwal')->assertNotFound();
    expect(WebsitePost::query()->where('slug', 'juara-mhq')->value('views'))->toBe(1);

    $this->get('/')->assertSee('href="/berita"', false)->assertDontSee('href="/galeri"', false);
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/berita/juara-mhq'), false)->assertDontSee('terjadwal');
});

test('unduhan publik menghitung unduhan; berkas yang disembunyikan 404', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('website/unduhan/kalender.pdf', 'pdf');
    $file = WebsiteDownload::query()->create(['title' => 'Kalender', 'category' => 'calendar', 'file_path' => 'website/unduhan/kalender.pdf', 'file_name' => 'kalender.pdf', 'file_size' => 3, 'is_published' => true]);
    $hidden = WebsiteDownload::query()->create(['title' => 'Rahasia', 'category' => 'student', 'file_path' => 'website/unduhan/kalender.pdf', 'file_name' => 'x.pdf', 'file_size' => 3, 'is_published' => false]);

    $this->get(route('site.download', $file))->assertOk()->assertDownload('kalender.pdf');
    $this->get(route('site.download', $hidden))->assertNotFound();
    expect($file->fresh()->download_count)->toBe(1);
});

test('blok dibersihkan: jenis tak dikenal dibuang, tautan javascript dan sematan peta asing dikosongkan', function (): void {
    $blocks = Blocks::sanitize([
        ['type' => 'script', 'text' => 'x'],
        ['type' => 'button', 'text' => 'Klik', 'url' => 'javascript:alert(1)'],
        ['type' => 'contact', 'address' => 'Kolaka', 'map_url' => 'https://evil.example/embed'],
        ['type' => 'image', 'image' => '../../.env', 'caption' => 'x'],
        ['type' => 'heading', 'text' => 'Judul', 'level' => 'h1'],
    ]);

    expect($blocks)->toHaveCount(4)
        ->and($blocks[0]['url'])->toBe('')
        ->and($blocks[1]['map_url'])->toBe('')
        ->and($blocks[2]['image'])->toBe('')
        ->and($blocks[3]['level'])->toBe('h2');
});

test('jadwal salat mendekati jadwal Kemenag (Jakarta, 29 November 2026, toleransi 4 menit)', function (): void {
    $times = PrayerTimes::forDate(CarbonImmutable::parse('2026-11-29', 'Asia/Jakarta'), -6.2, 106.8167, 'Asia/Jakarta');
    $expected = ['Subuh' => '04:02', 'Zuhur' => '11:44', 'Asar' => '15:09', 'Magrib' => '17:57', 'Isya' => '19:11'];

    foreach ($expected as $name => $time) {
        $diff = abs($times[$name]->diffInMinutes(CarbonImmutable::parse("2026-11-29 {$time}", 'Asia/Jakarta')));
        expect($diff)->toBeLessThanOrEqual(4, $name);
    }
});

test('isi halaman dari aplikasi lama: 5 halaman dengan slug lama, tidak menimpa suntingan admin, kontak dari Identitas', function (): void {
    $this->seed(WebsiteLegacyPagesSeeder::class);
    expect(WebsitePage::query()->pluck('slug')->sort()->values()->all())->toBe([
        'hubungi-kami-peta-lokasi', 'kebijakan-pembayaran-pengembalian-dana', 'kebijakan-privasi', 'profil-sekolah', 'syarat-ketentuan',
    ]);

    WebsitePage::query()->where('slug', 'profil-sekolah')->update(['title' => 'Profil versi admin']);
    $this->seed(WebsiteLegacyPagesSeeder::class);
    expect(WebsitePage::query()->where('slug', 'profil-sekolah')->value('title'))->toBe('Profil versi admin');

    app(SettingsRepository::class)->setMany([SettingKey::Phone->value => '0812 0000 1111'], User::factory()->create());
    $this->get('/hubungi-kami-peta-lokasi')->assertOk()->assertSee('0812 0000 1111')->assertSee('https://maps.app.goo.gl/ZTcKpCsQLioy3FnV9', false);
    $this->get('/')->assertSee('href="/hubungi-kami-peta-lokasi"', false)->assertSee('Kebijakan Privasi', false);
});

test('blok Jenjang dan Jadwal harian tampil; kartu tanpa nama disembunyikan; baris fakta hanya angka nyata', function (): void {
    WebsitePage::query()->create(['title' => 'Beranda', 'slug' => 'beranda', 'is_published' => true, 'blocks' => [
        ['type' => 'hero', 'title' => 'Belajar Al-Qur\'an sejak dini', 'subtitle' => 'RA, MI, dan TPQ.'],
        ['type' => 'programs', 'title' => 'Tiga jenjang', 'item1_name' => 'Raudhatul Athfal', 'item1_meta' => 'Usia 4 sampai 6 tahun', 'item2_name' => '', 'item3_name' => 'TPQ'],
        ['type' => 'schedule', 'title' => 'Sehari di madrasah', 'items' => "07.00 | Apel pagi\n11.45 | Salat Zuhur berjamaah"],
    ]]);

    $response = $this->get('/')->assertOk()
        ->assertSee('Belajar Al-Qur&#039;an sejak dini', false)
        ->assertSee('Raudhatul Athfal')->assertSee('Usia 4 sampai 6 tahun')->assertSee('TPQ')
        ->assertSee('Salat Zuhur berjamaah')->assertSee('11.45')
        ->assertSee('Waktu', false);
    expect(substr_count($response->getContent(), 'arch-tall relative aspect-[3/4]'))->toBe(2);

    // Tanpa siswa/guru/unit aktif, baris fakta tidak muncul sama sekali.
    $response->assertDontSee('Sekolah dalam angka');
    Unit::factory()->create(['is_active' => true]);
    $this->get('/')->assertSee('Sekolah dalam angka')->assertSee('jenjang pendidikan');
});

test('tautan menu dan blok landing page mengikuti awalan subdirektori APP_URL', function (): void {
    url()->forceRootUrl('https://example.test/madrasah-terpadu');
    try {
        WebsitePage::query()->create(['title' => 'Profil Sekolah', 'slug' => 'profil-sekolah', 'is_published' => true, 'blocks' => []]);
        WebsitePage::query()->create(['title' => 'Kebijakan Privasi', 'slug' => 'kebijakan-privasi', 'is_published' => true, 'blocks' => []]);

        expect(SiteContent::siteUrl('/'))->toBe('/madrasah-terpadu')
            ->and(SiteContent::siteUrl('/berita'))->toBe('/madrasah-terpadu/berita')
            ->and(SiteContent::siteUrl('/madrasah-terpadu/agenda'))->toBe('/madrasah-terpadu/agenda')
            ->and(SiteContent::siteUrl('https://wa.me/62812'))->toBe('https://wa.me/62812')
            ->and(SiteContent::siteUrl('#isi'))->toBe('#isi');

        $site = app(SiteContent::class);
        expect($site->menu()[0]['url'])->toBe('/madrasah-terpadu/profil-sekolah')
            ->and($site->policyLinks()[0]['url'])->toBe('/madrasah-terpadu/kebijakan-privasi');
    } finally {
        url()->forceRootUrl(null);
    }
});
