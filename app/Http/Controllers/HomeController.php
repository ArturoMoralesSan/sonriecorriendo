<?php

namespace App\Http\Controllers;

use App\Models\AboutPage;
use App\Models\Banner;
use App\Models\Club;
use App\Models\Collaborator;
use App\Models\Product;
use App\Models\Race;
use App\Models\RaceGallery;
use App\Models\Route;
use App\Models\Sponsor;
use App\Support\Seo;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomeController extends Controller
{
    public function index(): Response
    {
        $today = Carbon::today();

        $races = Race::query()
            ->with([
                'distances.prices' => function ($query) {
                    $query
                        ->where('is_active', true)
                        ->orderBy('price');
                },
            ])
            ->whereIn('status', [
                'published',
                'registration_open',
                'registration_closed',
                'finished',
            ])
            // Próximos primero (del más cercano al más lejano),
            // después los ya realizados (del más reciente al más antiguo).
            ->orderByRaw('CASE WHEN event_date >= ? THEN 0 ELSE 1 END', [$today->toDateString()])
            ->orderByRaw('CASE WHEN event_date >= ? THEN event_date END ASC', [$today->toDateString()])
            ->orderByDesc('event_date')
            // En inicio solo dos; las demás están en "Ver todos los eventos".
            ->limit(2)
            ->get();

        $clubs = Club::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(4)
            ->get();

        $products = Product::query()
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->orderBy('name')
            ->limit(3)
            ->get();

        $gallery = RaceGallery::query()
            ->with([
                'race:id,name,slug,status',
            ])
            ->where('is_active', true)
            ->whereHas('race', function ($query) {
                $query->whereIn('status', [
                    'published',
                    'registration_open',
                    'finished',
                ]);
            })
            ->orderBy('sort_order')
            ->latest('id')
            ->limit(4)
            ->get();

        $sponsors = Sponsor::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $collaborators = Collaborator::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'image', 'website']);

        $banners = Banner::query()
            ->where('page', 'home')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Avisos: tarjetas con imagen y texto en el inicio.
        $promos = Banner::query()
            ->where('page', 'avisos')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'title',
                'description',
                'image',
                'mobile_image',
                'button_text',
                'button_url',
            ]);

        $routes = Route::query()
            ->with([
                'media' => function ($query) {
                    $query
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
            ])
            ->where('is_active', true)
            // En inicio se muestra el mapa: primero las rutas que lo tienen.
            ->orderByRaw('CASE WHEN map_image IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(2)
            ->get();

        /*
         * Resultados: la última carrera culminada que tenga enlace de
         * resultados. Culminada = marcada como finalizada o con fecha
         * ya pasada (aunque no se haya cambiado el estado).
         */
        $winnerRace = Race::query()
            ->whereIn('status', [
                'published',
                'registration_open',
                'registration_closed',
                'finished',
            ])
            ->whereNotNull('event_date')
            ->whereDate('event_date', '<=', $today->toDateString())
            ->where(function ($query) use ($today) {
                $query
                    ->where('status', 'finished')
                    ->orWhereDate('event_date', '<', $today->toDateString());
            })
            ->whereNotNull('results_url')
            ->where('results_url', '!=', '')
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->first([
                'id',
                'name',
                'slug',
                'event_date',
                'results_url',
            ]);

        /*
         * Promocional de la carrera activa: inclusiones y kit de
         * recuperación marcados como "Destacar en página principal".
         */
        $featuredKit = $this->featuredKit();

        return Inertia::render('Welcome', [
            'seo' => Seo::make(null, AboutPage::current()->text),
            'featuredKit' => $featuredKit,
            'races' => $races,
            'clubs' => $clubs,
            'products' => $products,
            'gallery' => $gallery,
            'sponsors' => $sponsors,
            'collaborators' => $collaborators,
            'banners' => $banners,
            'promos' => $promos,
            'routes' => $routes,
            'winnerRace' => $winnerRace,
            'about' => AboutPage::current()
                ->load('images')
                ->only(['title', 'text', 'hashtag', 'images']),
        ]);
    }

    /**
     * Todos los eventos públicos.
     */
    public function races(): Response
    {
        $races = Race::query()
            ->with([
                'distances.prices' => function ($query) {
                    $query
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('price');
                },
            ])
            ->whereIn('status', [
                'published',
                'registration_open',
                'registration_closed',
                'finished',
            ])
            ->orderBy('event_date')
            ->get();

        $banners = Banner::query()
            ->where('page', 'eventos')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Races', [
            'seo' => Seo::make('Carreras y eventos', 'Calendario de carreras de Sonríe Corriendo: fechas, distancias, precios e inscripciones.', $races->first()?->banner),
            'events' => $races,
            'banners' => $banners,
        ]);
    }

    public function race(string $slug): Response
    {
        $race = Race::query()
            ->with([
                'distances' => function ($query) {
                    $query
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->with([
                            'prices' => function ($query) {
                                $query
                                    ->where('is_active', true)
                                    ->orderBy('sort_order')
                                    ->orderBy('price');
                            },
                            'inclusions' => function ($query) {
                                $query
                                    ->where('included', true)
                                    ->orderBy('sort_order');
                            },
                            'categories' => function ($query) {
                                $query
                                    ->where('is_active', true)
                                    ->orderBy('sort_order');
                            },
                        ]);
                },
                'gallery' => function ($query) {
                    $query
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
                'kitImages' => function ($query) {
                    $query
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
                'recoveryItems',
            ])
            ->where('slug', $slug)
            ->whereIn('status', [
                'published',
                'registration_open',
                'registration_closed',
                'finished',
            ])
            ->firstOrFail();

        $hasDiscount = $race->discountParticipants()->exists()
            && filled($race->discount_registration_url);

        return Inertia::render('RaceShow', [
            'seo' => Seo::make($race->name, $race->description ?: $this->raceSummary($race), $race->banner ?: $race->logo),
            'race' => $race,
            'hasDiscount' => $hasDiscount,
            'discountAmount' => $hasDiscount
                ? $race->discount_amount
                : null,
        ]);
    }

    public function galleries(): Response
    {
        $gallery = RaceGallery::query()
            ->with([
                'race:id,name,slug,status',
            ])
            ->where('is_active', true)
            ->whereHas('race', function ($query) {
                $query->whereIn('status', [
                    'published',
                    'registration_open',
                    'finished',
                ]);
            })
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        $banners = Banner::query()
            ->where('page', 'galeria')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Gallery', [
            'seo' => Seo::make('Galería', 'Fotos de las carreras y eventos de Sonríe Corriendo.', $gallery->first()?->image),
            'gallery' => $gallery,
            'banners' => $banners,
        ]);
    }

    public function gallery(string $slug)
    {
        $race = Race::query()
            ->where('slug', $slug)
            ->whereIn('status', [
                'published',
                'registration_open',
                'finished',
            ])
            ->firstOrFail();

        $gallery = RaceGallery::query()
            ->where('race_id', $race->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'race_id',
                'image',
                'sort_order',
            ]);

        return Inertia::render('GalleryShow', [
            'seo' => Seo::make("Fotos de {$race->name}", "Galería de fotos de {$race->name}.", $gallery->first()?->image ?: $race->banner),
            'race' => $race->only([
                'id',
                'name',
                'slug',
            ]),
            'gallery' => $gallery,
        ]);
    }

    public function shop(): Response
    {
        $products = Product::query()
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->orderBy('name')
            ->get();

        $banners = Banner::query()
            ->where('page', 'productos')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Shop', [
            'seo' => Seo::make('Tienda', 'Playeras, medallas y artículos para corredores de Sonríe Corriendo.', $products->first()?->image),
            'products' => $products,
            'banners' => $banners,
        ]);
    }

    public function product(string $slug)
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        return Inertia::render('ProductShow', [
            'seo' => Seo::make($product->name, $product->description, $product->image, 'product'),
            'product' => $product,
        ]);
    }

    public function clubs(): Response
    {
        $banners = Banner::query()
            ->where('page', 'clubes')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $clubs = Club::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return Inertia::render('Clubs', [
            'seo' => Seo::make('Clubes de corredores', 'Conoce los clubes de corredores que forman parte de Sonríe Corriendo.', $clubs->first()?->logo),
            'clubs' => $clubs,
            'banners' => $banners,
        ]);
    }

    public function club(string $slug): Response
    {
        $club = Club::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        return Inertia::render('ClubShow', [
            'seo' => Seo::make($club->name, $club->description ?: "Club de corredores {$club->name} {$club->city}.", $club->logo),
            'club' => $club,
        ]);
    }

    public function results(): Response
    {
        $banners = Banner::query()
            ->where('page', 'resultados')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Results', [
            'banners' => $banners,
        ]);
    }

    /**
     * "Acerca" es una sección de Inicio; la dirección anterior lleva ahí.
     */
    public function about(): RedirectResponse
    {
        return redirect('/#nosotros');
    }

    public function routes(): Response
    {
        $routes = Route::query()
            ->with([
                'media' => function ($query) {
                    $query
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
            ])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Routes', [
            'seo' => Seo::make('Rutas para correr', 'Rutas de entrenamiento con mapa, distancias y archivos GPX para descargar.', $routes->first()?->map_image),
            'routes' => $routes,
        ]);
    }

    public function route(Route $route): Response
    {
        abort_unless($route->is_active, 404);

        $route->load([
            'media' => function ($query) {
                $query
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
        ]);

        return Inertia::render('RouteShow', [
            'seo' => Seo::make($route->title, $route->description, $route->map_image ?: $route->media->firstWhere('type', 'image')?->file),
            'route' => $route,
        ]);
    }

    /** Descarga del GPX de una distancia de la ruta. */
    public function routeGpx(Route $route, int $distance): StreamedResponse
    {
        $data = $route->distances[$distance] ?? [];
        $file = $data['gpx'] ?? null;

        abort_unless($route->is_active && $file && Storage::disk('public')->exists($file), 404);

        return Storage::disk('public')->download(
            $file,
            (Route::gpxFileName($data['gpx_name'] ?? null)
                ?? Str::slug("{$route->title} {$data['label']}")).'.gpx',
            ['Content-Type' => 'application/gpx+xml'],
        );
    }

    /** Descripción de respaldo para una carrera sin descripción. */
    private function raceSummary(Race $race): string
    {
        return collect([
            $race->name,
            $race->event_date ? Carbon::parse($race->event_date)->translatedFormat('j \\d\\e F \\d\\e Y') : null,
            $race->location ?: $race->city,
        ])->filter()->implode(' · ');
    }

    /**
     * Inclusiones y kit de recuperación destacados de la carrera activa.
     *
     * @return array<string, mixed>|null
     */
    private function featuredKit(): ?array
    {
        $race = Race::featured();

        if (! $race) {
            return null;
        }

        $race->load([
            'distances' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->with(['inclusions' => fn ($query) => $query
                    ->where('included', true)
                    ->orderBy('sort_order')]),
            'recoveryItems' => fn ($query) => $query->where('show_on_home', true),
        ]);

        $inclusions = $race->distances
            ->flatMap(fn ($distance) => $distance->inclusions
                ->where('show_on_home', true)
                ->map(fn ($inclusion) => [...$inclusion->only(['name', 'description', 'icon', 'image']), 'distance' => $distance->name]))
            ->values();

        if ($inclusions->isEmpty() && $race->recoveryItems->isEmpty()) {
            return null;
        }

        return [
            'race' => $race->only(['id', 'name', 'slug', 'status']),
            'distances' => $race->distances->pluck('name')->values(),
            'inclusions' => $inclusions,
            'recovery' => $race->recoveryItems->map->only(['name', 'description', 'icon', 'image'])->values(),
        ];
    }
}
