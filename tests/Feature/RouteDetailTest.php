<?php

namespace Tests\Feature;

use App\Models\Race;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RouteDetailTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        foreach (['routes.view', 'routes.create', 'routes.edit', 'routes.delete'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create(['username' => 'admin-rutas']);
        $user->givePermissionTo(['routes.view', 'routes.create', 'routes.edit', 'routes.delete']);

        return $user;
    }

    private function detail(): array
    {
        return [
            'location' => 'Parque Metropolitano · Explanada B',
            'activation_time' => '06:40',
            'start_time' => '07:00',
            'maps_url' => 'https://maps.app.goo.gl/abc123',
            'map_embed_url' => 'https://www.google.com/maps/d/viewer?mid=1AbC_xyz&ll=21,-101',
            'distances' => [
                [
                    'label' => '10 km',
                    'points' => [
                        ['km' => '0', 'type' => 'salida', 'title' => 'Salida', 'description' => 'Acceso Amazonas'],
                        ['km' => '2.5', 'type' => 'hidratacion', 'title' => 'Hidratación', 'description' => '', 'x' => '41.256', 'y' => '62.5'],
                        ['km' => '5', 'type' => 'retorno', 'title' => 'Retorno 10 km', 'description' => 'Náutica', 'x' => '30', 'y' => ''],
                        ['km' => '10', 'type' => 'meta', 'title' => 'Meta', 'description' => null],
                    ],
                ],
                [
                    'label' => '5 km',
                    'points' => [
                        ['km' => '', 'type' => 'otro', 'title' => 'Foto oficial', 'description' => ''],
                    ],
                ],
            ],
        ];
    }

    public function test_crea_ruta_con_detalle_y_mapa(): void
    {
        Storage::fake('public');

        $this->actingAs($this->adminUser())
            ->post('/admin/routes', [
                'title' => 'Ruta Metropolitano',
                'is_active' => true,
                'map_image' => UploadedFile::fake()->image('mapa.jpg', 800, 600),
            ] + $this->detail())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/routes');

        $route = Route::firstOrFail();

        $this->assertSame('Parque Metropolitano · Explanada B', $route->location);
        $this->assertSame('https://www.google.com/maps/d/embed?mid=1AbC_xyz', $route->map_embed_url);
        $this->assertStringStartsWith('06:40', $route->activation_time);
        $this->assertCount(2, $route->distances);
        $this->assertSame(2.5, $route->distances[0]['points'][1]['km']);
        $this->assertNull($route->distances[0]['points'][1]['description']);
        $this->assertNull($route->distances[1]['points'][0]['km']);
        $this->assertSame(41.26, $route->distances[0]['points'][1]['x']);
        $this->assertSame(62.5, $route->distances[0]['points'][1]['y']);
        // Con una sola coordenada no se ubica en el mapa.
        $this->assertNull($route->distances[0]['points'][2]['x']);
        Storage::disk('public')->assertExists($route->map_image);
    }

    public function test_editar_quita_mapa_y_distancias(): void
    {
        Storage::fake('public');
        $user = $this->adminUser();

        $this->actingAs($user)->post('/admin/routes', [
            'title' => 'Ruta',
            'map_image' => UploadedFile::fake()->image('mapa.jpg'),
        ] + $this->detail());

        $route = Route::firstOrFail();
        $oldMap = $route->map_image;

        $this->actingAs($user)
            ->put("/admin/routes/{$route->id}", [
                'title' => 'Ruta',
                'remove_map_image' => true,
                'map_embed_url' => '',
            ])
            ->assertSessionHasNoErrors();

        $route->refresh();

        $this->assertNull($route->map_image);
        $this->assertNull($route->map_embed_url);
        $this->assertNull($route->distances);
        Storage::disk('public')->assertMissing($oldMap);
    }

    public function test_rechaza_mapa_que_no_es_de_google(): void
    {
        $this->actingAs($this->adminUser())
            ->post('/admin/routes', [
                'title' => 'Ruta',
                'map_embed_url' => '<iframe src="https://evil.example/maps/d/embed?mid=1"></iframe>',
            ])
            ->assertSessionHasErrors('map_embed_url');
    }

    public function test_valida_puntos_del_recorrido(): void
    {
        $this->actingAs($this->adminUser())
            ->post('/admin/routes', [
                'title' => 'Ruta',
                'distances' => [
                    ['label' => '', 'points' => [['km' => '-1', 'type' => 'volar', 'title' => '', 'x' => '150']]],
                ],
            ])
            ->assertSessionHasErrors([
                'distances.0.label',
                'distances.0.points.0.km',
                'distances.0.points.0.type',
                'distances.0.points.0.title',
                'distances.0.points.0.x',
            ]);

        $this->assertSame(0, Route::count());
    }

    public function test_pagina_publica_incluye_detalle(): void
    {
        $route = Route::create([
            'title' => 'Ruta pública',
            'is_active' => true,
            'location' => 'Explanada B',
            'distances' => [['label' => '5 km', 'points' => []]],
        ]);

        $this->get("/rutas/{$route->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('RouteShow')
                ->where('route.location', 'Explanada B')
                ->where('route.distances.0.label', '5 km'));
    }
}
