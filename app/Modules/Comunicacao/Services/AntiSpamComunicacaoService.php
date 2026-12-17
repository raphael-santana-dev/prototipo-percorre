<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Inscricao;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;

class AntiSpamComunicacaoService
{
    /**
     * Verifica se um candidato já recebeu comunicações (E-mail e/ou WhatsApp Suri)
     * para um determinado template e/ou gatilho.
     */
    public static function diagnosticarEnviosCandidato(
        ?int $inscricaoId,
        ?string $emailDestino = null,
        ?int $templateId = null,
        ?string $gatilho = null
    ): array {
        $temColunaCanal = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');

        $query = ComunicacaoLog::query()
            ->whereIn('status', ['enviado', 'entregue', 'lido', 'pendente']);

        if ($inscricaoId) {
            $query->where('inscricao_id', $inscricaoId);
        } elseif (!empty($emailDestino)) {
            $query->whereRaw('LOWER(destinatario) = ?', [strtolower(trim($emailDestino))]);
        } else {
            return [
                'ja_recebeu_email'    => false,
                'ja_recebeu_whatsapp' => false,
                'canais_enviados'     => [],
                'ultimo_envio_em'     => null,
            ];
        }

        if ($templateId) {
            $query->where('template_id', $templateId);
        }

        if ($gatilho) {
            $query->where('gatilho', $gatilho);
        }

        $cols = ['id', 'template_nome', 'assunto', 'data_envio', 'created_at'];
        if ($temColunaCanal) {
            $cols[] = 'canal';
        }

        $logs = $query->orderByDesc('id')->get($cols);

        $jaEmail = false;
        $jaWpp   = false;

        foreach ($logs as $log) {
            if (CanalDisparoService::isLogWhatsapp($log)) {
                $jaWpp = true;
            } else {
                $jaEmail = true;
            }
        }

        $canais = [];
        if ($jaEmail) {
            $canais[] = 'E-mail';
        }
        if ($jaWpp) {
            $canais[] = 'WhatsApp';
        }

        $ultimo = $logs->first();

        return [
            'ja_recebeu_email'    => $jaEmail,
            'ja_recebeu_whatsapp' => $jaWpp,
            'canais_enviados'     => $canais,
            'ultimo_envio_em'     => $ultimo ? ($ultimo->data_envio ?? $ultimo->created_at)?->format('d/m/Y H:i') : null,
        ];
    }

