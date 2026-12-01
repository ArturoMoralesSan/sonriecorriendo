<?php

namespace Tests\Feature;

use App\Models\Route as RouteModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Cada acción de los recursos del admin exige solo SU permiso
 * (antes se exigían todos a la vez por usar ->middleware([...]) con llaves).
 */
class AdminResourcePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions): User
    {
        foreach (['routes.view', 'routes.create', 'routes.edit', 'routes.delete'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create(['username' => 'u'.uniqid()]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_solo_ver_puede_listar_pero_no_crear(): void
    {
        $user = $this->userWith(['routes.view']);

        $this->actingAs($user)->get('/admin/routes')->assertOk();
        $this->actingAs($user)->post('/admin/routes', ['title' => 'X'])->assertForbidden();
    }

    public function test_crear_no_requiere_eliminar(): void
    {
        $user = $this->userWith(['routes.create']);

        $this->actingAs($user)
            ->post('/admin/routes', ['title' => 'Ruta nueva'])
            ->assertRedirect('/admin/routes');

        $this->assertSame(1, RouteModel::count());
    }

    public function test_ninguna_ruta_del_admin_exige_mas_de_un_permiso(): void
    {
        $offenders = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'admin/'))
            ->filter(fn ($route) => collect($route->gatherMiddleware())
                ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:'))
                ->count() > 1)
            ->map(fn ($route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $offenders);
    }
}
