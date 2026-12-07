{{-- Kartu SPP & riwayat pembayaran satu siswa (A4). --}}
@extends('pdf.layouts.document', ['title' => 'Kartu SPP '.$student['name']])

@section('content')
    <div class="doc-title">Kartu SPP &amp; Riwayat Pembayaran</div>
    <div class="doc-subtitle">Dicetak {{ $printedAt }}</div>

    <table style="width: 100%; margin-bottom: 8px;">
        <tr>
            <td style="width: 55%;"><table class="kv">
                <tr><td class="k">Nama</td><td class="sep">:</td><td class="bold">{{ $student['name'] }}</td></tr>
                <tr><td class="k">NIS</td><td class="sep">:</td><td>{{ $student['nis'] }}</td></tr>
                <tr><td class="k">Unit</td><td class="sep">:</td><td>{{ $student['unit'] }}</td></tr>
            </table></td>
            <td style="vertical-align: top;">
                <table class="grid">
                    <tbody>
                        <tr><td class="muted">Total tagihan</td><td class="num bold">{{ $billed }}</td></tr>
                        <tr><td class="muted">Sudah dibayar</td><td class="num bold" style="color: #1b5e3a;">{{ $paid }}</td></tr>
                        <tr><td class="muted">Sisa tagihan</td><td class="num bold" style="color: #9b1c1c;">{{ $remaining }}</td></tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="bold" style="margin: 8px 0 4px;">Tagihan</div>
    <table class="grid">
        <thead><tr><th style="width: 22px;">No</th><th>Uraian</th><th>Jenis</th><th>Jatuh tempo</th><th>Tagihan</th><th>Dibayar</th><th>Sisa</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($invoices as $i => $r)
                <tr><td class="no">{{ $i + 1 }}</td><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td><td class="num">{{ $r[3] }}</td><td class="num">{{ $r[4] }}</td><td class="num">{{ $r[5] }}</td><td class="center">{{ $r[6] }}</td></tr>
            @empty
                <tr><td colspan="8" class="empty">Belum ada tagihan.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="bold" style="margin: 12px 0 4px;">Riwayat pembayaran</div>
    <table class="grid">
        <thead><tr><th style="width: 22px;">No</th><th>Tanggal</th><th>No. kuitansi</th><th>Metode</th><th>Nominal</th><th>Keterangan</th></tr></thead>
        <tbody>
            @forelse($payments as $i => $r)
                <tr><td class="no">{{ $i + 1 }}</td><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td><td class="num">{{ $r[3] }}</td><td>{{ $r[4] }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Belum ada pembayaran.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if(! empty($ppdb))
        {{-- ADR-068: pembayaran saat pendaftaran (PPDB), di luar ringkasan tagihan di atas. --}}
        <div class="bold" style="margin: 12px 0 4px;">Pembayaran saat pendaftaran (PPDB)</div>
        <table class="grid">
            <thead><tr><th style="width: 22px;">No</th><th>Uraian</th><th>Tanggal bayar</th><th>Metode</th><th>Nominal</th><th>Keterangan</th></tr></thead>
            <tbody>
                @foreach($ppdb as $i => $r)
                    <tr><td class="no">{{ $i + 1 }}</td><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td><td class="num">{{ $r[3] }}</td><td>{{ $r[4] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="muted" style="margin-top: 2px; font-size: 9px;">Tidak termasuk dalam total tagihan di atas. Pembayaran sudah tercatat di Buku Kas saat pendaftaran.</div>
    @endif

    @include('pdf.partials.signature', ['kop' => $kop, 'signTitle' => 'Bendahara', 'signName' => ''])
@endsection
