@extends('site.layout')

@section('content')
    @include('site.partials.page-head', ['title' => 'Berita & pengumuman', 'lead' => 'Kegiatan, prestasi siswa, dan pengumuman resmi sekolah.'])
    <div class="mx-auto max-w-6xl px-5 lg:px-8">
        <nav aria-label="Saring kategori" class="flex flex-wrap gap-2">
            <a href="{{ route('site.posts') }}" @if ($category === null) aria-current="page" @endif class="rounded-full border border-line bg-white px-4 py-1.5 text-sm font-medium hover:border-primary aria-[current=page]:border-primary aria-[current=page]:bg-primary aria-[current=page]:text-white">Semua</a>
            @foreach (\App\Models\WebsitePost::CATEGORIES as $key => $label)
                <a href="{{ route('site.posts', ['kategori' => $key]) }}" @if ($category === $key) aria-current="page" @endif class="rounded-full border border-line bg-white px-4 py-1.5 text-sm font-medium hover:border-primary aria-[current=page]:border-primary aria-[current=page]:bg-primary aria-[current=page]:text-white">{{ $label }}</a>
            @endforeach
        </nav>
        @if ($posts->isEmpty())
            <p class="mt-10 text-ink-soft">Belum ada tulisan di kategori ini.</p>
        @else
            <div class="mt-10 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    @include('site.partials.post-card', ['post' => $post])
                @endforeach
            </div>
            <div class="mt-12">{{ $posts->links() }}</div>
        @endif
    </div>
@endsection
