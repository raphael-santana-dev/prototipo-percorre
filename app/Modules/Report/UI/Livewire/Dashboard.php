<?php

namespace App\Modules\Report\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use App\Models\Ciclo;
use App\Models\Curso;
use App\Models\Etapa;
use App\Models\Inscricao;
use App\Models\OfertaVaga;
use App\Models\StatusInscricao;
use App\Models\CampoFormulario;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use App\Modules\Student\Domain\Models\Student;
use App\Traits\ComFiltroAvancado;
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
    public $ciclosDb = [];
    public bool $carregando = true;
    public string $filtrosHash = '';
    public int $versaoGraficos = 1;

    public array $resumoKpis = [
        'total_inscricoes' => 0,
        'total_finalizados' => 0,
        'total_vagas' => 0,
        'candidatos_por_vaga' => 0,
    ];
    public array $metricasPorIntervalo = [];

    public array $graficoInscricoesDia = [];
    public array $graficoVagas = [];
    public array $graficoInscricoes = [];
    public array $graficoCursos = [];
    public array $graficoUnidades = [];
    public array $graficoIdades = [];
    public array $graficoPCD = [];

    public array $graficosDinamicos = [];
    public array $graficoDetalhado = [];
    public string $tituloDetalhado = '';

    public function mount()
    {
        $this->ciclosDb = Ciclo::orderBy('id', 'desc')->get();
        if ($this->ciclosDb->count() > 0) {
            $agora = now();
            $cicloVigente = $this->ciclosDb->first(function ($c) use ($agora) {
                return (bool) $c->status && $c->data_inicio <= $agora && $c->data_fim >= $agora;
            });
            $this->filtroCiclo = ($cicloVigente ?? $this->ciclosDb->first())->id;
        }
        $this->inicializarEstruturaGraficos();
    }

    private function inicializarEstruturaGraficos(): void
    {
        $vazio = ['title' => 'Carregando...', 'type' => 'bar', 'height' => 350, 'series' => [], 'labels' => []];
        $this->graficoInscricoesDia = $this->graficoVagas = $this->graficoInscricoes = $this->graficoCursos = $this->graficoUnidades = $vazio;
        $this->graficoIdades = $this->graficoPCD = $vazio;
        $this->graficosDinamicos = [];
        $this->metricasPorIntervalo = [];
    }

    public function getEsquemaFiltrosProperty(): array
    {
        $user = auth()->user();
        $unidadesQuery = Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome');
        if ($user && !$user->hasRole('dev') && method_exists($user, 'unidades') && $user->unidades()->count() > 0) {
            $unidadesQuery->whereIn('id', $user->unidades->pluck('id'));
        }

        $unidadesOpcoes = $unidadesQuery->pluck('nome', 'id')->toArray();
        $cursosOpcoes   = Curso::whereIn('status', ['Ativo', '1', true])->orderBy('nome')->pluck('nome', 'id')->toArray();
        $turnosOpcoes   = Turno::orderBy('nome')->pluck('nome', 'id')->toArray();
        $statusOpcoes   = StatusInscricao::orderBy('nome')->pluck('nome', 'id')->toArray();

        $etapasOpcoes     = [];
        $intervalosOpcoes = [];

        if (!empty($this->filtroCiclo)) {
            foreach (Etapa::where('ciclo_id', $this->filtroCiclo)->orderBy('numero')->get() as $et) {
                $etapasOpcoes[(string) $et->numero] = "Passo {$et->numero} - {$et->nome}";
            }

            $cicloRef = Ciclo::find($this->filtroCiclo);
            $datasMetricasRaw = is_string($cicloRef?->datas_metricas)
                ? (json_decode($cicloRef->datas_metricas, true) ?: [])
                : (is_array($cicloRef?->datas_metricas) ? $cicloRef->datas_metricas : []);

            foreach ($datasMetricasRaw as $idx => $dm) {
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
                'options'      => $statusOpcoes,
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
                'options'      => $cursosOpcoes,
                'default_open' => true,
                'section'      => 'Filtros do Relatório',
            ],
            [
                'key'     => 'turno_id',
                'column'  => 'turno_id',
                'label'   => 'Turnos',
                'icon'    => 'ph-clock',
                'type'    => 'multiselect',
                'options' => $turnosOpcoes,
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
            $camposCiclo = CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get();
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

        $this->carregando = true;
        $this->graficoDetalhado = [];
        $this->carregarDados();
    }

    public function updatedFiltrosAvancados(): void
    {
        $this->graficoDetalhado = [];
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
        $this->carregarDados();
    }

    public function limparTodosFiltros(): void
    {
        $this->filtrosAvancados = [];
        $this->graficoDetalhado = [];
        $this->carregarDados();
    }

    public function atualizarManualmente(): void
    {
        $this->carregando = true;
        $this->graficoDetalhado = [];
        Cache::forget($this->obterChaveCache());
        $this->versaoGraficos++;
        $this->carregarDados();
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

        return 'dashboard_gerencial_ciclo_' . $this->filtroCiclo . '_' . $escopoUser . '_' . $this->calcularHashFiltros();
    }

    protected function montarQueryInscricoesFiltradas(bool $ignorarIntervaloMetrica = false)
    {
        $query = Inscricao::query()->where('inscricoes.ciclo_id', $this->filtroCiclo);

        if (method_exists(Inscricao::class, 'scopeApenasVinculosPermitidos')) {
            $query->apenasVinculosPermitidos();
        }

        $intervaloId = $this->filtrosAvancados['intervalo_metrica'] ?? null;
        if (!$ignorarIntervaloMetrica && !empty($intervaloId) && !empty($this->filtroCiclo)) {
            $cicloRef = Ciclo::find($this->filtroCiclo);
            $datasMetricasRaw = is_string($cicloRef?->datas_metricas)
                ? (json_decode($cicloRef->datas_metricas, true) ?: [])
                : (is_array($cicloRef?->datas_metricas) ? $cicloRef->datas_metricas : []);

            foreach ($datasMetricasRaw as $idx => $dm) {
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

    public function carregarDados(): void
    {
        if (!$this->filtroCiclo) {
            $this->carregando = false;
            return;
        }

        $hashAtual = $this->calcularHashFiltros();
        $cacheKey  = $this->obterChaveCache();

        $dadosProcessados = Cache::remember($cacheKey, 600, function () {
            $queryBase = $this->montarQueryInscricoesFiltradas();

            $totalInscricoes  = (clone $queryBase)->count();
            $totalFinalizados = (clone $queryBase)->where('inscricoes.etapa_atual', 99)->count();

            $statusContagem = (clone $queryBase)
                ->join('status_inscricoes', 'inscricoes.status_inscricao_id', '=', 'status_inscricoes.id')
                ->groupBy('status_inscricoes.nome')
                ->pluck(DB::raw('count(inscricoes.id) as total'), 'status_inscricoes.nome')
                ->toArray();

            $cursoContagem = (clone $queryBase)
                ->whereNotNull('inscricoes.curso_id')
                ->join('cursos', 'inscricoes.curso_id', '=', 'cursos.id')
                ->groupBy('cursos.nome')
                ->pluck(DB::raw('count(inscricoes.id) as total'), 'cursos.nome')
                ->toArray();

            $unidadeContagem = (clone $queryBase)
                ->whereNotNull('inscricoes.unidade_id')
                ->join('unidades', 'inscricoes.unidade_id', '=', 'unidades.id')
                ->groupBy('unidades.nome')
                ->pluck(DB::raw('count(inscricoes.id) as total'), 'unidades.nome')
                ->toArray();

            $pcdContagemDb = (clone $queryBase)
                ->groupBy('inscricoes.possui_deficiencia')
                ->pluck(DB::raw('count(inscricoes.id) as total'), 'inscricoes.possui_deficiencia')
                ->toArray();

            $inscricoesDinamicas = (clone $queryBase)
                ->select('inscricoes.dados_dinamicos', 'inscricoes.metadados', 'inscricoes.data_nascimento', 'inscricoes.created_at', 'inscricoes.data_inscricao')
                ->get();

            $idadesContagem   = ['Menor de 18' => 0, '18 a 24' => 0, '25 a 34' => 0, '35 a 45' => 0, 'Acima de 45' => 0];
            $pcdContagem      = ['Sim' => 0, 'Não' => 0];
            $inscricoesPorDia = [];
            $vagasPreenchidas = 0;

            foreach (['Aprovado', 'Selecionado'] as $s) {
                if (isset($statusContagem[$s])) {
                    $vagasPreenchidas += $statusContagem[$s];
                }
            }

            foreach ($pcdContagemDb as $k => $v) {
                $isPcd = in_array(strtolower(trim((string) $k)), ['sim', 's', '1', 'true'], true) ? 'Sim' : 'Não';
                $pcdContagem[$isPcd] += $v;
            }

            $camposFormulario = CampoFormulario::where('ciclo_id', $this->filtroCiclo)
                ->whereIn('tipo', ['select', 'radio'])
                ->get();

            $contadoresDinamicos = [];
            foreach ($camposFormulario as $campo) {
                $contadoresDinamicos[$campo->name] = ['label' => strip_tags((string) $campo->label), 'opcoes' => []];
            }

            foreach ($inscricoesDinamicas as $insc) {
                if ($insc->data_nascimento) {
                    $idade = Carbon::parse($insc->data_nascimento)->age;
                    if ($idade < 18) $idadesContagem['Menor de 18']++;
                    elseif ($idade <= 24) $idadesContagem['18 a 24']++;
                    elseif ($idade <= 34) $idadesContagem['25 a 34']++;
                    elseif ($idade <= 45) $idadesContagem['35 a 45']++;
                    else $idadesContagem['Acima de 45']++;
                }

                $dataCriacao = $insc->data_inscricao
                    ? Carbon::parse($insc->data_inscricao)->format('Y-m-d')
                    : $insc->created_at->format('Y-m-d');

                $inscricoesPorDia[$dataCriacao] = ($inscricoesPorDia[$dataCriacao] ?? 0) + 1;

                $dinamicos = is_string($insc->dados_dinamicos)
                    ? (json_decode($insc->dados_dinamicos, true) ?: [])
                    : ($insc->dados_dinamicos ?? []);

                foreach ($camposFormulario as $campo) {
                    $rawResp = $dinamicos[$campo->name] ?? '';
                    $valorResposta = is_array($rawResp)
                        ? trim(implode(', ', array_filter($rawResp, 'is_scalar')))
                        : trim((string) $rawResp);
                    $valorResposta = $valorResposta === '' ? 'Não Informado' : $valorResposta;
                    $contadoresDinamicos[$campo->name]['opcoes'][$valorResposta] = ($contadoresDinamicos[$campo->name]['opcoes'][$valorResposta] ?? 0) + 1;
                }
            }

            arsort($cursoContagem);
            ksort($inscricoesPorDia);

            $labelsDias = [];
            $dadosDias  = [];
            foreach ($inscricoesPorDia as $data => $qtd) {
                $labelsDias[] = Carbon::parse($data)->format('d/m/Y');
                $dadosDias[]  = $qtd;
            }

            $graficosDinamicos = [];
            foreach ($contadoresDinamicos as $name => $dados) {
                arsort($dados['opcoes']);
                $tipoGrafico = count($dados['opcoes']) > 5 ? 'bar' : 'donut';
                $graficosDinamicos[] = [
                    'id'     => 'grafico-dinamico-' . $name,
                    'config' => [
                        'title'  => Str::limit($dados['label'], 45),
                        'type'   => $tipoGrafico,
                        'height' => 350,
                        'labels' => array_keys($dados['opcoes']),
                        'series' => $tipoGrafico === 'bar'
                            ? [['name' => 'Qtd', 'data' => array_values($dados['opcoes'])]]
                            : array_values($dados['opcoes']),
                    ],
                ];
            }

            // Vagas ofertadas respeitando filtros de unidade, curso e turno quando aplicados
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

            // Métricas por Intervalos de Datas do Ciclo (datas_metricas)
            $metricasPorIntervalo = [];
            $cicloAtual = Ciclo::find($this->filtroCiclo);
            if ($cicloAtual) {
                $datasMetricasRaw = is_string($cicloAtual->datas_metricas)
                    ? (json_decode($cicloAtual->datas_metricas, true) ?: [])
                    : (is_array($cicloAtual->datas_metricas) ? $cicloAtual->datas_metricas : []);

                if (!empty($datasMetricasRaw)) {
                    $querySemIntervalo = $this->montarQueryInscricoesFiltradas(ignorarIntervaloMetrica: true);
                    $baseComparacao    = max(1, (clone $querySemIntervalo)->count());

                    foreach ($datasMetricasRaw as $idx => $dm) {
                        if (empty($dm['data_inicio'])) {
                            continue;
                        }

                        $iniDt = Carbon::parse($dm['data_inicio']);
                        $fimDt = !empty($dm['data_fim']) ? Carbon::parse($dm['data_fim']) : null;

                        $qInt = (clone $querySemIntervalo)
                            ->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ?', [$iniDt->format('Y-m-d H:i:s')]);

                        if ($fimDt) {
                            $qInt->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) <= ?', [$fimDt->format('Y-m-d H:i:s')]);
                        }

                        $qtd     = $qInt->count();
                        $chaveDm = (string) ($dm['id'] ?? $idx);

                        $metricasPorIntervalo[] = [
                            'id'          => $chaveDm,
                            'nome'        => $dm['nome'] ?? 'Intervalo ' . ($idx + 1),
                            'data_inicio' => $iniDt->format('d/m/Y H:i'),
                            'data_fim'    => $fimDt ? $fimDt->format('d/m/Y H:i') : 'Em aberto',
                            'total'       => $qtd,
                            'percentual'  => round(($qtd / $baseComparacao) * 100, 1),
                        ];
                    }
                }
            }

            return [
                'totalInscricoes'      => $totalInscricoes,
                'totalFinalizados'     => $totalFinalizados,
                'totalVagas'           => $totalVagas,
                'vagasPreenchidas'     => $vagasPreenchidas,
                'labelsDias'           => $labelsDias,
                'dadosDias'            => $dadosDias,
                'statusContagem'       => $statusContagem,
                'cursoContagem'        => $cursoContagem,
                'unidadeContagem'      => $unidadeContagem,
                'idadesContagem'       => $idadesContagem,
                'pcdContagem'          => $pcdContagem,
                'graficosDinamicos'    => $graficosDinamicos,
                'metricasPorIntervalo' => $metricasPorIntervalo,
            ];
        });

        $totalVagas = (int) $dadosProcessados['totalVagas'];
        $totalInsc  = (int) $dadosProcessados['totalInscricoes'];

        $this->resumoKpis = [
            'total_inscricoes'    => $totalInsc,
            'total_finalizados'   => (int) $dadosProcessados['totalFinalizados'],
            'total_vagas'         => $totalVagas,
            'candidatos_por_vaga' => $totalVagas > 0 ? round($totalInsc / $totalVagas, 1) : 0,
        ];

        $this->metricasPorIntervalo = $dadosProcessados['metricasPorIntervalo'];

        $this->graficoInscricoesDia = ['title' => 'Inscrições diárias', 'type' => 'area', 'height' => 350, 'labels' => $dadosProcessados['labelsDias'], 'series' => [['name' => 'Novas Inscrições', 'data' => $dadosProcessados['dadosDias']]]];
        $this->graficoVagas         = ['title' => 'Vagas disponíveis', 'type' => 'donut', 'height' => 350, 'labels' => ['Vagas Preenchidas', 'Vagas Abertas'], 'series' => [$dadosProcessados['vagasPreenchidas'], max(0, $totalVagas - $dadosProcessados['vagasPreenchidas'])]];
        $this->graficoInscricoes    = ['title' => 'Status', 'type' => 'bar', 'height' => 350, 'labels' => array_keys($dadosProcessados['statusContagem']), 'series' => [['name' => 'Inscritos', 'data' => array_values($dadosProcessados['statusContagem'])]]];
        $this->graficoCursos        = ['title' => 'Cursos', 'type' => 'area', 'height' => 350, 'labels' => array_keys($dadosProcessados['cursoContagem']), 'series' => [['name' => 'Inscritos', 'data' => array_values($dadosProcessados['cursoContagem'])]]];
        $this->graficoUnidades      = ['title' => 'Unidades', 'type' => 'donut', 'height' => 350, 'labels' => array_keys($dadosProcessados['unidadeContagem']), 'series' => array_values($dadosProcessados['unidadeContagem'])];
        $this->graficoIdades        = ['title' => 'Faixa Etária', 'type' => 'pie', 'height' => 350, 'labels' => array_keys($dadosProcessados['idadesContagem']), 'series' => array_values($dadosProcessados['idadesContagem'])];
        $this->graficoPCD           = ['title' => 'Pessoas com Deficiência (PCD)', 'type' => 'donut', 'height' => 350, 'labels' => array_keys($dadosProcessados['pcdContagem']), 'series' => array_values($dadosProcessados['pcdContagem'])];
        $this->graficosDinamicos    = $dadosProcessados['graficosDinamicos'];

        $this->filtrosHash = $hashAtual;
        $this->carregando  = false;
    }

    #[On('chart-click')]
    public function processarCliqueGrafico($chartId, $label): void
    {
        if ($chartId === 'grafico-status') {
            $this->tituloDetalhado = "Detalhamento: Inscrições '{$label}' por Curso";

            $detalhes = $this->montarQueryInscricoesFiltradas()
                ->select('inscricoes.curso_id', DB::raw('count(inscricoes.id) as total'))
                ->with('curso:id,nome')
                ->whereHas('statusInscricao', fn($q) => $q->where('nome', $label))
                ->groupBy('inscricoes.curso_id')
                ->orderByDesc('total')
                ->get();

            $labels  = $detalhes->pluck('curso.nome')->map(fn($v) => $v ?? 'Sem Curso')->toArray();
            $valores = $detalhes->pluck('total')->toArray();

            $this->graficoDetalhado = [
                'title'  => "Status '{$label}'",
                'type'   => 'bar',
                'height' => 350,
                'series' => [['name' => 'Quantidade', 'data' => $valores]],
                'labels' => $labels,
            ];
        }
    }

    public function render()
    {
        // Garante recarga automática quando qualquer método interno do trait ComFiltroAvancado altera $filtrosAvancados
        if (!$this->carregando && $this->filtroCiclo && $this->calcularHashFiltros() !== $this->filtrosHash) {
            $this->graficoDetalhado = [];
            $this->carregarDados();
        }

        return view('livewire.report.dashboard');
    }
}