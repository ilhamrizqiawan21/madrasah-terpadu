<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportTerm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pengaturan cetak rapor per unit, semester, dan jenis rapor.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $academic_year_id
 * @property ReportTerm $term
 * @property string $title
 * @property string|null $place
 * @property Carbon|null $printed_on
 * @property string $paper
 * @property string|null $score_label
 * @property bool $show_competency
 * @property bool $show_attendance
 * @property bool $show_homeroom_note
 * @property bool $show_parent_response
 * @property bool $show_extracurricular
 * @property bool $show_achievement
 * @property bool $show_total_row
 */
#[Fillable(['unit_id', 'academic_year_id', 'term', 'title', 'score_label', 'place', 'printed_on', 'paper', 'show_competency', 'show_attendance', 'show_homeroom_note', 'show_parent_response', 'show_extracurricular', 'show_achievement', 'show_total_row'])]
class ReportPrintSetting extends Model
{
    protected function casts(): array
    {
        return [
            'term' => ReportTerm::class,
            'printed_on' => 'date',
            'show_competency' => 'boolean',
            'show_attendance' => 'boolean',
            'show_homeroom_note' => 'boolean',
            'show_parent_response' => 'boolean',
            'show_extracurricular' => 'boolean',
            'show_achievement' => 'boolean',
            'show_total_row' => 'boolean',
        ];
    }
}
