<?php

namespace App\Http\Controllers;

use App\Models\PageVisit;
use App\Support\Traffic\VisitClassifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Recibe las visitas que envía el navegador desde las páginas públicas
 * (resources/js/lib/traffic.ts). No guarda la IP del visitante.
 */
class TrafficTrackingController extends Controller
{
    /** Tope para el tiempo en una página (una pestaña olvidada no cuenta horas). */
    private const MAX_DURATION_SECONDS = 1800;

    public function __construct(private readonly VisitClassifier $classifier) {}

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'view_id' => ['required', 'uuid'],
            'visitor_id' => ['required', 'uuid'],
            'session_id' => ['required', 'uuid'],
            'is_entry' => ['boolean'],
            'path' => ['required', 'string', 'max:500'],
            'referrer' => ['nullable', 'string', 'max:1000'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:150'],
            'timezone' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:20'],
            'touch' => ['boolean'],
        ]);

        $userAgent = (string) $request->userAgent();
        $user = $request->user();

        // Bots y personal del sitio no cuentan como tráfico.
        if ($this->classifier->isBot($userAgent) || ($user && ! $user->hasRole('customer'))) {
            return response()->noContent();
        }

        $path = '/'.ltrim((string) parse_url($data['path'], PHP_URL_PATH), '/');

        if (Str::startsWith($path, ['/admin', '/settings', '/login', '/register', '/t/'])) {
            return response()->noContent();
        }

        $isEntry = (bool) ($data['is_entry'] ?? false);

        // El origen solo importa en la primera página de la visita.
        $source = $isEntry
            ? $this->classifier->source(
                $data['referrer'] ?? null,
                $data['utm_source'] ?? null,
                $userAgent,
                (string) $request->getHost(),
            )
            : ['source' => 'Interna', 'type' => 'interna', 'host' => null];

        PageVisit::firstOrCreate(
            ['view_id' => $data['view_id']],
            [
                'visitor_id' => $data['visitor_id'],
                'session_id' => $data['session_id'],
                'user_id' => $user?->id,
                'path' => Str::limit($path, 500, ''),
                'section' => $this->classifier->section($path),
                'is_entry' => $isEntry,
                'referrer_host' => $source['host'] ? Str::limit($source['host'], 255, '') : null,
                'source' => $source['source'],
                'source_type' => $source['type'],
                'utm_source' => $isEntry ? ($data['utm_source'] ?? null) : null,
                'utm_medium' => $isEntry ? ($data['utm_medium'] ?? null) : null,
                'utm_campaign' => $isEntry ? ($data['utm_campaign'] ?? null) : null,
                'timezone' => $data['timezone'] ?? null,
                ...$this->classifier->location($data['timezone'] ?? null),
                'language' => $data['language'] ?? null,
                ...$this->classifier->userAgent($userAgent, (bool) ($data['touch'] ?? false)),
            ],
        );

        return response()->noContent();
    }

    /** Tiempo que el visitante pasó en una página, enviado al salir de ella. */
    public function duration(Request $request): Response
    {
        $data = $request->validate([
            'view_id' => ['required', 'uuid'],
            'seconds' => ['required', 'integer', 'min:0'],
        ]);

        $seconds = min((int) $data['seconds'], self::MAX_DURATION_SECONDS);

        PageVisit::query()
            ->where('view_id', $data['view_id'])
            ->where('created_at', '>=', now()->subHours(6))
            ->where(fn ($query) => $query
                ->whereNull('duration_seconds')
                ->orWhere('duration_seconds', '<', $seconds))
            ->update(['duration_seconds' => $seconds]);

        return response()->noContent();
    }
}
