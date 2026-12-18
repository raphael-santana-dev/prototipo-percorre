<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use App\Models\Ciclo;
use App\Models\Inscricao;
use App\Models\Formulario;
use App\Models\FormularioFase;
use App\Models\CampoFormulario;
use App\Models\RespostaFormulario;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;
use App\Modules\Comunicacao\Services\CanalDisparoService;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Modules\Comunicacao\Services\EsteiraAudienciaService;
use App\Modules\Comunicacao\Services\EsteiraComunicacaoService;

class ProcessarGatilhosTemporaisAutomacao extends Command
{
    protected $signature = 'automacoes:processar-gatilhos-temporais';
    protected $description = 'Processa gatilhos de N dias para o fim da inscrição e abandono de formulário (Automações e Esteiras).';

    public function handle(): void
    {
        $this->processarFimProcessoInscricao();
        $this->processarAbandonoInscricao();
        $this->processarAbandonoFormularioPublico();
    }

    /**
     * 1. GATILHO: Quando faltar N dias para o fim do processo de inscrição (inscricao.fim_proximo)
     */
    private function processarFimProcessoInscricao(): void
    {
        $regras   = Automacao::with('template')->where('evento_gatilho', 'inscricao.fim_proximo')->where('status', true)->get();
        $esteiras = $this->buscarEsteirasAtivasPorEvento('inscricao.fim_proximo');

        if ($regras->isEmpty() && $esteiras->isEmpty()) {
            return;
        }

        $hoje         = now()->startOfDay();
        $ciclosAtivos = Ciclo::where('status', true)->whereNotNull('data_fim')->get();
        if ($ciclosAtivos->isEmpty()) {
            return;
        }

        $diasNecessarios = [];
        foreach ($regras as $r) {
            if ($r->template) {
                $diasNecessarios[max(1, (int) ($r->parametro_dias ?: 3))] = true;
            }
        }
        foreach ($esteiras as $e) {
            $diasNecessarios[max(1, (int) ($e->parametro_dias ?: 3))] = true;
        }

        foreach ($ciclosAtivos as $ciclo) {
            $diasRestantes = (int) $hoje->diffInDays($ciclo->data_fim->copy()->startOfDay(), false);
            if (!isset($diasNecessarios[$diasRestantes])) {
                continue;
            }

            $inscricoes = $this->queryInscricoesIncompletas($ciclo->id)->get();
            if ($inscricoes->isEmpty()) {
                continue;
            }

            $inscIds    = $inscricoes->pluck('id')->all();
            $extrasBase = [
                'dias_restantes'     => (string) $diasRestantes,
                'data_fim_inscricao' => $ciclo->data_fim->format('d/m/Y'),
            ];

            // 1A. Automações simples
            foreach ($regras as $regra) {
                if (!$regra->template || max(1, (int) ($regra->parametro_dias ?: 3)) !== $diasRestantes) {
                    continue;
                }

                $gatilhoEspecifico = "inscricao.fim_proximo.{$diasRestantes}d";
                $canalRegra        = $regra->canal_disparo ?: ($regra->template->canal ?? 'email');
                $jaEnviadosMap     = $this->carregarMapaJaEnviadosPorInscricao($inscIds, (int) $regra->template_id, $gatilhoEspecifico);
                $regrasDinamicas   = $this->resolverRegrasDinamicasAutomacao($regra);

                foreach ($inscricoes as $insc) {
                    if ($this->jaRecebeuTodosCanais($jaEnviadosMap[$insc->id] ?? null, $canalRegra)) {
                        continue;
                    }

                    $this->despacharAutomacaoParaInscricao($regra, $insc, $extrasBase, $gatilhoEspecifico, $canalRegra, $regrasDinamicas);
                }
            }

            // 1B. Esteiras de Comunicação vinculadas a inscricao.fim_proximo
            foreach ($esteiras as $esteira) {
                if (max(1, (int) ($esteira->parametro_dias ?: 3)) !== $diasRestantes) {
                    continue;
                }
                if ($esteira->ciclo_id && (int) $esteira->ciclo_id !== (int) $ciclo->id) {
                    continue;
                }

                $jaProcessadosSet = $this->carregarSetEsteiraProcessados($esteira);

                foreach ($inscricoes as $insc) {
                    EsteiraComunicacaoService::dispararEsteiraPorEvento(
                        esteira: $esteira,
                        destinatario: $insc,
                        dadosExtras: $extrasBase,
                        jaProcessadosSet: $jaProcessadosSet
                    );
                }
            }
        }
    }

