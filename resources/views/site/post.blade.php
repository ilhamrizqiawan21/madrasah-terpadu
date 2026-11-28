@extends('site.layout')

@section('content')
    <article>
        <header class="mx-auto max-w-3xl px-5 pt-12 lg:pt-16">
            <nav aria-label="Lokasi halaman" class="text-sm text-ink-soft"><a href="/" class="hover:text-primary hover:underline">Beranda</a> <span aria-hidden="true">/</span> <a href="{{ route('site.posts') }}" class="hover:text-primary hover:underline">Berita</a></nav>
            <p class="mt-6 text-sm text-ink-soft"><a href="{{ route('site.posts', ['kategori' => $post->category]) }}" class="font-medium text-primary hover:underline">{{ \App\Models\WebsitePost::CATEGORIES[$post->category] ?? '' }}</a>, <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->translatedFormat('l, j F Y') }}</time></p>
            <h1 class="mt-2 text-[clamp(2rem,4vw,2.9rem)] font-bold leading-[1.1] tracking-[-0.02em] text-balance">{{ $post->title }}</h1>
        </header>
        @if ($post->cover_path)
            <img src="{{ \App\Services\Website\SiteContent::imageUrl($post->cover_path) }}" alt="" width="1200" height="720" fetchpriority="high" class="mx-auto mt-8 aspect-[16/9] w-full max-w-5xl object-cover lg:rounded-lg">
        @endif
        <div class="prose-site mx-auto mt-10 max-w-3xl px-5">{!! $body !!}</div>
    </article>

    @if ($more->isNotEmpty())
        <section class="mx-auto max-w-6xl px-5 pt-20 lg:px-8">
            <h2 class="text-2xl font-bold tracking-tight">Kabar lainnya</h2>
            <div class="mt-6 grid gap-8 sm:grid-cols-3">
                @foreach ($more as $item)
                    @include('site.partials.post-card', ['post' => $item])
                @endforeach
            </div>
        </section>
    @endif
@endsection
