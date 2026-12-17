<?php

namespace App\Modules\Comunicacao\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLogEvento;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Services\CatalogoGatilhosService;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Modules\Comunicacao\Services\EsteiraComunicacaoService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Traits\ValidaAcesso;

#[Layout('components.layouts.app')]
#[Title('Dashboard de Comunicação')]
class ComunicacaoDashboard extends Component
{
    use ValidaAcesso;

    public string $periodoRapido = 'semana'; // 'hoje', 'semana', 'mes', 'trimestre', 'custom'
    public string $dataInicio = '';
    public string $dataFim = '';
    public string $filtroCanal = 'todos'; // 'todos', 'email', 'whatsapp'

    public bool $carregando = true;

    public array $kpis = [
        'total_disparos'           => 0,
        'emails_enviados'          => 0,
        'emails_abertos_unicos'    => 0,
        'emails_aberturas_total'   => 0,
        'taxa_abertura'            => 0,
        'emails_com_links'         => 0,
        'emails_clicados_unicos'   => 0,
        'links_cliques_total'      => 0,
        'taxa_cliques_sobre_links' => 0,
        'whatsapp_enviados'        => 0,
        'whatsapp_entregues_lidos' => 0,
        'whatsapp_lidos'           => 0,
        'taxa_whatsapp_entrega'    => 0,
        'esteiras_ativas'          => 0,
        'automacoes_ativas'        => 0,
    ];

    public array $graficoDisparosDia = [];
    public array $graficoFunilEmail = [];
    public array $graficoRelacaoLinks = [];
    public array $graficoCanais = [];
    public array $graficoTopTemplates = [];
    public array $graficoEsteiras = [];

    public array $graficoDetalhado = [];
    public string $tituloDetalhado = '';

    public array $esteirasEmAndamento = [];
    public array $topLinksClicados = [];

    public function mount(): void
    {
        $this->autorizarTela('comunicacao.dashboard.visualizar', 'dashboard de comunicação');
        $this->aplicarPeriodoRapido('semana', false);
        $this->inicializarEstruturaGraficos();
    }

    private function inicializarEstruturaGraficos(): void
    {
        $vazio = ['title' => 'Carregando...', 'type' => 'bar', 'height' => 340, 'series' => [], 'labels' => []];
        $this->graficoDisparosDia  = $vazio;
        $this->graficoFunilEmail   = $vazio;
        $this->graficoRelacaoLinks = $vazio;
        $this->graficoCanais       = $vazio;
        $this->graficoTopTemplates = $vazio;
        $this->graficoEsteiras     = $vazio;
    }

    public function updatedPeriodoRapido(string $valor): void
    {
        if ($valor !== 'custom') {
            $this->aplicarPeriodoRapido($valor, true);
        }
    }

    public function updatedDataInicio(): void
    {
        $this->periodoRapido = 'custom';
        $this->atualizarManualmente();
    }

    public function updatedDataFim(): void
    {
        $this->periodoRapido = 'custom';
        $this->atualizarManualmente();
    }

    public function updatedFiltroCanal(): void
    {
        $this->atualizarManualmente();
    }

    public function aplicarPeriodoRapido(string $periodo, bool $recarregar = true): void
    {
        $this->periodoRapido = $periodo;
        $hoje                = now();

        match ($periodo) {
            'hoje' => [
                $this->dataInicio = $hoje->format('Y-m-d'),
                $this->dataFim    = $hoje->format('Y-m-d'),
            ],
            'semana' => [
                $this->dataInicio = $hoje->copy()->subDays(6)->format('Y-m-d'),
                $this->dataFim    = $hoje->format('Y-m-d'),
            ],
            'mes' => [
                $this->dataInicio = $hoje->copy()->subDays(29)->format('Y-m-d'),
                $this->dataFim    = $hoje->format('Y-m-d'),
            ],
            'trimestre' => [
                $this->dataInicio = $hoje->copy()->subDays(89)->format('Y-m-d'),
                $this->dataFim    = $hoje->format('Y-m-d'),
            ],
            default => null,
        };

        if ($recarregar) {
            $this->atualizarManualmente();
        }
    }

    private function getCacheKey(): string
    {
        return "dashboard_comunicacao_v2_{$this->dataInicio}_{$this->dataFim}_{$this->filtroCanal}";
    }