    /**
     * 2. GATILHO: Abandono de Preenchimento de Inscrição (inscricao.abandono)
     * Somente quando TODAS as fases do ciclo já estiverem liberadas e o candidato não finalizou.
     */
    private function processarAbandonoInscricao(): void
    {
        $regras   = Automacao::with('template')->where('evento_gatilho', 'inscricao.abandono')->where('status', true)->get();
        $esteiras = $this->buscarEsteirasAtivasPorEvento('inscricao.abandono');

        if ($regras->isEmpty() && $esteiras->isEmpty()) {
            return;
        }

        $agora        = now();
        $ciclosAtivos = Ciclo::where('status', true)
            ->where('data_inicio', '<=', $agora)
            ->where('data_fim', '>=', $agora)
            ->get();

        foreach ($ciclosAtivos as $ciclo) {
            $temFaseBloqueadaFutura = FormularioFase::where('ciclo_id', $ciclo->id)
                ->where('data_liberacao', '>', $agora)
                ->exists();

            if ($temFaseBloqueadaFutura) {
                continue;
            }

            $cachePorDias     = [];
            $obterAbandonadas = function (int $dias) use ($ciclo, $agora, &$cachePorDias): Collection {
                if (!isset($cachePorDias[$dias])) {
                    $cachePorDias[$dias] = $this->queryInscricoesIncompletas($ciclo->id)
                        ->where('updated_at', '<=', $agora->copy()->subDays($dias))
                        ->get();
                }

                return $cachePorDias[$dias];
            };

            // 2A. Automações simples
            foreach ($regras as $regra) {
                if (!$regra->template) {
                    continue;
                }

                $diasInatividade = max(1, (int) ($regra->parametro_dias ?: 1));
                $abandonadas     = $obterAbandonadas($diasInatividade);
                if ($abandonadas->isEmpty()) {
                    continue;
                }

                $canalRegra      = $regra->canal_disparo ?: ($regra->template->canal ?? 'email');
                $jaEnviadosMap   = $this->carregarMapaJaEnviadosPorInscricao($abandonadas->pluck('id')->all(), (int) $regra->template_id, 'inscricao.abandono');
                $regrasDinamicas = $this->resolverRegrasDinamicasAutomacao($regra);
                $extras          = ['dias_inativo' => (string) $diasInatividade];

                foreach ($abandonadas as $insc) {
                    if ($this->jaRecebeuTodosCanais($jaEnviadosMap[$insc->id] ?? null, $canalRegra)) {
                        continue;
                    }

                    $this->despacharAutomacaoParaInscricao($regra, $insc, $extras, 'inscricao.abandono', $canalRegra, $regrasDinamicas);
                }
            }

            // 2B. Esteiras de Comunicação vinculadas a inscricao.abandono
            foreach ($esteiras as $esteira) {
                if ($esteira->ciclo_id && (int) $esteira->ciclo_id !== (int) $ciclo->id) {
                    continue;
                }

                $diasInatividade = max(1, (int) ($esteira->parametro_dias ?: 1));
                $abandonadas     = $obterAbandonadas($diasInatividade);
                if ($abandonadas->isEmpty()) {
                    continue;
                }

                $jaProcessadosSet = $this->carregarSetEsteiraProcessados($esteira);
                $extras           = ['dias_inativo' => (string) $diasInatividade];

                foreach ($abandonadas as $insc) {
                    EsteiraComunicacaoService::dispararEsteiraPorEvento(
                        esteira: $esteira,
                        destinatario: $insc,
                        dadosExtras: $extras,
                        jaProcessadosSet: $jaProcessadosSet
                    );
                }
            }
        }
    }

