<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Izin Keluar Asrama {{ $token }}</title>
    <style>
        @page { margin: 22px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1a201c; margin: 0; }
        .header { border-bottom: 2px solid #135b42; padding-bottom: 8px; margin-bottom: 12px; }
        .school { font-size: 15px; font-weight: bold; color: #135b42; }
        .meta { font-size: 10px; color: #555; margin-top: 2px; }
        .title { font-size: 13px; font-weight: bold; text-align: center; letter-spacing: 0.4px; margin: 6px 0 2px; }
        .token { text-align: center; margin: 4px auto 12px; padding: 6px 10px; border: 2px dashed #135b42; font-size: 15px; font-weight: bold; letter-spacing: 1.5px; width: 60%; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 3px 0; vertical-align: top; }
        .label { width: 140px; color: #555; }
        .note { margin-top: 10px; font-size: 9.5px; color: #555; }
        .sign { margin-top: 16px; }
        .sign td { width: 33%; text-align: center; vertical-align: top; font-size: 10px; }
        .space { height: 46px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $schoolName }}</div>
        <div class="meta">{{ $pass->unit->name }} · Pengasuhan & Pembina Asrama</div>
    </div>

    <div class="title">SURAT IZIN KELUAR ASRAMA</div>
    <div class="token">{{ $token }}</div>

    <p>Pembina asrama menerangkan bahwa santri berikut diizinkan keluar lingkungan asrama:</p>

    <table class="info">
        <tr><td class="label">Nama santri</td><td>: {{ $pass->student->name }}</td></tr>
        <tr><td class="label">NIS</td><td>: {{ $pass->student->nis }}</td></tr>
        <tr><td class="label">Rombel</td><td>: {{ $classroom ?? '-' }}</td></tr>
        <tr><td class="label">Keluar mulai</td><td>: {{ $pass->departure_date->translatedFormat('l, j F Y') }}</td></tr>
        <tr><td class="label">Batas kembali</td><td>: {{ $pass->expected_return_date->translatedFormat('l, j F Y') }}</td></tr>
        <tr><td class="label">Keperluan</td><td>: {{ $pass->reason }}</td></tr>
        <tr><td class="label">Dijemput oleh</td><td>: {{ $pass->pickup_name }}@if($pass->pickup_relation) ({{ $pass->pickup_relation }})@endif</td></tr>
    </table>

    <p class="note">Petugas gerbang mencocokkan kode di atas pada menu Izin Pulang Asrama saat santri keluar dan kembali. Surat ini tidak berlaku setelah batas kembali.</p>

    <table class="sign">
        <tr>
            <td>Santri / Wali,</td>
            <td>Petugas Gerbang,</td>
            <td>Pembina Asrama,</td>
        </tr>
        <tr><td class="space"></td><td class="space"></td><td class="space"></td></tr>
        <tr>
            <td>( {{ $pass->pickup_name }} )</td>
            <td>( ........................ )</td>
            <td>( {{ $pass->recorder->name ?? '........................' }} )</td>
        </tr>
    </table>
</body>
</html>
