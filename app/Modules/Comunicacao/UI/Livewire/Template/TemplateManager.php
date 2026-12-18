<?php

namespace App\Modules\Comunicacao\UI\Livewire\Template;

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Modules\Teste\Suri\Services\SuriApiService;

class TemplateManager extends Component
{
    use WithPagination, ComPadraoListagem, ValidaAcesso;

    public array $breadcrumbs = [];
    public string $filtro_busca = '';
    public string $filtro_canal = '';
    public string $filtro_status = '';

    // Controle de Abas: 'locais' ou 'suri_remotos'
    public string $abaAtiva = 'locais';

    // Listagem e Detalhes retornados da API da Suri (GET /api/templates e GET /api/templates/:id)
    public array $templatesSuriRemotos = [];
    public string $buscaSuriRemoto = '';
    public ?array $templateSuriDetalhe = null;
    public bool $modalDetalheSuriAberto = false;
    public ?string $erroApiSuri = null;

    public ?array $feedbackSuri = null;

    private const COLUNAS_ORDENAVEIS = ['id', 'nome', 'canal', 'assunto', 'status'];

    public function mount(): void
    {
        $this->autorizarTela('comunicacao.templates.listar', 'templates de comunicação');
        $this->breadcrumbs = BreadcrumbHelper::generate();
        
    }

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_canal', 'filtro_status'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_busca', 'filtro_canal', 'filtro_status', 'buscaSuriRemoto']);
        $this->resetPage();
    }

    public function fecharFeedbackSuri(): void
    {
        $this->feedbackSuri = null;
    }

    private function limparCacheTemplates(): void
    {
        Cache::forget('com_templates_ativos_select_v1');
        Cache::forget('comunicado_form_templates_ativos_v2');
        Cache::forget('comunicado_mgr_templates_v1');
        Cache::forget('esteira_form_catalogos_v2');
    }

    public function toggleStatus(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.status', 'alterar status do template')) {
            return;
        }

        $tpl         = EmailTemplate::findOrFail($id);
        $tpl->status = !($tpl->status ?? true);
        $tpl->save();

        $this->limparCacheTemplates();

        $this->dispatch('sucesso', msg: $tpl->status
            ? "Template '{$tpl->nome}' ativado e liberado para uso!"
            : "Template '{$tpl->nome}' desativado (oculto em novas automações e esteiras).");
    }

    public function toggleStatusPorSuriId(string $suriId): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.status', 'alterar status do template')) {
            return;
        }

        $tpl = EmailTemplate::where('suri_template_id', $suriId)->first();
        if (!$tpl) {
            $this->dispatch('erro', msg: 'Importe o template para o sistema primeiro antes de alterar o status.');
            return;
        }

        $this->toggleStatus($tpl->id);
    }

    #[Renderless]
    public function verUsoAutomacoes(int $templateId): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.visuallizar', 'visualizar vínculos do template')) {
            return;
        }

        $u                 = auth()->user();
        $isDev             = $u->hasRole('dev');
        $podeEditarAuto    = feature('comunicacao.automacao.editar') && ($isDev || $u->can('comunicacao.automacao.editar'));
        $podeEditarEsteira = feature('comunicacao.esteira_disparo.editar') && ($isDev || $u->can('comunicacao.esteira_disparo.editar'));

        $tpl = EmailTemplate::with([
            'automacoes:id,template_id,nome,evento_gatilho,status',
            'esteiraEtapas:id,esteira_id,template_id,ordem,nome',
            'esteiraEtapas.esteira:id,nome,status',
        ])->findOrFail($templateId);

        $htmlAuto = '';
        if ($tpl->automacoes->isNotEmpty()) {
            $htmlAuto .= '<div class="space-y-2">';
            foreach ($tpl->automacoes as $auto) {
                $badgeSt   = $auto->status
                    ? '<span class="px-2 py-0.5 text-[10px] font-semibold rounded bg-emerald-50 text-emerald-700 border border-emerald-200">Ativa</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-semibold rounded bg-gray-100 text-gray-500 border border-gray-200">Pausada</span>';
                $linkAbrir = $podeEditarAuto
                    ? '<a href="' . route('automacoes.edit', $auto->id) . '" class="px-2.5 py-1 rounded bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-xs font-medium text-purpura-600 hover:underline">Abrir ↗</a>'
                    : '';
                $htmlAuto .= '<div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 flex items-center justify-between gap-2">'
                    . '<div class="min-w-0">'
                    . '<div class="text-xs font-semibold text-gray-900 dark:text-white truncate">' . e($auto->nome) . '</div>'
                    . '<div class="text-[11px] font-mono text-gray-500 mt-0.5">Gatilho: ' . e($auto->evento_gatilho) . '</div>'
                    . '</div>'
                    . '<div class="flex items-center gap-2 shrink-0">' . $badgeSt . $linkAbrir . '</div></div>';
            }
            $htmlAuto .= '</div>';
        } else {
            $htmlAuto = '<span class="text-xs text-gray-400">Nenhuma regra de automação simples vinculada a este template.</span>';
        }

        $htmlEsteiras = '';
        if ($tpl->esteiraEtapas->isNotEmpty()) {
            $htmlEsteiras .= '<div class="space-y-2">';
            foreach ($tpl->esteiraEtapas as $etapa) {
                $esteira = $etapa->esteira;
                if (!$esteira) {
                    continue;
                }
                $badgeSt   = $esteira->status
                    ? '<span class="px-2 py-0.5 text-[10px] font-semibold rounded bg-emerald-50 text-emerald-700 border border-emerald-200">Ativa</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-semibold rounded bg-gray-100 text-gray-500 border border-gray-200">Pausada</span>';
                $linkAbrir = $podeEditarEsteira
                    ? '<a href="' . route('esteiras.edit', $esteira->id) . '" class="px-2.5 py-1 rounded bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-xs font-medium text-purpura-600 hover:underline">Abrir ↗</a>'
                    : '';
                $htmlEsteiras .= '<div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 flex items-center justify-between gap-2">'
                    . '<div class="min-w-0">'
                    . '<div class="text-xs font-semibold text-gray-900 dark:text-white truncate">' . e($esteira->nome) . '</div>'
                    . '<div class="text-[11px] text-gray-500 mt-0.5">Etapa #' . $etapa->ordem . ': ' . e($etapa->nome) . '</div>'
                    . '</div>'
                    . '<div class="flex items-center gap-2 shrink-0">' . $badgeSt . $linkAbrir . '</div></div>';
            }
            $htmlEsteiras .= '</div>';
        } else {
            $htmlEsteiras = '<span class="text-xs text-gray-400">Nenhuma etapa de esteira vinculada a este template.</span>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => 'Onde este Template é utilizado',
            'subtitle' => $tpl->nome,
            'icon'     => 'ph-git-branch',
            'maxWidth' => 'xl',
            'data'     => [
                'Automações por Gatilho (' . $tpl->automacoes->count() . ')' => $htmlAuto,
                'Esteiras de Disparo (' . $tpl->esteiraEtapas->count() . ')' => $htmlEsteiras,
            ],
        ]);
    }

    public function alternarAba(string $aba): void
    {
        if ($aba === 'suri_remotos' && !$this->autorizarAcao('comunicacao.templates.inspecionar', 'inspecionar templates na API da Suri')) {
            return;
        }

        $this->abaAtiva = $aba;
        if ($aba === 'suri_remotos' && empty($this->templatesSuriRemotos)) {
            $this->carregarTemplatesDaSuri();
        }
    }

    public function carregarTemplatesDaSuri(): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.inspecionar', 'consultar templates na Suri')) {
            return;
        }

        $this->erroApiSuri = null;
        $res               = app(SuriApiService::class)->listarTemplates();

        if (!$res['sucesso']) {
            $this->erroApiSuri = data_get($res, 'resposta.error')
                ?? data_get($res, 'resposta.erro')
                ?? "Falha ao consultar GET /api/templates (HTTP {$res['http_status']}).";
            $this->templatesSuriRemotos = [];
            return;
        }

        $lista = data_get($res, 'resposta.data.items')
            ?? data_get($res, 'resposta.data.data')
            ?? data_get($res, 'resposta.data')
            ?? data_get($res, 'resposta.items')
            ?? (is_array($res['resposta']) && isset($res['resposta'][0]) ? $res['resposta'] : []);

        $this->templatesSuriRemotos = is_array($lista) ? $lista : [];
        $this->dispatch('sucesso', msg: count($this->templatesSuriRemotos) . ' template(s) retornado(s) da Suri!');
    }

    public function inspecionarTemplateSuriEspecifico(string $templateId): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.inspecionar', 'inspecionar JSON do template na Suri')) {
            return;
        }

        $res = app(SuriApiService::class)->obterTemplate($templateId);

        if (!$res['sucesso']) {
            $this->dispatch('erro', msg: "Não foi possível carregar os detalhes do template '{$templateId}' na Suri.");
            return;
        }

        $this->templateSuriDetalhe   = data_get($res, 'resposta.data') ?? $res['resposta'];
        $this->modalDetalheSuriAberto = true;
    }

    public function importarTemplateDaSuriParaLocal(string $suriTemplateId, string $titulo, string $corpo, string $categoria = 'MARKETING'): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.criar', 'importar template da Suri')) {
            return;
        }

        $existente = EmailTemplate::where('suri_template_id', $suriTemplateId)->first(['id', 'nome']);
        if ($existente) {
            $this->dispatch('erro', msg: "Este template da Suri já está vinculado ao template local #{$existente->id} ({$existente->nome}).");
            return;
        }

        EmailTemplate::create([
            'nome'               => $titulo ?: "Template Suri {$suriTemplateId}",
            'assunto'            => $titulo ?: 'Mensagem WhatsApp',
            'corpo'              => nl2br(e($corpo)),
            'canal'              => 'whatsapp',
            'status'             => true,
            'suri_template_id'   => $suriTemplateId,
            'configuracoes_suri' => ['category' => $categoria],
        ]);

        $this->limparCacheTemplates();
        $this->dispatch('sucesso', msg: "Template '{$titulo}' importado da Suri para o sistema local!");
    }

    public function sincronizarSuri(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.editar', 'sincronizar template com a Suri')) {
            return;
        }

        $template = EmailTemplate::findOrFail($id);
        $res      = app(SuriApiService::class)->syncTemplateComDetalhes($template);

        if (!empty($res['suri_template_id'])) {
            $template->update(['suri_template_id' => $res['suri_template_id']]);
            $this->limparCacheTemplates();

            $this->feedbackSuri = [
                'sucesso' => true,
                'titulo'  => 'Sincronizado com a Suri!',
                'detalhe' => "Template '{$template->nome}' vinculado ao ID: {$res['suri_template_id']}",
                'http'    => $res['http_status'] ?? 200,
            ];
            $this->dispatch('sucesso', msg: 'Template sincronizado com a Suri com sucesso!');
        } else {
            $erroMsg = data_get($res, 'resposta.error.message')
                ?? data_get($res, 'resposta.error')
                ?? data_get($res, 'resposta.message')
                ?? 'Falha ao sincronizar com a Suri.';
            if (is_array($erroMsg)) {
                $erroMsg = json_encode($erroMsg, JSON_UNESCAPED_UNICODE);
            }

            $this->feedbackSuri = [
                'sucesso' => false,
                'titulo'  => 'Erro na Sincronização Suri',
                'detalhe' => (string) $erroMsg,
                'http'    => $res['http_status'] ?? 500,
            ];
            $this->dispatch('erro', msg: "Falha ao sincronizar: {$erroMsg}");
        }
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'id', 'label' => '#ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'nome', 'label' => 'Nome do Template', 'sortable' => true],
            ['key' => 'canal', 'label' => 'Canal', 'sortable' => true, 'class' => 'w-32 text-center'],
            ['key' => 'assunto', 'label' => 'Assunto / ID Suri', 'sortable' => true],
            ['key' => 'uso', 'label' => 'Vínculos', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'text-center w-28'],
            ['key' => 'acoes', 'label' => '', 'sortable' => false, 'class' => 'text-right w-32'],
        ];
    }

    #[Renderless]
    public function preVisualizar(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.visuallizar', 'pré-visualizar template')) {
            return;
        }

        $template     = EmailTemplate::select(['id', 'nome', 'assunto', 'corpo', 'canal', 'botoes'])->findOrFail($id);
        $canal        = $template->canal ?? 'email';
        $botoes       = is_array($template->botoes) ? $template->botoes : [];
        $conteudoHtml = $template->corpo ?: '<p class="text-gray-500 italic">Sem conteúdo disponível.</p>';

        $html = '<div class="bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-5 mt-2 shadow-inner">';
        $html .= '  <div class="mb-4 pb-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">';
        $html .= '      <div><span class="block text-[10px] font-bold text-gray-500 uppercase tracking-wider mb-0.5">Assunto:</span>';
        $html .= '      <span class="block text-sm font-bold text-gray-900 dark:text-gray-100">' . e($template->assunto) . '</span></div>';
        $html .= '      <span class="px-2.5 py-1 text-[10px] font-bold uppercase rounded bg-purpura-100 text-purpura-700">' . strtoupper($canal) . '</span>';
        $html .= '  </div>';
        $html .= '  <div class="prose prose-sm max-w-none text-gray-700 dark:text-gray-300">' . $conteudoHtml . '</div>';

        if (!empty($botoes)) {
            $html .= '<div class="mt-4 pt-3 border-t border-gray-200 dark:border-gray-700 space-y-1.5">';
            $html .= '<span class="block text-[10px] font-bold text-gray-500 uppercase tracking-wider">Botões / Opções Configuradas:</span>';
            foreach ($botoes as $b) {
                $txt = $b['texto'] ?? $b['text'] ?? '';
                if (empty($txt)) {
                    continue;
                }
                $html .= '<div class="px-3 py-1.5 bg-white dark:bg-gray-900 border border-gray-200 rounded text-xs font-bold text-purpura-700">' . e($txt) . '</div>';
            }
            $html .= '</div>';
        }

        $html .= '</div>';

        $this->dispatch('load-quick-view', [
            'title'    => 'Pré-visualização do Template',
            'subtitle' => $template->nome,
            'icon'     => 'ph-envelope-open',
            'maxWidth' => '2xl',
            'data'     => ['Layout da Mensagem' => $html],
        ]);
    }

    public function excluir(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.templates.excluir', 'excluir template')) {
            return;
        }

        try {
            EmailTemplate::findOrFail($id)->delete();
            $this->limparCacheTemplates();
            $this->dispatch('sucesso', msg: 'Template removido com sucesso!');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->dispatch('erro', msg: 'Não é possível excluir este template pois ele já está em uso.');
        }
    }

    public function render()
    {
        $temStatus = ComunicacaoSchemaService::temColuna('email_templates', 'status');
        $temCanal  = ComunicacaoSchemaService::temColuna('email_templates', 'canal');

        $cols = ['id', 'nome', 'assunto', 'suri_template_id', 'created_at'];
        if ($temCanal) {
            $cols[] = 'canal';
        }
        if ($temStatus) {
            $cols[] = 'status';
        }

        $query = EmailTemplate::select($cols)
            ->withCount(['automacoes', 'esteiraEtapas'])
            ->when($this->filtro_busca !== '', function ($q) {
                $termo = '%' . trim($this->filtro_busca) . '%';
                $q->where(fn($sub) => $sub
                    ->where('nome', 'ilike', $termo)
                    ->orWhere('assunto', 'ilike', $termo)
                    ->orWhere('suri_template_id', 'ilike', $termo));
            })
            ->when($temCanal && $this->filtro_canal !== '', fn($q) => $q->where('canal', $this->filtro_canal))
            ->when($temStatus && $this->filtro_status !== '', fn($q) => $q->where('status', (bool) $this->filtro_status));

        $campoOrd = in_array($this->ordenacaoCampo, self::COLUNAS_ORDENAVEIS, true) ? $this->ordenacaoCampo : 'id';
        $dirOrd   = strtolower((string) $this->ordenacaoDirecao) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($campoOrd, $dirOrd);

        // KPIs em 1 única query agregada
        $agg = DB::table('email_templates')
            ->selectRaw(
                'COUNT(*) AS total'
                . ($temStatus ? ', COUNT(*) FILTER (WHERE status = true) AS ativos' : ', COUNT(*) AS ativos')
                . ", COUNT(*) FILTER (WHERE suri_template_id IS NOT NULL AND suri_template_id <> '') AS suri_sync"
                . ($temCanal ? ", COUNT(*) FILTER (WHERE canal IN ('whatsapp', 'ambos')) AS whatsapp" : ', 0 AS whatsapp')
            )
            ->first();

        $metricas = [
            [
                'label'      => 'Total de Templates',
                'value'      => (int) ($agg->total ?? 0),
                'color_text' => 'text-indigo-600 dark:text-indigo-400',
                'color_bg'   => 'bg-indigo-100 dark:bg-indigo-900/30',
                'icon'       => '<i class="ph-fill ph-file-text text-xl text-indigo-600"></i>',
            ],
            [
                'label'      => 'Templates Ativos',
                'value'      => (int) ($agg->ativos ?? 0),
                'color_text' => 'text-emerald-600 dark:text-emerald-400',
                'color_bg'   => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon'       => '<i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>',
            ],
            [
                'label'      => 'Compatíveis WhatsApp',
                'value'      => (int) ($agg->whatsapp ?? 0),
                'color_text' => 'text-green-600 dark:text-green-400',
                'color_bg'   => 'bg-green-100 dark:bg-green-900/30',
                'icon'       => '<i class="ph-fill ph-whatsapp-logo text-xl text-green-600"></i>',
            ],
            [
                'label'      => 'Sincronizados Suri',
                'value'      => (int) ($agg->suri_sync ?? 0),
                'color_text' => 'text-purpura-600 dark:text-purpura-400',
                'color_bg'   => 'bg-purpura-100 dark:bg-purpura-900/30',
                'icon'       => '<i class="ph-fill ph-cloud-check text-xl text-purpura-600"></i>',
            ],
        ];

        $templatesSuriFiltrados = collect($this->templatesSuriRemotos);
        if (!empty(trim($this->buscaSuriRemoto))) {
            $termo                  = mb_strtolower(trim($this->buscaSuriRemoto), 'UTF-8');
            $templatesSuriFiltrados = $templatesSuriFiltrados->filter(fn($item) => str_contains(mb_strtolower(json_encode($item), 'UTF-8'), $termo))->values();
        }

        // Carrega o mapa de vínculo Suri fora do Blade (apenas quando a aba remota está ativa)
        $mapaLocaisPorSuriId = $this->abaAtiva === 'suri_remotos'
            ? EmailTemplate::whereNotNull('suri_template_id')
                ->get($temStatus ? ['id', 'suri_template_id', 'status'] : ['id', 'suri_template_id'])
                ->keyBy('suri_template_id')
            : collect();

        return view('livewire.comunicacao.template.template-manager', [
            'registros'              => $query->paginate($this->porPagina),
            'templatesSuriFiltrados' => $templatesSuriFiltrados,
            'mapaLocaisPorSuriId'    => $mapaLocaisPorSuriId,
            'metricas'               => $metricas,
            'temCanal'               => $temCanal,
            'temStatus'              => $temStatus,
        ])->layout('components.layouts.app', ['title' => 'Templates de Comunicação']);
    }
}