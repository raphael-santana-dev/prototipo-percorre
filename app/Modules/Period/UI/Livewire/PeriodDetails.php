<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Ciclo;
use App\Models\Inscricao;
use App\Models\OfertaVaga;
use App\Models\StatusInscricao;
use App\Models\CampoFormulario;
use App\Models\SystemTask;
use App\Modules\Unidade\Domain\Models\Unidade;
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

        $this->ciclo = Ciclo::with(['cursos:id,nome', 'unidades:id,nome', 'turnos:id,nome', 'fases'])->findOrFail($id);

        $regras = is_string($this->ciclo->regras_pontuacao)
            ? json_decode($this->ciclo->regras_pontuacao, true)
            : $this->ciclo->regras_pontuacao;

        $this->regrasDecodificadas = is_array($regras) ? $regras : [];
        $this->breadcrumbs         = BreadcrumbHelper::generate();
        $this->permiteGrid         = true;
    }

    public function toggleStatus($id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.status', 'alterar status do ciclo')) {
            return;
        }

        $ciclo      = Ciclo::findOrFail($id);
        $novoStatus = !$ciclo->status;

        DB::transaction(function () use ($ciclo, $novoStatus) {
            if ($novoStatus && ($ciclo->tipo_ciclo ?? 'regular') === 'regular') {
                Ciclo::where('tipo_ciclo', 'regular')
                    ->where('id', '!=', $ciclo->id)
                    ->update(['status' => false]);
            }

            $ciclo->update(['status' => $novoStatus]);
        });

        Cache::forget('ciclos_anos_disponiveis');
        Cache::forget('filtros_registration_arr');
        Cache::forget('kanban_ciclos_lista');

        $this->ciclo->refresh();
        $this->dispatch('sucesso', msg: 'Status do ciclo atualizado com sucesso!');
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtroUnidade', 'filtroTurno', 'filtroCurso', 'filtroNome', 'filtroStatus'], true)) {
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
        $query = Inscricao::query()
            ->select([
                'inscricoes.id',
                'inscricoes.ciclo_id',
                'inscricoes.nome',
                'inscricoes.cpf',
                'inscricoes.curso_id',
                'inscricoes.unidade_id',
                'inscricoes.etapa_atual',
                'inscricoes.pontuacao_total',
                'inscricoes.posicao_ranking_geral',
                'inscricoes.posicao_ranking',
                'inscricoes.status_inscricao_id',
                'inscricoes.legado',
            ])
            ->with([
                'curso:id,nome',
                'unidade:id,nome',
                'statusInscricao:id,nome,cor',
            ])
            ->where('inscricoes.ciclo_id', $this->ciclo->id);

        if (!empty($this->filtroNome)) {
            $query->where(function ($q) {
                $q->where('inscricoes.nome', 'ilike', '%' . $this->filtroNome . '%')
                  ->orWhere('inscricoes.cpf', 'like', '%' . $this->filtroNome . '%');
            });
        }

        if (!empty($this->filtroStatus)) $query->where('inscricoes.status_inscricao_id', $this->filtroStatus);
        if (!empty($this->filtroUnidade)) $query->where('inscricoes.unidade_id', $this->filtroUnidade);
        if (!empty($this->filtroTurno)) $query->where('inscricoes.turno_id', $this->filtroTurno);
        if (!empty($this->filtroCurso)) $query->where('inscricoes.curso_id', $this->filtroCurso);

        return $query;
    }

    private function atualizarStatusIds(array $ids, int $statusId): int
    {
        $idsLimpos = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($idsLimpos) || !StatusInscricao::where('id', $statusId)->exists()) {
            return 0;
        }

        return Inscricao::where('ciclo_id', $this->ciclo->id)
            ->apenasVinculosPermitidos()
            ->whereIn('id', $idsLimpos)
            ->where('legado', false)
            ->update(['status_inscricao_id' => $statusId]);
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
            ->apenasVinculosPermitidos()
            ->whereIn('id', $this->selecionadas)
            ->where('legado', false)
            ->get();

        $criados   = 0;
        $ativados  = 0;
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

        $atualizados = $this->atualizarStatusIds([(int) $id], (int) $status);
        if ($atualizados > 0) {
            $this->dispatch('sucesso', msg: 'Status atualizado com sucesso!');
        }

        $this->showQuickView((int) $id);
    }

    #[Renderless]
    public function gerarLinkRetomada(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.retomar', 'gerar link de retomada de inscrição')) {
            return;
        }

        $inscricao   = Inscricao::select(['id'])->findOrFail($id);
        $token       = Crypt::encrypt($inscricao->id);
        $urlRetomada = route('inscricao.retomar', ['token' => $token]);

        $this->dispatch('sucesso', msg: 'Link de Retomada gerado! Copiado para a área de transferência.');
        $this->dispatch('copiar-para-clipboard', text: $urlRetomada);
    }

    #[Renderless]
    public function showQuickView(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar ficha rápida da inscrição')) {
            return;
        }

        $inscricao = Inscricao::with(['curso:id,nome', 'unidade:id,nome', 'turno:id,nome', 'statusInscricao:id,nome'])
            ->findOrFail($id);

        $podeAlterarStatus = feature('inscricao.inscritos.status')
            && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.inscritos.status'));

        if ($inscricao->legado) {
            $statusNome  = e($inscricao->statusInscricao->nome ?? 'Pendente');
            $botoesAcao  = '<span class="inline-block px-2.5 py-1 text-[11px] uppercase font-bold rounded border bg-amber-50 text-amber-800 border-amber-200">Legado — ' . $statusNome . '</span>';
        } elseif ($podeAlterarStatus) {
            $statusDisponiveis = Cache::remember('period_status_disponiveis', 300, fn() =>
                StatusInscricao::orderBy('nome')->get(['id', 'nome'])
            );

            $botoesAcao = '<div class="flex flex-wrap gap-2 mt-2">';
            foreach ($statusDisponiveis as $st) {
                $corClass = $st->id == $inscricao->status_inscricao_id
                    ? 'bg-purpura-500 text-white border-purpura-500'
                    : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-700';
                $botoesAcao .= '<button @click="$dispatch(\'quick-change-status\', { id: ' . $id . ', status: ' . $st->id . ' })" class="px-3 py-1.5 text-[11px] uppercase font-bold border rounded shadow-sm transition-colors ' . $corClass . '">' . e($st->nome) . '</button>';
            }
            $botoesAcao .= '</div>';
        } else {
            $statusNome = e($inscricao->statusInscricao->nome ?? 'Pendente');
            $botoesAcao = '<span class="inline-block px-2.5 py-1 text-[11px] uppercase font-bold rounded border bg-gray-100 text-gray-700 border-gray-200">' . $statusNome . '</span>';
        }

        $detalhesDinamicos = '';
        $dadosDin = is_string($inscricao->dados_dinamicos)
            ? (json_decode($inscricao->dados_dinamicos, true) ?: [])
            : ($inscricao->dados_dinamicos ?? []);

        if (!empty($dadosDin) && is_array($dadosDin)) {
            $detalhesDinamicos .= '<div class="mt-2 grid grid-cols-1 gap-2">';
            foreach ($dadosDin as $chave => $valor) {
                if (str_starts_with((string) $chave, '_') || str_contains(strtolower((string) $chave), 'form_config')) {
                    continue;
                }
                $valorFormatado = is_array($valor)
                    ? implode(', ', array_map(fn($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $valor))
                    : (string) $valor;
                $detalhesDinamicos .= '<div class="bg-gray-50 dark:bg-gray-800 p-2 rounded border border-gray-100 dark:border-gray-700">'
                    . '<span class="block text-[10px] uppercase text-gray-500 font-bold">' . e(str_replace('_', ' ', (string) $chave)) . '</span>'
                    . '<span class="text-sm font-medium text-gray-900 dark:text-gray-200">' . e($valorFormatado ?: '-') . '</span>'
                    . '</div>';
            }
            $detalhesDinamicos .= '</div>';
        } else {
            $detalhesDinamicos = '<span class="text-gray-500 text-sm italic">Nenhum dado complementar.</span>';
        }

        $dadosQuickView = [
            'Status do Candidato'       => $botoesAcao,
            'Interesse Acadêmico'       => '<div class="text-sm"><b>Unidade:</b> ' . e($inscricao->unidade->nome ?? '-') . '<br><b>Curso:</b> ' . e($inscricao->curso->nome ?? '-') . '<br><b>Turno:</b> ' . e($inscricao->turno->nome ?? '-') . '</div>',
            'Informações do Formulário' => $detalhesDinamicos,
            'Pontuação'                 => '<span class="font-bold text-purpura-600 text-2xl">' . ($inscricao->pontuacao_total ?? 0) . ' pts</span>',
        ];

        if (feature('inscricao.inscritos.detalhar') && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.inscritos.detalhar'))) {
            $dadosQuickView['Ações Extras'] = '<a href="' . route('inscricoes.show', $inscricao->id) . '" class="font-bold text-purpura-600 hover:underline">Ver Auditoria Completa</a>';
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

        $this->selecionadas = $this->obterQueryFiltrada()
            ->setEagerLoads([])
            ->apenasVinculosPermitidos()
            ->where('inscricoes.legado', false)
            ->orderBy('inscricoes.id', 'desc')
            ->limit((int) $quantidade)
            ->pluck('inscricoes.id')
            ->map(fn($id) => (string) $id)
            ->all();
    }

    public function desmarcarTodas()
    {
        $this->selecionadas = [];
    }

    public function abrirModalLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status de inscrições em lote')) {
            return;
        }

        if (count($this->selecionadas) === 0) return;
        $this->novoStatusId    = '';
        $this->modalLoteAberto = true;
    }

    public function salvarStatusEmLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status de inscrições em lote')) {
            return;
        }

        $this->validate(['novoStatusId' => 'required', 'selecionadas' => 'required|array|min:1']);
        $this->atualizarStatusIds($this->selecionadas, (int) $this->novoStatusId);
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
        $this->atualizarStatusIds($this->selecionadas, (int) $statusId);
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: 'Status alterado rapidamente com sucesso!');
    }

    #[Renderless]
    public function recalcularPontuacoes()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'recalcular pontuações do ciclo')) {
            return;
        }

        $trackingScore = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'recalculo',
            'formato'            => 'system',
            'arquivo_nome'       => '1/2: Recálculo de Pontuação (' . $this->ciclo->nome . ')',
            'status'             => 'na_fila',
            'total_linhas'       => 0,
            'linhas_processadas' => 0,
        ]);

        $trackingRank = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'ranking',
            'formato'            => 'system',
            'arquivo_nome'       => '2/2: Geração de Ranking (' . $this->ciclo->nome . ')',
            'status'             => 'na_fila',
            'total_linhas'       => 0,
            'linhas_processadas' => 0,
        ]);

        Bus::chain([
            new \App\Jobs\RecalcularPontuacoesGlobaisJob($trackingScore->id, $this->ciclo->id),
            new \App\Jobs\GerarRankingGlobalJob($trackingRank->id, $this->ciclo->id),
        ])->dispatch();

        $this->dispatch('tarefa-iniciada');
        $this->dispatch('sucesso', msg: 'Processamento iniciado! Acompanhe o progresso no Gerenciador de Integrações.');
    }

    #[Renderless]
    public function gerarRanking()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'gerar ranking do ciclo')) {
            return;
        }

        $tracking = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'ranking',
            'formato'            => 'system',
            'arquivo_nome'       => 'Geração de Ranking: ' . $this->ciclo->nome,
            'status'             => 'na_fila',
            'total_linhas'       => 0,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\GerarRankingGlobalJob($tracking->id, $this->ciclo->id))->afterResponse();
        $this->dispatch('tarefa-iniciada');
        $this->dispatch('sucesso', msg: 'O motor de Ranking foi iniciado. Acompanhe a barra de progresso no Gerenciador de Integrações (I/O).');
    }

    #[Computed]
    public function headers(): array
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
        // Garante que as relações do ciclo não façam lazy-load após hidratação do Livewire
        $this->ciclo->loadMissing(['fases', 'cursos:id,nome', 'unidades:id,nome', 'turnos:id,nome']);

        $totalCamposDinamicos = Cache::remember("ciclo_campos_count_{$this->ciclo->id}", 300, fn() =>
            CampoFormulario::where('ciclo_id', $this->ciclo->id)->whereNotIn('tipo', ['config'])->count()
        );

        $totalInscritosCiclo  = 0;
        $metricas             = [];
        $metricasPorIntervalo = [];
        $ofertasVagas         = collect();
        $inscricoes           = null;
        $camposDinamicos      = collect();
        $statusInscricoesDb   = collect();
        $unidadesDb           = collect();

        if ($this->abaAtiva === 'visao-geral') {
            $statusMapNome = Cache::remember('status_inscricao_nomes_map', 600, fn() =>
                StatusInscricao::pluck('nome', 'id')
                    ->map(fn($n) => mb_strtolower(trim((string) $n), 'UTF-8'))
                    ->all()
            );

            $idsAprovado  = array_keys(array_filter($statusMapNome, fn($n) => $n === 'aprovado'));
            $idsReprovado = array_keys(array_filter($statusMapNome, fn($n) => $n === 'reprovado'));
            $idsOcupacao  = array_keys(array_filter($statusMapNome, fn($n) => in_array($n, ['aprovado', 'selecionado'], true)));

            // 1 única query para total + todos os 4 cards de métricas
            $contagensStatus = Inscricao::where('ciclo_id', $this->ciclo->id)
                ->apenasVinculosPermitidos()
                ->selectRaw('status_inscricao_id, COUNT(*) as total')
                ->groupBy('status_inscricao_id')
                ->pluck('total', 'status_inscricao_id');

            $totalInscritosCiclo = (int) $contagensStatus->sum();
            $qtdAprovados        = 0;
            $qtdReprovados       = 0;

            foreach ($contagensStatus as $stId => $qtd) {
                if (in_array((int) $stId, $idsAprovado, true)) {
                    $qtdAprovados += (int) $qtd;
                } elseif (in_array((int) $stId, $idsReprovado, true)) {
                    $qtdReprovados += (int) $qtd;
                }
            }
            $qtdPendentes = max(0, $totalInscritosCiclo - $qtdAprovados - $qtdReprovados);

            $metricas = [
                ['label' => 'Total', 'value' => $totalInscritosCiclo, 'color_text' => 'text-blue-600 dark:text-blue-400', 'color_bg' => 'bg-blue-100 dark:bg-blue-900/30'],
                ['label' => 'Aprovados', 'value' => $qtdAprovados, 'color_text' => 'text-green-600 dark:text-green-400', 'color_bg' => 'bg-green-100 dark:bg-green-900/30'],
                ['label' => 'Reprovados', 'value' => $qtdReprovados, 'color_text' => 'text-red-600 dark:text-red-400', 'color_bg' => 'bg-red-100 dark:bg-red-900/30'],
                ['label' => 'Pendentes', 'value' => $qtdPendentes, 'color_text' => 'text-yellow-600 dark:text-yellow-400', 'color_bg' => 'bg-yellow-100 dark:bg-yellow-900/30'],
            ];

            // 1 única query para TODOS os intervalos de datas_metricas
            $datasMetricasRaw = is_string($this->ciclo->datas_metricas)
                ? (json_decode($this->ciclo->datas_metricas, true) ?: [])
                : (is_array($this->ciclo->datas_metricas) ? $this->ciclo->datas_metricas : []);

            $intervalosValidos = [];
            $selectsCase       = [];
            $bindings          = [];

            foreach (array_values($datasMetricasRaw) as $idx => $dm) {
                if (empty($dm['data_inicio'])) {
                    continue;
                }

                $ini   = Carbon::parse($dm['data_inicio']);
                $fim   = !empty($dm['data_fim']) ? Carbon::parse($dm['data_fim']) : null;
                $alias = "int_{$idx}";

                $intervalosValidos[$alias] = [
                    'nome'        => $dm['nome'] ?? 'Intervalo',
                    'data_inicio' => $ini->format('d/m/Y H:i'),
                    'data_fim'    => $fim ? $fim->format('d/m/Y H:i') : 'Em aberto',
                ];

                if ($fim) {
                    $selectsCase[] = "SUM(CASE WHEN COALESCE(data_inscricao, created_at) >= ? AND COALESCE(data_inscricao, created_at) <= ? THEN 1 ELSE 0 END) AS {$alias}";
                    $bindings[]    = $ini->format('Y-m-d H:i:s');
                    $bindings[]    = $fim->format('Y-m-d H:i:s');
                } else {
                    $selectsCase[] = "SUM(CASE WHEN COALESCE(data_inscricao, created_at) >= ? THEN 1 ELSE 0 END) AS {$alias}";
                    $bindings[]    = $ini->format('Y-m-d H:i:s');
                }
            }

            if (!empty($selectsCase)) {
                $rowIntervalos = Inscricao::where('ciclo_id', $this->ciclo->id)
                    ->apenasVinculosPermitidos()
                    ->selectRaw(implode(', ', $selectsCase), $bindings)
                    ->first();

                foreach ($intervalosValidos as $alias => $meta) {
                    $qtd = (int) ($rowIntervalos->{$alias} ?? 0);
                    $metricasPorIntervalo[] = [
                        'nome'        => $meta['nome'],
                        'data_inicio' => $meta['data_inicio'],
                        'data_fim'    => $meta['data_fim'],
                        'total'       => $qtd,
                        'percentual'  => $totalInscritosCiclo > 0 ? round(($qtd / $totalInscritosCiclo) * 100, 1) : 0,
                    ];
                }
            }

            // Ofertas de vagas com ocupação via 1 único GROUP BY (sem subquery correlacionada)
            $queryVagas = OfertaVaga::with(['unidade:id,nome', 'curso:id,nome', 'turno:id,nome'])
                ->where('ciclo_id', $this->ciclo->id);

            $user = auth()->user();
            if (!$user->temVisaoGlobal('ciclos')) {
                $idsUnidades = $user->unidades->pluck('id')->all();
                $idsCursos   = $user->cursos->pluck('id')->all();
                $idsTurnos   = $user->turnos->pluck('id')->all();

                $queryVagas->whereIn('unidade_id', $idsUnidades ?: [0])
                           ->whereIn('curso_id', $idsCursos ?: [0])
                           ->whereIn('turno_id', $idsTurnos ?: [0]);
            }

            if (!empty($this->filtroUnidadeVagas)) $queryVagas->where('unidade_id', $this->filtroUnidadeVagas);
            if (!empty($this->filtroCursoVagas)) $queryVagas->where('curso_id', $this->filtroCursoVagas);
            if (!empty($this->filtroTurnoVagas)) $queryVagas->where('turno_id', $this->filtroTurnoVagas);

            $ofertasVagas = $queryVagas->orderBy('id', 'asc')->get();

            if ($ofertasVagas->isNotEmpty() && !empty($idsOcupacao)) {
                $qOcupacao = Inscricao::where('ciclo_id', $this->ciclo->id)
                    ->whereIn('status_inscricao_id', $idsOcupacao);

                if (!empty($this->filtroUnidadeVagas)) $qOcupacao->where('unidade_id', $this->filtroUnidadeVagas);
                if (!empty($this->filtroCursoVagas)) $qOcupacao->where('curso_id', $this->filtroCursoVagas);
                if (!empty($this->filtroTurnoVagas)) $qOcupacao->where('turno_id', $this->filtroTurnoVagas);

                $ocupacaoMap = $qOcupacao
                    ->selectRaw('unidade_id, curso_id, turno_id, COUNT(*) as total')
                    ->groupBy('unidade_id', 'curso_id', 'turno_id')
                    ->get()
                    ->mapWithKeys(fn($r) => ["{$r->unidade_id}-{$r->curso_id}-{$r->turno_id}" => (int) $r->total]);

                foreach ($ofertasVagas as $of) {
                    $of->preenchidas = $ocupacaoMap["{$of->unidade_id}-{$of->curso_id}-{$of->turno_id}"] ?? 0;
                }
            } else {
                foreach ($ofertasVagas as $of) {
                    $of->preenchidas = 0;
                }
            }
        } elseif ($this->abaAtiva === 'inscricoes') {
            $queryBase = $this->obterQueryFiltrada()->apenasVinculosPermitidos();

            $colunasOrdenaveis = ['id', 'nome', 'etapa_atual', 'pontuacao_total'];
            if ($this->ordenacaoCampo && in_array($this->ordenacaoCampo, $colunasOrdenaveis, true)) {
                $queryBase->orderBy("inscricoes.{$this->ordenacaoCampo}", $this->ordenacaoDirecao);
            } else {
                $queryBase->orderBy('inscricoes.id', 'desc');
            }

            $inscricoes = $queryBase->paginate($this->porPagina);

            $semFiltrosInsc = empty($this->filtroNome)
                && empty($this->filtroStatus)
                && empty($this->filtroUnidade)
                && empty($this->filtroTurno)
                && empty($this->filtroCurso);

            $totalInscritosCiclo = $semFiltrosInsc
                ? $inscricoes->total()
                : Inscricao::where('ciclo_id', $this->ciclo->id)->apenasVinculosPermitidos()->count();

            $unidadesDb = Cache::remember('period_unidades_ativas', 300, fn() =>
                Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->get(['id', 'nome'])
            );
        } elseif ($this->abaAtiva === 'campos') {
            $totalInscritosCiclo = Inscricao::where('ciclo_id', $this->ciclo->id)
                ->apenasVinculosPermitidos()
                ->count();

            $camposDinamicos = CampoFormulario::where('ciclo_id', $this->ciclo->id)
                ->whereNotIn('tipo', ['config'])
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get(['id', 'etapa', 'ordem', 'label', 'name', 'tipo', 'subtipo', 'obrigatorio']);
        } else {
            $totalInscritosCiclo = Inscricao::where('ciclo_id', $this->ciclo->id)
                ->apenasVinculosPermitidos()
                ->count();
        }

        if ($this->abaAtiva === 'inscricoes' || $this->modalLoteAberto) {
            $statusInscricoesDb = Cache::remember('period_status_disponiveis', 300, fn() =>
                StatusInscricao::orderBy('nome')->get(['id', 'nome'])
            );
        }

        // Paginator vazio fora da aba 'inscricoes' evita queries desnecessárias e mantém compatibilidade com o Blade
        if ($inscricoes === null) {
            $inscricoes = new LengthAwarePaginator(
                [],
                $totalInscritosCiclo,
                (int) ($this->porPagina ?: 15),
                1,
                ['path' => request()->url()]
            );
        }

        return view('livewire.period.period-details', [
            'registros'            => $inscricoes,
            'totalInscritosCiclo'  => $totalInscritosCiclo,
            'totalCamposDinamicos' => $totalCamposDinamicos,
            'metricas'             => $metricas,
            'metricasPorIntervalo' => $metricasPorIntervalo,
            'ofertasVagas'         => $ofertasVagas,
            'camposDinamicos'      => $camposDinamicos,
            'statusInscricoesDb'   => $statusInscricoesDb,
            'unidadesDb'           => $unidadesDb,
        ]);
    }
}