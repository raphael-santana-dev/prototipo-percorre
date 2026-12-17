<?php

namespace App\Modules\Comunicacao\UI\Livewire\EmailLog;

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;

class EmailLogManager extends Component
{
    use WithPagination, ComPadraoListagem, ValidaAcesso;

    public array $breadcrumbs = [];

    public bool $modalPreviewAberto = false;
    public bool $modalErroAberto = false;
    public bool $modalMetricasAberto = false;
    public ?ComunicacaoLog $logSelecionado = null;

    public string $filtro_busca = '';
    public string $filtro_canal = '';
    public string $filtro_status = '';
    public string $filtro_origem = '';
    public string $filtro_engajamento = '';

    private const COLUNAS_ORDENAVEIS = ['id', 'destinatario', 'data_agendamento', 'aberturas_count', 'status'];

    public function mount(): void
    {
        $this->autorizarTela('comunicacao.monitor_emails.listar', 'monitor de envios');
        $this->breadcrumbs = BreadcrumbHelper::generate();
        
    }

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_canal', 'filtro_status', 'filtro_origem', 'filtro_engajamento'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_busca', 'filtro_canal', 'filtro_status', 'filtro_origem', 'filtro_engajamento']);
        $this->resetPage();
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'destinatario', 'label' => 'Destinatário / Canal', 'sortable' => true],
            ['key' => 'assunto', 'label' => 'Assunto / Origem', 'sortable' => false],
            ['key' => 'data_agendamento', 'label' => 'Agendado / Enviado', 'sortable' => true],
            ['key' => 'aberturas_count', 'label' => 'Engajamento', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-28'],
        ];
    }

    public function verPreview(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.monitor_emails.visualizar', 'pré-visualizar conteúdo do envio')) {
            return;
        }

        $this->logSelecionado     = ComunicacaoLog::findOrFail($id);
        $this->modalPreviewAberto = true;
    }

    public function verMetricas(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.monitor_emails.inspecionar', 'inspecionar métricas de abertura e cliques')) {
            return;
        }

        $this->logSelecionado      = ComunicacaoLog::with('eventos')->findOrFail($id);
        $this->modalMetricasAberto = true;
    }

    public function verErro(int $id): void
    {
        if (!$this->autorizarAcao('comunicacao.monitor_emails.erro', 'visualizar detalhes do erro de envio')) {
            return;
        }

        $this->logSelecionado  = ComunicacaoLog::findOrFail($id);
        $this->modalErroAberto = true;
    }

    public function render()
    {
        $temCanal   = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal');
        $temGatilho = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'gatilho');

        // Seleciona apenas colunas leves na tabela (evita trafegar MBs de HTML da coluna `corpo`)
        $colunasLeves = [
            'id',
            'destinatario',
            'assunto',
            'template_nome',
            'origem',
            'data_agendamento',
            'data_envio',
            'aberturas_count',
            'aberto_em',
            'cliques_count',
            'ultimo_clique_em',
            'status',
            'created_at',
        ];

        if ($temCanal) {
            $colunasLeves[] = 'canal';
        }
        if ($temGatilho) {
            $colunasLeves[] = 'gatilho';
        }

        $query = ComunicacaoLog::query()->select($colunasLeves);

        if ($this->filtro_busca !== '') {
            $termo = '%' . trim($this->filtro_busca) . '%';
            $query->where(function ($sub) use ($termo, $temGatilho) {
                $sub->where('destinatario', 'ilike', $termo)
                    ->orWhere('assunto', 'ilike', $termo)
                    ->orWhere('template_nome', 'ilike', $termo);
                if ($temGatilho) {
                    $sub->orWhere('gatilho', 'ilike', $termo);
                }
            });
        }

        if ($this->filtro_canal !== '') {
            if ($temCanal) {
                $query->where('canal', $this->filtro_canal);
            } elseif ($this->filtro_canal === 'whatsapp') {
                $query->where(fn($q) => $q->where('assunto', 'ilike', 'whatsapp:%')->orWhere('template_nome', 'ilike', '%whatsapp%'));
            } else {
                $query->where(fn($q) => $q->where('assunto', 'not ilike', 'whatsapp:%')->where('template_nome', 'not ilike', '%whatsapp%'));
            }
        }

        if ($this->filtro_status !== '') {
            $query->where('status', $this->filtro_status);
        }

        if ($this->filtro_origem !== '') {
            $query->whereIn('origem', $this->filtro_origem === 'automacao' ? ['automacao', 'automação'] : [$this->filtro_origem]);
        }

        if ($this->filtro_engajamento === 'abertos') {
            $query->where(fn($q) => $q->where('aberturas_count', '>', 0)->orWhere('status', 'lido'));
        } elseif ($this->filtro_engajamento === 'nao_abertos') {
            $query->where('aberturas_count', 0)->where('status', '!=', 'lido');
        } elseif ($this->filtro_engajamento === 'clicados') {
            $query->where('cliques_count', '>', 0);
        }

        $campoOrd = in_array($this->ordenacaoCampo, self::COLUNAS_ORDENAVEIS, true) ? $this->ordenacaoCampo : 'id';
        $dirOrd   = strtolower((string) $this->ordenacaoDirecao) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($campoOrd, $dirOrd);

        // 1 única query agregada para todos os KPIs do monitor
        $agg = DB::table('comunicacao_logs')
            ->selectRaw("
                COUNT(*) FILTER (WHERE status IN ('enviado', 'entregue', 'lido')) AS enviados,
                COUNT(*) FILTER (WHERE status IN ('enviado', 'entregue', 'lido') AND (aberturas_count > 0 OR status = 'lido')) AS abertos,
                COUNT(*) FILTER (WHERE status IN ('enviado', 'entregue', 'lido') AND cliques_count > 0) AS clicados,
                COUNT(*) FILTER (WHERE status = 'pendente') AS pendentes,
                COUNT(*) FILTER (WHERE status = 'erro') AS erros
            ")
            ->first();

        $totalEnviados  = (int) ($agg->enviados ?? 0);
        $totalAbertos   = (int) ($agg->abertos ?? 0);
        $totalClicados  = (int) ($agg->clicados ?? 0);
        $totalPendentes = (int) ($agg->pendentes ?? 0);
        $totalErros     = (int) ($agg->erros ?? 0);

        $taxaAbertura = $totalEnviados > 0 ? round(($totalAbertos / $totalEnviados) * 100, 1) : 0;
        $taxaCliques  = $totalEnviados > 0 ? round(($totalClicados / $totalEnviados) * 100, 1) : 0;

        return view('livewire.comunicacao.email-log.email-log-manager', [
            'registros'      => $query->paginate($this->porPagina),
            'totalEnviados'  => $totalEnviados,
            'totalAbertos'   => $totalAbertos,
            'totalClicados'  => $totalClicados,
            'totalPendentes' => $totalPendentes,
            'totalErros'     => $totalErros,
            'temPendentes'   => $totalPendentes > 0,
            'taxaAbertura'   => $taxaAbertura,
            'taxaCliques'    => $taxaCliques,
        ])->layout('components.layouts.app', ['title' => 'Monitor Unificado de Envios']);
    }
}