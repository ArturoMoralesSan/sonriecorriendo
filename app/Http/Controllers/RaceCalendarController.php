<?php

namespace App\Http\Controllers;

use App\Models\Race;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Genera el archivo .ics de una carrera para que el participante
 * la agregue a su calendario (Apple Calendar, Outlook, Google, etc.).
 *
 * Se sirve desde el servidor (y no como blob en el navegador) porque
 * iOS solo abre el diálogo "Agregar a Calendario" con una URL real
 * que responde text/calendar.
 */
class RaceCalendarController extends Controller
{
    private const PUBLIC_STATUSES = [
        'published',
        'registration_open',
        'registration_closed',
        'finished',
    ];

    /** Duración por defecto cuando la carrera no tiene hora de término. */
    private const DEFAULT_DURATION_HOURS = 4;

    public function __invoke(string $slug): Response
    {
        $race = Race::query()
            ->where('slug', $slug)
            ->whereIn('status', self::PUBLIC_STATUSES)
            ->whereNotNull('event_date')
            ->firstOrFail();

        $timezone = config('app.timezone');
        $date = Carbon::parse($race->event_date)->setTimezone($timezone)->format('Y-m-d');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.$this->escape(config('app.name')).'//Carreras//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:race-'.$race->id.'@'.parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.now('UTC')->format('Ymd\THis\Z'),
        ];

        $start = $this->time($race->start_time);

        if ($start) {
            $startAt = Carbon::parse("{$date} {$start}", $timezone);
            $end = $this->time($race->end_time);
            $endAt = $end
                ? Carbon::parse("{$date} {$end}", $timezone)
                : $startAt->copy()->addHours(self::DEFAULT_DURATION_HOURS);

            if ($endAt->lessThanOrEqualTo($startAt)) {
                $endAt = $startAt->copy()->addHours(self::DEFAULT_DURATION_HOURS);
            }

            $lines[] = 'DTSTART:'.$startAt->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$endAt->utc()->format('Ymd\THis\Z');
        } else {
            // Sin hora de salida: evento de día completo.
            $day = Carbon::parse($date, $timezone);
            $lines[] = 'DTSTART;VALUE=DATE:'.$day->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$day->copy()->addDay()->format('Ymd');
        }

        $url = route('races.show', $race->slug);

        $description = collect([
            $race->description ? Str::limit(strip_tags($race->description), 500) : null,
            'Más información: '.$url,
        ])->filter()->implode("\n\n");

        $lines[] = 'SUMMARY:'.$this->escape($race->name);
        $lines[] = 'DESCRIPTION:'.$this->escape($description);
        $lines[] = 'URL:'.$url;

        $location = $this->location($race);

        if ($location !== '') {
            $lines[] = 'LOCATION:'.$this->escape($location);
        }

        // Recordatorio un día antes.
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'TRIGGER:-P1D';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:'.$this->escape('Mañana es '.$race->name);
        $lines[] = 'END:VALARM';

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $body = implode("\r\n", array_map([$this, 'fold'], $lines))."\r\n";

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="'.$race->slug.'.ics"',
        ]);
    }

    /**
     * Normaliza "7:00", "07:00" o "07:00:00" a "07:00:00".
     */
    private function time(?string $value): ?string
    {
        if (! $value || ! preg_match('/^(\d{1,2}):(\d{2})/', trim($value), $match)) {
            return null;
        }

        return str_pad($match[1], 2, '0', STR_PAD_LEFT).':'.$match[2].':00';
    }

    private function location(Race $race): string
    {
        return collect([$race->location, $race->address, $race->city, $race->state])
            ->map(fn ($part) => trim((string) $part))
            ->filter()
            ->unique()
            ->implode(', ');
    }

    /** Escapa texto según RFC 5545. */
    private function escape(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n'],
            $value,
        );
    }

    /** Divide líneas mayores a 75 octetos (RFC 5545 §3.1). */
    private function fold(string $line): string
    {
        $out = '';
        $current = '';

        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 75) {
                $out .= $current."\r\n ";
                $current = '';
            }

            $current .= $char;
        }

        return $out.$current;
    }
}
