<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Models\WebsitePost;
use App\Services\Website\SiteContent;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Website Sekolah > Berita & Artikel: berita, prestasi, pengumuman (draf, terjadwal, terbit). */
class WebsitePostController extends WebsiteAdminController
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $category = array_key_exists($request->string('category')->toString(), WebsitePost::CATEGORIES) ? $request->string('category')->toString() : null;

        $paginator = WebsitePost::query()->with('author:id,name')
            ->when($search !== '', fn (Builder $q) => $q->whereLike('title', "%{$search}%"))
            ->when($category !== null, fn (Builder $q) => $q->where('category', $category))
            ->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return Inertia::render('admin/website/posts', [
            'rows' => $this->rows($paginator, fn (WebsitePost $p): array => [
                'id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'category' => $p->category,
                'category_label' => WebsitePost::CATEGORIES[$p->category] ?? $p->category, 'body' => $p->body,
                'cover_url' => SiteContent::imageUrl($p->cover_path), 'meta_description' => $p->meta_description, 'meta_keywords' => $p->meta_keywords,
                'author' => $p->author->name, 'views' => $p->views,
                'published_at' => $p->published_at?->timezone(AppTimezone::name())->format('Y-m-d'),
                'status' => $p->published_at === null ? 'draft' : ($p->published_at->isFuture() ? 'scheduled' : 'published'),
            ]),
            'filters' => ['search' => $search, 'category' => $category],
            'categoryOptions' => $this->options(WebsitePost::CATEGORIES),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $cover, $remove] = $this->data($request);
        $this->manager->savePost(new WebsitePost, $data, $cover, $remove, $this->actor($request));

        return $this->done($data['published_at'] === null ? 'Draf disimpan.' : 'Berita disimpan.');
    }

    public function update(Request $request, WebsitePost $post): RedirectResponse
    {
        [$data, $cover, $remove] = $this->data($request);
        $this->manager->savePost($post, $data, $cover, $remove, $this->actor($request));

        return $this->done('Berita diperbarui.');
    }

    public function destroy(Request $request, WebsitePost $post): RedirectResponse
    {
        $this->manager->delete($post, 'website_post', $this->actor($request), $post->cover_path);

        return $this->done('Berita dihapus.');
    }

    /**
     * @return array{0: array{title: string, category: string, body: string, meta_description: string|null, meta_keywords: string|null, published_at: string|null}, 1: UploadedFile|null, 2: bool}
     */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(array_keys(WebsitePost::CATEGORIES))],
            'body' => ['required', 'string', 'max:30000'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'remove_cover' => ['nullable', 'in:0,1'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'meta_keywords' => ['nullable', 'string', 'max:255'],
            'publish' => ['required', Rule::in(['draft', 'now', 'date'])],
            'published_on' => ['nullable', 'required_if:publish,date', 'date_format:Y-m-d'],
        ], [], ['title' => 'judul', 'category' => 'kategori', 'body' => 'isi berita', 'cover' => 'foto sampul', 'meta_description' => 'deskripsi singkat',
            'meta_keywords' => 'kata kunci', 'publish' => 'status terbit', 'published_on' => 'tanggal terbit']);

        $tz = AppTimezone::name();
        $publishedAt = match ($data['publish']) {
            'now' => CarbonImmutable::now($tz)->toDateTimeString(),
            'date' => CarbonImmutable::parse((string) $data['published_on'], $tz)->setTime(7, 0)->toDateTimeString(),
            default => null,
        };

        return [[
            'title' => trim((string) $data['title']), 'category' => (string) $data['category'], 'body' => (string) $data['body'],
            'meta_description' => ($data['meta_description'] ?? '') !== '' ? trim((string) $data['meta_description']) : null,
            'meta_keywords' => ($data['meta_keywords'] ?? '') !== '' ? trim((string) $data['meta_keywords']) : null,
            'published_at' => $publishedAt,
        ], $request->file('cover'), (string) ($data['remove_cover'] ?? '0') === '1'];
    }
}
