@extends('site.layout')

@section('content')
    @php $cover = \App\Services\Website\SiteContent::imageUrl($post->cover_path); @endphp
    <article>
        <header class="motif bg-night text-white">
            <div class="mx-auto max-w-4xl px-5 pb-28 pt-36 lg:pb-36 lg:pt-44">
                <nav aria-label="Lokasi halaman" class="text-sm text-white/65"><a href="{{ \App\Services\Website\SiteContent::siteUrl('/') }}" class="hover:text-white hover:underline">Beranda</a> <span aria-hidden="true" class="mx-1.5">/</span> <a href="{{ route('site.posts') }}" class="hover:text-white hover:underline">Berita</a></nav>
                <p class="mt-6 text-sm text-white/75"><a href="{{ route('site.posts', ['kategori' => $post->category]) }}" class="font-semibold text-gold hover:underline">{{ \App\Models\WebsitePost::CATEGORIES[$post->category] ?? '' }}</a>, <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->translatedFormat('l, j F Y') }}</time></p>
                <h1 class="mt-3 text-[clamp(2.1rem,4.6vw,3.5rem)] font-extrabold leading-[1.06] tracking-[-0.03em] text-balance">{{ $post->title }}</h1>
            </div>
        </header>
        @if ($cover)
            <div class="mx-auto -mt-20 max-w-5xl px-5 lg:-mt-28">
                <img src="{{ $cover }}" alt="" width="1200" height="720" fetchpriority="high" class="aspect-[16/9] w-full rounded-[1.75rem] object-cover shadow-2xl shadow-night/25">
            </div>
        @endif
        <div class="prose-site mx-auto mt-14 max-w-[68ch] px-5 text-[1.125rem]">{!! $body !!}</div>
    </article>

    @if ($more->isNotEmpty())
        <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8">
            <h2 class="text-[clamp(1.8rem,3vw,2.4rem)] font-extrabold tracking-[-0.03em]">Kabar lainnya</h2>
            <div class="mt-8 grid gap-8 sm:grid-cols-3">
                @foreach ($more as $item)
                    @include('site.partials.post-card', ['post' => $item, 'compact' => true])
                @endforeach
            </div>
        </section>
    @endif
@endsection
