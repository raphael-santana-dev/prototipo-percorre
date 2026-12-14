<?php

namespace App\Modules\Report\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;
use App\Models\Ciclo;
use App\Models\Curso;
use App\Models\Etapa;
use App\Models\FormularioFase;
use App\Models\Inscricao;
use App\Models\OfertaVaga;
use App\Models\StatusInscricao;
use App\Models\CampoFormulario;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use App\Modules\Student\Domain\Models\Student;
use App\Traits\ComFiltroAvancado;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Str;

#[Layout('components.layouts.app')]
#[Title('Dashboard - Relatórios')]
class Dashboard extends Component
{
    use ComFiltroAvancado;

    public $filtroCiclo = '';
    public bool $carregando = true;
    public string $filtrosHash = '';
    public string $payloadChartsHash = '';
    public int $versaoGraficos = 1;

    public array $graficoDetalhado = [];
    public string $tituloDetalhado = '';

    private ?Ciclo $cicloSelecionadoMemo = null;
    private $cicloSelecionadoMemoId = null;

    public function mount(): void
    {
        $ciclos = $this->ciclosDb;

        if ($ciclos->isNotEmpty()) {
            $agora = now();
            $cicloVigente = $ciclos->first(fn($c) => (bool) $c->status && $c->data_inicio <= $agora && $c->data_fim >= $agora);
            $this->filtroCiclo = ($cicloVigente ?? $ciclos->first())->id;
        }
    }

    #[Computed]
    public function ciclosDb()
    {
        return Cache::remember('report_dashboard_ciclos_lista_v1', 300, fn() =>
            Ciclo::select(['id', 'nome', 'status', 'data_inicio', 'data_fim'])
                ->orderBy('id', 'desc')
                ->get()
        );
    }

    private function obterCicloSelecionado(): ?Ciclo
    {
        if (empty($this->filtroCiclo)) {
            return null;
        }

        if ($this->cicloSelecionadoMemo && (string) $this->cicloSelecionadoMemoId === (string) $this->filtroCiclo) {
            return $this->cicloSelecionadoMemo;
        }

        $this->cicloSelecionadoMemoId = $this->filtroCiclo;

        return $this->cicloSelecionadoMemo = Cache::remember(
            "report_dashboard_ciclo_meta_{$this->filtroCiclo}",
            300,
            fn() => Ciclo::select(['id', 'nome', 'status', 'data_inicio', 'data_fim', 'datas_metricas'])
                ->find($this->filtroCiclo)
        );
    }

    private function obterDatasMetricasCiclo(): array
    {
        $ciclo = $this->obterCicloSelecionado();
        if (!$ciclo) {
            return [];
        }

        $raw = is_string($ciclo->datas_metricas)
            ? (json_decode($ciclo->datas_metricas, true) ?: [])
            : (is_array($ciclo->datas_metricas) ? $ciclo->datas_metricas : []);

        return is_array($raw) ? $raw : [];
    }

