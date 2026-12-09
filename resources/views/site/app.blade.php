@extends('site.layout')

@section('content')
    @php
        $size = number_format($release['size'] / 1048576, 1, ',', '.').' MB';
        $host = parse_url(url('/'), PHP_URL_HOST);
    @endphp
    @include('site.partials.page-head', ['title' => 'Aplikasi Android', 'lead' => 'Aplikasi resmi sekolah untuk wali, siswa, dan guru. Isinya sama dengan aplikasi di situs ini, dengan akun yang sama.'])

    <div class="mx-auto grid max-w-7xl gap-12 px-5 pt-12 lg:grid-cols-[1fr_0.9fr] lg:px-8">
        <div>
            <div class="flex items-center gap-5">
                <img src="{{ asset('favicon-512.png') }}" alt="" width="72" height="72" class="size-18 shrink-0 rounded-2xl shadow-sm">
                <div>
                    <p class="text-xl font-bold">{{ $site['name'] }}</p>
                    <p class="text-ink-soft">Versi {{ $release['version'] }}, {{ $size }}, Android {{ $release['min_android'] }} ke atas</p>
                </div>
            </div>
            <a href="{{ route('site.app.download') }}" class="mt-8 inline-flex items-center justify-center rounded-full bg-primary px-6 py-3.5 font-semibold text-white transition hover:brightness-110">Unduh APK v{{ $release['version'] }}</a>
            <p class="mt-3 text-sm text-ink-soft">Diperbarui {{ $release['updated_at']->translatedFormat('j F Y') }}. Pengguna iPhone: buka situs ini di Safari, lalu pilih Bagikan, Tambahkan ke Layar Utama.</p>

            <h2 class="mt-14 text-2xl font-extrabold tracking-tight">Cara memasang</h2>
            <ol class="mt-5 list-decimal space-y-3 pl-5 leading-relaxed marker:font-semibold marker:text-primary">
                <li>Ketuk tombol unduh di atas. Bila Chrome memperingatkan bahwa berkas bisa berbahaya, pilih <strong>Tetap unduh</strong>.</li>
                <li>Buka berkas dari notifikasi unduhan atau aplikasi Berkas.</li>
                <li>Android meminta izin <strong>Instal aplikasi tidak dikenal</strong>. Izinkan hanya untuk peramban yang Anda pakai mengunduh, lalu kembali dan ketuk <strong>Instal</strong>.</li>
                <li>Setelah terpasang, matikan lagi izin tersebut di Setelan, Aplikasi, peramban Anda, Instal aplikasi tidak dikenal.</li>
                <li>Buka aplikasi <strong>Madrasah Terpadu</strong> dan masuk dengan akun yang diberikan sekolah.</li>
            </ol>
        </div>

        <aside class="h-fit rounded-[1.5rem] border border-line bg-white p-6 sm:p-8">
            <h2 class="text-lg font-bold">Pastikan berkasnya asli</h2>
            <ul class="mt-4 space-y-3 text-sm leading-relaxed text-ink-soft">
                <li>Unduh hanya dari halaman ini di <strong class="text-ink">{{ $host }}</strong>. Jangan memasang APK kiriman WhatsApp atau grup, meskipun namanya sama.</li>
                <li>Sekolah tidak pernah meminta kata sandi, kode OTP, atau transfer lewat pesan pribadi.</li>
                <li>Pembaruan aplikasi hanya terpasang bila ditandatangani dengan kunci sekolah yang sama. Android menolak APK palsu yang mencoba menimpa aplikasi ini.</li>
            </ul>
            <dl class="mt-6 space-y-4 border-t border-line pt-5 text-sm">
                <div>
                    <dt class="font-semibold">Nama paket</dt>
                    <dd class="mt-1 font-mono text-ink-soft">{{ $release['package'] }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">SHA-256 berkas APK</dt>
                    <dd class="mt-1 break-all font-mono text-xs text-ink-soft">{{ $release['sha256'] }}</dd>
                </div>
                @if ($release['cert_sha256'])
                    <div>
                        <dt class="font-semibold">Sidik jari sertifikat penandatangan</dt>
                        <dd class="mt-1 break-all font-mono text-xs text-ink-soft">{{ $release['cert_sha256'] }}</dd>
                    </div>
                @endif
            </dl>
        </aside>
    </div>
@endsection
