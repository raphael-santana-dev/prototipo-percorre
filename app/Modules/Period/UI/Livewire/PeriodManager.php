<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use App\Models\Ciclo;
use App\Models\StatusInscricao;
use App\Models\Inscricao;
use App\Models\OfertaVaga;
use App\Models\CampoFormulario;
use App\Modules\Matricula\Domain\Models\DocumentoExigido;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Ciclos - Administrativo')]
class PeriodManager extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    

    public $modelClass = Ciclo::class;
    public array $breadcrumbs = [];

    public $filtroNome = '';
    public $filtro_ano = '';
    public $filtro_semestre = '';
    public $filtro_status = '';
    public $ordenacao = 'recentes';

    public array $selecionadas = [];
    public bool $unicoAtivo = true;


    public function mount()
    {
        $this->autorizarTela('inscricao.ciclo.listar', 'ciclos de inscrição');
        $this->breadcrumbs = BreadcrumbHelper::generate();        
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtroNome', 'filtro_ano', 'filtro_semestre', 'filtro_status', 'ordenacao'], true)) {
            $this->resetPage();
            $this->desmarcarTodas();
        }
    }

    private function limparCachesCiclos(): void
    {
        Cache::forget('ciclos_anos_disponiveis');
        Cache::forget('filtros_registration_arr');
        Cache::forget('kanban_ciclos_lista');
        Cache::forget('home_inscricoes_abertas_v1');
    }

    public function limparFiltros()
    {
        $this->reset(['filtroNome', 'filtro_ano', 'filtro_semestre', 'filtro_status', 'ordenacao']);
        $this->resetPage();
        $this->desmarcarTodas();
    }

    public function desmarcarTodas()
    {
        $this->selecionadas = [];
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

        $this->limparCachesCiclos();
        $this->dispatch('sucesso', msg: 'Status do ciclo atualizado com sucesso!');
    }

    public function delete(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.excluir', 'excluir ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        if ($ciclo->encerrado) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Este ciclo está marcado como Encerrado e permite apenas visualização.');
            return;
        }

        $emUso = Inscricao::withTrashed()->where('ciclo_id', $id)->exists();
        if ($emUso) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Este ciclo possui inscrições vinculadas a ele e não pode ser excluído.');
            return;
        }

        $ciclo->delete();
        $this->limparCachesCiclos();

        if (($key = array_search((string) $id, $this->selecionadas, true)) !== false || ($key = array_search((int) $id, $this->selecionadas, true)) !== false) {
            unset($this->selecionadas[$key]);
            $this->selecionadas = array_values($this->selecionadas);
        }

        $this->dispatch('sucesso', msg: 'Ciclo eliminado com sucesso!');
    }

    public function toggleBloqueio(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.bloquear', 'bloquear ou desbloquear inscrições do ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        $ciclo->bloqueado = !$ciclo->bloqueado;
        $ciclo->save();

        $msg = $ciclo->bloqueado ? 'Ciclo bloqueado! Inscrições congeladas para alteração direta.' : 'Ciclo desbloqueado com sucesso!';
        $this->dispatch('sucesso', msg: $msg);
    }

    public function toggleEncerrado(int $id): void
    {
        if (!$this->autorizarAcao('inscricao.ciclo.encerrar', 'encerrar ou reabrir edição do ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        $ciclo->encerrado = !$ciclo->encerrado;
        $ciclo->save();

        $msg = $ciclo->encerrado
            ? 'Ciclo encerrado! A edição das configurações do ciclo e do formulário foi bloqueada (inscrições permanecem editáveis).'
            : 'Ciclo reaberto para edições de configuração!';
        $this->dispatch('sucesso', msg: $msg);
    }

    public function duplicar(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.duplicar', 'duplicar ciclo')) {
            return;
        }

        DB::transaction(function () use ($id) {
            $cicloOriginal = Ciclo::with(['cursos:id', 'statusPipeline:id', 'unidades:id', 'turnos:id'])->findOrFail($id);
            $novoCiclo = $cicloOriginal->replicate();
            $novoCiclo->nome = $cicloOriginal->nome . ' (Cópia)';
            $novoCiclo->slug = Str::slug($novoCiclo->nome) . '-' . time();
            if ($novoCiclo->slug_projeto) {
                $novoCiclo->slug_projeto = $novoCiclo->slug_projeto . '-copia-' . rand(10, 99);
            }
            $novoCiclo->status = false;
            $novoCiclo->save();

            $novoCiclo->cursos()->sync($cicloOriginal->cursos->pluck('id')->all());
            $novoCiclo->unidades()->sync($cicloOriginal->unidades->pluck('id')->all());
            $novoCiclo->turnos()->sync($cicloOriginal->turnos->pluck('id')->all());

            if ($cicloOriginal->statusPipeline->isNotEmpty()) {
                $syncStatus = [];
                foreach ($cicloOriginal->statusPipeline as $status) {
                    $syncStatus[$status->id] = ['ordem' => $status->pivot->ordem ?? 1];
                }
                $novoCiclo->statusPipeline()->sync($syncStatus);
            }

            foreach (CampoFormulario::where('ciclo_id', $id)->get() as $campo) {
                $nc = $campo->replicate();
                $nc->ciclo_id = $novoCiclo->id;
                $nc->save();
            }

            foreach (OfertaVaga::where('ciclo_id', $id)->get() as $oferta) {
                $no = $oferta->replicate();
                $no->ciclo_id = $novoCiclo->id;
                $no->save();
            }

            foreach (DocumentoExigido::where('ciclo_id', $id)->get() as $doc) {
                $nd = $doc->replicate();
                $nd->ciclo_id = $novoCiclo->id;
                $nd->save();
            }
        });

        $this->limparCachesCiclos();
        $this->dispatch('sucesso', msg: 'Ciclo duplicado com sucesso!');
    }

    #[Renderless]
    public function showQuickView(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.visualizar', 'visualizar informações rápidas do ciclo')) {
            return;
        }

        $ciclo = Ciclo::select(['id', 'nome', 'ano', 'semestre', 'data_inicio', 'data_fim', 'status', 'tipo_ciclo', 'slug_projeto'])
            ->withCount('inscricoes')
            ->with('fases')
            ->findOrFail($id);

        $urlPublica = ($ciclo->tipo_ciclo === 'customizado' && $ciclo->slug_projeto)
            ? url('/inscricao/' . $ciclo->slug_projeto)
            : url('/inscricao');

        $dadosQuickView = [
            'Status do Ciclo'       => $ciclo->status
                ? '<span class="px-2 py-1 bg-green-50 text-green-700 text-[10px] font-bold rounded border border-green-200">ATIVO</span>'
                : '<span class="px-2 py-1 bg-gray-50 text-gray-500 text-[10px] font-bold rounded border">INATIVO</span>',
            'Modalidade e Link'     => '<span class="text-xs font-bold uppercase">' . ($ciclo->tipo_ciclo === 'customizado' ? 'Projeto Customizado' : 'Processo Regular') . '</span><br><a href="' . e($urlPublica) . '" target="_blank" class="text-xs font-mono text-purpura-600 hover:underline">' . e($urlPublica) . ' ↗</a>',
            'Fase Atual Liberada'   => '<span class="px-2.5 py-1 bg-purpura-50 text-purpura-700 text-xs font-bold rounded border border-purpura-200">' . e($ciclo->fase_atual_nome) . '</span>',
            'Inscrições Realizadas' => '<span class="font-black text-xl text-purpura-600">' . $ciclo->inscricoes_count . '</span>',
        ];

        if (feature('inscricao.ciclo.detalhar') && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.ciclo.detalhar'))) {
            $dadosQuickView['Ações Extras'] = '<a href="' . route('ciclos.show', $ciclo->id) . '" class="font-bold text-purpura-600 hover:underline text-sm">Acessar Detalhes</a>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => $ciclo->nome,
            'subtitle' => "Semestre {$ciclo->ano}.{$ciclo->semestre} • De " . $ciclo->data_inicio->format('d/m/Y') . ' até ' . $ciclo->data_fim->format('d/m/Y'),
            'icon'     => 'ph-calendar-check',
            'data'     => $dadosQuickView,
        ]);
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'checkbox', 'label' => '', 'sortable' => false, 'class' => 'w-10 text-center'],
            ['key' => 'id', 'label' => 'ID', 'sortable' => true],
            ['key' => 'nome', 'label' => 'Nome / Período / Fase', 'sortable' => true],
            ['key' => 'em_edicao', 'label' => 'Em Edição', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'data_inicio', 'label' => 'Abertura', 'sortable' => true],
            ['key' => 'data_fim', 'label' => 'Encerramento', 'sortable' => true],
            ['key' => 'meta', 'label' => 'Captação (Meta)', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'ocupacao', 'label' => 'Ocupação (Vagas)', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'bloqueado', 'label' => 'Bloqueio', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right'],
        ];
    }

    private function obterIdsStatusAprovados(): array
    {
        return Cache::remember('status_ids_aprovados_selecionados', 600, function () {
            return StatusInscricao::whereIn('nome', ['Aprovado', 'Selecionado'])
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();
        });
    }

    protected function obterQueryBaseFiltrada()
    {
        $query = Ciclo::query()
            ->select([
                'ciclos.id',
                'ciclos.nome',
                'ciclos.slug',
                'ciclos.tipo_ciclo',
                'ciclos.slug_projeto',
                'ciclos.ano',
                'ciclos.semestre',
                'ciclos.data_inicio',
                'ciclos.data_fim',
                'ciclos.bloqueado',
                'ciclos.encerrado',
                'ciclos.status',
            ])
            ->with('fases');

        if (!empty($this->filtroNome)) {
            $query->where('ciclos.nome', 'ilike', '%' . $this->filtroNome . '%');
        }

        $query->when($this->filtro_ano, fn($q) => $q->where('ciclos.ano', $this->filtro_ano))
              ->when($this->filtro_semestre, fn($q) => $q->where('ciclos.semestre', $this->filtro_semestre))
              ->when($this->filtro_status !== '', fn($q) => $q->where('ciclos.status', $this->filtro_status));

        return $query;
    }

    public function render()
    {
        $idsAprovados    = $this->obterIdsStatusAprovados();
        $idsAprovadosSql = $idsAprovados ? implode(',', $idsAprovados) : '0';
        $ordenaPorInsc   = in_array($this->ordenacao, ['mais_inscritos', 'menos_inscritos'], true);

        $query = $this->obterQueryBaseFiltrada();

        if ($ordenaPorInsc) {
            $inscricoesAgg = Inscricao::query()
                ->select(
                    'ciclo_id',
                    DB::raw('COUNT(*) AS total_inscricoes'),
                    DB::raw("SUM(CASE WHEN status_inscricao_id IN ({$idsAprovadosSql}) THEN 1 ELSE 0 END) AS total_preenchidas")
                )
                ->groupBy('ciclo_id');

            $ofertasAgg = OfertaVaga::query()
                ->select(
                    'ciclo_id',
                    DB::raw('SUM(vagas) AS total_vagas'),
                    DB::raw('SUM(meta) AS total_meta')
                )
                ->groupBy('ciclo_id');

            $query->leftJoinSub($inscricoesAgg, 'i', 'i.ciclo_id', '=', 'ciclos.id')
                ->leftJoinSub($ofertasAgg, 'o', 'o.ciclo_id', '=', 'ciclos.id')
                ->addSelect([
                    DB::raw('COALESCE(i.total_inscricoes, 0) AS inscricoes_count'),
                    DB::raw('COALESCE(i.total_preenchidas, 0) AS vagas_preenchidas'),
                    DB::raw('COALESCE(o.total_vagas, 0) AS total_vagas'),
                    DB::raw('COALESCE(o.total_meta, 0) AS total_meta'),
                ])
                ->orderBy('inscricoes_count', $this->ordenacao === 'mais_inscritos' ? 'desc' : 'asc')
                ->orderBy('ciclos.id', 'desc');

            $registros = $query->paginate($this->porPagina);
        } else {
            if ($this->ordenacao === 'recentes') {
                $query->orderBy('ciclos.id', 'desc');
            } elseif ($this->ordenacao === 'nome_asc') {
                $query->orderBy('ciclos.nome', 'asc');
            } elseif ($this->ordenacao === 'nome_desc') {
                $query->orderBy('ciclos.nome', 'desc');
            } elseif ($this->ordenacaoCampo && $this->ordenacaoCampo !== 'ocupacao') {
                $query->orderBy("ciclos.{$this->ordenacaoCampo}", $this->ordenacaoDirecao);
            } else {
                $query->orderBy('ciclos.id', 'desc');
            }

            $registros = $query->paginate($this->porPagina);

            $idsPagina = $registros->getCollection()->pluck('id')->all();
            if (!empty($idsPagina)) {
                $inscStats = Inscricao::query()
                    ->whereIn('ciclo_id', $idsPagina)
                    ->select(
                        'ciclo_id',
                        DB::raw('COUNT(*) AS total_inscricoes'),
                        DB::raw("SUM(CASE WHEN status_inscricao_id IN ({$idsAprovadosSql}) THEN 1 ELSE 0 END) AS total_preenchidas")
                    )
                    ->groupBy('ciclo_id')
                    ->get()
                    ->keyBy('ciclo_id');

                $ofertaStats = OfertaVaga::query()
                    ->whereIn('ciclo_id', $idsPagina)
                    ->select(
                        'ciclo_id',
                        DB::raw('SUM(vagas) AS total_vagas'),
                        DB::raw('SUM(meta) AS total_meta')
                    )
                    ->groupBy('ciclo_id')
                    ->get()
                    ->keyBy('ciclo_id');

                foreach ($registros->getCollection() as $c) {
                    $c->inscricoes_count  = (int) ($inscStats[$c->id]->total_inscricoes ?? 0);
                    $c->vagas_preenchidas = (int) ($inscStats[$c->id]->total_preenchidas ?? 0);
                    $c->total_vagas       = (int) ($ofertaStats[$c->id]->total_vagas ?? 0);
                    $c->total_meta        = (int) ($ofertaStats[$c->id]->total_meta ?? 0);
                }
            }
        }

        $anosDisponiveis = Cache::remember('ciclos_anos_disponiveis', 300, fn() =>
            Ciclo::select('ano')->distinct()->orderBy('ano', 'desc')->pluck('ano')
        );

        return view('livewire.period.period-manager', [
            'registros'       => $registros,
            'anosDisponiveis' => $anosDisponiveis,
        ]);
    }
}