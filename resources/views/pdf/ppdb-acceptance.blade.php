<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Penerimaan PPDB - {{ $applicant->registration_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; line-height: 1.5; margin: 24px; }
        .header { text-align: center; border-bottom: 2px solid #0f766e; padding-bottom: 12px; margin-bottom: 20px; }
        .header h1 { font-size: 16px; margin: 0 0 4px; color: #0f766e; text-transform: uppercase; }
        .header p { margin: 2px 0; font-size: 11px; color: #4b5563; }
        .title { text-align: center; margin: 16px 0 20px; }
        .title h2 { font-size: 14px; margin: 0 0 4px; text-decoration: uppercase; }
        table.info { width: 100%; border-collapse: collapse; margin: 12px 0 20px; }
        table.info td { padding: 6px 8px; vertical-align: top; }
        table.info td.label { width: 35%; color: #4b5563; }
        .box { border: 1px solid #d1d5db; background: #f9fafb; padding: 12px 14px; border-radius: 4px; margin: 14px 0; }
        .footer { margin-top: 36px; width: 100%; }
        .sign { width: 220px; margin-left: auto; text-align: center; }
        .sign .space { height: 56px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $foundationName }}</h1>
        <p>{{ $applicant->unit->name }}</p>
        <p>Penerimaan Peserta Didik Baru (PPDB) Tahun Ajaran {{ $applicant->wave->academicYear->name }}</p>
    </div>

    <div class="title">
        <h2>SURAT KETERANGAN PENERIMAAN</h2>
        <p style="margin: 0; font-size: 11px;">Nomor Pendaftaran: <strong>{{ $applicant->registration_number }}</strong></p>
    </div>

    <p>Assalamu'alaikum warahmatullahi wabarakatuh.</p>
    <p>Berdasarkan hasil seleksi Penerimaan Peserta Didik Baru (PPDB) {{ $applicant->wave->name }} Tahun Ajaran {{ $applicant->wave->academicYear->name }}, panitia PPDB menerangkan bahwa calon peserta didik berikut:</p>

    <table class="info">
        <tr>
            <td class="label">Nama Lengkap</td>
            <td>: <strong>{{ $applicant->name }}</strong></td>
        </tr>
        <tr>
            <td class="label">Nomor Pendaftaran</td>
            <td>: {{ $applicant->registration_number }}</td>
        </tr>
        <tr>
            <td class="label">Unit Pendidikan</td>
            <td>: {{ $applicant->unit->name }}</td>
        </tr>
        <tr>
            <td class="label">Gelombang</td>
            <td>: {{ $applicant->wave->name }}</td>
        </tr>
        @if($applicant->wave->show_scores && ($applicant->academic_score !== null || $applicant->interview_score !== null))
        <tr>
            <td class="label">Hasil Penilaian</td>
            <td>: Nilai Tes {{ $applicant->academic_score ?? '—' }} · Wawancara {{ $applicant->interview_score ?? '—' }}</td>
        </tr>
        @endif
        <tr>
            <td class="label">Keputusan Seleksi</td>
            <td>: <strong>DITERIMA / LULUS SELEKSI</strong></td>
        </tr>
    </table>

    <div class="box">
        <strong>Informasi Daftar Ulang:</strong><br>
        @if($applicant->wave->reregistration_deadline)
            Batas konfirmasi dan daftar ulang paling lambat tanggal <strong>{{ $applicant->wave->reregistration_deadline->locale('id')->translatedFormat('d F Y') }}</strong>.
        @else
            Silakan menghubungi panitia PPDB untuk jadwal dan kelengkapan daftar ulang.
        @endif
        @if($applicant->wave->contact)
            <br>Narahubung panitia: {{ $applicant->wave->contact }}
        @endif
    </div>

    <p>Demikian surat keterangan ini diterbitkan untuk dipergunakan sebagaimana mestinya. Wassalamu'alaikum warahmatullahi wabarakatuh.</p>

    <div class="footer">
        <div class="sign">
            <p>{{ $city }}, {{ $printedOn }}</p>
            <p>Panitia PPDB {{ $applicant->unit->code }}</p>
            <div class="space"></div>
            <p><strong>Panitia Penerimaan Siswa Baru</strong></p>
        </div>
    </div>
</body>
</html>
