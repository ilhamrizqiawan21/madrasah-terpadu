{{--
    Kop surat bersama. $kop dari App\Services\Documents\Letterhead::forUnit().
    $compact = true untuk dokumen kecil (kuitansi A5/A6, kartu).
--}}
@php($compact = $compact ?? false)
@if ($kop['mode'] === 'image' && $kop['image'])
    <div style="margin-bottom: {{ $compact ? '4px' : '6px' }};">
        <img src="{{ $kop['image'] }}" style="width: 100%; max-height: {{ $compact ? '22mm' : '34mm' }};" alt="Kop surat">
    </div>
@else
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: {{ $compact ? '44px' : '68px' }}; vertical-align: middle; text-align: left;">
                @if ($kop['logo_left'])
                    <img src="{{ $kop['logo_left'] }}" style="height: {{ $compact ? '40px' : '62px' }};" alt="Logo">
                @endif
            </td>
            <td style="text-align: center; vertical-align: middle; padding: 0 6px;">
                @if ($kop['line1'] !== '')
                    <div style="font-size: {{ $compact ? '9px' : '11.5px' }}; font-weight: bold; letter-spacing: 0.3px;">{{ $kop['line1'] }}</div>
                @endif
                <div style="font-size: {{ $compact ? '11px' : '15.5px' }}; font-weight: bold; color: #12372a; text-transform: uppercase; letter-spacing: 0.4px;">{{ $kop['line2'] }}</div>
                @if ($kop['line3'])
                    <div style="font-size: {{ $compact ? '8px' : '9.5px' }}; font-weight: bold;">{{ $kop['line3'] }}</div>
                @endif
                @if ($kop['address'])
                    <div style="font-size: {{ $compact ? '7.5px' : '9px' }}; color: #3e4c59;">{{ $kop['address'] }}</div>
                @endif
                @if ($kop['contact'])
                    <div style="font-size: {{ $compact ? '7.5px' : '9px' }}; color: #3e4c59;">{{ $kop['contact'] }}</div>
                @endif
            </td>
            <td style="width: {{ $compact ? '44px' : '68px' }}; vertical-align: middle; text-align: right;">
                @if ($kop['logo_right'])
                    <img src="{{ $kop['logo_right'] }}" style="height: {{ $compact ? '40px' : '62px' }};" alt="Logo">
                @endif
            </td>
        </tr>
    </table>
    <div style="border-top: {{ $compact ? '1.6px' : '2.4px' }} solid #12372a; margin-top: 4px;"></div>
    <div style="border-top: 0.6px solid #12372a; margin-top: 1.5px; margin-bottom: {{ $compact ? '6px' : '8px' }};"></div>
@endif
