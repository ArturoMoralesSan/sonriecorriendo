<?php

use App\Http\Controllers\Admin\AboutPageController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\ClubController;
use App\Http\Controllers\Admin\CollaboratorController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RaceChecklistController;
use App\Http\Controllers\Admin\RaceController;
use App\Http\Controllers\Admin\RaceDiscountController;
use App\Http\Controllers\Admin\RaceExpenseController;
use App\Http\Controllers\Admin\RaceGalleryController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RouteController;
use App\Http\Controllers\Admin\SaleController as AdminSaleController;
use App\Http\Controllers\Admin\SponsorController;
use App\Http\Controllers\Admin\SponsorPaymentController;
use App\Http\Controllers\Admin\SponsorRaceController;
use App\Http\Controllers\Admin\TrafficController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\Customer\OrderController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MercadoPagoController;
use App\Http\Controllers\RaceCalendarController;
use App\Http\Controllers\RaceDiscountCheckController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TrafficTrackingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Público
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])
    ->name('home');

/*
|--------------------------------------------------------------------------
| SEO: sitemap y robots (se generan con lo que hay en la base de datos)
|--------------------------------------------------------------------------
*/

Route::get('/sitemap.xml', SitemapController::class)
    ->name('sitemap');

Route::get('/robots.txt', fn () => response(
    "User-agent: *\nDisallow: /admin\nDisallow: /carrito\nDisallow: /pedidos\nDisallow: /settings\n\nSitemap: ".route('sitemap')."\n",
    200,
    ['Content-Type' => 'text/plain; charset=UTF-8'],
))->name('robots');

/*
|--------------------------------------------------------------------------
| Contador de tráfico (lo envía el navegador desde las páginas públicas)
|--------------------------------------------------------------------------
*/

Route::post('/visita', [TrafficTrackingController::class, 'store'])
    ->middleware('throttle:120,1')
    ->name('traffic.track');

Route::post('/visita/duracion', [TrafficTrackingController::class, 'duration'])
    ->middleware('throttle:120,1')
    ->name('traffic.duration');

/*
|--------------------------------------------------------------------------
| Carreras
|--------------------------------------------------------------------------
*/

Route::get('/carreras', [HomeController::class, 'races'])
    ->name('races.index');

Route::get('/carreras/{slug}', [HomeController::class, 'race'])
    ->name('races.show');

Route::get('/carreras/{slug}/calendario.ics', RaceCalendarController::class)
    ->name('races.calendar');

Route::post('/carreras/{slug}/descuento', RaceDiscountCheckController::class)
    ->middleware('throttle:10,1')
    ->name('races.discount.check');

Route::get('/descuentos', [RaceDiscountCheckController::class, 'page'])
    ->name('discounts.page');

Route::post('/descuentos', [RaceDiscountCheckController::class, 'search'])
    ->middleware('throttle:10,1')
    ->name('discounts.search');

/*
|--------------------------------------------------------------------------
| Galería
|--------------------------------------------------------------------------
*/

Route::get('/galeria', [HomeController::class, 'galleries'])
    ->name('gallery.index');

Route::get('/galeria/{slug}', [HomeController::class, 'gallery'])
    ->name('gallery.show');

/*
|--------------------------------------------------------------------------
| Tienda
|--------------------------------------------------------------------------
*/

Route::get('/tienda', [HomeController::class, 'shop'])
    ->name('shop.index');

Route::get('/productos/{slug}', [HomeController::class, 'product'])
    ->name('products.show');

/*
|--------------------------------------------------------------------------
| Clubes
|--------------------------------------------------------------------------
*/

Route::get('/clubes', [HomeController::class, 'clubs'])
    ->name('clubs.index');

Route::get('/clubes/{slug}', [HomeController::class, 'club'])
    ->name('clubs.show');

Route::get('/acerca', [HomeController::class, 'about'])
    ->name('about');

Route::get('/rutas', [HomeController::class, 'routes'])
    ->name('routes.index');

Route::get('/rutas/{route}', [HomeController::class, 'route'])
    ->name('routes.show');

Route::get('/rutas/{route}/gpx/{distance}', [HomeController::class, 'routeGpx'])
    ->whereNumber('distance')
    ->name('routes.gpx');

/*
|--------------------------------------------------------------------------
| Carrito
|--------------------------------------------------------------------------
*/

Route::get('/carrito', [CartController::class, 'index'])
    ->name('cart.index');

Route::post('/carrito/agregar', [CartController::class, 'add'])
    ->name('cart.add');

Route::patch('/carrito/actualizar', [CartController::class, 'update'])
    ->name('cart.update');

Route::delete('/carrito/eliminar', [CartController::class, 'remove'])
    ->name('cart.remove');

