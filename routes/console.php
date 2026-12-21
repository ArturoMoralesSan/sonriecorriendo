<?php

use App\Models\Race;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Estado automático de carreras
|--------------------------------------------------------------------------
|
| Abre y cierra inscripciones, activa preventas y finaliza carreras
| según sus fechas. Requiere el cron de Laravel en el servidor:
| * * * * * php /ruta/al/proyecto/artisan schedule:run
|
*/

Artisan::command('races:sync-status', function () {
    $changed = Race::syncAutomaticStatuses();

    $this->info("Carreras actualizadas: {$changed}");
})->purpose('Actualiza el estado de las carreras según sus fechas');

Schedule::command('races:sync-status')
    ->everyMinute()
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Limpieza del contador de tráfico
|--------------------------------------------------------------------------
|
| Borra las visitas con más de 18 meses (PageVisit::RETENTION_MONTHS).
|
*/

Schedule::command('model:prune', ['--model' => [\App\Models\PageVisit::class]])
    ->daily();
