<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $number }}</title>
    <style>
        @page { margin: 22px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1a201c; margin: 0; }
        .header { border-bottom: 2px solid #135b42; padding-bottom: 8px; margin-bottom: 12px; }
        .school { font-size: 15px; font-weight: bold; color: #135b42; }
        .meta { font-size: 10px; color: #555; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; }
        .title { font-size: 13px; font-weight: bold; letter-spacing: 0.4px; }
        .no { text-align: right; font-weight: bold; }
        .info td { padding: 2px 0; vertical-align: top; }
        .label { width: 130px; color: #555; }
        .amount { margin-top: 8px; padding: 6px 10px; border: 2px solid #135b42; font-size: 14px; font-weight: bold; }
        .words { margin-top: 4px; font-style: italic; color: #333; }
        .reversed { margin-top: 8px; padding: 6px 8px; border: 1px solid #b91c1c; color: #b91c1c; font-weight: bold; }
        .sign { margin-top: 4px; }
        .sign td { width: 33%; text-align: center; vertical-align: top; }
        .space { height: 38px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $foundationName }}</div>
        <div class="meta">{{ $unit }}@if($address) · {{ $address }}@endif</div>
    </div>

    <table style="margin-bottom: 8px;">
        <tr><td class="title">{{ strtoupper($title) }}</td><td class="no">{{ $number }}</td></tr>
    </table>

    <table class="info">
        <tr><td class="label">Tanggal</td><td>: {{ $date }}</td></tr>
        <tr><td class="label">{{ $partyLabel }}</td><td>: {{ $party ?: '-' }}</td></tr>
        <tr><td class="label">Pos akun</td><td>: {{ $account }}</td></tr>
        @if($funding)<tr><td class="label">Sumber dana</td><td>: {{ $funding }}</td></tr>@endif
        <tr><td class="label">Uraian</td><td>: {{ $description }}</td></tr>
        <tr><td class="label">Kas</td><td>: {{ $box }}@if($reference) · No. ref {{ $reference }}@endif</td></tr>
    </table>

    <div class="amount">{{ $amount }}</div>
    <div class="words">Terbilang: {{ ucfirst($words) }}</div>

    @if($reversal)<div class="reversed">{{ $reversal }}</div>@endif

    <div style="margin-top: 12px; text-align: right;">{{ $city ? $city.', ' : '' }}{{ $date }}</div>
    <table class="sign">
        <tr>
            <td>{{ $isIn ? 'Penyetor' : 'Penerima' }},<div class="space"></div>(..............................)</td>
            <td>Bendahara,<div class="space"></div><strong>{{ $recorder }}</strong></td>
            <td>Mengetahui,<div class="space"></div>(..............................)</td>
        </tr>
    </table>
</body>
</html>
