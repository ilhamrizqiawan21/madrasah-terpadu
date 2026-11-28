<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Models\WebsiteMenu;
use App\Support\Website\Blocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Website Sekolah > Menu Website: menu utama dan sub-menu situs. Kosong = menu bawaan otomatis. */
class WebsiteMenuController extends WebsiteAdminController
{
    public function index(Request $request): Response
    {
        $menus = WebsiteMenu::query()->whereNull('parent_id')->with('children')->orderBy('sort_order')->orderBy('id')->get();
        $rows = [];
        foreach ($menus as $menu) {
            $rows[] = $this->row($menu, null);
            foreach ($menu->children as $child) {
                $rows[] = $this->row($child, $menu->label);
            }
        }

        $search = mb_strtolower(trim($request->string('search')->toString()));
        if ($search !== '') {
            $rows = array_values(array_filter($rows, fn (array $r): bool => str_contains(mb_strtolower($r['label'].' '.$r['url']), $search)));
        }

        return Inertia::render('admin/website/menus', [
            'rows' => ['data' => $rows, 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => max(1, count($rows)), 'total' => count($rows), 'from' => $rows === [] ? null : 1, 'to' => count($rows)]],
            'filters' => ['search' => $search],
            'parentOptions' => array_values($menus->map(fn (WebsiteMenu $m): array => ['value' => (string) $m->id, 'label' => $m->label])->all()),
            'quickUrls' => ['/', '/berita', '/agenda', '/galeri', '/unduhan', '#'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->manager->saveMenu(new WebsiteMenu, $this->data($request), $this->actor($request));

        return $this->done('Menu ditambahkan.');
    }

    public function update(Request $request, WebsiteMenu $menu): RedirectResponse
    {
        $this->manager->saveMenu($menu, $this->data($request), $this->actor($request));

        return $this->done('Menu diperbarui.');
    }

    public function destroy(Request $request, WebsiteMenu $menu): RedirectResponse
    {
        $this->manager->delete($menu, 'website_menu', $this->actor($request));

        return $this->done('Menu dihapus beserta sub-menunya.');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(WebsiteMenu $m, ?string $parent): array
    {
        return [
            'id' => $m->id, 'parent_id' => $m->parent_id, 'parent_label' => $parent, 'label' => $m->label, 'url' => $m->url,
            'sort_order' => $m->sort_order, 'open_new_tab' => $m->open_new_tab, 'is_active' => $m->is_active,
        ];
    }

    /**
     * @return array{parent_id: int|null, label: string, url: string, sort_order: int, open_new_tab: bool, is_active: bool}
     */
    private function data(Request $request): array
    {
        $this->nullZero($request, 'parent_id');
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('website_menus', 'id')],
            'label' => ['required', 'string', 'max:60'],
            'url' => ['required', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'open_new_tab' => ['required', 'in:0,1'],
            'is_active' => ['required', 'in:0,1'],
        ], [], ['parent_id' => 'induk menu', 'label' => 'nama menu', 'url' => 'tautan', 'sort_order' => 'urutan', 'open_new_tab' => 'cara membuka', 'is_active' => 'status']);

        $url = trim((string) $data['url']);
        if (! Blocks::safeUrl($url)) {
            throw ValidationException::withMessages(['url' => 'Tautan harus diawali /, #, https://, mailto:, atau tel:.']);
        }

        return [
            'parent_id' => isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null,
            'label' => trim((string) $data['label']), 'url' => $url, 'sort_order' => (int) ($data['sort_order'] ?? 0),
            'open_new_tab' => (string) $data['open_new_tab'] === '1', 'is_active' => (string) $data['is_active'] === '1',
        ];
    }
}
