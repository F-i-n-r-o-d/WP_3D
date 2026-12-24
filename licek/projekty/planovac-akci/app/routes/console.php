<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Vyhodnocení akcí: po uzávěrce potvrdit nebo zrušit, po skončení vyúčtovat kauce.
Artisan::command('events:resolve', function (\App\Services\EventResolver $resolver) {
    $this->info('Vyhodnoceno akcí: '.$resolver->run());
})->purpose('Vyhodnotí akce po uzávěrce a po skončení');

\Illuminate\Support\Facades\Schedule::command('events:resolve')->everyMinute();
