<?php

namespace App\Modules\Dashboard\UI\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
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
use Carbon\Carbon;

#[Layout('components.layouts.app')]
#[Title('Dashboard - Painel Administrativo')]
class Dashboard extends Component
{
    use ComFiltroAvancado;

    public $cicloId = '';

    public function mount(): void
    {
        $cicloPadrao = $this->obterCicloPadrao();
        $this->cicloId = $cicloPadrao ? (string) $cicloPadrao->id : '';
    }

    protected function obterCicloPadrao(): ?Ciclo
    {
        $agora = now();

        $cicloAtivo = Ciclo::where('status', true)
            ->where('data_inicio', '<=', $agora)
            ->where('data_fim', '>=', $agora)
            ->latest('id')
            ->first();

        return $cicloAtivo ?: Ciclo::latest('id')->first();
    }

    public function updatedCicloId(): void
    {
        unset($this->filtrosAvancados['intervalo_metrica'], $this->filtrosAvancados['etapa_atual']);
        foreach (array_keys($this->filtrosAvancados) as $kFiltro) {
            if (str_starts_with((string) $kFiltro, 'dinamico:')) {
                unset($this->filtrosAvancados[$kFiltro]);
            }
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtrosAvancados']);
        $cicloPadrao = $this->obterCicloPadrao();
        $this->cicloId = $cicloPadrao ? (string) $cicloPadrao->id : '';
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

        if (!empty($this->cicloId)) {
            foreach (Etapa::where('ciclo_id', $this->cicloId)->orderBy('numero')->get() as $et) {
                $etapasOpcoes[(string) $et->numero] = "Passo {$et->numero} - {$et->nome}";
            }

            $cicloRef = Ciclo::find($this->cicloId);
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
                'section'      => 'Filtros do Painel',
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
                'section'      => 'Filtros do Painel',
            ],
            [
                'key'          => 'unidade_id',
                'column'       => 'unidade_id',
                'label'        => 'Unidades',
                'icon'         => 'ph-buildings',
                'type'         => 'multiselect',
                'options'      => $unidadesOpcoes,
                'default_open' => true,
                'section'      => 'Filtros do Painel',
            ],
            [
                'key'          => 'curso_id',
                'column'       => 'curso_id',
                'label'        => 'Cursos',
                'icon'         => 'ph-graduation-cap',
                'type'         => 'multiselect',
                'options'      => $cursosOpcoes,
                'default_open' => true,
                'section'      => 'Filtros do Painel',
            ],
            [
                'key'     => 'turno_id',
                'column'  => 'turno_id',
                'label'   => 'Turnos',
                'icon'    => 'ph-clock',
                'type'    => 'multiselect',
                'options' => $turnosOpcoes,
                'section' => 'Filtros do Painel',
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
                'section' => 'Filtros do Painel',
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
                'section' => 'Filtros do Painel',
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
                'section' => 'Filtros do Painel',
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
                'section' => 'Filtros do Painel',
            ],
            [
                'key'     => 'etapa_atual',
                'column'  => 'etapa_atual',
                'label'   => 'Etapa do Formulário',
                'icon'    => 'ph-steps',
                'type'    => 'multiselect',
                'options' => $etapasOpcoes,
                'section' => 'Filtros do Painel',
            ],
            [
                'key'     => 'created_at',
                'column'  => 'created_at',
                'label'   => 'Período de Cadastro',
                'icon'    => 'ph-calendar',
                'type'    => 'date_range',
                'section' => 'Filtros do Painel',
            ],
            [
                'key'     => 'data_inscricao',
                'column'  => 'data_inscricao',
                'label'   => 'Data da Submissão',
                'icon'    => 'ph-calendar-check',
                'type'    => 'date_range',
                'section' => 'Filtros do Painel',
            ],
        ]);

        $dinamicos = [];
        if (!empty($this->cicloId)) {
            $camposCiclo = CampoFormulario::where('ciclo_id', $this->cicloId)
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get();
            $dinamicos = $this->mapearCamposDinamicosParaFiltro($camposCiclo);
        }

