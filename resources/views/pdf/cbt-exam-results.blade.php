<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Hasil Ujian — {{ $exam->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #0f172a; line-height: 1.45; margin: 20px 24px; }
        .kop { text-align: center; border-bottom: 3px double #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
        .kop-foundation { font-size: 10.5px; font-weight: bold; text-transform: uppercase; }
        .kop-school { font-size: 13.5px; font-weight: bold; text-transform: uppercase; margin: 2px 0; }
        .kop-address { font-size: 9px; color: #475569; }
        .title { text-align: center; font-size: 12px; font-weight: bold; text-transform: uppercase; margin-bottom: 4px; }
        .subtitle { text-align: center; font-size: 10px; color: #334155; margin-bottom: 12px; }
        .stats { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .stats td { border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 10px; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; font-size: 10px; }
        table.data th { background: #1b5e41; color: #ffffff; text-align: left; padding: 6px 7px; border: 1px solid #1b5e41; }
        table.data td { padding: 5px 7px; border: 1px solid #cbd5e1; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        .num { text-align: right; }
        .center { text-align: center; }
        .bold { font-weight: bold; }
    </style>
</head>
<body>
    <div class="kop">
        <div class="kop-foundation">{{ $identity['foundation_name'] }}</div>
        <div class="kop-school">{{ $unitName }}</div>
        @php
            $addr = array_filter([$identity['address'], $identity['city'], $identity['phone'] ? 'Telp. '.$identity['phone'] : null]);
        @endphp
        @if($addr !== [])
            <div class="kop-address">{{ implode(' · ', $addr) }}</div>
        @endif
    </div>

    <div class="title">REKAP HASIL UJIAN — {{ $exam->title }}</div>
    <div class="subtitle">
        Mata Pelajaran: {{ $exam->subject->name }}
        @if($classroomName)
            · Rombel: {{ $classroomName }}
        @endif
        · Jumlah Peserta: {{ count($rows) }}
    </div>

    <table class="stats">
        <tr>
            <td><strong>Rata-rata:</strong> {{ $average ?? '—' }}</td>
            <td><strong>Tertinggi:</strong> {{ $highest ?? '—' }}</td>
            <td><strong>Terendah:</strong> {{ $lowest ?? '—' }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th class="center" style="width: 28px;">No</th>
                <th style="width: 90px;">NIS</th>
                <th>Nama Siswa</th>
                <th style="width: 75px;">Rombel</th>
                <th style="width: 90px;">Status</th>
                <th class="num" style="width: 55px;">Otomatis</th>
                <th class="num" style="width: 48px;">Essay</th>
                <th class="num" style="width: 60px;">Nilai Akhir</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>{{ $row['nis'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['classroom'] }}</td>
                    <td>{{ $row['status_label'] }}</td>
                    <td class="num">{{ $row['auto_points'] }}/{{ $row['max_points'] }}</td>
                    <td class="num">{{ $row['essay_points'] ?? '—' }}</td>
                    <td class="num bold">{{ $row['score'] ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="center">Belum ada peserta yang mengerjakan ujian ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
