<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Berkas publik yang bisa diunduh pengunjung situs.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $title
 * @property string $category
 * @property string $file_path
 * @property string $file_name
 * @property int $file_size
 * @property bool $is_published
 * @property int $download_count
 * @property Carbon $updated_at
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'title', 'category', 'file_path', 'file_name', 'file_size', 'is_published', 'download_count'])]
class WebsiteDownload extends Model
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'admission' => 'Brosur & pendaftaran',
        'calendar' => 'Kalender & akademik',
        'circular' => 'Surat edaran wali',
        'student' => 'Dokumen kesiswaan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['file_size' => 'integer', 'is_published' => 'boolean', 'download_count' => 'integer'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
