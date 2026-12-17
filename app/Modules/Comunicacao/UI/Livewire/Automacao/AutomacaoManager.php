<?php

namespace App\Modules\Comunicacao\UI\Livewire\Automacao;

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\CatalogoGatilhosService;
use Illuminate\Support\Facades\DB;

class AutomacaoManager extends Component
{
    use WithPagination, ComPadraoListagem, ValidaAcesso;

    public array $breadcrumbs = [];
    public string $filtro_busca = '';
    public string $filtro_status = '';
    public string $filtro_acao = '';
    public string $filtro_canal = '';

    private const COLUNAS_ORDENAVEIS = ['id', 'nome', 'evento_gatilho', 'status'];

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_status', 'filtro_acao', 'filtro_canal'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_busca', 'filtro_status', 'filtro_acao', 'filtro_canal']);
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->autorizarTela('comunicacao.automacao.listar', 'gestão de automações');
        $this->breadcrumbs = BreadcrumbHelper::generate();
        
    }

    #[Renderless]
    public function previewTemplate(int $templateId): void
    {
        if (!$this->autorizarAcao('comunicacao.automacao.detalhar', 'pré-visualizar template da automação')) {
            return;
        }

        $template = EmailTemplate::select(['id', 'nome', 'assunto', 'corpo', 'canal', 'botoes'])->find($templateId);
        if (!$template) {
            $this->dispatch('erro', msg: 'Template não encontrado ou excluído.');
            return;
        }

        $corpoEmail = $template->corpo ?: '<i class="text-gray-400">Sem conteúdo configurado.</i>';
        $canal      = strtoupper($template->canal ?? 'email');
        $botoes     = is_array($template->botoes) ? $template->botoes : [];

        $htmlBotoes = '';
        if (!empty($botoes)) {
            $htmlBotoes .= '<div class="mt-4 pt-3 border-t border-gray-200 dark:border-gray-700 space-y-1.5">';
            $htmlBotoes .= '<span class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider">Botões / Opções Configuradas:</span>';
            foreach ($botoes as $b) {
                if (empty($b['texto'])) {
                    continue;
                }
                $urlInfo     = !empty($b['url']) ? ' <span class="text-gray-400 font-mono">(' . e($b['url']) . ')</span>' : '';
                $htmlBotoes .= '<div class="px-3 py-1.5 bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded text-xs font-bold text-purpura-600 dark:text-purpura-400">' . e($b['texto']) . $urlInfo . '</div>';
            }
            $htmlBotoes .= '</div>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => 'Pré-visualização do Template',
            'subtitle' => 'Layout vinculado a esta regra de automação',
            'icon'     => 'ph-layout',
            'maxWidth' => '2xl',
            'data'     => [
                'Identificação'     => '<div class="flex items-center justify-between"><span class="font-bold text-sm text-gray-900 dark:text-white">' . e($template->nome) . '</span><span class="px-2 py-0.5 text-[10px] font-bold rounded bg-purpura-100 text-purpura-700">' . $canal . '</span></div>',
                'Assunto do E-mail' => '<div class="font-bold text-gray-900 dark:text-white text-sm">' . e($template->assunto) . '</div>',
                'Corpo da Mensagem' => '<div class="p-4 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-sm text-gray-800 dark:text-gray-200 mt-1 max-h-96 overflow-y-auto prose prose-sm max-w-none">' . $corpoEmail . $htmlBotoes . '</div>',
            ],
        ]);
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'id', 'label' => '#ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'nome', 'label' => 'Regra & Ação', 'sortable' => true],
            ['key' => 'evento_gatilho', 'label' => 'Evento Gatilho (Quando...)', 'sortable' => true],
            ['key' => 'template_id', 'label' => 'Template Vinculado', 'sortable' => false],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'text-center w-28'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-28'],
        ];
    }

    public function toggleStatus(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.automacao.status', 'alterar status da automação')) {
            return;
        }

        $automacao         = Automacao::findOrFail($id);
        $automacao->status = !$automacao->status;
        $automacao->save();

        $this->dispatch('sucesso', msg: $automacao->status ? 'Automação ativada com sucesso!' : 'Automação pausada com sucesso!');
    }

    public function excluir(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.automacao.excluir', 'excluir regra de automação')) {
            return;
        }

        Automacao::findOrFail($id)->delete();
        $this->dispatch('sucesso', msg: 'Regra de automação excluída.');
    }

    public function render()
    {
        $query = Automacao::with('template:id,nome,canal')
            ->when($this->filtro_busca !== '', function ($q) {
                $termo = '%' . trim($this->filtro_busca) . '%';
                $q->where(fn($sub) => $sub->where('nome', 'ilike', $termo)->orWhere('evento_gatilho', 'ilike', $termo));
            })
            ->when($this->filtro_status !== '', fn($q) => $q->where('status', (bool) $this->filtro_status))
            ->when($this->filtro_acao !== '', fn($q) => $q->where('tipo_acao', $this->filtro_acao))
            ->when($this->filtro_canal !== '', fn($q) => $q->where('canal_disparo', $this->filtro_canal));

        $campoOrd = in_array($this->ordenacaoCampo, self::COLUNAS_ORDENAVEIS, true) ? $this->ordenacaoCampo : 'id';
        $dirOrd   = strtolower((string) $this->ordenacaoDirecao) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($campoOrd, $dirOrd);

        // 1 única query agregada para os KPIs
        $resumo = DB::table('automacoes')
            ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE status = true) AS ativas')
            ->first();

        $totalRegras   = (int) ($resumo->total ?? 0);
        $totalAtivas   = (int) ($resumo->ativas ?? 0);
        $totalPausadas = max(0, $totalRegras - $totalAtivas);

        $metricas = [
            [
                'label'      => 'Total de Regras',
                'value'      => $totalRegras,
                'color_text' => 'text-indigo-600 dark:text-indigo-400',
                'color_bg'   => 'bg-indigo-100 dark:bg-indigo-900/30',
                'icon'       => '<i class="ph-fill ph-lightning text-xl text-indigo-600"></i>',
            ],
            [
                'label'      => 'Regras Ativas',
                'value'      => $totalAtivas,
                'color_text' => 'text-emerald-600 dark:text-emerald-400',
                'color_bg'   => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon'       => '<i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>',
            ],
            [
                'label'      => 'Regras Pausadas',
                'value'      => $totalPausadas,
                'color_text' => 'text-gray-600 dark:text-gray-400',
                'color_bg'   => 'bg-gray-100 dark:bg-gray-800',
                'icon'       => '<i class="ph-fill ph-pause-circle text-xl text-gray-500"></i>',
            ],
        ];

        return view('livewire.comunicacao.automacao.automacao-manager', [
            'registros'      => $query->paginate($this->porPagina),
            'gatilhosLabels' => CatalogoGatilhosService::listarFlat(),
            'metricas'       => $metricas,
        ])->layout('components.layouts.app', ['title' => 'Gestão de Automações']);
    }
}