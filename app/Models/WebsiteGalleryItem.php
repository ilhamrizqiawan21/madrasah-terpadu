<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dokumentasi kegiatan: foto (berkas di disk publik) atau video YouTube (disimpan ID-nya saja).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $title
 * @property string $type
 * @property string|null $image_path
 * @property string|null $video_id
 * @property Carbon $created_at
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'title', 'type', 'image_path', 'video_id'])]
class WebsiteGalleryItem extends Model
{
    public const TYPE_PHOTO = 'photo';

    public const TYPE_VIDEO = 'video';

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
