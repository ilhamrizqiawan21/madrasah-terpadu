{{-- Penampil blok halaman (App\Support\Website\Blocks). $blocks: list blok; $headingFirst: blok pembuka pertama memakai h1. --}}
@php
    $img = fn (?string $path) => \App\Services\Website\SiteContent::imageUrl($path);
    $md = fn (?string $text) => \App\Support\Website\Markdown::toHtml($text);
@endphp
@foreach ($blocks as $i => $b)
    @switch($b['type'])
        @case('hero')
            <section class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-12 lg:grid-cols-[1.15fr_0.85fr] lg:gap-16 lg:px-8 lg:py-20">
                <div>
                    @if (($headingFirst ?? true) && $i === 0)
                        <h1 class="text-[clamp(2.4rem,5.2vw,4.2rem)] font-bold leading-[1.04] tracking-[-0.025em] text-balance">{{ $b['title'] }}</h1>
                    @else
                        <h2 class="text-[clamp(2rem,4vw,3.2rem)] font-bold leading-[1.08] tracking-tight text-balance">{{ $b['title'] }}</h2>
                    @endif
                    @if ($b['subtitle'])<p class="mt-6 max-w-xl text-lg leading-relaxed text-ink-soft">{{ $b['subtitle'] }}</p>@endif
                    @if ($b['button_text'] && $b['button_url'])
                        <a href="{{ $b['button_url'] }}" class="mt-8 inline-flex rounded-md bg-primary px-5 py-3 font-semibold text-white hover:bg-primary-deep">{{ $b['button_text'] }}</a>
                    @endif
                </div>
                @if ($b['image'])
                    <img src="{{ $img($b['image']) }}" alt="" width="720" height="900" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif
                         class="arch aspect-[4/5] w-full max-w-md justify-self-center object-cover lg:justify-self-end">
                @endif
            </section>
            @if ($i === 0 && isset($today))
                @include('site.partials.today')
            @endif
            @break

        @case('two_col')
            <section class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-14 md:grid-cols-2 lg:gap-16 lg:px-8">
                <div @class(['md:order-2' => $b['image_side'] === 'left'])>
                    @if ($b['title'])<h2 class="text-3xl font-bold leading-tight tracking-tight">{{ $b['title'] }}</h2>@endif
                    <div class="prose-site mt-5">{!! $md($b['text']) !!}</div>
                </div>
                @if ($b['image'])
                    <img src="{{ $img($b['image']) }}" alt="" width="720" height="540" loading="lazy" class="aspect-[4/3] w-full rounded-lg object-cover">
                @endif
            </section>
            @break

        @case('vision_mission')
            <section class="mx-auto grid max-w-6xl gap-10 px-5 py-14 md:grid-cols-[0.9fr_1.1fr] lg:gap-16 lg:px-8">
                <div>
                    <h2 class="text-sm font-semibold text-primary">Visi</h2>
                    <p class="mt-3 text-2xl font-semibold leading-snug tracking-tight text-balance">{{ $b['vision'] }}</p>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-primary">Misi</h2>
                    <ol class="mt-3 divide-y divide-line border-y border-line">
                        @foreach (array_filter(array_map('trim', preg_split('/\r?\n/', (string) $b['missions']))) as $n => $mission)
                            <li class="flex gap-4 py-3.5"><span class="w-6 shrink-0 font-semibold tabular-nums text-primary">{{ $loop->iteration }}</span><span>{{ ltrim($mission, '-•* ') }}</span></li>
                        @endforeach
                    </ol>
                </div>
            </section>
            @break

        @case('panel')
            <section class="mx-auto max-w-6xl px-5 py-8 lg:px-8">
                <div class="relative isolate overflow-hidden rounded-xl bg-primary-deep">
                    @if ($b['image'])
                        <img src="{{ $img($b['image']) }}" alt="" width="1200" height="560" loading="lazy" class="absolute inset-0 -z-10 size-full object-cover">
                        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-t from-black/75 via-black/40 to-black/10"></div>
                    @endif
                    <div @class(['flex min-h-[22rem] flex-col justify-end p-8 text-white sm:p-12', 'items-center text-center' => $b['align'] === 'center'])>
                        @if ($b['title'])<h2 class="max-w-2xl text-3xl font-bold leading-tight tracking-tight text-balance">{{ $b['title'] }}</h2>@endif
                        @if ($b['text'])<div class="mt-3 max-w-2xl text-lg text-white/90">{!! $md($b['text']) !!}</div>@endif
                    </div>
                </div>
            </section>
            @break

        @case('cta')
            <section class="mx-auto max-w-6xl px-5 py-8 lg:px-8">
                <div class="flex flex-col gap-6 rounded-xl bg-primary px-8 py-10 text-white sm:flex-row sm:items-center sm:justify-between sm:px-12">
                    <div>
                        <h2 class="text-2xl font-bold tracking-tight">{{ $b['title'] }}</h2>
                        @if ($b['subtitle'])<p class="mt-2 text-white/85">{{ $b['subtitle'] }}</p>@endif
                    </div>
                    @if ($b['button_text'] && $b['button_url'])
                        <a href="{{ $b['button_url'] }}" class="inline-flex shrink-0 justify-center rounded-md bg-white px-5 py-3 font-semibold text-primary-deep hover:bg-primary-soft">{{ $b['button_text'] }}</a>
                    @endif
                </div>
            </section>
            @break

        @case('divider')
            <hr class="mx-auto my-6 max-w-6xl border-line">
            @break

        @case('heading')
            <div class="mx-auto max-w-6xl px-5 pt-12 lg:px-8">
                @if ($b['level'] === 'h3')
                    <h3 class="text-2xl font-bold tracking-tight">{{ $b['text'] }}</h3>
                @else
                    <h2 class="text-3xl font-bold tracking-tight">{{ $b['text'] }}</h2>
                @endif
            </div>
            @break

        @case('paragraph')
            <div class="mx-auto max-w-6xl px-5 py-5 lg:px-8"><div class="prose-site max-w-3xl">{!! $md($b['text']) !!}</div></div>
            @break

        @case('image')
            @if ($b['image'])
                <figure class="mx-auto max-w-6xl px-5 py-6 lg:px-8">
                    <img src="{{ $img($b['image']) }}" alt="{{ $b['caption'] }}" width="1200" height="800" loading="lazy" class="w-full rounded-lg object-cover">
                    @if ($b['caption'])<figcaption class="mt-2 text-sm text-ink-soft">{{ $b['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break

        @case('button')
            @if ($b['text'] && $b['url'])
                <div class="mx-auto max-w-6xl px-5 py-4 lg:px-8">
                    <a href="{{ $b['url'] }}" class="inline-flex rounded-md bg-primary px-5 py-3 font-semibold text-white hover:bg-primary-deep">{{ $b['text'] }}</a>
                </div>
            @endif
            @break

        @case('welcome')
            <section class="mx-auto max-w-6xl px-5 py-16 lg:px-8">
                <div class="grid gap-10 md:grid-cols-[13rem_1fr] lg:gap-16">
                    <div>
                        @if ($b['photo'])
                            <img src="{{ $img($b['photo']) }}" alt="{{ $b['name'] }}" width="416" height="520" loading="lazy" class="arch aspect-[4/5] w-44 object-cover md:w-full">
                        @else
                            <div aria-hidden="true" class="arch grid aspect-[4/5] w-44 place-items-center bg-primary-soft text-5xl font-bold text-primary md:w-full">{{ \Illuminate\Support\Str::of($b['name'])->explode(' ')->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('') }}</div>
                        @endif
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-primary">Sambutan</h2>
                        <p lang="ar" dir="rtl" class="mt-4 text-right font-arabic text-2xl text-ink-soft md:text-left">السَّلَامُ عَلَيْكُمْ وَرَحْمَةُ اللهِ وَبَرَكَاتُهُ</p>
                        <div class="prose-site mt-4 max-w-2xl [&>p:first-child]:text-xl [&>p:first-child]:leading-relaxed">{!! $md($b['message']) !!}</div>
                        <p class="mt-6 font-bold">{{ $b['name'] }}</p>
                        @if ($b['role'])<p class="text-ink-soft">{{ $b['role'] }}</p>@endif
                    </div>
                </div>
            </section>
            @break

        @case('contact')
            @php
                // Kosong = pakai Pengaturan > Identitas Sekolah, agar kontak hanya diubah di satu tempat.
                $b['address'] = $b['address'] ?: ($site['address'] ?? '');
                $b['phone'] = $b['phone'] ?: ($site['phone'] ?? '');
                $b['email'] = $b['email'] ?: ($site['email'] ?? '');
            @endphp
            <section class="mx-auto grid max-w-6xl gap-10 px-5 py-14 md:grid-cols-[0.8fr_1.2fr] lg:px-8">
                <dl class="space-y-5">
                    @if ($b['address'])<div><dt class="text-sm font-semibold text-primary">Alamat</dt><dd class="mt-1 whitespace-pre-line">{{ $b['address'] }}</dd></div>@endif
                    @if ($b['phone'])<div><dt class="text-sm font-semibold text-primary">Telepon</dt><dd class="mt-1"><a class="underline-offset-4 hover:underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $b['phone']) }}">{{ $b['phone'] }}</a></dd></div>@endif
                    @if ($b['email'])<div><dt class="text-sm font-semibold text-primary">Email</dt><dd class="mt-1 break-all"><a class="underline-offset-4 hover:underline" href="mailto:{{ $b['email'] }}">{{ $b['email'] }}</a></dd></div>@endif
                </dl>
                @if ($b['map_url'])
                    <iframe src="{{ $b['map_url'] }}" title="Peta lokasi" loading="lazy" referrerpolicy="no-referrer-when-downgrade" class="aspect-[4/3] w-full rounded-lg border border-line"></iframe>
                @endif
            </section>
            @break
    @endswitch
@endforeach