    /**
     * Identifica a última fase liberada do ciclo selecionado (em cache por ciclo_id)
     * e monta o critério SQL de conclusão compatível com concluirFaseAtualEAguardar() e avancarEtapa().
     */
    private function obterInfoUltimaFaseLiberada(): array
    {
        $padrao = [
            'possui_fases'    => false,
            'numero'          => 1,
            'nome'            => 'Fluxo Contínuo',
            'label_card'      => 'Concluídos Fase 1',
            'subtitulo_fase'  => null,
            'max_pagina'      => null,
            'eh_ultima_etapa' => true,
            'sql_concluido'   => 'inscricoes.etapa_atual = 99',
        ];

        if (empty($this->filtroCiclo)) {
            return $padrao;
        }

        return Cache::remember("report_dashboard_fase_meta_{$this->filtroCiclo}", 300, function () use ($padrao) {
            $fases = FormularioFase::where('ciclo_id', $this->filtroCiclo)
                ->orderBy('data_liberacao', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'nome', 'paginas', 'data_liberacao', 'data_encerramento']);

            if ($fases->isEmpty()) {
                return $padrao;
            }

            $maxEtapaDinamica = (int) (CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                ->where('tipo', '!=', 'config')
                ->max('etapa') ?? 1);
            $maxEtapaTab = (int) (Etapa::where('ciclo_id', $this->filtroCiclo)->max('numero') ?? 1);

            $cfgRaw = CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                ->where('name', '_form_config')
                ->value('configuracoes');
            $cfgArr = is_string($cfgRaw)
                ? (json_decode($cfgRaw, true) ?: [])
                : (is_array($cfgRaw) ? $cfgRaw : []);

            $etapaFixos  = max(1, (int) ($cfgArr['fixed_fields_etapa'] ?? 1));
            $totalEtapas = max(1, $maxEtapaDinamica, $maxEtapaTab, $etapaFixos);

            $agora             = now();
            $ultimaAtiva       = null;
            $numUltimaAtiva    = null;
            $ultimaLiberada    = null;
            $numUltimaLiberada = null;

            foreach ($fases->values() as $idx => $fase) {
                $num    = $idx + 1;
                $inicio = $fase->data_liberacao ? Carbon::parse($fase->data_liberacao) : null;
                $fim    = $fase->data_encerramento ? Carbon::parse($fase->data_encerramento) : null;

                $jaLiberada = !$inicio || $agora->gte($inicio);
                if (!$jaLiberada) {
                    continue;
                }

                $ultimaLiberada    = $fase;
                $numUltimaLiberada = $num;

                if (!$fim || $agora->lte($fim)) {
                    $ultimaAtiva    = $fase;
                    $numUltimaAtiva = $num;
                }
            }

            $faseAlvo   = $ultimaAtiva ?? $ultimaLiberada ?? $fases->first();
            $numeroFase = $numUltimaAtiva ?? $numUltimaLiberada ?? 1;

            $paginasRaw = is_string($faseAlvo->paginas)
                ? (json_decode($faseAlvo->paginas, true) ?: [])
                : (is_array($faseAlvo->paginas) ? $faseAlvo->paginas : []);

            $paginasInt    = array_values(array_filter(array_map('intval', $paginasRaw), fn($p) => $p >= 1));
            $maxPagina     = !empty($paginasInt) ? max($paginasInt) : $totalEtapas;
            $ehUltimaEtapa = $maxPagina >= $totalEtapas;

            $sqlConcluido = $ehUltimaEtapa
                ? 'inscricoes.etapa_atual = 99'
                : "(inscricoes.etapa_atual = 99 OR (inscricoes.etapa_atual > {$maxPagina} AND inscricoes.etapa_atual < 99))";

            $nomeFaseLimpo = trim((string) ($faseAlvo->nome ?? ''));
            $nomePadrao    = "Fase {$numeroFase}";
            $subtituloFase = ($nomeFaseLimpo !== '' && mb_strtolower($nomeFaseLimpo, 'UTF-8') !== mb_strtolower($nomePadrao, 'UTF-8'))
                ? $nomeFaseLimpo
                : null;

            return [
                'possui_fases'    => true,
                'numero'          => $numeroFase,
                'nome'            => $nomeFaseLimpo ?: $nomePadrao,
                'label_card'      => "Concluídos Fase {$numeroFase}",
                'subtitulo_fase'  => $subtituloFase,
                'max_pagina'      => $maxPagina,
                'eh_ultima_etapa' => $ehUltimaEtapa,
                'sql_concluido'   => $sqlConcluido,
            ];
        });
    }

    private function obterCatalogosGlobais(): array
    {
        return Cache::remember('report_dashboard_catalogos_v1', 300, fn() => [
            'unidades_ativas' => Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->pluck('nome', 'id')->all(),
            'cursos_ativos'   => Curso::whereIn('status', ['Ativo', '1', true])->orderBy('nome')->pluck('nome', 'id')->all(),
            'turnos'          => Turno::orderBy('nome')->pluck('nome', 'id')->all(),
            'status'          => StatusInscricao::orderBy('nome')->pluck('nome', 'id')->all(),
            'unidades_todas'  => Unidade::pluck('nome', 'id')->all(),
            'cursos_todos'    => Curso::pluck('nome', 'id')->all(),
        ]);
    }

    #[Computed]
    public function esquemaFiltros(): array
    {
        $catalogos      = $this->obterCatalogosGlobais();
        $unidadesOpcoes = $catalogos['unidades_ativas'];

        $user = auth()->user();
        if ($user && !$user->hasRole('dev') && method_exists($user, 'unidades')) {
            $idsPermitidos = $user->unidades->pluck('id')->all();
            if (!empty($idsPermitidos)) {
                $unidadesOpcoes = array_intersect_key($unidadesOpcoes, array_flip($idsPermitidos));
            }
        }

        $etapasOpcoes     = [];
        $intervalosOpcoes = [];

        if (!empty($this->filtroCiclo)) {
            $etapas = Cache::remember("report_dashboard_etapas_{$this->filtroCiclo}", 300, fn() =>
                Etapa::where('ciclo_id', $this->filtroCiclo)->orderBy('numero')->get(['numero', 'nome'])
            );

            foreach ($etapas as $et) {
                $etapasOpcoes[(string) $et->numero] = "Passo {$et->numero} - {$et->nome}";
            }

            foreach ($this->obterDatasMetricasCiclo() as $idx => $dm) {
                if (empty($dm['data_inicio'])) {
                    continue;
                }
                $chaveDm = (string) ($dm['id'] ?? $idx);
                $iniFmt  = Carbon::parse($dm['data_inicio'])->format('d/m/Y H:i');
                $fimFmt  = !empty($dm['data_fim']) ? Carbon::parse($dm['data_fim'])->format('d/m/Y H:i') : 'Em aberto';
                $nomeDm  = trim((string) ($dm['nome'] ?? 'Intervalo ' . ($idx + 1)));

                $intervalosOpcoes[$chaveDm] = "{$nomeDm} ({$iniFmt} até {$fimFmt})";
            }
        }
        $etapasOpcoes['99'] = 'Finalizado (Concluído)';

        $fixos = [];

        if (!empty($intervalosOpcoes)) {
            $fixos[] = [
                'key'          => 'intervalo_metrica',
                'column'       => 'intervalo_metrica',
                'label'        => 'Intervalo de Datas (Métricas)',
                'icon'         => 'ph-calendar-dots',
                'type'         => 'select',
                'options'      => $intervalosOpcoes,
                'default_open' => true,
                'section'      => 'Filtros do Relatório',
            ];
        }

        $fixos = array_merge($fixos, [
            [
                'key'          => 'status_inscricao_id',
                'column'       => 'status_inscricao_id',
                'label'        => 'Status da Inscrição',
                'icon'         => 'ph-tag',
                'type'         => 'multiselect',
                'options'      => $catalogos['status'],
                'default_open' => true,
                'section'      => 'Filtros do Relatório',
            ],
            [
                'key'          => 'unidade_id',
                'column'       => 'unidade_id',
                'label'        => 'Unidades',
                'icon'         => 'ph-buildings',
                'type'         => 'multiselect',
                'options'      => $unidadesOpcoes,
                'default_open' => true,
                'section'      => 'Filtros do Relatório',
            ],
            [
                'key'          => 'curso_id',
                'column'       => 'curso_id',
                'label'        => 'Cursos',
                'icon'         => 'ph-graduation-cap',
                'type'         => 'multiselect',
                'options'      => $catalogos['cursos_ativos'],
                'default_open' => true,
                'section'      => 'Filtros do Relatório',
            ],
            [
                'key'     => 'turno_id',
                'column'  => 'turno_id',
                'label'   => 'Turnos',
                'icon'    => 'ph-clock',
                'type'    => 'multiselect',
                'options' => $catalogos['turnos'],
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'origem',
                'column'  => 'origem',
                'label'   => 'Origem da Inscrição',
                'icon'    => 'ph-globe',
                'type'    => 'multiselect',
                'options' => [
                    'formulario' => 'Formulário Web',
                    'importacao' => 'Importação',
                    'manual'     => 'Cadastro Manual',
                ],
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'possui_deficiencia',
                'column'  => 'possui_deficiencia',
                'label'   => 'Pessoa com Deficiência (PcD)',
                'icon'    => 'ph-wheelchair',
                'type'    => 'select',
                'options' => [
                    'sim' => 'Sim (PcD)',
                    'nao' => 'Não',
                ],
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'matriculado',
                'column'  => 'matriculado',
                'label'   => 'Situação da Matrícula',
                'icon'    => 'ph-student',
                'type'    => 'select',
                'options' => [
                    '1' => 'Matriculado (Acesso Ativo)',
                    '0' => 'Não Matriculado / Pendente',
                ],
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'legado',
                'column'  => 'legado',
                'label'   => 'Registro Legado',
                'icon'    => 'ph-archive',
                'type'    => 'select',
                'options' => [
                    '0' => 'Não (Atuais)',
                    '1' => 'Sim (Somente Leitura)',
                ],
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'etapa_atual',
                'column'  => 'etapa_atual',
                'label'   => 'Etapa do Formulário',
                'icon'    => 'ph-steps',
                'type'    => 'multiselect',
                'options' => $etapasOpcoes,
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'created_at',
                'column'  => 'created_at',
                'label'   => 'Período de Cadastro',
                'icon'    => 'ph-calendar',
                'type'    => 'date_range',
                'section' => 'Filtros do Relatório',
            ],
            [
                'key'     => 'data_inscricao',
                'column'  => 'data_inscricao',
                'label'   => 'Data da Submissão',
                'icon'    => 'ph-calendar-check',
                'type'    => 'date_range',
                'section' => 'Filtros do Relatório',
            ],
        ]);

        $dinamicos = [];
        if (!empty($this->filtroCiclo)) {
            $camposCiclo = Cache::remember("report_dashboard_campos_ciclo_{$this->filtroCiclo}", 300, fn() =>
                CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                    ->orderBy('etapa')
                    ->orderBy('ordem')
                    ->get()
            );
            $dinamicos = $this->mapearCamposDinamicosParaFiltro($camposCiclo);
        }

        return array_merge($fixos, $dinamicos);
    }

    public function updatedFiltroCiclo(): void
    {
        unset($this->filtrosAvancados['intervalo_metrica'], $this->filtrosAvancados['etapa_atual']);
        foreach (array_keys($this->filtrosAvancados) as $kFiltro) {
            if (str_starts_with((string) $kFiltro, 'dinamico:')) {
                unset($this->filtrosAvancados[$kFiltro]);
            }
        }

        $this->cicloSelecionadoMemo   = null;
        $this->cicloSelecionadoMemoId = null;
        $this->graficoDetalhado       = [];
        $this->tituloDetalhado        = '';
        $this->payloadChartsHash      = '';
        unset($this->esquemaFiltros, $this->dadosRelatorio);

        $this->carregarDados(forcarGraficos: true);
    }

    public function updatedFiltrosAvancados(): void
    {
        $this->graficoDetalhado = [];
        $this->tituloDetalhado  = '';
        unset($this->dadosRelatorio);

        $this->carregarDados();
    }

    public function alternarIntervaloMetrica(string $intervaloId): void
    {
        $atual = (string) ($this->filtrosAvancados['intervalo_metrica'] ?? '');
        if ($atual === $intervaloId) {
            unset($this->filtrosAvancados['intervalo_metrica']);
        } else {
            $this->filtrosAvancados['intervalo_metrica'] = $intervaloId;
        }

        $this->graficoDetalhado = [];
        $this->tituloDetalhado  = '';
        unset($this->dadosRelatorio);

        $this->carregarDados();
    }

    public function limparTodosFiltros(): void
    {
        $this->filtrosAvancados = [];
        $this->graficoDetalhado = [];
        $this->tituloDetalhado  = '';
        unset($this->dadosRelatorio);

        $this->carregarDados();
    }

    public function atualizarManualmente(): void
    {
        $this->graficoDetalhado  = [];
        $this->tituloDetalhado   = '';
        $this->payloadChartsHash = '';

        Cache::forget($this->obterChaveCache());
        Cache::forget('report_dashboard_catalogos_v1');
        Cache::forget('report_dashboard_ciclos_lista_v1');
        if (!empty($this->filtroCiclo)) {
            Cache::forget("report_dashboard_ciclo_meta_{$this->filtroCiclo}");
            Cache::forget("report_dashboard_fase_meta_{$this->filtroCiclo}");
            Cache::forget("report_dashboard_campos_ciclo_{$this->filtroCiclo}");
            Cache::forget("report_dashboard_campos_graficos_{$this->filtroCiclo}");
            Cache::forget("report_dashboard_campos_export_{$this->filtroCiclo}");
            Cache::forget("report_dashboard_etapas_{$this->filtroCiclo}");
        }

        $this->cicloSelecionadoMemo   = null;
        $this->cicloSelecionadoMemoId = null;
        $this->versaoGraficos++;
        unset($this->ciclosDb, $this->esquemaFiltros, $this->dadosRelatorio);

        $this->carregarDados(forcarGraficos: true);
    }

    public function fecharDrilldown(): void
    {
        $this->graficoDetalhado = [];
        $this->tituloDetalhado  = '';
    }

    private function calcularHashFiltros(): string
    {
        $filtrosOrdenados = $this->filtrosAvancados;
        ksort($filtrosOrdenados);

        return md5(json_encode([
            'ciclo'   => (string) $this->filtroCiclo,
            'filtros' => $filtrosOrdenados,
        ]));
    }

    private function obterChaveCache(): string
    {
        $user = auth()->user();
        $escopoUser = ($user && method_exists($user, 'temVisaoGlobal') && !$user->temVisaoGlobal('inscricoes'))
            ? 'u_' . $user->id
            : 'global';

        return 'dashboard_gerencial_v4_' . $this->filtroCiclo . '_' . $escopoUser . '_' . $this->calcularHashFiltros();
    }

    protected function montarQueryInscricoesFiltradas(bool $ignorarIntervaloMetrica = false)
    {
        $query = Inscricao::query()->where('inscricoes.ciclo_id', $this->filtroCiclo);

        if (method_exists(Inscricao::class, 'scopeApenasVinculosPermitidos')) {
            $query->apenasVinculosPermitidos();
        }

        $intervaloId = $this->filtrosAvancados['intervalo_metrica'] ?? null;
        if (!$ignorarIntervaloMetrica && !empty($intervaloId) && !empty($this->filtroCiclo)) {
            foreach ($this->obterDatasMetricasCiclo() as $idx => $dm) {
                $chaveDm = (string) ($dm['id'] ?? $idx);
                if ($chaveDm === (string) $intervaloId && !empty($dm['data_inicio'])) {
                    $inicioDt = Carbon::parse($dm['data_inicio'])->format('Y-m-d H:i:s');
                    $query->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ?', [$inicioDt]);

                    if (!empty($dm['data_fim'])) {
                        $fimDt = Carbon::parse($dm['data_fim'])->format('Y-m-d H:i:s');
                        $query->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) <= ?', [$fimDt]);
                    }
                    break;
                }
            }
        }

        $filtroMatriculado = $this->filtrosAvancados['matriculado'] ?? null;
        if ($filtroMatriculado !== null && $filtroMatriculado !== '') {
            $idsMatriculados = Student::where('matriculado', true)->select('id');
            if ((string) $filtroMatriculado === '1') {
                $query->whereIn('inscricoes.student_id', $idsMatriculados);
            } else {
                $query->where(function ($q) use ($idsMatriculados) {
                    $q->whereNull('inscricoes.student_id')
                      ->orWhereNotIn('inscricoes.student_id', $idsMatriculados);
                });
            }
        }

        $filtrosOriginais = $this->filtrosAvancados;
        unset($this->filtrosAvancados['intervalo_metrica'], $this->filtrosAvancados['matriculado']);

        try {
            $this->aplicarFiltrosAvancadosNaQuery($query, $this->esquemaFiltros, 'inscricoes', 'dados_dinamicos');
        } finally {
            $this->filtrosAvancados = $filtrosOriginais;
        }

        return $query;
    }

    #[Computed]
    public function dadosRelatorio(): array
    {
        if (empty($this->filtroCiclo)) {
            return $this->estruturaRelatorioVazia();
        }

        // Stale-while-revalidate nativo do Laravel 12: 5 min fresco, até 15 min revalidando em background
        return Cache::flexible($this->obterChaveCache(), [300, 900], function () {
            $catalogos = $this->obterCatalogosGlobais();
            $infoFase  = $this->obterInfoUltimaFaseLiberada();
            $queryBase = $this->montarQueryInscricoesFiltradas();

            $tabelaStudents       = (new Student())->getTable();
            $studentUsaSoftDelete = in_array(SoftDeletes::class, class_uses_recursive(Student::class), true);
            $filtroSoftDeleteSt   = $studentUsaSoftDelete ? 'AND s.deleted_at IS NULL' : '';
            $limite7Dias          = now()->subDays(7)->format('Y-m-d H:i:s');
            $condicaoConcluidoSql = $infoFase['sql_concluido'];

            // 1. KPIs + PcD + Faixas Etárias em 1 única query agregada usando FILTER nativo do PostgreSQL
            $resumoRow = (clone $queryBase)->selectRaw("
                COUNT(*) AS total_inscricoes,
                COUNT(*) FILTER (WHERE {$condicaoConcluidoSql}) AS total_concluidos_fase,
                COUNT(*) FILTER (WHERE inscricoes.unidade_id IS NULL OR inscricoes.curso_id IS NULL OR inscricoes.turno_id IS NULL) AS total_sem_oferta,
                COUNT(*) FILTER (WHERE EXISTS (SELECT 1 FROM {$tabelaStudents} s WHERE s.id = inscricoes.student_id AND s.matriculado = true {$filtroSoftDeleteSt})) AS total_matriculados,
                COUNT(*) FILTER (WHERE COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ?) AS total_ultimos_7_dias,
                COUNT(*) FILTER (WHERE LOWER(TRIM(COALESCE(inscricoes.possui_deficiencia::text, ''))) IN ('sim', 's', '1', 'true')) AS total_pcd_sim,
                COUNT(*) FILTER (WHERE inscricoes.data_nascimento IS NOT NULL AND EXTRACT(YEAR FROM AGE(CURRENT_DATE, inscricoes.data_nascimento::date)) < 18) AS idade_menor_18,
                COUNT(*) FILTER (WHERE inscricoes.data_nascimento IS NOT NULL AND EXTRACT(YEAR FROM AGE(CURRENT_DATE, inscricoes.data_nascimento::date)) BETWEEN 18 AND 24) AS idade_18_24,
                COUNT(*) FILTER (WHERE inscricoes.data_nascimento IS NOT NULL AND EXTRACT(YEAR FROM AGE(CURRENT_DATE, inscricoes.data_nascimento::date)) BETWEEN 25 AND 34) AS idade_25_34,
                COUNT(*) FILTER (WHERE inscricoes.data_nascimento IS NOT NULL AND EXTRACT(YEAR FROM AGE(CURRENT_DATE, inscricoes.data_nascimento::date)) BETWEEN 35 AND 45) AS idade_35_45,
                COUNT(*) FILTER (WHERE inscricoes.data_nascimento IS NOT NULL AND EXTRACT(YEAR FROM AGE(CURRENT_DATE, inscricoes.data_nascimento::date)) > 45) AS idade_acima_45
            ", [$limite7Dias])->first();

            $totalInscricoes     = (int) ($resumoRow->total_inscricoes ?? 0);
            $totalConcluidosFase = (int) ($resumoRow->total_concluidos_fase ?? 0);
            $totalSemOferta      = (int) ($resumoRow->total_sem_oferta ?? 0);
            $totalMatriculados   = (int) ($resumoRow->total_matriculados ?? 0);
            $totalUltimos7Dias   = (int) ($resumoRow->total_ultimos_7_dias ?? 0);
            $totalPcdSim         = (int) ($resumoRow->total_pcd_sim ?? 0);

            $pcdContagem = [
                'Sim' => $totalPcdSim,
                'Não' => max(0, $totalInscricoes - $totalPcdSim),
            ];

            $idadesContagem = [
                'Menor de 18' => (int) ($resumoRow->idade_menor_18 ?? 0),
                '18 a 24'     => (int) ($resumoRow->idade_18_24 ?? 0),
                '25 a 34'     => (int) ($resumoRow->idade_25_34 ?? 0),
                '35 a 45'     => (int) ($resumoRow->idade_35_45 ?? 0),
                'Acima de 45' => (int) ($resumoRow->idade_acima_45 ?? 0),
            ];

            // 2. Evolução diária direto no banco (1 query)
            $labelsDias = [];
            $dadosDias  = [];
            if ($totalInscricoes > 0) {
                $diasRows = (clone $queryBase)
                    ->selectRaw("DATE(COALESCE(inscricoes.data_inscricao, inscricoes.created_at)) AS dia, COUNT(*) AS total")
                    ->groupBy('dia')
                    ->orderBy('dia', 'asc')
                    ->get();

                foreach ($diasRows as $dRow) {
                    if (!empty($dRow->dia)) {
                        $labelsDias[] = Carbon::parse($dRow->dia)->format('d/m/Y');
                        $dadosDias[]  = (int) $dRow->total;
                    }
                }
            }

            // 3. Status, Cursos e Unidades em 1 único scan com GROUPING SETS no PostgreSQL
            $statusContagem   = [];
            $cursoContagem    = [];
            $unidadeContagem  = [];
            $vagasPreenchidas = 0;

            if ($totalInscricoes > 0) {
                $agrupamentos = (clone $queryBase)
                    ->selectRaw("
                        CASE
                            WHEN GROUPING(inscricoes.status_inscricao_id) = 0 THEN 'status'
                            WHEN GROUPING(inscricoes.curso_id) = 0 THEN 'curso'
                            WHEN GROUPING(inscricoes.unidade_id) = 0 THEN 'unidade'
                        END AS grupo,
                        COALESCE(inscricoes.status_inscricao_id, inscricoes.curso_id, inscricoes.unidade_id) AS item_id,
                        COUNT(*) AS total
                    ")
                    ->groupByRaw('GROUPING SETS ((inscricoes.status_inscricao_id), (inscricoes.curso_id), (inscricoes.unidade_id))')
                    ->get();

                foreach ($agrupamentos as $rowGrp) {
                    if ($rowGrp->item_id === null) {
                        continue;
                    }

                    $itemId = $rowGrp->item_id;
                    $qtd    = (int) $rowGrp->total;

                    if ($rowGrp->grupo === 'status') {
                        $nomeSt = $catalogos['status'][$itemId] ?? null;
                        if (!$nomeSt) {
                            continue;
                        }
                        $statusContagem[$nomeSt] = $qtd;
                        if (in_array(mb_strtolower(trim($nomeSt), 'UTF-8'), ['aprovado', 'selecionado'], true)) {
                            $vagasPreenchidas += $qtd;
                        }
                    } elseif ($rowGrp->grupo === 'curso') {
                        $nomeCurso = $catalogos['cursos_todos'][$itemId] ?? null;
                        if ($nomeCurso) {
                            $cursoContagem[$nomeCurso] = $qtd;
                        }
                    } elseif ($rowGrp->grupo === 'unidade') {
                        $nomeUni = $catalogos['unidades_todas'][$itemId] ?? null;
                        if ($nomeUni) {
                            $unidadeContagem[$nomeUni] = $qtd;
                        }
                    }
                }

                arsort($statusContagem);
                arsort($cursoContagem);
                arsort($unidadeContagem);
            }

            // 4. Campos dinâmicos (select/radio) agregados direto no PostgreSQL via LATERAL jsonb_each
            $camposFormulario = Cache::remember("report_dashboard_campos_graficos_{$this->filtroCiclo}", 300, fn() =>
                CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                    ->whereIn('tipo', ['select', 'radio'])
                    ->orderBy('etapa')
                    ->orderBy('ordem')
                    ->get(['name', 'label'])
            );

            $graficosDinamicos = [];
            if ($camposFormulario->isNotEmpty() && $totalInscricoes > 0) {
                $contadoresDinamicos = [];
                foreach ($camposFormulario as $campo) {
                    $contadoresDinamicos[$campo->name] = [
                        'label'  => strip_tags((string) $campo->label),
                        'opcoes' => [],
                    ];
                }

                $nomesCampos = array_keys($contadoresDinamicos);
                $subBase     = (clone $queryBase)->toBase()->select(['inscricoes.dados_dinamicos']);

                $rowsDinamicos = DB::query()
                    ->fromSub($subBase, 'base')
                    ->crossJoin(DB::raw("
                        LATERAL jsonb_each(
                            CASE
                                WHEN base.dados_dinamicos IS NOT NULL
                                     AND jsonb_typeof(base.dados_dinamicos::jsonb) = 'object'
                                THEN base.dados_dinamicos::jsonb
                                ELSE '{}'::jsonb
                            END
                        ) AS kv(campo, valor)
                    "))
                    ->whereIn('kv.campo', $nomesCampos)
                    ->selectRaw("
                        kv.campo,
                        CASE
                            WHEN jsonb_typeof(kv.valor) = 'array' THEN
                                COALESCE((
                                    SELECT string_agg(btrim(e), ', ')
                                    FROM jsonb_array_elements_text(kv.valor) AS e
                                    WHERE btrim(e) <> ''
                                ), '')
                            WHEN jsonb_typeof(kv.valor) = 'null' THEN ''
                            ELSE COALESCE(btrim(kv.valor #>> '{}'), '')
                        END AS resposta,
                        COUNT(*) AS total
                    ")
                    ->groupByRaw('kv.campo, 2')
                    ->get();

                $totaisPorCampo = [];
                foreach ($rowsDinamicos as $rowDin) {
                    $cName = (string) $rowDin->campo;
                    if (!isset($contadoresDinamicos[$cName])) {
                        continue;
                    }

                    $qtd           = (int) $rowDin->total;
                    $valorResposta = trim((string) ($rowDin->resposta ?? ''));
                    $valorResposta = $valorResposta === '' ? 'Não Informado' : $valorResposta;

                    $contadoresDinamicos[$cName]['opcoes'][$valorResposta] = ($contadoresDinamicos[$cName]['opcoes'][$valorResposta] ?? 0) + $qtd;
                    $totaisPorCampo[$cName] = ($totaisPorCampo[$cName] ?? 0) + $qtd;
                }

                foreach ($nomesCampos as $cName) {
                    $ausentes = max(0, $totalInscricoes - ($totaisPorCampo[$cName] ?? 0));
                    if ($ausentes > 0) {
                        $contadoresDinamicos[$cName]['opcoes']['Não Informado'] = ($contadoresDinamicos[$cName]['opcoes']['Não Informado'] ?? 0) + $ausentes;
                    }
                }

                foreach ($contadoresDinamicos as $name => $dados) {
                    arsort($dados['opcoes']);
                    $qtdOpcoes   = count($dados['opcoes']);
                    $tipoGrafico = $qtdOpcoes > 5 ? 'bar' : 'donut';
                    $altura      = $tipoGrafico === 'bar' ? max(300, min(520, $qtdOpcoes * 36 + 70)) : 310;

                    $graficosDinamicos[] = [
                        'id'     => 'grafico-dinamico-' . $name,
                        'config' => [
                            'title'      => Str::limit($dados['label'], 55),
                            'type'       => $tipoGrafico,
                            'horizontal' => $tipoGrafico === 'bar',
                            'height'     => $altura,
                            'labels'     => array_keys($dados['opcoes']),
                            'series'     => $tipoGrafico === 'bar'
                                ? [['name' => 'Respostas', 'data' => array_values($dados['opcoes'])]]
                                : array_values($dados['opcoes']),
                        ],
                    ];
                }
            }

            // 5. Vagas ofertadas respeitando filtros de unidade, curso e turno
            $vagasQuery = OfertaVaga::where('ciclo_id', $this->filtroCiclo);
            if (!empty($this->filtrosAvancados['unidade_id'])) {
                $vagasQuery->whereIn('unidade_id', (array) $this->filtrosAvancados['unidade_id']);
            }
            if (!empty($this->filtrosAvancados['curso_id'])) {
                $vagasQuery->whereIn('curso_id', (array) $this->filtrosAvancados['curso_id']);
            }
            if (!empty($this->filtrosAvancados['turno_id'])) {
                $vagasQuery->whereIn('turno_id', (array) $this->filtrosAvancados['turno_id']);
            }
            $totalVagas = (int) ($vagasQuery->sum('vagas') ?? 0);

            // 6. Todos os intervalos de datas_metricas em 1 única query SQL com FILTER
            $metricasPorIntervalo = [];
            $datasMetricasRaw     = $this->obterDatasMetricasCiclo();

            if (!empty($datasMetricasRaw)) {
                $intervalosMeta = [];
                $selectsFilter  = ['COUNT(*) AS base_total'];
                $bindings       = [];

                foreach (array_values($datasMetricasRaw) as $idx => $dm) {
                    if (empty($dm['data_inicio'])) {
                        continue;
                    }

                    $iniDt = Carbon::parse($dm['data_inicio']);
                    $fimDt = !empty($dm['data_fim']) ? Carbon::parse($dm['data_fim']) : null;
                    $alias = "int_{$idx}";

                    $intervalosMeta[$alias] = [
                        'id'          => (string) ($dm['id'] ?? $idx),
                        'nome'        => $dm['nome'] ?? 'Intervalo ' . ($idx + 1),
                        'data_inicio' => $iniDt->format('d/m/Y H:i'),
                        'data_fim'    => $fimDt ? $fimDt->format('d/m/Y H:i') : 'Em aberto',
                    ];

                    if ($fimDt) {
                        $selectsFilter[] = "COUNT(*) FILTER (WHERE COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ? AND COALESCE(inscricoes.data_inscricao, inscricoes.created_at) <= ?) AS {$alias}";
                        $bindings[]      = $iniDt->format('Y-m-d H:i:s');
                        $bindings[]      = $fimDt->format('Y-m-d H:i:s');
                    } else {
                        $selectsFilter[] = "COUNT(*) FILTER (WHERE COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ?) AS {$alias}";
                        $bindings[]      = $iniDt->format('Y-m-d H:i:s');
                    }
                }

                if (!empty($intervalosMeta)) {
                    $rowIntervalos  = $this->montarQueryInscricoesFiltradas(ignorarIntervaloMetrica: true)
                        ->selectRaw(implode(', ', $selectsFilter), $bindings)
                        ->first();
                    $baseComparacao = max(1, (int) ($rowIntervalos->base_total ?? 0));

                    foreach ($intervalosMeta as $alias => $meta) {
                        $qtd = (int) ($rowIntervalos->{$alias} ?? 0);
                        $metricasPorIntervalo[] = [
                            'id'          => $meta['id'],
                            'nome'        => $meta['nome'],
                            'data_inicio' => $meta['data_inicio'],
                            'data_fim'    => $meta['data_fim'],
                            'total'       => $qtd,
                            'percentual'  => round(($qtd / $baseComparacao) * 100, 1),
                        ];
                    }
                }
            }

            $taxaConclusao       = $totalInscricoes > 0 ? round(($totalConcluidosFase / $totalInscricoes) * 100, 1) : 0;
            $taxaOcupacao        = $totalVagas > 0 ? round(($vagasPreenchidas / $totalVagas) * 100, 1) : 0;
            $percentualSemOferta = $totalInscricoes > 0 ? round(($totalSemOferta / $totalInscricoes) * 100, 1) : 0;
            $taxaMatricula       = $totalInscricoes > 0 ? round(($totalMatriculados / $totalInscricoes) * 100, 1) : 0;
            $percentualPcd       = $totalInscricoes > 0 ? round(($totalPcdSim / $totalInscricoes) * 100, 1) : 0;
            $mediaDiaria7Dias    = round($totalUltimos7Dias / 7, 1);
            $alturaCursos        = max(320, min(520, count($cursoContagem) * 34 + 70));

            $graficos = [
                'grafico-inscricoes-dia' => [
                    'title'    => 'Inscrições diárias',
                    'subtitle' => 'Volume de novas inscrições ao longo do período',
                    'type'     => 'area',
                    'height'   => 300,
                    'labels'   => $labelsDias,
                    'series'   => [['name' => 'Novas Inscrições', 'data' => $dadosDias]],
                ],
                'grafico-status' => [
                    'title'     => 'Distribuição por Status',
                    'subtitle'  => 'Clique em uma barra para detalhar por curso',
                    'type'      => 'bar',
                    'clickable' => true,
                    'height'    => 320,
                    'labels'    => array_keys($statusContagem),
                    'series'    => [['name' => 'Inscritos', 'data' => array_values($statusContagem)]],
                ],
                'grafico-vagas' => [
                    'title'    => 'Ocupação de Vagas',
                    'subtitle' => "{$vagasPreenchidas} de {$totalVagas} vagas preenchidas ({$taxaOcupacao}%)",
                    'type'     => 'donut',
                    'height'   => 320,
                    'labels'   => ['Vagas Preenchidas', 'Vagas Abertas'],
                    'series'   => [$vagasPreenchidas, max(0, $totalVagas - $vagasPreenchidas)],
                ],
                'grafico-cursos' => [
                    'title'      => 'Inscrições por Curso',
                    'subtitle'   => 'Ordenado por volume de inscritos',
                    'type'       => 'bar',
                    'horizontal' => true,
                    'height'     => $alturaCursos,
                    'labels'     => array_keys($cursoContagem),
                    'series'     => [['name' => 'Inscritos', 'data' => array_values($cursoContagem)]],
                ],
                'grafico-unidades' => [
                    'title'    => 'Distribuição por Unidade',
                    'subtitle' => 'Participação de cada unidade no total filtrado',
                    'type'     => 'donut',
                    'height'   => $alturaCursos,
                    'labels'   => array_keys($unidadeContagem),
                    'series'   => array_values($unidadeContagem),
                ],
                'grafico-idades' => [
                    'title'    => 'Faixa Etária',
                    'subtitle' => 'Distribuição etária dos candidatos',
                    'type'     => 'bar',
                    'height'   => 300,
                    'labels'   => array_keys($idadesContagem),
                    'series'   => [['name' => 'Candidatos', 'data' => array_values($idadesContagem)]],
                ],
                'grafico-pcd' => [
                    'title'    => 'Pessoas com Deficiência (PcD)',
                    'subtitle' => 'Candidatos com declaração PcD',
                    'type'     => 'donut',
                    'height'   => 300,
                    'labels'   => array_keys($pcdContagem),
                    'series'   => array_values($pcdContagem),
                ],
            ];

            return [
                'kpis' => [
                    'total_inscricoes'      => $totalInscricoes,
                    'total_concluidos_fase' => $totalConcluidosFase,
                    'total_finalizados'     => $totalConcluidosFase,
                    'fase_atual_numero'     => $infoFase['numero'],
                    'fase_atual_nome'       => $infoFase['nome'],
                    'fase_atual_label'      => $infoFase['label_card'],
                    'fase_atual_subtitulo'  => $infoFase['subtitulo_fase'],
                    'total_pendentes'       => max(0, $totalInscricoes - $totalConcluidosFase),
                    'taxa_conclusao'        => $taxaConclusao,
                    'total_vagas'           => $totalVagas,
                    'vagas_preenchidas'     => $vagasPreenchidas,
                    'taxa_ocupacao'         => $taxaOcupacao,
                    'candidatos_por_vaga'   => $totalVagas > 0 ? round($totalInscricoes / $totalVagas, 1) : 0,
                    'total_sem_oferta'      => $totalSemOferta,
                    'percentual_sem_oferta' => $percentualSemOferta,
                    'total_matriculados'    => $totalMatriculados,
                    'taxa_matricula'        => $taxaMatricula,
                    'total_pcd'             => $totalPcdSim,
                    'percentual_pcd'        => $percentualPcd,
                    'total_ultimos_7_dias'  => $totalUltimos7Dias,
                    'media_diaria_7_dias'   => $mediaDiaria7Dias,
                ],
                'metricasPorIntervalo' => $metricasPorIntervalo,
                'graficos'             => $graficos,
                'graficosDinamicos'    => $graficosDinamicos,
            ];
        });
    }

    private function estruturaRelatorioVazia(): array
    {
        return [
            'kpis' => [
                'total_inscricoes'      => 0,
                'total_concluidos_fase' => 0,
                'total_finalizados'     => 0,
                'fase_atual_numero'     => 1,
                'fase_atual_nome'       => 'Fase 1',
                'fase_atual_label'      => 'Concluídos Fase 1',
                'fase_atual_subtitulo'  => null,
                'total_pendentes'       => 0,
                'taxa_conclusao'        => 0,
                'total_vagas'           => 0,
                'vagas_preenchidas'     => 0,
                'taxa_ocupacao'         => 0,
                'candidatos_por_vaga'   => 0,
                'total_sem_oferta'      => 0,
                'percentual_sem_oferta' => 0,
                'total_matriculados'    => 0,
                'taxa_matricula'        => 0,
                'total_pcd'             => 0,
                'percentual_pcd'        => 0,
                'total_ultimos_7_dias'  => 0,
                'media_diaria_7_dias'   => 0,
            ],
            'metricasPorIntervalo' => [],
            'graficos'             => [],
            'graficosDinamicos'    => [],
        ];
    }

    private function despacharAtualizacaoGraficos(array $dados, bool $forcar = false): void
    {
        $mapaCharts = $dados['graficos'] ?? [];

        foreach ($dados['graficosDinamicos'] ?? [] as $gDin) {
            $mapaCharts[$gDin['id']] = $gDin['config'];
        }

        if (!empty($this->graficoDetalhado)) {
            $mapaCharts['grafico-drilldown'] = $this->graficoDetalhado;
        }

        $novoHash = md5(json_encode($mapaCharts));
        if (!$forcar && $this->payloadChartsHash === $novoHash) {
            return;
        }

        $this->payloadChartsHash = $novoHash;
        $this->dispatch('dashboard-charts-updated', charts: $mapaCharts);
    }

    public function carregarDados(bool $forcarGraficos = false): void
    {
        if (!$this->filtroCiclo) {
            $this->carregando = false;
            return;
        }

        $this->filtrosHash = $this->calcularHashFiltros();
        $this->carregando  = false;
        unset($this->dadosRelatorio);

        $this->despacharAtualizacaoGraficos($this->dadosRelatorio, $forcarGraficos);
    }

    #[On('chart-click')]
    public function processarCliqueGrafico($chartId, $label): void
    {
        if ($chartId !== 'grafico-status' || empty($this->filtroCiclo)) {
            return;
        }

        $catalogos = $this->obterCatalogosGlobais();
        $statusId  = array_search((string) $label, $catalogos['status'], true);

        if ($statusId === false) {
            return;
        }

        $this->tituloDetalhado = "Detalhamento: Inscrições '{$label}' por Curso";

        $detalhes = $this->montarQueryInscricoesFiltradas()
            ->where('inscricoes.status_inscricao_id', (int) $statusId)
            ->selectRaw('inscricoes.curso_id, COUNT(*) AS total')
            ->groupBy('inscricoes.curso_id')
            ->orderByDesc('total')
            ->get();

        $labels  = [];
        $valores = [];

        foreach ($detalhes as $item) {
            $labels[]  = $item->curso_id ? ($catalogos['cursos_todos'][$item->curso_id] ?? 'Sem Curso') : 'Sem Curso';
            $valores[] = (int) $item->total;
        }

        $this->graficoDetalhado = [
            'title'      => "Status '{$label}' por Curso",
            'subtitle'   => 'Distribuição detalhada considerando os filtros ativos',
            'type'       => 'bar',
            'horizontal' => count($labels) > 4,
            'height'     => max(280, min(460, count($labels) * 34 + 70)),
            'series'     => [['name' => 'Quantidade', 'data' => $valores]],
            'labels'     => $labels,
        ];

        $this->dispatch('dashboard-charts-updated', charts: [
            'grafico-drilldown' => $this->graficoDetalhado,
        ]);
    }

    private function extrairParesGrafico(array $config): array
    {
        $labels  = $config['labels'] ?? [];
        $series  = $config['series'] ?? [];
        $valores = (isset($series[0]) && is_array($series[0]) && array_key_exists('data', $series[0]))
            ? ($series[0]['data'] ?? [])
            : $series;

        $linhas = [];
        foreach ($labels as $i => $lbl) {
            $linhas[] = [
                'label' => (string) $lbl,
                'total' => (int) ($valores[$i] ?? 0),
            ];
        }

        return $linhas;
    }

    private function montarPayloadExportacaoIndicadores(): array
    {
        $dados      = $this->dadosRelatorio;
        $cicloAtual = $this->obterCicloSelecionado();

        $filtrosAplicados = [];
        foreach ($this->obterChipsAtivos($this->esquemaFiltros) as $chip) {
            if (is_array($chip)) {
                $lbl = trim((string) ($chip['label'] ?? $chip['key'] ?? ''));
                $val = $chip['display'] ?? $chip['value_label'] ?? $chip['value'] ?? '';
                if (is_array($val)) {
                    $val = implode(', ', $val);
                }
                $valStr = trim((string) $val);
                if ($lbl !== '' || $valStr !== '') {
                    $filtrosAplicados[] = $lbl !== '' ? "{$lbl}: {$valStr}" : $valStr;
                }
            } elseif (is_string($chip) && trim($chip) !== '') {
                $filtrosAplicados[] = trim($chip);
            }
        }

        $dinamicos = [];
        foreach ($dados['graficosDinamicos'] ?? [] as $gDin) {
            $cfg = $gDin['config'] ?? [];
            $dinamicos[] = [
                'titulo' => (string) ($cfg['title'] ?? 'Campo Dinâmico'),
                'linhas' => $this->extrairParesGrafico($cfg),
            ];
        }

        $graficos = $dados['graficos'] ?? [];

        return [
            'cicloNome'            => $cicloAtual?->nome ?? 'Ciclo',
            'geradoEm'             => now()->format('d/m/Y H:i'),
            'usuarioNome'          => auth()->user()?->name ?? 'Sistema',
            'filtrosAplicados'     => $filtrosAplicados,
            'kpis'                 => $dados['kpis'],
            'metricasPorIntervalo' => $dados['metricasPorIntervalo'],
            'tabelas'              => [
                'Status da Inscrição'           => $this->extrairParesGrafico($graficos['grafico-status'] ?? []),
                'Distribuição por Curso'        => $this->extrairParesGrafico($graficos['grafico-cursos'] ?? []),
                'Distribuição por Unidade'      => $this->extrairParesGrafico($graficos['grafico-unidades'] ?? []),
                'Faixa Etária'                  => $this->extrairParesGrafico($graficos['grafico-idades'] ?? []),
                'Pessoas com Deficiência (PcD)' => $this->extrairParesGrafico($graficos['grafico-pcd'] ?? []),
            ],
            'evolucaoDiaria' => $this->extrairParesGrafico($graficos['grafico-inscricoes-dia'] ?? []),
            'dinamicos'      => $dinamicos,
        ];
    }

    private function obterCamposDinamicosExportacao()
    {
        if (empty($this->filtroCiclo)) {
            return collect();
        }

        return Cache::remember("report_dashboard_campos_export_{$this->filtroCiclo}", 300, fn() =>
            CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get(['name', 'label'])
        );
    }

    private function obterQueryExportacaoBase()
    {
        return $this->montarQueryInscricoesFiltradas()
            ->select([
                'inscricoes.id',
                'inscricoes.nome',
                'inscricoes.cpf',
                'inscricoes.email',
                'inscricoes.celular',
                'inscricoes.data_nascimento',
                'inscricoes.unidade_id',
                'inscricoes.curso_id',
                'inscricoes.turno_id',
                'inscricoes.status_inscricao_id',
                'inscricoes.etapa_atual',
                'inscricoes.origem',
                'inscricoes.possui_deficiencia',
                'inscricoes.pontuacao_total',
                'inscricoes.posicao_ranking_geral',
                'inscricoes.data_inscricao',
                'inscricoes.created_at',
                'inscricoes.dados_dinamicos',
            ])
            ->with(['unidade:id,nome', 'curso:id,nome', 'turno:id,nome', 'statusInscricao:id,nome'])
            ->orderByDesc('inscricoes.id');
    }

    private function formatarLinhaInscricaoExportacao(Inscricao $insc, $camposDinamicos): array
    {
        $etapaStr = match ((int) $insc->etapa_atual) {
            99      => 'Finalizado',
            100     => 'Em Espera',
            default => 'Passo ' . $insc->etapa_atual,
        };

        $dataSubmissao = $insc->data_inscricao
            ? Carbon::parse($insc->data_inscricao)->format('d/m/Y H:i')
            : ($insc->created_at ? $insc->created_at->format('d/m/Y H:i') : '');

        $linha = [
            $insc->id,
            (string) ($insc->nome ?? ''),
            (string) ($insc->cpf ?? ''),
            (string) ($insc->email ?? ''),
            (string) ($insc->celular ?? ''),
            $insc->data_nascimento ? Carbon::parse($insc->data_nascimento)->format('d/m/Y') : '',
            (string) ($insc->unidade->nome ?? ''),
            (string) ($insc->curso->nome ?? ''),
            (string) ($insc->turno->nome ?? ''),
            (string) ($insc->statusInscricao->nome ?? ''),
            $etapaStr,
            (string) ($insc->origem ?? ''),
            (string) ($insc->possui_deficiencia ?? ''),
            (int) ($insc->pontuacao_total ?? 0),
            $insc->posicao_ranking_geral ? (int) $insc->posicao_ranking_geral : '',
            $dataSubmissao,
        ];

        $din = is_string($insc->dados_dinamicos)
            ? (json_decode($insc->dados_dinamicos, true) ?: [])
            : ($insc->dados_dinamicos ?? []);

        foreach ($camposDinamicos as $campo) {
            $val = $din[$campo->name] ?? '';
            if (is_array($val)) {
                $val = implode(', ', array_filter($val, 'is_scalar'));
            }
            $linha[] = (string) $val;
        }

        return $linha;
    }

    public function exportarPdf()
    {
        if (!$this->filtroCiclo) {
            $this->dispatch('erro', msg: 'Selecione um ciclo antes de exportar.');
            return null;
        }

        if (!class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $this->dispatch('erro', msg: 'Biblioteca DomPDF não encontrada. Instale barryvdh/laravel-dompdf.');
            return null;
        }

        $payload  = $this->montarPayloadExportacaoIndicadores();
        $slug     = Str::slug($payload['cicloNome']);
        $fileName = "relatorio-dashboard-{$slug}-" . now()->format('Ymd-His') . '.pdf';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.dashboard-pdf', $payload)
            ->setPaper('a4', 'portrait');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $fileName, ['Content-Type' => 'application/pdf']);
    }

    public function exportarCsv()
    {
        if (!$this->filtroCiclo) {
            $this->dispatch('erro', msg: 'Selecione um ciclo antes de exportar.');
            return null;
        }

        $cicloAtual      = $this->obterCicloSelecionado();
        $slug            = Str::slug($cicloAtual?->nome ?? 'ciclo');
        $fileName        = "base-filtrada-{$slug}-" . now()->format('Ymd-His') . '.csv';
        $camposDinamicos = $this->obterCamposDinamicosExportacao();

        $cabecalho = [
            'ID', 'Nome', 'CPF', 'E-mail', 'Celular', 'Data Nascimento',
            'Unidade', 'Curso', 'Turno', 'Status', 'Etapa', 'Origem',
            'PcD', 'Pontuação', 'Ranking Geral', 'Data Inscrição',
        ];
        foreach ($camposDinamicos as $campo) {
            $cabecalho[] = trim(strip_tags((string) $campo->label)) ?: $campo->name;
        }

        $query = $this->obterQueryExportacaoBase();

        return response()->streamDownload(function () use ($query, $cabecalho, $camposDinamicos) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $cabecalho, ';');

            foreach ($query->cursor() as $insc) {
                fputcsv($handle, $this->formatarLinhaInscricaoExportacao($insc, $camposDinamicos), ';');
            }

            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportarExcel()
    {
        if (!$this->filtroCiclo) {
            $this->dispatch('erro', msg: 'Selecione um ciclo antes de exportar.');
            return null;
        }

        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            return $this->exportarCsv();
        }

        $payload         = $this->montarPayloadExportacaoIndicadores();
        $camposDinamicos = $this->obterCamposDinamicosExportacao();
        $slug            = Str::slug($payload['cicloNome']);
        $fileName        = "dashboard-completo-{$slug}-" . now()->format('Ymd-His') . '.xlsx';

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // ABA 1: INDICADORES GERENCIAIS
        $sheetInd = $spreadsheet->getActiveSheet();
        $sheetInd->setTitle('Indicadores');

        $row = 1;
        $sheetInd->setCellValue("A{$row}", 'Relatório de Indicadores — ' . $payload['cicloNome']);
        $sheetInd->getStyle("A{$row}")->getFont()->setBold(true)->setSize(13);
        $row++;

        $sheetInd->setCellValue("A{$row}", 'Gerado em:');
        $sheetInd->setCellValue("B{$row}", $payload['geradoEm'] . ' por ' . $payload['usuarioNome']);
        $row++;

        $sheetInd->setCellValue("A{$row}", 'Filtros ativos:');
        $sheetInd->setCellValue("B{$row}", !empty($payload['filtrosAplicados']) ? implode(' | ', $payload['filtrosAplicados']) : 'Nenhum filtro adicional');
        $row += 2;

        $sheetInd->setCellValue("A{$row}", 'Indicador');
        $sheetInd->setCellValue("B{$row}", 'Valor');
        $sheetInd->getStyle("A{$row}:B{$row}")->getFont()->setBold(true);
        $row++;

        $labelConcluidosFase = $payload['kpis']['fase_atual_label'] ?? 'Concluídos Fase 1';

        $kpisLinhas = [
            'Total de Inscritos (Filtrados)'  => $payload['kpis']['total_inscricoes'] ?? 0,
            $labelConcluidosFase              => $payload['kpis']['total_concluidos_fase'] ?? 0,
            'Vagas Ofertadas'                 => $payload['kpis']['total_vagas'] ?? 0,
            'Candidatos por Vaga'             => $payload['kpis']['candidatos_por_vaga'] ?? 0,
            'Sem Unidade / Curso / Turno'     => $payload['kpis']['total_sem_oferta'] ?? 0,
            'Matriculados'                    => $payload['kpis']['total_matriculados'] ?? 0,
            'Candidatos PcD'                  => $payload['kpis']['total_pcd'] ?? 0,
            'Inscrições (Últimos 7 dias)'     => $payload['kpis']['total_ultimos_7_dias'] ?? 0,
        ];
        foreach ($kpisLinhas as $kLabel => $kValor) {
            $sheetInd->setCellValue("A{$row}", $kLabel);
            $sheetInd->setCellValue("B{$row}", $kValor);
            $row++;
        }
        $row++;

        if (!empty($payload['metricasPorIntervalo'])) {
            $sheetInd->setCellValue("A{$row}", 'Inscritos por Intervalo de Datas');
            $sheetInd->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;

            $sheetInd->fromArray(['Intervalo', 'De', 'Até', 'Inscritos', '%'], null, "A{$row}");
            $sheetInd->getStyle("A{$row}:E{$row}")->getFont()->setBold(true);
            $row++;

            foreach ($payload['metricasPorIntervalo'] as $int) {
                $sheetInd->fromArray([
                    $int['nome'],
                    $int['data_inicio'],
                    $int['data_fim'],
                    $int['total'],
                    $int['percentual'] . '%',
                ], null, "A{$row}");
                $row++;
            }
            $row++;
        }

        $totalBase = max(1, (int) ($payload['kpis']['total_inscricoes'] ?? 0));
        $escreverTabela = function (string $titulo, array $linhas) use ($sheetInd, &$row, $totalBase) {
            if (empty($linhas)) {
                return;
            }
            $sheetInd->setCellValue("A{$row}", $titulo);
            $sheetInd->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;

            $sheetInd->fromArray(['Categoria', 'Quantidade', '%'], null, "A{$row}");
            $sheetInd->getStyle("A{$row}:C{$row}")->getFont()->setBold(true);
            $row++;

            foreach ($linhas as $item) {
                $pct = round(($item['total'] / $totalBase) * 100, 1) . '%';
                $sheetInd->fromArray([$item['label'], $item['total'], $pct], null, "A{$row}");
                $row++;
            }
            $row++;
        };

        foreach ($payload['tabelas'] as $tituloTab => $linhasTab) {
            $escreverTabela($tituloTab, $linhasTab);
        }
        foreach ($payload['dinamicos'] as $dinTab) {
            $escreverTabela($dinTab['titulo'], $dinTab['linhas']);
        }

        foreach (['A', 'B', 'C', 'D', 'E'] as $colLetra) {
            $sheetInd->getColumnDimension($colLetra)->setAutoSize(true);
        }

        // ABA 2: BASE FILTRADA DE INSCRIÇÕES (larguras fixas para evitar sobrecarga de memória do AutoSize)
        $sheetBase = $spreadsheet->createSheet();
        $sheetBase->setTitle('Base Filtrada');

        $cabecalho = [
            'ID', 'Nome', 'CPF', 'E-mail', 'Celular', 'Data Nascimento',
            'Unidade', 'Curso', 'Turno', 'Status', 'Etapa', 'Origem',
            'PcD', 'Pontuação', 'Ranking Geral', 'Data Inscrição',
        ];
        foreach ($camposDinamicos as $campo) {
            $cabecalho[] = trim(strip_tags((string) $campo->label)) ?: $campo->name;
        }

        $sheetBase->fromArray($cabecalho, null, 'A1');
        $ultimaCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($cabecalho));
        $sheetBase->getStyle("A1:{$ultimaCol}1")->getFont()->setBold(true);
        $sheetBase->freezePane('A2');

        $rowBase = 2;
        foreach ($this->obterQueryExportacaoBase()->cursor() as $insc) {
            $sheetBase->fromArray(
                $this->formatarLinhaInscricaoExportacao($insc, $camposDinamicos),
                null,
                "A{$rowBase}"
            );
            $rowBase++;
        }

        $largurasFixas = [
            1 => 10, 2 => 30, 3 => 16, 4 => 28, 5 => 18, 6 => 16,
            7 => 24, 8 => 28, 9 => 16, 10 => 22, 11 => 16, 12 => 16,
            13 => 10, 14 => 14, 15 => 16, 16 => 20,
        ];
        for ($c = 1; $c <= count($cabecalho); $c++) {
            $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheetBase->getColumnDimension($colStr)->setWidth($largurasFixas[$c] ?? 24);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function render()
    {
        // Garante recarga automática quando o trait ComFiltroAvancado altera $filtrosAvancados
        if (!$this->carregando && $this->filtroCiclo && $this->calcularHashFiltros() !== $this->filtrosHash) {
            $this->graficoDetalhado = [];
            $this->tituloDetalhado  = '';
            $this->carregarDados();
        }

        $dados = $this->carregando ? $this->estruturaRelatorioVazia() : $this->dadosRelatorio;

        return view('livewire.report.dashboard', [
            'ciclosDb'             => $this->ciclosDb,
            'resumoKpis'           => $dados['kpis'],
            'metricasPorIntervalo' => $dados['metricasPorIntervalo'],
            'graficos'             => $dados['graficos'],
            'graficosDinamicos'    => $dados['graficosDinamicos'],
        ]);
    }
}