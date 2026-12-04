<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Route;
use App\Models\RouteMedia;
use App\Support\GpxTrack;
use App\Support\PublicUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RouteController extends Controller
{
    /**
     * Mostrar listado de rutas.
     */
    public function index(
        Request $request
    ): Response {
        $search = $request
            ->string('search')
            ->trim()
            ->toString();

        $routes = Route::query()
            ->with([
                'media' => function ($query) {
                    $query
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
            ])
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query
                            ->where(
                                'title',
                                'like',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'description',
                                'like',
                                "%{$search}%"
                            );
                    });
                }
            )
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(
            'admin/routes/Index',
            [
                'routes' => $routes,
                'filters' => [
                    'search' => $search,
                ],
            ]
        );
    }

    /**
     * Mostrar formulario para crear una nueva ruta.
     */
    public function create(): Response
    {
        return Inertia::render(
            'admin/routes/Create'
        );
    }

    /**
     * Crear una nueva ruta.
     */
    public function store(
        Request $request
    ): RedirectResponse {
        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'is_active' => [
                'boolean',
            ],

            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
            ],

            'media' => [
                'nullable',
                'array',
                'max:50',
            ],

            'media.*.type' => [
                'required',
                'in:image,video',
            ],

            'media.*.file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,webm,mov',
                'max:512000',
            ],

            'media.*.title' => [
                'nullable',
                'string',
                'max:255',
            ],

            'media.*.sort_order' => [
                'nullable',
                'integer',
                'min:0',
            ],
        ], [
            'title.required' => 'El título de la ruta es obligatorio.',

            'media.array' => 'Los archivos enviados no son válidos.',

            'media.max' => 'Puedes subir un máximo de 50 archivos por carga.',

            'media.*.file.file' => 'Todos los archivos enviados deben ser válidos.',

            'media.*.file.mimes' => 'Los archivos deben ser JPG, JPEG, PNG, WEBP, MP4, WEBM o MOV.',

            'media.*.file.max' => 'Cada archivo puede pesar como máximo 50 MB.',
        ]);

        $detail = $this->validateDetail($request);

        $route = Route::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $route->update(
            $this->detailData($request, $detail, $route)
        );

        $mediaInput = $request->input(
            'media',
            []
        );

        $mediaFiles = $request->file(
            'media',
            []
        );

        foreach (
            $mediaFiles as $index => $mediaItem
        ) {
            if (
                ! isset($mediaItem['file']) ||
                ! $mediaItem['file']->isValid()
            ) {
                continue;
            }

            $mediaData =
                $mediaInput[$index] ?? [];

            $file =
                $mediaItem['file'];

            /*
             * Detectamos el tipo real por la extensión.
             * No dependemos del type enviado por Vue.
             */
            $extension = strtolower(
                $file->getClientOriginalExtension()
            );

            $type = in_array(
                $extension,
                [
                    'mp4',
                    'webm',
                    'mov',
                    'm4v',
                ],
                true
            )
                ? 'video'
                : 'image';

            $directory = storage_path(
                $type === 'image'
                    ? "app/public/routes/{$route->id}/images"
                    : "app/public/routes/{$route->id}/videos"
            );

            if (! is_dir($directory)) {
                mkdir(
                    $directory,
                    0755,
                    true
                );
            }

            $filename =
                uniqid().
                '.'.
                $file->getClientOriginalExtension();

            $file->move(
                $directory,
                $filename
            );

            $path =
                $type === 'image'
                    ? "routes/{$route->id}/images/{$filename}"
                    : "routes/{$route->id}/videos/{$filename}";

            RouteMedia::create([
                'route_id' => $route->id,
                'type' => $type,
                'file' => $path,
                'title' => $mediaData['title'] ?? null,
                'sort_order' => $mediaData['sort_order']
                    ?? $index,
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Ruta creada correctamente.',
        ]);

        return redirect()
            ->route('admin.routes.index');
    }

    /**
     * Mostrar una ruta.
     */
    public function show(
        Route $route
    ): Response {
        $route->load([
            'media' => function ($query) {
                $query
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
        ]);

        return Inertia::render(
            'admin/routes/Show',
            [
                'route' => $route,
            ]
        );
    }

    /**
     * Mostrar formulario para editar una ruta.
     */
    public function edit(
        Route $route
    ): Response {
        $route->load([
            'media' => function ($query) {
                $query
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
        ]);

        return Inertia::render(
            'admin/routes/Edit',
            [
                'route' => $route,
            ]
        );
    }

    /**
     * Actualizar una ruta.
     */
    public function update(
        Request $request,
        Route $route
    ): RedirectResponse {
        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'is_active' => [
                'boolean',
            ],

            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
            ],

            'media' => [
                'nullable',
                'array',
                'max:50',
            ],

            'media.*.file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,webm,mov',
                'max:51200',
            ],

            'media.*.title' => [
                'nullable',
                'string',
                'max:255',
            ],

            'media.*.sort_order' => [
                'nullable',
                'integer',
                'min:0',
            ],

            'remove_media' => [
                'nullable',
                'array',
            ],

            'remove_media.*' => [
                'integer',
            ],

            'media_order' => [
                'nullable',
                'array',
            ],

            'media_order.*.id' => [
                'required',
                'integer',
            ],

            'media_order.*.sort_order' => [
                'required',
                'integer',
                'min:0',
            ],
        ], [
            'title.required' => 'El título de la ruta es obligatorio.',

            'media.*.file.file' => 'Todos los archivos enviados deben ser válidos.',

            'media.*.file.mimes' => 'Los archivos deben ser JPG, JPEG, PNG, WEBP, MP4, WEBM o MOV.',

            'media.*.file.max' => 'Cada archivo puede pesar como máximo 50 MB.',
        ]);

        $detail = $this->validateDetail($request);

        /*
         * Actualizar información principal.
         */
        $route->update($this->detailData($request, $detail, $route));

        $route->update([
            'title' => $validated['title'],

            'description' => $validated['description'] ?? null,

            'is_active' => $validated['is_active'] ?? true,

            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        /*
         * Eliminar archivos multimedia
         * que fueron quitados desde Edit.vue.
         */
        $removeMedia =
            $validated['remove_media']
            ?? [];

        if (! empty($removeMedia)) {
            $mediaItems = RouteMedia::query()
                ->where('route_id', $route->id)
                ->whereIn(
                    'id',
                    $removeMedia
                )
                ->get();

            foreach ($mediaItems as $media) {
                if ($media->file) {
                    $filePath = storage_path(
                        'app/public/'.
                        $media->file
                    );

                    if (is_file($filePath)) {
                        unlink($filePath);
                    }
                }

                $media->delete();
            }
        }

        /*
         * Actualizar el orden de los
         * archivos existentes.
         */
        $mediaOrder =
            $validated['media_order']
            ?? [];

        if (! empty($mediaOrder)) {
            $mediaIds = $route
                ->media()
                ->pluck('id')
                ->map(
                    fn ($id) => (int) $id
                )
                ->toArray();

            foreach ($mediaOrder as $item) {
                $mediaId =
                    (int) $item['id'];

                if (
                    ! in_array(
                        $mediaId,
                        $mediaIds,
                        true
                    )
                ) {
                    continue;
                }

                RouteMedia::where(
                    'id',
                    $mediaId
                )
                    ->where(
                        'route_id',
                        $route->id
                    )
                    ->update([
                        'sort_order' => $item['sort_order'],
                    ]);
            }
        }

        /*
         * Agregar nuevos archivos.
         */
        $mediaInput =
            $request->input(
                'media',
                []
            );

        $mediaFiles =
            $request->file(
                'media',
                []
            );

        if (! empty($mediaFiles)) {
            $lastOrder = (int) $route
                ->media()
                ->max('sort_order');

            foreach (
                $mediaFiles as $index => $mediaItem
            ) {
                if (
                    ! isset(
                        $mediaItem['file']
                    ) ||
                    ! $mediaItem['file']->isValid()
                ) {
                    continue;
                }

                $mediaData =
                    $mediaInput[$index] ?? [];

                $file =
                    $mediaItem['file'];

                /*
                 * Detectar tipo real por extensión.
                 */
                $extension = strtolower(
                    $file->getClientOriginalExtension()
                );

                $type = in_array(
                    $extension,
                    [
                        'mp4',
                        'webm',
                        'mov',
                        'm4v',
                    ],
                    true
                )
                    ? 'video'
                    : 'image';

                $lastOrder++;

                $directory = storage_path(
                    $type === 'image'
                        ? "app/public/routes/{$route->id}/images"
                        : "app/public/routes/{$route->id}/videos"
                );

                if (! is_dir($directory)) {
                    mkdir(
                        $directory,
                        0755,
                        true
                    );
                }

                $filename =
                    uniqid().
                    '.'.
                    $file->getClientOriginalExtension();

                $file->move(
                    $directory,
                    $filename
                );

                $path =
                    $type === 'image'
                        ? "routes/{$route->id}/images/{$filename}"
                        : "routes/{$route->id}/videos/{$filename}";

                RouteMedia::create([
                    'route_id' => $route->id,

                    'type' => $type,

                    'file' => $path,

                    'title' => $mediaData['title']
                        ?? null,

                    'sort_order' => $mediaData['sort_order']
                        ?? $lastOrder,
                ]);
            }
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Ruta actualizada correctamente.',
        ]);

        return redirect()
            ->route('admin.routes.index');
    }

    /**
     * Eliminar una ruta.
     */
    public function destroy(
        Route $route
    ): RedirectResponse {
        $route->load('media');

        foreach ($route->media as $media) {
            if ($media->file) {
                $filePath = storage_path(
                    'app/public/'.
                    $media->file
                );

                if (is_file($filePath)) {
                    unlink($filePath);
                }
            }
        }

        $this->deleteMapImage($route);
        $this->deleteGpx($route);

        $route->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Ruta eliminada correctamente.',
        ]);

        return redirect()
            ->route('admin.routes.index');
    }

    /**
     * Actualizar el orden de las imágenes y videos.
     */
    public function updateOrder(
        Request $request,
        Route $route
    ): RedirectResponse {
        $validated = $request->validate([
            'items' => [
                'required',
                'array',
                'min:1',
            ],

            'items.*.id' => [
                'required',
                'integer',
            ],

            'items.*.sort_order' => [
                'required',
                'integer',
                'min:0',
            ],
        ]);

        $mediaIds = $route
            ->media()
            ->pluck('id')
            ->map(
                fn ($id) => (int) $id
            )
            ->toArray();

        foreach ($validated['items'] as $item) {
            if (
                ! in_array(
                    (int) $item['id'],
                    $mediaIds,
                    true
                )
            ) {
                continue;
            }

            RouteMedia::where(
                'id',
                $item['id']
            )
                ->where(
                    'route_id',
                    $route->id
                )
                ->update([
                    'sort_order' => $item['sort_order'],
                ]);
        }

        return back();
    }

    /**
     * Actualizar información de un archivo multimedia.
     */
    public function updateMedia(
        Request $request,
        Route $route,
        RouteMedia $media
    ): RedirectResponse {
        if (
            $media->route_id !==
            $route->id
        ) {
            abort(404);
        }

        $validated = $request->validate([
            'title' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $media->update([
            'title' => $validated['title'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'El archivo se actualizó correctamente.',
        ]);

        return back();
    }

    /**
     * Eliminar una imagen o video.
     */
    public function destroyMedia(
        Route $route,
        RouteMedia $media
    ): RedirectResponse {
        if (
            $media->route_id !==
            $route->id
        ) {
            abort(404);
        }

        if ($media->file) {
            $filePath = storage_path(
                'app/public/'.
                $media->file
            );

            if (is_file($filePath)) {
                unlink($filePath);
            }
        }

        $media->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'El archivo se eliminó correctamente.',
        ]);

        return back();
    }

    /*
    |--------------------------------------------------------------------------
    | Detalle de la ruta
    |--------------------------------------------------------------------------
    */

    /**
     * Validar lugar, horarios, mapa y puntos por distancia.
     *
     * @return array<string, mixed>
     */
    private function validateDetail(Request $request): array
    {
        return $request->validate([
            'location' => ['nullable', 'string', 'max:255'],
            'activation_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'maps_url' => ['nullable', 'url:https', 'max:2048'],
            'map_embed_url' => ['nullable', 'string', 'max:4000'],
            'map_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_map_image' => ['nullable', 'boolean'],

            'distances' => ['nullable', 'array', 'max:10'],
            'distances.*.label' => ['required', 'string', 'max:50'],
            // Camino dibujado sobre el mapa, en %: "12.5,40 13.1,41.2".
            'distances.*.path' => ['nullable', 'string', 'max:20000', 'regex:'.Route::PATH_PATTERN],
            // GPX guardado que se conserva, y archivo nuevo.
            'distances.*.gpx' => ['nullable', 'string', 'max:255'],
            // Nombre con el que se descarga el archivo (sin ".gpx").
            'distances.*.gpx_name' => ['nullable', 'string', 'max:80'],
            'distances.*.gpx_file' => [
                'nullable',
                'file',
                'extensions:gpx',
                'max:10240',
                function (string $attribute, mixed $file, \Closure $fail): void {
                    if ($file instanceof UploadedFile && ! $this->readGpx($file)) {
                        $fail('El archivo no es un GPX con un recorrido válido.');
                    }
                },
            ],
            'distances.*.points' => ['nullable', 'array', 'max:40'],
            'distances.*.points.*.km' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'distances.*.points.*.type' => ['required', 'in:'.implode(',', Route::POINT_TYPES)],
            'distances.*.points.*.title' => ['required', 'string', 'max:120'],
            'distances.*.points.*.description' => ['nullable', 'string', 'max:255'],
            // Posición sobre la imagen del mapa, en % (0-100).
            'distances.*.points.*.x' => ['nullable', 'numeric', 'between:0,100'],
            'distances.*.points.*.y' => ['nullable', 'numeric', 'between:0,100'],
        ], [
            'activation_time.date_format' => 'La hora de activación no es válida.',
            'start_time.date_format' => 'La hora de salida no es válida.',
            'maps_url.url' => 'El enlace de Maps debe ser una URL https válida.',
            'map_image.image' => 'El mapa debe ser una imagen.',
            'map_image.mimes' => 'El mapa debe ser JPG, PNG o WEBP.',
            'map_image.max' => 'La imagen del mapa puede pesar como máximo 10 MB.',
            'distances.*.label.required' => 'Cada distancia necesita un nombre (ej. 5 km).',
            'distances.*.path.max' => 'El camino es demasiado largo. Bórralo y dibújalo con menos detalle.',
            'distances.*.path.regex' => 'El camino dibujado no es válido. Bórralo y vuelve a dibujarlo.',
            'distances.*.gpx_file.extensions' => 'El archivo debe tener extensión .gpx.',
            'distances.*.gpx_file.max' => 'El GPX puede pesar como máximo 10 MB.',
            'distances.*.gpx_name.max' => 'El nombre del archivo puede tener como máximo 80 caracteres.',
            'distances.*.points.*.title.required' => 'Cada punto necesita un título.',
            'distances.*.points.*.type.in' => 'El tipo de punto no es válido.',
        ]);
    }

    /**
     * Arma los datos del detalle a guardar (incluye el manejo del
     * archivo del mapa).
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    private function detailData(Request $request, array $detail, Route $route): array
    {
        $embedInput = trim((string) ($detail['map_embed_url'] ?? ''));
        $embedUrl = Route::normalizeEmbedUrl($embedInput);

        if ($embedInput !== '' && $embedUrl === null) {
            throw ValidationException::withMessages([
                'map_embed_url' => 'Pega el enlace de Google My Maps (o el código "Insertar mapa" de Google Maps).',
            ]);
        }

        $distances = collect($detail['distances'] ?? [])
            ->map(fn (array $distance) => [
                ...$this->gpxData($distance, $route, (string) $request->input('title')),
                'label' => trim($distance['label']),
                'path' => $distance['path'] ?? null,
                'points' => collect($distance['points'] ?? [])
                    ->map(fn (array $point) => [
                        'km' => isset($point['km']) && $point['km'] !== ''
                            ? round((float) $point['km'], 2)
                            : null,
                        'type' => $point['type'],
                        'title' => trim($point['title']),
                        'description' => trim((string) ($point['description'] ?? '')) ?: null,
                        ...$this->pointPosition($point),
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        $data = [
            'location' => $detail['location'] ?? null,
            'activation_time' => $detail['activation_time'] ?? null,
            'start_time' => $detail['start_time'] ?? null,
            'maps_url' => $detail['maps_url'] ?? null,
            'map_embed_url' => $embedUrl,
            'distances' => $distances ?: null,
        ];

        $this->deleteGpx($route, array_column($distances, 'gpx'));

        if ($request->boolean('remove_map_image') || $request->hasFile('map_image')) {
            $this->deleteMapImage($route);
            $data['map_image'] = null;
        }

        if ($request->hasFile('map_image')) {
            $data['map_image'] = PublicUpload::store(
                $request->file('map_image'),
                "routes/{$route->id}/map",
            );
        }

        return $data;
    }

    /**
     * Posición del punto sobre la imagen (en %). Solo se guarda si
     * vienen ambas coordenadas.
     *
     * @param  array<string, mixed>  $point
     * @return array{x: float|null, y: float|null}
     */
    private function pointPosition(array $point): array
    {
        $x = $point['x'] ?? null;
        $y = $point['y'] ?? null;

        if ($x === null || $x === '' || $y === null || $y === '') {
            return ['x' => null, 'y' => null];
        }

        return ['x' => round((float) $x, 2), 'y' => round((float) $y, 2)];
    }

    private function readGpx(UploadedFile $file): ?GpxTrack
    {
        return GpxTrack::parse((string) file_get_contents($file->getPathname()));
    }

    /**
     * GPX y ruta de Google Maps de una distancia. Salen del archivo nuevo;
     * si no hay, se conserva el GPX que ya tenía (solo si pertenece a esta
     * misma ruta).
     *
     * @param  array<string, mixed>  $distance
     * @return array{gpx: string|null, gpx_name: string|null, gpx_km: float|null, directions_url: string|null}
     */
    private function gpxData(array $distance, Route $route, string $title): array
    {
        $file = $distance['gpx_file'] ?? null;
        $track = $file instanceof UploadedFile ? $this->readGpx($file) : null;
        $name = Route::gpxFileName((string) ($distance['gpx_name'] ?? ''));

        if ($track) {
            $path = "routes/{$route->id}/gpx/".Str::random(40).'.gpx';

            Storage::disk('public')->put(
                $path,
                $track->toXml($name ?? "{$title} - ".trim($distance['label'])),
            );

            return [
                'gpx' => $path,
                'gpx_name' => $name,
                'gpx_km' => $track->km(),
                'directions_url' => $track->directionsUrl(),
            ];
        }

        $current = collect($route->distances ?? [])->first(
            fn (array $item) => ! empty($item['gpx'])
                && $item['gpx'] === ($distance['gpx'] ?? null),
        );

        if (! $current) {
            return ['gpx' => null, 'gpx_name' => null, 'gpx_km' => null, 'directions_url' => null];
        }

        // El enlace a Maps se vuelve a calcular con el GPX guardado, por si
        // cambió la forma de armarlo.
        $stored = Storage::disk('public')->exists($current['gpx'])
            ? GpxTrack::parse((string) Storage::disk('public')->get($current['gpx']))
            : null;

        return [
            'gpx' => $current['gpx'],
            'gpx_name' => $name,
            'gpx_km' => $current['gpx_km'] ?? null,
            'directions_url' => $stored?->directionsUrl() ?? ($current['directions_url'] ?? null),
        ];
    }

    /**
     * Borra los GPX guardados de la ruta, salvo los indicados.
     *
     * @param  array<int, string|null>  $keep
     */
    private function deleteGpx(Route $route, array $keep = []): void
    {
        $stored = array_filter(array_column($route->distances ?? [], 'gpx'));

        Storage::disk('public')->delete(array_values(array_diff($stored, array_filter($keep))));
    }

    private function deleteMapImage(Route $route): void
    {
        if ($route->map_image) {
            Storage::disk('public')->delete($route->map_image);
        }
    }
}
