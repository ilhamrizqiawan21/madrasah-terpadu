<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Item menu navigasi situs publik. Satu tingkat sub-menu (induk → anak).
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $label
 * @property string $url
 * @property int $sort_order
 * @property bool $open_new_tab
 * @property bool $is_active
 * @property-read WebsiteMenu|null $parent
 * @property-read Collection<int, WebsiteMenu> $children
 */
#[Fillable(['parent_id', 'label', 'url', 'sort_order', 'open_new_tab', 'is_active'])]
class WebsiteMenu extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'open_new_tab' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<WebsiteMenu, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<WebsiteMenu, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }
}
