@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));
@endphp

<div class="w-full relative">

    <x-comunicacao-nav active="esteiras" />

    <x-page-header
        title="Esteiras de Disparo"
        subtitle="Gerencie réguas automatizadas por gatilho de evento ou por agendamento em múltiplas etapas"
        icon="ph ph-git-merge"
        badge=""
        :breadcrumbs="$breadcrumbs"
        :metricas="$metricas ?? null">

        <x-slot name="actions">
            @if($pode('comunicacao.esteira_disparo.adiantar_processamento'))
                <button type="button" wire:click="processarAgora" wire:loading.attr="disabled" wire:target="processarAgora" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700 disabled:opacity-60">
                    <i class="ph ph-play" wire:loading.remove wire:target="processarAgora"></i>
                    <i class="ph ph-spinner animate-spin" wire:loading wire:target="processarAgora"></i>
                    <span wire:loading.remove wire:target="processarAgora">Executar Fila Agora</span>
                    <span wire:loading wire:target="processarAgora">Processando...</span>
                </button>
            @endif
            @if($pode('comunicacao.esteira_disparo.criar'))
                <a href="{{ route('esteiras.create') }}" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none">
                    <i class="ph ph-plus"></i> Nova Esteira
                </a>
            @endif
        </x-slot>
    </x-page-header>

    <x-table
        :headers="$this->headers"
        :registros="$registros"
        :ordenacaoCampo="$ordenacaoCampo"
        :ordenacaoDirecao="$ordenacaoDirecao">

        <x-slot name="search">
            <div class="relative w-full sm:w-72 shrink-0">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" wire:model.live.debounce.300ms="filtro_busca" placeholder="Buscar por nome ou gatilho..." class="w-full pl-9 h-9 bg-white border-gray-200 text-sm rounded-lg focus:ring-1 focus:ring-purpura-500 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
            </div>
        </x-slot>

        <x-slot name="filters">
            <div class="flex flex-wrap items-center gap-2">
                @if($temColunaGatilho)
                    <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                        <span class="text-[11px] text-gray-400 mr-1.5">Disparo:</span>
                        <select wire:model.live="filtro_modo" class="border-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                            <option value="">Todos</option>
                            <option value="evento">Por Gatilho de Evento</option>
                            <option value="agendada">Por Público / Agenda</option>
                        </select>
                    </div>
                @endif

                <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                    <span class="text-[11px] text-gray-400 mr-1.5">Status:</span>
                    <select wire:model.live="filtro_status" class="border-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                        <option value="">Todos</option>
                        <option value="1">Ativas</option>
                        <option value="0">Pausadas</option>
                    </select>
                </div>

                <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                    <span class="text-[11px] text-gray-400 mr-1.5">Público:</span>
                    <select wire:model.live="filtro_publico" class="border-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                        <option value="">Todos</option>
                        <option value="inscricoes">Inscrições (Ciclo)</option>
                        <option value="formulario_publico">Formulários Gerais</option>
                        <option value="estudantes">Estudantes</option>
                        <option value="usuarios">Usuários Internos</option>
                        <option value="lista_manual">Lista Manual</option>
                    </select>
                </div>

                @if($filtro_busca !== '' || $filtro_status !== '' || $filtro_publico !== '' || $filtro_modo !== '')
                    <button type="button" wire:click="limparFiltros" class="h-9 px-3 text-xs font-medium text-gray-500 hover:text-gray-900 bg-gray-100 dark:bg-gray-800 rounded-lg transition">
                        Limpar
                    </button>
                @endif
            </div>
        </x-slot>

        @forelse($registros as $esteira)
            @php
                $progresso = $progressoMap[$esteira->id] ?? [
                    'label'   => 'Aguardando',
                    'detalhe' => '-',
                    'cor'     => 'bg-gray-100 text-gray-600 border-gray-200',
                ];
            @endphp
            <tr wire:key="esteira-row-{{ $esteira->id }}" class="hover:bg-gray-50/70 dark:hover:bg-gray-800/40 transition-colors">
                <td class="px-4 py-3 whitespace-nowrap text-xs font-mono text-gray-400">
                    #{{ str_pad($esteira->id, 3, '0', STR_PAD_LEFT) }}
                </td>

                <td class="px-4 py-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if($pode('comunicacao.esteira_disparo.detalhar'))
                            <a href="{{ route('esteiras.show', $esteira->id) }}" class="text-sm font-semibold text-gray-900 dark:text-white hover:text-purpura-600 transition">
                                {{ $esteira->nome }}
                            </a>
                        @else
                            <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $esteira->nome }}</span>
                        @endif

                        @if($esteira->isPorEvento())
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800"
                                  title="{{ $gatilhosLabels[$esteira->evento_gatilho] ?? $esteira->evento_gatilho }}">
                                <i class="ph-fill ph-lightning"></i>
                                <span class="font-mono">{{ $esteira->evento_gatilho }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="text-xs text-gray-500 mt-0.5">
                        @if($esteira->publico_alvo === 'inscricoes')
                            Inscrições: {{ $esteira->ciclo->nome ?? 'Todos os Ciclos' }}
                        @elseif($esteira->publico_alvo === 'formulario_publico')
                            Formulário: {{ $esteira->formulario->titulo ?? 'Removido' }}
                        @elseif($esteira->publico_alvo === 'estudantes')
                            Estudantes Matriculados
                        @elseif($esteira->publico_alvo === 'usuarios')
                            Usuários Internos
                        @else
                            Lista Manual
                        @endif
                    </div>
                </td>

                <td class="px-4 py-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach($esteira->etapas as $et)
                            @php
                                $resumoAg = \App\Modules\Comunicacao\Services\EsteiraComunicacaoService::formatarResumoAgendamento($et);
                            @endphp
                            @if($pode('comunicacao.esteira_disparo.visualizar'))
                                <button type="button"
                                        wire:click="previewTemplate({{ $et->template_id }})"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700 hover:border-gray-400 transition"
                                        title="{{ $et->nome }} ({{ $et->template->nome ?? 'Sem template' }})">
                                    <span class="font-mono text-[10px] text-gray-400">#{{ $et->ordem }}</span>
                                    <span>{{ $resumoAg }}</span>
                                </button>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700">
                                    <span class="font-mono text-[10px] text-gray-400">#{{ $et->ordem }}</span>
                                    <span>{{ $resumoAg }}</span>
                                </span>
                            @endif
                            @if(!$loop->last)
                                <span class="text-gray-300 text-xs">→</span>
                            @endif
                        @endforeach
                    </div>
                </td>

                <td class="px-4 py-3 whitespace-nowrap text-center">
                    <div class="inline-flex flex-col items-center">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-[11px] font-semibold border {{ $progresso['cor'] }}">
                            <span>{{ $progresso['label'] }}</span>
                        </span>
                        <span class="text-[10px] text-gray-400 mt-0.5 truncate max-w-[165px]" title="{{ $progresso['detalhe'] }}">
                            {{ $progresso['detalhe'] }}
                        </span>
                    </div>
                </td>

                <td class="px-4 py-3 whitespace-nowrap text-center">
                    @if($pode('comunicacao.esteira_disparo.detalhar'))
                        <a href="{{ route('esteiras.show', $esteira->id) }}" class="text-xs font-semibold text-gray-700 dark:text-gray-200 hover:text-purpura-600 underline decoration-gray-300 underline-offset-2">
                            {{ number_format($esteira->disparos_enviados_count, 0, ',', '.') }}
                        </a>
                    @else
                        <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">{{ number_format($esteira->disparos_enviados_count, 0, ',', '.') }}</span>
                    @endif
                </td>

                <td class="px-4 py-3 whitespace-nowrap text-center">
                    @if($pode('comunicacao.esteira_disparo.pausar'))
                        <div class="inline-flex items-center gap-2">
                            <x-toggle :status="$esteira->status" action="toggleStatus({{ $esteira->id }})" />
                            <span class="text-[11px] font-medium {{ $esteira->status ? 'text-gray-700 dark:text-gray-200' : 'text-gray-400' }}">
                                {{ $esteira->status ? 'Ativa' : 'Pausada' }}
                            </span>
                        </div>
                    @else
                        <span class="px-2 py-0.5 text-[11px] font-medium rounded border {{ $esteira->status ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-100 text-gray-500 border-gray-200' }}">
                            {{ $esteira->status ? 'Ativa' : 'Pausada' }}
                        </span>
                    @endif
                </td>

                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        @if($pode('comunicacao.esteira_disparo.detalhar'))
                            <a href="{{ route('esteiras.show', $esteira->id) }}" class="p-1.5 text-gray-400 rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800 transition" title="Ver Disparos">
                                <i class="text-base ph ph-chart-line-up"></i>
                            </a>
                        @endif
                        @if($pode('comunicacao.esteira_disparo.editar') || $pode('comunicacao.esteira_disparo.reenviar'))
                            <button type="button"
                                    wire:click="abrirModalReiniciar({{ $esteira->id }})"
                                    class="p-1.5 text-amber-600 rounded hover:text-amber-700 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-gray-800 transition"
                                    title="Reiniciar Esteira e Reenviar Mensagens">
                                <i class="text-base ph ph-arrow-counter-clockwise"></i>
                            </button>
                        @endif
                        @if($pode('comunicacao.esteira_disparo.editar'))
                            <a href="{{ route('esteiras.edit', $esteira->id) }}" class="p-1.5 text-gray-400 rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800 transition" title="Editar Esteira">
                                <i class="text-base ph ph-pencil-simple"></i>
                            </a>
                        @endif
                        @if($pode('comunicacao.esteira_disparo.excluir'))
                            <button type="button" wire:click="excluir({{ $esteira->id }})" class="p-1.5 text-gray-400 rounded hover:text-red-600 hover:bg-red-50 dark:hover:bg-gray-800 transition" title="Excluir Esteira" onclick="confirm('Excluir esta esteira e todo o seu histórico?') || event.stopImmediatePropagation()">
                                <i class="text-base ph ph-trash"></i>
                            </button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="px-4 py-12 text-center text-gray-500 text-sm">
                    Nenhuma esteira de disparos cadastrada.
                </td>
            </tr>
        @endforelse
    </x-table>

    {{-- MODAL: REINICIAR ESTEIRA E REENVIAR MENSAGENS --}}
    @if($modalReiniciarAberto)
        <div class="fixed inset-0 z-[120] flex items-center justify-center bg-gray-900/60 backdrop-blur-xs px-4"
             @keydown.escape.window="$wire.fecharModalReiniciar()">
            <div class="bg-white dark:bg-gray-800 w-full max-w-xl rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">

                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 bg-amber-50 dark:bg-amber-950/30 flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="w-9 h-9 rounded-lg bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                            <i class="ph-fill ph-arrow-counter-clockwise text-lg"></i>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                                Reiniciar Esteira e Reenviar Mensagens
                            </h3>
                            <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5">
                                {{ $esteiraReiniciarNome }}
                            </p>
                        </div>
                    </div>
                    <button type="button" wire:click="fecharModalReiniciar" class="text-gray-400 hover:text-gray-700 dark:hover:text-white p-1">
                        <i class="ph-bold ph-x text-base"></i>
                    </button>
                </div>

                <div class="p-5 space-y-4 overflow-y-auto custom-scrollbar">
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700">
                            <span class="block text-[10px] font-bold uppercase text-gray-400">Histórico a ser zerado</span>
                            <span class="text-base font-extrabold text-gray-900 dark:text-white mt-0.5 block">
                                {{ number_format($reiniciarTotalDisparosAtuais, 0, ',', '.') }} registro(s)
                            </span>
                        </div>
                        <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700">
                            <span class="block text-[10px] font-bold uppercase text-gray-400">Público elegível atual</span>
                            <span class="text-base font-extrabold text-purpura-600 dark:text-purpura-400 mt-0.5 block">
                                {{ number_format($reiniciarTotalElegiveis, 0, ',', '.') }} destinatário(s)
                            </span>
                        </div>
                    </div>

                    <div class="space-y-2.5">
                        <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-900 transition">
                            <input type="checkbox" wire:model="reiniciarIgnorarAntiSpam" class="mt-0.5 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 dark:text-white block">Ignorar trava anti-spam (forçar reenvio)</span>
                                <span class="text-gray-500 dark:text-gray-400 leading-relaxed">
                                    Permite reenviar as mensagens mesmo para destinatários que já receberam este template/gatilho anteriormente.
                                </span>
                            </div>
                        </label>

                        <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-900 transition">
                            <input type="checkbox" wire:model.live="reiniciarIgnorarGatilhoPrimeiraEtapa" class="mt-0.5 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 dark:text-white block">Enviar para todos, independente do gatilho da 1ª etapa</span>
                                <span class="text-gray-500 dark:text-gray-400 leading-relaxed">
                                    Ignora data fixa, evento gatilho, atrasos e prazos vencidos na 1ª mensagem, disparando para todo o público elegível.
                                </span>
                            </div>
                        </label>

                        @if(!$reiniciarIgnorarGatilhoPrimeiraEtapa)
                            <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 cursor-pointer">
                                <input type="checkbox" wire:model="reiniciarIncluirRetroativos" class="mt-0.5 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                                <div class="text-xs">
                                    <span class="font-bold text-gray-900 dark:text-white block">Disparar também para prazos já vencidos (retroativo)</span>
                                    <span class="text-gray-500 dark:text-gray-400 leading-relaxed">
                                        Inclui destinatários cujo prazo da etapa já havia vencido antes da criação desta esteira.
                                    </span>
                                </div>
                            </label>
                        @endif

                        <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-900 transition">
                            <input type="checkbox" wire:model="reiniciarDispararAgora" class="mt-0.5 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 dark:text-white block">Ativar e enfileirar a 1ª etapa imediatamente</span>
                                <span class="text-gray-500 dark:text-gray-400 leading-relaxed">
                                    Se desmarcado, apenas limpa os disparos anteriores e deixa a esteira pausada na 1ª etapa para você ativar depois.
                                </span>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="px-5 py-3.5 bg-gray-50 dark:bg-gray-900/60 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-2">
                    <button type="button" wire:click="fecharModalReiniciar" class="btn btn--secondary btn--medium">
                        Cancelar
                    </button>
                    <button type="button"
                            wire:click="confirmarReinicioEsteira"
                            wire:loading.attr="disabled"
                            wire:target="confirmarReinicioEsteira"
                            class="btn btn--primary btn--medium !bg-amber-600 hover:!bg-amber-700 border-none inline-flex items-center gap-1.5 disabled:opacity-60">
                        <i class="ph-bold ph-arrow-counter-clockwise" wire:loading.remove wire:target="confirmarReinicioEsteira"></i>
                        <i class="ph-bold ph-spinner animate-spin" wire:loading wire:target="confirmarReinicioEsteira"></i>
                        <span wire:loading.remove wire:target="confirmarReinicioEsteira">Confirmar e Reiniciar</span>
                        <span wire:loading wire:target="confirmarReinicioEsteira">Reiniciando...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>