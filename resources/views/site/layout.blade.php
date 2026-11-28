@php
    $pageTitle = ($meta['title'] ?? null) ? $meta['title'].' — '.$site['name'] : $site['name'].($site['city'] ? ', '.$site['city'] : '');
    $description = $meta['description'] ?? $seo['description'] ?? null;
    $keywords = $meta['keywords'] ?? $seo['keywords'] ?? null;
    $current = '/'.ltrim(request()->path(), '/');
    $isActive = fn (string $url): bool => $url === '/' ? $current === '/' : str_starts_with($current, rtrim($url, '/'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
    @if ($description)<meta property="og:description" content="{{ $description }}">@endif
    @if (! empty($meta['image']))<meta property="og:image" content="{{ url($meta['image']) }}">@endif
    <meta name="theme-color" content="{{ $site['primary'] }}">
    <link rel="icon" href="{{ $site['logo_url'] ?? '/favicon.ico' }}">
    <style>:root { --site-primary: {{ $site['primary'] }}; }</style>
    @vite('resources/css/site.css')
    @if ($seo['analytics'])
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $seo['analytics'] }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ $seo['analytics'] }}');</script>
    @endif
</head>
<body class="bg-paper font-sans text-ink">
    <a href="#isi" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">Lewati ke isi</a>

    <header class="relative border-b border-line bg-white">
        <div class="mx-auto flex max-w-6xl items-center gap-4 px-5 py-3 lg:px-8">
            <a href="/" class="flex min-w-0 items-center gap-3">
                @if ($site['logo_url'])
                    <img src="{{ $site['logo_url'] }}" alt="" width="44" height="44" class="size-11 shrink-0 rounded-full object-cover">
                @else
                    <span aria-hidden="true" class="arch-sm grid size-11 shrink-0 place-items-center bg-primary text-sm font-bold text-white">{{ \Illuminate\Support\Str::of($site['name'])->explode(' ')->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('') }}</span>
                @endif
                <span class="min-w-0 leading-tight">
                    <span class="block truncate font-bold tracking-tight">{{ $site['name'] }}</span>
                    @if ($site['city'])<span class="block truncate text-sm text-ink-soft">{{ $site['city'] }}</span>@endif
                </span>
            </a>

            <nav aria-label="Menu utama" class="ml-auto hidden items-center gap-1 lg:flex">
                @foreach ($menu as $item)
                    @if ($item['children'])
                        <details class="group relative">
                            <summary class="flex cursor-pointer list-none items-center gap-1 rounded-md px-3 py-2 text-[0.95rem] font-medium hover:bg-primary-soft">
                                {{ $item['label'] }}
                                <svg aria-hidden="true" class="size-3.5 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor"><path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4Z"/></svg>
                            </summary>
                            <div class="absolute left-0 top-full z-20 mt-1 min-w-52 rounded-lg border border-line bg-white p-1 shadow-lg">
                                @foreach ($item['children'] as $child)
                                    <a href="{{ $child['url'] }}" @if ($child['new_tab']) target="_blank" rel="noopener" @endif class="block rounded-md px-3 py-2 text-sm hover:bg-primary-soft">{{ $child['label'] }}</a>
                                @endforeach
                            </div>
                        </details>
                    @else
                        <a href="{{ $item['url'] }}" @if ($item['new_tab']) target="_blank" rel="noopener" @endif
                           @if ($isActive($item['url'])) aria-current="page" @endif
                           class="rounded-md px-3 py-2 text-[0.95rem] font-medium hover:bg-primary-soft aria-[current=page]:text-primary aria-[current=page]:underline aria-[current=page]:decoration-brass aria-[current=page]:decoration-2 aria-[current=page]:underline-offset-8">{{ $item['label'] }}</a>
                    @endif
                @endforeach
            </nav>

            @auth
                <a href="{{ route('dashboard') }}" class="ml-auto hidden rounded-md border border-primary px-4 py-2 text-sm font-semibold text-primary hover:bg-primary-soft sm:inline-flex lg:ml-3">Buka aplikasi</a>
            @else
                <a href="{{ route('login') }}" class="ml-auto hidden rounded-md border border-primary px-4 py-2 text-sm font-semibold text-primary hover:bg-primary-soft sm:inline-flex lg:ml-3">Masuk</a>
            @endauth

            <details class="group lg:hidden">
                <summary class="ml-auto flex cursor-pointer list-none items-center gap-2 rounded-md border border-line px-3 py-2 text-sm font-medium" aria-label="Buka menu">
                    Menu
                </summary>
                <div class="absolute inset-x-0 z-30 mt-3 border-y border-line bg-white px-5 py-3 shadow-lg">
                    <nav aria-label="Menu utama (ponsel)" class="grid gap-1">
                        @foreach ($menu as $item)
                            <a href="{{ $item['url'] }}" class="rounded-md px-3 py-2.5 font-medium hover:bg-primary-soft">{{ $item['label'] }}</a>
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['url'] }}" class="rounded-md py-2 pl-7 pr-3 text-sm text-ink-soft hover:bg-primary-soft">{{ $child['label'] }}</a>
                            @endforeach
                        @endforeach
                        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="mt-2 rounded-md bg-primary px-3 py-2.5 text-center font-semibold text-white">{{ auth()->check() ? 'Buka aplikasi' : 'Masuk ke aplikasi' }}</a>
                    </nav>
                </div>
            </details>
        </div>
    </header>

    <main id="isi">
        @yield('content')
    </main>

    <footer class="mt-24 bg-primary-deep text-white">
        <div class="mx-auto grid max-w-6xl gap-10 px-5 py-14 md:grid-cols-[1.4fr_1fr_1fr] lg:px-8">
            <div>
                <p class="text-lg font-bold">{{ $site['name'] }}</p>
                @if ($site['units'])<p class="mt-1 text-white/75">{{ \Illuminate\Support\Arr::join($site['units'], ', ', ' dan ') }}</p>@endif
                @if ($site['address'])<p class="mt-5 max-w-sm text-white/85">{{ $site['address'] }}</p>@endif
            </div>
            <div>
                <p class="font-semibold">Hubungi kami</p>
                <ul class="mt-3 space-y-2 text-white/85">
                    @if ($site['whatsapp_url'])<li><a class="underline-offset-4 hover:underline" href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener">WhatsApp {{ $site['phone'] }}</a></li>
                    @elseif ($site['phone'])<li><a class="underline-offset-4 hover:underline" href="tel:{{ $site['phone'] }}">{{ $site['phone'] }}</a></li>@endif
                    @if ($site['email'])<li><a class="break-all underline-offset-4 hover:underline" href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a></li>@endif
                </ul>
            </div>
            <div>
                <p class="font-semibold">Tautan</p>
                <ul class="mt-3 space-y-2 text-white/85">
                    @foreach (array_slice($menu, 0, 5) as $item)<li><a class="underline-offset-4 hover:underline" href="{{ $item['url'] }}">{{ $item['label'] }}</a></li>@endforeach
                    @foreach ($policies as $policy)<li><a class="underline-offset-4 hover:underline" href="{{ $policy['url'] }}">{{ $policy['label'] }}</a></li>@endforeach
                    <li><a class="underline-offset-4 hover:underline" href="{{ route('login') }}">Masuk ke aplikasi sekolah</a></li>
                </ul>
            </div>
        </div>
        <div class="border-t border-white/15">
            <p class="mx-auto max-w-6xl px-5 py-5 text-sm text-white/70 lg:px-8">© {{ now()->year }} {{ $site['foundation'] }}</p>
        </div>
    </footer>
</body>
</html>
