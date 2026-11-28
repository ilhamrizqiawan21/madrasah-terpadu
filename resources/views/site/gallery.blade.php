@extends('site.layout')

@section('content')
    @include('site.partials.page-head', ['title' => 'Galeri kegiatan', 'crumb' => 'Galeri', 'lead' => 'Dokumentasi foto dan video kegiatan siswa.'])
    <div class="mx-auto max-w-7xl px-5 pt-12 lg:px-8">
        @if ($items->isEmpty())
            <p class="text-ink-soft">Belum ada dokumentasi.</p>
        @else
            <div class="columns-1 gap-4 sm:columns-2 lg:columns-3 [&>*]:mb-4">
                @foreach ($items as $item)
                    <figure class="break-inside-avoid">
                        @if ($item->type === 'video' && $item->video_id)
                            <a href="https://www.youtube.com/watch?v={{ $item->video_id }}" target="_blank" rel="noopener" class="group relative block overflow-hidden rounded-[1.25rem]">
                                <img src="https://i.ytimg.com/vi/{{ $item->video_id }}/hqdefault.jpg" alt="" width="480" height="360" loading="lazy" class="aspect-video w-full object-cover">
                                <span class="absolute inset-0 grid place-items-center bg-black/25 group-hover:bg-black/40"><span class="grid size-14 place-items-center rounded-full bg-white/95 text-primary"><svg aria-hidden="true" viewBox="0 0 24 24" class="ml-1 size-6" fill="currentColor"><path d="M8 5.5v13l11-6.5z"/></svg></span></span>
                                <span class="sr-only">Tonton video di YouTube</span>
                            </a>
                        @else
                            <img src="{{ \App\Services\Website\SiteContent::imageUrl($item->image_path) }}" alt="{{ $item->title }}" width="600" height="400" loading="lazy" class="w-full rounded-[1.25rem]">
                        @endif
                        <figcaption class="mt-2 text-sm text-ink-soft">{{ $item->title }}</figcaption>
                    </figure>
                @endforeach
            </div>
            <div class="mt-10">{{ $items->links() }}</div>
        @endif
    </div>
@endsection
