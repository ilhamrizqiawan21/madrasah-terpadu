{{-- Contoh dokumen untuk memeriksa kop surat (Pengaturan > Kop Surat). --}}
@extends('pdf.layouts.document')

@section('content')
    <div class="doc-title">Surat Keterangan</div>
    <div class="doc-number">Nomor: 001/SK/{{ \Carbon\CarbonImmutable::now('Asia/Makassar')->format('m/Y') }}</div>

    <p>Yang bertanda tangan di bawah ini, {{ $kop['signer_title'] }}, menerangkan bahwa:</p>
    <table class="kv" style="margin: 6px 0 10px 18px;">
        <tr><td class="k">Nama</td><td class="sep">:</td><td class="bold">Contoh Nama Siswa</td></tr>
        <tr><td class="k">NIS / NISN</td><td class="sep">:</td><td>12345 / 0012345678</td></tr>
        <tr><td class="k">Kelas</td><td class="sep">:</td><td>6-A</td></tr>
    </table>
    <p>adalah benar siswa {{ $kop['unit_name'] }} pada tahun ajaran berjalan. Dokumen ini adalah contoh untuk memeriksa tampilan kop surat, ukuran huruf, dan blok tanda tangan sebelum dipakai di laporan, surat, dan kuitansi.</p>

    @include('pdf.partials.signature', ['kop' => $kop])
@endsection
