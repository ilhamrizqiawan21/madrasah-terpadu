{{-- Kuitansi pembayaran tagihan siswa (A5 lanskap). --}}
@extends('pdf.layouts.document', ['compact' => true, 'margin' => '9mm 11mm 13mm 11mm', 'title' => 'Kuitansi '.$receiptNumber])

@section('content')
    <table style="width: 100%; margin-bottom: 6px;">
        <tr>
            <td><span style="font-size: 12.5px; font-weight: bold; letter-spacing: 0.4px;">KUITANSI PEMBAYARAN</span></td>
            <td class="right"><span class="muted">No.</span> <span class="bold" style="font-size: 11px;">{{ $receiptNumber }}</span></td>
        </tr>
    </table>

    <table style="width: 100%; margin-bottom: 6px;">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <table class="kv">
                    <tr><td class="k">Siswa</td><td class="sep">:</td><td class="bold">{{ $studentName }}</td></tr>
                    <tr><td class="k">NIS</td><td class="sep">:</td><td>{{ $studentNis }}</td></tr>
                    <tr><td class="k">Unit</td><td class="sep">:</td><td>{{ $unitName }}</td></tr>
                </table>
            </td>
            <td style="vertical-align: top;">
                <table class="kv">
                    <tr><td class="k">Tanggal</td><td class="sep">:</td><td>{{ $paidAt }}</td></tr>
                    <tr><td class="k">Metode</td><td class="sep">:</td><td>{{ $methodLabel }}@if($reference) ({{ $reference }})@endif</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr><th style="width: 22px;">No</th><th>Rincian tagihan</th><th style="width: 26%;">Jenis</th><th style="width: 22%;">Nominal</th></tr>
        </thead>
        <tbody>
            @foreach($rows as $i => $row)
                <tr>
                    <td class="no">{{ $i + 1 }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['fee_type'] }}</td>
                    <td class="num">{{ $row['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="3" class="right">Total dibayar</td><td class="num">{{ $totalFormatted }}</td></tr>
        </tfoot>
    </table>

    @if($isReversed)
        <div class="box" style="margin-top: 6px; border-color: #b91c1c; color: #9b1c1c; font-weight: bold;">
            PEMBAYARAN DIBATALKAN: {{ $reversalReason }}
        </div>
    @endif

    <table style="width: 100%; margin-top: 10px; page-break-inside: avoid;">
        <tr>
            <td class="small muted" style="vertical-align: bottom; width: 55%;">
                Kuitansi ini sah tanpa tanda tangan basah bila dicetak dari sistem {{ $kop['app_name'] }}.
                Simpan sebagai bukti pembayaran.
            </td>
            <td class="center" style="vertical-align: top;">
                <div>{{ $kop['city'] ? $kop['city'].', ' : '' }}{{ \Illuminate\Support\Str::before($paidAt, ' ') }}</div>
                <div>Penerima,</div>
                <div style="height: 34px;"></div>
                <div class="bold" style="text-decoration: underline;">{{ $cashierLabel }}</div>
            </td>
        </tr>
    </table>
@endsection
