<?php

namespace App\Modules\Comunicacao\UI\Livewire\Comunicado;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;

class ComunicadoManager extends Component
{
    use WithPagination, ComPadraoListagem, ValidaAcesso;

    public array $breadcrumbs = [];
    public string $filtro_status = '';
    public string $filtro_template = '';
    public string $filtro_data_inicio = '';
    public string $filtro_data_fim = '';

    private const COLUNAS_ORDENAVEIS = ['id', 'template_id', 'data_agendamento', 'status'];

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_status', 'filtro_template', 'filtro_data_inicio', 'filtro_data_fim'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_status', 'filtro_template', 'filtro_data_inicio', 'filtro_data_fim']);
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->autorizarTela('comunicacao.comunicados.listar', 'histórico de comunicados');
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'id', 'label' => '#ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'template_id', 'label' => 'Template / Canal', 'sortable' => true],
            ['key' => 'destinatarios', 'label' => 'Audiência / Anexos', 'sortable' => false],
            ['key' => 'data_agendamento', 'label' => 'Programação / Envio', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-28'],
        ];
    }

    #[Renderless]
    public function showQuickView(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.comunicados.detalhar', 'visualizar detalhes do comunicado')) {
            return;
        }

        $comunicado    = Comunicado::with('template')->findOrFail($id);
        $destinatarios = is_array($comunicado->destinatarios) ? $comunicado->destinatarios : [];
        $anexos        = is_array($comunicado->anexos) ? $comunicado->anexos : [];

        $listaDestHtml = '<div class="max-h-40 overflow-y-auto custom-scrollbar bg-gray-50 dark:bg-gray-800 p-3 rounded-lg border border-gray-200 dark:border-gray-700 text-xs space-y-1">';
        foreach ($destinatarios as $d) {
            $isEmail = filter_var((string) $d, FILTER_VALIDATE_EMAIL) !== false;
            $icone   = $isEmail ? '<i class="ph-fill ph-envelope-simple text-blue-500 mr-1"></i>' : '<i class="ph-fill ph-whatsapp-logo text-emerald-500 mr-1"></i>';
            $listaDestHtml .= '<div class="font-mono text-gray-700 dark:text-gray-300 flex items-center">' . $icone . e($d) . '</div>';
        }
        $listaDestHtml .= '</div>';

        if (!empty($anexos)) {
            $anexosHtml = '<div class="flex flex-wrap gap-2 mt-1">';
            foreach ($anexos as $path) {
                $url = asset('storage/' . $path);
                $anexosHtml .= '<a href="' . $url . '" target="_blank" class="px-2.5 py-1 bg-purpura-50 text-purpura-700 border border-purpura-200 rounded text-xs font-bold hover:underline">' . e(basename($path)) . ' ↗</a>';
            }
            $anexosHtml .= '</div>';
        } else {
            $anexosHtml = '<span class="text-xs text-gray-400 italic">Sem anexos adicionais.</span>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => 'Detalhes do Comunicado #' . $comunicado->id,
            'subtitle' => ($comunicado->template->nome ?? 'Template Removido') . ' • Canal: ' . strtoupper((string) ($comunicado->template->canal ?? 'email')),
            'icon'     => 'ph-paper-plane-tilt',
            'maxWidth' => '2xl',
            'data'     => [
                'Assunto Disparado'                       => '<span class="font-bold text-sm text-gray-900 dark:text-white">' . e($comunicado->template->assunto ?? '-') . '</span>',
                'Destinatários (' . count($destinatarios) . ')' => $listaDestHtml,
                'Anexos Enviados'                         => $anexosHtml,
                'Prévia da Mensagem'                      => '<div class="p-4 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-xs prose prose-sm max-w-none max-h-72 overflow-y-auto">' . ($comunicado->template->corpo ?? '-') . '</div>',
            ],
        ]);
    }

    public function excluir(int $id): void
    {
        $comunicado     = Comunicado::findOrFail($id);
        $isCancelamento = $comunicado->status === 'pendente';
        $chave          = $isCancelamento ? 'comunicacao.comunicados.cancelar' : 'comunicacao.comunicados.excluir';

        if (!$this->autorizarAcao($chave, $isCancelamento ? 'cancelar agendamento do comunicado' : 'excluir registro de comunicado')) {
            return;
        }

        if ($comunicado->status === 'enviando') {
            $this->dispatch('erro', msg: 'Não é possível excluir um comunicado que está sendo enviado neste momento.');
            return;
        }

        if (is_array($comunicado->anexos)) {
            foreach ($comunicado->anexos as $anexo) {
                Storage::disk('public')->delete($anexo);
            }
        }

        $comunicado->delete();
        $this->dispatch('sucesso', msg: 'Registro de comunicado removido com sucesso!');
    }

    public function render()
    {
        $query = Comunicado::with('template:id,nome,assunto,canal')
            ->when($this->filtro_status !== '', fn($q) => $q->where('status', $this->filtro_status))
            ->when($this->filtro_template !== '', fn($q) => $q->where('template_id', (int) $this->filtro_template))
            ->when($this->filtro_data_inicio !== '', fn($q) => $q->where('data_agendamento', '>=', Carbon::parse($this->filtro_data_inicio)->startOfDay()))
            ->when($this->filtro_data_fim !== '', fn($q) => $q->where('data_agendamento', '<', Carbon::parse($this->filtro_data_fim)->addDay()->startOfDay()));

        if ($this->ordenacaoCampo && in_array($this->ordenacaoCampo, self::COLUNAS_ORDENAVEIS, true)) {
            $dir = strtolower((string) $this->ordenacaoDirecao) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($this->ordenacaoCampo, $dir);
        } else {
            $query->orderByDesc('id');
        }

        $registros = $query->paginate($this->porPagina);

        // Resumo de canais e status por comunicado na página atual (1 query em lote)
        $idsPagina   = collect($registros->items())->pluck('id')->all();
        $resumoLogs  = [];
        $hasCanalCol = Cache::remember('schema_com_logs_has_canal', 3600, fn() => Schema::hasColumn('comunicacao_logs', 'canal'));

        if (!empty($idsPagina)) {
            $canalSelect = $hasCanalCol
                ? "COALESCE(canal, CASE WHEN LOWER(COALESCE(assunto, '')) LIKE 'whatsapp:%' THEN 'whatsapp' ELSE 'email' END)"
                : "CASE WHEN LOWER(COALESCE(assunto, '')) LIKE 'whatsapp:%' THEN 'whatsapp' ELSE 'email' END";

            $rows = DB::table('comunicacao_logs')
                ->whereIn('comunicado_id', $idsPagina)
                ->selectRaw("comunicado_id, {$canalSelect} AS canal_resolvido, status, COUNT(*) AS total")
                ->groupByRaw("comunicado_id, {$canalSelect}, status")
                ->get();

            foreach ($rows as $row) {
                $cId = (int) $row->comunicado_id;
                $resumoLogs[$cId]['canais'][$row->canal_resolvido] = true;
                $resumoLogs[$cId]['enviados'] = ($resumoLogs[$cId]['enviados'] ?? 0) + (in_array($row->status, ['enviado', 'entregue', 'lido'], true) ? (int) $row->total : 0);
                $resumoLogs[$cId]['erros']    = ($resumoLogs[$cId]['erros'] ?? 0) + ($row->status === 'erro' ? (int) $row->total : 0);
            }
        }

        // Métricas globais em 1 única query GROUP BY
        $contagensStatus = DB::table('comunicados')
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $totalGeral      = array_sum($contagensStatus);
        $totalConcluidos = (int) ($contagensStatus['concluido'] ?? 0);
        $totalFila       = (int) ($contagensStatus['pendente'] ?? 0) + (int) ($contagensStatus['enviando'] ?? 0);
        $totalErros      = (int) ($contagensStatus['erro'] ?? 0);

        $metricas = [
            [
                'label'      => 'Total de Disparos',
                'value'      => $totalGeral,
                'color_text' => 'text-blue-600 dark:text-blue-400',
                'color_bg'   => 'bg-blue-100 dark:bg-blue-900/30',
                'icon'       => '<i class="ph-fill ph-paper-plane-tilt text-xl text-blue-600"></i>',
            ],
            [
                'label'      => 'Concluídos',
                'value'      => $totalConcluidos,
                'color_text' => 'text-emerald-600 dark:text-emerald-400',
                'color_bg'   => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon'       => '<i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>',
            ],
            [
                'label'      => 'Na Fila / Agendados',
                'value'      => $totalFila,
                'color_text' => 'text-amber-600 dark:text-amber-400',
                'color_bg'   => 'bg-amber-100 dark:bg-amber-900/30',
                'icon'       => '<i class="ph-fill ph-clock text-xl text-amber-600"></i>',
            ],
            [
                'label'      => 'Com Falha',
                'value'      => $totalErros,
                'color_text' => 'text-red-600 dark:text-red-400',
                'color_bg'   => 'bg-red-100 dark:bg-red-900/30',
                'icon'       => '<i class="ph-fill ph-warning-circle text-xl text-red-600"></i>',
            ],
        ];

        $templatesDisponiveis = Cache::remember('comunicado_mgr_templates_v1', 300, fn() =>
            EmailTemplate::orderBy('nome')->get(['id', 'nome'])
        );

        return view('livewire.comunicacao.comunicado.comunicado-manager', [
            'registros'            => $registros,
            'resumoLogs'           => $resumoLogs,
            'temEmAndamento'       => $totalFila > 0,
            'templatesDisponiveis' => $templatesDisponiveis,
            'metricas'             => $metricas,
        ])->layout('components.layouts.app', ['title' => 'Gestão de Comunicados']);
    }
}