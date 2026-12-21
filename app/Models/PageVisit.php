<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una página vista en el sitio público (contador de tráfico propio).
 */
class PageVisit extends Model
{
    use Prunable;

    /** Meses que se conservan las visitas antes de borrarse solas. */
    public const RETENTION_MONTHS = 18;

    public const UPDATED_AT = null;

    protected $fillable = [
        'view_id',
        'visitor_id',
        'session_id',
        'user_id',
        'path',
        'section',
        'is_entry',
        'duration_seconds',
        'referrer_host',
        'source',
        'source_type',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'timezone',
        'country_code',
        'region',
        'language',
        'device',
        'browser',
        'os',
        'created_at',
    ];

    protected $casts = [
        'is_entry' => 'boolean',
        'duration_seconds' => 'integer',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
