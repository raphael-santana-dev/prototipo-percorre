<?php

namespace App\Modules\Comunicacao\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Models\SuriContato;
use App\Models\SuriMensagem;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Mail\ComunicadoMail;
use App\Modules\Comunicacao\Services\EmailParserService;
use App\Modules\Comunicacao\Services\EmailTrackingService;
use App\Modules\Teste\Suri\Services\SuriApiService;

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

        $isFirstEmail = true;
        $cc           = is_array($this->comunicado->cc) ? array_filter($this->comunicado->cc) : [];
        $bcc          = is_array($this->comunicado->bcc) ? array_filter($this->comunicado->bcc) : [];

        $hasCanalCol    = Cache::remember('schema_com_logs_has_canal', 3600, fn() => Schema::hasColumn('comunicacao_logs', 'canal'));
        $hasSuriMsgId   = Cache::remember('schema_com_logs_has_suri_msg_id', 3600, fn() => Schema::hasColumn('comunicacao_logs', 'suri_message_id'));
        $hasSuriMsgTbl  = Cache::remember('schema_has_table_suri_mensagens', 3600, fn() => Schema::hasTable('suri_mensagens'));
        $suriService    = null;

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
                $bcc,
                $hasCanalCol,
                $hasSuriMsgId,
                $hasSuriMsgTbl
            ) {
                foreach ($logs as $log) {
                    $isWhatsapp = $this->isLogWhatsapp($log, $hasCanalCol);

                    if ($isWhatsapp) {
                        $suriService ??= app(SuriApiService::class);
                        $ok = $this->processarEnvioWhatsapp($log, $template, $suriService, $hasSuriMsgId, $hasSuriMsgTbl);
                        $ok ? $totalEnviados++ : $totalErros++;
                        continue;
                    }

                    $ok = $this->processarEnvioEmail($log, $isFirstEmail, $cc, $bcc);
                    if ($ok) {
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

    private function isLogWhatsapp(ComunicacaoLog $log, bool $hasCanalCol): bool
    {
        if ($hasCanalCol && !empty($log->canal)) {
            return strtolower((string) $log->canal) === 'whatsapp';
        }

        if (str_starts_with(strtolower((string) ($log->assunto ?? '')), 'whatsapp:')) {
            return true;
        }

        $dest = trim((string) ($log->destinatario ?? ''));
        if ($dest !== '' && !filter_var($dest, FILTER_VALIDATE_EMAIL)) {
            $digitos = preg_replace('/\D/', '', $dest);
            return strlen($digitos) >= 10 && strlen($digitos) <= 15;
        }

        return false;
    }

    private function processarEnvioEmail(ComunicacaoLog $log, bool $incluirCopias, array $cc, array $bcc): bool
    {
        try {
            $token = $log->tracking_token ?: (string) Str::uuid();
            $log->tracking_token = $token;

            $htmlRastreavel = EmailTrackingService::empacotarEmail(
                (string) $log->corpo,
                $log,
                (string) $log->assunto
            );

            $mensagem = Mail::to($log->destinatario);

            if ($incluirCopias) {
                if (!empty($cc)) {
                    $mensagem->cc($cc);
                }
                if (!empty($bcc)) {
                    $mensagem->bcc($bcc);
                }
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

            return true;
        } catch (\Throwable $e) {
            $log->update([
                'tracking_token' => $log->tracking_token ?: (string) Str::uuid(),
                'status'         => 'erro',
                'erro_mensagem'  => Str::limit($e->getMessage(), 1000),
            ]);

            return false;
        }
    }

    private function processarEnvioWhatsapp(
        ComunicacaoLog $log,
        ?EmailTemplate $template,
        SuriApiService $suriService,
        bool $hasSuriMsgId,
        bool $hasSuriMsgTbl
    ): bool {
        try {
            $tpl = $template ?: (!empty($log->template_id) ? EmailTemplate::find($log->template_id) : null);

            if (!$tpl || empty($tpl->suri_template_id)) {
                $log->update([
                    'status'        => 'erro',
                    'erro_mensagem' => 'Template não encontrado ou sem suri_template_id sincronizado na Suri.',
                ]);
                return false;
            }

            $inscricao   = $log->inscricao;
            $foneLimpo   = $this->normalizarTelefoneSuri((string) $log->destinatario);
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

            $dest = $suriService->resolverDestinatarioParaDisparo($inscricao, $dadosExtras);

            $phoneFinal = !empty($dest['phone']) ? (string) $dest['phone'] : $foneLimpo;
            $userIdSuri = $dest['user_id'] ?? null;
            $nomeFinal  = !empty($dest['name']) ? (string) $dest['name'] : ($inscricao?->nome ?: 'Contato');
            $emailFinal = $dest['email'] ?? ($inscricao?->email ?: null);

            $bodyParameters = EmailParserService::montarBodyParametersSuri($tpl, $inscricao, $dadosExtras, []);

            $buttonsParameters = [];
            $botoesRaw = is_string($tpl->botoes)
                ? (json_decode($tpl->botoes, true) ?? [])
                : ($tpl->botoes ?? []);

            foreach ($botoesRaw as $btn) {
                $tipoBtn = isset($btn['suri_type']) ? (int) $btn['suri_type'] : (empty($btn['url']) ? 2 : 0);
                if ($tipoBtn === 0 && str_contains($btn['url'] ?? '', '{{')) {
                    $colBtn = $btn['coluna_banco'] ?? 'link_assinatura';
                    $buttonsParameters[] = EmailParserService::resolverValorColuna($colBtn, $inscricao, $dadosExtras);
                } elseif ($tipoBtn === 3) {
                    $buttonsParameters[] = (string) ($btn['example'] ?? 'CODIGO');
                }
            }

            if (empty($phoneFinal) && empty($userIdSuri)) {
                $resWpp = [
                    'sucesso'     => false,
                    'http_status' => 422,
                    'resposta'    => ['erro' => 'Destinatário sem número de WhatsApp válido nem userId na Suri.'],
                ];
            } elseif (!empty($phoneFinal)) {
                $resWpp = $suriService->enviarTemplateComVariaveis(
                    userName: $nomeFinal,
                    userPhone: $phoneFinal,
                    templateId: (string) $tpl->suri_template_id,
                    bodyParameters: $bodyParameters,
                    flowId: null,
                    ignorePortfolio: false,
                    responseActionType: 1,
                    email: $emailFinal,
                    gender: 0,
                    channelId: null,
                    channelType: 1,
                    defaultDepartmentId: null,
                    buttonsParameters: $buttonsParameters
                );
            } else {
                $resWpp = $suriService->enviarTemplateSimples(
                    userId: $userIdSuri,
                    templateId: (string) $tpl->suri_template_id,
                    flowId: null,
                    ignorePortfolio: false,
                    responseActionType: 1,
                    bodyParameters: $bodyParameters,
                    buttonsParameters: $buttonsParameters
                );
            }

            $sucessoWpp   = (bool) ($resWpp['sucesso'] ?? false);
            $erroFormatado = $sucessoWpp ? null : $this->extrairMensagemErroSuri($resWpp);

            $suriMessageId = data_get($resWpp, 'resposta.data.messageId')
                ?? data_get($resWpp, 'resposta.data.id')
                ?? data_get($resWpp, 'resposta.messageId')
                ?? data_get($resWpp, 'resposta.id');

            if ($suriMessageId && $hasSuriMsgTbl) {
                $contatoLocal = SuriContato::query()
                    ->when($userIdSuri, fn($q) => $q->orWhere('suri_user_id', $userIdSuri))
                    ->when($phoneFinal, fn($q) => $q->orWhere('telefone', $phoneFinal))
                    ->when($inscricao, fn($q) => $q->orWhere('inscricao_id', $inscricao->id))
                    ->first();

                SuriMensagem::updateOrCreate(
                    ['external_id' => (string) $suriMessageId, 'direcao' => 'out'],
                    [
                        'suri_contato_id'   => $contatoLocal?->id,
                        'inscricao_id'      => $inscricao?->id,
                        'texto'             => trim(strip_tags((string) $log->corpo)),
                        'status'            => $sucessoWpp ? 'sent' : 'error',
                        'status_weight'     => $sucessoWpp ? 1 : -1,
                        'error_code'        => $sucessoWpp ? null : (int) ($resWpp['http_status'] ?? 500),
                        'error_reason'      => $erroFormatado,
                        'failed_at'         => $sucessoWpp ? null : now(),
                        'sent_timestamp_ms' => now()->getTimestampMs(),
                        'attendant_name'    => 'Comunicado Suri',
                    ]
                );
            }

            $updateData = [
                'status'        => $sucessoWpp ? 'enviado' : 'erro',
                'erro_mensagem' => $erroFormatado ? Str::limit($erroFormatado, 1000) : null,
                'data_envio'    => $sucessoWpp ? now() : null,
            ];

            if ($hasSuriMsgId && $suriMessageId) {
                $updateData['suri_message_id'] = (string) $suriMessageId;
            }

            $log->update($updateData);

            return $sucessoWpp;
        } catch (\Throwable $e) {
            $log->update([
                'status'        => 'erro',
                'erro_mensagem' => Str::limit($e->getMessage(), 1000),
            ]);

            return false;
        }
    }

    private function normalizarTelefoneSuri(string $valor): ?string
    {
        $digitos = ltrim(preg_replace('/\D/', '', $valor), '0');
        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            $digitos = '55' . $digitos;
        }

        return (strlen($digitos) >= 12 && strlen($digitos) <= 15) ? $digitos : null;
    }

    private function extrairMensagemErroSuri(array $resWpp): string
    {
        $httpStatus = $resWpp['http_status'] ?? 0;
        $resp       = $resWpp['resposta'] ?? [];

        if (is_string($resp)) {
            $decoded = json_decode($resp, true);
            if (is_array($decoded)) {
                $resp = $decoded;
            } else {
                return ($httpStatus ? "[HTTP {$httpStatus}] " : '') . $resp;
            }
        }

        if (is_array($resp)) {
            $msgPrincipal = data_get($resp, 'error.message')
                ?? data_get($resp, 'error')
                ?? data_get($resp, 'message')
                ?? data_get($resp, 'Message')
                ?? data_get($resp, 'errors.0.message')
                ?? data_get($resp, 'errors.0')
                ?? data_get($resp, 'erro')
                ?? data_get($resp, 'exception')
                ?? data_get($resp, 'raw_body');

            if (is_array($msgPrincipal)) {
                $msgPrincipal = json_encode($msgPrincipal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            if (!empty($msgPrincipal) && is_string($msgPrincipal)) {
                return ($httpStatus ? "[HTTP {$httpStatus}] " : '') . trim($msgPrincipal);
            }

            return ($httpStatus ? "[HTTP {$httpStatus}] " : '') . json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $httpStatus ? "Falha na comunicação com a API da Suri (HTTP {$httpStatus})." : 'Erro desconhecido ao comunicar com a Suri.';
    }

    public function failed(\Throwable $exception): void
    {
        $this->comunicado->update(['status' => 'erro']);
    }
}