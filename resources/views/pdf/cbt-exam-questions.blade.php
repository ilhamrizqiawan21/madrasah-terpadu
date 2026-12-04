<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Soal Ujian — {{ $exam->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #0f172a; line-height: 1.45; margin: 18px 24px; }
        .kop-table { width: 100%; border-collapse: collapse; border-bottom: 3px double #0f172a; padding-bottom: 6px; margin-bottom: 10px; }
        .kop-logo { width: 64px; vertical-align: middle; text-align: center; padding-bottom: 6px; }
        .kop-logo img { max-height: 58px; max-width: 58px; }
        .kop-text { text-align: center; vertical-align: middle; padding-bottom: 6px; }
        .kop-foundation { font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; }
        .kop-school { font-size: 14px; font-weight: bold; text-transform: uppercase; margin: 2px 0; }
        .kop-address { font-size: 9px; color: #334155; }
        .exam-header { text-align: center; margin: 8px 0 10px; }
        .exam-title { font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .exam-year { font-size: 10.5px; font-weight: bold; margin-top: 2px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 10px; }
        .meta-table td { border: 1px solid #475569; padding: 4px 7px; vertical-align: top; }
        .meta-label { width: 18%; font-weight: bold; background: #f8fafc; }
        .meta-val { width: 32%; }
        .section-title { font-size: 11px; font-weight: bold; margin: 12px 0 2px; }
        .section-instr { font-size: 10px; font-style: italic; margin-bottom: 8px; color: #334155; }
        .question { margin-bottom: 10px; page-break-inside: avoid; }
        .q-row { width: 100%; border-collapse: collapse; }
        .q-num { width: 22px; vertical-align: top; font-weight: bold; }
        .q-content { vertical-align: top; }
        .q-body { white-space: pre-wrap; margin-bottom: 4px; }
        .rtl { direction: rtl; text-align: right; font-size: 12.5px; }
        .q-image { margin: 4px 0 6px; max-height: 140px; }
        .opt-table { width: 100%; border-collapse: collapse; margin-top: 2px; }
        .opt-table td { width: 50%; padding: 1.5px 8px 1.5px 0; vertical-align: top; }
        .match-list { margin: 3px 0 0; padding: 0; list-style: none; }
        .match-list li { margin-bottom: 3px; }
        .essay-lines { margin-top: 6px; }
        .essay-line { border-bottom: 1px dotted #94a3b8; height: 18px; }
        .key-section { margin-top: 20px; border-top: 2px solid #0f172a; padding-top: 10px; page-break-before: auto; }
        .key-title { font-size: 11.5px; font-weight: bold; margin-bottom: 6px; text-transform: uppercase; }
        .key-list { font-size: 10px; color: #1e293b; }
    </style>
</head>
<body>
    <table class="kop-table">
        <tr>
            @if($logoDataUri)
                <td class="kop-logo">
                    <img src="{{ $logoDataUri }}" alt="Logo">
                </td>
            @endif
            <td class="kop-text">
                <div class="kop-foundation">{{ $identity['foundation_name'] }}</div>
                <div class="kop-school">{{ $unitName }}</div>
                @php
                    $addrParts = array_filter([$identity['address'], $identity['city'], $identity['phone'] ? 'Telp. '.$identity['phone'] : null]);
                @endphp
                @if($addrParts !== [])
                    <div class="kop-address">{{ implode(' · ', $addrParts) }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="exam-header">
        <div class="exam-title">{{ $exam->title }}</div>
        @if($academicYearLabel)
            <div class="exam-year">TAHUN PELAJARAN {{ $academicYearLabel }}</div>
        @endif
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Mata Pelajaran</td>
            <td class="meta-val">{{ $exam->subject->name }}</td>
            <td class="meta-label">Hari / Tanggal</td>
            <td class="meta-val">........................................</td>
        </tr>
        <tr>
            <td class="meta-label">Kelas / Ruang</td>
            <td class="meta-val">........................................</td>
            <td class="meta-label">Waktu</td>
            <td class="meta-val">{{ $exam->duration_minutes }} menit</td>
        </tr>
        <tr>
            <td class="meta-label">Nama / No. Peserta</td>
            <td class="meta-val">........................................</td>
            <td class="meta-label">Nilai</td>
            <td class="meta-val"></td>
        </tr>
    </table>

    @php $number = 1; @endphp
    @foreach($sections as $section)
        <div class="section-title">{{ $section['letter'] }}. {{ $section['heading'] }}</div>
        <div class="section-instr">{{ $section['instruction'] }}</div>

        @foreach($section['items'] as $q)
            <div class="question">
                <table class="q-row">
                    <tr>
                        <td class="q-num">{{ $number }}.</td>
                        <td class="q-content">
                            <div class="q-body {{ $q->is_rtl ? 'rtl' : '' }}">{{ $q->body }}</div>

                            @if(!empty($images[$q->id]))
                                <img class="q-image" src="{{ $images[$q->id] }}" alt="Gambar soal {{ $number }}">
                            @endif

                            @if($q->type === \App\Enums\ExamQuestionType::Mcq && $q->options->isNotEmpty())
                                <table class="opt-table">
                                    @foreach($q->options->chunk(2) as $pair)
                                        <tr>
                                            @foreach($pair as $opt)
                                                <td><strong>{{ $opt->label }}.</strong> {{ $opt->body }}</td>
                                            @endforeach
                                            @if($pair->count() === 1)
                                                <td></td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </table>
                            @elseif($q->type === \App\Enums\ExamQuestionType::Matching && $q->options->isNotEmpty())
                                <ul class="match-list">
                                    @foreach($q->options as $opt)
                                        <li><strong>{{ $opt->label }}.</strong> {{ $opt->body }} &nbsp;→&nbsp; ( ................ )</li>
                                    @endforeach
                                </ul>
                            @elseif($q->type === \App\Enums\ExamQuestionType::EssayPaper)
                                <div class="essay-lines">
                                    <div class="essay-line"></div>
                                    <div class="essay-line"></div>
                                    <div class="essay-line"></div>
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>
            </div>
            @php $number++; @endphp
        @endforeach
    @endforeach

    @if($includeKey && $questions->isNotEmpty())
        <div class="key-section">
            <div class="key-title">Kunci Jawaban</div>
            <div class="key-list">
                @foreach($questions as $index => $q)
                    <div>
                        <strong>No. {{ $index + 1 }} ({{ $q->type->label() }}):</strong>
                        @if(is_array($q->answer_key) && isset($q->answer_key['correct']))
                            {{ $q->answer_key['correct'] }}
                        @elseif(is_array($q->answer_key) && isset($q->answer_key['pairs']) && is_array($q->answer_key['pairs']))
                            {{ collect($q->answer_key['pairs'])->map(fn ($v, $k) => "{$k} → {$v}")->implode('; ') }}
                        @else
                            Dinilai manual oleh guru
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</body>
</html>
