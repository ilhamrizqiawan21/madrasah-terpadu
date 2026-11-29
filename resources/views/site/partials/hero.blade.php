{{-- Pembuka penuh layar. $hero: blok hero; $today (opsional): tampilkan penunjuk waktu salat; $h1: judul sebagai h1;
     $compact: halaman dalam (lebih pendek). Tanpa foto, latar memakai malam hijau bermotif. --}}
@php
    $hero = \App\Support\Website\Blocks::withDefaults(['type' => 'hero'] + $hero);
    $photo = \App\Services\Website\SiteContent::imageUrl($hero['image'] ?? null);
    $compact = $compact ?? false;
    $withPrayer = isset($today) && ! $compact;
@endphp
<section @class(['relative isolate flex overflow-hidden bg-night text-white',
    'min-h-[92svh] items-end lg:min-h-[100svh]' => ! $compact,
    'min-h-[26rem] items-end lg:min-h-[32rem]' => $compact,
    'motif' => ! $photo])>
    @if ($photo)
        <img src="{{ $photo }}" alt="" width="1920" height="1280" fetchpriority="high" class="hero-photo absolute inset-0 -z-20 size-full object-cover">
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[linear-gradient(90deg,rgb(3_16_11/0.86)_0%,rgb(3_16_11/0.55)_45%,rgb(3_16_11/0.15)_100%)]"></div>
        <div aria-hidden="true" class="absolute inset-x-0 bottom-0 -z-10 h-2/3 bg-gradient-to-t from-night via-night/60 to-transparent"></div>
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-night/30 lg:hidden"></div>
    @endif

    <div @class(['mx-auto grid w-full max-w-7xl gap-10 px-5 lg:px-8',
        'pb-12 pt-32 lg:grid-cols-[1.25fr_0.75fr] lg:items-end lg:gap-16 lg:pb-20' => $withPrayer,
        'pb-12 pt-32 lg:pb-16' => ! $withPrayer])>
        <div class="hero-rise max-w-3xl">
            @if (! $compact)
                <p lang="ar" dir="rtl" class="text-left font-arabic text-2xl text-gold sm:text-3xl">بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ</p>
            @endif
            @if ($h1 ?? true)
                <h1 @class(['mt-5 font-extrabold tracking-[-0.035em] text-balance',
                    'text-[clamp(2.7rem,6.6vw,5.6rem)] leading-[0.98]' => ! $compact,
                    'text-[clamp(2.2rem,4.6vw,3.6rem)] leading-[1.04]' => $compact])>{{ $hero['title'] }}</h1>
            @else
                <h2 class="mt-5 text-[clamp(2.2rem,4.6vw,3.6rem)] font-extrabold leading-[1.04] tracking-[-0.03em] text-balance">{{ $hero['title'] }}</h2>
            @endif
            @if (! empty($hero['subtitle']))
                <p @class(['mt-6 max-w-[46ch] leading-relaxed text-white/85', 'text-lg sm:text-xl' => ! $compact, 'text-lg' => $compact])>{{ $hero['subtitle'] }}</p>
            @endif
            @if (! empty($hero['button_text']) && ! empty($hero['button_url']))
                <div class="mt-9 flex flex-wrap gap-3">
                    <a href="{{ \App\Services\Website\SiteContent::siteUrl($hero['button_url']) }}" class="inline-flex items-center rounded-full bg-gold px-6 py-3.5 font-semibold text-night transition hover:brightness-105">{{ $hero['button_text'] }}</a>
                    @if (! $compact && ($site['whatsapp_url'] ?? null) && ! str_contains($hero['button_url'], 'wa.me'))
                        <a href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-full px-6 py-3.5 font-semibold text-white ring-1 ring-white/40 transition hover:bg-white/10"><svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 shrink-0" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35M12.05 21.5h-.01a9.4 9.4 0 0 1-4.8-1.32l-.34-.2-3.57.94.95-3.48-.22-.36a9.43 9.43 0 0 1-1.45-5.03c0-5.2 4.24-9.44 9.45-9.44 2.52 0 4.89.99 6.67 2.77a9.37 9.37 0 0 1 2.76 6.68c0 5.21-4.24 9.44-9.44 9.44m8.04-17.48A11.3 11.3 0 0 0 12.05.7C5.78.7.68 5.8.68 12.06c0 2 .52 3.96 1.52 5.68L.58 23.3l5.7-1.5a11.33 11.33 0 0 0 5.77 1.47h.01c6.26 0 11.36-5.1 11.36-11.37 0-3.03-1.18-5.89-3.33-8.03"/></svg>Tanya lewat WhatsApp</a>
                    @endif
                </div>
            @endif
        </div>

        @if ($withPrayer)
            <div class="w-full max-w-md justify-self-start lg:justify-self-end">
                @include('site.partials.prayer', ['today' => $today])
            </div>
        @endif
    </div>
</section>
