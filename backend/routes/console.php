<?php

use App\Models\Institution;
use App\Services\Finance\LedgerService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Recargo por mora de las cuotas vencidas (si la institución lo configuró).
Artisan::command('finance:late-fees', function () {
    $n = 0;
    foreach (Institution::pluck('id') as $inst) {
        $n += app(LedgerService::class)->applyLateFees($inst);
    }
    $this->info("Cuotas con recargo actualizado: {$n}");
})->purpose('Calcula el recargo por mora de las cuotas vencidas');

Schedule::command('finance:late-fees')->dailyAt('01:15');
