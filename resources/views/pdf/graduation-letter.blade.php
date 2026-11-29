{{-- Surat Keterangan Lulus (A4 potret). --}}
@extends('pdf.layouts.document', ['margin' => '16mm 20mm 18mm 20mm', 'hideFooter' => true])

@section('content')
    <div class="doc-title" style="font-size: 14px; margin-top: 14px; text-decoration: underline;">Surat Keterangan Lulus</div>
    <div class="doc-number" style="margin-bottom: 18px;">Nomor: {{ $number }}</div>

    <p style="font-size: 11px; line-height: 1.7; margin: 0 0 8px;">
        Yang bertanda tangan di bawah ini, {{ $kop['signer_title'] }}, menerangkan bahwa:
    </p>

    <table class="kv" style="margin: 0 0 12px 24px; font-size: 11px;">
        <tr><td class="k" style="width: 150px; padding-bottom: 5px;">Nama</td><td class="sep">:</td><td class="bold">{{ $student['name'] }}</td></tr>
        <tr><td class="k" style="padding-bottom: 5px;">NIS / NISN</td><td class="sep">:</td><td>{{ $student['nis'] }} / {{ $student['nisn'] ?: '-' }}</td></tr>
        <tr><td class="k" style="padding-bottom: 5px;">Tempat, tanggal lahir</td><td class="sep">:</td><td>{{ $student['birth'] ?: '-' }}</td></tr>
        <tr><td class="k" style="padding-bottom: 5px;">Kelas</td><td class="sep">:</td><td>{{ $student['classroom'] ?? '-' }}</td></tr>
        <tr><td class="k">Tahun ajaran</td><td class="sep">:</td><td>{{ $yearName }}</td></tr>
    </table>

    <p style="font-size: 11px; line-height: 1.7; margin: 0 0 8px; text-align: justify;">
        dinyatakan <strong>LULUS</strong> dari {{ $kop['unit_name'] }} pada tahun ajaran {{ $yearName }}
        berdasarkan hasil rapat dewan guru dan kriteria kelulusan satuan pendidikan.
    </p>
    <p style="font-size: 11px; line-height: 1.7; margin: 0; text-align: justify;">
        Surat keterangan ini berlaku sementara sampai ijazah diterbitkan, dan dibuat untuk dipergunakan sebagaimana mestinya.
    </p>

    <div style="font-size: 11px;">
        @include('pdf.partials.signature', ['kop' => $kop, 'signDate' => $date])
    </div>
@endsection
