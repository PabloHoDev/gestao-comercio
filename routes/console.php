<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tarefas agendadas. No servidor, uma cron do cPanel roda "php artisan schedule:run" a cada minuto (etapa G6);
| a auditoria registra a origem "cron".
*/

// Conferência dos registros, toda madrugada (horário de Brasília). Erro vai para o log, sem dado de cliente.
Schedule::command('loja:conferir')->dailyAt('03:30')->timezone('America/Sao_Paulo')->withoutOverlapping();
