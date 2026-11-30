{{--
    Jadwal induk unit (U-16 / T-1707): satu tabel per hari (baris = jam, kolom = rombel), lalu rekap beban guru bertanda tangan kepala sekolah.
    $data: LessonScheduleExport::build(); $heading, $subtitle, $signNip.
--}}
@extends('pdf.layouts.document', ['margin' => '10mm 10mm 14mm 10mm', 'compact' => true])

@section('styles')
    table.tt { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 8px; }
    table.tt th, table.tt td { border: 0.6px solid #9aa5b1; padding: 3px; vertical-align: middle; }
    table.tt thead th { background: #e8f1ec; color: #12372a; font-size: 8.5px; text-align: center; }
    table.tt td.period { width: 58px; background: #f7f9f8; text-align: center; }
    table.tt td.period .p { font-weight: bold; font-size: 8px; }
    table.tt td.period .t { font-size: 7px; color: #52606d; }
    table.tt td.cell { text-align: center; }
    table.tt td.cell .s { font-weight: bold; font-size: 8px; }
    table.tt td.cell .x { font-size: 6.5px; color: #52606d; }
    table.tt tr.note td { background: #f1f3f2; color: #616e7c; text-align: center; font-size: 7px; font-style: italic; }
    .day { font-weight: bold; font-size: 10px; color: #12372a; margin: 6px 0 3px; }
    .day-block { page-break-inside: avoid; }
    table.recap { width: 100%; border-collapse: collapse; }
    table.recap th, table.recap td { border: 0.6px solid #9aa5b1; padding: 4px; font-size: 9px; vertical-align: top; }
    table.recap thead th { background: #e8f1ec; color: #12372a; text-align: center; }
    table.recap td.num { text-align: right; }
    .page-break { page-break-before: always; }
@endsection

@section('content')
    <div class="doc-title">{{ $heading }}</div>
    <div class="doc-subtitle">{{ $subtitle }}</div>

    @forelse ($data['days'] as $day)
        <div class="day-block">
            <div class="day">{{ $day['label'] }}</div>
            <table class="tt">
                <thead>
                    <tr>
                        <th style="width: 58px;">Jam</th>
                        @foreach ($data['classrooms'] as $classroom)
                            <th>{{ $classroom['name'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($day['rows'] as $row)
                        <tr @class(['note' => ! $row['is_lesson']])>
                            <td class="period"><div class="p">{{ $row['label'] }}</div><div class="t">{{ $row['time'] }}</div></td>
                            @if (! $row['is_lesson'])
                                <td colspan="{{ count($data['classrooms']) }}">{{ $row['note'] }}</td>
                            @else
                                @foreach ($row['cells'] as $cell)
                                    <td class="cell">
                                        @if ($cell)
                                            <div class="s">{{ $cell['code'] }}</div>
                                            <div class="x">{{ $cell['teachers'] }}</div>
                                        @endif
                                    </td>
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p class="empty">Belum ada hari sekolah atau jam pelajaran untuk unit ini.</p>
    @endforelse

    <div class="page-break"></div>
    <div class="doc-title">Rekap Beban Mengajar</div>
    <div class="doc-subtitle">{{ $subtitle }}</div>
    <table class="recap">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 150px;">Nama guru</th>
                <th style="width: 110px;">NIP</th>
                <th>Rincian (JP)</th>
                <th style="width: 48px;">Total JP</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($data['recap'] as $i => $row)
                <tr>
                    <td class="num">{{ $i + 1 }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['nip'] ?? '-' }}</td>
                    <td>{{ implode('; ', $row['items']) }}</td>
                    <td class="num">{{ $row['total'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">Belum ada jadwal terisi.</td></tr>
            @endforelse
            <tr>
                <td></td>
                <td colspan="3" class="bold">Jumlah</td>
                <td class="num bold">{{ $data['total'] }}</td>
            </tr>
        </tbody>
    </table>

    @include('pdf.partials.signature', ['kop' => $kop, 'signNip' => $signNip])
@endsection
