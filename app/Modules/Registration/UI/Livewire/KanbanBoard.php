<?php

namespace App\Modules\Registration\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;
use App\Models\Ciclo;
use App\Models\Inscricao;
use App\Models\Curso;
use App\Models\StatusInscricao;
use App\Models\OfertaVaga;
use App\Models\ConfiguracaoGeral;
use App\Models\SystemTask;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;
use App\Traits\ValidaAcesso;

#[Layout('components.layouts.app')]
#[Title('Fluxo de Inscrição')]
class KanbanBoard extends Component
{
    use \App\Traits\ComFiltroAvancado, ValidaAcesso;

    public $cicloId = '';
    public array $selecionados = []; 
    public $statusDestinoLote = '';

    public $filtroBusca = '';
    public $filtroCurso = '';
    public $filtroUnidade = '';
    public $filtroDataInicio = '';
    public $filtroDataFim = '';
    public $ordenacao = 'posicao_ranking_geral_asc'; 

    public bool $modalAntiSpamAberto = false;
    public array $conflitosAntiSpam = [];
    
    public $acaoPendenteStatusId = null;
    public array $acaoPendenteIds = [];
    public string $acaoPendenteNomeStatus = '';

    public array $limitesPorColuna = [];

    public bool $modalLaudoPcdAberto = false;
    public ?array $laudoPcdDados = null;

    public function abrirModalLaudoPcd(int $inscricaoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar_laudo', 'visualizar laudo médico PcD')) {
            return;
        }

        $insc = Inscricao::apenasVinculosPermitidos()->findOrFail($inscricaoId);
        $dinamicos = is_string($insc->dados_dinamicos)
            ? (json_decode($insc->dados_dinamicos, true) ?: [])
            : ($insc->dados_dinamicos ?? []);

        $caminho = $dinamicos['laudo_pcd'] ?? null;
        if (empty($caminho)) {
            $this->dispatch('erro', msg: 'Este candidato não anexou laudo médico no momento da inscrição.');
            return;
        }

        $ext = strtolower(pathinfo((string) $caminho, PATHINFO_EXTENSION));

        $this->laudoPcdDados = [
            'inscricao_id' => $insc->id,
            'nome'         => $insc->nome,
            'cpf'          => $insc->cpf,
            'natureza'     => ucfirst((string) ($insc->natureza_deficiencia ?: 'Não especificada')),
            'arquivo_nome' => basename((string) $caminho),
            'url'          => asset('storage/' . $caminho),
            'is_pdf'       => $ext === 'pdf',
        ];

