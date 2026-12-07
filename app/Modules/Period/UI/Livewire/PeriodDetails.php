<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use App\Models\Ciclo;
use App\Models\Curso;
use App\Models\Inscricao;
use App\Models\StatusInscricao;
use App\Models\CampoFormulario;
use Livewire\WithPagination;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;

#[Layout('components.layouts.app')]
#[Title('Detalhes do Ciclo')]
class PeriodDetails extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    public Ciclo $ciclo;
    public string $modelClass = \App\Models\Ciclo::class; 
    public bool $unicoAtivo = true;
    
    public $abaAtiva = 'visao-geral'; 

    public $filtroNome = '';
    public $filtroStatus = '';
    public $filtroUnidade = '';
    public $filtroTurno = '';
    public $filtroCurso = '';

    public $filtroUnidadeVagas = '';
    public $filtroCursoVagas = '';
    public $filtroTurnoVagas = '';

    public array $selecionadas = [];
    public bool $modalLoteAberto = false;
    public $novoStatusId = '';

    public array $breadcrumbs = [];
    
    public array $regrasDecodificadas = [];

    public function mount($id, ?string $slug = null)
    {
        $this->autorizarTela('inscricao.ciclo.detalhar', 'detalhes do ciclo');

        $this->ciclo = Ciclo::with(['cursos', 'unidades', 'turnos', 'fases'])->findOrFail($id);
        
        $this->regrasDecodificadas = is_string($this->ciclo->regras_pontuacao) 
            ? json_decode($this->ciclo->regras_pontuacao, true) 
            : ($this->ciclo->regras_pontuacao ?? []);
        
        $this->breadcrumbs = BreadcrumbHelper::generate();
        $this->permiteGrid = true;
    }

    public function toggleStatus($id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.status', 'alterar status do ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        $novoStatus = !$ciclo->status;

        // Se for um ciclo regular sendo ativado, desativa apenas os outros ciclos regulares
        if ($novoStatus && ($ciclo->tipo_ciclo ?? 'regular') === 'regular') {
            Ciclo::where('tipo_ciclo', 'regular')
                ->where('id', '!=', $ciclo->id)
                ->update(['status' => false]);
        }

        $ciclo->update(['status' => $novoStatus]);
        $this->ciclo->refresh();
        $this->dispatch('sucesso', msg: 'Status do ciclo atualizado com sucesso!');
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtroUnidade', 'filtroTurno', 'filtroCurso', 'filtroNome', 'filtroStatus'])) {
            $this->resetPage();
            $this->desmarcarTodas();
        }
    }

    public function limparFiltrosVagas()
    {
        $this->reset(['filtroUnidadeVagas', 'filtroCursoVagas', 'filtroTurnoVagas']);
    }

    public function limparFiltros()
    {
        $this->reset(['filtroNome', 'filtroStatus', 'filtroUnidade', 'filtroTurno', 'filtroCurso']);
        $this->resetPage();
        $this->desmarcarTodas();
    }

    protected function obterQueryFiltrada()
    {
        $query = Inscricao::with(['curso', 'unidade', 'turno', 'statusInscricao'])
                          ->where('ciclo_id', $this->ciclo->id);
        
        if (!empty($this->filtroNome)) {
            $query->where(function($q) {
                $q->where('nome', 'ilike', '%' . $this->filtroNome . '%')
                  ->orWhere('cpf', 'like', '%' . $this->filtroNome . '%');
            });
        }
        if (!empty($this->filtroStatus)) $query->where('status_inscricao_id', $this->filtroStatus);
        if (!empty($this->filtroUnidade)) $query->where('unidade_id', $this->filtroUnidade);
        if (!empty($this->filtroTurno)) $query->where('turno_id', $this->filtroTurno);
        if (!empty($this->filtroCurso)) $query->where('curso_id', $this->filtroCurso);

        return $query; 
    }
    
    private function aplicarMudancaDeStatus($inscricoes, $statusId)
    {
        $statusNovo = StatusInscricao::find($statusId);
        if (!$statusNovo) return;

        foreach ($inscricoes as $inscricao) {
            if ($inscricao->legado) continue;
            $inscricao->status_inscricao_id = $statusId;
            $inscricao->save();
        }
    }

    public function criarAcessosEmLote(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.criar_acesso', 'criar acessos de estudante em lote')) {
            return;
        }

        if (empty($this->selecionadas)) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição.');
            return;
        }

        $inscricoes = Inscricao::where('ciclo_id', $this->ciclo->id)
            ->whereIn('id', $this->selecionadas)
            ->where('legado', false)
            ->get();

        $criados = 0;
        $ativados = 0;
        $ignorados = 0;

        foreach ($inscricoes as $insc) {
            $res = \App\Modules\Student\Services\StudentAccessService::garantirAcesso(
                $insc,
                marcarMatriculado: false,
                dispararNotificacao: true
            );

            if (!$res['ok']) $ignorados++;
            elseif ($res['criado']) $criados++;
            elseif (!$res['ja_existia_ativo']) $ativados++;
        }

        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: "Acessos processados: {$criados} criado(s), {$ativados} reativado(s)" . ($ignorados > 0 ? ", {$ignorados} sem e-mail." : '.'));
    }

    #[On('quick-change-status')]
    public function alterarStatusQuickView($id, $status)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status da inscrição')) {
            return;
        }

        $inscricao = Inscricao::find($id);
        if ($inscricao) {
            $this->aplicarMudancaDeStatus([$inscricao], $status);
            $this->dispatch('sucesso', msg: 'Status atualizado com sucesso!');
            $this->showQuickView($id);
        }
    }

    public function gerarLinkRetomada(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.retomar', 'gerar link de retomada de inscrição')) {
            return;
        }

        $inscricao = Inscricao::findOrFail($id);
        $token = \Illuminate\Support\Facades\Crypt::encrypt($inscricao->id);
        $urlRetomada = route('inscricao.retomar', ['token' => $token]);

        $this->dispatch('sucesso', msg: 'Link de Retomada gerado! Copiado para a área de transferência.');
        $this->dispatch('copiar-para-clipboard', text: $urlRetomada);
    }

    public function showQuickView(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar ficha rápida da inscrição')) {
            return;
        }

        $inscricao = Inscricao::with(['curso', 'unidade', 'turno', 'statusInscricao'])->findOrFail($id);
        $podeAlterarStatus = feature('inscricao.inscritos.status') && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.inscritos.status'));

        if ($podeAlterarStatus) {
            $statusDisponiveis = StatusInscricao::orderBy('nome')->get();
            $botoesAcao = '<div class="flex flex-wrap gap-2 mt-2">';

            foreach ($statusDisponiveis as $st) {
                $corClass = $st->id == $inscricao->status_inscricao_id
                    ? 'bg-purpura-500 text-white border-purpura-500'
                    : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-700';
                $botoesAcao .= '<button @click="$dispatch(\'quick-change-status\', { id: '.$id.', status: '.$st->id.' })" class="px-3 py-1.5 text-[11px] uppercase font-bold border rounded shadow-sm transition-colors '.$corClass.'">'.$st->nome.'</button>';
            }
            $botoesAcao .= '</div>';
        } else {
            $statusNome = e($inscricao->statusInscricao->nome ?? 'Pendente');
            $botoesAcao = '<span class="inline-block px-2.5 py-1 text-[11px] uppercase font-bold rounded border bg-gray-100 text-gray-700 border-gray-200">'.$statusNome.'</span>';
        }

        $detalhesDinamicos = '';
        if ($inscricao->dados_dinamicos) {
            $detalhesDinamicos .= '<div class="mt-2 grid grid-cols-1 gap-2">';
            foreach ($inscricao->dados_dinamicos as $chave => $valor) {
                $valorFormatado = is_array($valor) ? implode(', ', $valor) : $valor;
                $detalhesDinamicos .= '<div class="bg-gray-50 dark:bg-gray-800 p-2 rounded border border-gray-100 dark:border-gray-700"><span class="block text-[10px] uppercase text-gray-500 font-bold">'.str_replace('_', ' ', $chave).'</span><span class="text-sm font-medium text-gray-900 dark:text-gray-200">'.($valorFormatado ?: '-').'</span></div>';
            }
            $detalhesDinamicos .= '</div>';
        } else {
            $detalhesDinamicos = '<span class="text-gray-500 text-sm italic">Nenhum dado complementar.</span>';
        }

        $dadosQuickView = [
            'Status do Candidato'       => $botoesAcao,
            'Interesse Acadêmico'       => '<div class="text-sm"><b>Unidade:</b> '.($inscricao->unidade->nome ?? '-').'<br><b>Curso:</b> '.($inscricao->curso->nome ?? '-').'<br><b>Turno:</b> '.($inscricao->turno->nome ?? '-').'</div>',
            'Informações do Formulário' => $detalhesDinamicos,
            'Pontuação'                 => '<span class="font-bold text-purpura-600 text-2xl">'.$inscricao->pontuacao_total.' pts</span>',
        ];

        if (feature('inscricao.inscritos.detalhar') && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.inscritos.detalhar'))) {
            $dadosQuickView['Ações Extras'] = '<a href="'.route('inscricoes.show', $inscricao->id).'" class="font-bold text-purpura-600 hover:underline">Ver Auditoria Completa</a>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => $inscricao->nome,
            'subtitle' => 'CPF: ' . $inscricao->cpf . ' • ' . $inscricao->email,
            'icon'     => 'ph-user-focus',
            'data'     => $dadosQuickView,
        ]);
    }

    public function selecionarQuantidade($quantidade)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.selecionar', 'selecionar inscrições em lote')) {
            return;
        }

        $this->selecionadas = $this->obterQueryFiltrada()->limit($quantidade)->pluck('id')->map(fn($id) => (string) $id)->toArray();
    }

    public function desmarcarTodas() { $this->selecionadas = []; }
    
    public function abrirModalLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status de inscrições em lote')) {
            return;
        }

        if (count($this->selecionadas) === 0) return;
        $this->novoStatusId = '';
        $this->modalLoteAberto = true;
    }

    public function salvarStatusEmLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status de inscrições em lote')) {
            return;
        }

        $this->validate(['novoStatusId' => 'required', 'selecionadas' => 'required|array|min:1']);
        $inscricoes = Inscricao::whereIn('id', $this->selecionadas)->get();
        $this->aplicarMudancaDeStatus($inscricoes, $this->novoStatusId);
        $this->modalLoteAberto = false;
        $this->desmarcarTodas(); 
        $this->dispatch('sucesso', msg: 'Status alterado em lote com sucesso!');
    }

    public function alterarStatusLoteRapido($statusId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status de inscrições em lote')) {
            return;
        }
        
        if (count($this->selecionadas) === 0) return;
        $inscricoes = Inscricao::whereIn('id', $this->selecionadas)->get();
        $this->aplicarMudancaDeStatus($inscricoes, $statusId);
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: 'Status alterado rapidamente com sucesso!');
    }

    public function recalcularPontuacoes()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'recalcular pontuações do ciclo')) {
            return;
        }
        
        $trackingScore = \App\Models\SystemTask::create([
            'user_id' => auth()->id(), 'tipo' => 'inscricoes', 'operacao' => 'recalculo', 'formato' => 'system',
            'arquivo_nome' => '1/2: Recálculo de Pontuação (' . $this->ciclo->nome . ')', 'status' => 'na_fila', 'total_linhas' => 0, 'linhas_processadas' => 0,
        ]);

        $trackingRank = \App\Models\SystemTask::create([
            'user_id' => auth()->id(), 'tipo' => 'inscricoes', 'operacao' => 'ranking', 'formato' => 'system',
            'arquivo_nome' => '2/2: Geração de Ranking (' . $this->ciclo->nome . ')', 'status' => 'na_fila', 'total_linhas' => 0, 'linhas_processadas' => 0,
        ]);

        \Illuminate\Support\Facades\Bus::chain([
            new \App\Jobs\RecalcularPontuacoesGlobaisJob($trackingScore->id, $this->ciclo->id),
            new \App\Jobs\GerarRankingGlobalJob($trackingRank->id, $this->ciclo->id)
        ])->dispatch();
        
        $this->dispatch('sucesso', msg: "Processamento iniciado! Acompanhe o progresso no Gerenciador de Integrações.");
    }

    public function gerarRanking()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'gerar ranking do ciclo')) {
            return;
        }

        $tracking = \App\Models\SystemTask::create([
            'user_id' => auth()->id(), 'tipo' => 'inscricoes', 'operacao' => 'ranking', 'formato' => 'system',
            'arquivo_nome' => 'Geração de Ranking: ' . $this->ciclo->nome, 'status' => 'na_fila', 'total_linhas' => 0, 'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\GerarRankingGlobalJob($tracking->id, $this->ciclo->id))->afterResponse();
        $this->dispatch('tarefa-iniciada');
        $this->dispatch('sucesso', msg: "O motor de Ranking foi iniciado. Acompanhe a barra de progresso no Gerenciador de Integrações (I/O).");
    }

    public function getHeadersProperty()
    {
        return [
            ['key' => 'checkbox', 'label' => '', 'sortable' => false, 'class' => 'w-10 text-center'],
            ['key' => 'id', 'label' => 'ID', 'sortable' => true],
            ['key' => 'nome', 'label' => 'Candidato', 'sortable' => true],
            ['key' => 'curso_id', 'label' => 'Curso', 'sortable' => false],
            ['key' => 'etapa_atual', 'label' => 'Etapa', 'sortable' => true],
            ['key' => 'pontuacao_total', 'label' => 'Pontuação / Ranking', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => false],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right'],
        ];
    }

    public function render()
    {
        $queryBase = $this->obterQueryFiltrada()->apenasVinculosPermitidos();
        
        $metricas = [
            ['label' => 'Total', 'value' => (clone $queryBase)->count(), 'color_text' => 'text-blue-600 dark:text-blue-400', 'color_bg' => 'bg-blue-100 dark:bg-blue-900/30'],
            ['label' => 'Aprovados', 'value' => (clone $queryBase)->whereHas('statusInscricao', fn ($q) => $q->where('nome', 'Aprovado'))->count(), 'color_text' => 'text-green-600 dark:text-green-400', 'color_bg' => 'bg-green-100 dark:bg-green-900/30'],
            ['label' => 'Reprovados', 'value' => (clone $queryBase)->whereHas('statusInscricao', fn ($q) => $q->where('nome', 'Reprovado'))->count(), 'color_text' => 'text-red-600 dark:text-red-400', 'color_bg' => 'bg-red-100 dark:bg-red-900/30'],
            ['label' => 'Pendentes', 'value' => (clone $queryBase)->whereHas('statusInscricao', fn ($q) => $q->whereNotIn('nome', ['Aprovado', 'Reprovado']))->count(), 'color_text' => 'text-yellow-600 dark:text-yellow-400', 'color_bg' => 'bg-yellow-100 dark:bg-yellow-900/30'],
        ];

        if ($this->ordenacaoCampo) {
            $queryBase->orderBy($this->ordenacaoCampo, $this->ordenacaoDirecao);
        } else {
            $queryBase->orderBy('id', 'desc');
        }

        $inscricoes = $queryBase->paginate($this->porPagina);

        $camposDinamicos = CampoFormulario::where('ciclo_id', $this->ciclo->id)
            ->whereNotIn('tipo', ['config'])
            ->orderBy('etapa')
            ->orderBy('ordem')
            ->get();

        $queryVagas = \App\Models\OfertaVaga::with(['unidade', 'curso', 'turno'])
            ->where('ciclo_id', $this->ciclo->id)
            ->select('ofertas_vagas.*')
            ->addSelect([
                'preenchidas' => \App\Models\Inscricao::selectRaw('COUNT(*)')
                    ->whereColumn('inscricoes.unidade_id', 'ofertas_vagas.unidade_id')
                    ->whereColumn('inscricoes.curso_id', 'ofertas_vagas.curso_id')
                    ->whereColumn('inscricoes.turno_id', 'ofertas_vagas.turno_id')
                    ->where('inscricoes.ciclo_id', $this->ciclo->id)
                    ->whereHas('statusInscricao', function ($q) {
                        $q->whereIn('nome', ['Aprovado', 'aprovado', 'Selecionado', 'selecionado']);
                    })
            ]);

        $user = auth()->user();
        if (!$user->temVisaoGlobal('ciclos')) {
            $idsUnidades = $user->unidades->pluck('id')->toArray();
            $idsCursos = $user->cursos->pluck('id')->toArray();
            $idsTurnos = $user->turnos->pluck('id')->toArray();

            $queryVagas->whereIn('unidade_id', count($idsUnidades) > 0 ? $idsUnidades : [0])
                       ->whereIn('curso_id', count($idsCursos) > 0 ? $idsCursos : [0])
                       ->whereIn('turno_id', count($idsTurnos) > 0 ? $idsTurnos : [0]);
        }

        if (!empty($this->filtroUnidadeVagas)) $queryVagas->where('unidade_id', $this->filtroUnidadeVagas);
        if (!empty($this->filtroCursoVagas)) $queryVagas->where('curso_id', $this->filtroCursoVagas);
        if (!empty($this->filtroTurnoVagas)) $queryVagas->where('turno_id', $this->filtroTurnoVagas);

        $ofertasVagas = $queryVagas->orderBy('id', 'asc')->get();

        $datasMetricasRaw = is_string($this->ciclo->datas_metricas)
            ? (json_decode($this->ciclo->datas_metricas, true) ?: [])
            : (is_array($this->ciclo->datas_metricas) ? $this->ciclo->datas_metricas : []);

        $totalInscritosCiclo = Inscricao::where('ciclo_id', $this->ciclo->id)
            ->apenasVinculosPermitidos()
            ->count();

        $metricasPorIntervalo = [];
        foreach ($datasMetricasRaw as $dm) {
            if (empty($dm['data_inicio'])) {
                continue;
            }

            $inicioIntervalo = \Carbon\Carbon::parse($dm['data_inicio']);
            $fimIntervalo    = !empty($dm['data_fim']) ? \Carbon\Carbon::parse($dm['data_fim']) : null;

            $qIntervalo = Inscricao::where('ciclo_id', $this->ciclo->id)
                ->apenasVinculosPermitidos()
                ->whereRaw('COALESCE(data_inscricao, created_at) >= ?', [$inicioIntervalo->format('Y-m-d H:i:s')]);

            if ($fimIntervalo) {
                $qIntervalo->whereRaw('COALESCE(data_inscricao, created_at) <= ?', [$fimIntervalo->format('Y-m-d H:i:s')]);
            }

            $qtdIntervalo = $qIntervalo->count();
            $metricasPorIntervalo[] = [
                'nome'        => $dm['nome'] ?? 'Intervalo',
                'data_inicio' => $inicioIntervalo->format('d/m/Y H:i'),
                'data_fim'    => $fimIntervalo ? $fimIntervalo->format('d/m/Y H:i') : 'Em aberto',
                'total'       => $qtdIntervalo,
                'percentual'  => $totalInscritosCiclo > 0 ? round(($qtdIntervalo / $totalInscritosCiclo) * 100, 1) : 0,
            ];
        }

        return view('livewire.period.period-details', [
            'registros'            => $inscricoes,
            'metricas'             => $metricas,
            'metricasPorIntervalo' => $metricasPorIntervalo,
            'ofertasVagas'         => $ofertasVagas,
            'camposDinamicos'      => $camposDinamicos,
            'statusInscricoesDb'   => StatusInscricao::orderBy('nome')->get(),
            'unidadesDb'           => \App\Modules\Unidade\Domain\Models\Unidade::whereIn('status', ['Ativa', '1', true])->get(),
            'turnosDb'             => \App\Modules\Turno\Domain\Models\Turno::orderBy('nome')->get(),
            'cursosDisponiveis'    => Curso::whereIn('status', ['Ativo', 'ativo', '1', 1, true])->orderBy('nome')->get(),
        ]);
    }
}