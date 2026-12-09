<?php

declare(strict_types=1);

use App\Models\WebsitePage;

beforeEach(function (): void {
    $this->apkDir = sys_get_temp_dir().'/apk-test-'.uniqid();
    mkdir($this->apkDir);
    $this->apk = $this->apkDir.'/MadrasahTerpadu.apk';
    config(['sekolah.android_app.path' => $this->apk, 'sekolah.android_app.version' => '1.0.0']);
});

afterEach(function (): void {
    @unlink($this->apk);
    @rmdir($this->apkDir);
});

test('tanpa berkas APK: halaman dan unduhan 404, beranda tidak menampilkan tautan', function (): void {
    $this->get('/aplikasi')->assertNotFound();
    $this->get('/aplikasi/unduh')->assertNotFound();
    $this->get('/')->assertOk()->assertDontSee('Aplikasi Android');
    $this->get('/sitemap.xml')->assertDontSee('/aplikasi');
});

test('berkas APK kosong dianggap tidak ada', function (): void {
    file_put_contents($this->apk, '');

    $this->get('/aplikasi/unduh')->assertNotFound();
});

test('APK tersedia: beranda menautkan, halaman menampilkan sidik jari, unduhan bertipe APK', function (): void {
    file_put_contents($this->apk, 'PK-isi-apk-uji');
    $sha = hash('sha256', 'PK-isi-apk-uji');

    $this->get('/')->assertOk()->assertSee('Aplikasi Android')->assertSee(route('site.app.download'), false);
    $this->get('/sitemap.xml')->assertSee(url('/aplikasi'));

    $this->get('/aplikasi')->assertOk()
        ->assertSee('Unduh APK v1.0.0')
        ->assertSee($sha)
        ->assertSee('com.dikolaka.madrasah')
        ->assertSee('E0:1D:19:22:87:E2:C6:F3'); // dari public/.well-known/assetlinks.json

    $response = $this->get('/aplikasi/unduh')->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/vnd.android.package-archive')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->headers->get('Content-Disposition'))->toContain('MadrasahTerpadu-1.0.0.apk');
});

test('nama berkas unduhan tidak bisa disisipi lewat versi', function (): void {
    file_put_contents($this->apk, 'PK');
    config(['sekolah.android_app.version' => '1.0.0/../"x']);

    $response = $this->get('/aplikasi/unduh')->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('MadrasahTerpadu-1.0.0..x.apk');
});

test('unduhan dibatasi 10 kali per menit per IP', function (): void {
    file_put_contents($this->apk, 'PK');

    for ($i = 0; $i < 10; $i++) {
        $this->get('/aplikasi/unduh')->assertOk();
    }
    $this->get('/aplikasi/unduh')->assertTooManyRequests();
});

test('slug aplikasi dicadangkan dari halaman bebas', function (): void {
    expect(WebsitePage::RESERVED_SLUGS)->toContain('aplikasi');
});
