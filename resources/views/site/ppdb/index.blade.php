@extends('site.layout')

@section('content')
    @php
        $open = $waves->filter(fn ($w) => $w->opens_on === null || ! $today->lt($w->opens_on));
        $upcoming = $waves->diff($open);
        $rupiah = fn (int $n) => $n === 0 ? 'Gratis' : 'Rp '.number_format($n, 0, ',', '.');
    @endphp

    @include('site.partials.page-head', [
        'title' => 'Penerimaan Peserta Didik Baru',
        'lead' => $open->isNotEmpty()
            ? 'Pendaftaran sedang dibuka. Isi formulir online, lalu selesaikan biaya formulir di kantor sekolah.'
            : 'Saat ini belum ada gelombang pendaftaran yang dibuka.',
    ])

    <div class="mx-auto grid max-w-7xl gap-10 px-5 pt-12 lg:grid-cols-[1fr_20rem] lg:px-8">
        <div class="grid content-start gap-10">
            @if ($open->isNotEmpty())
                <section aria-labelledby="ppdb-dibuka">
                    <h2 id="ppdb-dibuka" class="text-2xl font-bold tracking-tight">Gelombang yang dibuka</h2>
                    <ul class="mt-5 grid gap-5">
                        @foreach ($open as $wave)
                            <li class="rounded-2xl bg-white p-6 ring-1 ring-line sm:p-8">
                                <p class="text-sm font-semibold text-gold-ink">{{ $wave->unit->name }}</p>
                                <h3 class="mt-1 text-xl font-bold">{{ $wave->name }}</h3>
                                <p class="text-ink-soft">Tahun ajaran {{ $wave->academicYear->name }}</p>
                                <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <dt class="text-sm text-ink-soft">Masa pendaftaran</dt>
                                        <dd class="mt-0.5 font-semibold">@include('site.ppdb.partials.wave-dates', ['wave' => $wave])</dd>
                                    </div>
                                    <div>
                                        <dt class="text-sm text-ink-soft">Biaya formulir</dt>
                                        <dd class="mt-0.5 font-semibold tabular-nums">{{ $rupiah($wave->form_fee) }}</dd>
                                    </div>
                                    @if ($wave->requirementSlots() !== [])
                                        <div class="sm:col-span-2">
                                            <dt class="text-sm text-ink-soft">Berkas persyaratan (diunggah saat mendaftar atau dibawa saat daftar ulang)</dt>
                                            <dd class="mt-0.5">
                                                <ul class="list-disc space-y-1 pl-5">@foreach ($wave->requirementSlots() as $slot)<li>{{ $slot['label'] }}@if ($slot['required']) <span class="text-sm text-ink-soft">(wajib diunggah)</span>@endif</li>@endforeach</ul>
                                            </dd>
                                        </div>
                                    @endif
                                    @if ($wave->requirementNotes() !== [])
                                        <div class="sm:col-span-2">
                                            <dt class="text-sm text-ink-soft">Ketentuan pendaftaran</dt>
                                            <dd class="mt-0.5">
                                                <ul class="list-disc space-y-1 pl-5">@foreach ($wave->requirementNotes() as $note)<li>{{ $note }}</li>@endforeach</ul>
                                            </dd>
                                        </div>
                                    @endif
                                </dl>
                                <a href="{{ route('site.ppdb.create', ['gelombang' => $wave->id]) }}" class="mt-6 inline-flex items-center justify-center rounded-full bg-primary px-5 py-3 font-semibold text-white transition hover:bg-primary-deep">Daftar di gelombang ini</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($upcoming->isNotEmpty())
                <section aria-labelledby="ppdb-segera">
                    <h2 id="ppdb-segera" class="text-2xl font-bold tracking-tight">Segera dibuka</h2>
                    <ul class="mt-5 divide-y divide-line border-y border-line">
                        @foreach ($upcoming as $wave)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 py-4">
                                <span><span class="font-semibold">{{ $wave->unit->name }}, {{ $wave->name }}</span> <span class="text-ink-soft">({{ $wave->academicYear->name }})</span></span>
                                <span class="text-sm text-ink-soft">Dibuka {{ $wave->opens_on->translatedFormat('j F Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($waves->isEmpty())
                <p class="max-w-xl text-lg text-ink-soft">Informasi gelombang berikutnya akan diumumkan di halaman ini. Untuk pertanyaan, hubungi kontak di samping.</p>
            @endif

            <section aria-labelledby="ppdb-alur">
                <h2 id="ppdb-alur" class="text-2xl font-bold tracking-tight">Alur pendaftaran</h2>
                <ol class="mt-5 grid gap-4 sm:grid-cols-2">
                    @foreach ([
                        ['Isi formulir online', 'Data calon siswa dan orang tua. Simpan nomor pendaftaran yang muncul setelah formulir terkirim.'],
                        ['Bayar biaya formulir', 'Di kantor sekolah, dengan menyebut nomor pendaftaran.'],
                        ['Pilih jadwal tes dan wawancara', 'Masuk dengan akun calon siswa, lalu pilih salah satu jadwal yang tersedia.'],
                        ['Lihat pengumuman', 'Hasil seleksi tampil di akun calon siswa dan akun orang tua.'],
                        ['Bayar uang pangkal', 'Untuk yang diterima, dibayar lunas paling lambat satu bulan setelah pengumuman.'],
                        ['Lengkapi persyaratan', 'Isi data dan unggah berkas. Setelah diperiksa panitia, calon siswa resmi menjadi siswa.'],
                    ] as $i => [$title, $text])
                        <li class="flex gap-4 rounded-2xl bg-white p-5 ring-1 ring-line">
                            <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full bg-primary-soft font-bold tabular-nums text-primary">{{ $i + 1 }}</span>
                            <span>
                                <span class="block font-semibold">{{ $title }}</span>
                                <span class="mt-1 block text-sm text-ink-soft">{{ $text }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="grid content-start gap-5">
            <div class="rounded-2xl bg-white p-6 ring-1 ring-line">
                <h2 class="font-bold">Sudah mendaftar?</h2>
                <p class="mt-2 text-sm text-ink-soft">Lihat status administrasi dan hasil seleksi.</p>
                <a href="{{ route('site.ppdb.check') }}" class="mt-4 inline-flex rounded-full border border-primary px-4 py-2 text-sm font-semibold text-primary transition hover:bg-primary-soft">Cek status pendaftaran</a>
            </div>
            @include('site.ppdb.partials.contact')
        </aside>
    </div>
@endsection
