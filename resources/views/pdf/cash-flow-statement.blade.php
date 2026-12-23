{{-- Laporan Arus Kas menurut aktivitas (CashFlowStatementExport). --}}
@extends('pdf.layouts.document')

@section('content')
    <style>
        .flow { width: 100%; border-collapse: collapse; margin-top: 4px; font-size: 9.5px; line-height: 1.15; }
        .flow th { background: #1e5c3a; color: #ffffff; padding: 4px 6px; text-align: center; }
        .flow td { padding: 2.5px 6px; border-bottom: 1px solid #b7cfc1; vertical-align: top; }
        .flow .no { width: 26px; text-align: right; }
        .flow .amount { width: 130px; text-align: right; white-space: nowrap; }
        .flow .section td { background: #dceee3; color: #1e5c3a; font-weight: bold; }
        .flow .subtotal td, .flow .total td { background: #edf7f1; color: #1e5c3a; font-weight: bold; }
        .flow .plain td { font-weight: bold; }
        .flow .total td { border-bottom: 2px solid #1e5c3a; }
    </style>
    <div class="doc-title">Laporan Arus Kas</div>
    <div class="doc-subtitle">{{ $periodTitle }}<br>(Dalam Rupiah)</div>

    <table class="flow">
        <thead>
            <tr><th class="no">No</th><th>Keterangan</th><th class="amount">{{ $column }}</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr class="{{ $row['kind'] }}">
                    @if ($row['kind'] === 'section')
                        <td colspan="3">{{ $row['label'] }}</td>
                    @else
                        <td class="no">{{ $row['no'] }}</td>
                        <td>{{ $row['label'] }}</td>
                        <td class="amount">{{ match (true) { $row['amount'] === 0 => '-', $row['amount'] < 0 => '('.number_format(-$row['amount'], 0, ',', '.').')', default => number_format($row['amount'], 0, ',', '.') } }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('pdf.partials.signature', [
        'kop' => $kop, 'leftTitle' => $kop['signer_title'], 'leftName' => $kop['signer_name'], 'signTitle' => 'Bendahara', 'signName' => '',
    ])
@endsection
