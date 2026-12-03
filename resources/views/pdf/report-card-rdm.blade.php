{{--
    Rapor format RDM (ADR-043, T-1805), diadaptasi dari rapor-sts resources/views/pdf/report-card.blade.php.
    Data dari App\Services\ReportGrades\ReportCardBuilder::build().
--}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $settings['title'] }}</title>
    <style>
        @page { margin: 12mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #000; line-height: 1.25; margin: 0; }
        .page-break { page-break-after: always; }
        .kop { width: 100%; border-collapse: collapse; }
        .kop td { vertical-align: middle; text-align: center; }
        .kop .logo { width: 72px; }
        .kop img { max-width: 70px; max-height: 70px; }
        .kop-inst { font-weight: bold; font-size: 11px; text-transform: uppercase; }
        .kop-name { font-family: 'DejaVu Serif', serif; font-weight: bold; font-size: 16px; text-transform: uppercase; margin: 2px 0; }
        .kop-addr { font-family: 'DejaVu Serif', serif; font-style: italic; font-size: 10px; }
        .idt { border-top: 2px solid #000; border-bottom: 2px solid #000; padding: 3px 0; margin: 4px 0 10px; }
        .idt table { width: 100%; border-collapse: collapse; }
        .idt td { padding: 1.5px 3px; font-size: 9.5px; vertical-align: top; }
        .title { text-align: center; font-weight: bold; font-size: 12.5px; margin: 10px 0 8px; text-transform: uppercase; }
        .grid { width: 100%; border-collapse: collapse; font-size: 9.5px; }
        .grid th, .grid td { border: 1px solid #000; padding: 3.5px 4px; vertical-align: middle; }
        .grid th { text-align: center; font-weight: bold; }
        .center { text-align: center; }
        .cap { font-size: 8.5px; line-height: 1.3; text-align: justify; }
        .group td { background: #f2f2f2; font-weight: bold; }
        .sub { padding-left: 14px !important; }
        .foot { width: 100%; border-collapse: collapse; font-size: 8.5px; margin-top: 12px; }
        .sec { font-weight: bold; font-size: 10.5px; margin: 10px 0 4px; }
        .box { border: 1px solid #000; padding: 5px 7px; font-size: 9px; min-height: 40px; }
        .sig { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 9.5px; }
        .sig td { vertical-align: top; padding: 2px 4px; }
    </style>
</head>
<body>
@foreach ($students as $student)
    @php($footer = $classroom['name'].' _ '.$student['name'].' _ '.($student['nisn'] ?? $student['nis']))
    {{-- HALAMAN 1 --}}
    @if ($kop['mode'] === 'image' && $kop['image'])
        <img src="{{ $kop['image'] }}" style="width: 100%; max-height: 32mm;" alt="Kop">
    @else
        <table class="kop">
            <tr>
                <td class="logo">@if ($kop['logo_left'])<img src="{{ $kop['logo_left'] }}" alt="Logo">@endif</td>
                <td>
                    @if ($kop['line1'] !== '')<div class="kop-inst">{{ $kop['line1'] }}</div>@endif
                    <div class="kop-name">{{ $kop['line2'] }}</div>
                    @if ($kop['address'])<div class="kop-addr">{{ $kop['address'] }}</div>@endif
                    @if ($kop['contact'])<div class="kop-addr">{{ $kop['contact'] }}</div>@endif
                </td>
                <td class="logo">@if ($kop['logo_right'])<img src="{{ $kop['logo_right'] }}" alt="Logo">@endif</td>
            </tr>
        </table>
    @endif

    <div class="idt">
        <table>
            <tr>
                <td style="width: 70px">NAMA</td><td style="width: 6px">:</td><td style="width: 290px"><b>{{ $student['name'] }}</b></td>
                <td style="width: 90px">Kelas</td><td style="width: 6px">:</td><td>{{ $classroom['name'] }}</td>
            </tr>
            <tr>
                <td>NIS/NISN</td><td>:</td><td>{{ $student['nis'] }} / {{ $student['nisn'] ?? '-' }}</td>
                <td>Fase</td><td>:</td><td>{{ $classroom['phase'] }}</td>
            </tr>
            <tr>
                <td>Madrasah</td><td>:</td><td>{{ $school['name'] }}</td>
                <td>Semester</td><td>:</td><td>{{ $semester }}</td>
            </tr>
            <tr>
                <td>Alamat</td><td>:</td><td>{{ $school['address'] ?? '-' }}</td>
                <td>Tahun Pelajaran</td><td>:</td><td>{{ $yearName }}</td>
            </tr>
        </table>
    </div>

    <div class="title">{{ $settings['title'] }}</div>

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 22px">No</th>
                <th style="width: 165px">Mata Pelajaran</th>
                <th style="width: 50px">{{ $settings['score_label'] }}</th>
                @if ($settings['show_competency'])<th>Capaian Kompetensi</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($student['subjects'] as $row)
                @if ($row['header'])
                    <tr class="group">
                        <td class="center">{{ $row['number'] }}</td>
                        <td colspan="{{ $settings['show_competency'] ? 3 : 2 }}">{{ $row['name'] }}</td>
                    </tr>
                @else
                    <tr>
                        <td class="center">{{ $row['number'] }}</td>
                        <td class="{{ $row['letter'] ? 'sub' : '' }}">{{ $row['letter'] }} {{ $row['name'] }}</td>
                        <td class="center"><b>{{ $row['score'] ?? '-' }}</b></td>
                        @if ($settings['show_competency'])<td class="cap">{{ $row['description'] ?? '-' }}</td>@endif
                    </tr>
                @endif
            @endforeach
            @if ($settings['show_total_row'])
                <tr>
                    <td colspan="2" class="center"><b>Jumlah</b></td>
                    <td class="center"><b>{{ collect($student['subjects'])->where('header', false)->sum(fn ($r) => $r['score'] ?? 0) }}</b></td>
                    @if ($settings['show_competency'])<td></td>@endif
                </tr>
            @endif
        </tbody>
    </table>

    <table class="foot"><tr><td>{{ $footer }}</td><td style="text-align: right">Halaman 1</td></tr></table>
    <div class="page-break"></div>

    {{-- HALAMAN 2 --}}
    @if ($student['character'] !== [])
        <div class="sec" style="margin-top: 0">Kokurikuler</div>
        <table class="grid">
            <thead><tr><th style="width: 22px">No</th><th style="width: 150px">Dimensi</th><th style="width: 90px">Capaian</th><th>Deskripsi</th></tr></thead>
            <tbody>
                @foreach ($student['character'] as $i => $dimension)
                    <tr>
                        <td class="center">{{ $i + 1 }}</td>
                        <td>{{ $dimension['name'] }}</td>
                        <td class="center">{{ $dimension['level_label'] }}</td>
                        <td class="cap">{{ $dimension['description'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($settings['show_extracurricular'])
    <div class="sec" @if ($student['character'] === []) style="margin-top: 0" @endif>Ekstrakurikuler</div>
    <table class="grid">
        <thead><tr><th style="width: 22px">No</th><th style="width: 180px">Kegiatan</th><th style="width: 60px">Predikat</th><th>Keterangan</th></tr></thead>
        <tbody>
            @forelse ($student['extracurriculars'] as $i => $activity)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>{{ $activity['name'] }}</td>
                    <td class="center">{{ $activity['grade'] ?? '-' }}</td>
                    <td class="cap">{{ $activity['notes'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td class="center">-</td><td colspan="3">-</td></tr>
            @endforelse
        </tbody>
    </table>

    @endif

    @if ($settings['show_achievement'])
    <div class="sec">Prestasi</div>
    <table class="grid">
        <thead><tr><th style="width: 22px">No</th><th>Prestasi</th><th style="width: 70px">Tingkat</th><th style="width: 55px">Peringkat</th><th style="width: 130px">Penyelenggara</th></tr></thead>
        <tbody>
            @forelse ($student['achievements'] as $i => $achievement)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>{{ $achievement['title'] }}</td>
                    <td class="center">{{ $achievement['level'] }}</td>
                    <td class="center">{{ $achievement['rank'] }}</td>
                    <td>{{ $achievement['organizer'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td class="center">-</td><td colspan="4">-</td></tr>
            @endforelse
        </tbody>
    </table>

    @endif

    @if ($settings['show_attendance'])
    <div class="sec">Ketidakhadiran</div>
    <table class="grid" style="width: 60%">
        <tbody>
            <tr><td style="width: 55%">Sakit</td><td class="center" style="width: 20%">{{ $student['attendance']['sick'] }}</td><td>Hari</td></tr>
            <tr><td>Izin</td><td class="center">{{ $student['attendance']['permit'] }}</td><td>Hari</td></tr>
            <tr><td>Tanpa Keterangan</td><td class="center">{{ $student['attendance']['absent'] }}</td><td>Hari</td></tr>
        </tbody>
    </table>

    @endif

    @if (! empty($student['discipline']))
    @php($disc = $student['discipline'])
    <div class="sec">Kedisiplinan, Akhlak &amp; Mutabaah</div>
    <table class="grid">
        <tbody>
            <tr>
                <td style="width: 26%">Kedisiplinan (Terlambat)</td>
                <td style="width: 24%" class="center">{{ $disc['late'] }} kali</td>
                <td style="width: 26%">Mutabaah Pembiasaan</td>
                <td style="width: 24%" class="center">
                    @if ($disc['habit_pct'] !== null)
                        {{ $disc['habit_pct'] }}% ({{ $disc['habit_log_days'] }}/{{ $disc['habit_days'] }} hari)
                    @else
                        -
                    @endif
                </td>
            </tr>
            <tr>
                <td>Poin Kebaikan / Prestasi</td>
                <td class="center">+{{ $disc['merit_points'] }} poin</td>
                <td>Poin Pelanggaran</td>
                <td class="center">
                    -{{ $disc['violation_points'] }} poin
                    @if ($disc['severity']['ringan'] + $disc['severity']['sedang'] + $disc['severity']['berat'] > 0)
                        (R:{{ $disc['severity']['ringan'] }}, S:{{ $disc['severity']['sedang'] }}, B:{{ $disc['severity']['berat'] }})
                    @endif
                </td>
            </tr>
            @if ($disc['highlights'] !== [])
                <tr>
                    <td>Catatan Perilaku Terbaru</td>
                    <td colspan="3">
                        @foreach ($disc['highlights'] as $item)
                            <div>• {{ $item['date'] }} — {{ $item['category'] === 'merit' ? '+' : '-' }}{{ $item['points'] }} poin: {{ $item['title'] }}</div>
                        @endforeach
                    </td>
                </tr>
            @endif
        </tbody>
    </table>
    @endif

    @if ($settings['show_homeroom_note'])
    <div class="sec">Catatan Wali Kelas</div>
    <div class="box">{{ $student['attendance']['note'] !== '' ? $student['attendance']['note'] : '-' }}</div>
    @endif

    @if ($settings['show_parent_response'])
        <div class="sec">Tanggapan Orang Tua/Wali</div>
        <div class="box"></div>
    @endif

    @if ($student['promotion'])
        <div class="sec">Keputusan</div>
        <div class="box" style="min-height: 0">Berdasarkan pencapaian seluruh kompetensi, peserta didik dinyatakan: <b>{{ $student['promotion'] }}</b></div>
    @endif

    <table class="sig">
        <tr>
            <td style="width: 48%; padding-left: 20px">Orang Tua/Wali</td>
            <td style="width: 52%; padding-left: 60px">{{ $settings['place'] !== '' ? $settings['place'].', ' : '' }}{{ $printedOn }}<br>Wali Kelas</td>
        </tr>
        <tr><td style="height: 46px"></td><td></td></tr>
        <tr>
            <td style="padding-left: 20px"><div style="width: 140px; border-bottom: 1px solid #000"></div></td>
            <td style="padding-left: 60px"><b>{{ $homeroom['name'] ?? '' }}</b><br>NIP. {{ $homeroom['nip'] ?? '-' }}</td>
        </tr>
        <tr>
            <td colspan="2" style="text-align: center; padding-top: 18px">
                Mengetahui<br>{{ $head['title'] }}
                <div style="height: 46px"></div>
                <b>{{ $head['name'] ?? '' }}</b><br>NIP. {{ $head['nip'] ?? '-' }}
            </td>
        </tr>
    </table>

    <table class="foot" style="margin-top: 24px"><tr><td>{{ $footer }}</td><td style="text-align: right">Halaman 2</td></tr></table>
    @if (! $loop->last)
        <div class="page-break"></div>
    @endif
@endforeach
</body>
</html>
