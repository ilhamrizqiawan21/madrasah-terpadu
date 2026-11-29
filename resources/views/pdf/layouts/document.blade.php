{{--
    Layout dasar dokumen PDF: kop + isi + kaki halaman bernomor.
    Variabel: $kop (Letterhead::forUnit), $title; opsional $compact, $margin, $hideFooter, $noKop (kop dicetak sendiri per halaman).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'Dokumen' }}</title>
    <style>
        @include('pdf.partials.styles')
        @yield('styles')
    </style>
</head>
<body>
    @unless ($hideFooter ?? false)
        <div class="doc-footer">
            <table style="width: 100%;"><tr>
                <td>{{ $kop['app_name'] }} · Dicetak {{ \Carbon\CarbonImmutable::now('Asia/Makassar')->format('d/m/Y H.i') }} WITA</td>
            </tr></table>
        </div>
    @endunless
    @unless ($noKop ?? false)
        @include('pdf.partials.letterhead', ['kop' => $kop, 'compact' => $compact ?? false])
    @endunless
    @yield('content')
</body>
</html>
