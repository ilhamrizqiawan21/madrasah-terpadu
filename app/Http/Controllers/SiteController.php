<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\WebsiteDownload;
use App\Models\WebsiteEvent;
use App\Models\WebsiteGalleryItem;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use App\Services\Website\AndroidAppRelease;
use App\Services\Website\SiteContent;
use App\Support\Website\Markdown;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Situs publik sekolah (dirender di server, tanpa login). Konten dikelola di Website Sekolah.
 */
class SiteController extends Controller
{
    public function __construct(
        private readonly SiteContent $site,
        private readonly AndroidAppRelease $androidApp,
    ) {}

    public function home(): View
    {
        $home = WebsitePage::query()->where('slug', WebsitePage::HOME_SLUG)->where('is_published', true)->first();
        $today = CarbonImmutable::now((string) config('sekolah.website.timezone'))->startOfDay();

        return view('site.home', [
            'blocks' => $home !== null ? $home->blocks : [],
            'today' => $this->site->today(),
            'facts' => $this->site->facts(),
            'posts' => WebsitePost::query()->published()->orderByDesc('published_at')->limit(4)->get(),
            'events' => WebsiteEvent::query()->where('is_published', true)
                ->where(fn (Builder $q) => $q->where('starts_on', '>=', $today)->orWhere('ends_on', '>=', $today))
                ->orderBy('starts_on')->limit(4)->get(),
            'photos' => WebsiteGalleryItem::query()->where('type', WebsiteGalleryItem::TYPE_PHOTO)->latest()->limit(5)->get(),
            'downloads' => WebsiteDownload::query()->where('is_published', true)->latest()->limit(4)->get(),
            'ppdbWaves' => $this->site->openPpdbWaves(),
            'androidApp' => $this->androidApp->current(),
            'meta' => ['title' => null, 'description' => $home?->meta_description],
        ] + $this->shared());
    }

    public function page(string $slug): View
    {
        $page = WebsitePage::query()->where('slug', $slug)->where('is_published', true)->first();
        abort_if($page === null || $slug === WebsitePage::HOME_SLUG, 404);

        return view('site.page', [
            'page' => $page,
            'meta' => ['title' => $page->title, 'description' => $page->meta_description, 'keywords' => $page->meta_keywords],
        ] + $this->shared());
    }

    public function posts(Request $request): View
    {
        $category = array_key_exists($request->string('kategori')->toString(), WebsitePost::CATEGORIES) ? $request->string('kategori')->toString() : null;

        return view('site.posts', [
            'posts' => WebsitePost::query()->published()
                ->when($category !== null, fn (Builder $q) => $q->where('category', $category))
                ->orderByDesc('published_at')->paginate(9)->withQueryString(),
            'category' => $category,
            'meta' => ['title' => 'Berita & pengumuman', 'description' => null],
        ] + $this->shared());
    }

    public function post(string $slug): View
    {
        $post = WebsitePost::query()->published()->where('slug', $slug)->firstOrFail();
        $post->increment('views');

        return view('site.post', [
            'post' => $post,
            'body' => Markdown::toHtml($post->body),
            'more' => WebsitePost::query()->published()->whereKeyNot($post->id)->orderByDesc('published_at')->limit(3)->get(),
            'meta' => [
                'title' => $post->title,
                'description' => $post->meta_description ?? Markdown::excerpt($post->body),
                'keywords' => $post->meta_keywords,
                'image' => SiteContent::imageUrl($post->cover_path),
                'type' => 'article',
            ],
        ] + $this->shared());
    }

    public function events(Request $request): View
    {
        $past = $request->boolean('lalu');
        $today = CarbonImmutable::now((string) config('sekolah.website.timezone'))->startOfDay();
        $events = WebsiteEvent::query()->where('is_published', true)
            ->when(! $past, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('starts_on', '>=', $today)->orWhere('ends_on', '>=', $today))->orderBy('starts_on'))
            ->when($past, fn (Builder $q) => $q->where('starts_on', '<', $today)->where(fn (Builder $w) => $w->whereNull('ends_on')->orWhere('ends_on', '<', $today))->orderByDesc('starts_on'))
            ->limit(60)->get();

        return view('site.events', [
            'groups' => $events->groupBy(fn (WebsiteEvent $e): string => $e->starts_on->translatedFormat('F Y')),
            'past' => $past,
            'meta' => ['title' => 'Agenda kegiatan', 'description' => null],
        ] + $this->shared());
    }

    public function gallery(): View
    {
        return view('site.gallery', [
            'items' => WebsiteGalleryItem::query()->latest()->paginate(24),
            'meta' => ['title' => 'Galeri kegiatan', 'description' => null],
        ] + $this->shared());
    }

    public function downloads(): View
    {
        return view('site.downloads', [
            'groups' => WebsiteDownload::query()->where('is_published', true)->orderBy('category')->latest()->get()
                ->groupBy('category'),
            'meta' => ['title' => 'Unduhan', 'description' => null],
        ] + $this->shared());
    }

    public function download(WebsiteDownload $download): StreamedResponse
    {
        abort_unless($download->is_published && Storage::disk('public')->exists($download->file_path), 404);
        $download->increment('download_count');

        return Storage::disk('public')->download($download->file_path, $download->file_name);
    }

    public function sitemap(): Response
    {
        $urls = [url('/')];
        foreach (WebsitePage::query()->where('is_published', true)->where('slug', '!=', WebsitePage::HOME_SLUG)->pluck('slug') as $slug) {
            $urls[] = url('/'.$slug);
        }
        foreach (['/berita', '/agenda', '/galeri', '/unduhan', '/ppdb'] as $path) {
            $urls[] = url($path);
        }
        if ($this->androidApp->current() !== null) {
            $urls[] = url('/aplikasi');
        }
        foreach (WebsitePost::query()->published()->pluck('slug') as $slug) {
            $urls[] = url('/berita/'.$slug);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn (string $u): string => '<url><loc>'.e($u).'</loc></url>', $urls)).'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * @return array{site: array<string, mixed>, seo: array<string, mixed>, menu: list<array<string, mixed>>, policies: list<array{label: string, url: string}>}
     */
    private function shared(): array
    {
        return $this->site->shared();
    }
}
