<?php

namespace App\Models;

use App\Support\GeoCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Company extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'description',
        'logo',
        'cover_image',
        'phone',
        'email',
        'website',
        'address',
        'eik',
        'vat_number',
        'mol',
        'region_id',
        'city',
        'working_hours',
        'member_since_year',
        'is_verified',
        'verified_at',
        'latitude',
        'longitude',
        'mobile_bg_url',
        'mobile_bg_last_sync_at',
        'watermark_photos',
        'quick_replies',
    ];

    protected $hidden = ['quick_replies'];

    protected function casts(): array
    {
        return [
            'working_hours' => 'array',
            'quick_replies' => 'array',
            'is_verified' => 'boolean',
            'watermark_photos' => 'boolean',
            'verified_at' => 'datetime',
            'mobile_bg_last_sync_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Suspended itself, or owned by a suspended person. Its page and its place in the lists are hidden, the same as its ads. */
    public function isHidden(): bool
    {
        return $this->isSuspended() || $this->user?->isSuspended();
    }

    /** @param  Builder<Company>  $query */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull('suspended_at')
            ->whereDoesntHave('user', fn (Builder $owner) => $owner->whereNotNull('suspended_at'));
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function syncBillingProfile(): void
    {
        $name = trim((string) $this->name);
        $eik = preg_replace('/\D/', '', (string) $this->eik) ?? '';
        $address = trim((string) $this->address);

        if ($name === '' || strlen($eik) !== 9 || $address === '') {
            return;
        }

        $vat = strtoupper(trim((string) $this->vat_number));

        BillingProfile::query()->updateOrCreate(
            ['user_id' => $this->user_id],
            [
                'customer_type' => 'b2b',
                'customer_name' => $name,
                'eik' => $eik,
                'vat_number' => $vat !== '' ? $vat : null,
                'mol' => trim((string) $this->mol) ?: null,
                'address' => $address,
                'country_code' => 'BG',
            ],
        );
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(CompanyApiKey::class);
    }

    public function mobileBgImportRuns(): HasMany
    {
        return $this->hasMany(MobileBgImportRun::class)->latest();
    }

    public function isVerifiedDealer(): bool
    {
        return $this->is_verified && $this->verified_at !== null;
    }

    /** @return array{lat: float, lng: float}|null */
    public function mapCoordinates(): ?array
    {
        if ($this->latitude && $this->longitude) {
            return [
                'lat' => (float) $this->latitude,
                'lng' => (float) $this->longitude,
            ];
        }

        $this->loadMissing('region');
        $coords = GeoCatalog::coordinatesForRegion($this->region);

        if (! $coords) {
            return null;
        }

        return [
            'lat' => $coords['lat'] + (($this->id % 17) - 8) * 0.008,
            'lng' => $coords['lng'] + (($this->id % 13) - 6) * 0.008,
        ];
    }

    public function locationLabel(): ?string
    {
        $parts = array_filter([
            $this->city,
            $this->relationLoaded('region') ? $this->region?->name : null,
        ]);

        return $parts !== [] ? implode(', ', $parts) : null;
    }

    public function logoUrl(): ?string
    {
        return $this->assetUrl($this->logo);
    }

    public function coverUrl(): ?string
    {
        return $this->assetUrl($this->cover_image);
    }

    private function assetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
