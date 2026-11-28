@extends('site.layout')

@section('content')
    @php
        $heroFirst = ($page->blocks[0]['type'] ?? null) === 'hero';
        $toc = collect($page->blocks)->filter(fn ($b) => $b['type'] === 'heading' && ($b['level'] ?? 'h2') === 'h2' && $b['text'] !== '')->values();
        $longText = ! $heroFirst && $toc->count() >= 3;
    @endphp

    @if ($heroFirst)
        @include('site.partials.hero', ['hero' => $page->blocks[0], 'compact' => true, 'h1' => true])
        @include('site.partials.blocks', ['blocks' => $page->blocks, 'skipFirstHero' => true])
    @else
        @include('site.partials.page-head', ['title' => $page->title, 'lead' => $page->meta_description])
        @if ($longText)
            {{-- Halaman panjang (mis. kebijakan): daftar isi menempel di kiri, isi di kanan. --}}
            <div class="mx-auto grid max-w-7xl gap-12 px-5 lg:grid-cols-[15rem_1fr] lg:gap-16 lg:px-8">
                <nav aria-label="Daftar isi" class="pt-12 lg:sticky lg:top-24 lg:self-start lg:pt-16">
                    <p class="text-sm font-semibold text-gold-ink">Daftar isi</p>
                    <ol class="mt-3 space-y-2.5 border-l border-line pl-4 text-sm">
                        @foreach ($toc as $h)
                            <li><a href="#{{ \Illuminate\Support\Str::slug($h['text']) }}" class="text-ink-soft hover:text-primary">{{ $h['text'] }}</a></li>
                        @endforeach
                    </ol>
                </nav>
                <div class="min-w-0 [&>*]:max-w-none! [&>*]:px-0!">
                    @include('site.partials.blocks', ['blocks' => $page->blocks])
                </div>
            </div>
        @else
            @include('site.partials.blocks', ['blocks' => $page->blocks])
        @endif
    @endif
@endsection
