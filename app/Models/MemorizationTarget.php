<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemorizationTargetFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<mixed>|null $ranges JSON mentah; baca lewat ayahRanges()
 * @property list<int>|null $material_ids
 * @property-read Unit $unit
 * @property-read AcademicYear $academicYear
 */
class MemorizationTarget extends Model
{
    /** @use HasFactory<MemorizationTargetFactory> */
    use HasFactory;

    protected $fillable = [
        'unit_id',
        'grade',
        'academic_year_id',
        'kind',
        'title',
        'ranges',
        'material_ids',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'ranges' => 'array',
            'material_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Rentang ayat target dalam bentuk baku `{surah, ayah_from, ayah_to}` (satu surah per baris).
     * Data lama bergaya setoran `{surah_from, ayah_from, surah_to, ayah_to}` (lintas surah) dipecah per surah
     * memakai jumlah ayat tiap surah; baris yang tidak dikenali dilewati agar laporan tidak galat.
     *
     * @return list<array{surah: int, ayah_from: int, ayah_to: int}>
     */
    public function ayahRanges(): array
    {
        $ranges = [];
        foreach ($this->ranges ?? [] as $r) {
            if (! is_array($r)) {
                continue;
            }
            if (isset($r['surah'], $r['ayah_from'], $r['ayah_to'])) {
                $ranges[] = ['surah' => (int) $r['surah'], 'ayah_from' => (int) $r['ayah_from'], 'ayah_to' => (int) $r['ayah_to']];

                continue;
            }
            if (! isset($r['surah_from'], $r['ayah_from'], $r['surah_to'], $r['ayah_to'])) {
                continue;
            }
            $from = (int) $r['surah_from'];
            $to = (int) $r['surah_to'];
            if ($from > $to) {
                continue;
            }
            $counts = self::surahAyahCounts();
            for ($surah = $from; $surah <= $to; $surah++) {
                if (! isset($counts[$surah])) {
                    continue;
                }
                $ranges[] = [
                    'surah' => $surah,
                    'ayah_from' => $surah === $from ? (int) $r['ayah_from'] : 1,
                    'ayah_to' => $surah === $to ? min((int) $r['ayah_to'], $counts[$surah]) : $counts[$surah],
                ];
            }
        }

        return $ranges;
    }

    /** @return array<int, int> nomor surah → jumlah ayat */
    private static function surahAyahCounts(): array
    {
        /** @var array<int, int>|null $counts */
        static $counts = null;

        return $counts ??= array_map('intval', Surah::query()->pluck('ayah_count', 'number')->all());
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
