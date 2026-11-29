{{-- Bukti kas masuk/keluar (voucher). --}}
@extends('pdf.layouts.document', ['compact' => true, 'margin' => '10mm 12mm 14mm 12mm', 'title' => $title.' '.$number])

@section('content')
    <table style="width: 100%; margin-bottom: 8px;">
        <tr>
            <td><span style="font-size: 12.5px; font-weight: bold; letter-spacing: 0.4px;">{{ mb_strtoupper($title) }}</span></td>
            <td class="right"><span class="muted">No.</span> <span class="bold">{{ $number }}</span></td>
        </tr>
    </table>

    <table class="kv" style="width: 100%;">
        <tr><td class="k" style="width: 90px;">Tanggal</td><td class="sep">:</td><td>{{ $date }}</td></tr>
        <tr><td class="k">{{ $partyLabel }}</td><td class="sep">:</td><td class="bold">{{ $party ?: '-' }}</td></tr>
        <tr><td class="k">Pos akun</td><td class="sep">:</td><td>{{ $account }}</td></tr>
        @if($funding)<tr><td class="k">Sumber dana</td><td class="sep">:</td><td>{{ $funding }}</td></tr>@endif
        <tr><td class="k">Uraian</td><td class="sep">:</td><td>{{ $description }}</td></tr>
        <tr><td class="k">Kas</td><td class="sep">:</td><td>{{ $box }}@if($reference) · No. ref {{ $reference }}@endif</td></tr>
    </table>

    <table style="width: 100%; margin-top: 10px;">
        <tr>
            <td style="width: 38%;">
                <div class="box" style="border: 1.4px solid #12372a; font-size: 14px; font-weight: bold; text-align: center;">{{ $amount }}</div>
            </td>
            <td style="padding-left: 10px; vertical-align: middle;" class="muted"><em>Terbilang: {{ ucfirst($words) }}</em></td>
        </tr>
    </table>

    @if($reversal)
        <div class="box" style="margin-top: 8px; border-color: #b91c1c; color: #9b1c1c; font-weight: bold;">{{ $reversal }}</div>
    @endif

    <div class="right" style="margin-top: 12px;">{{ $city ? $city.', ' : '' }}{{ $date }}</div>
    <table style="width: 100%; margin-top: 4px; page-break-inside: avoid;" class="center">
        <tr>
            <td style="width: 33%;">{{ $isIn ? 'Penyetor' : 'Penerima' }},<div style="height: 46px;"></div>(..............................)</td>
            <td style="width: 34%;">Bendahara,<div style="height: 46px;"></div><span class="bold" style="text-decoration: underline;">{{ $recorder }}</span></td>
            <td style="width: 33%;">Mengetahui,<br>{{ $kop['signer_title'] }}<div style="height: 34px;"></div><span class="bold" style="text-decoration: underline;">{{ $kop['signer_name'] ?: '(..............................)' }}</span></td>
        </tr>
    </table>
@endsection
