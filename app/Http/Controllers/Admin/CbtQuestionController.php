<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ExamQuestionType;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CorrectAnswerKeyRequest;
use App\Http\Requests\Admin\ExamQuestionRequest;
use App\Http\Requests\Admin\ImportExamQuestionsRequest;
use App\Http\Resources\ExamQuestionResource;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\User;
use App\Services\Cbt\ExamQuestionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class CbtQuestionController extends Controller
{
    public function __construct(private readonly ExamQuestionService $service) {}

    public function index(Request $request, Exam $exam): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('view', $exam), 404);

        $exam->load('subject');
        $questions = $exam->questions()->with('options')->get();

        return Inertia::render('admin/cbt/questions/index', [
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->title,
                'subject' => $exam->subject->code.' — '.$exam->subject->name,
                'is_locked' => $exam->isLocked(),
                'status' => $exam->status->value,
                'status_label' => $exam->status->label(),
            ],
            'canEdit' => $actor->can('update', $exam) && ! $exam->isLocked(),
            'canCorrectKey' => $actor->can(Permission::CbtManage->value),
            'questions' => ExamQuestionResource::collection($questions)->resolve(),
            'questionTypeOptions' => ExamQuestionType::options(),
        ]);
    }

    public function store(ExamQuestionRequest $request, Exam $exam): RedirectResponse
    {
        $this->service->create($exam, $request->questionData(), $request->imageFile(), $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal berhasil ditambahkan.']);

        return back();
    }

    public function update(ExamQuestionRequest $request, Exam $exam, ExamQuestion $question): RedirectResponse
    {
        abort_unless($question->exam_id === $exam->id, 404);

        $this->service->update(
            $exam,
            $question,
            $request->questionData(),
            $request->imageFile(),
            $request->boolean('remove_image'),
            $this->actor($request),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal berhasil diperbarui.']);

        return back();
    }

    public function destroy(Request $request, Exam $exam, ExamQuestion $question): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('update', $exam), 404);
        abort_if($exam->isLocked(), 403, 'Soal terkunci setelah ujian dimulai.');
        abort_unless($question->exam_id === $exam->id, 404);

        $this->service->delete($exam, $question, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal berhasil dihapus.']);

        return back();
    }

    public function correctKey(CorrectAnswerKeyRequest $request, Exam $exam, ExamQuestion $question): RedirectResponse
    {
        abort_unless($question->exam_id === $exam->id, 404);

        /** @var array<string, mixed> $answerKey */
        $answerKey = $request->validated('answer_key');

        $this->service->correctAnswerKey(
            $question,
            $answerKey,
            (string) $request->validated('reason'),
            $this->actor($request),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kunci jawaban berhasil dikoreksi.']);

        return back();
    }

    public function import(ImportExamQuestionsRequest $request, Exam $exam): RedirectResponse
    {
        $file = $request->excelFile();
        $result = strtolower($file->getClientOriginalExtension()) === 'docx'
            ? $this->service->importFromWord($exam, $file, $this->actor($request))
            : $this->service->importFromExcel($exam, $file, $this->actor($request));

        $message = "{$result['created']} soal berhasil diimpor";
        if ($result['failed'] !== []) {
            $detail = implode('; ', array_map(
                static fn (array $f): string => "baris {$f['row']}: {$f['error']}",
                array_slice($result['failed'], 0, 3),
            ));
            $message .= ', '.count($result['failed'])." gagal ({$detail}).";
        } else {
            $message .= '.';
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function image(Request $request, Exam $exam, ExamQuestion $question): StreamedResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('view', $exam), 404);
        abort_unless($question->exam_id === $exam->id && $question->image_path !== null, 404);

        $disk = Storage::disk(ExamQuestionService::DISK);
        abort_unless($disk->exists($question->image_path), 404);

        return $disk->response($question->image_path, headers: [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function exportPdf(Request $request, Exam $exam): HttpResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('view', $exam), 404);

        $exam->load('subject');
        $questions = $exam->questions()->with('options')->get();

        $disk = Storage::disk(ExamQuestionService::DISK);
        $images = [];
        foreach ($questions as $question) {
            if ($question->image_path !== null && $disk->exists($question->image_path)) {
                $mime = $disk->mimeType($question->image_path) ?: 'image/png';
                $raw = $disk->get($question->image_path);
                if ($raw !== null) {
                    $images[$question->id] = 'data:'.$mime.';base64,'.base64_encode($raw);
                }
            }
        }

        $filename = 'soal-ujian-'.Str::slug($exam->title).'.pdf';

        return Pdf::loadView('pdf.cbt-exam-questions', [
            'schoolName' => (string) config('sekolah.name', 'Madrasah Terpadu'),
            'exam' => $exam,
            'questions' => $questions,
            'images' => $images,
        ])->setPaper('a4')->download($filename);
    }

    public function exportWord(Request $request, Exam $exam): BinaryFileResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('view', $exam), 404);

        $exam->load('subject');
        $questions = $exam->questions()->with('options')->get();

        $paragraphs = [];
        $esc = static fn (string $text): string => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $addParagraph = static function (string $text, bool $bold = false, bool $rtl = false) use (&$paragraphs, $esc): void {
            $rPr = ($bold ? '<w:b/>' : '').($rtl ? '<w:rtl/>' : '');
            $pPr = $rtl ? '<w:pPr><w:bidi/></w:pPr>' : '';
            $paragraphs[] = '<w:p>'.$pPr.'<w:r>'.($rPr !== '' ? '<w:rPr>'.$rPr.'</w:rPr>' : '').'<w:t xml:space="preserve">'.$esc($text).'</w:t></w:r></w:p>';
        };

        $addParagraph((string) config('sekolah.name', 'Madrasah Terpadu'), true);
        $addParagraph($exam->title, true);
        $addParagraph("Mata Pelajaran: {$exam->subject->code} - {$exam->subject->name} | Durasi: {$exam->duration_minutes} menit | Jumlah Soal: {$questions->count()} butir");
        $addParagraph('');

        foreach ($questions as $index => $question) {
            $num = $index + 1;
            $addParagraph("{$num}. [{$question->type->label()}]", true);
            $addParagraph($question->body, false, $question->is_rtl);

            foreach ($question->options as $opt) {
                $addParagraph("   {$opt->label}. {$opt->body}");
            }

            if ($question->type === ExamQuestionType::EssayPaper) {
                $addParagraph('   Jawaban: ____________________________________________');
            }

            $addParagraph('');
        }

        if ($questions->isNotEmpty()) {
            $addParagraph('KUNCI JAWABAN', true);
            foreach ($questions as $index => $question) {
                $num = $index + 1;
                $keyText = 'Dinilai manual oleh guru';
                if (is_array($question->answer_key)) {
                    if (isset($question->answer_key['correct']) && is_string($question->answer_key['correct'])) {
                        $keyText = $question->answer_key['correct'];
                    } elseif (isset($question->answer_key['pairs']) && is_array($question->answer_key['pairs'])) {
                        $keyText = collect($question->answer_key['pairs'])
                            ->map(static fn (mixed $v, mixed $k): string => (string) $k.' -> '.(string) $v)
                            ->implode('; ');
                    }
                }
                $addParagraph("No. {$num} ({$question->type->label()}): {$keyText}");
            }
        }

        $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .implode('', $paragraphs)
            .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
            .'</w:body></w:document>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>';

        $tmpPath = tempnam(sys_get_temp_dir(), 'cbt-docx-');
        abort_if($tmpPath === false, 500, 'Gagal membuat berkas sementara.');

        $zip = new ZipArchive;
        abort_if($zip->open($tmpPath, ZipArchive::OVERWRITE) !== true, 500, 'Gagal membuat dokumen Word.');
        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $relsXml);
        $zip->addFromString('word/document.xml', $documentXml);
        $zip->close();

        $filename = 'soal-ujian-'.Str::slug($exam->title).'.docx';

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    private function actor(Request $request): User
    {
        $user = $request->user('web');

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
