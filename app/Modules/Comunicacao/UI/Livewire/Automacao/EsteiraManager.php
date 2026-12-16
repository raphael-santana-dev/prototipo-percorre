<?php

namespace App\Modules\Comunicacao\UI\Livewire\Automacao;

use Livewire\Component;
use Livewire\WithPagination;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Services\EsteiraComunicacaoService;

class EsteiraManager extends Component
{
    use WithPagination, ComPadraoListagem, ValidaAcesso;

    public array $breadcrumbs = [];
    public string $filtro_busca = '';
    public string $filtro_status = '';
    public string $filtro_publico = '';

    // Modal de Reinício da Esteira
    public bool $modalReiniciarAberto = false;
    public ?int $esteiraReiniciarId = null;
    public string $esteiraReiniciarNome = '';
    public bool $reiniciarIgnorarAntiSpam = true;
    public bool $reiniciarIgnorarGatilhoPrimeiraEtapa = true;
    public bool $reiniciarIncluirRetroativos = true;
    public bool $reiniciarDispararAgora = true;
    public int $reiniciarTotalDisparosAtuais = 0;
    public int $reiniciarTotalElegiveis = 0;

    public function mount()
    {
        $this->autorizarTela('comunicacao.esteira_disparo.listar', 'esteiras de disparo');

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Automações', 'url' => route('automacoes.index')],
            ['label' => 'Esteiras de Disparo', 'url' => route('esteiras.index')],
        ];
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_status', 'filtro_publico'])) {
            $this->resetPage();
        }
    }

    public function limparFiltros()
    {
        $this->reset(['filtro_busca', 'filtro_status', 'filtro_publico']);
        $this->resetPage();
    }

    public function toggleStatus(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.pausar', 'ativar ou pausar esteira de disparo')) {
            return;
        }

        $esteira = EsteiraComunicacao::findOrFail($id);
        $esteira->status = !$esteira->status;
        $esteira->save();

        $this->dispatch('sucesso', msg: $esteira->status ? 'Esteira ativada com sucesso!' : 'Esteira pausada com sucesso!');
    }

    public function processarAgora(): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.adiantar_processamento', 'executar fila de disparos agora')) {
            return;
        }

        $enviados = EsteiraComunicacaoService::processarEsteirasAtivas();
        $this->dispatch('sucesso', msg: "Processamento manual executado! {$enviados} disparo(s) enviado(s) para a fila.");
    }

    private function autorizarReinicioEsteira(): bool
    {
        $u     = auth()->user();
        $isDev = $u?->hasRole('dev') ?? false;

        $permitido = (feature('comunicacao.esteira_disparo.editar') && ($isDev || ($u && $u->can('comunicacao.esteira_disparo.editar'))))
            || (feature('comunicacao.esteira_disparo.reenviar') && ($isDev || ($u && $u->can('comunicacao.esteira_disparo.reenviar'))));

        if (!$permitido) {
            $this->dispatch('erro', msg: 'Você não possui permissão para reiniciar e reenviar esta esteira.');
            return false;
        }

        return true;
    }

    public function abrirModalReiniciar(int $id): void
    {
        if (!$this->autorizarReinicioEsteira()) {
            return;
        }

        $esteira   = EsteiraComunicacao::with(['etapas.template', 'ciclo', 'formulario'])->findOrFail($id);
        $condicoes = is_array($esteira->condicoes) ? $esteira->condicoes : [];

        $this->esteiraReiniciarId                   = $esteira->id;
        $this->esteiraReiniciarNome                 = (string) $esteira->nome;
        $this->reiniciarIgnorarAntiSpam             = true;
        $this->reiniciarIgnorarGatilhoPrimeiraEtapa = true;
        $this->reiniciarIncluirRetroativos          = (bool) ($condicoes['incluir_retroativos'] ?? true);
        $this->reiniciarDispararAgora               = true;
        $this->reiniciarTotalDisparosAtuais         = EsteiraDisparo::where('esteira_id', $esteira->id)->count();
        $this->reiniciarTotalElegiveis              = EsteiraComunicacaoService::contarPublicoElegivel($esteira);
        $this->modalReiniciarAberto                 = true;
    }

    public function fecharModalReiniciar(): void
    {
        $this->modalReiniciarAberto = false;
        $this->esteiraReiniciarId   = null;
        $this->esteiraReiniciarNome = '';
    }

    public function confirmarReinicioEsteira(): void
    {
        if (!$this->autorizarReinicioEsteira() || !$this->esteiraReiniciarId) {
            return;
        }

        $resultado = EsteiraComunicacaoService::reiniciarEsteira(
            esteiraId: $this->esteiraReiniciarId,
            ignorarAntiSpam: $this->reiniciarIgnorarAntiSpam,
            ignorarGatilhoPrimeiraEtapa: $this->reiniciarIgnorarGatilhoPrimeiraEtapa,
            incluirRetroativos: $this->reiniciarIncluirRetroativos,
            dispararAgora: $this->reiniciarDispararAgora
        );

        $nomeEsteira = $this->esteiraReiniciarNome;
        $this->fecharModalReiniciar();

        $partes = ["{$resultado['disparos_removidos']} registro(s) limpo(s)"];
        if ($resultado['jobs_removidos'] > 0) {
            $partes[] = "{$resultado['jobs_removidos']} job(s) pendente(s) cancelado(s)";
        }

        if ($this->reiniciarDispararAgora) {
            $partes[] = "{$resultado['novos_disparos']} novo(s) disparo(s) colocado(s) na fila";
            $this->dispatch('sucesso', msg: "Esteira '{$nomeEsteira}' reiniciada! " . implode(' • ', $partes) . '.');
        } else {
            $this->dispatch('sucesso', msg: "Esteira '{$nomeEsteira}' reiniciada e pausada na 1ª etapa! " . implode(' • ', $partes) . '.');
        }
    }

    public function excluir(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.excluir', 'excluir esteira de disparo')) {
            return;
        }

        EsteiraComunicacao::findOrFail($id)->delete();
        $this->dispatch('sucesso', msg: 'Esteira de comunicação excluída.');
    }

    public function getHeadersProperty(): array
    {
        return [
            ['key' => 'id', 'label' => '#ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'nome', 'label' => 'Esteira & Público-Alvo', 'sortable' => true],
            ['key' => 'etapas', 'label' => 'Cadência / Etapas', 'sortable' => false],
            ['key' => 'progresso_etapa', 'label' => 'Etapa Atual / Situação', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'disparos', 'label' => 'Disparos Realizados', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'text-center w-28'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-36'],
        ];
    }

    public function previewTemplate(int $templateId): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.visualizar', 'pré-visualizar template da etapa')) {
            return;
        }

        $template = \App\Modules\Comunicacao\Domain\Models\EmailTemplate::find($templateId);
        if (!$template) {
            $this->dispatch('erro', msg: 'Template não encontrado.');
            return;
        }

        $canal = strtoupper($template->canal ?? 'email');
        $this->dispatch('load-quick-view', [
            'title'    => 'Pré-visualização: ' . $template->nome,
            'subtitle' => "Canal: {$canal}",
            'icon'     => 'ph-eye',
            'maxWidth' => '2xl',
            'data'     => [
                'Assunto'  => '<span class="font-bold text-sm">' . e($template->assunto ?: $template->nome) . '</span>',
                'Mensagem' => '<div class="p-4 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl prose prose-sm max-w-none">' . $template->corpo . '</div>',
            ],
        ]);
    }

    public function render()
    {
        $query = EsteiraComunicacao::with(['etapas.template', 'ciclo', 'formulario'])
            ->withCount([
                'disparos as disparos_enviados_count' => fn($q) => $q->where('status', 'enviado'),
            ]);

        $query->when($this->filtro_busca, function ($q) {
            $q->where('nome', 'ilike', '%' . $this->filtro_busca . '%');
        })
        ->when($this->filtro_status !== '', fn($q) => $q->where('status', (bool) $this->filtro_status))
        ->when($this->filtro_publico !== '', fn($q) => $q->where('publico_alvo', $this->filtro_publico));

        $query->orderBy($this->ordenacaoCampo ?: 'id', $this->ordenacaoDirecao ?: 'desc');

        $totalEsteiras = EsteiraComunicacao::count();
        $totalAtivas   = EsteiraComunicacao::where('status', true)->count();
        $totalDisparos = EsteiraDisparo::where('status', 'enviado')->count();

        $metricas = [
            [
                'label'      => 'Total de Esteiras',
                'value'      => $totalEsteiras,
                'color_text' => 'text-indigo-600 dark:text-indigo-400',
                'color_bg'   => 'bg-indigo-100 dark:bg-indigo-900/30',
                'icon'       => '<i class="ph-fill ph-git-merge text-xl text-indigo-600"></i>',
            ],
            [
                'label'      => 'Esteiras Ativas',
                'value'      => $totalAtivas,
                'color_text' => 'text-emerald-600 dark:text-emerald-400',
                'color_bg'   => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon'       => '<i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>',
            ],
            [
                'label'      => 'E-mails Disparados',
                'value'      => $totalDisparos,
                'color_text' => 'text-purpura-600 dark:text-purpura-400',
                'color_bg'   => 'bg-purpura-100 dark:bg-purpura-900/30',
                'icon'       => '<i class="ph-fill ph-paper-plane-tilt text-xl text-purpura-600"></i>',
            ],
        ];

        return view('livewire.comunicacao.automacao.esteira-manager', [
            'registros' => $query->paginate($this->porPagina),
            'metricas'  => $metricas,
        ])->layout('components.layouts.app', ['title' => 'Esteiras de Disparo']);
    }
}