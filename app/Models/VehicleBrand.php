<?php

namespace App\Models;

use App\Models\Concerns\HasOtherName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleBrand extends Model
{
    use HasOtherName;

    private const OTHER_LABEL = 'messages.other_brand';

    protected $fillable = ['name', 'slug', 'is_popular', 'is_other', 'sort_order'];

    protected function casts(): array
    {
        return ['is_popular' => 'boolean', 'is_other' => 'boolean'];
    }

    public function models(): HasMany
    {
        return $this->hasMany(VehicleModel::class, 'brand_id');
    }

    public function series(): HasMany
    {
        return $this->models()->where('type', 'series')->whereNull('parent_id')->orderBy('sort_order');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'brand_id');
    }
}