    /**
     * 3. GATILHO: Abandono de Preenchimento de Formulário Público (formulario.abandono)
     * Somente quando TODAS as fases do formulário já estiverem liberadas e o participante não finalizou.
     */
    private function processarAbandonoFormularioPublico(): void
    {
        $regras   = Automacao::with('template')->where('evento_gatilho', 'formulario.abandono')->where('status', true)->get();
        $esteiras = $this->buscarEsteirasAtivasPorEvento('formulario.abandono');

        if ($regras->isEmpty() && $esteiras->isEmpty()) {
            return;
        }

        $agora             = now();
        $formulariosAtivos = Formulario::where('status', true)->get();
        $temLegado         = ComunicacaoSchemaService::temColuna('inscricoes', 'legado');

        foreach ($formulariosAtivos as $form) {
            $temFaseBloqueadaFutura = FormularioFase::where('formulario_id', $form->id)
                ->where('data_liberacao', '>', $agora)
                ->exists();

            if ($temFaseBloqueadaFutura) {
                continue;
            }

            $totalEtapasForm = max(1, (int) (CampoFormulario::where('formulario_id', $form->id)
                ->where('tipo', '!=', 'config')
                ->max('etapa') ?? 1));

            if ($totalEtapasForm <= 1) {
                continue;
            }

            $camposEmail = CampoFormulario::where('formulario_id', $form->id)
                ->where('subtipo', 'email')
                ->pluck('name')
                ->all();

            $camposTel = CampoFormulario::where('formulario_id', $form->id)
                ->where(function ($q) {
                    $q->whereIn('subtipo', ['telefone', 'celular', 'whatsapp', 'phone', 'tel'])
                      ->orWhere('tipo', 'tel');
                })
                ->pluck('name')
                ->all();

            $cacheRespostasPorDias = [];
            $obterRespostas        = function (int $dias) use ($form, $totalEtapasForm, $agora, $camposEmail, $camposTel, $temLegado, &$cacheRespostasPorDias): array {
                if (isset($cacheRespostasPorDias[$dias])) {
                    return $cacheRespostasPorDias[$dias];
                }

                $respostas = RespostaFormulario::where('formulario_id', $form->id)
                    ->where('etapa_parada', '<', $totalEtapasForm)
                    ->where('updated_at', '<=', $agora->copy()->subDays($dias))
                    ->get();

                $preparadas   = [];
                $emailsUnicos = [];

                foreach ($respostas as $resp) {
                    $resp->setRelation('formulario', $form);

                    $dadosResp = is_array($resp->respostas)
                        ? $resp->respostas
                        : (json_decode((string) ($resp->respostas ?? '{}'), true) ?: []);

                    $email = CanalDisparoService::normalizarEmail($dadosResp['_email_coletado'] ?? null);
                    if ($email === '') {
                        foreach ($camposEmail as $cName) {
                            $cand = CanalDisparoService::normalizarEmail($dadosResp[$cName] ?? null);
                            if ($cand !== '') {
                                $email = $cand;
                                break;
                            }
                        }
                    }

                    $celular = EsteiraAudienciaService::extrairTelefoneDeRespostas($dadosResp, $camposTel);
                    if ($email === '' && $celular === '') {
                        continue;
                    }

                    if ($email !== '') {
                        $emailsUnicos[$email] = true;
                    }

                    $preparadas[] = [
                        'resp'       => $resp,
                        'dados_resp' => $dadosResp,
                        'email'      => $email,
                        'celular'    => $celular,
                        'nome'       => $dadosResp['nome'] ?? $dadosResp['nome_completo'] ?? 'Participante',
                        'gatilho'    => "formulario.abandono.{$form->id}.resp.{$resp->id}",
                    ];
                }

                // Pré-carrega inscrições relacionadas por e-mail em 1 única query (elimina N+1)
                $inscPorEmail = [];
                if (!empty($emailsUnicos)) {
                    $listaEmails  = array_keys($emailsUnicos);
                    $placeholders = implode(',', array_fill(0, count($listaEmails), '?'));

                    $qInsc = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                        ->whereRaw("LOWER(email) IN ({$placeholders})", $listaEmails);

                    if ($temLegado) {
                        $qInsc->where(fn($q) => $q->where('legado', false)->orWhereNull('legado'));
                    }

                    foreach ($qInsc->orderByDesc('id')->get() as $insc) {
                        $k = CanalDisparoService::normalizarEmail($insc->email);
                        if ($k !== '' && !isset($inscPorEmail[$k])) {
                            $inscPorEmail[$k] = $insc;
                        }
                    }
                }

                foreach ($preparadas as &$p) {
                    $p['inscricao'] = $p['email'] !== '' ? ($inscPorEmail[$p['email']] ?? null) : null;
                }
                unset($p);

                return $cacheRespostasPorDias[$dias] = $preparadas;
            };

            // 3A. Automações simples
            foreach ($regras as $regra) {
                if (!$regra->template) {
                    continue;
                }

                $diasInatividade = max(1, (int) ($regra->parametro_dias ?: 1));
                $lista           = $obterRespostas($diasInatividade);
                if (empty($lista)) {
                    continue;
                }

                $canalRegra      = $regra->canal_disparo ?: ($regra->template->canal ?? 'email');
                $gatilhosLote    = array_column($lista, 'gatilho');
                $jaEnviadosMap   = $this->carregarMapaJaEnviadosPorGatilhos($gatilhosLote, (int) $regra->template_id);
                $regrasDinamicas = $this->resolverRegrasDinamicasAutomacao($regra);

                foreach ($lista as $item) {
                    if ($this->jaRecebeuTodosCanais($jaEnviadosMap[$item['gatilho']] ?? null, $canalRegra)) {
                        continue;
                    }

                    $extras = array_merge($item['dados_resp'], [
                        'nome'              => $item['nome'],
                        'email'             => $item['email'],
                        'celular'           => $item['celular'],
                        'telefone'          => $item['celular'],
                        'dias_inativo'      => (string) $diasInatividade,
                        'titulo_formulario' => $form->titulo,
                        'url_formulario'    => url('/f/' . $form->slug),
                    ]);

                    if (!empty($regrasDinamicas)) {
                        $extras['regras_dinamicas'] = $regrasDinamicas;
                    }

                    DispararAutomacaoJob::dispatch(
                        $regra->template,
                        (string) $item['email'],
                        $item['inscricao'],
                        $extras,
                        $item['gatilho'],
                        $canalRegra,
                        false
                    );
                }
            }

            // 3B. Esteiras de Comunicação vinculadas a formulario.abandono
            foreach ($esteiras as $esteira) {
                if ($esteira->formulario_id && (int) $esteira->formulario_id !== (int) $form->id) {
                    continue;
                }

                $diasInatividade = max(1, (int) ($esteira->parametro_dias ?: 1));
                $lista           = $obterRespostas($diasInatividade);
                if (empty($lista)) {
                    continue;
                }

                $jaProcessadosSet = $this->carregarSetEsteiraProcessados($esteira);

                foreach ($lista as $item) {
                    $extras = array_merge($item['dados_resp'], [
                        'nome'              => $item['nome'],
                        'email'             => $item['email'],
                        'celular'           => $item['celular'],
                        'telefone'          => $item['celular'],
                        'dias_inativo'      => (string) $diasInatividade,
                        'titulo_formulario' => $form->titulo,
                        'url_formulario'    => url('/f/' . $form->slug),
                    ]);

                    EsteiraComunicacaoService::dispararEsteiraPorEvento(
                        esteira: $esteira,
                        destinatario: $item['resp'],
                        dadosExtras: $extras,
                        jaProcessadosSet: $jaProcessadosSet
                    );
                }
            }
        }
    }

