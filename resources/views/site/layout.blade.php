@php
    $pageTitle = ($meta['title'] ?? null) ? $meta['title'].' | '.$site['name'] : $site['name'].($site['city'] ? ', '.$site['city'] : '');
    $description = $meta['description'] ?? $seo['description'] ?? null;
    $keywords = $meta['keywords'] ?? $seo['keywords'] ?? null;
    $current = '/'.ltrim(request()->path(), '/');
    $isActive = fn (string $url): bool => $url === '/' ? $current === '/' : ($url !== '#' && str_starts_with($current, rtrim($url, '/')));
    $immersive = $immersive ?? true;
    $initials = \Illuminate\Support\Str::of($site['name'])->explode(' ')->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
    $appUrl = auth()->check() ? route('dashboard') : route('login');
    $appLabel = auth()->check() ? 'Buka aplikasi' : 'Masuk';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $pageTitle }}</title>
    @if ($description)<meta name="description" content="{{ $description }}">@endif
    @if ($keywords)<meta name="keywords" content="{{ $keywords }}">@endif
    @if ($seo['google'])<meta name="google-site-verification" content="{{ $seo['google'] }}">@endif
    @if ($seo['bing'])<meta name="msvalidate.01" content="{{ $seo['bing'] }}">@endif
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ $site['name'] }}">
    <meta property="og:title" content="{{ $meta['title'] ?? $site['name'] }}">
    <meta property="og:type" content="{{ $meta['type'] ?? 'website' }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="id_ID">
    @if ($description)<meta property="og:description" content="{{ $description }}">@endif
    @if (! empty($meta['image']))<meta property="og:image" content="{{ url($meta['image']) }}">@endif
    <meta name="theme-color" content="{{ $site['primary'] }}">
    <link rel="icon" href="{{ $site['logo_url'] ?? '/favicon.ico' }}">
    <style>:root { --site-primary: {{ $site['primary'] }}; }</style>
    {{ \Illuminate\Support\Facades\Vite::fonts(['amiri']) }}
    @vite('resources/css/site.css')
    @if ($seo['analytics'])
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $seo['analytics'] }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ $seo['analytics'] }}');</script>
    @endif
