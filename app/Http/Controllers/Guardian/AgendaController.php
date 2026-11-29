<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Models\SchoolHoliday;
use App\Models\User;
use App\Models\WebsiteEvent;
use App\Models\WebsitePost;
use App\Support\GuardianContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Agenda sekolah, hari libur, dan pengumuman terbaru untuk wali. */
class AgendaController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $unitId = GuardianContext::activeStudent($user, $request->session())?->unit_id;
        $today = CarbonImmutable::now('Asia/Makassar')->toDateString();
        $forUnit = static fn ($query) => $query->whereNull('unit_id')
            ->when($unitId !== null, fn ($q) => $q->orWhere('unit_id', $unitId));

        $events = WebsiteEvent::query()
            ->where('is_published', true)
            ->where($forUnit)
            ->where(fn ($q) => $q->whereDate('starts_on', '>=', $today)->orWhereDate('ends_on', '>=', $today))
            ->orderBy('starts_on')
            ->limit(30)
            ->get()
            ->map(fn (WebsiteEvent $e): array => [
                'key' => 'event-'.$e->id,
                'kind' => 'event',
                'title' => $e->title,
                'starts_on' => $e->starts_on->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(),
                'time_text' => $e->time_text,
                'location' => $e->location,
                'description' => $e->description,
            ]);

        $holidays = SchoolHoliday::query()
            ->where($forUnit)
            ->whereDate('holiday_date', '>=', $today)
            ->orderBy('holiday_date')
            ->limit(30)
            ->get()
            ->map(fn (SchoolHoliday $h): array => [
                'key' => 'holiday-'.$h->id,
                'kind' => $h->is_day_off ? 'holiday' : 'event',
                'title' => $h->title,
                'starts_on' => $h->holiday_date->toDateString(),
                'ends_on' => null,
                'time_text' => null,
                'location' => null,
                'description' => $h->is_day_off ? 'Sekolah libur' : null,
            ]);

        $agenda = $events->concat($holidays)->sortBy('starts_on')->values()->take(30)->all();

        $posts = WebsitePost::query()
            ->published()
            ->orderByDesc('published_at')
            ->limit(10)
            ->get(['id', 'title', 'slug', 'category', 'published_at'])
            ->map(fn (WebsitePost $p): array => [
                'id' => $p->id,
                'title' => $p->title,
                'category' => WebsitePost::CATEGORIES[$p->category] ?? $p->category,
                'published_at' => $p->published_at?->toDateString(),
                'url' => route('site.post', ['slug' => $p->slug]),
            ])
            ->all();

        return Inertia::render('guardian/agenda', ['agenda' => $agenda, 'posts' => $posts]);
    }
}
