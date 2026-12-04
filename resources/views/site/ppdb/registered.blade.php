@extends('site.layout')

@section('content')
    @include('site.partials.page-head', ['title' => 'Pendaftaran terkirim', 'parent' => ['url' => '/ppdb', 'label' => 'PPDB']])

    <div class="mx-auto grid max-w-5xl gap-10 px-5 pt-12 lg:grid-cols-[1fr_18rem] lg:px-8">
        <div>
            <div class="rounded-2xl bg-white p-6 ring-1 ring-line sm:p-8">
                <p class="text-ink-soft">Nomor pendaftaran {{ $result['name'] }}</p>
                <p class="mt-1 text-4xl font-extrabold tracking-tight tabular-nums text-primary">{{ $result['registration_number'] }}</p>
                <p class="mt-3 text-ink-soft">{{ $result['unit'] }}, {{ $result['wave'] }}</p>
                <p class="mt-3 text-sm text-ink-soft">{{ ($result['flow'] ?? 'legacy') === 'staged' ? 'Persyaratan terbuka setelah diterima dan uang pangkal lunas.' : (($result['documents'] ?? 0) > 0 ? $result['documents'].' berkas persyaratan diterima. Bawa dokumen aslinya saat daftar ulang.' : 'Berkas persyaratan diserahkan saat daftar ulang.') }}</p>
                <p class="mt-5 rounded-xl bg-primary-soft p-4 text-sm">Catat atau foto nomor ini. Nomor ini dipakai untuk membayar formulir dan mengecek hasil seleksi.</p>
            </div>

            @if (! empty($result['account']))
                <div class="mt-6 rounded-2xl bg-white p-6 ring-1 ring-line sm:p-8">
                    <h2 class="text-xl font-bold">Akun portal orang tua</h2>
                    @if ($result['account']['password'] !== null)
                        <p class="mt-2 text-ink-soft">Akun sudah dibuat. Masuk di <a href="{{ route('login') }}" class="font-semibold text-primary hover:underline">halaman login</a> memakai data berikut.</p>
                        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div><dt class="text-sm text-ink-soft">Nama pengguna</dt><dd class="font-mono text-lg font-semibold">{{ $result['account']['username'] }}</dd></div>
                            <div><dt class="text-sm text-ink-soft">Kata sandi</dt><dd class="font-mono text-lg font-semibold">{{ $result['account']['password'] }}</dd></div>
                        </dl>
                        <p class="mt-4 rounded-xl bg-primary-soft p-4 text-sm">Kata sandi hanya tampil sekali di halaman ini. Foto atau catat sekarang. Bila hilang, minta panitia mengatur ulang.</p>
                    @else
                        <p class="mt-2 text-ink-soft">Nomor HP <span class="font-semibold tabular-nums">{{ $result['account']['username'] }}</span> sudah punya akun. Masuk memakai kata sandi akun tersebut.</p>
                    @endif
                </div>
            @endif

            @if (! empty($result['student_account']))
                <div class="mt-6 rounded-2xl bg-white p-6 ring-1 ring-line sm:p-8">
                    <h2 class="text-xl font-bold">Akun calon siswa</h2>
                    <p class="mt-2 text-ink-soft">Calon siswa masuk di <a href="{{ route('login') }}" class="font-semibold text-primary hover:underline">halaman login</a> untuk melihat status pendaftaran. Setelah diterima, akun yang sama menjadi akun siswa.</p>
                    <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div><dt class="text-sm text-ink-soft">Nama pengguna</dt><dd class="font-mono text-lg font-semibold">{{ $result['student_account']['username'] }}</dd></div>
                        <div><dt class="text-sm text-ink-soft">Kata sandi</dt><dd class="font-mono text-lg font-semibold">{{ $result['student_account']['password'] }}</dd></div>
                    </dl>
                    <p class="mt-4 rounded-xl bg-primary-soft p-4 text-sm">Kata sandi hanya tampil sekali di halaman ini. Foto atau catat sekarang. Bila hilang, minta panitia mengatur ulang.</p>
                </div>
            @endif

            @if ($errors->has('ppdb'))
                <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first('ppdb') }}</div>
            @endif

            <h2 class="mt-10 text-xl font-bold">Langkah berikutnya</h2>
            <ol class="mt-4 grid gap-3">
                @if (! $result['paid'])
                    <li class="flex gap-3">
                        <span aria-hidden="true" class="font-bold tabular-nums text-primary">1.</span>
                        <div class="grid gap-3">
                            <span>Bayar biaya formulir <strong class="tabular-nums">Rp {{ number_format($result['form_fee'], 0, ',', '.') }}</strong> di kantor sekolah dengan menyebut nomor pendaftaran{{ $online_payment_enabled && $result['form_fee'] > 0 ? ', atau bayar online sekarang.' : '.' }}</span>
                            @if ($online_payment_enabled && $result['form_fee'] > 0)
                                <form method="POST" action="{{ route('site.ppdb.pay') }}">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-[2.75rem] items-center justify-center rounded-full bg-primary px-6 text-sm font-semibold text-white transition hover:bg-primary-deep">Bayar sekarang</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @else
                    <li class="flex gap-3"><span aria-hidden="true" class="font-bold tabular-nums text-primary">1.</span><span>Biaya formulir telah lunas.</span></li>
                @endif
                @if (($result['flow'] ?? 'legacy') === 'staged')
                    <li class="flex gap-3"><span aria-hidden="true" class="font-bold tabular-nums text-primary">2.</span><span>Masuk ke <a href="{{ route('login') }}" class="font-semibold text-primary hover:underline">akun calon siswa</a> dan pilih sesi seleksi setelah formulir lunas.</span></li>
                    <li class="flex gap-3"><span aria-hidden="true" class="font-bold tabular-nums text-primary">3.</span><span>Pantau pengumuman penerimaan di portal calon siswa. Setelah diterima, lanjutkan pembayaran uang pangkal.</span></li>
                @else
                <li class="flex gap-3"><span aria-hidden="true" class="font-bold tabular-nums text-primary">2.</span><span>Tunggu kabar panitia lewat nomor HP orang tua untuk jadwal seleksi.</span></li>
                <li class="flex gap-3"><span aria-hidden="true" class="font-bold tabular-nums text-primary">3.</span><span>Cek hasil seleksi di halaman <a href="{{ route('site.ppdb.check') }}" class="font-semibold text-primary hover:underline">cek status pendaftaran</a>.</span></li>
                @endif
            </ol>
        </div>

        <aside>@include('site.ppdb.partials.contact')</aside>
    </div>
@endsection
