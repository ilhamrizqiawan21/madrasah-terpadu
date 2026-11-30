<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\SubjectCategory;
use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mata pelajaran per unit (T-1501).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $code
 * @property string $name
 * @property SubjectCategory $category
 * @property string|null $report_group Induk mapel di rapor (mis. Pendidikan Agama Islam); mapel segrup dicetak sebagai A., B., ...
 * @property int $report_position Urutan cetak di rapor dan leger.
 * @property bool $is_active
 */
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['category' => 'national'];

    protected $fillable = [
        'unit_id',
        'code',
        'name',
        'category',
        'report_group',
        'report_position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'report_position' => 'integer',
            'category' => SubjectCategory::class,
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<TeachingAssignment, $this>
     */
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    /**
     * Batasi daftar mapel untuk guru agar hanya melihat mapel yang ditugaskan kepadanya.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can(Permission::CbtManage->value) || $user->hasRole(Role::UnitHead->value)) {
            return $query;
        }

        return $query->whereHas('teachingAssignments', fn (Builder $sub) => $sub->where('user_id', $user->id));
    }
}