    /**
     * Verifica uma coleção de inscrições em LOTE (1 única query em comunicacao_logs)
     * contra todas as automações e esteiras por evento ativas de um gatilho.
     */
    public static function verificarConflitosPorGatilho($inscricoes, string $eventoGatilho): array
    {
        $listaInscricoes = collect($inscricoes);
        if ($listaInscricoes->isEmpty()) {
            return [];
        }

        // 1. Coleta regras ativas (Automações simples + 1ª etapa de Esteiras por evento)
        $regras = [];

        $automacoes = Automacao::with('template:id,nome,canal')
            ->where('evento_gatilho', $eventoGatilho)
            ->where('status', true)
            ->get(['id', 'template_id', 'canal_disparo', 'evento_gatilho']);

        foreach ($automacoes as $auto) {
            if (!$auto->template) {
                continue;
            }
            $regras[] = [
                'template_id'   => (int) $auto->template_id,
                'template_nome' => (string) $auto->template->nome,
                'canal'         => (string) ($auto->canal_disparo ?: ($auto->template->canal ?? 'email')),
                'gatilho'       => $eventoGatilho,
            ];
        }

        if (ComunicacaoSchemaService::temColuna('comunicacao_esteiras', 'evento_gatilho')) {
            $esteiras = EsteiraComunicacao::with(['etapas' => fn($q) => $q->orderBy('ordem')->with('template:id,nome,canal')])
                ->where('evento_gatilho', $eventoGatilho)
                ->where('status', true)
                ->get();

            foreach ($esteiras as $est) {
                $cond = is_array($est->condicoes) ? $est->condicoes : [];
                if (!empty($cond['ignorar_antispam'])) {
                    continue;
                }

                $primeira = $est->etapas->first();
                if (!$primeira || !$primeira->template) {
                    continue;
                }

                $regras[] = [
                    'template_id'   => (int) $primeira->template_id,
                    'template_nome' => (string) $primeira->template->nome,
                    'canal'         => (string) ($primeira->canal_disparo ?: ($primeira->template->canal ?? 'email')),
                    'gatilho'       => "esteira.{$est->id}.etapa.{$primeira->ordem}",
                ];
            }
        }

        if (empty($regras)) {
            return [];
        }

        // 2. Busca todos os logs correspondentes em 1 única query
        $inscIds     = $listaInscricoes->pluck('id')->filter()->map(fn($v) => (int) $v)->unique()->values()->all();
        $templateIds = array_values(array_unique(array_column($regras, 'template_id')));
        $gatilhos    = array_values(array_unique(array_column($regras, 'gatilho')));

        if (empty($inscIds)) {
            return [];
        }

        $temColunaCanal = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');
        $cols           = ['id', 'inscricao_id', 'template_id', 'gatilho', 'template_nome', 'assunto', 'data_envio', 'created_at'];
        if ($temColunaCanal) {
            $cols[] = 'canal';
        }

        $logs = ComunicacaoLog::query()
            ->whereIn('status', ['enviado', 'entregue', 'lido', 'pendente'])
            ->whereIn('inscricao_id', $inscIds)
            ->whereIn('template_id', $templateIds)
            ->whereIn('gatilho', $gatilhos)
            ->orderByDesc('id')
            ->get($cols);

        if ($logs->isEmpty()) {
            return [];
        }

        // Indexa logs por inscricao_id|template_id|gatilho
        $mapaLogs = [];
        foreach ($logs as $log) {
            $chave  = "{$log->inscricao_id}|{$log->template_id}|{$log->gatilho}";
            $isWpp  = CanalDisparoService::isLogWhatsapp($log);
            $dtFmt  = ($log->data_envio ?? $log->created_at)?->format('d/m/Y H:i');

            if (!isset($mapaLogs[$chave])) {
                $mapaLogs[$chave] = ['email' => false, 'whatsapp' => false, 'ultima_data' => $dtFmt];
            }

            if ($isWpp) {
                $mapaLogs[$chave]['whatsapp'] = true;
            } else {
                $mapaLogs[$chave]['email'] = true;
            }
        }

        // 3. Monta os conflitos em memória
        $conflitos = [];
        foreach ($listaInscricoes as $insc) {
            $canaisConflito    = [];
            $templatesConflito = [];
            $ultimaData        = null;

            foreach ($regras as $regra) {
                $chave = "{$insc->id}|{$regra['template_id']}|{$regra['gatilho']}";
                $info  = $mapaLogs[$chave] ?? null;
                if (!$info) {
                    continue;
                }

                $conflitoEmail = in_array($regra['canal'], ['email', 'ambos'], true) && $info['email'];
                $conflitoWpp   = in_array($regra['canal'], ['whatsapp', 'ambos'], true) && $info['whatsapp'];

                if ($conflitoEmail) {
                    $canaisConflito[] = 'E-mail';
                }
                if ($conflitoWpp) {
                    $canaisConflito[] = 'WhatsApp';
                }
                if ($conflitoEmail || $conflitoWpp) {
                    $templatesConflito[] = $regra['template_nome'];
                    $ultimaData          = $info['ultima_data'] ?: $ultimaData;
                }
            }

            $canaisConflito = array_values(array_unique($canaisConflito));
            if (!empty($canaisConflito)) {
                $conflitos[] = [
                    'id'           => $insc->id,
                    'nome'         => $insc->nome,
                    'email'        => $insc->email,
                    'celular'      => $insc->celular,
                    'canais'       => $canaisConflito,
                    'canais_str'   => implode(' + ', $canaisConflito),
                    'templates'    => implode(', ', array_unique($templatesConflito)),
                    'ultimo_envio' => $ultimaData,
                ];
            }
        }

        return $conflitos;
    }

    /**
     * Retorna o resumo de disparo do gatilho 'inscricao.finalizada'.
     */
    public static function obterStatusDisparoFinalizacao(Inscricao $inscricao): array
    {
        $diag = self::diagnosticarEnviosCandidato($inscricao->id, $inscricao->email, null, 'inscricao.finalizada');

        if ($diag['ja_recebeu_email'] && $diag['ja_recebeu_whatsapp']) {
            return [
                'tipo'  => 'ambos',
                'label' => 'Ambos (E-mail + WPP)',
                'data'  => $diag['ultimo_envio_em'],
            ];
        }

        if ($diag['ja_recebeu_whatsapp']) {
            return [
                'tipo'  => 'whatsapp',
                'label' => 'WhatsApp Enviado',
                'data'  => $diag['ultimo_envio_em'],
            ];
        }

        if ($diag['ja_recebeu_email']) {
            return [
                'tipo'  => 'email',
                'label' => 'E-mail Enviado',
                'data'  => $diag['ultimo_envio_em'],
            ];
        }

        return [
            'tipo'  => 'nenhum',
            'label' => 'Não Disparado',
            'data'  => null,
        ];
    }
}