Route::delete('/carrito/vaciar', [CartController::class, 'clear'])
    ->name('cart.clear');

/*
|--------------------------------------------------------------------------
| Pedidos / Ventas de tienda
|--------------------------------------------------------------------------
*/

Route::post('/carrito/finalizar', [SaleController::class, 'checkout'])
    ->name('sales.checkout');

Route::get('/ventas/{sale}', [SaleController::class, 'show'])
    ->name('sales.show');

Route::post(
    '/mercadopago/webhook',
    [MercadoPagoController::class, 'webhook']
)->name('mercadopago.webhook');

Route::get('/pedidos', [OrderController::class, 'index'])
    ->middleware([
        'auth',
        'permission:orders.view',
    ])
    ->name('customer.orders.index');

Route::get('/pedidos/{sale}', [OrderController::class, 'show'])
    ->middleware([
        'auth',
        'permission:orders.view',
    ])
    ->name('customer.orders.show');
/*
|--------------------------------------------------------------------------
| Admin
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('dashboard', [DashboardController::class, 'index'])
            ->name('dashboard')
            ->middleware('permission:dashboard.view');

        /*
        |--------------------------------------------------------------------------
        | Tráfico del sitio
        |--------------------------------------------------------------------------
        */

        Route::get('traffic', [TrafficController::class, 'index'])
            ->name('traffic.index')
            ->middleware('permission:traffic.view');

        /*
        |--------------------------------------------------------------------------
        | Usuarios
        |--------------------------------------------------------------------------
        */

        Route::resource('users', UserController::class)
            ->middlewareFor('index', 'permission:users.view')
            ->middlewareFor('show', 'permission:users.view')
            ->middlewareFor('create', 'permission:users.create')
            ->middlewareFor('store', 'permission:users.create')
            ->middlewareFor('edit', 'permission:users.edit')
            ->middlewareFor('update', 'permission:users.edit')
            ->middlewareFor('destroy', 'permission:users.delete');

        /*
        |--------------------------------------------------------------------------
        | Roles
        |--------------------------------------------------------------------------
        */

        Route::resource('roles', RoleController::class)
            ->middlewareFor('index', 'permission:roles.view')
            ->middlewareFor('show', 'permission:roles.view')
            ->middlewareFor('create', 'permission:roles.create')
            ->middlewareFor('store', 'permission:roles.create')
            ->middlewareFor('edit', 'permission:roles.edit')
            ->middlewareFor('update', 'permission:roles.edit')
            ->middlewareFor('destroy', 'permission:roles.delete');

        /*
        |--------------------------------------------------------------------------
        | Permisos
        |--------------------------------------------------------------------------
        */

        Route::resource('permissions', PermissionController::class)
            ->middlewareFor('index', 'permission:permissions.view')
            ->middlewareFor('show', 'permission:permissions.view')
            ->middlewareFor('create', 'permission:permissions.create')
            ->middlewareFor('store', 'permission:permissions.create')
            ->middlewareFor('edit', 'permission:permissions.edit')
            ->middlewareFor('update', 'permission:permissions.edit')
            ->middlewareFor('destroy', 'permission:permissions.delete');

        /*
        |--------------------------------------------------------------------------
        | Métodos de pago
        |--------------------------------------------------------------------------
        */

        Route::resource('payment-methods', PaymentMethodController::class)
            ->except(['show'])
            ->middlewareFor('index', 'permission:payment-methods.view')
            ->middlewareFor('create', 'permission:payment-methods.create')
            ->middlewareFor('store', 'permission:payment-methods.create')
            ->middlewareFor('edit', 'permission:payment-methods.edit')
            ->middlewareFor('update', 'permission:payment-methods.edit')
            ->middlewareFor('destroy', 'permission:payment-methods.delete');

        /*
        |--------------------------------------------------------------------------
        | Carreras
        |--------------------------------------------------------------------------
        */

        Route::resource('races', RaceController::class)
            ->middlewareFor('index', 'permission:races.view')
            ->middlewareFor('create', 'permission:races.create')
            ->middlewareFor('store', 'permission:races.create')
            ->middlewareFor('show', 'permission:races.view')
            ->middlewareFor('edit', 'permission:races.edit')
            ->middlewareFor('update', 'permission:races.edit')
            ->middlewareFor('destroy', 'permission:races.delete');

        /*
        |--------------------------------------------------------------------------
        | Sponsors
        |--------------------------------------------------------------------------
        */

        Route::resource('sponsors', SponsorController::class)
            ->middlewareFor('index', 'permission:sponsors.view')
            ->middlewareFor('create', 'permission:sponsors.create')
            ->middlewareFor('store', 'permission:sponsors.create')
            ->middlewareFor('show', 'permission:sponsors.view')
            ->middlewareFor('edit', 'permission:sponsors.edit')
            ->middlewareFor('update', 'permission:sponsors.edit')
            ->middlewareFor('destroy', 'permission:sponsors.delete');

        /*
        |--------------------------------------------------------------------------
        | Sponsor - Carreras
        |--------------------------------------------------------------------------
        */

        Route::get(
            'sponsors/{sponsor}/races/create',
            [SponsorRaceController::class, 'create']
        )
            ->name('sponsors.races.create')
            ->middleware('permission:sponsors.edit');

        Route::post(
            'sponsors/{sponsor}/races',
            [SponsorRaceController::class, 'store']
        )
            ->name('sponsors.races.store')
            ->middleware('permission:sponsors.edit');

        Route::get(
            'sponsors/{sponsor}/races/{raceSponsor}',
            [SponsorRaceController::class, 'show']
        )
            ->name('sponsors.races.show')
            ->middleware('permission:sponsors.view');

        Route::delete(
            'sponsors/{sponsor}/races/{raceSponsor}',
            [SponsorRaceController::class, 'destroy']
        )
            ->name('sponsors.races.destroy')
            ->middleware('permission:sponsors.edit');

        /*
        |--------------------------------------------------------------------------
        | Sponsor - Pagos
        |--------------------------------------------------------------------------
        */

        Route::post(
            'race-sponsors/{raceSponsor}/payments',
            [SponsorPaymentController::class, 'store']
        )
            ->name('race-sponsors.payments.store')
            ->middleware('permission:sponsors.edit');

        Route::delete(
            'race-sponsors/{raceSponsor}/payments/{payment}',
            [SponsorPaymentController::class, 'destroy']
        )
            ->name('race-sponsors.payments.destroy')
            ->middleware('permission:sponsors.edit');

        /*
        |--------------------------------------------------------------------------
        | Colaboradores
        |--------------------------------------------------------------------------
        */

        Route::resource('collaborators', CollaboratorController::class)
            ->except(['show'])
            ->middlewareFor('index', 'permission:collaborators.view')
            ->middlewareFor('create', 'permission:collaborators.create')
            ->middlewareFor('store', 'permission:collaborators.create')
            ->middlewareFor('edit', 'permission:collaborators.edit')
            ->middlewareFor('update', 'permission:collaborators.edit')
            ->middlewareFor('destroy', 'permission:collaborators.delete');

        /*
        |--------------------------------------------------------------------------
        | Checklist de carreras
        |--------------------------------------------------------------------------
        */

        Route::resource(
            'races.checklist',
            RaceChecklistController::class
        )
            ->only([
                'index',
                'store',
                'update',
                'destroy',
            ])
            ->parameters([
                'checklist' => 'checklistItem',
            ])
            ->middlewareFor('index', 'permission:races.view')
            ->middlewareFor('store', 'permission:races.edit')
            ->middlewareFor('update', 'permission:races.edit')
            ->middlewareFor('destroy', 'permission:races.edit');

        /*
        |--------------------------------------------------------------------------
        | Checklist - Cambiar estado
        |--------------------------------------------------------------------------
        */

        Route::patch(
            'races/{race}/checklist/{checklistItem}/status',
            [RaceChecklistController::class, 'updateStatus']
        )
            ->name('races.checklist.status')
            ->middleware('permission:races.edit');

        /*
        |--------------------------------------------------------------------------
        | Checklist - Aplicar plantilla
        |--------------------------------------------------------------------------
        */

        Route::post(
            'races/{race}/checklist/apply-template',
            [RaceChecklistController::class, 'applyTemplate']
        )
            ->name('races.checklist.apply-template')
            ->middleware('permission:races.edit');

        /*
        |--------------------------------------------------------------------------
        | Egresos de carreras
        |--------------------------------------------------------------------------
        */

        Route::resource(
            'races.expenses',
            RaceExpenseController::class
        )
            ->only([
                'index',
                'store',
                'update',
                'destroy',
            ])
            ->parameters([
                'expenses' => 'expense',
            ])
            ->middlewareFor('index', 'permission:races.view')
            ->middlewareFor('store', 'permission:races.edit')
            ->middlewareFor('update', 'permission:races.edit')
            ->middlewareFor('destroy', 'permission:races.edit');

        /*
        |--------------------------------------------------------------------------
        | Descuentos por participación pasada (folio + nombre)
        |--------------------------------------------------------------------------
        */

        Route::get(
            'races/{race}/discounts',
            [RaceDiscountController::class, 'index']
        )
            ->name('races.discounts.index')
            ->middleware('permission:races.view');

        Route::put(
            'races/{race}/discounts/url',
            [RaceDiscountController::class, 'updateUrl']
        )
            ->name('races.discounts.url')
            ->middleware('permission:races.edit');

        Route::post(
            'races/{race}/discounts/import',
            [RaceDiscountController::class, 'import']
        )
            ->name('races.discounts.import')
            ->middleware('permission:races.edit');

        Route::delete(
            'races/{race}/discounts',
            [RaceDiscountController::class, 'destroy']
        )
            ->name('races.discounts.destroy')
            ->middleware('permission:races.edit');

        /*
        |--------------------------------------------------------------------------
        | Galería de carreras
        |--------------------------------------------------------------------------
        */

        Route::resource(
            'races.gallery',
            RaceGalleryController::class
        )
            ->only([
                'index',
                'store',
                'update',
                'destroy',
            ])
            ->parameters([
                'gallery' => 'gallery',
            ])
            ->middlewareFor('index', 'permission:races.view')
            ->middlewareFor('store', 'permission:races.edit')
            ->middlewareFor('update', 'permission:races.edit')
            ->middlewareFor('destroy', 'permission:races.edit');

        /*
        |--------------------------------------------------------------------------
        | Clubes
        |--------------------------------------------------------------------------
        */

        Route::resource('clubs', ClubController::class)
            ->middlewareFor('index', 'permission:clubs.view')
            ->middlewareFor('show', 'permission:clubs.view')
            ->middlewareFor('create', 'permission:clubs.create')
            ->middlewareFor('store', 'permission:clubs.create')
            ->middlewareFor('edit', 'permission:clubs.edit')
            ->middlewareFor('update', 'permission:clubs.edit')
            ->middlewareFor('destroy', 'permission:clubs.delete');

        /*
        |--------------------------------------------------------------------------
        | Productos
        |--------------------------------------------------------------------------
        */

        Route::resource('products', ProductController::class)
            ->middlewareFor('index', 'permission:products.view')
            ->middlewareFor('create', 'permission:products.create')
            ->middlewareFor('store', 'permission:products.create')
            ->middlewareFor('show', 'permission:products.view')
            ->middlewareFor('edit', 'permission:products.edit')
            ->middlewareFor('update', 'permission:products.edit')
            ->middlewareFor('destroy', 'permission:products.delete');

        /*
        |--------------------------------------------------------------------------
        | Ventas - Cliente por QR
        |--------------------------------------------------------------------------
        */

        Route::post(
            'sales/customer-by-qr',
            [AdminSaleController::class, 'customerByQr']
        )
            ->name('sales.customer-by-qr');

        /*
        |--------------------------------------------------------------------------
        | Ventas
        |--------------------------------------------------------------------------
        */

        Route::resource('sales', AdminSaleController::class)
            ->middlewareFor('index', 'permission:sales.view')
            ->middlewareFor('create', 'permission:sales.create')
            ->middlewareFor('store', 'permission:sales.create')
            ->middlewareFor('show', 'permission:sales.view')
            ->middlewareFor('edit', 'permission:sales.edit')
            ->middlewareFor('update', 'permission:sales.edit')
            ->middlewareFor('destroy', 'permission:sales.delete');

        /*
        |--------------------------------------------------------------------------
        | Página Acerca
        |--------------------------------------------------------------------------
        */

        Route::get('about', [AboutPageController::class, 'edit'])
            ->name('about.edit')
            ->middleware('permission:about.edit');

        Route::put('about', [AboutPageController::class, 'update'])
            ->name('about.update')
            ->middleware('permission:about.edit');

        Route::resource('banners', BannerController::class)
            ->middlewareFor('index', 'permission:banners.view')
            ->middlewareFor('create', 'permission:banners.create')
            ->middlewareFor('store', 'permission:banners.create')
            ->middlewareFor('show', 'permission:banners.view')
            ->middlewareFor('edit', 'permission:banners.edit')
            ->middlewareFor('update', 'permission:banners.edit')
            ->middlewareFor('destroy', 'permission:banners.delete');

        Route::resource('routes', RouteController::class)
            ->middlewareFor('index', 'permission:routes.view')
            ->middlewareFor('create', 'permission:routes.create')
            ->middlewareFor('store', 'permission:routes.create')
            ->middlewareFor('show', 'permission:routes.view')
            ->middlewareFor('edit', 'permission:routes.edit')
            ->middlewareFor('update', 'permission:routes.edit')
            ->middlewareFor('destroy', 'permission:routes.delete');

        Route::resource('branches', BranchController::class)
            ->except(['destroy'])
            ->middlewareFor('index', 'permission:branches.view')
            ->middlewareFor('create', 'permission:branches.create')
            ->middlewareFor('store', 'permission:branches.create')
            ->middlewareFor('show', 'permission:branches.view')
            ->middlewareFor('edit', 'permission:branches.edit')
            ->middlewareFor('update', 'permission:branches.edit');
    });

require __DIR__.'/settings.php';
