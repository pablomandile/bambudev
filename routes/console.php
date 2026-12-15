<?php

use App\Console\Commands\RecordDollarRates;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// El registro diario del dólar: cada hora, haya o no visitas en el Inicio. La
// última lectura de cada día queda como el valor de ese día. Necesita el cron de
// `schedule:run` en hPanel.
//
// call() y no command(): command() lanza otro PHP con proc_open, y en el hosting
// compartido el límite de procesos a veces lo rechaza ("The command ... failed"
// sin que la tarea llegue a arrancar). Así corre dentro del mismo proceso.
Schedule::call(fn (): bool => Artisan::call(RecordDollarRates::class) === Command::SUCCESS)
    ->name('dollar:record')
    ->hourly()
    ->withoutOverlapping();