    // =========================================================================
    // AUXILIARES OTIMIZADOS (ZERO N+1 E FILTRO LEGADO)
    // =========================================================================

    private function buscarEsteirasAtivasPorEvento(string $eventoGatilho): Collection
    {
        if (!ComunicacaoSchemaService::temColuna('comunicacao_esteiras', 'evento_gatilho')) {
            return collect();
        }

        return EsteiraComunicacao::with(['etapas.template', 'ciclo', 'formulario'])
            ->where('status', true)
            ->where('evento_gatilho', $eventoGatilho)
            ->get();
    }

    private function queryInscricoesIncompletas(int $cicloId)
    {
        $query = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
            ->where('ciclo_id', $cicloId)
            ->whereNotIn('etapa_atual', [99, 100]);

        if (ComunicacaoSchemaService::temColuna('inscricoes', 'legado')) {
            $query->where(fn($q) => $q->where('legado', false)->orWhereNull('legado'));
        }

        return $query;
    }

    private function despacharAutomacaoParaInscricao(
        Automacao $regra,
        Inscricao $insc,
        array $extrasBase,
        string $gatilhoDisparo,
        string $canalRegra,
        array $regrasDinamicas
    ): void {
        $extras = $extrasBase;

        if (!empty($regrasDinamicas)) {
            $extras['regras_dinamicas'] = $regrasDinamicas;
        }

        if ($regra->tipo_acao === 'criar_aluno_enviar_email') {
            $extras = array_merge($extras, CanalDisparoService::garantirAcessoEstudante($insc));
        }

        DispararAutomacaoJob::dispatch(
            $regra->template,
            (string) $insc->email,
            $insc,
            $extras,
            $gatilhoDisparo,
            $canalRegra,
            false
        );
    }

