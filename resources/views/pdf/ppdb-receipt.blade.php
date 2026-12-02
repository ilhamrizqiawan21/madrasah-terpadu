{{-- Kuitansi biaya formulir PPDB (A5 lanskap). --}}
@extends('pdf.layouts.document', ['compact' => true, 'margin' => '9mm 11mm 13mm 11mm', 'title' => 'Kuitansi PPDB '.$a->registration_number])

@section('content')
    <table style="width: 100%; margin-bottom: 6px;">
        <tr>
            <td>
                <span style="font-size: 12.5px; font-weight: bold; letter-spacing: 0.4px;">KUITANSI BIAYA FORMULIR PPDB</span>
                <span class="badge badge-ok" style="margin-left: 6px;">LUNAS</span>
            </td>
            <td class="right"><span class="muted">No.</span> <span class="bold">{{ $a->registration_number }}</span></td>
        </tr>
    </table>
    <div class="small muted" style="margin-bottom: 6px;">Panitia Penerimaan Peserta Didik Baru · {{ $a->unit->name }}</div>

    <table class="kv">
        <tr><td class="k" style="width: 110px;">Tanggal bayar</td><td class="sep">:</td><td>{{ $paidAt->translatedFormat('j F Y, H.i') }} WITA</td></tr>
        <tr><td class="k">Nama calon siswa</td><td class="sep">:</td><td class="bold">{{ $a->name }}</td></tr>
        <tr><td class="k">No. pendaftaran</td><td class="sep">:</td><td>{{ $a->registration_number }}</td></tr>
        <tr><td class="k">Gelombang</td><td class="sep">:</td><td>{{ $a->wave->name }} · {{ $a->wave->academicYear->name }}</td></tr>
        <tr><td class="k">Uraian</td><td class="sep">:</td><td>Biaya pendaftaran / formulir PPDB</td></tr>
    </table>

    <table style="width: 100%; margin-top: 8px;">
        <tr>
            <td style="width: 38%;"><div class="box" style="border: 1.4px solid #12372a; font-size: 14px; font-weight: bold; text-align: center;">Rp {{ number_format($a->fee_amount, 0, ',', '.') }}</div></td>
            <td style="padding-left: 10px;" class="muted"><em>Terbilang: {{ $words }}</em></td>
        </tr>
    </table>

    <table style="width: 100%; margin-top: 10px; page-break-inside: avoid;" class="center">
        <tr>
            <td style="width: 50%;">Penyetor,<div style="height: 40px;"></div>(..............................)</td>
            <td style="width: 50%;">{{ $kop['city'] ? $kop['city'].', ' : '' }}{{ $paidAt->translatedFormat('j F Y') }}<br>Petugas Kasir PPDB,<div style="height: 28px;"></div><span class="bold" style="text-decoration: underline;">{{ $a->feeReceiver?->name ?? ($a->fee_paid_at !== null ? 'Midtrans' : '(..............................)') }}</span></td>
        </tr>
    </table>
@endsection
