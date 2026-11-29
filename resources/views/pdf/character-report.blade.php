{{-- Lampiran rapor penilaian karakter: satu halaman per siswa, kop di setiap halaman. --}}
@extends('pdf.layouts.document', ['noKop' => true, 'title' => 'Penilaian karakter '.$classroom])

@section('content')
@forelse ($students as $i => $student)
    <div style="{{ $i > 0 ? 'page-break-before: always;' : '' }}">
        @include('pdf.partials.letterhead', ['kop' => $kop])
        <div class="doc-title">Lampiran Rapor · Penilaian Karakter</div>
        <div class="doc-subtitle">{{ $unit }} · Rombel {{ $classroom }} · Semester {{ $semester }}</div>
        @unless ($approved)
            <div class="center" style="margin-bottom: 8px;"><span class="badge badge-warn">{{ mb_strtoupper($statusLabel) }} — BELUM DISETUJUI KEPALA UNIT</span></div>
        @endunless

        <table class="kv" style="margin-bottom: 8px;">
            <tr><td class="k">Nama</td><td class="sep">:</td><td class="bold">{{ $student['name'] }}</td></tr>
            <tr><td class="k">NIS</td><td class="sep">:</td><td>{{ $student['nis'] }}</td></tr>
        </table>

        <table class="grid">
            <thead><tr><th style="width: 22px;">No</th><th style="width: 26%;">Dimensi</th><th style="width: 20%;">Capaian</th><th>Deskripsi</th></tr></thead>
            <tbody>
                @foreach ($student['dimensions'] as $d => $dimension)
                    <tr>
                        <td class="no">{{ $d + 1 }}</td>
                        <td>{{ $dimension['name'] }}</td>
                        <td class="center bold">{{ $dimension['level_label'] }}</td>
                        <td>{{ $dimension['description'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @include('pdf.partials.signature', [
            'kop' => $kop,
            'signDate' => $approvedAt ?? null,
            'signName' => $approved ? ($approvedBy ?: null) : null,
        ])
    </div>
@empty
    @include('pdf.partials.letterhead', ['kop' => $kop])
    <p class="empty">Belum ada penilaian.</p>
@endforelse
@endsection