    private function resolverRegrasDinamicasAutomacao(Automacao $regra): array
    {
        if (ComunicacaoSchemaService::temColuna('automacoes', 'condicoes') && !empty($regra->condicoes)) {
            $cond = is_array($regra->condicoes)
                ? $regra->condicoes
                : (json_decode((string) $regra->condicoes, true) ?: []);
            if (!empty($cond)) {
                return array_values($cond);
            }
        }

        if ($regra->template) {
            $cfgSuri = is_array($regra->template->configuracoes_suri)
                ? $regra->template->configuracoes_suri
                : (json_decode((string) ($regra->template->configuracoes_suri ?? '{}'), true) ?: []);

            return array_values((array) ($cfgSuri['regras_dinamicas_gatilho'][$regra->evento_gatilho] ?? []));
        }

        return [];
    }

    /**
     * Carrega em 1 query quem já recebeu (e em quais canais) para evitar reenfileiramento horário.
     *
     * @return array<int, array{email: bool, whatsapp: bool}>
     */
    private function carregarMapaJaEnviadosPorInscricao(array $inscIds, int $templateId, string $gatilho): array
    {
        if (empty($inscIds)) {
            return [];
        }

        $temCanal = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');
        $cols     = ['id', 'inscricao_id', 'template_nome', 'assunto'];
        if ($temCanal) {
            $cols[] = 'canal';
        }

        $logs = ComunicacaoLog::query()
            ->whereIn('status', ['enviado', 'entregue', 'lido', 'pendente'])
            ->whereIn('inscricao_id', $inscIds)
            ->where('template_id', $templateId)
            ->where('gatilho', $gatilho)
            ->get($cols);

        $mapa = [];
        foreach ($logs as $log) {
            $id = (int) $log->inscricao_id;
            if (!isset($mapa[$id])) {
                $mapa[$id] = ['email' => false, 'whatsapp' => false];
            }
            if (CanalDisparoService::isLogWhatsapp($log)) {
                $mapa[$id]['whatsapp'] = true;
            } else {
                $mapa[$id]['email'] = true;
            }
        }

        return $mapa;
    }

    /**
     * @return array<string, array{email: bool, whatsapp: bool}>
     */
    private function carregarMapaJaEnviadosPorGatilhos(array $gatilhos, int $templateId): array
    {
        if (empty($gatilhos)) {
            return [];
        }

        $temCanal = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');
        $cols     = ['id', 'gatilho', 'template_nome', 'assunto'];
        if ($temCanal) {
            $cols[] = 'canal';
        }

        $mapa = [];
        foreach (array_chunk(array_values(array_unique($gatilhos)), 300) as $chunk) {
            $logs = ComunicacaoLog::query()
                ->whereIn('status', ['enviado', 'entregue', 'lido', 'pendente'])
                ->where('template_id', $templateId)
                ->whereIn('gatilho', $chunk)
                ->get($cols);

            foreach ($logs as $log) {
                $g = (string) $log->gatilho;
                if (!isset($mapa[$g])) {
                    $mapa[$g] = ['email' => false, 'whatsapp' => false];
                }
                if (CanalDisparoService::isLogWhatsapp($log)) {
                    $mapa[$g]['whatsapp'] = true;
                } else {
                    $mapa[$g]['email'] = true;
                }
            }
        }

        return $mapa;
    }

    private function jaRecebeuTodosCanais(?array $info, string $canalRegra): bool
    {
        if (!$info) {
            return false;
        }

        return match ($canalRegra) {
            'whatsapp' => (bool) ($info['whatsapp'] ?? false),
            'ambos'    => (bool) ($info['email'] ?? false) && (bool) ($info['whatsapp'] ?? false),
            default    => (bool) ($info['email'] ?? false),
        };
    }

    /**
     * Pré-carrega o set de destinatários que já receberam a 1ª etapa da esteira (1 query).
     * Retorna null quando a esteira está com 'ignorar_antispam' ativo.
     *
     * @return array<string, true>|null
     */
    private function carregarSetEsteiraProcessados(EsteiraComunicacao $esteira): ?array
    {
        $cond = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        if (!empty($cond['ignorar_antispam'])) {
            return null;
        }

        $primeiraEtapa = $esteira->etapas->sortBy('ordem')->first();
        if (!$primeiraEtapa) {
            return [];
        }

        $set = [];
        foreach (
            EsteiraDisparo::where('esteira_id', $esteira->id)
                ->where('etapa_id', $primeiraEtapa->id)
                ->get(['destinatario_email', 'entidade_id']) as $reg
        ) {
            $set[strtolower(trim((string) $reg->destinatario_email)) . '|' . (int) $reg->entidade_id] = true;
        }

        return $set;
    }
}