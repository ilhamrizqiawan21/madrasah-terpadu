<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ReportTerm;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ReportKktpDefault;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportGrades\KktpDefaultService;
use App\Services\ReportGrades\ReportCardBuilder;
use App\Services\ReportGrades\ReportContext;
use App\Services\ReportGrades\ReportPrintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * E-Learning > Rapor untuk operator (rapor-sts FR-RAP-01/02): Nilai KKTP bawaan per mapel
 * per tingkat dan Pengaturan Cetak rapor per unit, semester, dan jenis rapor.
 */
class ReportSettingController extends Controller
{
    public function __construct(
        private readonly ReportPrintService $printing,
    ) {}

    public function kktp(Request $request): Response
    {
        $context = ReportContext::from($request);
        $unit = $this->unit($request, $context);
        $grades = $unit === null ? collect() : Classroom::query()
            ->where('unit_id', $unit->id)
            ->where('academic_year_id', $context->academicYearId)
            ->distinct()
            ->orderBy('grade')
            ->pluck('grade');
        $subjects = $unit === null ? collect() : Subject::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('report_position')
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $values = ReportKktpDefault::query()
            ->whereIn('subject_id', $subjects->pluck('id'))
            ->get(['subject_id', 'grade', 'kktp'])
            ->mapWithKeys(fn (ReportKktpDefault $d): array => ["{$d->subject_id}:{$d->grade}" => $d->kktp]);

        return Inertia::render('admin/report-settings/kktp', [
            'units' => $this->units(),
            'unitId' => $unit?->id,
            'grades' => $grades->values()->all(),
            'subjects' => $subjects->map(fn (Subject $s): array => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'values' => $grades->mapWithKeys(fn (string $g): array => [$g => $values->get("{$s->id}:{$g}")])->all(),
            ])->values()->all(),
            'fallback' => 70,
        ]);
    }

    public function updateKktp(Request $request, KktpDefaultService $kktp): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'entries' => ['present', 'array', 'max:2000'],
            'entries.*.subject_id' => ['required', 'integer'],
            'entries.*.grade' => ['required', 'string', 'max:10'],
            'entries.*.kktp' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [], ['entries.*.kktp' => 'KKTP']);

        $kktp->save($this->user($request), (int) $data['unit_id'], array_values(array_map(fn (array $e): array => [
            'subject_id' => (int) $e['subject_id'],
            'grade' => (string) $e['grade'],
            'kktp' => isset($e['kktp']) ? (int) $e['kktp'] : null,
        ], $data['entries'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nilai KKTP disimpan. Berlaku untuk mapel-kelas yang bobotnya belum diatur guru.']);

        return back();
    }

    public function print(Request $request, ReportCardBuilder $builder): Response
    {
        $context = ReportContext::from($request);
        $unit = $this->unit($request, $context);
        $sample = $unit === null ? null : Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $context->academicYearId)->first();
        $year = $context->academicYearId === null ? null : AcademicYear::query()->find($context->academicYearId);

        return Inertia::render('admin/report-settings/print', [
            'units' => $this->units(),
            'unitId' => $unit?->id,
            'academicYear' => $year?->label(),
            'academicYearId' => $year?->id,
            'term' => $context->term->value,
            'terms' => $context->terms(),
            'settings' => $sample === null ? null : $builder->settings($sample, $context->term),
        ]);
    }

    public function updatePrint(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')],
            'term' => ['required', Rule::enum(ReportTerm::class)],
            'title' => ['required', 'string', 'max:150'],
            'score_label' => ['required', 'string', 'max:40'],
            'place' => ['nullable', 'string', 'max:60'],
            'printed_on' => ['nullable', 'date'],
            'paper' => ['required', Rule::in(['a4', 'f4'])],
            'show_competency' => ['required', 'boolean'],
            'show_attendance' => ['required', 'boolean'],
            'show_homeroom_note' => ['required', 'boolean'],
            'show_parent_response' => ['required', 'boolean'],
            'show_extracurricular' => ['required', 'boolean'],
            'show_achievement' => ['required', 'boolean'],
            'show_total_row' => ['required', 'boolean'],
        ], [], ['title' => 'judul rapor', 'score_label' => 'label kolom nilai', 'place' => 'tempat cetak', 'printed_on' => 'tanggal cetak', 'paper' => 'ukuran kertas']);

        $flags = ['show_competency', 'show_attendance', 'show_homeroom_note', 'show_parent_response', 'show_extracurricular', 'show_achievement', 'show_total_row'];
        $this->printing->saveSettings($this->user($request), (int) $data['unit_id'], (int) $data['academic_year_id'], ReportTerm::from($data['term']), [
            'title' => mb_strtoupper(trim((string) $data['title'])),
            'score_label' => trim((string) $data['score_label']),
            'place' => isset($data['place']) ? trim((string) $data['place']) : null,
            'printed_on' => $data['printed_on'] ?? null,
            'paper' => (string) $data['paper'],
            ...array_combine($flags, array_map(fn (string $f): bool => (bool) $data[$f], $flags)),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan cetak disimpan untuk semua kelas di unit ini.']);

        return back();
    }

    private function unit(Request $request, ReportContext $context): ?Unit
    {
        $id = $request->integer('unit_id') ?: $context->unitId;

        return ($id ? Unit::query()->find($id) : null) ?? Unit::query()->orderBy('id')->first();
    }

    /** @return list<array{id: int, name: string}> */
    private function units(): array
    {
        return array_values(Unit::query()->orderBy('id')->get(['id', 'name'])->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
