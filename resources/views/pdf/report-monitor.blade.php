{{-- Rekap progres nilai rapor seluruh kelas untuk kepala madrasah. Data dari App\Services\ReportGrades\ReportMonitorService. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Nilai {{ $code }}</title>
    <style>
        @page { margin: 10mm 12mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #000; }
        h1 { font-size: 12px; text-align: center; margin: 4px 0 2px; }
        h2 { font-size: 10px; margin: 12px 0 4px; }
        .sub { text-align: center; font-size: 9px; margin-bottom: 8px; }
        table.grid { width: 100%; border-collapse: collapse; }
        .grid th, .grid td { border: 0.6px solid #000; padding: 3px 4px; }
        .grid th { font-weight: bold; background: #f2f2f2; }
        .c { text-align: center; }
    </style>
</head>
<body>
    @if ($kop)
        @include('pdf.partials.letterhead', ['kop' => $kop, 'compact' => true])
    @endif
    <h1>REKAP NILAI {{ $code }}</h1>
    <div class="sub">{{ $year }} · Nilai terkirim {{ $dashboard['stats']['submitted'] }} dari {{ $dashboard['stats']['total'] }} mapel-kelas ({{ $dashboard['stats']['percent'] }}%) · Kelas dikunci {{ $dashboard['stats']['locked'] }}/{{ $dashboard['stats']['classes'] }}</div>

    <h2>Progres per Kelas</h2>
    <table class="grid">
        <thead><tr><th>Kelas</th><th>Wali Kelas</th><th>Mapel terkirim</th><th>Status</th><th>Rerata</th><th>Siswa belum tercapai</th></tr></thead>
        <tbody>
            @forelse ($dashboard['classes'] as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['homeroom'] ?? '-' }}</td>
                    <td class="c">{{ $row['submitted'] }}/{{ $row['total'] }}</td>
                    <td class="c">{{ $row['locked'] ? 'Dikunci' : 'Belum dikunci' }}</td>
                    <td class="c">{{ $row['average'] !== null ? str_replace('.', ',', $row['average']) : '-' }}</td>
                    <td class="c">{{ $row['below_students'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c">Belum ada kelas.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Guru Belum Mengirim Nilai</h2>
    <table class="grid">
        <thead><tr><th>Guru</th><th>Mapel</th><th>Kelas</th><th>Belum diisi</th></tr></thead>
        <tbody>
            @forelse ($dashboard['pending'] as $row)
                <tr><td>{{ $row['teacher'] }}</td><td>{{ $row['subject'] }}</td><td>{{ implode(', ', $row['classes']) }}</td><td>{{ $row['missing'] }}</td></tr>
            @empty
                <tr><td colspan="4" class="c">Semua guru sudah mengirim nilai.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
