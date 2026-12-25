<?php

namespace App\Models;

use App\Models\Concerns\HasOtherName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleModel extends Model
{
    use HasOtherName;

    private const OTHER_LABEL = 'messages.other_model';

    protected $fillable = ['brand_id', 'parent_id', 'name', 'slug', 'type', 'is_other', 'sort_order'];

    protected function casts(): array
    {
        return ['is_other' => 'boolean'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'brand_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function isSeries(): bool
    {
        return $this->type === 'series';
    }

    public function descendantIds(): array
    {
        $ids = [$this->id];

        foreach ($this->children as $child) {
            $ids = array_merge($ids, $child->descendantIds());
        }

        return $ids;
    }
}
