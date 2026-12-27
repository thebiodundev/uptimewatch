<?php

namespace App\Models;

use Database\Factories\MonitorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'url',
    'description',
    'check_interval',
    'timeout',
    'expected_status_codes',
    'is_active',
])]
class Monitor extends Model
{
    /** @use HasFactory<MonitorFactory> */
    use HasFactory, SoftDeletes;

    public const DEFAULT_CHECK_INTERVAL = 5;

    public const MIN_CHECK_INTERVAL = 1;

    public const MAX_CHECK_INTERVAL = 60;

    public const DEFAULT_TIMEOUT = 15;

    public const MIN_TIMEOUT = 1;

    public const MAX_TIMEOUT = 60;

    /** @var array<int, string> */
    public const DEFAULT_EXPECTED_STATUS_CODES = ['200-399'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'check_interval' => self::DEFAULT_CHECK_INTERVAL,
        'timeout' => self::DEFAULT_TIMEOUT,
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'check_interval' => 'integer',
            'timeout' => 'integer',
            'expected_status_codes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePaused(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }
}
