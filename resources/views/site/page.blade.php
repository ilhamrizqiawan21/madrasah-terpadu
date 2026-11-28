@extends('site.layout')

@section('content')
    @if (($page->blocks[0]['type'] ?? null) === 'hero')
        <div class="mx-auto max-w-6xl px-5 pt-8 lg:px-8"><nav aria-label="Lokasi halaman" class="text-sm text-ink-soft"><a href="/" class="hover:text-primary hover:underline">Beranda</a> <span aria-hidden="true">/</span> {{ $page->title }}</nav></div>
        @include('site.partials.blocks', ['blocks' => $page->blocks])
    @else
        @include('site.partials.page-head', ['title' => $page->title])
        @include('site.partials.blocks', ['blocks' => $page->blocks, 'headingFirst' => false])
    @endif
@endsection
