{{-- Surat izin keluar asrama (A5 potret). --}}
@extends('pdf.layouts.document', ['compact' => true, 'margin' => '10mm 12mm 14mm 12mm', 'title' => 'Surat izin '.$token])

@section('content')
    <div class="doc-title" style="margin-top: 4px;">Surat Izin Keluar Asrama</div>
    <div class="doc-number">Kode izin: <span class="bold" style="letter-spacing: 1px;">{{ $token }}</span></div>

    <p style="margin: 0 0 6px;">Pembina asrama menerangkan bahwa santri berikut diizinkan keluar lingkungan asrama:</p>

    <table class="kv" style="margin-left: 10px;">
        <tr><td class="k" style="width: 92px;">Nama santri</td><td class="sep">:</td><td class="bold">{{ $pass->student->name }}</td></tr>
        <tr><td class="k">NIS</td><td class="sep">:</td><td>{{ $pass->student->nis }}</td></tr>
        <tr><td class="k">Rombel</td><td class="sep">:</td><td>{{ $classroom ?? '-' }}</td></tr>
        <tr><td class="k">Keluar mulai</td><td class="sep">:</td><td>{{ $pass->departure_date->translatedFormat('l, j F Y') }}</td></tr>
        <tr><td class="k">Batas kembali</td><td class="sep">:</td><td class="bold">{{ $pass->expected_return_date->translatedFormat('l, j F Y') }}</td></tr>
        <tr><td class="k">Keperluan</td><td class="sep">:</td><td>{{ $pass->reason }}</td></tr>
        <tr><td class="k">Dijemput oleh</td><td class="sep">:</td><td>{{ $pass->pickup_name }}@if($pass->pickup_relation) ({{ $pass->pickup_relation }})@endif</td></tr>
    </table>

    <div class="box small muted" style="margin-top: 8px;">
        Petugas gerbang mencocokkan kode di atas pada menu Izin Pulang Asrama saat santri keluar dan kembali.
        Surat ini tidak berlaku setelah batas kembali.
    </div>

    <div class="right" style="margin-top: 10px;">{{ $kop['city'] ? $kop['city'].', ' : '' }}{{ $pass->created_at?->timezone('Asia/Makassar')->translatedFormat('j F Y') }}</div>
    <table style="width: 100%; margin-top: 4px; page-break-inside: avoid;" class="center">
        <tr>
            <td style="width: 33%;">Santri / Wali,<div style="height: 42px;"></div><span class="bold" style="text-decoration: underline;">{{ $pass->pickup_name }}</span></td>
            <td style="width: 34%;">Petugas Gerbang,<div style="height: 42px;"></div>(........................)</td>
            <td style="width: 33%;">Pembina Asrama,<div style="height: 42px;"></div><span class="bold" style="text-decoration: underline;">{{ $pass->recorder->name ?? '(........................)' }}</span></td>
        </tr>
    </table>
@endsection
