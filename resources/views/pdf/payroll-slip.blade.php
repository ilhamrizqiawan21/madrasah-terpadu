{{-- Slip gaji pegawai. --}}
@extends('pdf.layouts.document', ['compact' => true, 'margin' => '10mm 12mm 14mm 12mm', 'title' => 'Slip gaji '.$name])

@section('content')
    <table style="width: 100%; margin-bottom: 8px;">
        <tr>
            <td><span style="font-size: 12.5px; font-weight: bold; letter-spacing: 0.4px;">SLIP GAJI · {{ mb_strtoupper($period) }}</span></td>
            <td class="right"><span class="muted">No.</span> <span class="bold">{{ $number }}</span></td>
        </tr>
    </table>

    <table style="width: 100%; margin-bottom: 8px;">
        <tr>
            <td style="width: 50%;"><table class="kv">
                <tr><td class="k">Nama</td><td class="sep">:</td><td class="bold">{{ $name }}</td></tr>
                <tr><td class="k">NIP</td><td class="sep">:</td><td>{{ $nip ?: '-' }}</td></tr>
            </table></td>
            <td><table class="kv">
                <tr><td class="k">Unit</td><td class="sep">:</td><td>{{ $unit }}</td></tr>
                <tr><td class="k">Jabatan</td><td class="sep">:</td><td>{{ $position ?: '-' }}</td></tr>
            </table></td>
        </tr>
    </table>

    <table style="width: 100%;">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 5px;">
                <table class="grid">
                    <thead><tr><th>Pendapatan</th><th style="width: 38%;">Jumlah</th></tr></thead>
                    <tbody>
                        @foreach($earnings as [$label, $amount])
                            <tr><td>{{ $label }}</td><td class="num">{{ $amount }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Pendapatan kotor</td><td class="num">{{ $gross }}</td></tr></tfoot>
                </table>
            </td>
            <td style="width: 50%; vertical-align: top; padding-left: 5px;">
                <table class="grid">
                    <thead><tr><th>Potongan</th><th style="width: 38%;">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse($deductions as [$label, $amount])
                            <tr><td>{{ $label }}</td><td class="num">{{ $amount }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="empty">Tidak ada potongan</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td>Total potongan</td><td class="num">{{ $totalDeductions }}</td></tr></tfoot>
                </table>
            </td>
        </tr>
    </table>

    <div class="box" style="margin-top: 10px; border: 1.4px solid #12372a;">
        <table style="width: 100%;"><tr>
            <td class="bold">Gaji bersih diterima</td>
            <td class="right bold" style="font-size: 13px;">{{ $net }}</td>
        </tr></table>
    </div>
    <div class="small" style="margin-top: 4px;">
        Status: <span class="badge {{ str_starts_with($status, 'DIBATALKAN') ? 'badge-bad' : 'badge-ok' }}">{{ $status }}</span>
        @if($notes) · Catatan: {{ $notes }}@endif
    </div>

    <div class="right" style="margin-top: 14px;">{{ $city ? $city.', ' : '' }}{{ $printedAt }}</div>
    <table style="width: 100%; margin-top: 4px; page-break-inside: avoid;" class="center">
        <tr>
            <td style="width: 50%;">Penerima,<div style="height: 46px;"></div><span class="bold" style="text-decoration: underline;">{{ $name }}</span></td>
            <td style="width: 50%;">Bendahara,<div style="height: 46px;"></div>(..............................)</td>
        </tr>
    </table>
@endsection
