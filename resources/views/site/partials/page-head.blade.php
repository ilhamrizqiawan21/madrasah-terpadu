<div class="mx-auto max-w-6xl px-5 pb-6 pt-12 lg:px-8 lg:pt-16">
    <nav aria-label="Lokasi halaman" class="text-sm text-ink-soft"><a href="/" class="hover:text-primary hover:underline">Beranda</a> <span aria-hidden="true">/</span> {{ $crumb ?? $title }}</nav>
    <h1 class="mt-3 max-w-3xl text-[clamp(2rem,4vw,3.1rem)] font-bold leading-[1.08] tracking-[-0.02em] text-balance">{{ $title }}</h1>
    @isset($lead)<p class="mt-4 max-w-2xl text-lg text-ink-soft">{{ $lead }}</p>@endisset
</div>
