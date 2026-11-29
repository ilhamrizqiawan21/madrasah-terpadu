{{-- Penampil blok halaman (App\Support\Website\Blocks). $blocks: list blok; $skipFirstHero: blok pembuka pertama sudah
     dirender sebagai hero penuh oleh halaman pemanggil. --}}
@php
    $img = fn (?string $path) => \App\Services\Website\SiteContent::imageUrl($path);
    $md = fn (?string $text) => \App\Support\Website\Markdown::toHtml($text);
    $skipFirstHero = $skipFirstHero ?? false;
    $initialsOf = fn (string $name) => \Illuminate\Support\Str::of($name)->explode(' ')->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
@endphp
@foreach ($blocks as $i => $b)
    @continue($skipFirstHero && $i === 0 && $b['type'] === 'hero')
    @php $b = \App\Support\Website\Blocks::withDefaults($b); @endphp
    @switch($b['type'])
        @case('hero')
            @include('site.partials.hero', ['hero' => $b, 'h1' => false, 'compact' => true])
            @break

        @case('programs')
            @php $items = collect([1, 2, 3])->map(fn ($n) => ['name' => $b["item{$n}_name"] ?? '', 'meta' => $b["item{$n}_meta"] ?? '', 'text' => $b["item{$n}_text"] ?? '', 'image' => $b["item{$n}_image"] ?? '', 'url' => $b["item{$n}_url"] ?? ''])->filter(fn ($it) => $it['name'] !== '')->values(); @endphp
            <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
                <div class="max-w-2xl">
                    @if ($b['title'])<h2 class="text-[clamp(2rem,4vw,3.1rem)] font-extrabold leading-[1.06] tracking-[-0.03em] text-balance">{{ $b['title'] }}</h2>@endif
                    @if ($b['subtitle'])<p class="mt-4 text-lg leading-relaxed text-ink-soft">{{ $b['subtitle'] }}</p>@endif
                </div>
                <div class="mt-12 grid gap-6 md:grid-cols-3 md:gap-5 lg:gap-8">
                    @foreach ($items as $k => $it)
                        <article @class(['group relative flex flex-col', 'md:translate-y-10' => $k === 1])>
                            <div class="arch-tall relative aspect-[3/4] overflow-hidden bg-primary-soft">
                                @if ($it['image'])
                                    <img src="{{ $img($it['image']) }}" alt="" width="600" height="800" loading="lazy" class="size-full object-cover transition duration-700 ease-out group-hover:scale-[1.04]">
                                @else
                                    <div aria-hidden="true" class="motif size-full bg-primary"></div>
                                @endif
                                <div aria-hidden="true" class="absolute inset-x-0 bottom-0 h-1/2 bg-gradient-to-t from-night/85 to-transparent"></div>
                                <div class="absolute inset-x-0 bottom-0 p-6 text-white">
                                    @if ($it['meta'])<p class="text-sm font-medium text-gold">{{ $it['meta'] }}</p>@endif
                                    <h3 class="mt-1 text-2xl font-bold tracking-tight">
                                        @if ($it['url'])<a href="{{ \App\Services\Website\SiteContent::siteUrl($it['url']) }}" class="after:absolute after:inset-0">{{ $it['name'] }}</a>@else{{ $it['name'] }}@endif
                                    </h3>
                                </div>
                            </div>
                            @if ($it['text'])<p class="mt-5 leading-relaxed text-ink-soft">{{ $it['text'] }}</p>@endif
                        </article>
                    @endforeach
                </div>
            </section>
            @break

        @case('schedule')
            @php $rows = collect(preg_split('/\r?\n/', (string) $b['items']))->map(fn ($l) => array_map('trim', explode('|', $l, 2)))->filter(fn ($p) => ($p[0] ?? '') !== '')->values(); @endphp
            <section class="motif relative mt-24 overflow-hidden bg-night py-20 text-white lg:mt-32 lg:py-28">
                <div class="mx-auto max-w-7xl px-5 lg:px-8">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                        <div class="max-w-xl">
                            @if ($b['title'])<h2 class="text-[clamp(2rem,4vw,3.1rem)] font-extrabold leading-[1.06] tracking-[-0.03em] text-balance">{{ $b['title'] }}</h2>@endif
                            @if ($b['subtitle'])<p class="mt-4 text-lg text-white/75">{{ $b['subtitle'] }}</p>@endif
                        </div>
                    </div>
                    <ol class="rail -mx-5 mt-12 flex gap-0 overflow-x-auto scroll-px-5 px-5 pb-2 lg:mx-0 lg:grid lg:overflow-visible lg:px-0" style="grid-template-columns: repeat({{ max(1, $rows->count()) }}, minmax(0, 1fr));">
                        @foreach ($rows as $r)
                            <li class="relative min-w-[11rem] shrink-0 border-t border-white/20 pr-6 pt-6 lg:min-w-0">
                                <span aria-hidden="true" class="absolute -top-[5px] left-0 size-2.5 rotate-45 bg-gold"></span>
                                <p class="text-2xl font-bold tabular-nums tracking-tight text-gold">{{ $r[0] }}</p>
                                <p class="mt-2 leading-snug text-white/90">{{ $r[1] ?? '' }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>
            @break

        @case('two_col')
            <section @class(['mx-auto grid max-w-7xl items-center gap-12 px-5 pt-24 lg:gap-20 lg:px-8 lg:pt-32', 'md:grid-cols-2' => $b['image']])>
                <div @class(['md:order-2' => $b['image'] && $b['image_side'] === 'left', 'max-w-3xl' => ! $b['image']])>
                    @if ($b['title'])<h2 class="text-[clamp(1.9rem,3.6vw,2.8rem)] font-extrabold leading-[1.08] tracking-[-0.03em] text-balance">{{ $b['title'] }}</h2>@endif
                    <div class="prose-site mt-6">{!! $md($b['text']) !!}</div>
                </div>
                @if ($b['image'])
                    <img src="{{ $img($b['image']) }}" alt="" width="720" height="860" loading="lazy" class="arch-tall aspect-[5/6] w-full object-cover">
                @endif
            </section>
            @break

        @case('vision_mission')
            <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
                <div class="grid gap-12 rounded-[2rem] bg-white p-8 ring-1 ring-line sm:p-12 lg:grid-cols-[1fr_1.1fr] lg:gap-16 lg:p-16">
                    <div>
                        <h2 class="text-sm font-semibold text-gold-ink">Visi</h2>
                        <p class="mt-4 text-[clamp(1.5rem,2.6vw,2.1rem)] font-bold leading-snug tracking-tight text-balance">{{ $b['vision'] }}</p>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-gold-ink">Misi</h2>
                        <ol class="mt-4 divide-y divide-line">
                            @foreach (array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $b['missions'])))) as $n => $mission)
                                <li class="flex gap-5 py-4 first:pt-1"><span class="w-6 shrink-0 text-lg font-bold tabular-nums text-primary">{{ $n + 1 }}</span><span class="leading-relaxed">{{ ltrim($mission, '-•* ') }}</span></li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </section>
            @break

        @case('panel')
            <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
                <div class="relative isolate overflow-hidden rounded-[2rem] bg-night">
                    @if ($b['image'])
                        <img src="{{ $img($b['image']) }}" alt="" width="1400" height="700" loading="lazy" class="absolute inset-0 -z-10 size-full object-cover">
                        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-t from-night via-night/55 to-night/10"></div>
                    @endif
                    <div @class(['flex min-h-[26rem] flex-col justify-end p-8 text-white sm:p-14', 'items-center text-center' => $b['align'] === 'center'])>
                        @if ($b['title'])<h2 class="max-w-3xl text-[clamp(1.9rem,3.6vw,2.9rem)] font-extrabold leading-[1.08] tracking-[-0.03em] text-balance">{{ $b['title'] }}</h2>@endif
                        @if ($b['text'])<div class="prose-site prose-invert mt-4 max-w-2xl text-lg">{!! $md($b['text']) !!}</div>@endif
                    </div>
                </div>
            </section>
            @break

        @case('cta')
            <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
                <div class="motif relative overflow-hidden rounded-[2rem] bg-primary px-8 py-14 text-white sm:px-14 lg:py-20">
                    <div class="relative flex flex-col gap-8 lg:flex-row lg:items-end lg:justify-between">
                        <div class="max-w-2xl">
                            <h2 class="text-[clamp(1.9rem,3.6vw,2.9rem)] font-extrabold leading-[1.08] tracking-[-0.03em] text-balance">{{ $b['title'] }}</h2>
                            @if ($b['subtitle'])<p class="mt-4 text-lg text-white/85">{{ $b['subtitle'] }}</p>@endif
                        </div>
                        @if ($b['button_text'] && $b['button_url'])
                            <a href="{{ \App\Services\Website\SiteContent::siteUrl($b['button_url']) }}" class="inline-flex shrink-0 justify-center rounded-full bg-gold px-7 py-4 font-semibold text-night transition hover:brightness-105">{{ $b['button_text'] }}</a>
                        @endif
                    </div>
                </div>
            </section>
            @break

        @case('divider')
            <div aria-hidden="true" class="mx-auto flex max-w-7xl items-center gap-4 px-5 pt-20 lg:px-8"><span class="h-px flex-1 bg-line"></span><span class="size-2 rotate-45 bg-gold"></span><span class="h-px flex-1 bg-line"></span></div>
            @break

        @case('heading')
            <div class="mx-auto max-w-7xl px-5 pt-16 lg:px-8">
                @if ($b['level'] === 'h3')
                    <h3 id="{{ \Illuminate\Support\Str::slug($b['text']) }}" class="max-w-3xl scroll-mt-28 text-2xl font-bold tracking-tight">{{ $b['text'] }}</h3>
                @else
                    <h2 id="{{ \Illuminate\Support\Str::slug($b['text']) }}" class="max-w-3xl scroll-mt-28 text-[clamp(1.7rem,3vw,2.3rem)] font-extrabold leading-tight tracking-[-0.025em]">{{ $b['text'] }}</h2>
                @endif
            </div>
            @break

        @case('paragraph')
            <div class="mx-auto max-w-7xl px-5 pt-6 lg:px-8"><div class="prose-site max-w-3xl">{!! $md($b['text']) !!}</div></div>
            @break

        @case('image')
            @if ($b['image'])
                <figure class="mx-auto max-w-7xl px-5 pt-12 lg:px-8">
                    <img src="{{ $img($b['image']) }}" alt="{{ $b['caption'] }}" width="1400" height="900" loading="lazy" class="w-full rounded-[1.5rem] object-cover">
                    @if ($b['caption'])<figcaption class="mt-3 text-sm text-ink-soft">{{ $b['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break

        @case('button')
            @if ($b['text'] && $b['url'])
                <div class="mx-auto max-w-7xl px-5 pt-8 lg:px-8">
                    <a href="{{ \App\Services\Website\SiteContent::siteUrl($b['url']) }}" @if (str_starts_with($b['url'], 'http')) target="_blank" rel="noopener" @endif class="inline-flex rounded-full bg-primary px-6 py-3.5 font-semibold text-white transition hover:bg-primary-deep">{{ $b['text'] }}</a>
                </div>
            @endif
            @break

        @case('welcome')
            <section class="mx-auto max-w-7xl px-5 pt-24 lg:px-8 lg:pt-32">
                <div class="grid gap-10 lg:grid-cols-[22rem_1fr] lg:gap-20">
                    <div class="flex items-end gap-5 lg:block">
                        @if ($b['photo'])
                            <img src="{{ $img($b['photo']) }}" alt="{{ $b['name'] }}" width="440" height="560" loading="lazy" class="arch aspect-[4/5] w-36 object-cover lg:w-full">
                        @else
                            <div aria-hidden="true" class="arch motif grid aspect-[4/5] w-32 place-items-center bg-primary text-4xl font-extrabold text-white lg:w-56 lg:text-6xl">{{ $initialsOf($b['name']) }}</div>
                        @endif
                        <div class="lg:mt-6">
                            <p class="text-lg font-bold">{{ $b['name'] }}</p>
                            @if ($b['role'])<p class="text-ink-soft">{{ $b['role'] }}</p>@endif
                        </div>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-gold-ink">Sambutan</h2>
                        <p lang="ar" dir="rtl" class="mt-5 text-left font-arabic text-3xl leading-loose text-primary">السَّلَامُ عَلَيْكُمْ وَرَحْمَةُ اللهِ وَبَرَكَاتُهُ</p>
                        <div class="prose-site mt-5 max-w-[62ch] [&>p:first-child]:text-[clamp(1.3rem,2.2vw,1.65rem)] [&>p:first-child]:font-semibold [&>p:first-child]:leading-snug [&>p:first-child]:tracking-tight">{!! $md($b['message']) !!}</div>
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
            <section class="mx-auto max-w-7xl px-5 pt-16 lg:px-8">
                <div @class(['grid overflow-hidden rounded-[2rem] bg-white ring-1 ring-line', 'lg:grid-cols-[0.85fr_1.15fr]' => $b['map_url']])>
                    <dl @class(['gap-7 p-8 sm:p-12', 'space-y-7' => $b['map_url'], 'grid sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr] lg:items-start' => ! $b['map_url']])>
                        @if ($b['address'])<div><dt class="text-sm font-semibold text-gold-ink">Alamat</dt><dd class="mt-2 whitespace-pre-line text-lg leading-relaxed">{{ $b['address'] }}</dd></div>@endif
                        @if ($b['phone'])<div><dt class="text-sm font-semibold text-gold-ink">Telepon</dt><dd class="mt-2 text-lg"><a class="hover:text-primary hover:underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $b['phone']) }}">{{ $b['phone'] }}</a></dd></div>@endif
                        @if ($b['email'])<div><dt class="text-sm font-semibold text-gold-ink">Email</dt><dd class="mt-2 break-all text-lg"><a class="hover:text-primary hover:underline" href="mailto:{{ $b['email'] }}">{{ $b['email'] }}</a></dd></div>@endif
                        @if ($site['whatsapp_url'] ?? null)<div class="sm:col-span-2 lg:col-span-full"><a href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener" class="inline-flex rounded-full bg-primary px-6 py-3.5 font-semibold text-white transition hover:bg-primary-deep">Kirim pesan WhatsApp</a></div>@endif
                    </dl>
                    @if ($b['map_url'])
                        <iframe src="{{ $b['map_url'] }}" title="Peta lokasi" loading="lazy" referrerpolicy="no-referrer-when-downgrade" class="min-h-80 size-full"></iframe>
                    @endif
                </div>
            </section>
            @break
    @endswitch
@endforeach
