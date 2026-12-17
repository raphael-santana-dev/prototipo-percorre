<?php

namespace App\Modules\Comunicacao\Jobs;

use App\Models\AuditoriaLog;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Services\AntiSpamComunicacaoService;
use App\Modules\Comunicacao\Services\AvaliadorRegrasService;
use App\Modules\Comunicacao\Services\CanalDisparoService;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Modules\Comunicacao\Services\EmailParserService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class DispararAutomacaoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 30;

    public $template;
    public $emailDestino;
    public $inscricao;
    public $dadosExtras;
    public $gatilho;
    public ?string $canalForcado;
    public bool $forcarReenvio;

    public function __construct(
        EmailTemplate $template,
        string $emailDestino,
        $inscricao = null,
        array $dadosExtras = [],
        ?string $gatilho = null,
        ?string $canalForcado = null,
        bool $forcarReenvio = false
    ) {
        $this->template      = $template;
        $this->emailDestino  = $emailDestino;
        $this->inscricao     = $inscricao;
        $this->dadosExtras   = $dadosExtras;
        $this->gatilho       = $gatilho;
        $this->canalForcado  = $canalForcado;
        $this->forcarReenvio = $forcarReenvio;
    }

    public function handle(): void
    {
        $this->template = EmailTemplate::find($this->template->id) ?? $this->template;

        if ($this->inscricao && method_exists($this->inscricao, 'loadMissing')) {
            $this->inscricao->loadMissing(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao']);
        }

        if ($this->inscricao && !$this->candidatoAtendeRegrasAvancadas()) {
            return;
        }

        $canalTemplate = $this->template->canal ?? 'email';
        $canalDesejado = $this->canalForcado ?: $canalTemplate;

        $enviarEmail = in_array($canalDesejado, ['email', 'ambos'], true)
            && in_array($canalTemplate, ['email', 'ambos'], true)
            && filter_var($this->emailDestino, FILTER_VALIDATE_EMAIL);

        $enviarWpp = in_array($canalDesejado, ['whatsapp', 'ambos'], true)
            && in_array($canalTemplate, ['whatsapp', 'ambos'], true);

        // Filtro Anti-Spam Multicanal
        if (!$this->forcarReenvio && empty($this->dadosExtras['forcar_reenvio'])) {
            $diagSpam = AntiSpamComunicacaoService::diagnosticarEnviosCandidato(
                $this->inscricao?->id,
                $this->emailDestino,
                $this->template->id,
                $this->gatilho
            );

            if ($diagSpam['ja_recebeu_email']) {
                $enviarEmail = false;
            }
            if ($diagSpam['ja_recebeu_whatsapp']) {
                $enviarWpp = false;
            }
        }

        if (!$enviarEmail && !$enviarWpp) {
            if (!empty($this->dadosExtras['esteira_disparo_id']) && class_exists(EsteiraDisparo::class)) {
                EsteiraDisparo::where('id', (int) $this->dadosExtras['esteira_disparo_id'])
                    ->update([
                        'status'        => 'ignorado_condicao',
                        'motivo_status' => 'Bloqueado pelo anti-spam: destinatário já havia recebido este template/gatilho.',
                    ]);
            }

            return;
        }

        $corpoMiolo       = EmailParserService::parseTexto($this->template->corpo, $this->inscricao, $this->dadosExtras, $this->template);
        $assuntoFormatado = EmailParserService::parseTexto($this->template->assunto ?: $this->template->nome, $this->inscricao, $this->dadosExtras, $this->template);

        $telefoneComunicado = $this->inscricao?->celular
            ?? ($this->dadosExtras['celular'] ?? $this->dadosExtras['telefone'] ?? null);

        $comunicado = Comunicado::create([
            'template_id'      => $this->template->id,
            'inscricao_id'     => $this->inscricao ? $this->inscricao->id : null,
            'destinatarios'    => array_values(array_unique(array_filter([$this->emailDestino, $telefoneComunicado]))),
            'data_agendamento' => now(),
            'status'           => 'enviando',
        ]);

        if (!empty($this->dadosExtras['esteira_disparo_id']) && class_exists(EsteiraDisparo::class)) {
            EsteiraDisparo::where('id', (int) $this->dadosExtras['esteira_disparo_id'])
                ->update(['comunicado_id' => $comunicado->id]);
        }

        $temColunaCanal = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');
        $operadorNome   = $this->dadosExtras['disparado_por_nome'] ?? 'Sistema (Automático)';

        $houveSucessoAlgumCanal = false;
        $houveErroAlgumCanal    = false;

        // 1. Disparo de E-mail via CanalDisparoService
        if ($enviarEmail) {
            $dadosLogEmail = [
                'tracking_token'   => (string) Str::uuid(),
                'comunicado_id'    => $comunicado->id,
                'inscricao_id'     => $this->inscricao ? $this->inscricao->id : null,
                'template_id'      => $this->template->id,
                'origem'           => 'automacao',
                'gatilho'          => $this->gatilho,
                'template_nome'    => $this->template->nome . ($enviarWpp ? ' (E-mail)' : ''),
                'usuario_nome'     => $operadorNome,
                'destinatario'     => $this->emailDestino,
                'assunto'          => $assuntoFormatado,
                'corpo'            => $corpoMiolo,
                'data_agendamento' => now(),
                'status'           => 'pendente',
            ];

            if ($temColunaCanal) {
                $dadosLogEmail['canal'] = 'email';
            }

            $logEmail = ComunicacaoLog::create($dadosLogEmail);
            $resEmail = CanalDisparoService::enviarEmailViaLog($logEmail);

            $resEmail['sucesso'] ? ($houveSucessoAlgumCanal = true) : ($houveErroAlgumCanal = true);

            if ($this->inscricao) {
                AuditoriaLog::create([
                    'tabela_alterada' => 'inscricoes',
                    'registro_id'     => $this->inscricao->id,
                    'acao'            => 'automacao_email',
                    'nova_informacao' => [
                        'assunto'            => $assuntoFormatado,
                        'template_utilizado' => $this->template->nome,
                        'gatilho_disparo'    => $this->gatilho,
                        'destinatario'       => $this->emailDestino,
                        'status'             => $resEmail['sucesso'] ? 'Enviado com sucesso' : ('Erro no envio: ' . $resEmail['erro']),
                    ],
                    'usuario_nome' => $this->dadosExtras['disparado_por_nome'] ?? 'Sistema (Automação)',
                    'usuario_role' => 'bot',
                    'ip'           => '127.0.0.1',
                    'navegador'    => 'Background Job Worker',
                ]);
            }
        }

        // 2. Disparo de WhatsApp (Suri) via CanalDisparoService
        if ($enviarWpp) {
            $dadosLogWpp = [
                'tracking_token'   => null,
                'comunicado_id'    => $comunicado->id,
                'inscricao_id'     => $this->inscricao ? $this->inscricao->id : null,
                'template_id'      => $this->template->id,
                'origem'           => 'automacao',
                'gatilho'          => $this->gatilho,
                'template_nome'    => $this->template->nome . ' (WhatsApp)',
                'usuario_nome'     => $operadorNome,
                'destinatario'     => (string) ($telefoneComunicado ?: 'Sem telefone'),
                'assunto'          => 'WhatsApp: ' . $this->template->nome,
                'corpo'            => $corpoMiolo,
                'data_agendamento' => now(),
                'status'           => 'pendente',
            ];

            if ($temColunaCanal) {
                $dadosLogWpp['canal'] = 'whatsapp';
            }

            $logWpp = ComunicacaoLog::create($dadosLogWpp);
            $resWpp = CanalDisparoService::enviarWhatsappViaLog(
                log: $logWpp,
                template: $this->template,
                inscricao: $this->inscricao,
                dadosExtras: $this->dadosExtras,
                attendantName: 'Automação Suri'
            );

            $resWpp['sucesso'] ? ($houveSucessoAlgumCanal = true) : ($houveErroAlgumCanal = true);

            if ($this->inscricao) {
                AuditoriaLog::create([
                    'tabela_alterada' => 'inscricoes',
                    'registro_id'     => $this->inscricao->id,
                    'acao'            => 'automacao_whatsapp',
                    'nova_informacao' => [
                        'template_utilizado' => $this->template->nome,
                        'suri_template_id'   => $this->template->suri_template_id,
                        'gatilho_disparo'    => $this->gatilho,
                        'destinatario_suri'  => $resWpp['destinatario_suri'],
                        'body_parameters'    => $resWpp['body_parameters'],
                        'status'             => $resWpp['sucesso'] ? 'Enviado com sucesso' : 'Erro no envio',
                        'erro_detalhe'       => $resWpp['erro'],
                    ],
                    'usuario_nome' => $this->dadosExtras['disparado_por_nome'] ?? 'Sistema (Automação)',
                    'usuario_role' => 'bot',
                    'ip'           => '127.0.0.1',
                    'navegador'    => 'Background Job Worker',
                ]);
            }
        }

        $statusFinalComunicado = ($houveErroAlgumCanal && !$houveSucessoAlgumCanal) ? 'erro' : 'concluido';
        $comunicado->update(['status' => $statusFinalComunicado]);
    }

    private function candidatoAtendeRegrasAvancadas(): bool
    {
        $cfgSuri = is_array($this->template->configuracoes_suri)
            ? $this->template->configuracoes_suri
            : (json_decode($this->template->configuracoes_suri ?? '{}', true) ?: []);

        $regras = $this->dadosExtras['regras_dinamicas']
            ?? ($this->gatilho ? ($cfgSuri['regras_dinamicas_gatilho'][$this->gatilho] ?? []) : []);

        return AvaliadorRegrasService::avaliar((array) $regras, $this->inscricao);
    }
}