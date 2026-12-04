<?php

namespace Tests\Feature;

use App\Models\Route;
use App\Models\User;
use App\Support\GpxTrack;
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
                        ['km' => '1', 'type' => 'kilometro', 'title' => '1K', 'description' => ''],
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

    public function test_guarda_el_camino_dibujado(): void
    {
        $path = implode(' ', array_fill(0, 1400, '12.34,100'));

        $this->actingAs($this->adminUser())
            ->post('/admin/routes', [
                'title' => 'Ruta',
                'distances' => [
                    ['label' => '5 km', 'path' => $path],
                    ['label' => '10 km', 'path' => ''],
                ],
            ])
            ->assertSessionHasNoErrors();

        $distances = Route::firstOrFail()->distances;

        $this->assertSame($path, $distances[0]['path']);
        $this->assertNull($distances[1]['path']);
    }

    public function test_rechaza_un_camino_invalido(): void
    {
        $user = $this->adminUser();

        foreach (['10,20', '10,20 150,3', '10,20 M0,0', "10,20 30,40\n"] as $index => $path) {
            $this->actingAs($user)
                ->post('/admin/routes', [
                    'title' => "Ruta {$index}",
                    'distances' => [['label' => '5 km', 'path' => $path]],
                ]);
        }

        // El salto de línea final se recorta antes de validar.
        $this->assertSame(['Ruta 3'], Route::pluck('title')->all());
    }

    private function gpx(string $point = 'trkpt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('ruta.gpx', <<<XML
            <?xml version="1.0"?>
            <gpx version="1.1" creator="Reloj de alguien" xmlns="http://www.topografix.com/GPX/1/1">
              <trk><trkseg>
                <{$point} lat="24.02" lon="-104.67"><ele>1890.5</ele><time>2026-11-01T06:30:00Z</time>
                  <extensions><hr>150</hr></extensions></{$point}>
                <{$point} lat="24.03" lon="-104.67"/>
              </trkseg></trk>
            </gpx>
            XML);
    }

    public function test_guarda_y_descarga_el_gpx_sin_datos_personales(): void
    {
        Storage::fake('public');
        $user = $this->adminUser();

        $this->actingAs($user)
            ->post('/admin/routes', [
                'title' => 'Ruta & río',
                'is_active' => true,
                'distances' => [['label' => '1 km'], ['label' => '5 km', 'gpx_file' => $this->gpx()]],
            ])
            ->assertSessionHasNoErrors();

        $route = Route::firstOrFail();
        $gpx = $route->distances[1]['gpx'];

        $this->assertEqualsWithDelta(1.11, $route->distances[1]['gpx_km'], 0.01);

        parse_str((string) parse_url($route->distances[1]['directions_url'], PHP_URL_QUERY), $query);

        $this->assertSame('24.020000,-104.670000', $query['origin']);
        $this->assertSame('24.030000,-104.670000', $query['destination']);
        // Recta: no hacen falta paradas intermedias.
        $this->assertArrayNotHasKey('waypoints', $query);

        $content = $this->get("/rutas/{$route->id}/gpx/1")
            ->assertOk()
            ->assertDownload('ruta-rio-5-km.gpx')
            ->assertHeader('Content-Type', 'application/gpx+xml')
            ->streamedContent();

        $this->assertStringContainsString('lat="24.020000" lon="-104.670000"><ele>1890.5</ele>', $content);
        $this->assertStringNotContainsString('time', $content);
        $this->assertStringNotContainsString('150', $content);
        $this->assertNotFalse(simplexml_load_string($content));

        $this->get("/rutas/{$route->id}/gpx/0")->assertNotFound();
        $this->get("/rutas/{$route->id}/gpx/9")->assertNotFound();

        // Se conserva al guardar sin cambios…
        $this->actingAs($user)->put("/admin/routes/{$route->id}", [
            'title' => 'Ruta & río',
            'is_active' => true,
            'distances' => [['label' => '5 km', 'gpx' => $gpx]],
        ])->assertSessionHasNoErrors();

        $this->assertSame($gpx, $route->refresh()->distances[0]['gpx']);
        Storage::disk('public')->assertExists($gpx);

        // …y se borra al quitarlo.
        $this->actingAs($user)->put("/admin/routes/{$route->id}", [
            'title' => 'Ruta & río',
            'distances' => [['label' => '5 km', 'gpx' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertNull($route->refresh()->distances[0]['gpx']);
        $this->assertNull($route->distances[0]['directions_url']);
        Storage::disk('public')->assertMissing($gpx);
    }

    public function test_descarga_el_gpx_con_el_nombre_elegido(): void
    {
        Storage::fake('public');
        $user = $this->adminUser();

        $this->actingAs($user)
            ->post('/admin/routes', [
                'title' => 'Ruta',
                'is_active' => true,
                'distances' => [[
                    'label' => '5 km',
                    'gpx_file' => $this->gpx(),
                    'gpx_name' => ' Sonríe Corriendo: 5K.gpx ',
                ]],
            ])
            ->assertSessionHasNoErrors();

        $route = Route::firstOrFail();

        $this->assertSame('Sonríe Corriendo 5K', $route->distances[0]['gpx_name']);

        $disposition = $this->get("/rutas/{$route->id}/gpx/0")
            ->assertOk()
            ->assertDownload('Sonrie Corriendo 5K.gpx')
            ->headers->get('Content-Disposition');

        // Con acento para los navegadores que lo admiten.
        $this->assertStringContainsString("filename*=utf-8''Sonr%C3%ADe%20Corriendo%205K.gpx", $disposition);

        // Se puede cambiar sin volver a subir el archivo.
        $this->actingAs($user)
            ->put("/admin/routes/{$route->id}", [
                'title' => 'Ruta',
                'is_active' => true,
                'distances' => [['label' => '5 km', 'gpx' => $route->distances[0]['gpx'], 'gpx_name' => 'Ruta final']],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Ruta final', $route->refresh()->distances[0]['gpx_name']);
    }

    public function test_el_enlace_a_maps_pasa_por_las_vueltas_del_recorrido(): void
    {
        // Cuadra: sale al norte, vuelta a la derecha, al sur y de regreso.
        $corners = [[24.020, -104.670], [24.025, -104.670], [24.025, -104.665], [24.020, -104.665], [24.020, -104.670]];
        $points = '';

        for ($c = 0; $c < 4; $c++) {
            for ($step = 0; $step < 10; $step++) {
                $lat = $corners[$c][0] + ($corners[$c + 1][0] - $corners[$c][0]) * $step / 10;
                $lon = $corners[$c][1] + ($corners[$c + 1][1] - $corners[$c][1]) * $step / 10;
                $points .= sprintf('<trkpt lat="%.6F" lon="%.6F"/>', $lat, $lon);
            }
        }

        $points .= '<trkpt lat="24.020000" lon="-104.670000"/>';

        $track = GpxTrack::parse("<gpx><trk><trkseg>{$points}</trkseg></trk></gpx>");

        parse_str((string) parse_url($track->directionsUrl(), PHP_URL_QUERY), $query);

        $this->assertSame(
            ['24.025000,-104.670000', '24.025000,-104.665000', '24.020000,-104.665000'],
            explode('|', $query['waypoints']),
        );
    }

    public function test_rechaza_gpx_invalido_y_archivos_ajenos(): void
    {
        Storage::fake('public');
        $user = $this->adminUser();

        foreach ([
            UploadedFile::fake()->createWithContent('ruta.gpx', 'no es xml'),
            UploadedFile::fake()->createWithContent('ruta.txt', 'texto'),
            $this->gpx('otro'),
            UploadedFile::fake()->createWithContent('ruta.gpx', '<!DOCTYPE gpx [<!ENTITY a "b">]><gpx><trk><trkseg><trkpt lat="1" lon="1"/><trkpt lat="2" lon="2"/></trkseg></trk></gpx>'),
        ] as $file) {
            $this->actingAs($user)
                ->post('/admin/routes', ['title' => 'Ruta', 'distances' => [['label' => '5 km', 'gpx_file' => $file]]])
                ->assertSessionHasErrors('distances.0.gpx_file');
        }

        $this->assertSame(0, Route::count());

        $this->actingAs($user)->post('/admin/routes', [
            'title' => 'Ruta',
            'distances' => [['label' => '5 km', 'gpx' => 'races/privado.gpx']],
        ]);

        $this->assertNull(Route::firstOrFail()->distances[0]['gpx']);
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
