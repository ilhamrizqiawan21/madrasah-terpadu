@extends('site.layout', ['immersive' => true])

@section('content')
    @php
        $img = fn (?string $path) => \App\Services\Website\SiteContent::imageUrl($path);
        $size = fn (int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : max(1, (int) round($bytes / 1024)).' KB';
        $heroBlock = ($blocks[0]['type'] ?? null) === 'hero' ? $blocks[0] : [
            'title' => $site['name'],
            'subtitle' => $site['units'] ? \Illuminate\Support\Arr::join($site['units'], ', ', ' dan ').($site['city'] ? ' di '.$site['city'] : '').'.' : '',
            'image' => '', 'button_text' => $site['whatsapp_url'] ? 'Hubungi kami' : '', 'button_url' => $site['whatsapp_url'] ?? '',
        ];
        $lead = $posts->first();
    @endphp

    @include('site.partials.hero', ['hero' => $heroBlock, 'today' => $today, 'h1' => true])

    @if ($facts)
        <section aria-label="Sekolah dalam angka" class="border-b border-line bg-white">
            <dl class="mx-auto grid max-w-7xl grid-cols-2 gap-y-6 px-5 py-8 sm:flex sm:flex-wrap sm:items-center sm:gap-x-14 lg:px-8">
                @foreach ($facts as $fact)
                    <div class="flex items-baseline gap-2.5">
                        <dt class="order-2 text-ink-soft">{{ $fact['label'] }}</dt>
                        <dd class="order-1 text-3xl font-extrabold tabular-nums tracking-tight text-primary">{{ number_format($fact['value'], 0, ',', '.') }}</dd>
                    </div>
                @endforeach
                <p class="col-span-2 text-sm text-ink-soft sm:ml-auto">Data per {{ now()->translatedFormat('j F Y') }}, dari sistem sekolah.</p>
            </dl>
        </section>
    @endif

    @if ($ppdbWaves->isNotEmpty())
        <section aria-labelledby="ppdb-judul" class="mx-auto max-w-7xl px-5 pt-16 lg:px-8 lg:pt-20">
            <div class="motif relative overflow-hidden rounded-[1.75rem] bg-night p-7 text-white sm:p-10">
                <div class="grid gap-8 lg:grid-cols-[1fr_1.1fr] lg:items-center">
                    <div>
                        <p class="text-sm font-semibold text-gold">Pendaftaran dibuka</p>
                        <h2 id="ppdb-judul" class="mt-2 text-[clamp(1.9rem,3.6vw,2.8rem)] font-extrabold leading-[1.06] tracking-[-0.03em]">Penerimaan Siswa Baru</h2>
                        <p class="mt-3 max-w-md text-white/80">Daftar online dari rumah, lalu selesaikan biaya formulir di kantor sekolah.</p>
                        <div class="mt-6 flex flex-wrap items-center gap-4">
                            <a href="{{ route('site.ppdb.create') }}" class="inline-flex items-center justify-center rounded-full bg-gold px-5 py-3 font-semibold text-night transition hover:brightness-105">Daftar sekarang</a>
                            <a href="{{ route('site.ppdb.index') }}" class="font-semibold text-white/90 hover:text-white hover:underline">Syarat dan alur</a>
                        </div>
                    </div>
                    <ul class="grid gap-3">
                        @foreach ($ppdbWaves->take(4) as $wave)
                            <li class="rounded-2xl bg-white/8 p-5 ring-1 ring-white/12">
                                <p class="font-semibold">{{ $wave->unit->name }}, {{ $wave->name }}</p>
                                <p class="mt-1 text-sm text-white/75">
                                    Tahun ajaran {{ $wave->academicYear->name }}.
                                    @include('site.ppdb.partials.wave-dates', ['wave' => $wave])
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>
    @endif

    @if (! empty($androidApp))
        <section aria-labelledby="aplikasi-judul" class="mx-auto max-w-7xl px-5 pt-16 lg:px-8 lg:pt-20">
            <div class="flex flex-col gap-6 rounded-[1.75rem] bg-primary-soft p-7 sm:p-10 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-start gap-5">
                    <img src="{{ asset('favicon-512.png') }}" alt="" width="64" height="64" class="size-16 shrink-0 rounded-2xl shadow-sm">
                    <div>
                        <h2 id="aplikasi-judul" class="text-2xl font-extrabold tracking-tight sm:text-3xl">Aplikasi Android</h2>
                        <p class="mt-2 max-w-xl text-ink-soft">Tagihan, presensi, dan pengumuman sekolah langsung dari ponsel. Masuk dengan akun yang sama seperti di situs ini.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4 lg:shrink-0">
                    <a href="{{ route('site.app.download') }}" class="inline-flex items-center justify-center rounded-full bg-primary px-5 py-3 font-semibold text-white transition hover:brightness-110">Unduh APK v{{ $androidApp['version'] }}</a>
                    <a href="{{ route('site.app') }}" class="font-semibold text-primary hover:underline">Cara memasang</a>
                </div>
            </div>
        </section>
    @endif

    @include('site.partials.blocks', ['blocks' => $blocks, 'skipFirstHero' => true])

    @if ($posts->isNotEmpty() || $events->isNotEmpty())
        <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 class="text-[clamp(2rem,4vw,3.1rem)] font-extrabold leading-[1.06] tracking-[-0.03em]">Kabar dan agenda</h2>
                <div class="flex gap-5 text-sm font-semibold">
                    @if ($posts->isNotEmpty())<a href="{{ route('site.posts') }}" class="text-primary hover:underline">Semua berita</a>@endif
                    @if ($events->isNotEmpty())<a href="{{ route('site.events') }}" class="text-primary hover:underline">Semua agenda</a>@endif
                </div>
            </div>

            <div class="mt-10 grid gap-8 lg:grid-cols-[1.5fr_1fr]">
                @if ($lead)
                    <div class="grid gap-6">
                        <article class="group relative isolate overflow-hidden rounded-[1.75rem] bg-night">
                            @if ($lead->cover_path)
                                <img src="{{ $img($lead->cover_path) }}" alt="" width="960" height="640" loading="lazy" class="absolute inset-0 -z-10 size-full object-cover transition duration-700 ease-out group-hover:scale-[1.03]">
                            @endif
                            <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-t from-night via-night/50 to-transparent"></div>
                            <div class="flex min-h-[26rem] flex-col justify-end p-7 text-white sm:p-10">
                                <p class="text-sm text-white/80"><span class="font-semibold text-gold">{{ \App\Models\WebsitePost::CATEGORIES[$lead->category] ?? '' }}</span>, {{ $lead->published_at?->translatedFormat('j F Y') }}</p>
                                <h3 class="mt-2 max-w-2xl text-[clamp(1.5rem,2.6vw,2.2rem)] font-bold leading-tight tracking-tight text-balance">
                                    <a href="{{ route('site.post', $lead->slug) }}" class="after:absolute after:inset-0">{{ $lead->title }}</a>
                                </h3>
                                <p class="mt-3 max-w-xl text-white/80">{{ \App\Support\Website\Markdown::excerpt($lead->body, 150) }}</p>
                            </div>
                        </article>
                        @if ($posts->count() > 1)
                            <div class="grid gap-6 sm:grid-cols-3">
                                @foreach ($posts->slice(1) as $post)
                                    @include('site.partials.post-card', ['post' => $post, 'compact' => true])
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if ($events->isNotEmpty())
                    <div class="rounded-[1.75rem] bg-white p-6 ring-1 ring-line sm:p-8">
                        <h3 class="text-lg font-bold">Agenda terdekat</h3>
                        <ol class="mt-5 divide-y divide-line">
                            @foreach ($events as $event)
                                <li class="flex gap-5 py-4 first:pt-0 last:pb-0">
                                    <div class="grid w-16 shrink-0 place-items-center rounded-2xl bg-primary-soft py-2.5 text-center">
                                        <span class="text-2xl font-extrabold leading-none tabular-nums text-primary">{{ $event->starts_on->format('j') }}</span>
                                        <span class="mt-1 text-xs font-medium text-ink-soft">{{ $event->starts_on->translatedFormat('M') }}</span>
                                    </div>
                                    <div class="min-w-0 pt-0.5">
                                        <p class="text-xs font-semibold text-gold-ink">{{ \App\Models\WebsiteEvent::CATEGORIES[$event->category] ?? '' }}</p>
                                        <h4 class="mt-0.5 font-bold leading-snug">{{ $event->title }}</h4>
                                        <p class="mt-1 text-sm text-ink-soft">
                                            {{ collect([$event->ends_on && ! $event->ends_on->equalTo($event->starts_on) ? 'sampai '.$event->ends_on->translatedFormat('j F') : null, $event->time_text, $event->location])->filter()->implode(', ') }}
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if ($photos->count() >= 3)
        <section class="pt-24 lg:pt-32" aria-labelledby="galeri-judul" data-rail-section>
            <div class="mx-auto flex max-w-7xl flex-wrap items-end justify-between gap-4 px-5 lg:px-8">
                <h2 id="galeri-judul" class="text-[clamp(2rem,4vw,3.1rem)] font-extrabold leading-[1.06] tracking-[-0.03em]">Dari kegiatan kami</h2>
                <div class="flex items-center gap-3">
                    <a href="{{ route('site.gallery') }}" class="mr-2 text-sm font-semibold text-primary hover:underline">Buka galeri</a>
                    <button type="button" data-rail-prev aria-label="Foto sebelumnya" class="grid size-11 place-items-center rounded-full ring-1 ring-line transition hover:bg-white"><svg aria-hidden="true" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
                    <button type="button" data-rail-next aria-label="Foto berikutnya" class="grid size-11 place-items-center rounded-full ring-1 ring-line transition hover:bg-white"><svg aria-hidden="true" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
                </div>
            </div>
            <ul data-rail class="rail mt-10 flex gap-5 overflow-x-auto scroll-smooth scroll-px-5 px-5 pb-2 lg:scroll-px-[max(2rem,calc((100vw-80rem)/2+2rem))] lg:px-[max(2rem,calc((100vw-80rem)/2+2rem))]">
                @foreach ($photos as $photo)
                    <li class="w-[78vw] max-w-[26rem] shrink-0 sm:w-[22rem]">
                        <figure>
                            <img src="{{ $img($photo->image_path) }}" alt="{{ $photo->title }}" width="520" height="650" loading="lazy" class="arch-tall aspect-[4/5] w-full object-cover">
                            <figcaption class="mt-3 font-medium">{{ $photo->title }}</figcaption>
                        </figure>
                    </li>
                @endforeach
            </ul>
        </section>
        <script>
            (function () {
                var s = document.querySelector('[data-rail-section]'); if (!s) return;
                var rail = s.querySelector('[data-rail]'), step = function () { return rail.firstElementChild ? rail.firstElementChild.getBoundingClientRect().width + 20 : 300; };
                s.querySelector('[data-rail-prev]').addEventListener('click', function () { rail.scrollBy({ left: -step(), behavior: 'smooth' }); });
                s.querySelector('[data-rail-next]').addEventListener('click', function () { rail.scrollBy({ left: step(), behavior: 'smooth' }); });
            })();
        </script>
    @endif

    @if ($downloads->isNotEmpty())
        <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
            <div class="grid gap-10 lg:grid-cols-[0.8fr_1.2fr]">
                <div>
                    <h2 class="text-[clamp(2rem,4vw,3.1rem)] font-extrabold leading-[1.06] tracking-[-0.03em]">Berkas untuk wali</h2>
                    <p class="mt-4 max-w-md text-lg text-ink-soft">Kalender akademik, surat edaran, dan dokumen pendaftaran yang bisa diunduh langsung.</p>
                    <a href="{{ route('site.downloads') }}" class="mt-6 inline-flex text-sm font-semibold text-primary hover:underline">Semua berkas</a>
                </div>
                <ul class="divide-y divide-line border-y border-line">
                    @foreach ($downloads as $file)
                        <li>
                            <a href="{{ route('site.download', $file) }}" class="group flex items-center gap-5 py-5">
                                <span aria-hidden="true" class="grid size-12 shrink-0 place-items-center rounded-2xl bg-primary-soft text-xs font-bold text-primary">{{ strtoupper(pathinfo($file->file_name, PATHINFO_EXTENSION)) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold group-hover:text-primary">{{ $file->title }}</span>
                                    <span class="block text-sm text-ink-soft">{{ \App\Models\WebsiteDownload::CATEGORIES[$file->category] ?? '' }}, {{ $size($file->file_size) }}</span>
                                </span>
                                <span class="shrink-0 rounded-full px-4 py-2 text-sm font-semibold text-primary ring-1 ring-primary/30 transition group-hover:bg-primary group-hover:text-white">Unduh</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
@endsection
