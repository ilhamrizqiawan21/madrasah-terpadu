{{-- Leger nilai rapor per rombel (ADR-043, T-1806). Data dari App\Services\ReportGrades\LedgerService. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Leger {{ $ledger['term_code'] }} {{ $ledger['classroom'] }}</title>
    <style>
        @page { margin: 10mm 12mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #000; }
        h1 { font-size: 12px; text-align: center; margin: 4px 0 2px; }
        .sub { text-align: center; font-size: 9px; margin-bottom: 8px; }
        table.grid { width: 100%; border-collapse: collapse; }
        .grid th, .grid td { border: 0.6px solid #000; padding: 2.5px 3px; text-align: center; }
        .grid th { font-weight: bold; background: #f2f2f2; }
        .name { text-align: left !important; }
        .below { text-decoration: underline; font-weight: bold; }
        .avg td { font-weight: bold; background: #f7f7f7; }
        .legend { margin-top: 8px; font-size: 8px; }
    </style>
</head>
<body>
    @include('pdf.partials.letterhead', ['kop' => $kop, 'compact' => true])
    <h1>LEGER NILAI {{ $ledger['term_code'] }}</h1>
    <div class="sub">Kelas {{ $ledger['classroom'] }} · {{ $ledger['year'] }}@if ($ledger['mode'] !== 'report') · {{ $ledger['mode_label'] }}@endif</div>

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 18px">No</th>
                <th style="width: 62px">NISN</th>
                <th>Nama</th>
                @foreach ($ledger['subjects'] as $subject)
                    <th>{{ $subject['code'] }}</th>
                @endforeach
                <th>Jumlah</th>
                <th>Rerata</th>
                <th>Rank</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($ledger['rows'] as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['nisn'] ?? $row['nis'] }}</td>
                    <td class="name">{{ $row['name'] }}</td>
                    @foreach ($row['scores'] as $index => $score)
                        <td class="{{ $row['below'][$index] ? 'below' : '' }}">{{ $score ?? '-' }}</td>
                    @endforeach
                    <td>{{ $row['total'] ?? '-' }}</td>
                    <td>{{ $row['average'] ?? '-' }}</td>
                    <td>{{ $row['rank'] ?? '-' }}</td>
                </tr>
            @endforeach
            <tr class="avg">
                <td colspan="3" class="name">Rerata kelas</td>
                @foreach ($ledger['subjects'] as $subject)
                    <td>{{ $subject['average'] ?? '-' }}</td>
                @endforeach
                <td colspan="3"></td>
            </tr>
        </tbody>
    </table>

    <div class="legend">
        Nilai bergaris bawah = di bawah KKTP.
        @foreach ($ledger['subjects'] as $subject)
            {{ $subject['code'] }}: {{ $subject['name'] }} (KKTP {{ $subject['kktp'] }}){{ $loop->last ? '.' : ';' }}
        @endforeach
    </div>
</body>
</html>
