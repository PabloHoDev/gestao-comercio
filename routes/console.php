<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tarefas agendadas. No servidor, uma cron do cPanel roda "php artisan schedule:run" a cada minuto (etapa G6);
| a auditoria registra a origem "cron".
*/

// Conferência dos registros, toda madrugada (horário de Brasília). Erro vai para o log, sem dado de cliente.
Schedule::command('loja:conferir')->dailyAt('03:30')->timezone('America/Sao_Paulo')->withoutOverlapping();

// Demonstração (LOJA_DEMO=true): os dados voltam ao original toda madrugada, depois da conferência.
Schedule::command('demo:recriar', ['--force' => true])->dailyAt('04:00')->timezone('America/Sao_Paulo')
    ->when(fn () => (bool) config('loja.demo'))->withoutOverlapping();
