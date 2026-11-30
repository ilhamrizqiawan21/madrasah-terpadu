{{--
    Jadwal mingguan bentuk grid (baris = jam pelajaran, kolom = hari).
    $rows: list<array{label: string, time: string, is_break: bool, cells: array<int, array{title: string, sub: string|null}|null>}>
    $days: array<int, string>
--}}
@extends('pdf.layouts.document', ['margin' => '10mm 10mm 14mm 10mm'])

@section('styles')
    table.tt { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.tt th, table.tt td { border: 0.6px solid #9aa5b1; padding: 4px; vertical-align: middle; }
    table.tt thead th { background: #e8f1ec; color: #12372a; font-size: 9.5px; text-align: center; }
    table.tt td.period { width: 74px; background: #f7f9f8; text-align: center; }
    table.tt td.period .p { font-weight: bold; font-size: 9px; }
    table.tt td.period .t { font-size: 8px; color: #52606d; }
    table.tt td.cell { text-align: center; height: 30px; }
    table.tt td.cell .s { font-weight: bold; font-size: 9px; }
    table.tt td.cell .x { font-size: 7.5px; color: #52606d; }
    table.tt tr.break td { background: #f1f3f2; color: #616e7c; text-align: center; font-size: 8px; font-style: italic; height: auto; }
@endsection

@section('content')
    <div class="doc-title">{{ $heading }}</div>
    <div class="doc-subtitle">{{ $subtitle }}</div>

    <table class="tt">
        <thead>
            <tr>
                <th style="width: 74px;">Jam</th>
                @foreach ($days as $label)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @if ($row['is_break'])
                    <tr class="break">
                        <td class="period"><div class="p">{{ $row['label'] }}</div><div class="t">{{ $row['time'] }}</div></td>
                        <td colspan="{{ count($days) }}">{{ $row['note'] ?? 'Istirahat' }}</td>
                    </tr>
                @else
                    <tr>
                        <td class="period"><div class="p">{{ $row['label'] }}</div><div class="t">{{ $row['time'] }}</div></td>
                        @foreach (array_keys($days) as $day)
                            @php($cell = $row['cells'][$day] ?? null)
                            <td class="cell">
                                @if ($cell)
                                    <div class="s">{{ $cell['title'] }}</div>
                                    @if ($cell['sub'])<div class="x">{{ $cell['sub'] }}</div>@endif
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endif
            @empty
                <tr><td colspan="{{ count($days) + 1 }}" class="empty">Belum ada jam pelajaran.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($withSignature ?? true)
        @include('pdf.partials.signature', ['kop' => $kop])
    @endif
@endsection
