<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\LessonPeriodKind;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Documents\Letterhead;
use App\Support\ExcelCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Cetak induk jadwal satu unit (U-16 / T-1707): matriks semua rombel × semua hari dan rekap beban per guru.
 *
 * @phpstan-type Master array{
 *     classrooms: list<array{id: int, name: string}>,
 *     days: list<array{label: string, rows: list<array{label: string, time: string, is_lesson: bool, note: string, cells: list<array{code: string, teachers: string}|null>}>}>,
 *     recap: list<array{name: string, nip: string|null, items: list<string>, total: int}>,
 *     total: int
 * }
 */
final class LessonScheduleExport
{
    public function __construct(private readonly LessonScheduleService $schedule, private readonly Letterhead $letterhead) {}

    /**
     * @return Master
     */
    public function build(Unit $unit, int $academicYearId): array
    {
        $classrooms = Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $academicYearId)->where('is_active', true)
            ->orderBy('grade')->orderBy('name')->get(['id', 'name']);
        $periods = LessonPeriod::query()->where('unit_id', $unit->id)->get();
        $cells = LessonSchedule::query()
            ->with(['subject:id,code,name', 'teachers:id,name', 'classroom:id,name'])
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->get();
        $byKey = $cells->keyBy(fn (LessonSchedule $c): string => $c->weekday.'-'.$c->lesson_period_id.'-'.$c->classroom_id);
        $time = fn (LessonPeriod $p): string => substr($p->starts_at, 0, 5).'–'.substr($p->ends_at, 0, 5);

        $days = [];
        foreach ($this->schedule->schoolDays($unit) as $day => $label) {
            $days[] = [
                'label' => $label,
                'rows' => array_values(LessonScheduleService::periodsForDay($periods, $day)->map(fn (LessonPeriod $p): array => [
                    'label' => $p->name, 'time' => $time($p), 'is_lesson' => $p->kind === LessonPeriodKind::Lesson, 'note' => $p->kind->label(),
                    'cells' => array_values($classrooms->map(function (Classroom $c) use ($byKey, $day, $p): ?array {
                        $cell = $byKey->get($day.'-'.$p->id.'-'.$c->id);

                        return $cell === null ? null : ['code' => $cell->subject->code, 'teachers' => $cell->teachers->pluck('name')->implode(', ')];
                    })->all()),
                ])->all()),
            ];
        }

        // Rekap: tiap guru di sel (termasuk team teaching) dihitung satu JP.
        $perTeacher = [];
        foreach ($cells as $cell) {
            foreach ($cell->teachers as $teacher) {
                $item = $cell->subject->name.' '.$cell->classroom->name;
                $perTeacher[$teacher->id]['name'] = $teacher->name;
                $perTeacher[$teacher->id]['items'][$item] = ($perTeacher[$teacher->id]['items'][$item] ?? 0) + 1;
            }
        }
        $nips = StaffProfile::query()->whereIn('user_id', array_keys($perTeacher))->pluck('nip', 'user_id');
        $recap = [];
        foreach ($perTeacher as $id => $row) {
            ksort($row['items']);
            $recap[] = [
                'name' => $row['name'],
                'nip' => is_string($nips[$id] ?? null) ? $nips[$id] : null,
                'items' => array_map(fn (string $item, int $n): string => "{$item} ({$n})", array_keys($row['items']), $row['items']),
                'total' => array_sum($row['items']),
            ];
        }
        usort($recap, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return [
            'classrooms' => array_values($classrooms->map(fn (Classroom $c): array => ['id' => $c->id, 'name' => $c->name])->all()),
            'days' => $days,
            'recap' => $recap,
            'total' => array_sum(array_column($recap, 'total')),
        ];
    }

    /**
     * NIP kepala unit untuk blok tanda tangan (nama dari Letterhead).
     */
    public function headNip(Unit $unit): ?string
    {
        $headId = $unit->head_user_id ?? User::role(Role::UnitHead->value)
            ->whereHas('staffProfile', fn ($q) => $q->where('unit_id', $unit->id))->orderBy('id')->value('id');

        $nip = $headId === null ? null : StaffProfile::query()->where('user_id', $headId)->value('nip');

        return is_string($nip) && $nip !== '' ? $nip : null;
    }

