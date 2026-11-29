{{-- Kepala halaman dalam: pita malam bermotif di bawah header melayang. --}}
<section class="motif relative overflow-hidden bg-night text-white">
    <div class="mx-auto max-w-7xl px-5 pb-14 pt-36 lg:px-8 lg:pb-20 lg:pt-44">
        <nav aria-label="Lokasi halaman" class="text-sm text-white/65">
            <a href="{{ \App\Services\Website\SiteContent::siteUrl('/') }}" class="hover:text-white hover:underline">Beranda</a>
            @isset($parent)<span aria-hidden="true" class="mx-1.5">/</span><a href="{{ \App\Services\Website\SiteContent::siteUrl($parent['url']) }}" class="hover:text-white hover:underline">{{ $parent['label'] }}</a>@endisset
        </nav>
        <h1 class="mt-4 max-w-4xl text-[clamp(2.2rem,4.8vw,3.8rem)] font-extrabold leading-[1.04] tracking-[-0.03em] text-balance">{{ $title }}</h1>
        @isset($lead)<p class="mt-5 max-w-2xl text-lg leading-relaxed text-white/80">{{ $lead }}</p>@endisset
    </div>
</section>
