<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kuitansi PPDB {{ $a->registration_number }}</title>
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
        .label { width: 150px; color: #555; }
        .amount { margin-top: 8px; padding: 6px 10px; border: 2px solid #135b42; font-size: 14px; font-weight: bold; }
        .words { margin-top: 4px; font-style: italic; color: #333; }
        .stamp { display: inline-block; padding: 2px 8px; border: 2px solid #135b42; color: #135b42; font-weight: bold; }
        .sign td { width: 50%; text-align: center; vertical-align: top; }
        .space { height: 40px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $schoolName }}</div>
        <div class="meta">{{ $a->unit->name }} · Panitia Penerimaan Peserta Didik Baru</div>
    </div>

    <table style="margin-bottom: 8px;">
        <tr><td class="title">KUITANSI BIAYA FORMULIR PPDB <span class="stamp">LUNAS</span></td><td class="no">{{ $a->registration_number }}</td></tr>
    </table>

    <table class="info">
        <tr><td class="label">Tanggal bayar</td><td>: {{ $paidAt->translatedFormat('j F Y, H.i') }} WITA</td></tr>
        <tr><td class="label">Nama calon siswa</td><td>: {{ $a->name }}</td></tr>
        <tr><td class="label">No. pendaftaran</td><td>: {{ $a->registration_number }}</td></tr>
        <tr><td class="label">Gelombang</td><td>: {{ $a->wave->name }} · {{ $a->wave->academicYear->name }}</td></tr>
        <tr><td class="label">Uraian</td><td>: Biaya pendaftaran / formulir PPDB</td></tr>
    </table>

    <div class="amount">Rp {{ number_format($a->fee_amount, 0, ',', '.') }}</div>
    <div class="words">Terbilang: {{ $words }}</div>

    <table class="sign" style="margin-top: 14px;">
        <tr><td>Penyetor,</td><td>Petugas Kasir PPDB,</td></tr>
        <tr><td class="space"></td><td class="space"></td></tr>
        <tr><td>( ........................ )</td><td>( {{ $a->feeReceiver->name ?? '........................' }} )</td></tr>
    </table>
</body>
</html>
