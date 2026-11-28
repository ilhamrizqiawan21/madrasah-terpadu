@extends('site.layout')

@section('content')
    @php $size = fn (int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : max(1, (int) round($bytes / 1024)).' KB'; @endphp
    @include('site.partials.page-head', ['title' => 'Unduhan', 'lead' => 'Brosur pendaftaran, kalender akademik, surat edaran, dan dokumen kesiswaan.'])
    <div class="mx-auto max-w-7xl px-5 pt-6 lg:px-8">
        @forelse ($groups as $category => $files)
            <section class="mt-8">
                <h2 class="text-lg font-bold">{{ \App\Models\WebsiteDownload::CATEGORIES[$category] ?? $category }}</h2>
                <ul class="mt-3 divide-y divide-line border-y border-line">
                    @foreach ($files as $file)
                        <li>
                            <a href="{{ route('site.download', $file) }}" class="flex items-center justify-between gap-4 py-4 hover:text-primary">
                                <span>
                                    <span class="block font-semibold">{{ $file->title }}</span>
                                    <span class="block text-sm text-ink-soft">{{ strtoupper(pathinfo($file->file_name, PATHINFO_EXTENSION)) }} {{ $size($file->file_size) }}, diperbarui {{ $file->updated_at->translatedFormat('j F Y') }}</span>
                                </span>
                                <span class="shrink-0 rounded-md border border-primary px-3 py-1.5 text-sm font-semibold text-primary">Unduh</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="text-ink-soft">Belum ada berkas yang bisa diunduh.</p>
        @endforelse
    </div>
@endsection
