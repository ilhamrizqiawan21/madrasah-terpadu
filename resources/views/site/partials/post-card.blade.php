@php($cover = \App\Services\Website\SiteContent::imageUrl($post->cover_path))
<article class="group relative">
    @if ($cover)
        <img src="{{ $cover }}" alt="" width="640" height="427" loading="lazy" class="aspect-[3/2] w-full rounded-lg object-cover">
    @endif
    <p class="mt-3 text-sm text-ink-soft">
        <span class="font-medium text-primary">{{ \App\Models\WebsitePost::CATEGORIES[$post->category] ?? '' }}</span>,
        <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->translatedFormat('j F Y') }}</time>
    </p>
    <h3 class="mt-1 text-lg font-bold leading-snug tracking-tight">
        <a href="{{ route('site.post', $post->slug) }}" class="after:absolute after:inset-0 group-hover:text-primary">{{ $post->title }}</a>
    </h3>
</article>
