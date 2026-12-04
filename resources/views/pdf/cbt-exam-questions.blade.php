<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Soal Ujian — {{ $exam->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.5; margin: 24px; }
        .header { border-bottom: 2px solid #1b5e41; padding-bottom: 10px; margin-bottom: 18px; }
        .school { font-size: 13px; font-weight: bold; color: #1b5e41; text-transform: uppercase; }
        .title { font-size: 15px; font-weight: bold; margin: 4px 0 2px; }
        .meta { font-size: 10px; color: #475569; }
        .question { margin-bottom: 16px; page-break-inside: avoid; }
        .q-head { font-weight: bold; margin-bottom: 4px; }
        .q-type { font-size: 9px; color: #475569; font-weight: normal; border: 1px solid #cbd5e1; padding: 1px 5px; border-radius: 3px; margin-left: 6px; }
        .q-body { margin: 4px 0 8px 18px; white-space: pre-wrap; }
        .rtl { direction: rtl; text-align: right; font-size: 13px; }
        .q-image { margin: 6px 0 8px 18px; max-height: 160px; }
        .options { margin: 4px 0 4px 24px; padding: 0; list-style: none; }
        .options li { margin-bottom: 3px; }
        .essay-lines { margin: 8px 0 4px 18px; }
        .essay-line { border-bottom: 1px dashed #94a3b8; height: 20px; }
        .key-section { margin-top: 24px; border-top: 1px solid #cbd5e1; padding-top: 12px; page-break-inside: avoid; }
        .key-title { font-size: 12px; font-weight: bold; margin-bottom: 6px; }
        .key-list { font-size: 10px; color: #334155; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $schoolName }}</div>
        <div class="title">{{ $exam->title }}</div>
        <div class="meta">
            Mata Pelajaran: {{ $exam->subject->code }} — {{ $exam->subject->name }}
            &nbsp;·&nbsp; Durasi: {{ $exam->duration_minutes }} menit
            &nbsp;·&nbsp; Jumlah Soal: {{ $questions->count() }} butir
        </div>
    </div>

    @foreach($questions as $index => $q)
        <div class="question">
            <div class="q-head">
                {{ $index + 1 }}.
                <span class="q-type">{{ $q->type->label() }}</span>
            </div>
            <div class="q-body {{ $q->is_rtl ? 'rtl' : '' }}">{{ $q->body }}</div>

            @if(!empty($images[$q->id]))
                <img class="q-image" src="{{ $images[$q->id] }}" alt="Gambar soal {{ $index + 1 }}">
            @endif

            @if($q->options->isNotEmpty())
                <ul class="options">
                    @foreach($q->options as $opt)
                        <li><strong>{{ $opt->label }}.</strong> {{ $opt->body }}</li>
                    @endforeach
                </ul>
            @endif

            @if($q->type === \App\Enums\ExamQuestionType::EssayPaper)
                <div class="essay-lines">
                    <div class="essay-line"></div>
                    <div class="essay-line"></div>
                    <div class="essay-line"></div>
                </div>
            @endif
        </div>
    @endforeach

    @if($questions->isNotEmpty())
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