        $this->modalLaudoPcdAberto = true;
    }

    public function fecharModalLaudoPcd(): void
    {
        $this->modalLaudoPcdAberto = false;
        $this->laudoPcdDados = null;
    }

    public function mount($id = null)
    {
        $this->autorizarTela('inscricao.inscritos.listar', 'fluxo de inscrições (CRM)');
        
        $paramId = $id ?: request()->query('ciclo_id') ?: request()->query('id');
        $cicloPadrao = $this->obterCicloPadrao($paramId ? (int)$paramId : null);

        if ($cicloPadrao) {
            $this->cicloId = (string) $cicloPadrao->id;
        } else {
            $this->cicloId = '';
        }
    }

    #[Computed]
    public function esquemaFiltros(): array
    {
        $user        = auth()->user();
        $cacheUniKey = $user->hasRole('dev') ? 'kanban_unidades_opts_dev' : 'kanban_unidades_opts_u_' . $user->id;

        $unidadesOpcoes = Cache::remember($cacheUniKey, 600, function () use ($user) {
            $q = Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome');
            if (!$user->hasRole('dev') && method_exists($user, 'unidades') && $user->unidades()->count() > 0) {
                $q->whereIn('id', $user->unidades->pluck('id'));
            }
            return $q->pluck('nome', 'id')->toArray();
        });

        $dropdowns = Cache::remember('filtros_registration_arr', 3600, function () {
            return [
                'status'   => StatusInscricao::orderBy('nome')->pluck('nome', 'id')->toArray(),
                'ciclos'   => Ciclo::orderBy('id', 'desc')->pluck('nome', 'id')->toArray(),
                'unidades' => Unidade::whereIn('status', ['Ativa', '1', true])->pluck('nome', 'id')->toArray(),
                'turnos'   => Turno::orderBy('nome')->pluck('nome', 'id')->toArray(),
                'cursos'   => Curso::whereIn('status', ['Ativo', '1', true])->pluck('nome', 'id')->toArray(),
            ];
        });

        $dadosCicloCache = !empty($this->cicloId)
            ? Cache::remember("filtros_ciclo_meta_{$this->cicloId}", 300, function () {
                $etapasOpcoes     = [];
                $intervalosOpcoes = [];

                foreach (\App\Models\Etapa::where('ciclo_id', $this->cicloId)->orderBy('numero')->get(['numero', 'nome']) as $et) {
                    $etapasOpcoes[(string) $et->numero] = "Passo {$et->numero} - {$et->nome}";
                }

                $cicloRef = Ciclo::select(['id', 'datas_metricas'])->find($this->cicloId);
                $datasMetricasRaw = is_string($cicloRef?->datas_metricas)
                    ? (json_decode($cicloRef->datas_metricas, true) ?: [])
                    : (is_array($cicloRef?->datas_metricas) ? $cicloRef->datas_metricas : []);

                foreach ($datasMetricasRaw as $idx => $dm) {
                    if (empty($dm['data_inicio'])) {
                        continue;
                    }
                    $chaveDm = (string) ($dm['id'] ?? $idx);
                    $iniFmt  = \Carbon\Carbon::parse($dm['data_inicio'])->format('d/m/Y H:i');
                    $fimFmt  = !empty($dm['data_fim']) ? \Carbon\Carbon::parse($dm['data_fim'])->format('d/m/Y H:i') : 'Em aberto';
                    $nomeDm  = trim((string) ($dm['nome'] ?? 'Intervalo ' . ($idx + 1)));

                    $intervalosOpcoes[$chaveDm] = "{$nomeDm} ({$iniFmt} até {$fimFmt})";
                }

                $camposCiclo = \App\Models\CampoFormulario::where('ciclo_id', $this->cicloId)
                    ->orderBy('etapa')
                    ->orderBy('ordem')
                    ->get();

                return [
                    'etapas'     => $etapasOpcoes,
                    'intervalos' => $intervalosOpcoes,
                    'dinamicos'  => $this->mapearCamposDinamicosParaFiltro($camposCiclo),
                ];
            })
            : ['etapas' => [], 'intervalos' => [], 'dinamicos' => []];

        $etapasOpcoes       = $dadosCicloCache['etapas'];
        $intervalosOpcoes   = $dadosCicloCache['intervalos'];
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
                'section'      => 'Filtros do Fluxo',
            ];
        }

        $fixos = array_merge($fixos, [
            ['key' => 'unidade_id', 'column' => 'unidade_id', 'label' => 'Unidades (1 ou mais)', 'icon' => 'ph-buildings', 'type' => 'multiselect', 'options' => $unidadesOpcoes, 'default_open' => true, 'section' => 'Filtros do Fluxo'],
            ['key' => 'curso_id', 'column' => 'curso_id', 'label' => 'Cursos (1 ou mais)', 'icon' => 'ph-graduation-cap', 'type' => 'multiselect', 'options' => $dropdowns['cursos'], 'default_open' => true, 'section' => 'Filtros do Fluxo'],
            ['key' => 'turno_id', 'column' => 'turno_id', 'label' => 'Turnos', 'icon' => 'ph-clock', 'type' => 'multiselect', 'options' => $dropdowns['turnos'], 'section' => 'Filtros do Fluxo'],
            ['key' => 'origem', 'column' => 'origem', 'label' => 'Origem da Inscrição', 'icon' => 'ph-globe', 'type' => 'multiselect', 'options' => ['formulario' => 'Formulário Web', 'importacao' => 'Importação', 'manual' => 'Cadastro Manual'], 'section' => 'Filtros do Fluxo'],
            ['key' => 'possui_deficiencia', 'column' => 'possui_deficiencia', 'label' => 'Pessoa com Deficiência (PcD)', 'icon' => 'ph-wheelchair', 'type' => 'select', 'options' => ['sim' => 'Sim (PcD)', 'nao' => 'Não'], 'section' => 'Filtros do Fluxo'],
            ['key' => 'matriculado', 'column' => 'matriculado', 'label' => 'Situação da Matrícula', 'icon' => 'ph-student', 'type' => 'select', 'options' => ['1' => 'Matriculado (Acesso Ativo)', '0' => 'Não Matriculado / Pendente'], 'section' => 'Filtros do Fluxo'],
            ['key' => 'legado', 'column' => 'legado', 'label' => 'Registro Legado', 'icon' => 'ph-archive', 'type' => 'select', 'options' => ['0' => 'Não (Atuais)', '1' => 'Sim (Somente Leitura)'], 'section' => 'Filtros do Fluxo'],
            ['key' => 'etapa_atual', 'column' => 'etapa_atual', 'label' => 'Etapa do Formulário', 'icon' => 'ph-steps', 'type' => 'multiselect', 'options' => $etapasOpcoes, 'section' => 'Filtros do Fluxo'],
            ['key' => 'created_at', 'column' => 'created_at', 'label' => 'Período de Cadastro', 'icon' => 'ph-calendar', 'type' => 'date_range', 'section' => 'Filtros do Fluxo'],
            ['key' => 'data_inscricao', 'column' => 'data_inscricao', 'label' => 'Data da Submissão', 'icon' => 'ph-calendar-check', 'type' => 'date_range', 'section' => 'Filtros do Fluxo'],
        ]);

        return array_merge($fixos, $dadosCicloCache['dinamicos']);
    }

    protected function obterCicloPadrao(?int $cicloId = null): ?Ciclo
    {
        if ($cicloId) {
            $cicloEncontrado = Ciclo::find($cicloId);
            if ($cicloEncontrado) return $cicloEncontrado;
        }

        $agora = now();

        $cicloAtivoVigente = Ciclo::where('status', true)
            ->where(function ($q) use ($agora) {
                $q->whereNull('data_inicio')->orWhere('data_inicio', '<=', $agora);
            })
            ->where(function ($q) use ($agora) {
                $q->whereNull('data_fim')->orWhere('data_fim', '>=', $agora);
            })
            ->latest('id')
            ->first();

        if ($cicloAtivoVigente) {
            return $cicloAtivoVigente;
        }

        $cicloAtivo = Ciclo::where('status', true)
            ->latest('id')
            ->first();

        if ($cicloAtivo) {
            return $cicloAtivo;
        }

        return Ciclo::latest('id')->first();
    }

    #[Computed]
    public function relacaoVagas(): array
    {
        $totalVagasQuery = OfertaVaga::query();
        $queryOcupadas = Inscricao::query();

        if (!empty($this->cicloId)) {
            $totalVagasQuery->where('ciclo_id', $this->cicloId);
            $queryOcupadas->where('ciclo_id', $this->cicloId);
        }

        $totalVagas = $totalVagasQuery->sum('vagas') ?? 0;
        $config = $this->getVagasConfig();

        if ($config['regra'] === 'por_matricula') {
            $queryOcupadas->where(function($q) use ($config) {
                $q->whereIn('student_id', \App\Modules\Student\Domain\Models\Student::where('matriculado', true)->select('id'))
                  ->orWhereIn('status_inscricao_id', $config['status_ids']);
            });
        } else {
            $queryOcupadas->whereIn('status_inscricao_id', $config['status_ids']);
        }

        $vagasOcupadas = $queryOcupadas->count();
        $saldo = max(0, $totalVagas - $vagasOcupadas);
        $percentual = $totalVagas > 0 ? min(100, round(($vagasOcupadas / $totalVagas) * 100, 1)) : 0;

        return [
            'total_vagas' => (int) $totalVagas,
            'vagas_ocupadas' => (int) $vagasOcupadas,
            'percentual_preenchido' => $percentual,
            'saldo_disponivel' => (int) $saldo,
        ];
    }

    public function updatedCicloId($value)
    {
        $this->limitesPorColuna = [];
        $this->selecionados = [];
        unset($this->esquemaFiltros, $this->relacaoVagas);
        unset($this->filtrosAvancados['intervalo_metrica'], $this->filtrosAvancados['etapa_atual']);
        foreach (array_keys($this->filtrosAvancados) as $kFiltro) {
            if (str_starts_with((string) $kFiltro, 'dinamico:')) {
                unset($this->filtrosAvancados[$kFiltro]);
            }
        }
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['cicloId', 'filtroBusca', 'filtroCurso', 'filtroUnidade', 'filtroDataFim', 'ordenacao', 'filtroDataInicio'])) {
            $this->limitesPorColuna = [];
            $this->selecionados = [];
        }
    }

    public function limparFiltros()
    {
        $this->reset(['filtroBusca', 'filtroCurso', 'filtroUnidade', 'filtroDataFim', 'ordenacao', 'limitesPorColuna', 'filtroDataInicio', 'selecionados', 'filtrosAvancados']);
        
        $cicloPadrao = $this->obterCicloPadrao();
        $this->cicloId = $cicloPadrao ? (string) $cicloPadrao->id : '';
    }

    private function buildBaseQuery()
    {
        $queryBase = Inscricao::query();

        if (!empty($this->cicloId)) {
            $queryBase->where('ciclo_id', $this->cicloId);
        }

        if (method_exists(Inscricao::class, 'scopeApenasVinculosPermitidos')) {
            $queryBase->apenasVinculosPermitidos();
        }

        if (!empty($this->filtroBusca)) {
            $queryBase->where(function($q) {
                $q->where('nome', 'ilike', '%' . $this->filtroBusca . '%')
                  ->orWhere('cpf', 'like', '%' . $this->filtroBusca . '%')
                  ->orWhere('email', 'like', '%' . $this->filtroBusca . '%');
            });
        }

        if (!empty($this->filtroCurso)) {
            $queryBase->where('curso_id', $this->filtroCurso);
        }

        if (!empty($this->filtroUnidade)) {
            $queryBase->where('unidade_id', $this->filtroUnidade);
        }
        
        if (!empty($this->filtroDataInicio)) {
            $dataInicio = str_replace('T', ' ', $this->filtroDataInicio);
            if (strlen($dataInicio) === 10) $dataInicio .= ' 00:00:00';
            $queryBase->where('created_at', '>=', $dataInicio);
        }
        
        if (!empty($this->filtroDataFim)) {
            $dataFim = str_replace('T', ' ', $this->filtroDataFim);
            if (strlen($dataFim) === 10) $dataFim .= ' 23:59:59';
            elseif (strlen($dataFim) === 16) $dataFim .= ':59';
            $queryBase->where('created_at', '<=', $dataFim);
        }

        $intervaloId = $this->filtrosAvancados['intervalo_metrica'] ?? null;
        if (!empty($intervaloId) && !empty($this->cicloId)) {
            $cicloRef = Ciclo::find($this->cicloId);
            $datasMetricasRaw = is_string($cicloRef?->datas_metricas)
                ? (json_decode($cicloRef->datas_metricas, true) ?: [])
                : (is_array($cicloRef?->datas_metricas) ? $cicloRef->datas_metricas : []);

            foreach ($datasMetricasRaw as $idx => $dm) {
                $chaveDm = (string) ($dm['id'] ?? $idx);
                if ($chaveDm === (string) $intervaloId && !empty($dm['data_inicio'])) {
                    $inicioDt = \Carbon\Carbon::parse($dm['data_inicio'])->format('Y-m-d H:i:s');
                    $queryBase->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ?', [$inicioDt]);

                    if (!empty($dm['data_fim'])) {
                        $fimDt = \Carbon\Carbon::parse($dm['data_fim'])->format('Y-m-d H:i:s');
                        $queryBase->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) <= ?', [$fimDt]);
                    }
                    break;
                }
            }
        }

        $filtroMatriculado = $this->filtrosAvancados['matriculado'] ?? null;
        if ($filtroMatriculado !== null && $filtroMatriculado !== '') {
            $idsMatriculados = \App\Modules\Student\Domain\Models\Student::where('matriculado', true)->select('id');
            if ((string) $filtroMatriculado === '1') {
                $queryBase->whereIn('inscricoes.student_id', $idsMatriculados);
            } else {
                $queryBase->where(function ($q) use ($idsMatriculados) {
                    $q->whereNull('inscricoes.student_id')
                      ->orWhereNotIn('inscricoes.student_id', $idsMatriculados);
                });
            }
        }

        $filtrosOriginais = $this->filtrosAvancados;
        unset($this->filtrosAvancados['intervalo_metrica'], $this->filtrosAvancados['matriculado']);

        try {
            $this->aplicarFiltrosAvancadosNaQuery($queryBase, $this->esquemaFiltros, 'inscricoes', 'dados_dinamicos');
        } finally {
            $this->filtrosAvancados = $filtrosOriginais;
        }

        return $queryBase;
    }

    public function selecionarTop($quantidade)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.selecionar', 'selecionar inscrições no fluxo')) {
            return;
        }

        $query = $this->buildBaseQuery();
        
        $ids = $query->orderByRaw('posicao_ranking_geral ASC NULLS LAST')
                     ->orderBy('pontuacao_total', 'desc')
                     ->limit($quantidade)
                     ->pluck('id')
                     ->toArray();
                     
        $this->selecionados = array_map('strval', $ids);
    }

    public function carregarMais($statusId)
    {
        $id = (int) $statusId;
        $atual = $this->limitesPorColuna[$id] ?? 7;
        $this->limitesPorColuna[$id] = $atual + 10;
    }

    #[On('atualizar-status-crm')]
    public function atualizarStatus($id, $statusId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status da inscrição no fluxo')) {
            return;
        }

        $inscricao = Inscricao::apenasVinculosPermitidos()
            ->with(['curso', 'ciclo.statusPipeline'])
            ->find($id);

        if (!$inscricao) {
            $this->dispatch('erro', msg: 'Inscrição não encontrada ou sem permissão de acesso.');
            return;
        }

        if ($inscricao->legado) {
            $this->dispatch('erro', msg: 'Ação bloqueada: Inscrições marcadas como Legado não podem ser movidas.');
            return;
        }
        
        if (!$inscricao || $inscricao->status_inscricao_id == $statusId) {
            return;
        }

        $statusPermitidos = $inscricao->ciclo?->statusPipeline?->pluck('id')->toArray() ?? [];
        if (!empty($statusPermitidos) && !in_array((int)$statusId, array_map('intval', $statusPermitidos))) {
            $this->dispatch('erro', msg: 'Status de destino inválido para o funil deste ciclo!');
            return;
        }

        $inscricoesProcessar = $this->validarVagasDisponiveisParaAprovacao(collect([$inscricao]), (int)$statusId);
        
        if ($inscricoesProcessar->isEmpty()) return;

        $this->verificarAntiSpam($inscricoesProcessar, (int)$statusId, false);
    }

    private function getVagasConfig(): array
    {
        return Cache::remember('vagas_config_geral', 600, function () {
            $regra = ConfiguracaoGeral::where('chave', 'regra_ocupacao_vaga')->value('valor') ?? 'por_status';
            $statusJson = ConfiguracaoGeral::where('chave', 'status_ocupacao_vaga')->value('valor');
            $statusIds = $statusJson ? json_decode($statusJson, true) : [];
            if (empty($statusIds)) {
                $statusIds = StatusInscricao::whereIn('nome', ['Aprovado', 'aprovado', 'Selecionado', 'selecionado', 'Matriculado'])->pluck('id')->toArray();
            }
            return ['regra' => $regra, 'status_ids' => $statusIds];
        });
    }

    private function validarVagasDisponiveisParaAprovacao($inscricoes, $statusId)
    {
        $config = $this->getVagasConfig();

        if (!in_array((string)$statusId, $config['status_ids']) && !in_array((int)$statusId, $config['status_ids'])) {
            return $inscricoes; 
        }

        $agrupadas = $inscricoes->groupBy(function($insc) { 
            return "{$insc->unidade_id}-{$insc->curso_id}-{$insc->turno_id}"; 
        });

        $inscricoesAprovadas = collect();

        foreach ($agrupadas as $chave => $grupoInscricoes) {
            $partes = explode('-', $chave);
            if (count($partes) !== 3 || empty($partes[0]) || empty($partes[1]) || empty($partes[2])) {
                $this->dispatch('erro', msg: 'Inscrições sem vínculos acadêmicos não puderam ser processadas para ocupação de vaga.');
                continue;
            }

            $cicloIdEfetivo = !empty($this->cicloId) ? $this->cicloId : $grupoInscricoes->first()->ciclo_id;

            $oferta = OfertaVaga::where('ciclo_id', $cicloIdEfetivo)
                ->where('unidade_id', $partes[0])
                ->where('curso_id', $partes[1])
                ->where('turno_id', $partes[2])
                ->first();

            if (!$oferta) continue;

            $queryOcupadas = Inscricao::where('ciclo_id', $cicloIdEfetivo)
                ->where('unidade_id', $partes[0])
                ->where('curso_id', $partes[1])
                ->where('turno_id', $partes[2])
                ->whereNotIn('id', $grupoInscricoes->pluck('id')->toArray());

            if ($config['regra'] === 'por_matricula') {
                $queryOcupadas->where(function($q) use ($config) {
                    $q->whereIn('student_id', \App\Modules\Student\Domain\Models\Student::where('matriculado', true)->select('id'))
                      ->orWhereIn('status_inscricao_id', $config['status_ids']);
                });
            } else {
                $queryOcupadas->whereIn('status_inscricao_id', $config['status_ids']);
            }

            $ocupadas = $queryOcupadas->count();

            $vagasRestantes = $oferta->vagas - $ocupadas;
            $tentandoAprovar = $grupoInscricoes->count();

            if ($vagasRestantes <= 0) {
                $cursoNome = $grupoInscricoes->first()->curso->nome ?? 'Curso';
                $this->dispatch('erro', msg: "Vagas esgotadas para {$cursoNome}. Movimentação impedida.");
                continue;
            }

            if ($tentandoAprovar > $vagasRestantes) {
                $cursoNome = $grupoInscricoes->first()->curso->nome ?? 'Curso';
                $this->dispatch('erro', msg: "Atenção: Aprovamos apenas as {$vagasRestantes} vagas restantes para {$cursoNome}.");
                $inscricoesAprovadas = $inscricoesAprovadas->merge($grupoInscricoes->take($vagasRestantes));
            } else {
                $inscricoesAprovadas = $inscricoesAprovadas->merge($grupoInscricoes);
            }
        }
        return $inscricoesAprovadas;
    }

    #[On('quick-change-status-crm')]
    public function quickChangeStatus($id, $status)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status da inscrição')) {
            return;
        }

        $inscricao = Inscricao::apenasVinculosPermitidos()
            ->with(['curso', 'ciclo.statusPipeline'])
            ->find($id);

        if (!$inscricao) {
            $this->dispatch('erro', msg: 'Inscrição não encontrada ou sem permissão de acesso.');
            return;
        }

        if ($inscricao->legado) {
            $this->dispatch('erro', msg: 'Ação bloqueada: Inscrições marcadas como Legado não podem ser movidas.');
            return;
        }

        if ($inscricao && $inscricao->status_inscricao_id == $status) {
            $this->dispatch('erro', msg: 'O candidato já está nesta etapa!');
            return;
        }

        $statusPermitidos = $inscricao->ciclo?->statusPipeline?->pluck('id')->toArray() ?? [];
        if (!empty($statusPermitidos) && !in_array((int)$status, array_map('intval', $statusPermitidos))) {
            $this->dispatch('erro', msg: 'Este status não pertence ao funil do ciclo!');
            return;
        }

        $inscricoesProcessar = $this->validarVagasDisponiveisParaAprovacao(collect([$inscricao]), (int)$status);
        if ($inscricoesProcessar->isEmpty()) return;

        $this->verificarAntiSpam($inscricoesProcessar, (int)$status, false);
    }

    public function moverLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'mover inscrições em lote')) {
            return;
        }
        $this->validate([
            'selecionados' => 'required|array|min:1', 
            'statusDestinoLote' => 'required|exists:status_inscricoes,id'
        ]);

        $statusDestinoId = (int) $this->statusDestinoLote;

        $inscricoesValidas = Inscricao::apenasVinculosPermitidos()
            ->with(['curso', 'ciclo.statusPipeline'])
            ->whereIn('id', $this->selecionados)
            ->where('status_inscricao_id', '!=', $statusDestinoId)
            ->where('legado', false)
            ->get();

        if ($inscricoesValidas->isEmpty()) {
            $this->dispatch('erro', msg: 'Todas as inscrições já estão na coluna de destino!');
            return;
        }

        foreach ($inscricoesValidas as $insc) {
            $statusPermitidos = $insc->ciclo?->statusPipeline?->pluck('id')->toArray() ?? [];
            if (!empty($statusPermitidos) && !in_array($statusDestinoId, array_map('intval', $statusPermitidos))) {
                $this->dispatch('erro', msg: "Ação cancelada: O status escolhido não pertence ao funil do ciclo da inscrição #{$insc->id}!");
                return;
            }
        }

        $inscricoesValidas = $inscricoesValidas->sortBy(function($model) {
            return array_search((string)$model->id, $this->selecionados);
        })->values();

        $inscricoesProcessar = $this->validarVagasDisponiveisParaAprovacao($inscricoesValidas, $statusDestinoId);
        if ($inscricoesProcessar->isEmpty()) return;

        $this->verificarAntiSpam($inscricoesProcessar, $statusDestinoId, true);
    }

    #[On('open-regras-crm')]
    #[Renderless]
    public function abrirRegras(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar mapa de regras da inscrição')) {
            return;
        }

        $inscricao = Inscricao::apenasVinculosPermitidos()->with('ciclo')->find($id);
        if (!$inscricao || !$inscricao->ciclo) return;

        $regrasRaw = is_string($inscricao->ciclo->regras_pontuacao)
            ? json_decode($inscricao->ciclo->regras_pontuacao, true)
            : ($inscricao->ciclo->regras_pontuacao ?? []);

        $detalhes = is_string($inscricao->pontuacao_detalhes)
            ? json_decode($inscricao->pontuacao_detalhes, true)
            : ($inscricao->pontuacao_detalhes ?? []);

        $auditoria = $detalhes['auditoria_detalhada'] ?? [];

        $agrupadas = collect($regrasRaw)->groupBy(function($r) {
            return $r['campo'] ?? 'Regra Global';
        });

        $html = '<div class="space-y-6">';
        foreach ($agrupadas as $campo => $regras) {
            $nomeCampoFormatado = str_replace('_', ' ', strtoupper($campo));
            $nomeCampoHtml = e($nomeCampoFormatado);
            $html .= "<div class='bg-gray-50 dark:bg-gray-800 rounded-xl p-4 border border-gray-200 dark:border-gray-700 shadow-sm'>";
            $html .= "<h4 class='text-xs font-bold text-gray-500 mb-3 tracking-wider flex items-center gap-2'><i class='ph-fill ph-check-square-offset text-purpura-500'></i> {$nomeCampoHtml}</h4>";
            $html .= "<div class='space-y-2'>";

            foreach ($regras as $regra) {
                $tipo = $regra['tipo_regra'] ?? 'padrao';
                $pontos = $regra['pontos'] ?? 0;
                $operador = $regra['operador'] ?? '=';
                $valor = $regra['valor'] ?? '';

                $valores = array_map('trim', explode(',', (string)$valor));
                $condicaoStr = match ($operador) {
                    '=' => "Igual a '{$valor}'",
                    '!=' => "Diferente de '{$valor}'",
                    '>=' => "Maior ou igual a {$valor}",
                    '<=' => "Menor ou igual a {$valor}",
                    '>' => "Maior que {$valor}",
                    '<' => "Menor que {$valor}",
                    'between' => "Entre " . ($valores[0] ?? '') . " e " . ($valores[1] ?? ''),
                    'in' => "Dentre: " . implode(' ou ', $valores),
                    default => "{$operador} {$valor}"
                };

                $pontosStr = $tipo === 'multiplicador_percentual' ? "+{$pontos}%" : "+{$pontos} pts";
                $condicaoHtml = e($condicaoStr);

                $atendida = false;
                foreach ($auditoria as $aud) {
                    $campoAuditoria = strtolower(trim($aud['campo_avaliado'] ?? ''));
                    $campoAtual = strtolower(trim($campo));
                    
                    if ($campoAuditoria === $campoAtual || str_contains($campoAuditoria, $campoAtual) || str_contains($campoAtual, $campoAuditoria)) {
                        if ($aud['pontos_ganhos'] == $pontos) {
                            $condAudLimpa = str_replace('Exigência: ', '', $aud['condicao'] ?? '');
                            
                            if ($condAudLimpa === $condicaoStr || str_contains($condAudLimpa, $condicaoStr) || str_contains($condicaoStr, $condAudLimpa)) {
                                $atendida = true;
                                break;
                            }
                            
                            if (in_array($operador, ['between', 'in'])) {
                                $allMatched = true;
                                foreach ($valores as $v) {
                                    if (!str_contains($condAudLimpa, trim($v))) {
                                        $allMatched = false;
                                        break;
                                    }
                                }
                                if ($allMatched) {
                                    $atendida = true;
                                    break;
                                }
                            }

                            if (!empty($valor) && str_contains($condAudLimpa, (string)$valor)) {
                                $atendida = true;
                                break;
                            }
                        }
                    }
                }

                $bgClass = $atendida ? 'bg-green-50 border-green-200 dark:bg-green-900/30 dark:border-green-800' : 'bg-white border-gray-100 dark:bg-gray-700 dark:border-gray-600';
                $icon = $atendida ? '<i class="ph-fill ph-check-circle text-green-500 text-lg"></i>' : '<i class="ph ph-circle text-gray-300 text-lg"></i>';
                $textColor = $atendida ? 'text-green-800 dark:text-green-400' : 'text-gray-700 dark:text-gray-300';
                $ptsColor = $atendida ? 'text-green-700 bg-green-100 dark:bg-green-900/50 px-2 py-0.5 rounded' : 'text-gray-400';

                $html .= "<div class='flex items-center justify-between p-3 rounded-lg border {$bgClass}'>";
                $html .= "<div class='flex items-center gap-3'>";
                $html .= $icon;
                $html .= "<span class='block text-sm font-bold {$textColor}'>{$condicaoHtml}</span>";
                $html .= "</div>";
                $html .= "<span class='font-black text-[10px] {$ptsColor}'>{$pontosStr}</span>";
                $html .= "</div>";
            }
            $html .= "</div></div>";
        }
        $html .= '</div>';

        if ($agrupadas->isEmpty()) {
            $html = '<div class="text-center py-8 text-gray-500"><i class="ph-fill ph-warning-circle text-4xl mb-2 text-gray-300"></i><p>Nenhuma regra configurada no ciclo.</p></div>';
        }

        $this->dispatch('load-quick-view', [
            'title' => 'Mapa de Regras: ' . $inscricao->nome,
            'subtitle' => 'Critérios avaliados e pontuados na auditoria',
            'icon' => 'ph-list-numbers',
            'maxWidth' => 'xl',
            'allowFullscreen' => true,
            'data' => [
                'Critérios e Acertos do Candidato' => $html
            ]
        ]);
    }

    #[Renderless]
    public function showContactInfo(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar contatos do candidato')) {
            return;
        }

        $inscricao = Inscricao::apenasVinculosPermitidos()->findOrFail($id);

        $email   = e($inscricao->email ?: 'Não informado');
        $celular = e($inscricao->celular ?: 'Não informado');

        $endereco = collect([
            $inscricao->logradouro, $inscricao->numero, $inscricao->complemento,
            $inscricao->bairro, $inscricao->cidade, $inscricao->estado, $inscricao->cep,
        ])->filter()->implode(', ');
        $enderecoHtml = e($endereco ?: 'Não preenchido');

        $html  = '<div class="space-y-5">';
        $html .= '<div class="bg-gray-50 dark:bg-gray-800 p-3 rounded-lg border border-gray-100 dark:border-gray-700"><span class="block text-[10px] font-bold text-gray-500 uppercase mb-1">E-mail</span><span class="block text-sm font-bold text-gray-900 dark:text-gray-100">'.$email.'</span></div>';
        $html .= '<div class="bg-gray-50 dark:bg-gray-800 p-3 rounded-lg border border-gray-100 dark:border-gray-700"><span class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Celular / Telefone</span><span class="block text-sm font-bold text-gray-900 dark:text-gray-100">'.$celular.'</span></div>';
        $html .= '<div class="bg-gray-50 dark:bg-gray-800 p-3 rounded-lg border border-gray-100 dark:border-gray-700"><span class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Endereço Completo</span><span class="block text-sm font-bold text-gray-900 dark:text-gray-100">'.$enderecoHtml.'</span></div>';

        if ($inscricao->nome_responsavel) {
            $html .= '<div class="pt-2 border-t border-gray-200 dark:border-gray-700">';
            $html .= '<div class="bg-blue-50 dark:bg-blue-900/30 p-3 rounded-lg border border-blue-100 dark:border-blue-800 mb-3"><span class="block text-[10px] font-bold text-blue-500 uppercase mb-1">Nome do Responsável</span><span class="block text-sm font-bold text-blue-900 dark:text-blue-100">'.e($inscricao->nome_responsavel).'</span></div>';
            $html .= '<div class="bg-blue-50 dark:bg-blue-900/30 p-3 rounded-lg border border-blue-100 dark:border-blue-800"><span class="block text-[10px] font-bold text-blue-500 uppercase mb-1">Contato do Responsável</span><span class="block text-sm font-bold text-blue-900 dark:text-blue-100">'.e($inscricao->telefone_responsavel ?: 'Não preenchido').'</span></div>';
            $html .= '</div>';
        }

        $html .= '</div>';

        $this->dispatch('load-quick-view', [
            'title' => 'Contatos do Candidato',
            'subtitle' => $inscricao->nome . ' • CPF: ' . $inscricao->cpf,
            'icon' => 'ph-address-book',
            'data' => [
                'Informações Pessoais' => $html,
            ],
        ]);
    }

    #[Renderless]
    public function showQuickView(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar ficha rápida da inscrição')) {
            return;
        }

        $inscricao = Inscricao::apenasVinculosPermitidos()
            ->with(['curso', 'unidade', 'turno', 'statusInscricao'])
            ->findOrFail($id);

        $u = auth()->user();
        $isDev = $u->hasRole('dev');
        $podeStatus = feature('inscricao.inscritos.status') && ($isDev || $u->can('inscricao.inscritos.status'));
        $podeDetalhar = feature('inscricao.inscritos.detalhar') && ($isDev || $u->can('inscricao.inscritos.detalhar'));

        if ($podeStatus && !$inscricao->legado) {
            $statusDisponiveis = StatusInscricao::orderBy('nome')->get();
            $botoesAcao = '<div class="flex flex-wrap gap-2 mt-2">';
            foreach ($statusDisponiveis as $st) {
                $corClass = $st->id == $inscricao->status_inscricao_id
                    ? 'bg-purpura-500 text-white border-purpura-500'
                    : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-700';
                $botoesAcao .= '<button type="button" @click="$dispatch(\'quick-change-status-crm\', { id: '.(int) $inscricao->id.', status: '.(int) $st->id.' })" class="px-3 py-1.5 text-[11px] uppercase font-bold border rounded shadow-sm transition-colors '.$corClass.'">'.e($st->nome).'</button>';
            }
            $botoesAcao .= '</div>';
        } else {
            $botoesAcao = '<span class="inline-block px-2.5 py-1 text-[11px] uppercase font-bold rounded border bg-gray-100 text-gray-700 border-gray-200">'.e($inscricao->statusInscricao->nome ?? 'Pendente').'</span>';
        }

        $renderValor = function ($v) {
            if (is_string($v) && (str_starts_with($v, 'inscricoes/') || str_starts_with($v, 'formularios/') || str_starts_with($v, 'pre_inscricoes/') || preg_match('/\.(pdf|jpg|jpeg|png|webp|mp4|mov|docx?|xlsx?)$/i', $v))) {
                $url = e(asset('storage/' . $v));
                $nomeArquivo = e(basename($v));
                $isImagem = preg_match('/\.(jpg|jpeg|png|webp|gif)$/i', $v);

                if ($isImagem) {
                    return '<div class="flex items-center gap-2 mt-1"><img src="'.$url.'" loading="lazy" class="w-10 h-10 rounded object-cover border border-gray-200 shrink-0"><a href="'.$url.'" target="_blank" rel="noopener" class="text-purpura-600 hover:underline font-bold text-xs truncate max-w-[180px]">'.$nomeArquivo.' ↗</a></div>';
                }
                return '<a href="'.$url.'" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-purpura-600 hover:underline font-bold text-xs mt-1"><i class="ph ph-file-text text-base"></i> '.$nomeArquivo.' ↗</a>';
            }
            return e((string) $v);
        };

        $detalhesDinamicos = '';
        if ($inscricao->dados_dinamicos && is_array($inscricao->dados_dinamicos)) {
            $detalhesDinamicos .= '<div class="mt-2 grid grid-cols-1 gap-2">';
            foreach ($inscricao->dados_dinamicos as $chave => $valor) {
                $htmlConteudo = is_array($valor)
                    ? '<div class="flex flex-col gap-1">'.implode('', array_map($renderValor, $valor)).'</div>'
                    : $renderValor($valor);

                $detalhesDinamicos .= '<div class="bg-gray-50 dark:bg-gray-800 p-2.5 rounded border border-gray-100 dark:border-gray-700">'
                    .'<span class="block text-[10px] uppercase text-gray-500 font-bold mb-0.5">'.e(str_replace('_', ' ', (string) $chave)).'</span>'
                    .'<span class="text-sm font-medium text-gray-900 dark:text-gray-200">'.($htmlConteudo ?: '-').'</span>'
                    .'</div>';
            }
            $detalhesDinamicos .= '</div>';
        } else {
            $detalhesDinamicos = '<span class="text-gray-500 text-sm italic">Nenhum dado complementar registrado.</span>';
        }

        $acoes = '<div class="flex flex-col gap-2 mt-2">'
            .'<button type="button" @click="$dispatch(\'open-regras-crm\', { id: '.(int) $inscricao->id.' })" class="w-full text-left text-[11px] font-bold text-purpura-600 hover:text-purpura-800 bg-purpura-50 hover:bg-purpura-100 border border-purpura-200 px-3 py-2 rounded transition-colors uppercase tracking-wider inline-flex items-center gap-1.5 shadow-sm">'
            .'<i class="ph-bold ph-list-numbers text-sm"></i> Visualizar Acertos (Mapa de Regras)</button>';

        if ($podeDetalhar) {
            $acoes .= '<a href="'.e(route('inscricoes.show', $inscricao->id)).'" target="_blank" rel="noopener" class="w-full text-left text-[11px] font-bold text-gray-600 hover:text-gray-800 bg-gray-50 hover:bg-gray-100 border border-gray-200 px-3 py-2 rounded transition-colors uppercase tracking-wider inline-flex items-center gap-1.5 shadow-sm">'
                .'<i class="ph-bold ph-arrow-square-out text-sm"></i> Ficha Completa &amp; Auditoria</a>';
        }
        $acoes .= '</div>';

        $this->dispatch('load-quick-view', [
            'title' => $inscricao->nome,
            'subtitle' => 'CPF: ' . $inscricao->cpf . ' • ' . $inscricao->email,
            'icon' => 'ph-user-focus',
            'data' => [
                'Status' => $botoesAcao,
                'Interesse' => '<div class="text-sm"><b>Unidade:</b> '.e($inscricao->unidade->nome ?? '-').'<br><b>Curso:</b> '.e($inscricao->curso->nome ?? '-').'</div>',
                'Informações do Formulário' => $detalhesDinamicos,
                'Ações' => $acoes,
            ],
        ]);
    }

    private function verificarAntiSpam($inscricoesValidas, $statusId, $isLote)
    {
        $statusNovo = StatusInscricao::find($statusId);
        $eventoGatilho = 'inscricao.status.' . Str::slug($statusNovo->nome, '_');
        $automacao = \App\Modules\Comunicacao\Domain\Models\Automacao::where('evento_gatilho', $eventoGatilho)->where('status', true)->first();

        $conflitos = [];
        if ($automacao && $inscricoesValidas->isNotEmpty()) {
            $idsJaReceberam = \App\Modules\Comunicacao\Domain\Models\Comunicado::where('template_id', $automacao->template_id)
                ->whereIn('inscricao_id', $inscricoesValidas->pluck('id'))
                ->pluck('inscricao_id')
                ->flip();

            foreach ($inscricoesValidas as $insc) {
                if ($idsJaReceberam->has($insc->id)) {
                    $conflitos[] = ['id' => $insc->id, 'nome' => $insc->nome, 'email' => $insc->email];
                }
            }
        }

        $idsValidos = $inscricoesValidas->pluck('id')->toArray();

        if (count($conflitos) > 0) {
            $this->conflitosAntiSpam = $conflitos;
            $this->acaoPendenteStatusId = $statusId;
            $this->acaoPendenteIds = $idsValidos;
            $this->acaoPendenteNomeStatus = $statusNovo->nome;
            
            $this->modalAntiSpamAberto = true;
            $this->reset(['selecionados', 'statusDestinoLote']);
            return; 
        }

        $this->executarMudancaStatusFinal($idsValidos, $statusId);
    }

    public function removerConflitoAntiSpam($idConflito)
    {
        $this->conflitosAntiSpam = array_values(array_filter($this->conflitosAntiSpam, fn($c) => $c['id'] != $idConflito));
        $this->acaoPendenteIds = array_values(array_diff($this->acaoPendenteIds, [$idConflito]));

        if (empty($this->conflitosAntiSpam)) {
            if (empty($this->acaoPendenteIds)) {
                $this->cancelarAntiSpam();
                $this->dispatch('erro', msg: 'Nenhuma inscrição restou para ser processada.');
                return;
            }
            $this->prosseguirComReenvioAntiSpam();
        }
    }

    public function prosseguirComReenvioAntiSpam()
    {
        $this->executarMudancaStatusFinal($this->acaoPendenteIds, $this->acaoPendenteStatusId);
        $this->cancelarAntiSpam();
    }

    public function cancelarAntiSpam()
    {
        $this->modalAntiSpamAberto = false;
        $this->conflitosAntiSpam = [];
        $this->acaoPendenteStatusId = null;
        $this->acaoPendenteIds = [];
        $this->acaoPendenteNomeStatus = '';
    }

    private function executarMudancaStatusFinal(array $ids, int $statusId): void
    {
        if (!$this->autorizarAcao('inscricao.status.alterar_lote', 'alterar status em lote')) {
            return;
        }

        $statusNovo = StatusInscricao::find($statusId);
        if (!$statusNovo) {
            $this->dispatch('erro', msg: 'Status de destino não encontrado.');
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $qtd = count($ids);

        if ($qtd === 0) {
            return;
        }

        if ($qtd <= 10) {
            $eventoGatilho = 'inscricao.status.' . Str::slug($statusNovo->nome, '_');

            // Só registros que o usuário enxerga (global scopes aplicados pelo model)
            $inscricoes = Inscricao::whereIn('id', $ids)->get();

            DB::transaction(function () use ($inscricoes, $statusId) {
                foreach ($inscricoes as $insc) {
                    $insc->status_inscricao_id = $statusId;
                    $insc->save();
                }
            });

            // Automações depois de gravar, fora da transação
            foreach ($inscricoes as $insc) {
                AutomacaoService::disparar($eventoGatilho, $insc);
            }

            $this->reset(['selecionados', 'statusDestinoLote']);
            $this->dispatch('sucesso', msg: 'Status atualizado com sucesso!');
            return;
        }

        $tracking = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'atualizacao_lote',
            'formato'            => 'system',
            'arquivo_nome'       => "Alteração de Status via Fluxo: {$qtd} registros para '{$statusNovo->nome}'",
            'status'             => 'na_fila',
            'total_linhas'       => $qtd,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\ProcessarStatusEmLoteJob($tracking->id, $ids, $statusId))->afterResponse();
        $this->dispatch('tarefa-iniciada');

        $this->reset(['selecionados', 'statusDestinoLote']);
        $this->dispatch('sucesso', msg: "Ação autorizada! {$qtd} registros enviados para processamento.");
    }

    public function render()
    {
        $ciclo = !empty($this->cicloId) ? Ciclo::with('statusPipeline')->find($this->cicloId) : null;

        $colunas = ($ciclo && $ciclo->statusPipeline && $ciclo->statusPipeline->isNotEmpty())
            ? $ciclo->statusPipeline
            : StatusInscricao::orderBy('id', 'asc')->get();

        $queryBase = $this->buildBaseQuery();

        $totaisRaw = (clone $queryBase)
            ->selectRaw('inscricoes.status_inscricao_id, count(*) as total')
            ->groupBy('inscricoes.status_inscricao_id')
            ->pluck('total', 'status_inscricao_id');

        $totalInscricoes = (int) $totaisRaw->sum();

        $resumo          = [];
        $colunasComDados = [];
        $caseParts       = [];

        foreach ($colunas as $col) {
            $totalColuna = (int) ($totaisRaw[$col->id] ?? 0);
            $resumo[$col->id] = [
                'nome'  => $col->nome,
                'total' => $totalColuna,
            ];

            if ($totalColuna > 0) {
                $colIdInt          = (int) $col->id;
                $limite            = (int) ($this->limitesPorColuna[$colIdInt] ?? 7);
                $colunasComDados[] = $colIdInt;
                $caseParts[]       = "WHEN {$colIdInt} THEN {$limite}";
            }
        }

        $inscricoesGrupadas = [];

        if (!empty($colunasComDados)) {
            $orderSql = match ($this->ordenacao) {
                'nome_asc'                     => 'inscricoes.nome ASC, inscricoes.id ASC',
                'nome_desc'                    => 'inscricoes.nome DESC, inscricoes.id DESC',
                'posicao_ranking_geral_asc'    => 'inscricoes.posicao_ranking_geral ASC NULLS LAST, inscricoes.pontuacao_total DESC, inscricoes.id ASC',
                'posicao_ranking_geral_desc'   => 'inscricoes.posicao_ranking_geral DESC NULLS LAST, inscricoes.pontuacao_total ASC, inscricoes.id DESC',
                'pontuacao_asc'                => 'inscricoes.pontuacao_total ASC, inscricoes.id ASC',
                'pontuacao_desc'               => 'inscricoes.pontuacao_total DESC, inscricoes.id DESC',
                'posicao_ranking_unidade_asc'  => 'inscricoes.posicao_ranking_unidade ASC NULLS LAST, inscricoes.id ASC',
                'posicao_ranking_unidade_desc' => 'inscricoes.posicao_ranking_unidade DESC NULLS LAST, inscricoes.id DESC',
                'recentes'                     => 'inscricoes.created_at DESC, inscricoes.id DESC',
                default                        => 'inscricoes.posicao_ranking_geral ASC NULLS LAST, inscricoes.id ASC',
            };

            $caseLimitSql = 'CASE status_inscricao_id ' . implode(' ', $caseParts) . ' ELSE 7 END';

            $subQuery = (clone $queryBase)
                ->whereIn('inscricoes.status_inscricao_id', $colunasComDados)
                ->select([
                    'inscricoes.id',
                    'inscricoes.nome',
                    'inscricoes.status_inscricao_id',
                    'inscricoes.unidade_id',
                    'inscricoes.curso_id',
                    'inscricoes.turno_id',
                    'inscricoes.pontuacao_total',
                    'inscricoes.posicao_ranking_geral',
                    'inscricoes.posicao_ranking_unidade',
                    'inscricoes.posicao_ranking_curso',
                    'inscricoes.possui_deficiencia',
                    'inscricoes.natureza_deficiencia',
                    'inscricoes.legado',
                    'inscricoes.updated_at',
                ])
                ->selectRaw("(COALESCE(NULLIF(inscricoes.dados_dinamicos->>'laudo_pcd', ''), '') <> '') as tem_laudo_pcd")
                ->selectRaw("ROW_NUMBER() OVER (PARTITION BY inscricoes.status_inscricao_id ORDER BY {$orderSql}) as kanban_rn");

            $cardsTodos = Inscricao::withoutGlobalScopes()
                ->fromSub($subQuery, 'inscricoes')
                ->whereRaw("kanban_rn <= ({$caseLimitSql})")
                ->orderBy('status_inscricao_id')
                ->orderBy('kanban_rn')
                ->with([
                    'curso:id,nome',
                    'unidade:id,nome',
                    'turno:id,nome',
                ])
                ->get();

            $agrupado = $cardsTodos->groupBy('status_inscricao_id');
            foreach ($colunas as $col) {
                $inscricoesGrupadas[$col->id] = $agrupado->get($col->id, collect());
            }
        } else {
            foreach ($colunas as $col) {
                $inscricoesGrupadas[$col->id] = collect();
            }
        }

        $user        = auth()->user();
        $cacheUniKey = $user->hasRole('dev') ? 'kanban_unidades_dev' : 'kanban_unidades_u_' . $user->id;
        $unidadesDb  = Cache::remember($cacheUniKey, 600, function () use ($user) {
            $q = Unidade::select('id', 'nome')->whereIn('status', ['Ativa', '1', true])->orderBy('nome');
            if (!$user->hasRole('dev') && method_exists($user, 'unidades') && $user->unidades()->count() > 0) {
                $q->whereIn('id', $user->unidades->pluck('id'));
            }
            return $q->get();
        });

        if ($unidadesDb->count() === 1 && empty($this->filtroUnidade)) {
            $this->filtroUnidade = $unidadesDb->first()->id;
        }

        $ciclosDb = Cache::remember('kanban_ciclos_lista', 600, fn() => Ciclo::orderByDesc('id')->pluck('nome', 'id')->toArray());

        return view('livewire.registration.kanban-board', [
            'ciclo'              => $ciclo,
            'ciclosDb'           => $ciclosDb,
            'colunas'            => $colunas,
            'inscricoesGrupadas' => $inscricoesGrupadas,
            'unidadesDb'         => $unidadesDb,
            'resumo'             => $resumo,
            'totalInscricoes'    => $totalInscricoes,
            'relacaoVagas'       => $this->relacaoVagas,
        ]);
    }
}