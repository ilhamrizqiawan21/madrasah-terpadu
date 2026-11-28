@extends('site.layout')

@section('content')
    @php
        $heroFirst = ($blocks[0]['type'] ?? null) === 'hero';
        $img = fn (?string $path) => \App\Services\Website\SiteContent::imageUrl($path);
        $size = fn (int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : max(1, (int) round($bytes / 1024)).' KB';
    @endphp

    @if ($heroFirst)
        @include('site.partials.blocks', ['blocks' => $blocks, 'today' => $today])
    @else
        {{-- Pembuka bawaan sebelum Website Sekolah > Halaman "beranda" diisi. --}}
        <section class="mx-auto max-w-6xl px-5 py-16 lg:px-8 lg:py-24">
            <h1 class="max-w-3xl text-[clamp(2.4rem,5.2vw,4.2rem)] font-bold leading-[1.04] tracking-[-0.025em] text-balance">{{ $site['name'] }}</h1>
            @if ($site['units'])<p class="mt-6 max-w-xl text-lg text-ink-soft">{{ \Illuminate\Support\Arr::join($site['units'], ', ', ' dan ') }}{{ $site['city'] ? ' di '.$site['city'] : '' }}.</p>@endif
            @if ($site['whatsapp_url'])<a href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener" class="mt-8 inline-flex rounded-md bg-primary px-5 py-3 font-semibold text-white hover:bg-primary-deep">Tanya lewat WhatsApp</a>@endif
        </section>
        @include('site.partials.today')
        @include('site.partials.blocks', ['blocks' => $blocks, 'headingFirst' => false])
    @endif

    @if ($posts->isNotEmpty() || $events->isNotEmpty())
        <section class="mx-auto grid max-w-6xl gap-14 px-5 pt-20 lg:grid-cols-[1.55fr_1fr] lg:px-8">
            @if ($posts->isNotEmpty())
                <div>
                    <div class="flex items-baseline justify-between gap-4">
                        <h2 class="text-3xl font-bold tracking-tight">Kabar sekolah</h2>
                        <a href="{{ route('site.posts') }}" class="text-sm font-semibold text-primary underline-offset-4 hover:underline">Semua berita</a>
                    </div>
                    @php($lead = $posts->first())
                    <article class="group relative mt-6">
                        @if ($lead->cover_path)
                            <img src="{{ $img($lead->cover_path) }}" alt="" width="900" height="560" loading="lazy" class="aspect-[16/10] w-full rounded-lg object-cover">
                        @endif
                        <p class="mt-4 text-sm text-ink-soft"><span class="font-medium text-primary">{{ \App\Models\WebsitePost::CATEGORIES[$lead->category] ?? '' }}</span>, {{ $lead->published_at?->translatedFormat('j F Y') }}</p>
                        <h3 class="mt-1 text-2xl font-bold leading-snug tracking-tight text-balance"><a href="{{ route('site.post', $lead->slug) }}" class="after:absolute after:inset-0 group-hover:text-primary">{{ $lead->title }}</a></h3>
                        <p class="mt-2 max-w-2xl text-ink-soft">{{ \App\Support\Website\Markdown::excerpt($lead->body, 190) }}</p>
                    </article>
                    @if ($posts->count() > 1)
                        <ul class="mt-8 divide-y divide-line border-t border-line">
                            @foreach ($posts->slice(1) as $post)
                                <li class="group relative flex gap-4 py-4">
                                    @if ($post->cover_path)<img src="{{ $img($post->cover_path) }}" alt="" width="128" height="96" loading="lazy" class="aspect-[4/3] w-24 shrink-0 rounded-md object-cover">@endif
                                    <div>
                                        <p class="text-sm text-ink-soft">{{ $post->published_at?->translatedFormat('j F Y') }}</p>
                                        <h3 class="font-bold leading-snug"><a href="{{ route('site.post', $post->slug) }}" class="after:absolute after:inset-0 group-hover:text-primary">{{ $post->title }}</a></h3>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            @if ($events->isNotEmpty())
                <div>
                    <div class="flex items-baseline justify-between gap-4">
                        <h2 class="text-3xl font-bold tracking-tight">Agenda terdekat</h2>
                        <a href="{{ route('site.events') }}" class="text-sm font-semibold text-primary underline-offset-4 hover:underline">Semua agenda</a>
                    </div>
                    <ol class="mt-6 space-y-3">
                        @foreach ($events as $event)
                            <li class="flex gap-4 rounded-lg border border-line bg-white p-4">
                                <div class="w-14 shrink-0 text-center">
                                    <span class="block text-3xl font-bold leading-none tabular-nums text-primary">{{ $event->starts_on->format('j') }}</span>
                                    <span class="mt-1 block text-sm text-ink-soft">{{ $event->starts_on->translatedFormat('M') }}</span>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-bold leading-snug">{{ $event->title }}</h3>
                                    <p class="mt-1 text-sm text-ink-soft">
                                        @if ($event->ends_on && ! $event->ends_on->equalTo($event->starts_on))sampai {{ $event->ends_on->translatedFormat('j F') }}@if ($event->time_text || $event->location), @endif @endif{{ collect([$event->time_text, $event->location])->filter()->implode(', ') }}
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endif
        </section>
    @endif

    @if ($photos->count() >= 3)
        <section class="mx-auto max-w-6xl px-5 pt-20 lg:px-8">
            <div class="flex items-baseline justify-between gap-4">
                <h2 class="text-3xl font-bold tracking-tight">Dari kegiatan kami</h2>
                <a href="{{ route('site.gallery') }}" class="text-sm font-semibold text-primary underline-offset-4 hover:underline">Buka galeri</a>
            </div>
            <div class="mt-6 grid grid-cols-2 gap-3 md:grid-cols-4 md:grid-rows-2">
                @foreach ($photos as $photo)
                    <figure @class(['relative overflow-hidden rounded-lg', 'col-span-2 row-span-2' => $loop->first])>
                        <img src="{{ $img($photo->image_path) }}" alt="{{ $photo->title }}" width="{{ $loop->first ? 800 : 400 }}" height="{{ $loop->first ? 800 : 400 }}" loading="lazy" class="aspect-square size-full object-cover">
                        <figcaption class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 pb-2.5 pt-8 text-sm font-medium text-white">{{ $photo->title }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    @if ($downloads->isNotEmpty())
        <section class="mx-auto max-w-6xl px-5 pt-20 lg:px-8">
            <div class="flex items-baseline justify-between gap-4">
                <h2 class="text-3xl font-bold tracking-tight">Berkas untuk wali</h2>
                <a href="{{ route('site.downloads') }}" class="text-sm font-semibold text-primary underline-offset-4 hover:underline">Semua berkas</a>
            </div>
            <ul class="mt-6 grid gap-x-10 border-t border-line md:grid-cols-2">
                @foreach ($downloads as $file)
                    <li class="border-b border-line">
                        <a href="{{ route('site.download', $file) }}" class="flex items-center justify-between gap-4 py-4 hover:text-primary">
                            <span>
                                <span class="block font-semibold">{{ $file->title }}</span>
                                <span class="block text-sm text-ink-soft">{{ \App\Models\WebsiteDownload::CATEGORIES[$file->category] ?? '' }}, {{ strtoupper(pathinfo($file->file_name, PATHINFO_EXTENSION)) }} {{ $size($file->file_size) }}</span>
                            </span>
                            <span class="shrink-0 text-sm font-semibold text-primary">Unduh</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
