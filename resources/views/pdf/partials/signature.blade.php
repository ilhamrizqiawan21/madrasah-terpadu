{{--
    Blok tanda tangan kanan (dan opsional kiri "Mengetahui").
    Variabel: $kop; opsional $signDate (string), $signTitle, $signName, $signNip, $leftTitle, $leftName, $leftCaption.
--}}
@php
    $signDate ??= \Carbon\CarbonImmutable::now('Asia/Makassar')->locale('id')->translatedFormat('j F Y');
    $place = $kop['city'] ? $kop['city'].', ' : '';
    $signTitle ??= $kop['signer_title'];
    $signName ??= $kop['signer_name'];
@endphp
<table style="width: 100%; margin-top: 18px; page-break-inside: avoid;">
    <tr>
        <td style="width: 50%; vertical-align: top; text-align: center;">
            @isset($leftTitle)
                <div>{{ $leftCaption ?? 'Mengetahui,' }}</div>
                <div>{{ $leftTitle }}</div>
                <div style="height: 52px;"></div>
                <div class="bold" style="text-decoration: underline;">{{ $leftName ?: '(...............................)' }}</div>
            @endisset
        </td>
        <td style="width: 50%; vertical-align: top; text-align: center;">
            <div>{{ $place }}{{ $signDate }}</div>
            <div>{{ $signTitle }}</div>
            <div style="height: 52px;"></div>
            <div class="bold" style="text-decoration: underline;">{{ $signName ?: '(...............................)' }}</div>
            @if (! empty($signNip))
                <div>NIP. {{ $signNip }}</div>
            @endif
        </td>
    </tr>
</table>
