<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Models\WebsiteGalleryItem;
use App\Services\Website\SiteContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Website Sekolah > Galeri: foto dokumentasi (diunggah) atau video YouTube (tautan). */
class WebsiteGalleryController extends WebsiteAdminController
{
    public function index(Request $request): Response
    {
        $unit = $request->integer('unit') ?: null;
        $paginator = WebsiteGalleryItem::query()->with('unit:id,name')
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit))
            ->latest()->paginate(24)->withQueryString();

        return Inertia::render('admin/website/gallery', [
            'rows' => $this->rows($paginator, fn (WebsiteGalleryItem $g): array => [
                'id' => $g->id, 'unit_id' => $g->unit_id, 'unit_name' => $g->unit->name ?? 'Yayasan', 'title' => $g->title, 'type' => $g->type,
                'image_url' => SiteContent::imageUrl($g->image_path), 'video_id' => $g->video_id,
            ]),
            'filters' => ['unit' => $unit],
            'unitOptions' => $this->unitOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->manager->saveGalleryItem(new WebsiteGalleryItem, $this->data($request), $request->file('photo'), $this->actor($request));

        return $this->done('Dokumentasi ditambahkan ke galeri.');
    }

    public function update(Request $request, WebsiteGalleryItem $item): RedirectResponse
    {
        $this->manager->saveGalleryItem($item, $this->data($request), $request->file('photo'), $this->actor($request));

        return $this->done('Dokumentasi diperbarui.');
    }

    public function destroy(Request $request, WebsiteGalleryItem $item): RedirectResponse
    {
        $this->manager->delete($item, 'website_gallery', $this->actor($request), $item->image_path);

        return $this->done('Dokumentasi dihapus.');
    }

    /**
     * @return array{unit_id: int|null, title: string, type: string, video_id: string|null}
     */
    private function data(Request $request): array
    {
        $this->nullZero($request, 'unit_id');
        $data = $request->validate([
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in([WebsiteGalleryItem::TYPE_PHOTO, WebsiteGalleryItem::TYPE_VIDEO])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'video_url' => ['nullable', 'required_if:type,video', 'string', 'max:255'],
        ], [], ['unit_id' => 'unit', 'title' => 'judul kegiatan', 'type' => 'jenis', 'photo' => 'foto', 'video_url' => 'tautan YouTube']);

        $videoId = null;
        if ($data['type'] === WebsiteGalleryItem::TYPE_VIDEO) {
            $videoId = self::youtubeId((string) $data['video_url']);
            if ($videoId === null) {
                throw ValidationException::withMessages(['video_url' => 'Tautan YouTube tidak dikenali. Salin tautan dari tombol Bagikan di YouTube.']);
            }
        }

        return [
            'unit_id' => isset($data['unit_id']) && $data['unit_id'] !== '' ? (int) $data['unit_id'] : null,
            'title' => trim((string) $data['title']), 'type' => (string) $data['type'], 'video_id' => $videoId,
        ];
    }

    public static function youtubeId(string $url): ?string
    {
        return preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m) === 1 ? $m[1] : null;
    }
}
