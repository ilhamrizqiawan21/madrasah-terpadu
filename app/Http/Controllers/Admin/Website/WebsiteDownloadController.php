<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Models\WebsiteDownload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Website Sekolah > Unduhan: berkas publik (PDF/DOCX/XLSX/ZIP, maks. 10 MB). */
class WebsiteDownloadController extends WebsiteAdminController
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $category = array_key_exists($request->string('category')->toString(), WebsiteDownload::CATEGORIES) ? $request->string('category')->toString() : null;

        $paginator = WebsiteDownload::query()->with('unit:id,name')
            ->when($search !== '', fn (Builder $q) => $q->whereLike('title', "%{$search}%"))
            ->when($category !== null, fn (Builder $q) => $q->where('category', $category))
            ->latest()->paginate(30)->withQueryString();

        return Inertia::render('admin/website/downloads', [
            'rows' => $this->rows($paginator, fn (WebsiteDownload $d): array => [
                'id' => $d->id, 'unit_id' => $d->unit_id, 'unit_name' => $d->unit->name ?? 'Semua unit', 'title' => $d->title,
                'category' => $d->category, 'category_label' => WebsiteDownload::CATEGORIES[$d->category] ?? $d->category,
                'file_name' => $d->file_name, 'file_size' => $d->file_size, 'is_published' => $d->is_published,
                'download_count' => $d->download_count, 'url' => route('site.download', $d, false),
            ]),
            'filters' => ['search' => $search, 'category' => $category],
            'unitOptions' => $this->unitOptions(),
            'categoryOptions' => $this->options(WebsiteDownload::CATEGORIES),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->manager->saveDownload(new WebsiteDownload, $this->data($request), $request->file('file'), $this->actor($request));

        return $this->done('Berkas diunggah.');
    }

    public function update(Request $request, WebsiteDownload $download): RedirectResponse
    {
        $this->manager->saveDownload($download, $this->data($request), $request->file('file'), $this->actor($request));

        return $this->done('Berkas diperbarui.');
    }

    public function destroy(Request $request, WebsiteDownload $download): RedirectResponse
    {
        $this->manager->deleteDownload($download, $this->actor($request));

        return $this->done('Berkas dihapus.');
    }

    /**
     * @return array{unit_id: int|null, title: string, category: string, is_published: bool}
     */
    private function data(Request $request): array
    {
        $this->nullZero($request, 'unit_id');
        $data = $request->validate([
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(WebsiteDownload::CATEGORIES))],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,zip,jpg,jpeg,png', 'max:10240'],
            'is_published' => ['required', 'in:0,1'],
        ], [], ['unit_id' => 'unit', 'title' => 'nama berkas', 'category' => 'kategori', 'file' => 'berkas', 'is_published' => 'status']);

        return [
            'unit_id' => isset($data['unit_id']) && $data['unit_id'] !== '' ? (int) $data['unit_id'] : null,
            'title' => trim((string) $data['title']), 'category' => (string) $data['category'],
            'is_published' => (string) $data['is_published'] === '1',
        ];
    }
}