    /**
     * Excel dua lembar: "Matriks" dan "Rekap Beban".
     *
     * @param  Master  $data
     */
    public function toXlsx(Unit $unit, array $data, string $subtitle, string $path): void
    {
        $thin = new Border(
            new BorderPart(BorderName::TOP, '9AA5B1', BorderWidth::THIN),
            new BorderPart(BorderName::RIGHT, '9AA5B1', BorderWidth::THIN),
            new BorderPart(BorderName::BOTTOM, '9AA5B1', BorderWidth::THIN),
            new BorderPart(BorderName::LEFT, '9AA5B1', BorderWidth::THIN),
        );
        $bold = (new Style)->withFontBold(true)->withFontSize(13);
        $muted = (new Style)->withFontSize(10)->withFontColor('52606D');
        $head = (new Style)->withFontBold(true)->withBackgroundColor('E8F1EC')->withFontColor('12372A')
            ->withCellAlignment(CellAlignment::CENTER)->withCellVerticalAlignment(CellVerticalAlignment::CENTER)->withShouldWrapText(true)->withBorder($thin);
        $cell = (new Style)->withBorder($thin)->withCellVerticalAlignment(CellVerticalAlignment::TOP)->withShouldWrapText(true);
        $note = $cell->withBackgroundColor('F1F3F2')->withFontColor('616E7C')->withCellAlignment(CellAlignment::CENTER);
        $text = fn (?string $v): string => ExcelCell::neutralize((string) $v);
        $kop = $this->letterhead->textLines($unit);

        $options = new Options;
        $options->setColumnWidthForRange(10, 1, 3);
        $options->setColumnWidthForRange(18, 4, 3 + max(1, count($data['classrooms'])));
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Matriks');

        foreach ($kop as $line) {
            $writer->addRow(Row::fromValuesWithStyle([$text($line)], $muted));
        }
        $writer->addRow(Row::fromValuesWithStyle(['JADWAL PELAJARAN INDUK'], $bold));
        $writer->addRow(Row::fromValuesWithStyle([$text($subtitle)], $muted));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValuesWithStyle(['Hari', 'Jam', 'Waktu', ...array_map(fn (array $c): string => $text($c['name']), $data['classrooms'])], $head));
        foreach ($data['days'] as $day) {
            foreach ($day['rows'] as $row) {
                $values = [$day['label'], $text($row['label']), $row['time']];
                if (! $row['is_lesson']) {
                    $writer->addRow(Row::fromValuesWithStyle([...$values, ...array_fill(0, count($data['classrooms']), $row['note'])], $note));

                    continue;
                }
                foreach ($row['cells'] as $c) {
                    $values[] = $c === null ? '' : $text($c['code'].' · '.$c['teachers']);
                }
                $writer->addRow(Row::fromValuesWithStyle($values, $cell));
            }
        }

        $recapSheet = $writer->addNewSheetAndMakeItCurrent();
        $recapSheet->setName('Rekap Beban');
        $recapSheet->setColumnWidth(6, 1);
        $recapSheet->setColumnWidth(28, 2);
        $recapSheet->setColumnWidth(22, 3);
        $recapSheet->setColumnWidth(60, 4);
        $recapSheet->setColumnWidth(10, 5);
        foreach ($kop as $line) {
            $writer->addRow(Row::fromValuesWithStyle([$text($line)], $muted));
        }
        $writer->addRow(Row::fromValuesWithStyle(['REKAP BEBAN MENGAJAR'], $bold));
        $writer->addRow(Row::fromValuesWithStyle([$text($subtitle)], $muted));
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValuesWithStyle(['No', 'Nama guru', 'NIP', 'Rincian (JP)', 'Total JP'], $head));
        foreach ($data['recap'] as $i => $r) {
            $writer->addRow(Row::fromValuesWithStyle([$i + 1, $text($r['name']), $text($r['nip'] ?? '-'), $text(implode('; ', $r['items'])), $r['total']], $cell));
        }
        $writer->addRow(Row::fromValuesWithStyle(['', 'Jumlah', '', '', $data['total']], $cell->withFontBold(true)));

        $writer->close();
    }
}
