<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kartu SPP {{ $student['name'] }}</title>
    <style>
        @page { margin: 26px 30px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1a201c; margin: 0; }
        .header { border-bottom: 2px solid #135b42; padding-bottom: 8px; margin-bottom: 12px; }
        .school { font-size: 15px; font-weight: bold; color: #135b42; }
        .meta { font-size: 10px; color: #555; margin-top: 2px; }
        .title { font-size: 13px; font-weight: bold; letter-spacing: 0.4px; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 2px 0; }
        .label { width: 90px; color: #555; }
        table.items { margin-top: 6px; }
        table.items th, table.items td { border: 1px solid #d4d4d0; padding: 4px 6px; }
        table.items th { background: #f3f2ee; text-align: left; font-size: 9px; }
        .right { text-align: right; }
        h2 { font-size: 11px; margin: 14px 0 2px; }
        .summary td { border: 1px solid #135b42; padding: 6px 8px; font-weight: bold; text-align: center; }
        .muted { color: #666; font-size: 9px; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $foundationName }}</div>
        @if($address)<div class="meta">{{ $address }}</div>@endif
    </div>
    <div class="title">KARTU SPP &amp; RIWAYAT PEMBAYARAN</div>
    <table class="info" style="margin-bottom: 8px;">
        <tr><td class="label">Nama</td><td>: <strong>{{ $student['name'] }}</strong></td><td class="label">Unit</td><td>: {{ $student['unit'] }}</td></tr>
        <tr><td class="label">NIS</td><td>: {{ $student['nis'] }}</td><td></td><td></td></tr>
    </table>

    <table class="summary">
        <tr><td>Total tagihan<br>{{ $billed }}</td><td>Sudah dibayar<br>{{ $paid }}</td><td>Sisa tagihan<br>{{ $remaining }}</td></tr>
    </table>

    <h2>Tagihan</h2>
    <table class="items">
        <tr><th>Uraian</th><th>Jenis</th><th>Jatuh tempo</th><th class="right">Tagihan</th><th class="right">Dibayar</th><th class="right">Sisa</th><th>Status</th></tr>
        @forelse($invoices as $r)
            <tr><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td><td class="right">{{ $r[3] }}</td><td class="right">{{ $r[4] }}</td><td class="right">{{ $r[5] }}</td><td>{{ $r[6] }}</td></tr>
        @empty
            <tr><td colspan="7">Belum ada tagihan.</td></tr>
        @endforelse
    </table>

    <h2>Riwayat pembayaran</h2>
    <table class="items">
        <tr><th>Tanggal</th><th>No. kuitansi</th><th>Metode</th><th class="right">Nominal</th><th>Keterangan</th></tr>
        @forelse($payments as $r)
            <tr><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td><td class="right">{{ $r[3] }}</td><td>{{ $r[4] }}</td></tr>
        @empty
            <tr><td colspan="5">Belum ada pembayaran.</td></tr>
        @endforelse
    </table>

    <div class="muted">Dicetak {{ $printedAt }}</div>
</body>
</html>
