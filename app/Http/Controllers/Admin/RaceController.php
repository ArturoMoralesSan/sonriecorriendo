<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRaceRequest;
use App\Http\Requests\Admin\UpdateRaceRequest;
use App\Models\Race;
use App\Models\RaceInclusion;
use App\Models\RaceKitImage;
use App\Models\RaceRecoveryItem;
use App\Support\PublicUpload;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class RaceController extends Controller
{
    /**
     * Display a listing of the races.
     */
    public function index(): Response
    {
        $search = request('search');

        $races = Race::query()
            ->withCount([
                'distances' => fn ($query) => $query->where(
                    'is_active',
                    true
                ),
            ])
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('state', 'like', "%{$search}%");
                });
            })
            ->latest('event_date')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/races/Index', [
            'races' => $races,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Show the form for creating a new race.
     */
    public function create(): Response
    {
        return Inertia::render('admin/races/Create');
    }

    /**
     * Store a newly created race.
     */
    public function store(
        StoreRaceRequest $request
    ): RedirectResponse {
        $data = $request->validated();

        $distances = $data['distances'] ?? [];

        unset($data['distances'], $data['recovery_items']);

        /*
         * Banner
         */
        if ($request->hasFile('banner')) {
            $banner = $request->file('banner');

            if ($banner && $banner->isValid()) {
                $filename =
                    uniqid().
                    '.'.
                    $banner->getClientOriginalExtension();

                $directory = storage_path(
                    'app/public/races/banners'
                );

                if (! is_dir($directory)) {
                    mkdir(
                        $directory,
                        0755,
                        true
                    );
                }

                $banner->move(
                    $directory,
                    $filename
                );

                $data['banner'] =
                    'races/banners/'.$filename;
            }
        }

        /*
         * Carrera + configuración
         */
        $race = DB::transaction(function () use (
            $data,
            $distances,
            $request
        ) {
            $race = Race::create($data);

            foreach ($distances as $distanceData) {
                $this->createDistance(
                    $race,
                    $distanceData
                );
            }

            $this->syncRecoveryItems(
                $race,
                $request
            );

            $this->storeKitImages(
                $race,
                $request
            );

            return $race;
        });

        // Ajustar el estado según las fechas capturadas.
        $race->load('distances.prices')->syncAutomaticStatus();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'La carrera se creó correctamente.',
        ]);

        return to_route(
            'admin.races.show',
            $race
        );
    }

    /**
     * Display the specified race.
     */
    public function show(
        Race $race
    ): Response {
        $race->load([
            'distances.prices',
            'distances.inclusions',
            'distances.categories',
            'sponsors.sponsor',
            'sponsors.payments',
            'kitImages',
        ]);

        return Inertia::render('admin/races/Show', [
            'race' => $race,
        ]);
    }

    /**
     * Show the form for editing the specified race.
     */
    public function edit(
        Race $race
    ): Response {
        $race->load([
            'distances.prices',
            'distances.inclusions',
            'distances.categories',
            'kitImages',
            'recoveryItems',
        ]);

        /*
         * Convertir la carrera a un arreglo para controlar
         * el formato de las fechas que recibe Vue.
         */
        $raceData = $race->toArray();

        /*
         * Fechas de inscripción.
         */
        $raceData['registration_opens_at'] =
            $this->formatDateTimeForForm(
                $race->registration_opens_at
            );

        $raceData['registration_closes_at'] =
            $this->formatDateTimeForForm(
                $race->registration_closes_at
            );

        /*
         * Fechas de los periodos de precios.
         */
        foreach ($race->distances as $distanceIndex => $distance) {
            foreach ($distance->prices as $priceIndex => $price) {
                $raceData['distances'][$distanceIndex]['prices'][$priceIndex]['starts_at'] =
                    $this->formatDateTimeForForm(
                        $price->starts_at
                    );

                $raceData['distances'][$distanceIndex]['prices'][$priceIndex]['ends_at'] =
                    $this->formatDateTimeForForm(
                        $price->ends_at
                    );
            }
        }

        return Inertia::render('admin/races/Edit', [
            'race' => $raceData,
        ]);
    }

    /**
     * Update the specified race.
     */
    public function update(
        UpdateRaceRequest $request,
        Race $race
    ): RedirectResponse {
        $data = $request->validated();

        $distances = $data['distances'] ?? [];

        unset($data['distances'], $data['recovery_items']);

        /*
         * Banner
         */
        if ($request->hasFile('banner')) {
            $banner = $request->file('banner');

            if ($banner && $banner->isValid()) {
                if ($race->banner) {
                    Storage::disk('public')->delete(
                        $race->banner
                    );

                    $oldBanner = storage_path(
                        'app/public/'.$race->banner
                    );

                    if (is_file($oldBanner)) {
                        unlink($oldBanner);
                    }
                }

                $filename =
                    uniqid().
                    '.'.
                    $banner->getClientOriginalExtension();

                $directory = storage_path(
                    'app/public/races/banners'
                );

                if (! is_dir($directory)) {
                    mkdir(
                        $directory,
                        0755,
                        true
                    );
                }

                $banner->move(
                    $directory,
                    $filename
                );

                $data['banner'] =
                    'races/banners/'.$filename;
            }
        } else {
            unset($data['banner']);
        }

        /*
         * Carrera + configuración
         */
        DB::transaction(function () use (
            $race,
            $data,
            $distances,
            $request
        ) {
            $race->update($data);

            $this->updateDistances(
                $race,
                $distances
            );

            $this->updateKitImages(
                $race,
                $request
            );

            $this->syncRecoveryItems(
                $race,
                $request
            );
        });

        // Ajustar el estado según las fechas capturadas.
        $race->refresh()->load('distances.prices')->syncAutomaticStatus();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'La carrera se actualizó correctamente.',
        ]);

        return to_route(
            'admin.races.show',
            $race
        );
    }

    /**
     * Remove the specified race.
     */
    public function destroy(
        Race $race
    ): RedirectResponse {
        /*
         * Eliminar banner.
         */
        if ($race->banner) {
            Storage::disk('public')->delete(
                $race->banner
            );

            $banner = storage_path(
                'app/public/'.$race->banner
            );

            if (is_file($banner)) {
                unlink($banner);
            }
        }

        /*
         * Eliminar imágenes del kit.
         */
        $kitImages = $race->kitImages()->get();

        foreach ($kitImages as $kitImage) {
            if ($kitImage->image) {
                Storage::disk('public')->delete(
                    $kitImage->image
                );

                $imagePath = storage_path(
                    'app/public/'.$kitImage->image
                );

                if (is_file($imagePath)) {
                    unlink($imagePath);
                }
            }
        }

        $race->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'La carrera se eliminó correctamente.',
        ]);

        return to_route(
            'admin.races.index'
        );
    }

    /**
     * Format a date for datetime-local inputs.
     */
    private function formatDateTimeForForm($value): ?string
    {
        if (! $value) {
            return null;
        }

        $date = $value instanceof Carbon
            ? $value->copy()
            : Carbon::parse(
                $value,
                config('app.timezone')
            );

        return $date
            ->setTimezone(config('app.timezone'))
            ->format('Y-m-d\TH:i:s');
    }

    /**
     * Create a distance and its configuration.
     */
    private function createDistance(
        Race $race,
        array $distanceData
    ): void {
        $prices = $distanceData['prices'] ?? [];
        $inclusions = $distanceData['inclusions'] ?? [];
        $categories = $distanceData['categories'] ?? [];

        unset(
            $distanceData['id'],
            $distanceData['prices'],
            $distanceData['inclusions'],
            $distanceData['categories']
        );

        $distance = $race->distances()->create(
            $distanceData
        );

        foreach ($prices as $priceData) {
            unset($priceData['id']);

            $distance->prices()->create(
                $priceData
            );
        }

        foreach ($inclusions as $inclusionData) {
            $distance->inclusions()->create(
                $this->inclusionAttributes(
                    $inclusionData,
                    null,
                    $race->id
                )
            );
        }

        foreach ($categories as $categoryData) {
            unset($categoryData['id']);

            $distance->categories()->create(
                $categoryData
            );
        }
    }

    /**
     * Update distances and their configuration.
     */
    private function updateDistances(
        Race $race,
        array $distances
    ): void {
        $existingDistances = $race->distances()
            ->get()
            ->keyBy('id');

        $receivedDistanceIds = [];

        foreach ($distances as $distanceData) {
            $distanceId = $distanceData['id'] ?? null;

            $prices = $distanceData['prices'] ?? [];
            $inclusions = $distanceData['inclusions'] ?? [];
            $categories = $distanceData['categories'] ?? [];

            unset(
                $distanceData['id'],
                $distanceData['prices'],
                $distanceData['inclusions'],
                $distanceData['categories']
            );

            if (
                $distanceId &&
                $existingDistances->has($distanceId)
            ) {
                $distance = $existingDistances->get(
                    $distanceId
                );

                $distance->update(
                    $distanceData
                );
            } else {
                $distance = $race->distances()->create(
                    $distanceData
                );
            }

            $receivedDistanceIds[] = $distance->id;

            $this->updatePrices(
                $distance,
                $prices
            );

            $this->updateInclusions(
                $distance,
                $inclusions
            );

            $this->updateCategories(
                $distance,
                $categories
            );
        }

        $distancesToDelete = $existingDistances
            ->keys()
            ->diff($receivedDistanceIds);

        if ($distancesToDelete->isNotEmpty()) {
            $race->distances()
                ->whereIn(
                    'id',
                    $distancesToDelete
                )
                ->delete();
        }
    }

    /**
     * Update prices.
     */
    private function updatePrices(
        $distance,
        array $prices
    ): void {
        $existingPrices = $distance->prices()
            ->get()
            ->keyBy('id');

        $receivedPriceIds = [];

        foreach ($prices as $priceData) {
            $priceId = $priceData['id'] ?? null;

            unset($priceData['id']);

            if (
                $priceId &&
                $existingPrices->has($priceId)
            ) {
                $price = $existingPrices->get(
                    $priceId
                );

                $price->update(
                    $priceData
                );
            } else {
                $price = $distance->prices()->create(
                    $priceData
                );
            }

            $receivedPriceIds[] = $price->id;
        }

        $pricesToDelete = $existingPrices
            ->keys()
            ->diff($receivedPriceIds);

        if ($pricesToDelete->isNotEmpty()) {
            $distance->prices()
                ->whereIn(
                    'id',
                    $pricesToDelete
                )
                ->delete();
        }
    }

    /**
     * Update inclusions.
     */
    private function updateInclusions(
        $distance,
        array $inclusions
    ): void {
        $existingInclusions = $distance->inclusions()
            ->get()
            ->keyBy('id');

        $receivedInclusionIds = [];

        foreach ($inclusions as $inclusionData) {
            $inclusionId = $inclusionData['id'] ?? null;

            if (
                $inclusionId &&
                $existingInclusions->has($inclusionId)
            ) {
                $inclusion = $existingInclusions->get(
                    $inclusionId
                );

                $inclusion->update(
                    $this->inclusionAttributes(
                        $inclusionData,
                        $inclusion,
                        $distance->race_id
                    )
                );
            } else {
                $inclusion = $distance->inclusions()->create(
                    $this->inclusionAttributes(
                        $inclusionData,
                        null,
                        $distance->race_id
                    )
                );
            }

            $receivedInclusionIds[] = $inclusion->id;
        }

        $inclusionsToDelete = $existingInclusions
            ->keys()
            ->diff($receivedInclusionIds);

        foreach ($existingInclusions->only($inclusionsToDelete->all()) as $inclusion) {
            $this->deleteStoredFile($inclusion->image);
            $inclusion->delete();
        }
    }

    /**
     * Update categories.
     */
    private function updateCategories(
        $distance,
        array $categories
    ): void {
        $existingCategories = $distance->categories()
            ->get()
            ->keyBy('id');

        $receivedCategoryIds = [];

        foreach ($categories as $categoryData) {
            $categoryId = $categoryData['id'] ?? null;

            unset($categoryData['id']);

            if (
                $categoryId &&
                $existingCategories->has($categoryId)
            ) {
                $category = $existingCategories->get(
                    $categoryId
                );

                $category->update(
                    $categoryData
                );
            } else {
                $category = $distance->categories()->create(
                    $categoryData
                );
            }

            $receivedCategoryIds[] = $category->id;
        }

        $categoriesToDelete = $existingCategories
            ->keys()
            ->diff($receivedCategoryIds);

        if ($categoriesToDelete->isNotEmpty()) {
            $distance->categories()
                ->whereIn(
                    'id',
                    $categoriesToDelete
                )
                ->delete();
        }
    }

    /**
     * Store the race kit gallery images.
     */
    private function storeKitImages(
        Race $race,
        $request
    ): void {
        $kitImages = $request->input(
            'kit_images',
            []
        );

        if (! is_array($kitImages)) {
            return;
        }

        foreach ($kitImages as $index => $kitImageData) {
            $file = $request->file(
                "kit_images.{$index}.file"
            );

            if (! $file instanceof UploadedFile) {
                continue;
            }

            if (! $file->isValid()) {
                continue;
            }

            $path = $this->storeKitImage(
                $file
            );

            $race->kitImages()->create([
                'image' => $path,
                'sort_order' => (int) (
                    $kitImageData['sort_order']
                    ?? $index
                ),
                'is_active' => filter_var(
                    $kitImageData['is_active']
                    ?? true,
                    FILTER_VALIDATE_BOOLEAN
                ),
            ]);
        }
    }

    /**
     * Update the race kit gallery images.
     */
    private function updateKitImages(
        Race $race,
        $request
    ): void {
        $kitImages = $request->input(
            'kit_images',
            []
        );

        if (! is_array($kitImages)) {
            $kitImages = [];
        }

        $existingImages = $race->kitImages()
            ->get()
            ->keyBy('id');

        $receivedImageIds = [];

        foreach ($kitImages as $index => $kitImageData) {
            $imageId = $kitImageData['id'] ?? null;

            /*
             * Imagen existente.
             */
            if (
                $imageId &&
                $existingImages->has($imageId)
            ) {
                $kitImage = $existingImages->get(
                    $imageId
                );

                $kitImage->update([
                    'sort_order' => (int) (
                        $kitImageData['sort_order']
                        ?? $index
                    ),
                    'is_active' => filter_var(
                        $kitImageData['is_active']
                        ?? true,
                        FILTER_VALIDATE_BOOLEAN
                    ),
                ]);

                $receivedImageIds[] = $kitImage->id;

                continue;
            }

            /*
             * Nueva imagen.
             */
            $file = $request->file(
                "kit_images.{$index}.file"
            );

            if (
                ! $file instanceof UploadedFile ||
                ! $file->isValid()
            ) {
                continue;
            }

            $path = $this->storeKitImage(
                $file
            );

            $kitImage = $race->kitImages()->create([
                'image' => $path,
                'sort_order' => (int) (
                    $kitImageData['sort_order']
                    ?? $index
                ),
                'is_active' => filter_var(
                    $kitImageData['is_active']
                    ?? true,
                    FILTER_VALIDATE_BOOLEAN
                ),
            ]);

            $receivedImageIds[] = $kitImage->id;
        }

        /*
         * Eliminar imágenes que ya no existen en el formulario.
         */
        $imagesToDelete = $existingImages
            ->keys()
            ->diff($receivedImageIds);

        if ($imagesToDelete->isNotEmpty()) {
            $images = $race->kitImages()
                ->whereIn(
                    'id',
                    $imagesToDelete
                )
                ->get();

            foreach ($images as $image) {
                $this->deleteKitImageFile(
                    $image
                );

                $image->delete();
            }
        }
    }

    /**
     * Store a kit gallery image.
     */
    private function storeKitImage(
        UploadedFile $file
    ): string {
        $filename =
            uniqid().
            '.'.
            $file->getClientOriginalExtension();

        $directory = storage_path(
            'app/public/races/kits'
        );

        if (! is_dir($directory)) {
            mkdir(
                $directory,
                0755,
                true
            );
        }

        $file->move(
            $directory,
            $filename
        );

        return 'races/kits/'.$filename;
    }

    /**
     * Delete a kit gallery image file.
     */
    private function deleteKitImageFile(
        RaceKitImage $image
    ): void {
        if (! $image->image) {
            return;
        }

        Storage::disk('public')->delete(
            $image->image
        );

        $imagePath = storage_path(
            'app/public/'.$image->image
        );

        if (is_file($imagePath)) {
            unlink($imagePath);
        }
    }

    /**
     * Sincroniza el kit de recuperación: actualiza los existentes, crea
     * los nuevos y elimina los que se quitaron (con su foto).
     */
    private function syncRecoveryItems(
        Race $race,
        $request
    ): void {
        $items = $request->input('recovery_items', []);

        if (! is_array($items)) {
            $items = [];
        }

        $existing = $race->recoveryItems()->get()->keyBy('id');
        $keep = [];

        foreach (array_values($items) as $order => $item) {
            $id = isset($item['id']) && $item['id'] !== '' ? (int) $item['id'] : null;

            /** @var RaceRecoveryItem $recoveryItem */
            $recoveryItem = $id && $existing->has($id)
                ? $existing->get($id)
                : new RaceRecoveryItem(['race_id' => $race->id]);

            $recoveryItem->fill([
                'name' => trim((string) ($item['name'] ?? '')),
                'description' => trim((string) ($item['description'] ?? '')) ?: null,
                'icon' => ($item['icon'] ?? '') ?: null,
                'show_on_home' => filter_var($item['show_on_home'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'sort_order' => $order,
            ]);

            $recoveryItem->image = $this->resolveItemImage(
                $recoveryItem->image,
                $request->file("recovery_items.{$order}.image_file"),
                filter_var($item['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN),
                "races/{$race->id}/recovery",
            );

            $recoveryItem->save();
            $keep[] = $recoveryItem->id;
        }

        foreach ($existing->except($keep) as $recoveryItem) {
            $this->deleteStoredFile($recoveryItem->image);
            $recoveryItem->delete();
        }
    }

    /**
     * Prepara los datos de una inclusión: ícono opcional, destacado en
     * la página principal y la foto (subir, reemplazar o quitar).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function inclusionAttributes(
        array $data,
        ?RaceInclusion $existing,
        int $raceId
    ): array {
        $file = $data['image_file'] ?? null;
        $remove = filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN);

        unset($data['id'], $data['image_file'], $data['remove_image'], $data['image']);

        $data['icon'] = ($data['icon'] ?? '') ?: null;
        $data['show_on_home'] = filter_var($data['show_on_home'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['image'] = $this->resolveItemImage(
            $existing?->image,
            $file,
            $remove,
            "races/{$raceId}/inclusions",
        );

        return $data;
    }

    /**
     * Devuelve la ruta final de la foto de un elemento: la nueva si se
     * subió, null si se quitó, o la actual si no hubo cambios.
     */
    private function resolveItemImage(
        ?string $current,
        mixed $file,
        bool $remove,
        string $directory
    ): ?string {
        $hasFile = $file instanceof UploadedFile && $file->isValid();

        if (! $hasFile && ! $remove) {
            return $current;
        }

        $this->deleteStoredFile($current);

        return $hasFile ? PublicUpload::store($file, $directory) : null;
    }

    private function deleteStoredFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
