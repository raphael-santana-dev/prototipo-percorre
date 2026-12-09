<?php

namespace App\Modules\Comunicacao\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Services\EmailTrackingService;
use App\Modules\Comunicacao\Mail\ComunicadoMail;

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

        $isFirst = true;
        $cc      = is_array($this->comunicado->cc) ? array_filter($this->comunicado->cc) : [];
        $bcc     = is_array($this->comunicado->bcc) ? array_filter($this->comunicado->bcc) : [];

        ComunicacaoLog::where('comunicado_id', $this->comunicado->id)
            ->where('status', 'pendente')
            ->orderBy('id')
            ->chunkById(100, function ($logs) use (&$isFirst, $cc, $bcc) {
                foreach ($logs as $log) {
                    try {
                        $token = $log->tracking_token ?: (string) Str::uuid();
                        $log->tracking_token = $token;

                        $htmlRastreavel = EmailTrackingService::empacotarEmail((string) $log->corpo, $log, (string) $log->assunto);

                        $mensagem = Mail::to($log->destinatario);

                        if ($isFirst) {
                            if (!empty($cc)) {
                                $mensagem->cc($cc);
                            }
                            if (!empty($bcc)) {
                                $mensagem->bcc($bcc);
                            }
                            $isFirst = false;
                        }

                        $mensagem->send(new ComunicadoMail(
                            (string) $log->assunto,
                            $htmlRastreavel,
                            is_array($log->anexos) ? $log->anexos : []
                        ));

                        $log->update([
                            'tracking_token' => $token,
                            'corpo'          => $htmlRastreavel,
                            'status'         => 'enviado',
                            'data_envio'     => now(),
                        ]);
                    } catch (\Throwable $e) {
                        $log->update([
                            'tracking_token' => $log->tracking_token ?: (string) Str::uuid(),
                            'status'         => 'erro',
                            'erro_mensagem'  => Str::limit($e->getMessage(), 1000),
                        ]);
                    }
                }
            });

        $this->comunicado->update(['status' => 'concluido']);
    }

    public function failed(\Throwable $exception): void
    {
        $this->comunicado->update(['status' => 'erro']);
    }
}