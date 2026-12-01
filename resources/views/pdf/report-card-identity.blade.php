{{-- Sampul & Identitas Peserta Didik format rapor RDM (rapor-sts layar 07). Data dari ReportCardBuilder::identity. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $mode === 'cover' ? 'Sampul Rapor' : 'Identitas Peserta Didik' }}</title>
    <style>
        @page { margin: 18mm 18mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #000; }
        .page-break { page-break-after: always; }
        .cover { text-align: center; }
        .cover .logo { margin-top: 30px; height: 110px; }
        .cover h1 { font-size: 22px; letter-spacing: 1px; margin: 34px 0 6px; }
        .cover h2 { font-size: 16px; margin: 0 0 4px; }
        .cover .label { margin-top: 70px; font-size: 11px; }
        .cover .box { margin: 6px auto 0; width: 70%; border: 1.2px solid #000; padding: 9px; font-size: 15px; font-weight: bold; }
        .cover .foot { margin-top: 140px; font-size: 14px; font-weight: bold; line-height: 1.6; }
        h3 { text-align: center; font-size: 14px; margin: 0 0 18px; }
        table.id { width: 100%; border-collapse: collapse; }
        table.id td { padding: 4px 2px; vertical-align: top; }
        .no { width: 22px; }
        .label-col { width: 210px; }
        .colon { width: 12px; }
        .sub { padding-left: 16px !important; }
        .sig { width: 100%; margin-top: 30px; }
        .photo { width: 3cm; height: 4cm; border: 1px solid #000; text-align: center; vertical-align: middle; font-size: 9px; color: #555; }
        .photo img { width: 3cm; height: 4cm; }
    </style>
</head>
<body>
@foreach ($students as $student)
    @if ($mode === 'cover')
        <div class="cover">
            @if ($kop['logo_left'])
                <img class="logo" src="{{ $kop['logo_left'] }}" alt="Logo">
            @endif
            <h1>RAPOR PESERTA DIDIK</h1>
            <h2>{{ mb_strtoupper($unitName) }}</h2>
            <h2>({{ mb_strtoupper($school['name']) }})</h2>

            <div class="label">Nama Peserta Didik</div>
            <div class="box">{{ mb_strtoupper($student['name']) }}</div>
            <div class="label" style="margin-top: 18px">NIS / NISN</div>
            <div class="box">{{ $student['nis'] }} / {{ $student['nisn'] ?? '-' }}</div>

            <div class="foot">
                KEMENTERIAN AGAMA<br>REPUBLIK INDONESIA
            </div>
        </div>
    @else
        <h3>IDENTITAS PESERTA DIDIK</h3>
        <table class="id">
            <tr><td class="no">1.</td><td class="label-col">Nama Peserta Didik</td><td class="colon">:</td><td><b>{{ mb_strtoupper($student['name']) }}</b></td></tr>
            <tr><td class="no">2.</td><td>NIS / NISN</td><td>:</td><td>{{ $student['nis'] }} / {{ $student['nisn'] ?? '-' }}</td></tr>
            <tr><td class="no">3.</td><td>Tempat, Tanggal Lahir</td><td>:</td><td>{{ $student['birth'] !== '' ? $student['birth'] : '-' }}</td></tr>
            <tr><td class="no">4.</td><td>Jenis Kelamin</td><td>:</td><td>{{ $student['gender'] }}</td></tr>
            <tr><td class="no">5.</td><td>Agama</td><td>:</td><td>{{ $student['religion'] }}</td></tr>
            <tr><td class="no">6.</td><td>Alamat Peserta Didik</td><td>:</td><td>{{ $student['address'] ?? '-' }}</td></tr>
            <tr><td class="no">7.</td><td>Nama Orang Tua</td><td></td><td></td></tr>
            <tr><td></td><td class="sub">a. Ayah</td><td>:</td><td>{{ $student['father'] ?? '-' }}</td></tr>
            <tr><td></td><td class="sub">b. Ibu</td><td>:</td><td>{{ $student['mother'] ?? '-' }}</td></tr>
            <tr><td class="no">8.</td><td>Pekerjaan Orang Tua</td><td></td><td></td></tr>
            <tr><td></td><td class="sub">a. Ayah</td><td>:</td><td>{{ $student['father_job'] ?? '-' }}</td></tr>
            <tr><td></td><td class="sub">b. Ibu</td><td>:</td><td>{{ $student['mother_job'] ?? '-' }}</td></tr>
            <tr><td class="no">9.</td><td>Wali Peserta Didik</td><td></td><td></td></tr>
            <tr><td></td><td class="sub">a. Nama</td><td>:</td><td>{{ $student['guardian']['name'] ?? '-' }}</td></tr>
            <tr><td></td><td class="sub">b. Alamat</td><td>:</td><td>{{ $student['guardian']['address'] ?? '-' }}</td></tr>
            <tr><td></td><td class="sub">c. Telepon</td><td>:</td><td>{{ $student['guardian']['phone'] ?? '-' }}</td></tr>
        </table>

        <table class="sig">
            <tr>
                <td style="width: 45%; padding-left: 40px">
                    <div class="photo">
                        @if ($student['photo'])<img src="{{ $student['photo'] }}" alt="Foto">@else Pas foto<br>3 × 4 @endif
                    </div>
                </td>
                <td style="width: 55%">
                    {{ $place !== '' ? $place.', ' : '' }}{{ $printedOn }}<br>
                    {{ $head['title'] }}
                    <div style="height: 60px"></div>
                    <b>{{ $head['name'] ?? '' }}</b><br>NIP. {{ $head['nip'] ?? '-' }}
                </td>
            </tr>
        </table>
    @endif
    @if (! $loop->last)
        <div class="page-break"></div>
    @endif
@endforeach
</body>
</html>