    public function atualizarManualmente(): void
    {
        if (!$this->autorizarAcao('comunicacao.dashboard.visualizar', 'atualizar métricas de comunicação')) {
            return;
        }

        $this->carregando       = true;
        $this->graficoDetalhado = [];
        Cache::forget($this->getCacheKey());
        $this->carregarDados();
    }

    public function carregarDados(): void
    {
        if (!$this->autorizarAcao('comunicacao.dashboard.visualizar', 'carregar métricas de comunicação')) {
            return;
        }

        $inicio = Carbon::parse($this->dataInicio ?: now()->subDays(6))->startOfDay();
        $fim    = Carbon::parse($this->dataFim ?: now())->endOfDay();

        if ($inicio->gt($fim)) {
            [$inicio, $fim] = [$fim->copy()->startOfDay(), $inicio->copy()->endOfDay()];
        }

        $dados = Cache::remember($this->getCacheKey(), 300, fn() => $this->processarMetricasComunicacao($inicio, $fim));

        $this->kpis                = $dados['kpis'];
        $this->graficoDisparosDia  = $dados['graficoDisparosDia'];
        $this->graficoFunilEmail   = $dados['graficoFunilEmail'];
        $this->graficoRelacaoLinks = $dados['graficoRelacaoLinks'];
        $this->graficoCanais       = $dados['graficoCanais'];
        $this->graficoTopTemplates = $dados['graficoTopTemplates'];
        $this->graficoEsteiras     = $dados['graficoEsteiras'];
        $this->esteirasEmAndamento = $dados['esteirasEmAndamento'];
        $this->topLinksClicados    = $dados['topLinksClicados'];

        $this->carregando = false;
    }

    private function expressaoCanalLogSql(): string
    {
        $temCanal = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');

        if ($temCanal) {
            return "COALESCE(NULLIF(LOWER(l.canal), ''), CASE WHEN LOWER(COALESCE(l.template_nome, '')) LIKE '%whatsapp%' OR LOWER(COALESCE(l.assunto, '')) LIKE 'whatsapp:%' THEN 'whatsapp' ELSE 'email' END)";
        }

        return "CASE WHEN LOWER(COALESCE(l.template_nome, '')) LIKE '%whatsapp%' OR LOWER(COALESCE(l.assunto, '')) LIKE 'whatsapp:%' THEN 'whatsapp' ELSE 'email' END";
    }

    /**
     * Identifica em cache os IDs de templates que possuem botões ou links clicáveis no corpo.
     *
     * @return array<int, int>
     */
    private function obterTemplateIdsComLinks(): array
    {
        return Cache::remember('com_dash_tpl_ids_com_links_v1', 300, function () {
            $ids = [];

            foreach (EmailTemplate::select(['id', 'botoes', 'corpo'])->get() as $tpl) {
                $botoes = is_array($tpl->botoes)
                    ? $tpl->botoes
                    : (json_decode((string) ($tpl->botoes ?? '[]'), true) ?: []);

                if (!empty($botoes)) {
                    $ids[] = (int) $tpl->id;
                    continue;
                }

                $corpoTpl = (string) ($tpl->corpo ?? '');
                if (
                    str_contains($corpoTpl, '{{link_') ||
                    preg_match('/<a\s+[^>]*href=["\'](?!#|mailto:|tel:)[^"\']+["\']/i', $corpoTpl)
                ) {
                    $ids[] = (int) $tpl->id;
                }
            }

            return $ids;
        });
    }

