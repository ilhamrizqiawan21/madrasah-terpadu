<?php

declare(strict_types=1);

namespace App\Services\Website;

use App\Models\User;
use App\Models\WebsiteDownload;
use App\Models\WebsiteGalleryItem;
use App\Models\WebsiteMenu;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use App\Services\Audit\AuditLogger;
use App\Support\Website\Blocks;
use App\Support\Website\ImageStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan konten Website Sekolah: simpan/hapus dalam transaksi + jejak audit. Berkas lama
 * dihapus setelah transaksi berhasil, berkas baru dihapus bila transaksi gagal.
 */
final class WebsiteManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @template T of Model
     *
     * @param  T  $model
     * @param  array<string, mixed>  $data
     * @return T
     */
    public function save(Model $model, array $data, string $event, User $actor): Model
    {
        return DB::transaction(function () use ($model, $data, $event, $actor): Model {
            $before = $model->exists ? $model->only(array_keys($data)) : null;
            $model->fill($data)->save();
            $this->audit->record($event.($before === null ? '.created' : '.updated'), $model, $before, $model->only(array_keys($data)), $actor->id);

            return $model;
        });
    }

    public function delete(Model $model, string $event, User $actor, ?string ...$files): void
    {
        DB::transaction(function () use ($model, $event, $actor): void {
            $this->audit->record($event.'.deleted', $model, $model->toArray(), null, $actor->id);
            $model->delete();
        });
        foreach ($files as $file) {
            ImageStore::delete($file);
        }
    }

    /**
     * @param  array{parent_id: int|null, label: string, url: string, sort_order: int, open_new_tab: bool, is_active: bool}  $data
     */
    public function saveMenu(WebsiteMenu $menu, array $data, User $actor): WebsiteMenu
    {
        if ($data['parent_id'] !== null) {
            $parent = WebsiteMenu::query()->find($data['parent_id']);
            if ($parent === null || $parent->parent_id !== null || $parent->id === $menu->id) {
                throw ValidationException::withMessages(['parent_id' => 'Induk harus menu utama (sub-menu hanya satu tingkat).']);
            }
            if ($menu->exists && $menu->children()->exists()) {
                throw ValidationException::withMessages(['parent_id' => 'Menu ini punya sub-menu, jadi tidak bisa dijadikan sub-menu.']);
            }
        }

        return $this->save($menu, $data, 'website_menu', $actor);
    }

    /**
     * @param  array{unit_id: int|null, title: string, slug: string, blocks: array<mixed>, meta_description: string|null, meta_keywords: string|null, is_published: bool}  $data
     */
    public function savePage(WebsitePage $page, array $data, User $actor): WebsitePage
    {
        $data['blocks'] = Blocks::sanitize($data['blocks']);
        $old = $this->blockImages($page->exists ? $page->blocks : []);
        $saved = $this->save($page, $data, 'website_page', $actor);
        foreach (array_diff($old, $this->blockImages($saved->blocks)) as $unused) {
            ImageStore::delete($unused);
        }

        return $saved;
    }

    public function deletePage(WebsitePage $page, User $actor): void
    {
        $this->delete($page, 'website_page', $actor, ...$this->blockImages($page->blocks));
    }

    /**
     * @param  array{title: string, category: string, body: string, meta_description: string|null, meta_keywords: string|null, published_at: string|null}  $data
     */
    public function savePost(WebsitePost $post, array $data, ?UploadedFile $cover, bool $removeCover, User $actor): WebsitePost
    {
        $oldCover = $post->cover_path;
        $newCover = $cover !== null ? ImageStore::store($cover, 'website/berita', 'cover') : null;
        $data['slug'] = $post->exists ? $post->slug : $this->uniqueSlug($data['title']);
        $data['cover_path'] = $newCover ?? ($removeCover ? null : $oldCover);
        if (! $post->exists) {
            $data['author_id'] = $actor->id;
        }

        try {
            $saved = $this->save($post, $data, 'website_post', $actor);
        } catch (\Throwable $e) {
            ImageStore::delete($newCover);
            throw $e;
        }
        if ($oldCover !== $saved->cover_path) {
            ImageStore::delete($oldCover);
        }

        return $saved;
    }

    /**
     * @param  array{unit_id: int|null, title: string, type: string, video_id: string|null}  $data
     */
    public function saveGalleryItem(WebsiteGalleryItem $item, array $data, ?UploadedFile $photo, User $actor): WebsiteGalleryItem
    {
        $old = $item->image_path;
        if ($data['type'] === WebsiteGalleryItem::TYPE_PHOTO) {
            if ($photo === null && $old === null) {
                throw ValidationException::withMessages(['photo' => 'Pilih foto untuk diunggah.']);
            }
            $data['image_path'] = $photo !== null ? ImageStore::store($photo, 'website/galeri', 'photo') : $old;
            $data['video_id'] = null;
        } else {
            $data['image_path'] = null;
        }
        $saved = $this->save($item, $data, 'website_gallery', $actor);
        if ($old !== null && $old !== $saved->image_path) {
            ImageStore::delete($old);
        }

        return $saved;
    }

    /**
     * @param  array{unit_id: int|null, title: string, category: string, is_published: bool}  $data
     */
    public function saveDownload(WebsiteDownload $download, array $data, ?UploadedFile $file, User $actor): WebsiteDownload
    {
        $old = $download->exists ? $download->file_path : null;
        if ($file !== null) {
            $data['file_path'] = $file->store('website/unduhan/'.now()->format('Y/m'), 'public');
            $data['file_name'] = Str::limit(preg_replace('/[^A-Za-z0-9._ -]/', '', $file->getClientOriginalName()) ?: 'berkas.'.$file->extension(), 190, '');
            $data['file_size'] = (int) $file->getSize();
        } elseif (! $download->exists) {
            throw ValidationException::withMessages(['file' => 'Pilih berkas untuk diunggah.']);
        }
        $saved = $this->save($download, $data, 'website_download', $actor);
        if ($old !== null && $old !== $saved->file_path) {
            Storage::disk('public')->delete($old);
        }

        return $saved;
    }

    public function deleteDownload(WebsiteDownload $download, User $actor): void
    {
        $path = $download->file_path;
        $this->delete($download, 'website_download', $actor);
        Storage::disk('public')->delete($path);
    }

    /**
     * @param  array<int|string, mixed>  $blocks
     * @return list<string>
     */
    private function blockImages(array $blocks): array
    {
        $paths = [];
        foreach ($blocks as $block) {
            foreach (['image', 'photo', 'item1_image', 'item2_image', 'item3_image'] as $key) {
                if (is_array($block) && is_string($block[$key] ?? null) && $block[$key] !== '') {
                    $paths[] = $block[$key];
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 120, '')) ?: 'berita';
        $slug = $base;
        for ($i = 2; WebsitePost::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
