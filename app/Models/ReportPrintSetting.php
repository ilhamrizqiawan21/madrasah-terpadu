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
 * @property bool $show_parent_response
 */
#[Fillable(['unit_id', 'academic_year_id', 'term', 'title', 'place', 'printed_on', 'paper', 'show_parent_response'])]
class ReportPrintSetting extends Model
{
    protected function casts(): array
    {
        return ['term' => ReportTerm::class, 'printed_on' => 'date', 'show_parent_response' => 'boolean'];
    }
}
