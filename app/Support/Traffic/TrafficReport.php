<?php

namespace App\Support\Traffic;

use App\Models\Club;
use App\Models\PageVisit;
use App\Models\Product;
use App\Models\Race;
use App\Models\Route;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas del reporte de tráfico para un rango de fechas.
 *
 * "Visita" = una sesión (el visitante entra y navega; 30 min sin actividad
 * cierra la sesión). "Página vista" = cada página que abre. Los datos de
 * origen, país y dispositivo se toman de la página de entrada de cada visita.
 */
class TrafficReport
{
    private const WEEKDAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    private const SOURCE_TYPES = [
        'directo' => 'Directo',
        'buscador' => 'Buscadores',
        'redes' => 'Redes sociales',
        'campaña' => 'Campañas',
        'correo' => 'Correo',
        'sitio' => 'Otros sitios',
        'otro' => 'Otros',
    ];

    public function __construct(
        private readonly CarbonInterface $start,
        private readonly CarbonInterface $end,
    ) {}

    private function views(): Builder
    {
        return PageVisit::query()->whereBetween('created_at', [$this->start, $this->end]);
    }

    private function entries(): Builder
    {
        return $this->views()->where('is_entry', true);
    }

    /**
     * Totales del periodo y su variación contra el periodo anterior de igual duración.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $current = $this->totals($this->start, $this->end);

        $length = $this->start->diffInSeconds($this->end);
        $previousEnd = $this->start->copy()->subSecond();
        $previous = $this->totals($previousEnd->copy()->subSeconds((int) $length), $previousEnd);

        $growth = [];

        foreach (['visits', 'visitors', 'views', 'avgDuration'] as $key) {
            $growth[$key] = $this->growth($previous[$key], $current[$key]);
        }

        return [...$current, 'growth' => $growth];
    }

    /**
     * @return array{visits: int, visitors: int, views: int, avgDuration: int, pagesPerVisit: float, bounceRate: float, newVisitors: int}
     */
    private function totals(CarbonInterface $start, CarbonInterface $end): array
    {
        $base = PageVisit::query()->whereBetween('created_at', [$start, $end]);

        $row = (clone $base)
            ->selectRaw('COUNT(*) as views')
            ->selectRaw('COUNT(DISTINCT visitor_id) as visitors')
            ->selectRaw('COUNT(DISTINCT session_id) as visits')
            ->selectRaw('COALESCE(SUM(duration_seconds), 0) as seconds')
            ->first();

        $visits = (int) $row->visits;

        $bounces = $visits === 0 ? 0 : DB::query()
            ->fromSub(
                (clone $base)->select('session_id')->groupBy('session_id')->havingRaw('COUNT(*) = 1'),
                'single_page_sessions',
            )
            ->count();

        $newVisitors = $visits === 0 ? 0 : DB::query()
            ->fromSub(
                PageVisit::query()
                    ->select('visitor_id')
                    ->whereIn('visitor_id', (clone $base)->select('visitor_id')->distinct())
                    ->groupBy('visitor_id')
                    ->havingRaw('MIN(created_at) >= ?', [$start]),
                'first_time_visitors',
            )
            ->count();

        return [
            'visits' => $visits,
            'visitors' => (int) $row->visitors,
            'views' => (int) $row->views,
            'avgDuration' => $visits ? (int) round($row->seconds / $visits) : 0,
            'pagesPerVisit' => $visits ? round($row->views / $visits, 1) : 0.0,
            'bounceRate' => $visits ? round($bounces / $visits * 100, 1) : 0.0,
            'newVisitors' => $newVisitors,
        ];
    }

