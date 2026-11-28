<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Website;

use App\Models\WebsiteEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Website Sekolah > Agenda: kegiatan, ujian, libur, PHBI, dan pertemuan wali. */
class WebsiteEventController extends WebsiteAdminController
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $unit = $request->integer('unit') ?: null;
        $category = array_key_exists($request->string('category')->toString(), WebsiteEvent::CATEGORIES) ? $request->string('category')->toString() : null;
        $today = CarbonImmutable::now((string) config('sekolah.website.timezone'))->startOfDay();

        $paginator = WebsiteEvent::query()->with('unit:id,name')
            ->when($search !== '', fn (Builder $q) => $q->whereLike('title', "%{$search}%"))
            ->when($unit !== null, fn (Builder $q) => $q->where('unit_id', $unit))
            ->when($category !== null, fn (Builder $q) => $q->where('category', $category))
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(30)->withQueryString();

        return Inertia::render('admin/website/events', [
            'rows' => $this->rows($paginator, fn (WebsiteEvent $e): array => [
                'id' => $e->id, 'unit_id' => $e->unit_id, 'unit_name' => $e->unit->name ?? 'Semua unit', 'title' => $e->title,
                'category' => $e->category, 'category_label' => WebsiteEvent::CATEGORIES[$e->category] ?? $e->category,
                'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString(),
                'time_text' => $e->time_text, 'location' => $e->location, 'description' => $e->description, 'is_published' => $e->is_published,
                'timing' => ($e->ends_on ?? $e->starts_on)->lessThan($today) ? 'past' : ($e->starts_on->greaterThan($today) ? 'upcoming' : 'today'),
            ]),
            'filters' => ['search' => $search, 'unit' => $unit, 'category' => $category],
            'unitOptions' => $this->unitOptions(),
            'categoryOptions' => $this->options(WebsiteEvent::CATEGORIES),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->manager->save(new WebsiteEvent, $this->data($request), 'website_event', $this->actor($request));

        return $this->done('Agenda disimpan.');
    }

    public function update(Request $request, WebsiteEvent $event): RedirectResponse
    {
        $this->manager->save($event, $this->data($request), 'website_event', $this->actor($request));

        return $this->done('Agenda diperbarui.');
    }

    public function destroy(Request $request, WebsiteEvent $event): RedirectResponse
    {
        $this->manager->delete($event, 'website_event', $this->actor($request));

        return $this->done('Agenda dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request): array
    {
        $this->nullZero($request, 'unit_id');
        $data = $request->validate([
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(WebsiteEvent::CATEGORIES))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'time_text' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_published' => ['required', 'in:0,1'],
        ], [], ['unit_id' => 'unit', 'title' => 'nama kegiatan', 'category' => 'kategori', 'starts_on' => 'tanggal mulai', 'ends_on' => 'tanggal selesai',
            'time_text' => 'waktu', 'location' => 'tempat', 'description' => 'keterangan', 'is_published' => 'status']);

        return [
            'unit_id' => isset($data['unit_id']) && $data['unit_id'] !== '' ? (int) $data['unit_id'] : null,
            'title' => trim((string) $data['title']), 'category' => (string) $data['category'],
            'starts_on' => (string) $data['starts_on'], 'ends_on' => ($data['ends_on'] ?? '') !== '' ? (string) $data['ends_on'] : null,
            'time_text' => ($data['time_text'] ?? '') !== '' ? trim((string) $data['time_text']) : null,
            'location' => ($data['location'] ?? '') !== '' ? trim((string) $data['location']) : null,
            'description' => ($data['description'] ?? '') !== '' ? trim((string) $data['description']) : null,
            'is_published' => (string) $data['is_published'] === '1',
        ];
    }
}
