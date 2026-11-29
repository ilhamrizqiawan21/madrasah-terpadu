{{-- Kuitansi isi saldo tunai dompet kantin (A5). --}}
@extends('pdf.layouts.document', ['compact' => true, 'margin' => '10mm 12mm 14mm 12mm', 'title' => 'Kuitansi isi saldo #'.$entry->id])

@section('content')
    <table style="width: 100%; margin-bottom: 8px;">
        <tr>
            <td><span style="font-size: 12.5px; font-weight: bold; letter-spacing: 0.4px;">KUITANSI ISI SALDO</span><div class="small muted">Dompet kantin · tunai</div></td>
            <td class="right"><span class="muted">No.</span> <span class="bold">TOP-{{ str_pad((string) $entry->id, 6, '0', STR_PAD_LEFT) }}</span></td>
        </tr>
    </table>

    <table class="grid">
        <tbody>
            <tr><td style="width: 40%;" class="muted">Siswa</td><td class="bold">{{ $entry->wallet->student->name }}</td></tr>
            <tr><td class="muted">NIS</td><td>{{ $entry->wallet->student->nis }}</td></tr>
            <tr><td class="muted">Tanggal</td><td>{{ $entry->created_at->timezone('Asia/Makassar')->format('d/m/Y H.i') }} WITA</td></tr>
            <tr><td class="muted">Nominal isi saldo</td><td class="num bold" style="font-size: 12px;">{{ \App\Support\Money::format($entry->amount) }}</td></tr>
            <tr><td class="muted">Saldo akhir</td><td class="num">{{ \App\Support\Money::format($entry->balance_after) }}</td></tr>
        </tbody>
    </table>

    <table style="width: 100%; margin-top: 14px; page-break-inside: avoid;" class="center">
        <tr>
            <td style="width: 50%;">Penyetor,<div style="height: 44px;"></div>(..............................)</td>
            <td style="width: 50%;">Petugas,<div style="height: 44px;"></div><span class="bold" style="text-decoration: underline;">{{ $entry->creator?->name ?? '(..............................)' }}</span></td>
        </tr>
    </table>
@endsection
