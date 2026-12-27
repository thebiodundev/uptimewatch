<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'status_page_id',
    'name',
    'description',
    'display_order',
    'is_visible',
])]
class StatusPageGroup extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'display_order' => 0,
        'is_visible' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<StatusPage, $this>
     */
    public function statusPage(): BelongsTo
    {
        return $this->belongsTo(StatusPage::class);
    }

    /**
     * @return HasMany<StatusPageService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(StatusPageService::class)->orderBy('display_order')->orderBy('id');
    }
}
