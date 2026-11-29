<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Poin kelompok kebersihan kelas yang sudah diberikan (sekali per kelas/bulan/jenis).
 *
 * @property int $id
 * @property int $classroom_id
 * @property string $period YYYY-MM
 * @property string $kind top|low
 * @property int $point_rule_id
 * @property int $students_count
 * @property int $awarded_by
 */
#[Fillable(['classroom_id', 'period', 'kind', 'point_rule_id', 'students_count', 'awarded_by'])]
class ClassCleanlinessAward extends Model {}