    /**
     * Visitas, visitantes y páginas vistas agrupadas por día, semana o mes.
     *
     * @return list<array{label: string, visits: int, visitors: int, views: int}>
     */
    public function timeline(string $group): array
    {
        $expression = match ($group) {
            'week' => 'DATE(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY))',
            'month' => "DATE_FORMAT(created_at, '%Y-%m-01')",
            default => 'DATE(created_at)',
        };

        $rows = $this->views()
            ->selectRaw("{$expression} as bucket")
            ->selectRaw('COUNT(*) as views')
            ->selectRaw('COUNT(DISTINCT visitor_id) as visitors')
            ->selectRaw('COUNT(DISTINCT session_id) as visits')
            ->groupBy('bucket')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->bucket)->format('Y-m-d'));

        $cursor = match ($group) {
            'week' => $this->start->copy()->startOfWeek(CarbonInterface::MONDAY),
            'month' => $this->start->copy()->startOfMonth(),
            default => $this->start->copy()->startOfDay(),
        };

        $points = [];

        while ($cursor->lte($this->end)) {
            $key = $cursor->format('Y-m-d');
            $row = $rows->get($key);

            $points[] = [
                'label' => match ($group) {
                    'week' => 'Sem. '.$cursor->locale('es')->translatedFormat('d M'),
                    'month' => ucfirst($cursor->locale('es')->translatedFormat('M Y')),
                    default => $cursor->locale('es')->translatedFormat('d M'),
                },
                'visits' => (int) ($row->visits ?? 0),
                'visitors' => (int) ($row->visitors ?? 0),
                'views' => (int) ($row->views ?? 0),
            ];

            // Asignar: las fechas pueden ser inmutables.
            $cursor = match ($group) {
                'week' => $cursor->copy()->addWeek(),
                'month' => $cursor->copy()->addMonth(),
                default => $cursor->copy()->addDay(),
            };
        }

        return $points;
    }

    /**
     * Visitas por día de la semana y hora (mapa de calor), más totales por hora.
     *
     * @return array{heatmap: list<array{name: string, data: list<array{x: string, y: int}>}>, hours: list<int>, weekdays: list<int>}
     */
    public function schedule(): array
    {
        $rows = $this->entries()
            ->selectRaw('WEEKDAY(created_at) as weekday, HOUR(created_at) as hour, COUNT(*) as total')
            ->groupBy('weekday', 'hour')
            ->get();

        $grid = array_fill(0, 7, array_fill(0, 24, 0));

        foreach ($rows as $row) {
            $grid[(int) $row->weekday][(int) $row->hour] = (int) $row->total;
        }

        $heatmap = [];

        // ApexCharts dibuja la primera serie abajo: se invierte para que el lunes quede arriba.
        foreach (array_reverse(array_keys(self::WEEKDAYS)) as $day) {
            $heatmap[] = [
                'name' => self::WEEKDAYS[$day],
                'data' => array_map(
                    fn (int $hour) => ['x' => sprintf('%02d h', $hour), 'y' => $grid[$day][$hour]],
                    range(0, 23),
                ),
            ];
        }

        $hours = array_map(fn (int $hour) => array_sum(array_column($grid, $hour)), range(0, 23));
        $weekdays = array_map('array_sum', $grid);

        return ['heatmap' => $heatmap, 'hours' => $hours, 'weekdays' => $weekdays];
    }

    /**
     * @return list<array{name: string, total: int}>
     */
    public function sourceTypes(): array
    {
        return $this->entries()
            ->selectRaw('source_type, COUNT(*) as total')
            ->groupBy('source_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'name' => self::SOURCE_TYPES[$row->source_type] ?? ucfirst($row->source_type),
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * @return list<array{name: string, total: int}>
     */
    public function grouped(string $column, int $limit = 8, bool $entriesOnly = true): array
    {
        $query = $entriesOnly ? $this->entries() : $this->views();

        $rows = $query
            ->selectRaw("{$column} as name, COUNT(*) as total")
            ->groupBy($column)
            ->orderByDesc('total')
            ->get();

        return $this->topWithOthers($rows, $limit);
    }

    /**
     * @return list<array{code: string|null, name: string, total: int}>
     */
    public function countries(int $limit = 10): array
    {
        return $this->entries()
            ->selectRaw('country_code, COUNT(*) as total')
            ->groupBy('country_code')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'code' => $row->country_code,
                'name' => VisitClassifier::countryName($row->country_code),
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * @return list<array{name: string, total: int}>
     */
    public function regions(int $limit = 10): array
    {
        return $this->entries()
            ->whereNotNull('region')
            ->selectRaw('country_code, region, COUNT(*) as total')
            ->groupBy('country_code', 'region')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->country_code === 'MX'
                    ? $row->region
                    : $row->region.', '.VisitClassifier::countryName($row->country_code),
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Páginas más vistas con su tiempo promedio.
     *
     * @return list<array{path: string, label: string, views: int, visitors: int, avgDuration: int}>
     */
    public function topPages(int $limit = 12): array
    {
        $rows = $this->views()
            ->selectRaw('path, COUNT(*) as views, COUNT(DISTINCT visitor_id) as visitors')
            ->selectRaw('AVG(duration_seconds) as avg_duration')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit($limit)
            ->get();

        $labels = $this->pageLabels($rows->pluck('path'));

        return $rows->map(fn ($row) => [
            'path' => $row->path,
            'label' => $labels[$row->path],
            'views' => (int) $row->views,
            'visitors' => (int) $row->visitors,
            'avgDuration' => (int) round((float) $row->avg_duration),
        ])->all();
    }

    /**
     * @return list<array{name: string, source: string, total: int}>
     */
    public function campaigns(int $limit = 8): array
    {
        return $this->entries()
            ->whereNotNull('utm_campaign')
            ->selectRaw('utm_campaign, source, COUNT(*) as total')
            ->groupBy('utm_campaign', 'source')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->utm_campaign,
                'source' => $row->source,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Últimas visitas con el recorrido de páginas de cada una.
     *
     * @return list<array<string, mixed>>
     */
    public function recentVisits(int $limit = 20): array
    {
        $entries = $this->entries()
            ->with('user:id,name')
            ->latest('created_at')
            ->limit($limit)
            ->get();

        if ($entries->isEmpty()) {
            return [];
        }

        $pages = PageVisit::query()
            ->whereIn('session_id', $entries->pluck('session_id'))
            ->orderBy('created_at')
            ->get(['session_id', 'path', 'duration_seconds'])
            ->groupBy('session_id');

        $labels = $this->pageLabels($pages->flatten()->pluck('path')->unique());

        $returning = PageVisit::query()
            ->whereIn('visitor_id', $entries->pluck('visitor_id'))
            ->selectRaw('visitor_id, MIN(created_at) as first_seen')
            ->groupBy('visitor_id')
            ->pluck('first_seen', 'visitor_id');

        return $entries->map(function (PageVisit $entry) use ($pages, $labels, $returning) {
            $sessionPages = $pages->get($entry->session_id, collect());
            $firstSeen = $returning->get($entry->visitor_id);

            return [
                'id' => $entry->id,
                'date' => $entry->created_at->locale('es')->translatedFormat('d M, H:i'),
                'visitor' => $entry->user?->name ?? 'Visitante '.strtoupper(substr($entry->visitor_id, 0, 4)),
                'isCustomer' => $entry->user !== null,
                'isReturning' => $firstSeen !== null && Carbon::parse($firstSeen)->lt($entry->created_at),
                'source' => $entry->source,
                'campaign' => $entry->utm_campaign,
                'country' => VisitClassifier::countryName($entry->country_code),
                'region' => $entry->region,
                'device' => $entry->device,
                'browser' => $entry->browser,
                'os' => $entry->os,
                'duration' => (int) $sessionPages->sum('duration_seconds'),
                'pages' => $sessionPages->map(fn ($page) => $labels[$page->path])->values()->all(),
            ];
        })->all();
    }

    /**
     * Nombre legible de cada ruta ("Carrera: Medio Maratón 2026").
     *
     * @param  Collection<int, string>  $paths
     * @return array<string, string>
     */
    private function pageLabels(Collection $paths): array
    {
        $details = [
            'carreras' => ['Carrera', Race::class, 'slug', 'name'],
            'galeria' => ['Galería', Race::class, 'slug', 'name'],
            'productos' => ['Producto', Product::class, 'slug', 'name'],
            'clubes' => ['Club', Club::class, 'slug', 'name'],
            'rutas' => ['Ruta', Route::class, 'id', 'title'],
        ];

        $statics = [
            '' => 'Inicio',
            'carreras' => 'Carreras',
            'descuentos' => 'Descuentos',
            'galeria' => 'Galería',
            'tienda' => 'Tienda',
            'clubes' => 'Clubes',
            'acerca' => 'Acerca de',
            'rutas' => 'Rutas',
            'carrito' => 'Carrito',
            'pedidos' => 'Mis pedidos',
        ];

        $wanted = [];

        foreach ($paths as $path) {
            $segments = explode('/', trim($path, '/'));

            if (count($segments) >= 2 && isset($details[$segments[0]])) {
                $wanted[$segments[0]][] = $segments[1];
            }
        }

        $names = [];

        foreach ($wanted as $prefix => $keys) {
            [, $model, $key, $column] = $details[$prefix];

            $names[$prefix] = $model::query()
                ->whereIn($key, array_unique($keys))
                ->pluck($column, $key)
                ->mapWithKeys(fn ($name, $id) => [(string) $id => $name])
                ->all();
        }

        $labels = [];

        foreach ($paths as $path) {
            $segments = explode('/', trim($path, '/'));
            $prefix = $segments[0];

            $labels[$path] = match (true) {
                count($segments) === 1 && isset($statics[$prefix]) => $statics[$prefix],
                count($segments) >= 2 && isset($details[$prefix]) => $details[$prefix][0].': '
                    .($names[$prefix][$segments[1]] ?? $segments[1]),
                $prefix === 'ventas' => 'Compra',
                $prefix === 'pedidos' => 'Mis pedidos',
                default => $path,
            };
        }

        return $labels;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{name: string, total: int}>
     */
    private function topWithOthers(Collection $rows, int $limit): array
    {
        $top = $rows->take($limit)->map(fn ($row) => [
            'name' => (string) ($row->name ?? 'Desconocido'),
            'total' => (int) $row->total,
        ]);

        $others = (int) $rows->slice($limit)->sum('total');

        if ($others > 0) {
            $top->push(['name' => 'Otros', 'total' => $others]);
        }

        return $top->values()->all();
    }

    private function growth(float|int $previous, float|int $current): float
    {
        if ((float) $previous === 0.0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
