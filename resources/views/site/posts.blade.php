@extends('site.layout')

@section('content')
    @include('site.partials.page-head', ['title' => 'Berita & pengumuman', 'lead' => 'Kegiatan sekolah, prestasi siswa, dan pengumuman resmi untuk wali.'])
    <div class="mx-auto max-w-7xl px-5 pt-12 lg:px-8">
        <nav aria-label="Saring kategori" class="flex flex-wrap gap-2">
            <a href="{{ route('site.posts') }}" @if ($category === null) aria-current="page" @endif class="rounded-full bg-white px-4 py-2 text-sm font-medium ring-1 ring-line hover:ring-primary aria-[current=page]:bg-primary aria-[current=page]:text-white aria-[current=page]:ring-primary">Semua</a>
            @foreach (\App\Models\WebsitePost::CATEGORIES as $key => $label)
                <a href="{{ route('site.posts', ['kategori' => $key]) }}" @if ($category === $key) aria-current="page" @endif class="rounded-full bg-white px-4 py-2 text-sm font-medium ring-1 ring-line hover:ring-primary aria-[current=page]:bg-primary aria-[current=page]:text-white aria-[current=page]:ring-primary">{{ $label }}</a>
            @endforeach
        </nav>
        @if ($posts->isEmpty())
            <p class="mt-12 text-lg text-ink-soft">Belum ada tulisan di kategori ini.</p>
        @else
            <div class="mt-12 grid gap-x-8 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    @include('site.partials.post-card', ['post' => $post])
                @endforeach
            </div>
            <div class="mt-14">{{ $posts->links() }}</div>
        @endif
    </div>
@endsection
