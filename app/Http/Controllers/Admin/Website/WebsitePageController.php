<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Models\WebsitePage;
use App\Services\Website\SiteContent;
use App\Support\Website\Blocks;
use App\Support\Website\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Website Sekolah > Halaman: halaman tersusun dari blok dengan pratinjau desktop/tablet/ponsel.
 * Slug `beranda` mengisi bagian atas halaman depan situs.
 */
class WebsitePageController extends WebsiteAdminController
{
    public function index(): Response
    {
        $pages = WebsitePage::query()->with('unit:id,name')->orderByRaw('slug = ? desc', [WebsitePage::HOME_SLUG])->orderBy('title')->get();

        return Inertia::render('admin/website/pages', [
            'rows' => array_values($pages->map(fn (WebsitePage $p): array => [
                'id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'unit_name' => $p->unit->name ?? 'Yayasan',
                'blocks_count' => count($p->blocks), 'meta_description' => $p->meta_description, 'is_published' => $p->is_published,
                'is_home' => $p->slug === WebsitePage::HOME_SLUG, 'url' => $p->slug === WebsitePage::HOME_SLUG ? '/' : '/'.$p->slug,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ])->all()),
            'hasHome' => $pages->contains('slug', WebsitePage::HOME_SLUG),
        ]);
    }

    public function create(Request $request): Response
    {
        $home = $request->boolean('beranda') && ! WebsitePage::query()->where('slug', WebsitePage::HOME_SLUG)->exists();

        return $this->editor(null, $home);
    }

    public function edit(WebsitePage $page): Response
    {
        return $this->editor($page, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $page = $this->manager->savePage(new WebsitePage, $this->data($request, null), $this->actor($request));
        $this->done('Halaman disimpan.');

        return redirect()->route('admin.website.pages.edit', $page);
    }

    public function update(Request $request, WebsitePage $page): RedirectResponse
    {
        $this->manager->savePage($page, $this->data($request, $page), $this->actor($request));

        return $this->done($page->is_published ? 'Halaman disimpan dan tampil di situs.' : 'Halaman disimpan sebagai draf.');
    }

    public function destroy(Request $request, WebsitePage $page): RedirectResponse
    {
        $this->manager->deletePage($page, $this->actor($request));
        $this->done('Halaman dihapus.');

        return redirect()->route('admin.website.pages.index');
    }

    /** Unggah foto untuk isian gambar blok; mengembalikan path yang disimpan di blok. */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']], [], ['image' => 'foto']);
        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile, 422);
        $path = ImageStore::store($file, 'website/halaman');

        return response()->json(['path' => $path, 'url' => SiteContent::imageUrl($path)]);
    }

    /** Pratinjau: blok dari editor dirender dengan templat situs asli (tidak disimpan). */
    public function preview(Request $request, SiteContent $site): HttpResponse
    {
        $request->validate(['blocks' => ['present', 'array', 'max:60'], 'title' => ['nullable', 'string', 'max:150'], 'home' => ['nullable', 'boolean']]);
        $page = new WebsitePage(['title' => (string) $request->input('title', 'Pratinjau'), 'slug' => 'pratinjau', 'blocks' => Blocks::sanitize((array) $request->input('blocks'))]);

        $shared = ['site' => $site->identity(), 'seo' => $site->seo(), 'menu' => $site->menu(), 'policies' => $site->policyLinks(),
            'meta' => ['title' => $page->title, 'description' => null]];

        $html = $request->boolean('home')
            ? view('site.home', $shared + ['blocks' => $page->blocks, 'today' => $site->today(), 'facts' => $site->facts(), 'posts' => collect(), 'events' => collect(), 'photos' => collect(), 'downloads' => collect(), 'ppdbWaves' => $site->openPpdbWaves()])->render()
            : view('site.page', $shared + ['page' => $page])->render();

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }

    private function editor(?WebsitePage $page, bool $home): Response
    {
        $types = [];
        foreach (Blocks::TYPES as $type => $def) {
            $fields = [];
            foreach ($def['fields'] as $key => [$label, $kind]) {
                $fields[] = str_starts_with($kind, 'select:')
                    ? ['key' => $key, 'label' => $label, 'kind' => 'select', 'options' => explode('|', substr($kind, 7))]
                    : ['key' => $key, 'label' => $label, 'kind' => $kind, 'options' => []];
            }
            $types[] = ['type' => $type, 'label' => $def['label'], 'hint' => $def['hint'], 'fields' => $fields];
        }

        return Inertia::render('admin/website/page-editor', [
            'page' => $page === null ? [
                'id' => null, 'title' => $home ? 'Beranda' : '', 'slug' => $home ? WebsitePage::HOME_SLUG : '', 'unit_id' => null,
                'blocks' => [], 'meta_description' => '', 'meta_keywords' => '', 'is_published' => false,
            ] : [
                'id' => $page->id, 'title' => $page->title, 'slug' => $page->slug, 'unit_id' => $page->unit_id, 'blocks' => $page->blocks,
                'meta_description' => $page->meta_description ?? '', 'meta_keywords' => $page->meta_keywords ?? '', 'is_published' => $page->is_published,
            ],
            'blockTypes' => $types,
            'imageBase' => SiteContent::imageUrl('x') !== null ? substr((string) SiteContent::imageUrl('x'), 0, -1) : '/storage/',
            'unitOptions' => $this->unitOptions(),
        ]);
    }

    /**
     * @return array{unit_id: int|null, title: string, slug: string, blocks: array<mixed>, meta_description: string|null, meta_keywords: string|null, is_published: bool}
     */
    private function data(Request $request, ?WebsitePage $page): array
    {
        $this->nullZero($request, 'unit_id');
        $data = $request->validate([
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(WebsitePage::RESERVED_SLUGS),
                Rule::unique('website_pages', 'slug')->ignore($page?->id)],
            'blocks' => ['present', 'array', 'max:60'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'is_published' => ['required', 'boolean'],
        ], ['slug.regex' => 'Alamat halaman hanya huruf kecil, angka, dan tanda hubung (mis. profil-sekolah).', 'slug.not_in' => 'Alamat ini dipakai situs. Pilih alamat lain.'],
            ['unit_id' => 'unit', 'title' => 'judul halaman', 'slug' => 'alamat halaman', 'blocks' => 'blok', 'meta_description' => 'deskripsi singkat', 'meta_keywords' => 'kata kunci']);

        return [
            'unit_id' => isset($data['unit_id']) && $data['unit_id'] !== '' ? (int) $data['unit_id'] : null,
            'title' => trim((string) $data['title']), 'slug' => (string) $data['slug'], 'blocks' => (array) $data['blocks'],
            'meta_description' => ($data['meta_description'] ?? '') !== '' ? trim((string) $data['meta_description']) : null,
            'meta_keywords' => ($data['meta_keywords'] ?? '') !== '' ? trim((string) $data['meta_keywords']) : null,
            'is_published' => (bool) $data['is_published'],
        ];
    }
}
