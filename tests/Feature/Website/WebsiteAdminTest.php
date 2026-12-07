<?php

declare(strict_types=1);

use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Models\WebsiteDownload;
use App\Models\WebsiteGalleryItem;
use App\Models\WebsiteMenu;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    Storage::fake('public');
});

test('hanya pemegang website.manage yang bisa membuka pengelolaan situs', function (): void {
    $teacher = User::factory()->create();
    $teacher->assignRole(RoleEnum::Teacher->value);

    $this->actingAs($teacher)->get(route('admin.website.pages.index'))->assertForbidden();
    foreach (['menus.index', 'pages.index', 'events.index', 'posts.index', 'gallery.index', 'downloads.index', 'seo.edit'] as $name) {
        $this->actingAs($this->admin)->get(route("admin.website.{$name}"))->assertOk();
    }
});

test('menu: sub-menu hanya satu tingkat dan tautan javascript ditolak; menu kustom menggantikan menu bawaan', function (): void {
    $base = ['label' => 'Profil', 'url' => '/profil-sekolah', 'sort_order' => 1, 'open_new_tab' => '0', 'is_active' => '1', 'parent_id' => '0'];
    $this->actingAs($this->admin)->post(route('admin.website.menus.store'), $base)->assertSessionHasNoErrors();
    $parent = WebsiteMenu::query()->sole();
    $this->actingAs($this->admin)->post(route('admin.website.menus.store'), [...$base, 'label' => 'Sejarah', 'parent_id' => $parent->id])->assertSessionHasNoErrors();
    $child = WebsiteMenu::query()->where('label', 'Sejarah')->sole();
    $this->actingAs($this->admin)->post(route('admin.website.menus.store'), [...$base, 'label' => 'Cucu', 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
    $this->actingAs($this->admin)->post(route('admin.website.menus.store'), [...$base, 'label' => 'Jahat', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');

    $this->get('/')->assertSee('Sejarah')->assertDontSee('href="/berita"', false);
});

test('halaman: blok dibersihkan, slug cadangan & ganda ditolak, foto blok tersimpan sebagai webp, pratinjau tidak menyimpan', function (): void {
    $payload = ['title' => 'Profil', 'slug' => 'profil-sekolah', 'unit_id' => '0', 'is_published' => true, 'meta_description' => '', 'meta_keywords' => '',
        'blocks' => [['type' => 'button', 'text' => 'Daftar', 'url' => 'javascript:alert(1)'], ['type' => 'evil'], ['type' => 'heading', 'text' => 'Sejarah', 'level' => 'h2']]];
    $this->actingAs($this->admin)->post(route('admin.website.pages.store'), $payload)->assertSessionHasNoErrors();
    $page = WebsitePage::query()->sole();
    expect($page->blocks)->toHaveCount(2)->and($page->blocks[0]['url'])->toBe('');

    $this->actingAs($this->admin)->post(route('admin.website.pages.store'), [...$payload, 'slug' => 'berita'])->assertSessionHasErrors('slug');
    $this->actingAs($this->admin)->post(route('admin.website.pages.store'), $payload)->assertSessionHasErrors('slug');

    $path = $this->actingAs($this->admin)->post(route('admin.website.pages.image'), ['image' => UploadedFile::fake()->image('foto.jpg', 2400, 1600)])
        ->assertOk()->json('path');
    expect($path)->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
    expect(getimagesizefromstring(Storage::disk('public')->get($path))[0])->toBe(1920);

    $this->actingAs($this->admin)->post(route('admin.website.pages.preview'), ['title' => 'Coba', 'blocks' => [['type' => 'heading', 'text' => 'Pratinjau saja', 'level' => 'h2']]])
        ->assertOk()->assertSee('Pratinjau saja');
    expect(WebsitePage::query()->count())->toBe(1);
});

test('pratinjau beranda memakai templat beranda tanpa galat', function (): void {
    $this->actingAs($this->admin)->post(route('admin.website.pages.preview'), ['title' => 'Beranda', 'home' => true, 'blocks' => [['type' => 'heading', 'text' => 'Pratinjau beranda', 'level' => 'h2']]])
        ->assertOk()->assertSee('Pratinjau beranda');
    expect(WebsitePage::query()->count())->toBe(0);
});

test('berita: sampul jadi webp, draf tidak tampil, terbit sekarang tampil; galeri YouTube; unduhan; SEO masuk ke head situs', function (): void {
    $this->actingAs($this->admin)->post(route('admin.website.posts.store'), [
        'title' => 'Pembagian Rapor', 'category' => 'announcement', 'body' => 'Isi pengumuman.', 'publish' => 'draft',
        'cover' => UploadedFile::fake()->image('sampul.png', 800, 600),
    ])->assertSessionHasNoErrors();
    $post = WebsitePost::query()->sole();
    expect($post->published_at)->toBeNull()->and($post->cover_path)->toEndWith('.webp');
    $this->get('/berita/'.$post->slug)->assertNotFound();

    $this->actingAs($this->admin)->post(route('admin.website.posts.update', $post), ['title' => 'Pembagian Rapor', 'category' => 'announcement', 'body' => 'Isi.', 'publish' => 'now'])
        ->assertSessionHasNoErrors();
    $this->get('/berita/'.$post->slug)->assertOk();

    $this->actingAs($this->admin)->post(route('admin.website.gallery.store'), ['title' => 'Video', 'type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ?si=x', 'unit_id' => '0'])
        ->assertSessionHasNoErrors();
    expect(WebsiteGalleryItem::query()->sole()->video_id)->toBe('dQw4w9WgXcQ');
    $this->actingAs($this->admin)->post(route('admin.website.gallery.store'), ['title' => 'Salah', 'type' => 'video', 'video_url' => 'https://vimeo.com/1'])->assertSessionHasErrors('video_url');

    $this->actingAs($this->admin)->post(route('admin.website.downloads.store'), [
        'title' => 'Brosur', 'category' => 'admission', 'is_published' => '1', 'unit_id' => '0', 'file' => UploadedFile::fake()->create('brosur.pdf', 120, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    Storage::disk('public')->assertExists(WebsiteDownload::query()->sole()->file_path);
    $this->actingAs($this->admin)->post(route('admin.website.downloads.store'), [
        'title' => 'Skrip', 'category' => 'admission', 'is_published' => '1', 'file' => UploadedFile::fake()->create('x.php', 1, 'text/x-php'),
    ])->assertSessionHasErrors('file');

    $this->actingAs($this->admin)->put(route('admin.website.seo.update'), [
        'site_title' => 'Madrasah Darul Istiqamah', 'meta_description' => 'RA, MI, dan TPQ di Kolaka.', 'ga4_id' => 'G-ABC1234XYZ', 'google_verification' => 'abc_123',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put(route('admin.website.seo.update'), ['ga4_id' => 'UA-1'])->assertSessionHasErrors('ga4_id');

    $this->get('/')->assertSee('<title>Madrasah Darul Istiqamah', false)->assertSee('RA, MI, dan TPQ di Kolaka.', false)
        ->assertSee('G-ABC1234XYZ', false)->assertSee('google-site-verification" content="abc_123"', false);

    $this->actingAs($this->admin)->get(route('admin.website.posts.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/website/posts')->where('rows.data.0.status', 'published'));
});