    private function processarMetricasComunicacao(Carbon $inicio, Carbon $fim): array
    {
        $temEntregueEm     = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'entregue_em');
        $temTemplateIdLog  = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'template_id');
        $canalExpr         = $this->expressaoCanalLogSql();
        $tplIdsComLinks    = $this->obterTemplateIdsComLinks();
        $tplIdExpr         = $temTemplateIdLog ? 'COALESCE(l.template_id, c.template_id)' : 'c.template_id';

        // 1. Inicializa o mapa diário do intervalo
        $periodoDias = CarbonPeriod::create($inicio->copy()->startOfDay(), '1 day', $fim->copy()->startOfDay());
        $mapaDias    = [];
        foreach ($periodoDias as $dt) {
            $mapaDias[$dt->format('Y-m-d')] = [
                'label'    => $dt->format('d/m'),
                'email'    => 0,
                'whatsapp' => 0,
                'abertos'  => 0,
                'cliques'  => 0,
            ];
        }

        $emailsEnviados         = 0;
        $emailsAbertosUnicos    = 0;
        $emailsAberturasTotal   = 0;
        $emailsComLinks         = 0;
        $emailsClicadosUnicos   = 0;
        $linksCliquesTotal      = 0;
        $whatsappEnviados       = 0;
        $whatsappEntreguesLidos = 0;
        $whatsappLidos          = 0;
        $errosTotal             = 0;
        $contagemPorTemplate    = [];

        // 2. Agregação 100% SQL em comunicacao_logs agrupada por dia (zero HTML em PHP)
        if (ComunicacaoSchemaService::temTabela('comunicacao_logs')) {
            $emailCond      = "({$canalExpr}) = 'email'";
            $wppCond        = "({$canalExpr}) = 'whatsapp'";
            $wppLidoCond    = "{$wppCond} AND (l.status = 'lido' OR COALESCE(l.aberturas_count, 0) > 0 OR l.aberto_em IS NOT NULL)";
            $wppEntregCond  = "({$wppLidoCond}) OR ({$wppCond} AND (l.status = 'entregue'" . ($temEntregueEm ? ' OR l.entregue_em IS NOT NULL' : '') . '))';
            $emAbertoCond   = "{$emailCond} AND (COALESCE(l.aberturas_count, 0) > 0 OR l.aberto_em IS NOT NULL)";
            $emClicadoCond  = "{$emailCond} AND (COALESCE(l.cliques_count, 0) > 0 OR l.clicado_em IS NOT NULL)";
            $tplLinkSql     = !empty($tplIdsComLinks) ? "OR {$tplIdExpr} IN (" . implode(',', $tplIdsComLinks) . ')' : '';
            $emComLinkCond  = "{$emailCond} AND (COALESCE(l.cliques_count, 0) > 0 OR l.clicado_em IS NOT NULL {$tplLinkSql} OR POSITION('/email/t/c/' IN COALESCE(l.corpo, '')) > 0)";
            $aberturasVal   = 'GREATEST(COALESCE(l.aberturas_count, 0), CASE WHEN l.aberto_em IS NOT NULL THEN 1 ELSE 0 END)';
            $cliquesVal     = 'GREATEST(COALESCE(l.cliques_count, 0), CASE WHEN l.clicado_em IS NOT NULL THEN 1 ELSE 0 END)';

            $queryLogsDia = DB::table('comunicacao_logs as l')
                ->leftJoin('comunicados as c', 'c.id', '=', 'l.comunicado_id')
                ->whereBetween('l.created_at', [$inicio, $fim]);

            if ($this->filtroCanal === 'email') {
                $queryLogsDia->whereRaw($emailCond);
            } elseif ($this->filtroCanal === 'whatsapp') {
                $queryLogsDia->whereRaw($wppCond);
            }

            $rowsDias = $queryLogsDia
                ->selectRaw("
                    TO_CHAR(l.created_at, 'YYYY-MM-DD') AS dia,
                    COUNT(*) FILTER (WHERE {$emailCond}) AS emails_enviados,
                    COUNT(*) FILTER (WHERE {$emAbertoCond}) AS emails_abertos_unicos,
                    COALESCE(SUM({$aberturasVal}) FILTER (WHERE {$emAbertoCond}), 0) AS emails_aberturas_total,
                    COUNT(*) FILTER (WHERE {$emComLinkCond}) AS emails_com_links,
                    COUNT(*) FILTER (WHERE {$emClicadoCond}) AS emails_clicados_unicos,
                    COALESCE(SUM({$cliquesVal}) FILTER (WHERE {$emClicadoCond}), 0) AS links_cliques_total,
                    COUNT(*) FILTER (WHERE {$wppCond}) AS whatsapp_enviados,
                    COUNT(*) FILTER (WHERE {$wppEntregCond}) AS whatsapp_entregues_lidos,
                    COUNT(*) FILTER (WHERE {$wppLidoCond}) AS whatsapp_lidos,
                    COUNT(*) FILTER (WHERE l.status = 'erro') AS erros_total
                ")
                ->groupByRaw("TO_CHAR(l.created_at, 'YYYY-MM-DD')")
                ->get();

            foreach ($rowsDias as $r) {
                $emailsEnviados         += (int) $r->emails_enviados;
                $emailsAbertosUnicos    += (int) $r->emails_abertos_unicos;
                $emailsAberturasTotal   += (int) $r->emails_aberturas_total;
                $emailsComLinks         += (int) $r->emails_com_links;
                $emailsClicadosUnicos   += (int) $r->emails_clicados_unicos;
                $linksCliquesTotal      += (int) $r->links_cliques_total;
                $whatsappEnviados       += (int) $r->whatsapp_enviados;
                $whatsappEntreguesLidos += (int) $r->whatsapp_entregues_lidos;
                $whatsappLidos          += (int) $r->whatsapp_lidos;
                $errosTotal             += (int) $r->erros_total;

                if (isset($mapaDias[$r->dia])) {
                    $mapaDias[$r->dia]['email']    += (int) $r->emails_enviados;
                    $mapaDias[$r->dia]['whatsapp'] += (int) $r->whatsapp_enviados;
                    $mapaDias[$r->dia]['abertos']  += (int) $r->emails_abertos_unicos;
                    $mapaDias[$r->dia]['cliques']  += (int) $r->links_cliques_total;
                }
            }

            // 2.1. Top Templates via GROUP BY SQL
            $nomeTplExpr = "COALESCE(NULLIF(t.nome, ''), NULLIF(l.template_nome, ''), 'Template #' || COALESCE(({$tplIdExpr})::text, 'Avulso'))";

            $queryTopTpl = DB::table('comunicacao_logs as l')
                ->leftJoin('comunicados as c', 'c.id', '=', 'l.comunicado_id')
                ->leftJoin('email_templates as t', 't.id', '=', DB::raw($tplIdExpr))
                ->whereBetween('l.created_at', [$inicio, $fim]);

            if ($this->filtroCanal === 'email') {
                $queryTopTpl->whereRaw($emailCond);
            } elseif ($this->filtroCanal === 'whatsapp') {
                $queryTopTpl->whereRaw($wppCond);
            }

            $rowsTopTpl = $queryTopTpl
                ->selectRaw("{$nomeTplExpr} AS nome_tpl, COUNT(*) AS total")
                ->groupByRaw($nomeTplExpr)
                ->orderByDesc('total')
                ->limit(10)
                ->get();

            foreach ($rowsTopTpl as $rt) {
                $contagemPorTemplate[$rt->nome_tpl] = ($contagemPorTemplate[$rt->nome_tpl] ?? 0) + (int) $rt->total;
            }
        }

        // 3. Fallback SQL para comunicados legados sem registros filhos em comunicacao_logs
        if (ComunicacaoSchemaService::temTabela('comunicados')) {
            $canalComExpr = "CASE WHEN LOWER(COALESCE(t.canal, 'email')) = 'whatsapp' THEN 'whatsapp' ELSE 'email' END";
            $emComCond    = "({$canalComExpr}) = 'email'";
            $wppComCond   = "({$canalComExpr}) = 'whatsapp'";
            $linkComSql   = !empty($tplIdsComLinks) ? "OR c.template_id IN (" . implode(',', $tplIdsComLinks) . ')' : '';

            $queryOrfaos = DB::table('comunicados as c')
                ->leftJoin('email_templates as t', 't.id', '=', 'c.template_id')
                ->whereBetween('c.created_at', [$inicio, $fim])
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('comunicacao_logs as l')
                        ->whereColumn('l.comunicado_id', 'c.id');
                });

            if ($this->filtroCanal === 'email') {
                $queryOrfaos->whereRaw($emComCond);
            } elseif ($this->filtroCanal === 'whatsapp') {
                $queryOrfaos->whereRaw($wppComCond);
            }

            $orfaosDia = (clone $queryOrfaos)
                ->selectRaw("
                    TO_CHAR(c.created_at, 'YYYY-MM-DD') AS dia,
                    COUNT(*) FILTER (WHERE {$emComCond}) AS emails_enviados,
                    COUNT(*) FILTER (WHERE {$emComCond} AND (COALESCE(c.aberturas_count, 0) > 0 OR c.aberto_em IS NOT NULL)) AS emails_abertos_unicos,
                    COALESCE(SUM(GREATEST(COALESCE(c.aberturas_count, 0), CASE WHEN c.aberto_em IS NOT NULL THEN 1 ELSE 0 END)) FILTER (WHERE {$emComCond} AND (COALESCE(c.aberturas_count, 0) > 0 OR c.aberto_em IS NOT NULL)), 0) AS emails_aberturas_total,
                    COUNT(*) FILTER (WHERE {$emComCond} AND (COALESCE(c.cliques_count, 0) > 0 OR c.clicado_em IS NOT NULL {$linkComSql})) AS emails_com_links,
                    COUNT(*) FILTER (WHERE {$emComCond} AND (COALESCE(c.cliques_count, 0) > 0 OR c.clicado_em IS NOT NULL)) AS emails_clicados_unicos,
                    COALESCE(SUM(GREATEST(COALESCE(c.cliques_count, 0), CASE WHEN c.clicado_em IS NOT NULL THEN 1 ELSE 0 END)) FILTER (WHERE {$emComCond} AND (COALESCE(c.cliques_count, 0) > 0 OR c.clicado_em IS NOT NULL)), 0) AS links_cliques_total,
                    COUNT(*) FILTER (WHERE {$wppComCond}) AS whatsapp_enviados,
                    COUNT(*) FILTER (WHERE {$wppComCond} AND (COALESCE(c.aberturas_count, 0) > 0 OR c.aberto_em IS NOT NULL)) AS whatsapp_lidos,
                    COUNT(*) FILTER (WHERE c.status = 'erro') AS erros_total
                ")
                ->groupByRaw("TO_CHAR(c.created_at, 'YYYY-MM-DD')")
                ->get();

            foreach ($orfaosDia as $r) {
                $emailsEnviados         += (int) $r->emails_enviados;
                $emailsAbertosUnicos    += (int) $r->emails_abertos_unicos;
                $emailsAberturasTotal   += (int) $r->emails_aberturas_total;
                $emailsComLinks         += (int) $r->emails_com_links;
                $emailsClicadosUnicos   += (int) $r->emails_clicados_unicos;
                $linksCliquesTotal      += (int) $r->links_cliques_total;
                $whatsappEnviados       += (int) $r->whatsapp_enviados;
                $whatsappEntreguesLidos += (int) $r->whatsapp_lidos;
                $whatsappLidos          += (int) $r->whatsapp_lidos;
                $errosTotal             += (int) $r->erros_total;

                if (isset($mapaDias[$r->dia])) {
                    $mapaDias[$r->dia]['email']    += (int) $r->emails_enviados;
                    $mapaDias[$r->dia]['whatsapp'] += (int) $r->whatsapp_enviados;
                    $mapaDias[$r->dia]['abertos']  += (int) $r->emails_abertos_unicos;
                    $mapaDias[$r->dia]['cliques']  += (int) $r->links_cliques_total;
                }
            }

            if ($orfaosDia->isNotEmpty()) {
                $nomeOrfExpr = "COALESCE(NULLIF(t.nome, ''), 'Template #' || COALESCE(c.template_id::text, 'Avulso'))";
                $orfaosTpl   = (clone $queryOrfaos)
                    ->selectRaw("{$nomeOrfExpr} AS nome_tpl, COUNT(*) AS total")
                    ->groupByRaw($nomeOrfExpr)
                    ->orderByDesc('total')
                    ->limit(8)
                    ->get();

                foreach ($orfaosTpl as $rt) {
                    $contagemPorTemplate[$rt->nome_tpl] = ($contagemPorTemplate[$rt->nome_tpl] ?? 0) + (int) $rt->total;
                }
            }
        }

        $totalDisparos         = $emailsEnviados + $whatsappEnviados;
        $taxaAbertura          = $emailsEnviados > 0 ? round(($emailsAbertosUnicos / $emailsEnviados) * 100, 1) : 0;
        $taxaCliquesSobreLinks = $emailsComLinks > 0 ? round(($emailsClicadosUnicos / $emailsComLinks) * 100, 1) : 0;

        // 4. Top Links Internos Clicados no Período
        $topLinksClicados = [];
        if (ComunicacaoSchemaService::temTabela('comunicacao_log_eventos')) {
            $topLinksClicados = ComunicacaoLogEvento::where('tipo', 'clique')
                ->whereBetween('created_at', [$inicio, $fim])
                ->select(
                    DB::raw("COALESCE(NULLIF(texto_link, ''), 'Link / Botão') as label"),
                    'url_destino',
                    DB::raw('COUNT(*) as total_cliques')
                )
                ->groupBy('label', 'url_destino')
                ->orderByDesc('total_cliques')
                ->limit(8)
                ->get()
                ->toArray();
        }

        // 5. Esteiras de Automação em Lote (ZERO N+1)
        $esteirasAtivasList = [];
        $labelsEsteiras     = [];
        $serieEsteiraEnv    = [];
        $serieEsteiraPoup   = [];

        if (ComunicacaoSchemaService::temTabela('comunicacao_esteiras')) {
            $esteirasModels = EsteiraComunicacao::with([
                    'etapas:id,esteira_id,ordem,nome,canal_disparo,template_id,tipo_agendamento,data_disparo',
                    'etapas.template:id,canal',
                    'ciclo:id,nome',
                    'formulario:id,titulo',
                ])
                ->orderByDesc('status')
                ->orderByDesc('id')
                ->get();

            $progressoEmLote = EsteiraComunicacaoService::obterResumoProgressoEmLote($esteirasModels);
            $gatilhosLabels  = CatalogoGatilhosService::listarFlat();

            // 1 única query agrupada para todos os disparos de todas as esteiras e etapas
            $contagensEsteiras = DB::table('comunicacao_esteira_disparos')
                ->selectRaw("
                    esteira_id,
                    etapa_id,
                    COUNT(*) FILTER (WHERE status = 'enviado') AS enviados,
                    COUNT(*) FILTER (WHERE status <> 'enviado') AS poupados
                ")
                ->groupBy('esteira_id', 'etapa_id')
                ->get();

            $totaisEsteira = [];
            $totaisEtapa   = [];
            foreach ($contagensEsteiras as $row) {
                $eId  = (int) $row->esteira_id;
                $etId = (int) $row->etapa_id;
                $totaisEsteira[$eId]['enviados'] = ($totaisEsteira[$eId]['enviados'] ?? 0) + (int) $row->enviados;
                $totaisEsteira[$eId]['poupados'] = ($totaisEsteira[$eId]['poupados'] ?? 0) + (int) $row->poupados;
                $totaisEtapa[$eId][$etId]        = (int) $row->enviados;
            }

            foreach ($esteirasModels as $est) {
                $eId         = (int) $est->id;
                $enviadosEst = $totaisEsteira[$eId]['enviados'] ?? 0;
                $poupadosEst = $totaisEsteira[$eId]['poupados'] ?? 0;

                $labelsEsteiras[]   = Str::limit($est->nome, 28);
                $serieEsteiraEnv[]  = $enviadosEst;
                $serieEsteiraPoup[] = $poupadosEst;

                $etapasResumo = [];
                foreach ($est->etapas as $et) {
                    $etapasResumo[] = [
                        'ordem'    => $et->ordem,
                        'nome'     => $et->nome,
                        'canal'    => strtoupper($et->canal_disparo ?? ($et->template->canal ?? 'email')),
                        'enviados' => $totaisEtapa[$eId][(int) $et->id] ?? 0,
                    ];
                }

                $esteirasAtivasList[] = [
                    'id'             => $est->id,
                    'nome'           => $est->nome,
                    'status'         => (bool) $est->status,
                    'evento_gatilho' => $est->isPorEvento() ? $est->evento_gatilho : null,
                    'gatilho_label'  => $est->isPorEvento() ? ($gatilhosLabels[$est->evento_gatilho] ?? $est->evento_gatilho) : null,
                    'publico'        => $est->publico_alvo,
                    'contexto'       => $est->ciclo->nome ?? ($est->formulario->titulo ?? ucfirst((string) $est->publico_alvo)),
                    'progresso'      => $progressoEmLote[$eId] ?? [
                        'label'   => 'Aguardando',
                        'detalhe' => '-',
                        'cor'     => 'bg-gray-100 text-gray-600 border-gray-200',
                    ],
                    'enviados'       => $enviadosEst,
                    'poupados'       => $poupadosEst,
                    'etapas'         => $etapasResumo,
                ];
            }
        }

        arsort($contagemPorTemplate);
        $topTemplatesSlice = array_slice($contagemPorTemplate, 0, 8, true);

        $emailsComLinkSemClique = max(0, $emailsComLinks - $emailsClicadosUnicos);
        $emailsSemLinks         = max(0, $emailsEnviados - $emailsComLinks);

        return [
            'kpis' => [
                'total_disparos'           => $totalDisparos,
                'emails_enviados'          => $emailsEnviados,
                'emails_abertos_unicos'    => $emailsAbertosUnicos,
                'emails_aberturas_total'   => $emailsAberturasTotal,
                'taxa_abertura'            => $taxaAbertura,
                'emails_com_links'         => $emailsComLinks,
                'emails_clicados_unicos'   => $emailsClicadosUnicos,
                'links_cliques_total'      => $linksCliquesTotal,
                'taxa_cliques_sobre_links' => $taxaCliquesSobreLinks,
                'whatsapp_enviados'        => $whatsappEnviados,
                'whatsapp_entregues_lidos' => $whatsappEntreguesLidos,
                'whatsapp_lidos'           => $whatsappLidos,
                'taxa_whatsapp_entrega'    => $whatsappEnviados > 0 ? round(($whatsappEntreguesLidos / $whatsappEnviados) * 100, 1) : 0,
                'esteiras_ativas'          => collect($esteirasAtivasList)->where('status', true)->count(),
                'automacoes_ativas'        => ComunicacaoSchemaService::temTabela('automacoes') ? Automacao::where('status', true)->count() : 0,
            ],

            'graficoDisparosDia' => [
                'title'  => 'Evolução Diária de Disparos e Aberturas no Período',
                'type'   => 'area',
                'height' => 340,
                'labels' => array_column($mapaDias, 'label'),
                'series' => [
                    ['name' => 'E-mails Enviados', 'data' => array_column($mapaDias, 'email')],
                    ['name' => 'WhatsApp (Suri)', 'data' => array_column($mapaDias, 'whatsapp')],
                    ['name' => 'E-mails Abertos', 'data' => array_column($mapaDias, 'abertos')],
                    ['name' => 'Cliques em Links', 'data' => array_column($mapaDias, 'cliques')],
                ],
            ],

            'graficoFunilEmail' => [
                'title'  => 'Funil de Engajamento de E-mails (Enviados → Links → Abertos → Cliques)',
                'type'   => 'bar',
                'height' => 340,
                'labels' => [
                    '1. E-mails Enviados',
                    '2. C/ Links Internos',
                    '3. E-mails Abertos',
                    '4. Total de Aberturas',
                    '5. E-mails c/ Cliques',
                    '6. Total Links Clicados',
                ],
                'series' => [
                    [
                        'name' => 'Quantidade',
                        'data' => [
                            $emailsEnviados,
                            $emailsComLinks,
                            $emailsAbertosUnicos,
                            $emailsAberturasTotal,
                            $emailsClicadosUnicos,
                            $linksCliquesTotal,
                        ],
                    ],
                ],
            ],

            'graficoRelacaoLinks' => [
                'title'  => 'Relação de E-mails com Links Internos vs. Cliques',
                'type'   => 'donut',
                'height' => 340,
                'labels' => [
                    'Com Links e Clicados',
                    'Com Links (Sem Clique)',
                    'Sem Links Internos',
                ],
                'series' => [
                    $emailsClicadosUnicos,
                    $emailsComLinkSemClique,
                    $emailsSemLinks,
                ],
            ],

            'graficoCanais' => [
                'title'  => 'Distribuição por Canal e Status',
                'type'   => 'donut',
                'height' => 340,
                'labels' => ['E-mails Enviados', 'WhatsApp (Suri)', 'Falhas / Erros'],
                'series' => [$emailsEnviados, $whatsappEnviados, $errosTotal],
            ],

            'graficoTopTemplates' => [
                'title'  => 'Top Templates Mais Disparados (Clique na barra para detalhar)',
                'type'   => 'bar',
                'height' => 340,
                'labels' => !empty($topTemplatesSlice) ? array_keys($topTemplatesSlice) : ['Sem disparos no período'],
                'series' => [
                    [
                        'name' => 'Disparos',
                        'data' => !empty($topTemplatesSlice) ? array_values($topTemplatesSlice) : [0],
                    ],
                ],
            ],

            'graficoEsteiras' => [
                'title'  => 'Esteiras de Automação: Disparos Enviados vs. Poupados (Anti-Spam/Saída)',
                'type'   => 'bar',
                'height' => 340,
                'labels' => !empty($labelsEsteiras) ? $labelsEsteiras : ['Nenhuma esteira cadastrada'],
                'series' => [
                    ['name' => 'Disparos Enviados', 'data' => !empty($serieEsteiraEnv) ? $serieEsteiraEnv : [0]],
                    ['name' => 'Poupados (Condição/Saída)', 'data' => !empty($serieEsteiraPoup) ? $serieEsteiraPoup : [0]],
                ],
            ],

            'esteirasEmAndamento' => $esteirasAtivasList,
            'topLinksClicados'    => $topLinksClicados,
        ];
    }

    #[On('chart-click')]
    public function processarCliqueGrafico($chartId, $label): void
    {
        if (!$this->autorizarAcao('comunicacao.dashboard.visualizar', 'detalhar gráfico de comunicação')) {
            return;
        }

        if ($chartId !== 'grafico-top-templates' || $label === 'Sem disparos no período') {
            return;
        }

        $inicio           = Carbon::parse($this->dataInicio ?: now()->subDays(6))->startOfDay();
        $fim              = Carbon::parse($this->dataFim ?: now())->endOfDay();
        $temTemplateIdLog = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'template_id');
        $tplIdExpr        = $temTemplateIdLog ? 'COALESCE(l.template_id, c.template_id)' : 'c.template_id';
        $nomeTplExpr      = "COALESCE(NULLIF(t.nome, ''), NULLIF(l.template_nome, ''), 'Template #' || COALESCE(({$tplIdExpr})::text, 'Avulso'))";
        $canalExpr        = $this->expressaoCanalLogSql();

        $query = DB::table('comunicacao_logs as l')
            ->leftJoin('comunicados as c', 'c.id', '=', 'l.comunicado_id')
            ->leftJoin('email_templates as t', 't.id', '=', DB::raw($tplIdExpr))
            ->whereBetween('l.created_at', [$inicio, $fim])
            ->whereRaw("{$nomeTplExpr} = ?", [(string) $label]);

        if ($this->filtroCanal === 'email') {
            $query->whereRaw("({$canalExpr}) = 'email'");
        } elseif ($this->filtroCanal === 'whatsapp') {
            $query->whereRaw("({$canalExpr}) = 'whatsapp'");
        }

        $agg = $query->selectRaw("
            COUNT(*) AS enviados,
            COUNT(*) FILTER (WHERE COALESCE(l.aberturas_count, 0) > 0 OR l.aberto_em IS NOT NULL OR l.status = 'lido') AS abertos,
            COUNT(*) FILTER (WHERE COALESCE(l.cliques_count, 0) > 0 OR l.clicado_em IS NOT NULL) AS clicados,
            COALESCE(SUM(COALESCE(l.cliques_count, 0)), 0) AS soma_cliques,
            COUNT(*) FILTER (WHERE l.status = 'erro') AS erros
        ")->first();

        $this->tituloDetalhado  = "Detalhamento de Engajamento do Template: '{$label}'";
        $this->graficoDetalhado = [
            'title'  => "Métricas do Template: {$label}",
            'type'   => 'bar',
            'height' => 320,
            'labels' => ['Total Disparado', 'Abertos / Lidos', 'Com Cliques', 'Total de Cliques', 'Falhas'],
            'series' => [
                [
                    'name' => (string) $label,
                    'data' => [
                        (int) ($agg->enviados ?? 0),
                        (int) ($agg->abertos ?? 0),
                        (int) ($agg->clicados ?? 0),
                        (int) ($agg->soma_cliques ?? 0),
                        (int) ($agg->erros ?? 0),
                    ],
                ],
            ],
        ];
    }

    public function render()
    {
        return view('livewire.comunicacao.comunicacao-dashboard');
    }
}