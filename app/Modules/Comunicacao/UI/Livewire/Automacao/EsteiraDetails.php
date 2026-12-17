<?php

namespace App\Modules\Comunicacao\UI\Livewire\Automacao;

use Livewire\Component;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Services\CatalogoGatilhosService;
use App\Modules\Comunicacao\Services\EsteiraComunicacaoService;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\DB;

class EsteiraDetails extends Component
{
    use WithPagination, ValidaAcesso;

    public EsteiraComunicacao $esteira;
    public array $breadcrumbs = [];

    public string $filtro_busca = '';
    public string $filtro_etapa = '';
    public string $filtro_status = '';
    public string $filtro_data_inicio = '';
    public string $filtro_data_fim = '';

    // Modal de Reinício da Esteira
    public bool $modalReiniciarAberto = false;
    public bool $reiniciarIgnorarAntiSpam = true;
    public bool $reiniciarIgnorarGatilhoPrimeiraEtapa = true;
    public bool $reiniciarIncluirRetroativos = true;
    public bool $reiniciarDispararAgora = true;
    public int $reiniciarTotalDisparosAtuais = 0;
    public int $reiniciarTotalElegiveis = 0;

    public function mount($id): void
    {
        $this->autorizarTela('comunicacao.esteira_disparo.detalhar', 'detalhes da esteira de disparo');

        $this->esteira = EsteiraComunicacao::with(['etapas.template:id,nome,canal', 'ciclo:id,nome', 'formulario:id,titulo'])->findOrFail($id);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Esteiras de Disparo', 'url' => route('esteiras.index')],
            ['label' => $this->esteira->nome, 'url' => '#'],
        ];
    }

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_etapa', 'filtro_status', 'filtro_data_inicio', 'filtro_data_fim'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_busca', 'filtro_etapa', 'filtro_status', 'filtro_data_inicio', 'filtro_data_fim']);
        $this->resetPage();
    }

    public function alternarStatusEsteira(): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.pausar', 'pausar ou ativar esteira')) {
            return;
        }

        $this->esteira->status = !$this->esteira->status;
        $this->esteira->save();
        $this->dispatch('sucesso', msg: $this->esteira->status ? 'Esteira ativada!' : 'Esteira pausada!');
    }

    public function processarEsteiraAgora(): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.adiantar_processamento', 'processar fila da esteira agora')) {
            return;
        }

        $this->esteira->refresh()->load(['etapas.template', 'ciclo', 'formulario']);
        $enviados = EsteiraComunicacaoService::processarEsteira($this->esteira);
        $this->dispatch('sucesso', msg: "Verificação executada! {$enviados} novo(s) disparo(s) processado(s).");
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

    public function abrirModalReiniciar(): void
    {
        if (!$this->autorizarReinicioEsteira()) {
            return;
        }

        $condicoes = is_array($this->esteira->condicoes) ? $this->esteira->condicoes : [];

        $this->reiniciarIgnorarAntiSpam             = true;
        $this->reiniciarIgnorarGatilhoPrimeiraEtapa = !$this->esteira->isPorEvento();
        $this->reiniciarIncluirRetroativos          = (bool) ($condicoes['incluir_retroativos'] ?? true);
        $this->reiniciarDispararAgora               = true;
        $this->reiniciarTotalDisparosAtuais         = EsteiraDisparo::where('esteira_id', $this->esteira->id)->count();
        $this->reiniciarTotalElegiveis              = EsteiraComunicacaoService::contarPublicoElegivel($this->esteira);
        $this->modalReiniciarAberto                 = true;
    }

    public function fecharModalReiniciar(): void
    {
        $this->modalReiniciarAberto = false;
    }

    public function confirmarReinicioEsteira(): void
    {
        if (!$this->autorizarReinicioEsteira()) {
            return;
        }

        $resultado = EsteiraComunicacaoService::reiniciarEsteira(
            esteiraId: $this->esteira->id,
            ignorarAntiSpam: $this->reiniciarIgnorarAntiSpam,
            ignorarGatilhoPrimeiraEtapa: $this->reiniciarIgnorarGatilhoPrimeiraEtapa,
            incluirRetroativos: $this->reiniciarIncluirRetroativos,
            dispararAgora: $this->reiniciarDispararAgora
        );

        $this->esteira->refresh()->load(['etapas.template:id,nome,canal', 'ciclo:id,nome', 'formulario:id,titulo']);
        $this->modalReiniciarAberto = false;
        $this->resetPage();

        $partes = ["{$resultado['disparos_removidos']} registro(s) limpo(s)"];
        if ($resultado['jobs_removidos'] > 0) {
            $partes[] = "{$resultado['jobs_removidos']} job(s) pendente(s) cancelado(s)";
        }

        if ($this->reiniciarDispararAgora) {
            $partes[] = "{$resultado['novos_disparos']} novo(s) disparo(s) colocado(s) na fila";
            $this->dispatch('sucesso', msg: 'Esteira reiniciada! ' . implode(' • ', $partes) . '.');
        } else {
            $this->dispatch('sucesso', msg: 'Esteira reiniciada e pausada na 1ª etapa! ' . implode(' • ', $partes) . '.');
        }
    }

    public function reenviarEtapa(int $disparoId): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.reenviar', 'reenviar etapa da esteira')) {
            return;
        }

        $ok = EsteiraComunicacaoService::reenviarDisparoIndividual($disparoId);

        if ($ok) {
            $this->dispatch('sucesso', msg: 'Disparo da etapa colocado na fila de envio imediato para este destinatário!');
        } else {
            $this->dispatch('erro', msg: 'Não foi possível reenviar: verifique se o template da etapa ainda existe.');
        }
    }

    public function cancelarEtapasDestinatario(int $disparoId): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.pausar', 'cancelar próximas etapas para o destinatário')) {
            return;
        }

        $disparo = EsteiraDisparo::findOrFail($disparoId);

        if ($disparo->status !== 'enviado') {
            $disparo->update([
                'status'        => 'cancelado_manual',
                'motivo_status' => 'Cancelado manualmente por ' . (auth()->user()->name ?? 'Administrador'),
            ]);
        }

        $qtdBloqueada = EsteiraComunicacaoService::cancelarProximasEtapasDestinatario(
            $this->esteira->id,
            $disparo->destinatario_email,
            $disparo->entidade_id,
            $disparo->destinatario_nome,
            $disparo->entidade_tipo
        );

        $this->dispatch('sucesso', msg: "Próximas etapas canceladas para {$disparo->destinatario_email} ({$qtdBloqueada} etapa(s) futura(s) bloqueada(s)).");
    }

    public function reativarDestinatario(int $disparoId): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.pausar', 'reativar destinatário na esteira')) {
            return;
        }

        $disparo   = EsteiraDisparo::findOrFail($disparoId);
        $removidos = EsteiraComunicacaoService::reativarDestinatarioNaEsteira(
            $this->esteira->id,
            $disparo->destinatario_email,
            $disparo->entidade_id
        );

        $this->dispatch('sucesso', msg: "Destinatário reativado na esteira! {$removidos} bloqueio(s) manual(is) removido(s).");
    }

    #[Renderless]
    public function showQuickView(int $disparoId): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.visualizar', 'visualizar detalhes do disparo')) {
            return;
        }

        $disparo = EsteiraDisparo::with(['etapa.template:id,nome'])->findOrFail($disparoId);

        $log = $disparo->comunicado_id
            ? Comunicado::with('eventos')->find($disparo->comunicado_id)
            : Comunicado::with('eventos')
                ->where('template_id', $disparo->etapa->template_id ?? 0)
                ->where('destinatarios', 'ilike', '%' . $disparo->destinatario_email . '%')
                ->latest('id')
                ->first();

        $eventosHtml = '<div class="space-y-2 mt-1">';
        if ($log && $log->eventos && $log->eventos->count() > 0) {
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

        $this->dispatch('load-quick-view', [
            'title'    => $disparo->destinatario_nome ?: $disparo->destinatario_email,
            'subtitle' => 'Etapa #' . ($disparo->etapa->ordem ?? '-') . ' • ' . ($disparo->enviado_em ? $disparo->enviado_em->format('d/m/Y \à\s H:i:s') : '-'),
            'icon'     => 'ph-paper-plane-tilt',
            'data'     => [
                'Destinatário'                         => '<div class="text-xs"><b>Nome:</b> ' . e($disparo->destinatario_nome ?: '-') . '<br><b>Contato:</b> ' . e($disparo->destinatario_email) . '</div>',
                'Etapa e Template'                     => '<div class="text-xs"><b>Etapa:</b> ' . e($disparo->etapa->nome ?? '-') . '<br><b>Template:</b> ' . e($disparo->etapa->template->nome ?? '-') . '<br><b>Observação:</b> ' . e($disparo->motivo_status ?? '-') . '</div>',
                'Resumo de Leituras e Cliques'         => $log
                    ? '<div class="text-xs space-y-1"><b>Aberturas:</b> ' . $log->aberturas_count . 'x (1ª leitura: ' . ($log->aberto_em ? $log->aberto_em->format('d/m/Y H:i') : '-') . ')<br><b>Cliques em Links:</b> ' . $log->cliques_count . 'x</div>'
                    : '<span class="text-xs text-gray-400">Sem rastreamento aplicável.</span>',
                'Linha do Tempo (Aberturas e Cliques)' => $eventosHtml,
            ],
        ]);
    }

    public function render()
    {
        $query = EsteiraDisparo::with(['etapa.template:id,nome'])
            ->where('esteira_id', $this->esteira->id)
            ->when($this->filtro_busca !== '', function ($q) {
                $termo = '%' . trim($this->filtro_busca) . '%';
                $q->where(fn($sub) => $sub->where('destinatario_email', 'ilike', $termo)->orWhere('destinatario_nome', 'ilike', $termo));
            })
            ->when($this->filtro_etapa !== '', fn($q) => $q->where('etapa_id', (int) $this->filtro_etapa))
            ->when($this->filtro_status !== '', fn($q) => $q->where('status', $this->filtro_status))
            ->when($this->filtro_data_inicio !== '', fn($q) => $q->whereDate('enviado_em', '>=', $this->filtro_data_inicio))
            ->when($this->filtro_data_fim !== '', fn($q) => $q->whereDate('enviado_em', '<=', $this->filtro_data_fim));

        // 1 única query agregada para contadores da esteira
        $contagens = DB::table('comunicacao_esteira_disparos')
            ->where('esteira_id', $this->esteira->id)
            ->selectRaw("
                COUNT(*) FILTER (WHERE status = 'enviado') AS enviados,
                COUNT(*) FILTER (WHERE status <> 'enviado') AS ignorados
            ")
            ->first();

        $totalEnviados  = (int) ($contagens->enviados ?? 0);
        $totalIgnorados = (int) ($contagens->ignorados ?? 0);
        $elegiveisAgora = EsteiraComunicacaoService::contarPublicoElegivel($this->esteira);

        $historico = $query->orderByDesc('enviado_em')->orderByDesc('id')->paginate(15);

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
                'label'      => 'Público Elegível Atual',
                'value'      => $elegiveisAgora,
                'value_size' => 'text-xl',
                'color_text' => 'text-purpura-600 dark:text-purpura-400',
                'color_bg'   => 'bg-purpura-100 dark:bg-purpura-900/30',
                'icon'       => '<i class="ph-fill ph-users-three text-2xl text-purpura-600"></i>',
            ],
            [
                'label'      => 'Poupados (Saída/Condição)',
                'value'      => $totalIgnorados,
                'value_size' => 'text-xl',
                'color_text' => 'text-emerald-600 dark:text-emerald-400',
                'color_bg'   => 'bg-emerald-100 dark:bg-emerald-900/30',
                'icon'       => '<i class="ph-fill ph-shield-check text-2xl text-emerald-600"></i>',
            ],
        ];

        return view('livewire.comunicacao.automacao.esteira-details', [
            'historico'    => $historico,
            'metricas'     => $metricas,
            'gatilhoLabel' => $this->esteira->isPorEvento()
                ? CatalogoGatilhosService::obterLabel($this->esteira->evento_gatilho)
                : null,
        ])->layout('components.layouts.app', ['title' => 'Detalhes da Esteira']);
    }
}