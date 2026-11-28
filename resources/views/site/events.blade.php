@extends('site.layout')

@section('content')
    @include('site.partials.page-head', ['title' => $past ? 'Agenda yang sudah berlalu' : 'Agenda kegiatan', 'crumb' => 'Agenda', 'lead' => 'Ujian, libur, hari besar Islam, kegiatan santri, dan pertemuan wali.'])
    <div class="mx-auto max-w-7xl px-5 pt-12 lg:px-8">
        <p><a href="{{ $past ? route('site.events') : route('site.events', ['lalu' => 1]) }}" class="text-sm font-semibold text-primary underline-offset-4 hover:underline">{{ $past ? 'Lihat agenda mendatang' : 'Lihat agenda yang sudah berlalu' }}</a></p>
        @forelse ($groups as $month => $items)
            <section class="mt-10">
                <h2 class="border-b border-line pb-3 text-2xl font-extrabold tracking-tight">{{ $month }}</h2>
                <ol class="divide-y divide-line">
                    @foreach ($items as $event)
                        <li class="grid gap-2 py-5 sm:grid-cols-[7rem_1fr]">
                            <p class="font-semibold tabular-nums text-primary">
                                {{ $event->starts_on->translatedFormat('D, j M') }}
                                @if ($event->ends_on && ! $event->ends_on->equalTo($event->starts_on))<span class="block text-sm font-normal text-ink-soft">s.d. {{ $event->ends_on->translatedFormat('j M') }}</span>@endif
                            </p>
                            <div>
                                <h3 class="font-bold">{{ $event->title }}</h3>
                                <p class="text-sm text-ink-soft">{{ collect([\App\Models\WebsiteEvent::CATEGORIES[$event->category] ?? null, $event->time_text, $event->location])->filter()->implode(', ') }}</p>
                                @if ($event->description)<p class="mt-2 max-w-2xl">{{ $event->description }}</p>@endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @empty
            <p class="mt-10 text-ink-soft">{{ $past ? 'Belum ada agenda yang tercatat.' : 'Belum ada agenda mendatang. Agenda baru diumumkan di halaman ini.' }}</p>
        @endforelse
    </div>
@endsection
