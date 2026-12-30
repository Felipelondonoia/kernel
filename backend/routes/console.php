<?php

use App\Models\Institution;
use App\Services\Finance\LedgerService;
use App\Services\Resources\LoanService;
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

// Aviso a quien tiene equipos prestados sin devolver después de la hora pactada.
Artisan::command('loans:overdue', function () {
    $n = 0;
    foreach (Institution::pluck('id') as $inst) {
        $n += app(LoanService::class)->remindOverdue($inst);
    }
    $this->info("Préstamos vencidos avisados: {$n}");
})->purpose('Avisa a quien no ha devuelto equipos prestados');

Schedule::command('loans:overdue')->weekdays()->at('17:30')->timezone('America/Bogota');
