<?php

namespace App\Modules\Comunicacao\UI\Livewire\Automacao;

use Livewire\Component;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Services\CanalDisparoService;
use App\Modules\Comunicacao\Services\CatalogoGatilhosService;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ValidaAcesso;

class AutomacaoDetails extends Component
{
    use WithPagination, ValidaAcesso;

    public Automacao $automacao;
    public array $breadcrumbs = [];

    public string $filtro_busca = '';
    public string $filtro_status = '';
    public string $filtro_canal = '';
    public string $filtro_data_inicio = '';
    public string $filtro_data_fim = '';

    public function mount($id): void
    {
        $this->autorizarTela('comunicacao.automacao.detalhar', 'detalhes da automação');

        $this->automacao   = Automacao::with('template:id,nome,canal')->findOrFail($id);
        $this->breadcrumbs = BreadcrumbHelper::generate('Histórico: ' . $this->automacao->nome);
    }

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_status', 'filtro_canal', 'filtro_data_inicio', 'filtro_data_fim'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_busca', 'filtro_status', 'filtro_canal', 'filtro_data_inicio', 'filtro_data_fim']);
        $this->resetPage();
    }

    public function alternarStatusRegra(): void
    {
        if (!$this->autorizarAcao('comunicacao.automacao.status', 'alterar status da automação')) {
            return;
        }

        $this->automacao->status = !$this->automacao->status;
        $this->automacao->save();
        $this->dispatch('sucesso', msg: $this->automacao->status ? 'Regra ativada!' : 'Regra pausada!');
    }

    #[Renderless]
    public function showQuickView(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.automacao.detalhar', 'visualizar auditoria do disparo')) {
            return;
        }

        $log   = ComunicacaoLog::with('eventos')->findOrFail($id);
        $isWpp = CanalDisparoService::isLogWhatsapp($log);

        $badgeStatus = match ($log->status) {
            'erro'     => '<span class="px-2.5 py-1 text-xs font-bold rounded-full border border-red-200 bg-red-50 text-red-700">Erro no envio</span>',
            'lido'     => '<span class="px-2.5 py-1 text-xs font-bold rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700">Lido</span>',
            'entregue' => '<span class="px-2.5 py-1 text-xs font-bold rounded-full border border-blue-200 bg-blue-50 text-blue-700">Entregue</span>',
            'pendente' => '<span class="px-2.5 py-1 text-xs font-bold rounded-full border border-amber-200 bg-amber-50 text-amber-700">Na fila</span>',
            default    => '<span class="px-2.5 py-1 text-xs font-bold rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700">Enviado</span>',
        };

        $eventosHtml = '<div class="space-y-2 mt-1">';
        if ($log->eventos && $log->eventos->count() > 0) {
            foreach ($log->eventos as $ev) {
                $badge   = $ev->tipo === 'clique'
                    ? '<span class="px-2 py-0.5 text-[10px] font-bold bg-purpura-100 text-purpura-700 rounded">CLIQUE</span>'
                    : '<span class="px-2 py-0.5 text-[10px] font-bold bg-emerald-100 text-emerald-700 rounded">ABERTURA</span>';
                $detalhe = $ev->tipo === 'clique'
                    ? "<div class='text-xs mt-1'><b>Botão:</b> " . e($ev->texto_link) . "<br><b>URL:</b> <a href='" . e($ev->url_destino) . "' target='_blank' class='text-purpura-600 underline'>" . e($ev->url_destino) . '</a></div>'
                    : '';
                $eventosHtml .= "<div class='p-2.5 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 text-xs'>
                    <div class='flex justify-between items-center'>{$badge} <span class='font-mono text-[10px] text-gray-500'>{$ev->created_at->format('d/m/Y H:i:s')}</span></div>
                    {$detalhe}
                    <div class='text-[10px] text-gray-400 mt-1'>{$ev->dispositivo} • {$ev->navegador} • IP: {$ev->ip}</div>
                </div>";
            }
        } else {
            $eventosHtml .= '<span class="text-xs text-gray-400 italic">Nenhuma abertura ou clique registrado até o momento.</span>';
        }
        $eventosHtml .= '</div>';

        $data = [
            'Canal e Status' => '<div class="flex items-center gap-2">' . $badgeStatus . '<span class="px-2 py-0.5 text-[11px] font-semibold uppercase rounded bg-gray-100 text-gray-700 border border-gray-200">' . ($isWpp ? 'WhatsApp' : 'E-mail') . '</span></div>',
            'Destinatário'   => '<span class="font-mono text-xs font-semibold text-gray-800 dark:text-gray-200">' . e($log->destinatario) . '</span>',
            'Leituras e Cliques' => '<div class="text-xs space-y-1"><b>Aberturas:</b> ' . (int) $log->aberturas_count . 'x (1ª leitura: ' . ($log->aberto_em ? $log->aberto_em->format('d/m/Y H:i') : '-') . ')<br><b>Cliques em Links:</b> ' . (int) $log->cliques_count . 'x</div>',
        ];

        if ($log->status === 'erro' && !empty($log->erro_mensagem)) {
            $data['Detalhe do Erro'] = '<div class="p-3 rounded-lg bg-red-50 border border-red-200 font-mono text-xs text-red-700 break-words">' . e($log->erro_mensagem) . '</div>';
        }

        $data['Linha do Tempo (Aberturas e Cliques)'] = $eventosHtml;

        $this->dispatch('load-quick-view', [
            'title'    => 'Auditoria do Disparo #' . $log->id,
            'subtitle' => 'Registrado em ' . ($log->data_envio ?? $log->created_at)?->format('d/m/Y \à\s H:i:s'),
            'icon'     => 'ph-paper-plane-tilt',
            'data'     => $data,
        ]);
    }

    public function render()
    {
        $temGatilho = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'gatilho');
        $temCanal   = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');

        $queryBase = ComunicacaoLog::query()
            ->where('template_id', $this->automacao->template_id);

        if ($temGatilho && !empty($this->automacao->evento_gatilho)) {
            $queryBase->where('gatilho', $this->automacao->evento_gatilho);
        }

        $queryBase
            ->when($this->filtro_busca !== '', fn($q) => $q->where('destinatario', 'ilike', '%' . trim($this->filtro_busca) . '%'))
            ->when($this->filtro_status !== '', fn($q) => $q->where('status', $this->filtro_status))
            ->when($temCanal && $this->filtro_canal !== '', fn($q) => $q->where('canal', $this->filtro_canal))
            ->when($this->filtro_data_inicio !== '', fn($q) => $q->whereDate('created_at', '>=', $this->filtro_data_inicio))
            ->when($this->filtro_data_fim !== '', fn($q) => $q->whereDate('created_at', '<=', $this->filtro_data_fim));

        // 1 única query agregada para os 4 KPIs
        $agg = (clone $queryBase)->selectRaw("
            COUNT(*) AS total,
            COUNT(*) FILTER (WHERE status IN ('enviado', 'entregue', 'lido')) AS enviados,
            COUNT(*) FILTER (WHERE status = 'erro') AS erros,
            COUNT(*) FILTER (WHERE aberturas_count > 0 OR status = 'lido') AS abertos,
            COUNT(*) FILTER (WHERE cliques_count > 0) AS clicados
        ")->first();

        $totalEnviados = (int) ($agg->enviados ?? 0);
        $totalErros    = (int) ($agg->erros ?? 0);
        $totalAbertos  = (int) ($agg->abertos ?? 0);
        $totalClicados = (int) ($agg->clicados ?? 0);

        $taxaAbertura = $totalEnviados > 0 ? round(($totalAbertos / $totalEnviados) * 100, 1) : 0;
        $taxaCliques  = $totalEnviados > 0 ? round(($totalClicados / $totalEnviados) * 100, 1) : 0;

        $cols = ['id', 'destinatario', 'assunto', 'template_nome', 'status', 'aberturas_count', 'cliques_count', 'data_envio', 'created_at', 'erro_mensagem'];
        if ($temCanal) {
            $cols[] = 'canal';
        }

        $historico = (clone $queryBase)
            ->select($cols)
            ->orderByDesc('id')
            ->paginate(15);

        $metricas = [
            [
                'label'      => 'Disparos Enviados',
                'value'      => $totalEnviados,
                'value_size' => 'text-xl',
                'color_text' => 'text-blue-600 dark:text-blue-400',
                'color_bg'   => 'bg-blue-100 dark:bg-blue-900/30',
                'icon'       => '<i class="ph-fill ph-paper-plane-tilt text-2xl text-blue-600"></i>',
            ],
            [
                'label'      => 'Taxa de Abertura / Leitura',
                'value'      => "{$taxaAbertura}% ({$totalAbertos})",
                'value_size' => 'text-xl',
                'color_text' => 'text-emerald-600 dark:text-emerald-400',
                'color_bg'   => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon'       => '<i class="ph-fill ph-envelope-open text-2xl text-emerald-600"></i>',
            ],
            [
                'label'      => 'Taxa de Cliques (CTR)',
                'value'      => "{$taxaCliques}% ({$totalClicados})",
                'value_size' => 'text-xl',
                'color_text' => 'text-purpura-600 dark:text-purpura-400',
                'color_bg'   => 'bg-purpura-100 dark:bg-purpura-900/30',
                'icon'       => '<i class="ph-fill ph-cursor-click text-2xl text-purpura-600"></i>',
            ],
            [
                'label'      => 'Com Falha',
                'value'      => $totalErros,
                'value_size' => 'text-xl',
                'color_text' => 'text-red-600 dark:text-red-400',
                'color_bg'   => 'bg-red-100 dark:bg-red-900/30',
                'icon'       => '<i class="ph-fill ph-warning-circle text-2xl text-red-600"></i>',
            ],
        ];

        return view('livewire.comunicacao.automacao.automacao-details', [
            'historico'    => $historico,
            'metricas'     => $metricas,
            'gatilhoLabel' => CatalogoGatilhosService::obterLabel($this->automacao->evento_gatilho),
            'temCanal'     => $temCanal,
        ])->layout('components.layouts.app', ['title' => 'Métricas da Automação']);
    }
}