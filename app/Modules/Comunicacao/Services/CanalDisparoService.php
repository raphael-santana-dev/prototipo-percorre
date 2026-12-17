<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Inscricao;
use App\Models\SuriContato;
use App\Models\SuriMensagem;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Mail\ComunicadoMail;
use App\Modules\Student\Domain\Models\Student;
use App\Modules\Teste\Suri\Services\SuriApiService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class CanalDisparoService
{
    public static function normalizarEmail(?string $email): string
    {
        $limpo = mb_strtolower(trim((string) $email), 'UTF-8');

        return filter_var($limpo, FILTER_VALIDATE_EMAIL) ? $limpo : '';
    }

    /**
     * Normaliza telefone para padrão E.164 numérico (12 a 15 dígitos, prefixando DDI 55 em números BR).
     */
    public static function normalizarTelefone(?string $valor): ?string
    {
        $digitos = ltrim(preg_replace('/\D/', '', (string) $valor), '0');
        if ($digitos === '') {
            return null;
        }

        $len = strlen($digitos);
        if ($len === 10 || $len === 11) {
            $digitos = '55' . $digitos;
            $len     = strlen($digitos);
        }

        return ($len >= 12 && $len <= 15) ? $digitos : null;
    }

    /**
     * Fonte única de verdade para identificar se um ComunicacaoLog pertence ao canal WhatsApp.
     */
    public static function isLogWhatsapp(ComunicacaoLog $log): bool
    {
        if (ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal') && !empty($log->canal)) {
            return strtolower((string) $log->canal) === 'whatsapp';
        }

        if (
            str_contains(strtolower((string) ($log->template_nome ?? '')), 'whatsapp') ||
            str_starts_with(strtolower((string) ($log->assunto ?? '')), 'whatsapp:')
        ) {
            return true;
        }

        $dest = trim((string) ($log->destinatario ?? ''));
        if ($dest !== '' && !filter_var($dest, FILTER_VALIDATE_EMAIL)) {
            $digitos = preg_replace('/\D/', '', $dest);

            return strlen($digitos) >= 10 && strlen($digitos) <= 15;
        }

        return false;
    }

    /**
     * Garante a criação/vínculo do acesso do estudante para a ação 'criar_aluno_enviar_email'.
     *
     * @return array{senha_provisoria: string, link_login: string}
     */
    public static function garantirAcessoEstudante(Inscricao $inscricao): array
    {
        if (empty($inscricao->email)) {
            return [
                'senha_provisoria' => 'Senha não gerada (inscrição sem e-mail).',
                'link_login'       => url('/login'),
            ];
        }

        if (!$inscricao->student_id) {
            $senhaPlana = Str::random(8);
            $estudante  = Student::firstOrCreate(
                ['email' => mb_strtolower(trim((string) $inscricao->email), 'UTF-8')],
                [
                    'name'                 => $inscricao->nome,
                    'password'             => Hash::make($senhaPlana),
                    'is_active'            => true,
                    'must_change_password' => true,
                    'unidade_id'           => $inscricao->unidade_id,
                ]
            );

            $inscricao->update(['student_id' => $estudante->id]);

            if (ComunicacaoSchemaService::temTabela('suri_contatos')) {
                SuriContato::where('inscricao_id', $inscricao->id)
                    ->update(['student_id' => $estudante->id]);
            }

            return [
                'senha_provisoria' => $senhaPlana,
                'link_login'       => url('/login'),
            ];
        }

        if (ComunicacaoSchemaService::temTabela('suri_contatos')) {
            SuriContato::where('inscricao_id', $inscricao->id)
                ->whereNull('student_id')
                ->update(['student_id' => $inscricao->student_id]);
        }

        return [
            'senha_provisoria' => '******** (Você já possui cadastro no sistema)',
            'link_login'       => url('/login'),
        ];
    }

    /**
     * Empacota o HTML com rastreamento de abertura/cliques, envia via SMTP (ComunicadoMail)
     * e atualiza o ComunicacaoLog.
     *
     * @return array{sucesso: bool, erro: ?string}
     */
    public static function enviarEmailViaLog(
        ComunicacaoLog $log,
        array $cc = [],
        array $bcc = [],
        ?array $anexos = null,
        bool $incluirCopias = true
    ): array {
        try {
            $token               = $log->tracking_token ?: (string) Str::uuid();
            $log->tracking_token = $token;

            $htmlRastreavel = EmailTrackingService::empacotarEmail(
                (string) $log->corpo,
                $log,
                (string) $log->assunto
            );

            $listaAnexos = $anexos ?? (is_array($log->anexos) ? $log->anexos : []);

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
                $listaAnexos
            ));

            $log->update([
                'tracking_token' => $token,
                'corpo'          => $htmlRastreavel,
                'status'         => 'enviado',
                'erro_mensagem'  => null,
                'data_envio'     => now(),
            ]);

            return ['sucesso' => true, 'erro' => null];
        } catch (\Throwable $e) {
            $erro = Str::limit($e->getMessage(), 1000);
            $log->update([
                'tracking_token' => $log->tracking_token ?: (string) Str::uuid(),
                'status'         => 'erro',
                'erro_mensagem'  => $erro,
            ]);

            return ['sucesso' => false, 'erro' => $erro];
        }
    }

    /**
     * Envia template WhatsApp via SuriApiService, registra em suri_mensagens e atualiza o ComunicacaoLog.
     *
     * @return array{sucesso: bool, erro: ?string, destinatario_suri: string, body_parameters: array, suri_message_id: ?string}
     */
    public static function enviarWhatsappViaLog(
        ComunicacaoLog $log,
        ?EmailTemplate $template,
        $inscricao = null,
        array $dadosExtras = [],
        array $mapaSobrescrito = [],
        string $attendantName = 'Automação Suri',
        ?SuriApiService $suriService = null
    ): array {
        try {
            $tpl = $template ?: (!empty($log->template_id) ? EmailTemplate::find($log->template_id) : null);

            if (!$tpl || empty($tpl->suri_template_id)) {
                $erro = $tpl
                    ? "O template '{$tpl->nome}' não possui suri_template_id sincronizado com a Suri."
                    : 'Template não encontrado para disparo via WhatsApp.';

                $log->update([
                    'status'        => 'erro',
                    'erro_mensagem' => $erro,
                ]);

                return [
                    'sucesso'           => false,
                    'erro'              => $erro,
                    'destinatario_suri' => (string) ($log->destinatario ?: 'Sem telefone'),
                    'body_parameters'   => [],
                    'suri_message_id'   => null,
                ];
            }

            $suriService ??= app(SuriApiService::class);

            $foneFallback = self::normalizarTelefone((string) $log->destinatario);
            if ($foneFallback && empty($dadosExtras['celular']) && empty($dadosExtras['telefone'])) {
                $dadosExtras['celular']  = $foneFallback;
                $dadosExtras['telefone'] = $foneFallback;
            }

            $dest       = $suriService->resolverDestinatarioParaDisparo($inscricao, $dadosExtras);
            $phoneFinal = !empty($dest['phone']) ? (string) $dest['phone'] : $foneFallback;
            $userIdSuri = $dest['user_id'] ?? null;
            $nomeFinal  = !empty($dest['name']) ? (string) $dest['name'] : ($inscricao?->nome ?: 'Contato');
            $emailFinal = $dest['email'] ?? ($inscricao?->email ?: null);

            if (empty($mapaSobrescrito)) {
                $mapaBruto = $dadosExtras['variaveis_mapeadas']
                    ?? $dadosExtras['variaveis_map_override']
                    ?? [];
                $mapaSobrescrito = is_array($mapaBruto) ? $mapaBruto : [];
            }

            $bodyParameters    = EmailParserService::montarBodyParametersSuri($tpl, $inscricao, $dadosExtras, $mapaSobrescrito);
            $buttonsParameters = self::montarButtonsParametersSuri($tpl, $inscricao, $dadosExtras);

            $identificadorDestino = $phoneFinal ?: ($userIdSuri ?: ($inscricao?->celular ?: 'Sem telefone'));

            if (empty($phoneFinal) && empty($userIdSuri)) {
                $resWpp = [
                    'sucesso'     => false,
                    'http_status' => 422,
                    'resposta'    => ['erro' => 'Destinatário não possui número de WhatsApp válido nem userId na Suri para realizar o disparo.'],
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

            $sucessoWpp    = (bool) ($resWpp['sucesso'] ?? false);
            $erroFormatado = $sucessoWpp ? null : self::extrairMensagemErroSuri($resWpp);

            $suriMessageId = data_get($resWpp, 'resposta.data.messageId')
                ?? data_get($resWpp, 'resposta.data.id')
                ?? data_get($resWpp, 'resposta.messageId')
                ?? data_get($resWpp, 'resposta.id');

            if ($suriMessageId && ComunicacaoSchemaService::temTabela('suri_mensagens')) {
                $contatoLocal = ComunicacaoSchemaService::temTabela('suri_contatos')
                    ? SuriContato::query()
                        ->when($userIdSuri, fn($q) => $q->orWhere('suri_user_id', $userIdSuri))
                        ->when($phoneFinal, fn($q) => $q->orWhere('telefone', $phoneFinal))
                        ->when($inscricao, fn($q) => $q->orWhere('inscricao_id', $inscricao->id))
                        ->first()
                    : null;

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
                        'attendant_name'    => $attendantName,
                    ]
                );
            }

            $updateData = [
                'destinatario'  => (string) $identificadorDestino,
                'status'        => $sucessoWpp ? 'enviado' : 'erro',
                'erro_mensagem' => $erroFormatado ? Str::limit($erroFormatado, 1000) : null,
                'data_envio'    => $sucessoWpp ? now() : null,
            ];

            if ($suriMessageId && ComunicacaoSchemaService::temColuna('comunicacao_logs', 'suri_message_id')) {
                $updateData['suri_message_id'] = (string) $suriMessageId;
            }

            $log->update($updateData);

            return [
                'sucesso'           => $sucessoWpp,
                'erro'              => $erroFormatado,
                'destinatario_suri' => (string) $identificadorDestino,
                'body_parameters'   => $bodyParameters,
                'suri_message_id'   => $suriMessageId ? (string) $suriMessageId : null,
            ];
        } catch (\Throwable $e) {
            $erro = Str::limit($e->getMessage(), 1000);
            $log->update([
                'status'        => 'erro',
                'erro_mensagem' => $erro,
            ]);

            return [
                'sucesso'           => false,
                'erro'              => $erro,
                'destinatario_suri' => (string) ($log->destinatario ?: 'Sem telefone'),
                'body_parameters'   => [],
                'suri_message_id'   => null,
            ];
        }
    }

    public static function montarButtonsParametersSuri(EmailTemplate $template, $inscricao = null, array $dadosExtras = []): array
    {
        $buttonsParameters = [];
        $botoesRaw = is_string($template->botoes)
            ? (json_decode($template->botoes, true) ?? [])
            : ($template->botoes ?? []);

        foreach ($botoesRaw as $btn) {
            $tipoBtn = isset($btn['suri_type']) ? (int) $btn['suri_type'] : (empty($btn['url']) ? 2 : 0);
            if ($tipoBtn === 0 && str_contains((string) ($btn['url'] ?? ''), '{{')) {
                $colBtn              = $btn['coluna_banco'] ?? 'link_assinatura';
                $buttonsParameters[] = EmailParserService::resolverValorColuna((string) $colBtn, $inscricao, $dadosExtras);
            } elseif ($tipoBtn === 3) {
                $buttonsParameters[] = (string) ($btn['example'] ?? 'CODIGO');
            }
        }

        return $buttonsParameters;
    }

    public static function extrairMensagemErroSuri(array $resWpp): string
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

        return $httpStatus
            ? "Falha na comunicação com a API da Suri (HTTP {$httpStatus})."
            : 'Erro desconhecido ao comunicar com a Suri.';
    }
}