        return array_merge($fixos, $dinamicos);
    }

    protected function montarQueryInscricoesFiltradas(bool $ignorarIntervaloMetrica = false)
    {
        $query = Inscricao::query();

        if (!empty($this->cicloId)) {
            $query->where('inscricoes.ciclo_id', $this->cicloId);
        }

        if (method_exists(Inscricao::class, 'scopeApenasVinculosPermitidos')) {
            $query->apenasVinculosPermitidos();
        }

        $intervaloId = $this->filtrosAvancados['intervalo_metrica'] ?? null;
        if (!$ignorarIntervaloMetrica && !empty($intervaloId) && !empty($this->cicloId)) {
            $cicloRef = Ciclo::find($this->cicloId);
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

    public function render()
    {
        $cicloAtual = !empty($this->cicloId) ? Ciclo::find($this->cicloId) : null;
        $queryBase  = $this->montarQueryInscricoesFiltradas();

        $totalInscricoes = (clone $queryBase)->count();
        $totalFinalizados = (clone $queryBase)->where('inscricoes.etapa_atual', 99)->count();
        $totalPcd = (clone $queryBase)->whereIn('inscricoes.possui_deficiencia', ['sim', 'Sim', '1', 'true'])->count();

        $vagasQuery = OfertaVaga::query();
        if (!empty($this->cicloId)) {
            $vagasQuery->where('ciclo_id', $this->cicloId);
        }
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

        // Distribuição por Status
        $contagemPorStatus = (clone $queryBase)
            ->join('status_inscricoes', 'inscricoes.status_inscricao_id', '=', 'status_inscricoes.id')
            ->selectRaw('status_inscricoes.id, status_inscricoes.nome, status_inscricoes.cor, COUNT(inscricoes.id) as total')
            ->groupBy('status_inscricoes.id', 'status_inscricoes.nome', 'status_inscricoes.cor')
            ->orderByDesc('total')
            ->get();

        // Distribuição por Unidade (Top 8)
        $porUnidade = (clone $queryBase)
            ->join('unidades', 'inscricoes.unidade_id', '=', 'unidades.id')
            ->selectRaw('unidades.nome, COUNT(inscricoes.id) as total')
            ->groupBy('unidades.nome')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        // Distribuição por Curso (Top 8)
        $porCurso = (clone $queryBase)
            ->join('cursos', 'inscricoes.curso_id', '=', 'cursos.id')
            ->selectRaw('cursos.nome, COUNT(inscricoes.id) as total')
            ->groupBy('cursos.nome')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        // Métricas por Intervalos de Datas do Ciclo (datas_metricas)
        $metricasPorIntervalo = [];
        if ($cicloAtual) {
            $datasMetricasRaw = is_string($cicloAtual->datas_metricas)
                ? (json_decode($cicloAtual->datas_metricas, true) ?: [])
                : (is_array($cicloAtual->datas_metricas) ? $cicloAtual->datas_metricas : []);

            if (!empty($datasMetricasRaw)) {
                $querySemIntervalo = $this->montarQueryInscricoesFiltradas(ignorarIntervaloMetrica: true);
                $baseComparacao = max(1, (clone $querySemIntervalo)->count());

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

                    $qtd = $qInt->count();
                    $chaveDm = (string) ($dm['id'] ?? $idx);

                    $metricasPorIntervalo[] = [
                        'id'          => $chaveDm,
                        'nome'        => $dm['nome'] ?? 'Intervalo ' . ($idx + 1),
                        'data_inicio' => $iniDt->format('d/m/Y H:i'),
                        'data_fim'    => $fimDt ? $fimDt->format('d/m/Y H:i') : 'Em aberto',
                        'total'       => $qtd,
                        'percentual'  => round(($qtd / $baseComparacao) * 100, 1),
                        'ativo'       => ($this->filtrosAvancados['intervalo_metrica'] ?? '') === $chaveDm,
                    ];
                }
            }
        }

        return view('livewire.dashboard.dashboard', [
            'ciclosDb'             => Ciclo::orderByDesc('id')->pluck('nome', 'id')->toArray(),
            'cicloAtual'           => $cicloAtual,
            'totalInscricoes'      => $totalInscricoes,
            'totalFinalizados'     => $totalFinalizados,
            'totalPcd'             => $totalPcd,
            'totalVagas'           => $totalVagas,
            'contagemPorStatus'    => $contagemPorStatus,
            'porUnidade'           => $porUnidade,
            'porCurso'             => $porCurso,
            'metricasPorIntervalo' => $metricasPorIntervalo,
        ]);
    }
}