<?php

namespace Tests\Feature;

use App\Models\Race;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Inclusiones con ícono/foto + kit de recuperación, y su promocional
 * en la página principal.
 */
class RaceKitShowcaseTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Permission::findOrCreate('races.edit', 'web');

        $user = User::factory()->create(['username' => 'admin-kit']);
        $user->givePermissionTo('races.edit');

        return $user;
    }

    private function race(string $status = 'registration_open'): Race
    {
        return Race::create([
            'name' => 'Carrera Kit',
            'slug' => 'carrera-kit',
            'event_date' => now()->addMonth()->toDateString(),
            'status' => $status,
        ]);
    }

    private function distance(string $name, array $inclusions): array
    {
        return [
            'name' => $name,
            'distance' => (int) $name,
            'unit' => 'km',
            'is_active' => true,
            'prices' => [['name' => 'General', 'price' => 300]],
            'inclusions' => $inclusions,
            'categories' => [['name' => 'Libre', 'gender' => 'mixed']],
        ];
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Carrera Kit',
            'slug' => 'carrera-kit',
            'event_date' => now()->addMonth()->toDateString(),
            'country' => 'México',
            'status' => 'registration_open',
            'distances' => [
                $this->distance('5K', [
                    ['name' => 'Playera oficial', 'type' => 'kit', 'icon' => 'Shirt', 'show_on_home' => '1'],
                    ['name' => 'Número', 'type' => 'kit', 'show_on_home' => '0'],
                ]),
                $this->distance('10K', [
                    ['name' => 'Playera oficial', 'type' => 'kit', 'icon' => 'Shirt', 'show_on_home' => '1'],
                    [
                        'name' => 'Chaleco de hidratación',
                        'description' => 'Hidrátate cuando tú lo necesites.',
                        'type' => 'kit',
                        'image_file' => UploadedFile::fake()->image('chaleco.jpg'),
                        'show_on_home' => '1',
                    ],
                ]),
            ],
            'recovery_items' => [
                ['name' => 'Agua', 'icon' => 'GlassWater', 'show_on_home' => '1'],
                ['name' => 'Plátano', 'icon' => 'Banana', 'show_on_home' => '1'],
                ['name' => 'Barrita', 'show_on_home' => '0'],
            ],
        ], $extra);
    }

    public function test_guarda_inclusiones_con_icono_foto_y_kit_de_recuperacion(): void
    {
        Storage::fake('public');
        $race = $this->race();

        $this->actingAs($this->adminUser())
            ->put("/admin/races/{$race->id}", $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $race->load('distances.inclusions', 'recoveryItems');

        $playera = $race->distances[0]->inclusions->firstWhere('name', 'Playera oficial');
        $this->assertSame('Shirt', $playera->icon);
        $this->assertTrue($playera->show_on_home);

        $chaleco = $race->distances[1]->inclusions->firstWhere('name', 'Chaleco de hidratación');
        $this->assertNull($chaleco->icon);
        Storage::disk('public')->assertExists($chaleco->image);

        $this->assertSame(['Agua', 'Plátano', 'Barrita'], $race->recoveryItems->pluck('name')->all());
        // Imagen e ícono son opcionales.
        $this->assertNull($race->recoveryItems[2]->icon);
        $this->assertNull($race->recoveryItems[2]->image);
    }

    public function test_pagina_principal_muestra_solo_lo_destacado_de_la_carrera_activa(): void
    {
        Storage::fake('public');
        $race = $this->race();

        $this->actingAs($this->adminUser())->put("/admin/races/{$race->id}", $this->payload());

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Welcome')
                ->where('featuredKit.race.slug', 'carrera-kit')
                // Playera (5K y 10K) + chaleco (10K); "Número" no está destacado.
                ->has('featuredKit.inclusions', 3)
                ->has('featuredKit.recovery', 2)
                ->where('featuredKit.recovery.0.name', 'Agua'));
    }

    public function test_sin_destacados_no_hay_promocional(): void
    {
        $this->race();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('featuredKit', null));
    }

    public function test_quitar_foto_y_elemento_borra_archivos(): void
    {
        Storage::fake('public');
        $race = $this->race();
        $user = $this->adminUser();

        $this->actingAs($user)->put("/admin/races/{$race->id}", $this->payload([
            'recovery_items' => [
                ['name' => 'Agua', 'image_file' => UploadedFile::fake()->image('agua.jpg')],
                ['name' => 'Manzana', 'image_file' => UploadedFile::fake()->image('manzana.jpg')],
            ],
        ]));

        [$agua, $manzana] = $race->recoveryItems()->get()->all();

        $this->actingAs($user)
            ->put("/admin/races/{$race->id}", $this->payload([
                'recovery_items' => [
                    ['id' => $agua->id, 'name' => 'Agua', 'remove_image' => '1', 'icon' => 'GlassWater'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $items = $race->recoveryItems()->get();

        $this->assertCount(1, $items);
        $this->assertNull($items[0]->image);
        $this->assertSame('GlassWater', $items[0]->icon);
        Storage::disk('public')->assertMissing($agua->image);
        Storage::disk('public')->assertMissing($manzana->image);
    }

    public function test_rechaza_icono_que_no_existe(): void
    {
        $race = $this->race();

        $this->actingAs($this->adminUser())
            ->put("/admin/races/{$race->id}", $this->payload([
                'recovery_items' => [['name' => 'Agua', 'icon' => '<script>']],
            ]))
            ->assertSessionHasErrors('recovery_items.0.icon');
    }
}
