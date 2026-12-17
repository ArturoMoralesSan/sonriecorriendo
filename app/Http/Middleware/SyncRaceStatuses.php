<?php

namespace App\Http\Middleware;

use App\Models\Race;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Respaldo del comando programado "races:sync-status": si el servidor
 * no tiene cron, las visitas actualizan el estado de las carreras
 * como máximo una vez por minuto.
 */
class SyncRaceStatuses
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && Cache::add('races:status-synced', true, 60)) {
            try {
                Race::syncAutomaticStatuses();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $next($request);
    }
}
