<?php

namespace App\Modules\Comunicacao\Jobs;

use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\CanalDisparoService;
use App\Modules\Teste\Suri\Services\SuriApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;

class ProcessarComunicadoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
    public int $tries = 3;
    public int $backoff = 60;

    protected Comunicado $comunicado;

    public function __construct(Comunicado $comunicado)
    {
        $this->comunicado = $comunicado;
    }

    public function handle(): void
    {
        $this->comunicado->update(['status' => 'enviando']);

        $template = $this->comunicado->template_id
            ? EmailTemplate::find($this->comunicado->template_id)
            : null;

        $isFirstEmail  = true;
        $cc            = is_array($this->comunicado->cc) ? array_filter($this->comunicado->cc) : [];
        $bcc           = is_array($this->comunicado->bcc) ? array_filter($this->comunicado->bcc) : [];
        $suriService   = null;
        $totalEnviados = 0;
        $totalErros    = 0;

        ComunicacaoLog::with([
                'inscricao.curso:id,nome',
                'inscricao.unidade:id,nome',
                'inscricao.turno:id,nome',
                'inscricao.ciclo:id,nome',
                'inscricao.statusInscricao:id,nome',
            ])
            ->where('comunicado_id', $this->comunicado->id)
            ->where('status', 'pendente')
            ->orderBy('id')
            ->chunkById(100, function ($logs) use (
                &$isFirstEmail,
                &$suriService,
                &$totalEnviados,
                &$totalErros,
                $template,
                $cc,
                $bcc
            ) {
                foreach ($logs as $log) {
                    if (CanalDisparoService::isLogWhatsapp($log)) {
                        $suriService ??= app(SuriApiService::class);
                        $inscricao   = $log->inscricao;
                        $foneLimpo   = CanalDisparoService::normalizarTelefone((string) $log->destinatario);

                        $dadosExtras = array_filter([
                            'celular'            => $foneLimpo ?: (string) $log->destinatario,
                            'telefone'           => $foneLimpo ?: (string) $log->destinatario,
                            'nome'               => $inscricao?->nome,
                            'email'              => $inscricao?->email,
                            'disparado_por_nome' => $log->usuario_nome ?? 'Equipe',
                            'link_retomada_url'  => $inscricao
                                ? route('inscricao.retomar', ['token' => Crypt::encrypt($inscricao->id)])
                                : null,
                        ]);

                        $res = CanalDisparoService::enviarWhatsappViaLog(
                            log: $log,
                            template: $template,
                            inscricao: $inscricao,
                            dadosExtras: $dadosExtras,
                            attendantName: 'Comunicado Suri',
                            suriService: $suriService
                        );

                        $res['sucesso'] ? $totalEnviados++ : $totalErros++;
                        continue;
                    }

                    $res = CanalDisparoService::enviarEmailViaLog(
                        log: $log,
                        cc: $cc,
                        bcc: $bcc,
                        incluirCopias: $isFirstEmail
                    );

                    if ($res['sucesso']) {
                        $isFirstEmail = false;
                        $totalEnviados++;
                    } else {
                        $totalErros++;
                    }
                }
            });

        $statusFinal = ($totalErros > 0 && $totalEnviados === 0) ? 'erro' : 'concluido';
        $this->comunicado->update(['status' => $statusFinal]);
    }

    public function failed(\Throwable $exception): void
    {
        $this->comunicado->update(['status' => 'erro']);
    }
}