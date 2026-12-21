<?php

use App\Models\Link;
use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Contador de tráfico propio: cada fila es una página vista en el sitio
 * público. No usa servicios externos ni guarda la IP del visitante.
 *
 * También registra el permiso y la entrada del menú sin tener que
 * volver a correr los seeders (que reinician los permisos de los roles).
 */
return new class extends Migration
{
    private const PERMISSION = 'traffic.view';

    public function up(): void
    {
        Schema::create('page_visits', function (Blueprint $table) {
            $table->id();

            // Identificadores anónimos generados en el navegador.
            $table->uuid('view_id')->unique();
            $table->uuid('visitor_id');
            $table->uuid('session_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Qué página vio.
            $table->string('path', 500);
            $table->string('section', 60);
            $table->boolean('is_entry')->default(false);
            $table->unsignedInteger('duration_seconds')->nullable();

            // Cómo llegó.
            $table->string('referrer_host')->nullable();
            $table->string('source', 60);
            $table->string('source_type', 20);
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable();

            // De dónde (aproximado, a partir de la zona horaria del navegador).
            $table->string('timezone', 60)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('language', 20)->nullable();

            // Con qué.
            $table->string('device', 20);
            $table->string('browser', 40);
            $table->string('os', 40);

            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['created_at', 'session_id']);
            $table->index(['created_at', 'visitor_id']);
        });

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('menus')) {
            return;
        }

        Permission::findOrCreate(self::PERMISSION, 'web');

        Role::query()
            ->where('name', 'admin')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo(self::PERMISSION);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $menu = Menu::firstOrCreate(
            ['name' => 'Tráfico'],
            ['icon' => 'ChartLine', 'order' => 1, 'route' => null, 'is_submenu' => true],
        );

        Link::updateOrCreate(
            ['menu_id' => $menu->id, 'name' => 'Visitas del sitio'],
            [
                'icon' => 'Activity',
                'order' => 1,
                'route' => 'admin.traffic.index',
                'permission_id' => Permission::findByName(self::PERMISSION, 'web')->id,
            ],
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('menus')) {
            $menu = Menu::where('name', 'Tráfico')->first();
            $menu?->links()->delete();
            $menu?->delete();
        }

        if (Schema::hasTable('permissions')) {
            Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        Schema::dropIfExists('page_visits');
    }
};