</head>
<body class="bg-paper font-sans text-ink">
    <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-ink">Lewati ke isi</a>

    <header data-site-header data-immersive="{{ $immersive ? 'true' : 'false' }}"
            @class(['site-header z-50 transition-[background-color,box-shadow,color] duration-300',
                'fixed inset-x-0 top-0' => $immersive,
                'sticky top-0 border-b border-line bg-white/95 backdrop-blur' => ! $immersive])>
        <div class="mx-auto flex h-[4.5rem] max-w-7xl items-center gap-4 px-5 lg:px-8">
            <a href="/" class="flex min-w-0 items-center gap-3">
                @if ($site['logo_url'])
                    <img src="{{ $site['logo_url'] }}" alt="" width="44" height="44" class="size-11 shrink-0 rounded-full bg-white object-cover ring-1 ring-black/5">
                @else
                    <span aria-hidden="true" class="arch grid size-11 shrink-0 place-items-center bg-primary text-sm font-bold text-white">{{ $initials }}</span>
                @endif
                <span class="min-w-0 leading-tight">
                    <span class="block truncate text-[0.95rem] font-bold tracking-tight">{{ $site['name'] }}</span>
                    @if ($site['city'])<span class="block truncate text-[0.8rem] opacity-70">{{ $site['city'] }}</span>@endif
                </span>
            </a>

            <nav aria-label="Menu utama" class="ml-auto hidden items-center gap-0.5 lg:flex">
                @foreach ($menu as $item)
                    @if ($item['children'])
                        <details class="group relative">
                            <summary class="nav-link flex cursor-pointer list-none items-center gap-1 rounded-full px-3.5 py-2 text-[0.92rem] font-medium hover:bg-primary-soft">
                                {{ $item['label'] }}
                                <svg aria-hidden="true" class="size-3.5 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4Z"/></svg>
                            </summary>
                            <div class="absolute left-0 top-full z-20 mt-2 min-w-56 rounded-xl border border-line bg-white p-1.5 text-ink shadow-xl">
                                @foreach ($item['children'] as $child)
                                    <a href="{{ $child['url'] }}" @if ($child['new_tab']) target="_blank" rel="noopener" @endif class="block rounded-lg px-3 py-2 text-sm hover:bg-primary-soft">{{ $child['label'] }}</a>
                                @endforeach
                            </div>
                        </details>
                    @else
                        <a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif @if ($isActive($item['url'])) aria-current="page" @endif
                           class="nav-link relative rounded-full px-3.5 py-2 text-[0.92rem] font-medium hover:bg-primary-soft aria-[current=page]:after:absolute aria-[current=page]:after:inset-x-3.5 aria-[current=page]:after:-bottom-0.5 aria-[current=page]:after:h-0.5 aria-[current=page]:after:rounded-full aria-[current=page]:after:bg-gold">{{ $item['label'] }}</a>
                    @endif
                @endforeach
            </nav>

            <div class="ml-auto flex items-center gap-2 lg:ml-3">
                @if ($site['whatsapp_url'])
                    <a href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener" class="hidden rounded-full bg-gold px-4 py-2 text-sm font-semibold text-night transition hover:brightness-105 md:inline-flex">Hubungi kami</a>
                @endif
                <a href="{{ $appUrl }}" class="btn-outline-header hidden rounded-full border border-primary/40 px-4 py-2 text-sm font-semibold text-primary transition hover:bg-primary-soft sm:inline-flex">{{ $appLabel }}</a>

                <details class="group lg:hidden" data-mobile-menu>
                    <summary class="grid size-11 cursor-pointer list-none place-items-center rounded-full border border-current/25" aria-label="Buka menu">
                        <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 group-open:hidden" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
                        <svg aria-hidden="true" viewBox="0 0 24 24" class="hidden size-5 group-open:block" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </summary>
                    <div class="fixed inset-x-0 top-[4.5rem] bottom-0 z-40 overflow-y-auto bg-white px-5 pb-10 pt-4 text-ink">
                        <nav aria-label="Menu utama (ponsel)" class="grid divide-y divide-line">
                            @foreach ($menu as $item)
                                <a href="{{ $item['url'] }}" class="py-4 text-lg font-semibold">{{ $item['label'] }}</a>
                                @foreach ($item['children'] as $child)
                                    <a href="{{ $child['url'] }}" class="py-3 pl-5 text-ink-soft">{{ $child['label'] }}</a>
                                @endforeach
                            @endforeach
                        </nav>
                        <div class="mt-6 grid gap-3">
                            @if ($site['whatsapp_url'])<a href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener" class="rounded-full bg-gold px-4 py-3.5 text-center font-semibold text-night">Hubungi kami lewat WhatsApp</a>@endif
                            <a href="{{ $appUrl }}" class="rounded-full border border-primary px-4 py-3.5 text-center font-semibold text-primary">{{ $appLabel }} ke aplikasi sekolah</a>
                        </div>
                    </div>
                </details>
            </div>
        </div>
    </header>

    <main id="isi">
        @yield('content')
    </main>

    <footer class="motif relative mt-28 bg-night text-white">
        <div class="mx-auto max-w-7xl px-5 pb-10 pt-16 lg:px-8">
            <div class="grid gap-12 lg:grid-cols-[1.3fr_1fr_1fr_1fr]">
                <div>
                    <p class="text-2xl font-bold tracking-tight">{{ $site['name'] }}</p>
                    @if ($site['units'])<p class="mt-2 text-white/70">{{ \Illuminate\Support\Arr::join($site['units'], ', ', ' dan ') }}</p>@endif
                    <p lang="ar" dir="rtl" class="mt-6 text-left font-arabic text-2xl text-gold">بَارَكَ اللهُ فِيكُمْ</p>
                </div>
                <div>
                    <p class="text-sm font-semibold text-gold">Alamat</p>
                    @if ($site['address'])<p class="mt-3 leading-relaxed text-white/85">{{ $site['address'] }}</p>@endif
                    @if ($site['city'])<p class="mt-1 text-white/85">{{ $site['city'] }}</p>@endif
                </div>
                <div>
                    <p class="text-sm font-semibold text-gold">Kontak</p>
                    <ul class="mt-3 space-y-2.5 text-white/85">
                        @if ($site['whatsapp_url'])<li><a class="hover:text-white hover:underline" href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener">WhatsApp {{ $site['phone'] }}</a></li>
                        @elseif ($site['phone'])<li><a class="hover:text-white hover:underline" href="tel:{{ $site['phone'] }}">{{ $site['phone'] }}</a></li>@endif
                        @if ($site['email'])<li><a class="break-all hover:text-white hover:underline" href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a></li>@endif
                    </ul>
                </div>
                <div>
                    <p class="text-sm font-semibold text-gold">Tautan</p>
                    <ul class="mt-3 space-y-2.5 text-white/85">
                        @foreach (array_slice($menu, 0, 6) as $item)<li><a class="hover:text-white hover:underline" href="{{ $item['url'] }}">{{ $item['label'] }}</a></li>@endforeach
                        <li><a class="hover:text-white hover:underline" href="{{ $appUrl }}">Aplikasi sekolah</a></li>
                    </ul>
                </div>
            </div>
            <div class="mt-14 flex flex-col gap-3 border-t border-white/12 pt-6 text-sm text-white/60 md:flex-row md:items-center md:justify-between">
                <p>© {{ now()->year }} {{ $site['foundation'] }}</p>
                @if ($policies)
                    <ul class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($policies as $policy)<li><a class="hover:text-white hover:underline" href="{{ $policy['url'] }}">{{ $policy['label'] }}</a></li>@endforeach
                    </ul>
                @endif
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var header = document.querySelector('[data-site-header]');
            if (header && header.dataset.immersive === 'true') {
                var onScroll = function () { header.dataset.scrolled = window.scrollY > 24 ? 'true' : 'false'; };
                onScroll();
                window.addEventListener('scroll', onScroll, { passive: true });
            }
            var menu = document.querySelector('[data-mobile-menu]');
            if (menu) {
                menu.addEventListener('toggle', function () {
                    document.documentElement.style.overflow = menu.open ? 'hidden' : '';
                    if (header) header.dataset.scrolled = menu.open ? 'true' : (window.scrollY > 24 ? 'true' : 'false');
                });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
            }
        })();
    </script>
</body>
</html>
