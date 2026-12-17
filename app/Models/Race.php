<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Race extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'event_date',
        'start_time',
        'end_time',
        'location',
        'address',
        'city',
        'state',
        'country',
        'logo',
        'banner',
        'registration_opens_at',
        'registration_closes_at',
        'status',
        'terms_and_conditions',
        'notes',
        'results_url',
        'discount_registration_url',
        'discount_amount',
    ];

    /**
     * El enlace de descuento solo se entrega tras validar folio y nombre.
     */
    protected $hidden = [
        'discount_registration_url',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'discount_amount' => 'float',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function discountParticipants(): HasMany
    {
        return $this->hasMany(RaceDiscountParticipant::class);
    }

    public function distances(): HasMany
    {
        return $this->hasMany(RaceDistance::class);
    }

    public function sponsors(): HasMany
    {
        return $this->hasMany(RaceSponsor::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(RaceExpense::class);
    }

    public function kitImages(): HasMany
    {
        return $this->hasMany(RaceKitImage::class)
            ->orderBy('sort_order');
    }

    /**
     * Kit de recuperación (uno por carrera).
     */
    public function recoveryItems(): HasMany
    {
        return $this->hasMany(RaceRecoveryItem::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Carrera "activa" para la página principal: la próxima con
     * inscripciones abiertas; si no hay, la próxima publicada.
     */
    public static function featured(): ?self
    {
        $today = now()->toDateString();

        $upcoming = fn (array $statuses) => static::query()
            ->whereIn('status', $statuses)
            ->whereNotNull('event_date')
            ->whereDate('event_date', '>=', $today)
            ->orderBy('event_date')
            ->orderBy('id')
            ->first();

        return $upcoming(['registration_open'])
            ?? $upcoming(['published', 'registration_closed']);
    }

    /*
    |--------------------------------------------------------------------------
    | Estado automático por fechas
    |--------------------------------------------------------------------------
    */

    /**
     * Estados que se actualizan solos según las fechas.
     * "Borrador" y "Cancelada" siempre se controlan a mano.
     */
    public const AUTOMATIC_STATUSES = [
        'published',
        'registration_open',
        'registration_closed',
        'finished',
    ];

    /**
     * Calcula el estado que le corresponde a la carrera en este momento:
     *
     * - Ya pasó el día del evento            → Finalizada.
     * - Ya pasó el cierre de inscripciones   → Inscripciones cerradas.
     * - Ya llegó la apertura de inscripciones,
     *   o hay una preventa vigente           → Inscripciones abiertas.
     * - Aún no abren inscripciones ni preventa → Publicada.
     *
     * Si la carrera no tiene fechas que lo indiquen, conserva su estado.
     */
    public function resolveAutomaticStatus(?CarbonInterface $now = null): string
    {
        $now ??= now();

        if (! in_array($this->status, self::AUTOMATIC_STATUSES, true)) {
            return $this->status;
        }

        if (
            $this->event_date &&
            $this->event_date->toDateString() < $now->toDateString()
        ) {
            return 'finished';
        }

        if (
            $this->registration_closes_at &&
            $now->greaterThan($this->registration_closes_at)
        ) {
            return 'registration_closed';
        }

        if (
            $this->registration_opens_at &&
            $now->greaterThanOrEqualTo($this->registration_opens_at)
        ) {
            return 'registration_open';
        }

        if ($this->hasCurrentPresale($now)) {
            return 'registration_open';
        }

        $hasPresaleDates = $this->presalePrices()
            ->contains(fn (RacePrice $price) => $price->starts_at || $price->ends_at);

        if ($this->registration_opens_at || $hasPresaleDates) {
            return 'published';
        }

        return $this->status;
    }

    /**
     * Aplica el estado automático y lo guarda si cambió.
     */
    public function syncAutomaticStatus(?CarbonInterface $now = null): bool
    {
        $status = $this->resolveAutomaticStatus($now);

        if ($status === $this->status) {
            return false;
        }

        $this->forceFill(['status' => $status])->saveQuietly();

        return true;
    }

    /**
     * Actualiza el estado de todas las carreras automáticas.
     * Devuelve cuántas cambiaron.
     */
    public static function syncAutomaticStatuses(): int
    {
        $now = now();
        $changed = 0;

        static::query()
            ->whereIn('status', self::AUTOMATIC_STATUSES)
            ->with('distances.prices')
            ->each(function (Race $race) use ($now, &$changed): void {
                if ($race->syncAutomaticStatus($now)) {
                    $changed++;
                }
            });

        return $changed;
    }

    /**
     * Precios activos cuyo nombre contiene "preventa"
     * (misma regla que usa el sitio público).
     */
    protected function presalePrices(): Collection
    {
        return $this->distances
            ->where('is_active', true)
            ->flatMap(fn (RaceDistance $distance) => $distance->prices)
            ->filter(fn (RacePrice $price) => $price->is_active && self::isPresaleName($price->name));
    }

    protected function hasCurrentPresale(CarbonInterface $now): bool
    {
        return $this->presalePrices()->contains(
            fn (RacePrice $price) => (! $price->starts_at || $now->greaterThanOrEqualTo($price->starts_at))
                && (! $price->ends_at || $now->lessThanOrEqualTo($price->ends_at))
        );
    }

    protected static function isPresaleName(?string $name): bool
    {
        $normalized = Str::of((string) $name)
            ->ascii()
            ->lower()
            ->replace([' ', '-'], '');

        return $normalized->contains('preventa');
    }

    public function gallery(): HasMany
    {
        return $this->hasMany(RaceGallery::class);
    }

    /**
     * Checklist de la carrera.
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(RaceChecklistItem::class)
            ->orderBy('sort_order');
    }
}
