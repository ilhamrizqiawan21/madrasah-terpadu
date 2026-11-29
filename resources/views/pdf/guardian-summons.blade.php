{{-- Surat panggilan orang tua/wali (A4 potret). --}}
@extends('pdf.layouts.document', ['margin' => '16mm 20mm 18mm 20mm', 'hideFooter' => true])

@section('content')
    <table style="width: 100%; font-size: 10.5px; margin-top: 6px;">
        <tr>
            <td style="width: 60%; vertical-align: top;">
                <table class="kv">
                    <tr><td class="k" style="width: 62px;">Nomor</td><td class="sep">:</td><td>{{ $summons->letter_number }}</td></tr>
                    <tr><td class="k">Lampiran</td><td class="sep">:</td><td>-</td></tr>
                    <tr><td class="k">Perihal</td><td class="sep">:</td><td class="bold">Panggilan Orang Tua/Wali</td></tr>
                </table>
            </td>
            <td style="vertical-align: top; text-align: right;">{{ $kop['city'] ? $kop['city'].', ' : '' }}{{ $summons->created_at->timezone('Asia/Makassar')->locale('id')->translatedFormat('j F Y') }}</td>
        </tr>
    </table>

    <div style="font-size: 10.5px; margin: 14px 0 10px; line-height: 1.6;">
        Kepada Yth.<br>
        Bapak/Ibu {{ $guardianName ?: 'Orang Tua/Wali' }}<br>
        Orang tua/wali dari <strong>{{ $summons->student->name }}</strong><br>
        di tempat
    </div>

    <div style="font-size: 10.5px; line-height: 1.7; text-align: justify;">
        <p style="margin: 0 0 8px;"><em>Assalamu'alaikum warahmatullahi wabarakatuh.</em></p>
        <p style="margin: 0 0 8px;">
            Dengan hormat, sehubungan dengan <strong>{{ $summons->subject }}</strong>, kami mengharapkan kehadiran
            Bapak/Ibu orang tua/wali dari siswa:
        </p>
        <table class="kv" style="margin: 0 0 8px 24px; font-size: 10.5px;">
            <tr><td class="k" style="width: 90px;">Nama</td><td class="sep">:</td><td class="bold">{{ $summons->student->name }}</td></tr>
            <tr><td class="k">NIS</td><td class="sep">:</td><td>{{ $summons->student->nis }}</td></tr>
            <tr><td class="k">Kelas</td><td class="sep">:</td><td>{{ $classroom ?? '-' }}</td></tr>
        </table>
        <p style="margin: 0 0 6px;">untuk hadir pada:</p>
        <table class="kv" style="margin: 0 0 8px 24px; font-size: 10.5px;">
            <tr><td class="k" style="width: 90px;">Hari, tanggal</td><td class="sep">:</td><td class="bold">{{ $meeting->locale('id')->translatedFormat('l, j F Y') }}</td></tr>
            <tr><td class="k">Pukul</td><td class="sep">:</td><td>{{ $meeting->format('H.i') }} WITA</td></tr>
            <tr><td class="k">Tempat</td><td class="sep">:</td><td>{{ $summons->place }}</td></tr>
            <tr><td class="k">Bertemu</td><td class="sep">:</td><td>Guru Bimbingan Konseling</td></tr>
        </table>
        @if ($summons->note)
            <p style="margin: 0 0 8px;">Catatan: {{ $summons->note }}</p>
        @endif
        <p style="margin: 0 0 8px;">
            Mengingat pentingnya pertemuan ini bagi perkembangan putra/putri Bapak/Ibu, kami mohon Bapak/Ibu
            berkenan hadir tepat waktu. Apabila berhalangan, mohon menghubungi pihak sekolah sebelum tanggal tersebut.
        </p>
        <p style="margin: 0 0 8px;">Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>
        <p style="margin: 0;"><em>Wassalamu'alaikum warahmatullahi wabarakatuh.</em></p>
    </div>

    <div style="font-size: 10.5px;">
        @include('pdf.partials.signature', [
            'kop' => $kop,
            'signDate' => $summons->created_at->timezone('Asia/Makassar')->locale('id')->translatedFormat('j F Y'),
            'signTitle' => 'Guru Bimbingan Konseling',
            'signName' => $summons->issuer->name,
            'leftTitle' => $kop['signer_title'],
            'leftName' => $kop['signer_name'],
        ])
    </div>
@endsection
