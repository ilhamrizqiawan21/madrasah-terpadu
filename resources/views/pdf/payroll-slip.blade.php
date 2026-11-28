<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji {{ $number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a201c; margin: 28px; }
        .header { border-bottom: 2px solid #135b42; padding-bottom: 8px; margin-bottom: 14px; }
        .school { font-size: 15px; font-weight: bold; color: #135b42; }
        .meta { font-size: 10px; color: #555; margin-top: 2px; }
        .title { font-size: 13px; font-weight: bold; letter-spacing: 0.4px; }
        .no { text-align: right; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 2px 0; vertical-align: top; }
        .label { width: 110px; color: #555; }
        .cols td.col { width: 50%; vertical-align: top; padding-right: 10px; }
        table.items th, table.items td { border: 1px solid #d4d4d0; padding: 6px 8px; }
        table.items th { background: #f3f2ee; text-align: left; font-size: 10px; }
        .right { text-align: right; }
        .total td { font-weight: bold; background: #f9f8f5; }
        .net { margin-top: 14px; padding: 10px 12px; border: 2px solid #135b42; font-size: 14px; font-weight: bold; }
        .status { margin-top: 8px; font-size: 10px; color: #444; }
        .cancelled { color: #b91c1c; font-weight: bold; }
        .sign { margin-top: 6px; }
        .sign td { width: 50%; text-align: center; vertical-align: top; }
        .space { height: 56px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $foundationName }}</div>
        @if($address)<div class="meta">{{ $address }}</div>@endif
    </div>

    <table style="margin-bottom: 10px;">
        <tr>
            <td class="title">SLIP GAJI · {{ strtoupper($period) }}</td>
            <td class="no">{{ $number }}</td>
        </tr>
    </table>

    <table class="info" style="margin-bottom: 12px;">
        <tr><td class="label">Nama</td><td>: <strong>{{ $name }}</strong></td><td class="label">Unit</td><td>: {{ $unit }}</td></tr>
        <tr><td class="label">NIP</td><td>: {{ $nip ?: '-' }}</td><td class="label">Jabatan</td><td>: {{ $position ?: '-' }}</td></tr>
    </table>

    <table class="cols">
        <tr>
            <td class="col">
                <table class="items">
                    <tr><th>Pendapatan</th><th class="right">Jumlah</th></tr>
                    @foreach($earnings as [$label, $amount])
                        <tr><td>{{ $label }}</td><td class="right">{{ $amount }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Pendapatan kotor</td><td class="right">{{ $gross }}</td></tr>
                </table>
            </td>
            <td class="col">
                <table class="items">
                    <tr><th>Potongan</th><th class="right">Jumlah</th></tr>
                    @foreach($deductions as [$label, $amount])
                        <tr><td>{{ $label }}</td><td class="right">{{ $amount }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total potongan</td><td class="right">{{ $totalDeductions }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="net">Gaji bersih diterima: {{ $net }}</div>
    <div class="status @if(str_starts_with($status, 'DIBATALKAN')) cancelled @endif">Status: {{ $status }}</div>
    @if($notes)<div class="status">Catatan: {{ $notes }}</div>@endif

    <div style="margin-top: 30px; text-align: right;">{{ $city ? $city.', ' : '' }}{{ $printedAt }}</div>
    <table class="sign">
        <tr>
            <td>Penerima,<div class="space"></div><strong>{{ $name }}</strong></td>
            <td>Bendahara,<div class="space"></div>(..............................)</td>
        </tr>
    </table>
</body>
</html>
