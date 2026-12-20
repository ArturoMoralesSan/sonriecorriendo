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
 * Colaboradores: empresas que participan en el evento sin ser
 * patrocinadores ni clientes (por ejemplo, fotografía).
 *
 * También registra los permisos y la entrada del menú sin tener que
 * volver a correr los seeders (que reinician los permisos de los roles).
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'collaborators.view',
        'collaborators.create',
        'collaborators.edit',
        'collaborators.delete',
    ];

    public function up(): void
    {
        Schema::create('collaborators', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('image');
            $table->string('website');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('menus')) {
            return;
        }

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::query()
            ->where('name', 'admin')
            ->where('guard_name', 'web')
            ->first()
            ?->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $menu = Menu::firstOrCreate(
            ['name' => 'Colaboradores'],
            ['icon' => 'BriefcaseBusiness', 'order' => 4, 'route' => null, 'is_submenu' => true],
        );

        Link::updateOrCreate(
            ['menu_id' => $menu->id, 'name' => 'Listado de colaboradores'],
            [
                'icon' => 'BriefcaseBusiness',
                'order' => 1,
                'route' => 'admin.collaborators.index',
                'permission_id' => Permission::findByName('collaborators.view', 'web')->id,
            ],
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('menus')) {
            $menu = Menu::where('name', 'Colaboradores')->first();
            $menu?->links()->delete();
            $menu?->delete();
        }

        if (Schema::hasTable('permissions')) {
            Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        Schema::dropIfExists('collaborators');
    }
};
