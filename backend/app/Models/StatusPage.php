<?php

namespace App\Models;

use Database\Factories\StatusPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'slug',
    'description',
    'organization_name',
    'logo_path',
    'brand_primary_color',
    'brand_accent_color',
    'seo_title',
    'seo_description',
    'is_published',
    'is_public',
])]
class StatusPage extends Model
{
    /** @use HasFactory<StatusPageFactory> */
    use HasFactory;

    public const DEFAULT_PRIMARY_COLOR = '#10B981';

    public const DEFAULT_ACCENT_COLOR = '#059669';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'brand_primary_color' => self::DEFAULT_PRIMARY_COLOR,
        'brand_accent_color' => self::DEFAULT_ACCENT_COLOR,
        'is_published' => false,
        'is_public' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    /**
     * @return HasMany<StatusPageGroup, $this>
     */
    public function groups(): HasMany
    {
        return $this->hasMany(StatusPageGroup::class)->orderBy('display_order')->orderBy('id');
    }

    /**
     * @return HasMany<StatusPageService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(StatusPageService::class)->orderBy('display_order')->orderBy('id');
    }

    /**
     * @return HasMany<MaintenanceWindow, $this>
     */
    public function maintenanceWindows(): HasMany
    {
        return $this->hasMany(MaintenanceWindow::class)->orderByDesc('scheduled_start_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyAccessible(Builder $query): Builder
    {
        return $query->where('is_published', true)->where('is_public', true);
    }

    public function isPubliclyAccessible(): bool
    {
        return $this->is_published && $this->is_public;
    }

    public function publicLogoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return '/api/v1/public/status-pages/'.$this->slug.'/logo?v='.$this->updated_at?->timestamp;
    }

    public function adminLogoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return '/api/v1/status-pages/'.$this->id.'/logo?v='.$this->updated_at?->timestamp;
    }
}
