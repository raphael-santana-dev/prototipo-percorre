<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Jobs\ProcessarComunicadoJob;
use App\Modules\Teste\RDCrm\Services\RdCrmService;
use App\Jobs\AtualizarStatusConteudoJob;

Schedule::call(function () {
    $pendentes = Comunicado::where('status', 'pendente')
        ->where('data_agendamento', '<=', now())
        ->get();

    foreach ($pendentes as $comunicado) {
        ProcessarComunicadoJob::dispatch($comunicado);
    }
})->everyMinute();

Schedule::call(function () {
    RdCrmService::enviarNegociacoesPendentes();
})->everyMinute();

Schedule::call(function () {
    AtualizarStatusConteudoJob::dispatchSync();
})->name('atualizar-status-conteudo')->everyMinute()->withoutOverlapping();

Schedule::command('aprendizagem:processar-fechamentos')->dailyAt('00:05');
// Mantido apenas o comando mais completo para evitar notificações duplicadas na liberação de fases
// Schedule::command('fases:processar')->everyMinute()->withoutOverlapping();
Schedule::command('formularios:processar-fases-liberadas')->everyMinute()->withoutOverlapping();
Schedule::command('comunicacao:processar-esteiras')->everyMinute()->withoutOverlapping();
Schedule::command('automacoes:processar-gatilhos-temporais')->hourly()->withoutOverlapping();

Schedule::command('usuarios:revogar-acessos-expirados')->dailyAt('00:00')->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');