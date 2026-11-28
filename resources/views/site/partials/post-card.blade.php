@php $cover = \App\Services\Website\SiteContent::imageUrl($post->cover_path); @endphp
<article class="group relative">
    <div class="overflow-hidden rounded-[1.25rem] bg-primary-soft">
        @if ($cover)
            <img src="{{ $cover }}" alt="" width="640" height="480" loading="lazy" class="aspect-[4/3] w-full object-cover transition duration-700 ease-out group-hover:scale-[1.04]">
        @else
            <div aria-hidden="true" class="motif aspect-[4/3] w-full bg-primary"></div>
        @endif
    </div>
    <p class="mt-4 text-sm text-ink-soft">
        <span class="font-semibold text-gold-ink">{{ \App\Models\WebsitePost::CATEGORIES[$post->category] ?? '' }}</span>,
        <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->translatedFormat('j F Y') }}</time>
    </p>
    <h3 @class(['mt-1.5 font-bold leading-snug tracking-tight text-balance', 'text-base' => $compact ?? false, 'text-xl' => ! ($compact ?? false)])>
        <a href="{{ route('site.post', $post->slug) }}" class="after:absolute after:inset-0 group-hover:text-primary">{{ $post->title }}</a>
    </h3>
</article>
