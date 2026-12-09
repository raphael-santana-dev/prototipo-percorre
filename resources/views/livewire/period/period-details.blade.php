@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'ciclo_visualizar' => $pode('inscricao.ciclo.visualizar'),
        'ciclo_regras'     => $pode('inscricao.ciclo.regras'),
        'ciclo_construir'  => $pode('inscricao.ciclo.construir'),
        'ciclo_editar'     => $pode('inscricao.ciclo.editar'),
        'ciclo_status'     => $pode('inscricao.ciclo.status'),
        'insc_criar'       => $pode('inscricao.inscritos.criar'),
        'insc_listar'      => $pode('inscricao.inscritos.listar'),
        'insc_selecionar'  => $pode('inscricao.inscritos.selecionar'),
        'insc_status'      => $pode('inscricao.inscritos.status'),
        'insc_criar_acesso'=> $pode('inscricao.inscritos.criar_acesso'),
        'insc_retomar'     => $pode('inscricao.inscritos.retomar'),
        'insc_visualizar'  => $pode('inscricao.inscritos.visualizar'),
        'insc_detalhar'    => $pode('inscricao.inscritos.detalhar'),
    ];

    $urlPublicaCiclo = (($ciclo->tipo_ciclo ?? 'regular') === 'customizado' && !empty($ciclo->slug_projeto))
        ? url('/inscricao/' . $ciclo->slug_projeto)
        : url('/inscricao');
@endphp

<div class="w-full relative"
     x-data="{
        abaAtiva: $wire.entangle('abaAtiva').live,
        selecionadas: $wire.entangle('selecionadas')
     }"
     @copiar-para-clipboard.window="if ($event.detail?.text) navigator.clipboard.writeText($event.detail.text)">

    <x-page-header
        :title="$ciclo->nome"
        icon="ph ph-calendar-check"
        :breadcrumbs="$breadcrumbs">

        <x-slot name="actions">
            <span class="px-2.5 py-1 rounded-lg border text-[10px] uppercase font-bold tracking-wider {{ $ciclo->status ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-400 dark:border-emerald-800' : 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-700 dark:text-gray-400 dark:border-gray-600' }}">
                {{ $ciclo->status ? 'Ativo' : 'Encerrado' }}
            </span>

            @if($perms['ciclo_visualizar'] || $perms['insc_criar'])
                <a href="{{ $urlPublicaCiclo . '?modo=teste&ciclo_id=' . $ciclo->id }}" target="_blank" class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg shadow-sm transition" title="Testar inscrição sem salvar dados no banco">
                    <i class="ph-fill ph-flask text-sm text-amber-600"></i> Testar (Sandbox)
                </a>
            @endif

            @if($perms['insc_listar'])
                <a href="{{ route('ciclos.crm', $ciclo->id) }}" class="flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold text-white bg-purpura-600 rounded-lg shadow-sm hover:bg-purpura-700 transition">
                    <i class="ph-fill ph-kanban text-sm"></i> Fluxo
                </a>
            @endif

            @if($perms['ciclo_regras'])
                <a href="{{ route('ciclos.regras', $ciclo->id) }}" class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-yellow-700 bg-yellow-50 dark:bg-yellow-900/30 dark:text-yellow-400 border border-yellow-200 dark:border-yellow-700 rounded-lg shadow-sm hover:bg-yellow-100 transition">
                    <i class="ph-bold ph-star text-sm"></i> Regras
                </a>
            @endif

            @if($perms['ciclo_construir'])
                <a href="{{ route('construtor.campos', ['tipo' => 'ciclo', 'id' => $ciclo->id]) }}" class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-indigo-700 bg-indigo-50 dark:bg-indigo-900/30 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-700 rounded-lg shadow-sm hover:bg-indigo-100 transition">
                    <i class="ph-bold ph-list-dashes text-sm"></i> Campos
                </a>
            @endif

            @if($perms['ciclo_editar'])
                <a href="{{ route('ciclos.edit', $ciclo->id) }}" class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-gray-700 bg-white dark:bg-gray-700 dark:text-gray-200 border border-gray-200 dark:border-gray-600 rounded-lg shadow-sm hover:bg-gray-50 transition">
                    <i class="ph-bold ph-pencil-simple text-sm"></i> Editar Ciclo
                </a>
            @endif

            @if($perms['ciclo_status'])
                <div class="flex items-center gap-2 pl-2 border-l border-gray-200 dark:border-gray-700">
                    <x-toggle :status="$ciclo->status" action="toggleStatus({{ $ciclo->id }})" />
                </div>
            @endif
        </x-slot>

        <x-slot name="filters">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-gray-500 dark:text-gray-400">
                <span class="flex items-center gap-1.5">
                    <i class="ph-bold ph-calendar-blank text-sm text-purpura-500"></i>
                    <span>{{ $ciclo->ano }} / {{ $ciclo->semestre }}º Semestre</span>
                </span>
                <span class="hidden sm:inline text-gray-300 dark:text-gray-600">•</span>
                <span class="flex items-center gap-1.5">
                    <i class="ph-bold ph-clock-countdown text-sm text-emerald-500"></i>
                    <span>Período:</span>
                    <b class="text-gray-700 dark:text-gray-300">{{ \Carbon\Carbon::parse($ciclo->data_inicio)->format('d/m/Y') }}</b>
                    <span class="text-gray-400">até</span>
                    <b class="text-gray-700 dark:text-gray-300">{{ \Carbon\Carbon::parse($ciclo->data_fim)->format('d/m/Y') }}</b>
                </span>
                <span class="hidden sm:inline text-gray-300 dark:text-gray-600">•</span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-purpura-50 dark:bg-purpura-900/30 border border-purpura-200 dark:border-purpura-800 text-purpura-700 dark:text-purpura-300 font-bold">
                    <i class="ph-fill ph-flag-banner text-sm"></i>
                    <span>Fase Liberada: {{ $ciclo->fase_atual_nome }}</span>
                </span>
                @if(($ciclo->tipo_ciclo ?? 'regular') === 'customizado' && $ciclo->slug_projeto)
                    <span class="hidden sm:inline text-gray-300 dark:text-gray-600">•</span>
                    <a href="{{ url('/inscricao/' . $ciclo->slug_projeto) }}" target="_blank" class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 font-mono text-[11px] font-bold hover:underline">
                        /inscricao/{{ $ciclo->slug_projeto }} <i class="ph-bold ph-arrow-up-right"></i>
                    </a>
                @endif
            </div>
        </x-slot>
    </x-page-header>

    {{-- ESTILO PARA UNIFICAR A TABELA INTERNAMENTE --}}
    <style>
        .unified-container .bg-white.border.border-gray-100.shadow-sm.rounded-xl {
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
        }
        .dark .unified-container .dark\:bg-gray-800.dark\:border-gray-700 {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
        }
        .unified-container .custom-scrollbar table thead tr th { border-top: 1px solid #f3f4f6; }
        .dark .unified-container .custom-scrollbar table thead tr th { border-top-color: #374151; }
    </style>

    {{-- MENU DE ABAS --}}
    <div class="relative z-10 bg-white dark:bg-gray-800 rounded-t-xl px-4 pt-2 shadow-sm border border-b-0 border-gray-200 dark:border-gray-700 flex items-center justify-between gap-4">
        <nav class="flex flex-wrap gap-4 -mb-px">
            <button type="button"
                    @click="abaAtiva = 'visao-geral'"
                    :class="abaAtiva === 'visao-geral' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400'"
                    class="py-3 px-3 border-b-2 font-bold text-xs flex items-center gap-2 transition-all">
                <i class="ph-bold ph-chart-pie-slice text-base"></i>
                <span>Visão Geral & Estrutura</span>
            </button>

            @if($perms['insc_listar'])
                <button type="button"
                        @click="abaAtiva = 'inscricoes'"
                        :class="abaAtiva === 'inscricoes' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400'"
                        class="py-3 px-3 border-b-2 font-bold text-xs flex items-center gap-2 transition-all">
                    <i class="ph-bold ph-users text-base"></i>
                    <span>Inscrições Registradas</span>
                    <span class="px-2 py-0.5 text-[10px] rounded-full font-bold bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                        {{ $totalInscritosCiclo ?? $registros->total() }}
                    </span>
                </button>
            @endif

            <button type="button"
                    @click="abaAtiva = 'regras'"
                    :class="abaAtiva === 'regras' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400'"
                    class="py-3 px-3 border-b-2 font-bold text-xs flex items-center gap-2 transition-all">
                <i class="ph-bold ph-list-numbers text-base"></i>
                <span>Regras de Seleção</span>
            </button>

            <button type="button"
                    @click="abaAtiva = 'campos'"
                    :class="abaAtiva === 'campos' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400'"
                    class="py-3 px-3 border-b-2 font-bold text-xs flex items-center gap-2 transition-all">
                <i class="ph-bold ph-list-dashes text-base"></i>
                <span>Campos Dinâmicos</span>
                <span class="px-2 py-0.5 text-[10px] rounded-full font-bold bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                    {{ $totalCamposDinamicos ?? collect($camposDinamicos ?? [])->count() }}
                </span>
            </button>
        </nav>

        <span wire:loading wire:target="abaAtiva" class="text-[11px] font-semibold text-purpura-600 dark:text-purpura-400 inline-flex items-center gap-1.5 shrink-0 pb-2">
            <i class="ph-bold ph-spinner animate-spin"></i> Carregando...
        </span>
    </div>

    {{-- CONTEÚDO DA ABA ATIVA (RENDERIZAÇÃO SOB DEMANDA) --}}
    <div wire:loading.class="opacity-60 pointer-events-none transition-opacity" wire:target="abaAtiva">

        {{-- ABA: VISÃO GERAL --}}
        @if($abaAtiva === 'visao-geral')
            <div class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col" wire:key="aba-visao-geral">

                @if(!empty($metricas))
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/20">
                        <x-summary-cards :metricas="$metricas" />
                    </div>
                @endif

                @if(!empty($metricasPorIntervalo))
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                        <h3 class="font-extrabold text-gray-900 dark:text-white mb-4 text-xs uppercase tracking-wider flex items-center gap-2">
                            <i class="ph-bold ph-calendar-dots text-purpura-600"></i> Inscritos por Intervalo de Datas
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            @foreach($metricasPorIntervalo as $idxMetrica => $itemMetrica)
                                <div wire:key="intervalo-metrica-{{ $idxMetrica }}" class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 flex flex-col justify-between gap-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <span class="text-xs font-bold text-gray-900 dark:text-white">{{ $itemMetrica['nome'] }}</span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purpura-50 text-purpura-700 border border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800 shrink-0">
                                            {{ $itemMetrica['percentual'] }}%
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 dark:text-gray-400 font-mono">
                                        {{ $itemMetrica['data_inicio'] }} → {{ $itemMetrica['data_fim'] }}
                                    </div>
                                    <div class="pt-1 flex items-baseline gap-1.5">
                                        <span class="text-2xl font-black text-gray-900 dark:text-white">{{ number_format($itemMetrica['total'], 0, ',', '.') }}</span>
                                        <span class="text-xs text-gray-500">{{ $itemMetrica['total'] === 1 ? 'inscrito' : 'inscritos' }}</span>
                                    </div>
                                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-purpura-600 h-1.5 rounded-full transition-all" style="width: {{ min($itemMetrica['percentual'], 100) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="p-6 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-extrabold text-gray-900 dark:text-white mb-4 text-xs uppercase tracking-wider flex items-center gap-2">
                        <i class="ph-bold ph-tree-structure text-purpura-600"></i> Estrutura Acadêmica Vinculada
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4">
                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <i class="ph-bold ph-graduation-cap text-orange-500 text-sm"></i>
                                <span class="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                    Cursos Ofertados
                                </span>
                                <span class="text-[10px] font-black text-gray-400">{{ $ciclo->cursos->count() }}</span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($ciclo->cursos as $curso)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700 rounded text-[11px] font-semibold text-gray-700 dark:text-gray-300">
                                        {{ $curso->nome }}
                                    </span>
                                @empty
                                    <span class="text-xs text-gray-400 italic">Nenhum curso ofertado.</span>
                                @endforelse
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <i class="ph-bold ph-map-pin text-purpura-500 text-sm"></i>
                                <span class="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                    Unidades Vinculadas
                                </span>
                                <span class="text-[10px] font-black text-gray-400">{{ $ciclo->unidades->count() }}</span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($ciclo->unidades as $unidade)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700 rounded text-[11px] font-semibold text-gray-700 dark:text-gray-300">
                                        {{ $unidade->nome }}
                                    </span>
                                @empty
                                    <span class="text-xs text-gray-400 italic">Nenhuma unidade vinculada.</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col">
                    <div class="p-4 flex justify-between items-center border-b border-gray-100 dark:border-gray-700">
                        <h3 class="font-extrabold text-gray-900 dark:text-white text-xs uppercase tracking-wider flex items-center gap-2">
                            <i class="ph-bold ph-chart-bar text-purpura-600"></i> Distribuição e Ocupação de Vagas
                        </h3>
                    </div>

                    <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/20">
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <select wire:model.live="filtroUnidadeVagas" class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                <option value="">Todas as Unidades</option>
                                @foreach($ciclo->unidades as $u) <option value="{{ $u->id }}">{{ $u->nome }}</option> @endforeach
                            </select>
                            <select wire:model.live="filtroCursoVagas" class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                <option value="">Todos os Cursos</option>
                                @foreach($ciclo->cursos as $c) <option value="{{ $c->id }}">{{ $c->nome }}</option> @endforeach
                            </select>
                            <select wire:model.live="filtroTurnoVagas" class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                <option value="">Todos os Turnos</option>
                                @foreach($ciclo->turnos as $t) <option value="{{ $t->id }}">{{ $t->nome }}</option> @endforeach
                            </select>
                            <button type="button" wire:click="limparFiltrosVagas" class="w-full flex items-center justify-center gap-1.5 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-bold rounded-lg shadow-sm transition dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600 text-xs py-2">
                                <i class="ph-bold ph-funnel-x"></i> Limpar Filtros
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead class="bg-gray-50 dark:bg-gray-900/80 border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="p-4 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Unidade</th>
                                    <th class="p-4 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Curso</th>
                                    <th class="p-4 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center">Turno</th>
                                    <th class="p-4 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center">Capacidade</th>
                                    <th class="p-4 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Ocupação</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @forelse($ofertasVagas as $oferta)
                                    @php
                                        $total = $oferta->vagas ?? 0;
                                        $preenchidas = $oferta->preenchidas ?? 0;
                                        $percentual = $total > 0 ? round(($preenchidas / $total) * 100, 1) : 0;
                                        $corBarra = $percentual >= 100 ? 'bg-red-500' : ($percentual >= 80 ? 'bg-orange-500' : 'bg-emerald-500');
                                    @endphp
                                    <tr wire:key="pd-oferta-{{ $oferta->id }}" class="hover:bg-gray-50 dark:bg-gray-800 transition-colors">
                                        <td class="p-4 text-sm font-bold text-gray-700 dark:text-gray-300">
                                            {{ $oferta->unidade->nome ?? '-' }}
                                        </td>
                                        <td class="p-4 text-sm font-bold text-gray-900 dark:text-white">
                                            {{ $oferta->curso->nome ?? '-' }}
                                        </td>
                                        <td class="p-4 text-center">
                                            <span class="px-2 py-1 text-[10px] font-bold bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300 rounded border border-gray-200 dark:border-gray-600">
                                                {{ $oferta->turno->nome ?? '-' }}
                                            </span>
                                        </td>
                                        <td class="p-4 text-center">
                                            <span class="text-sm font-black text-gray-800 dark:text-gray-200">{{ $total }}</span>
                                        </td>
                                        <td class="p-4 w-64">
                                            <div class="flex flex-col w-full min-w-[150px]">
                                                <div class="flex justify-between w-full text-[10px] font-bold mb-1">
                                                    <span class="text-gray-500 dark:text-gray-400">{{ $preenchidas }} preenchidas</span>
                                                    <span class="{{ $percentual >= 100 ? 'text-red-600' : 'text-gray-700 dark:text-gray-300' }}">{{ $percentual }}%</span>
                                                </div>
                                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden flex">
                                                    <div class="{{ $corBarra }} h-1.5 rounded-full transition-all duration-500" style="width: {{ min($percentual, 100) }}%"></div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="p-8 text-center text-gray-500 dark:text-gray-400 text-sm">
                                            <i class="ph-fill ph-warning-circle text-2xl text-gray-300 mb-2"></i><br>
                                            Nenhuma oferta de vaga foi configurada para os filtros selecionados.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        {{-- ABA: INSCRIÇÕES --}}
        @elseif($abaAtiva === 'inscricoes' && $perms['insc_listar'])
            <div class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col unified-container overflow-hidden" wire:key="aba-inscricoes">

                <div class="p-5 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-gray-100 dark:border-gray-700">
                    <div>
                        <h3 class="font-extrabold text-gray-900 dark:text-white text-xs uppercase tracking-wider flex items-center gap-2">
                            <i class="ph-bold ph-users text-purpura-600"></i> Operações de Inscrição
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">Gerencie, pontue e classifique as inscrições deste ciclo.</p>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        @if($perms['ciclo_regras'])
                            <button type="button"
                                    wire:click="recalcularPontuacoes"
                                    wire:confirm="Processar pontuação dos alunos deste Ciclo?"
                                    class="flex items-center px-3 py-1.5 gap-1.5 bg-yellow-50 border border-yellow-200 text-yellow-700 hover:bg-yellow-100 font-bold rounded-lg text-xs shadow-sm transition dark:bg-yellow-900/30 dark:border-yellow-700 dark:text-yellow-400 dark:hover:bg-yellow-800">
                                <i class="ph-bold ph-calculator text-sm"></i> Recalcular Pontuação
                            </button>
                            <button type="button"
                                    wire:click="gerarRanking"
                                    wire:confirm="Gerar ranking para os alunos deste Ciclo?"
                                    class="flex items-center px-3 py-1.5 gap-1.5 bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 font-bold rounded-lg text-xs shadow-sm transition dark:bg-indigo-900/30 dark:border-indigo-700 dark:text-indigo-400 dark:hover:bg-indigo-800">
                                <i class="ph-bold ph-medal text-sm"></i> Gerar Ranking
                            </button>
                        @endif
                    </div>
                </div>

                @if($perms['insc_selecionar'])
                    <div class="bg-gray-50/50 dark:bg-gray-900/30 p-4 border-b border-gray-100 dark:border-gray-700 flex flex-col lg:flex-row justify-between items-center gap-4">
                        <div class="flex items-center gap-2 w-full lg:w-auto">
                            <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Selecionar rápido:</span>
                            <button type="button" wire:click="selecionarQuantidade(10)" class="text-[11px] px-3 py-1.5 bg-white border border-gray-200 rounded-lg shadow-sm font-bold text-gray-700 hover:bg-gray-100 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700 transition">10</button>
                            <button type="button" wire:click="selecionarQuantidade(50)" class="text-[11px] px-3 py-1.5 bg-white border border-gray-200 rounded-lg shadow-sm font-bold text-gray-700 hover:bg-gray-100 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700 transition">50</button>
                        </div>

                        <div x-show="selecionadas.length > 0" x-cloak class="bg-indigo-50 border border-indigo-200 py-2 px-3 rounded-lg flex flex-col sm:flex-row items-center gap-3 shadow-sm dark:bg-indigo-900/30 dark:border-indigo-800 w-full lg:w-auto">
                            <div class="flex items-center shrink-0">
                                <span class="font-bold text-indigo-900 text-xs dark:text-indigo-300"><span x-text="selecionadas.length"></span> selecionadas</span>
                                <button type="button" @click="selecionadas = []" class="ml-3 text-[10px] uppercase font-bold tracking-wider text-indigo-600 hover:underline dark:text-indigo-400">Limpar</button>
                            </div>
                            <div class="hidden sm:block w-px h-5 bg-indigo-200 dark:bg-indigo-800"></div>
                            <div class="flex items-center gap-1.5 flex-wrap justify-center">
                                @if($perms['insc_status'])
                                    <span class="text-[10px] font-bold text-indigo-800 uppercase mr-1 dark:text-indigo-400 hidden xl:block">Mover para:</span>
                                    @foreach($statusInscricoesDb as $status)
                                        <button type="button" wire:click="alterarStatusLoteRapido({{ $status->id }})" class="px-2 py-1 bg-white border border-indigo-200 text-indigo-700 hover:bg-indigo-600 hover:text-white rounded text-[10px] font-bold shadow-sm transition dark:bg-gray-800 dark:border-indigo-700 dark:text-indigo-300">
                                            {{ $status->nome }}
                                        </button>
                                    @endforeach
                                    <button type="button" wire:click="abrirModalLote" class="bg-purpura-600 hover:bg-purpura-700 text-white px-2 py-1 rounded text-[10px] font-bold shadow-sm transition ml-1">
                                        Outros
                                    </button>
                                @endif

                                @if($perms['insc_criar_acesso'])
                                    <button type="button"
                                            wire:click="criarAcessosEmLote"
                                            wire:confirm="Criar/ativar o acesso ao Portal do Estudante para as inscrições selecionadas?"
                                            class="bg-gray-900 hover:bg-black text-white px-2.5 py-1 rounded text-[10px] font-bold transition ml-1 inline-flex items-center gap-1">
                                        <i class="ph-bold ph-user-plus"></i> Criar Acessos
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                <div class="p-4 bg-gray-50/40 dark:bg-gray-900/20">
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                        <input type="text" wire:model.live.debounce.500ms="filtroNome" placeholder="Buscar por Nome ou CPF..." class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <select wire:model.live="filtroStatus" class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <option value="">Todos os Status</option>
                            @foreach($statusInscricoesDb as $status) <option value="{{ $status->id }}">{{ $status->nome }}</option> @endforeach
                        </select>
                        <select wire:model.live="filtroUnidade" class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <option value="">Todas as Unidades</option>
                            @foreach($unidadesDb as $u) <option value="{{ $u->id }}">{{ $u->nome }}</option> @endforeach
                        </select>
                        <select wire:model.live="filtroCurso" class="rounded-lg border-gray-300 shadow-sm text-xs focus:ring-purpura-500 focus:border-purpura-500 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <option value="">Todos os Cursos</option>
                            @foreach($ciclo->cursos as $c) <option value="{{ $c->id }}">{{ $c->nome }}</option> @endforeach
                        </select>
                        <button type="button" wire:click="limparFiltros" class="w-full flex items-center justify-center gap-1.5 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-bold rounded-lg shadow-sm transition dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-600 text-xs py-2">
                            <i class="ph-bold ph-funnel-x"></i> Limpar Filtros
                        </button>
                    </div>
                </div>

                <div class="relative z-0">
                    <x-table
                        wire:key="tabela-inscricoes-ciclo"
                        :headers="$this->headers"
                        :registros="$registros"
                        :ordenacaoCampo="$ordenacaoCampo"
                        :ordenacaoDirecao="$ordenacaoDirecao"
                        :permiteGrid="$permiteGrid"
                        :modoExibicao="$modoExibicao">

                        @if($modoExibicao !== 'grid')
                            @forelse($registros as $inscricao)
                                @php $corHex = $inscricao->statusInscricao->cor ?? '#6B7280'; @endphp
                                <tr wire:key="pd-insc-row-{{ $inscricao->id }}" class="bg-white hover:bg-gray-50 dark:bg-gray-800 dark:hover:bg-gray-700 transition-colors">
                                    <td class="px-4 py-2 text-center">
                                        @if($perms['insc_selecionar'])
                                            <input type="checkbox" x-model="selecionadas" value="{{ $inscricao->id }}" class="w-4 h-4 text-purpura-600 rounded border-gray-300 dark:bg-gray-700 dark:border-gray-600 cursor-pointer">
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 font-medium text-gray-500 text-xs">#{{ $inscricao->id }}</td>
                                    <td class="px-4 py-2">
                                        <div class="font-bold text-sm text-gray-900 dark:text-white flex items-center gap-1.5">
                                            <span>{{ $inscricao->nome }}</span>
                                            @if($inscricao->legado)
                                                <i class="ph-fill ph-lock-key text-amber-500 text-xs" title="Registro Legado (Somente Visualização)"></i>
                                            @endif
                                        </div>
                                        <div class="text-[11px] text-gray-400">{{ $inscricao->cpf }}</div>
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="font-semibold text-sm text-gray-700 dark:text-gray-300">{{ $inscricao->curso->nome ?? '-' }}</div>
                                        <div class="text-[11px] text-gray-400">{{ $inscricao->unidade->nome ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-2 text-xs text-gray-600 dark:text-gray-400">
                                        @if($inscricao->etapa_atual == 99)
                                            <span class="font-semibold text-emerald-600 dark:text-emerald-400">Finalizado</span>
                                        @elseif($inscricao->etapa_atual == 100)
                                            <span class="font-semibold text-orange-500">Em Espera</span>
                                        @else
                                            Passo {{ $inscricao->etapa_atual }}
                                        @endif
                                    </td>

                                    <td class="px-4 py-2 text-center align-top">
                                        <span class="px-2 py-0.5 text-xs font-bold {{ $inscricao->pontuacao_total > 0 ? 'text-green-700 bg-green-50 border border-green-200 dark:bg-green-900/30 dark:border-green-800 dark:text-green-400' : 'text-gray-400 bg-gray-50 dark:bg-gray-800 dark:border-gray-700' }} rounded-full inline-block">
                                            {{ $inscricao->pontuacao_total ?? 0 }} pts
                                        </span>
                                        @if($inscricao->posicao_ranking_geral)
                                            <div class="mt-1 flex items-center justify-center gap-1 text-[9px] font-bold">
                                                <span class="bg-gray-100 dark:bg-gray-700 dark:border-gray-600 px-1.5 py-0.5 rounded border"><span class="text-gray-400">G:</span> {{ $inscricao->posicao_ranking_geral }}º</span>
                                                @if($inscricao->posicao_ranking)<span class="bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-400 border-indigo-200 dark:border-indigo-800 px-1.5 py-0.5 rounded border"><span class="opacity-50">T:</span> {{ $inscricao->posicao_ranking }}º</span>@endif
                                            </div>
                                        @endif
                                    </td>

                                    <td class="px-4 py-2">
                                        <span class="px-2.5 py-0.5 text-[10px] uppercase font-bold rounded border whitespace-nowrap" style="background-color: {{ $corHex }}15; color: {{ $corHex }}; border-color: {{ $corHex }}40;">
                                            {{ $inscricao->statusInscricao->nome ?? 'Pendente' }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-2 text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            @if($perms['insc_retomar'])
                                                <button type="button"
                                                        wire:click="gerarLinkRetomada({{ $inscricao->id }})"
                                                        class="p-1.5 text-gray-400 transition-colors rounded hover:text-purpura-600 hover:bg-purpura-50 dark:hover:bg-gray-600"
                                                        title="Gerar e Copiar Link de Retomada">
                                                    <i class="text-base ph-bold ph-link"></i>
                                                </button>
                                            @endif
                                            @if($perms['insc_visualizar'])
                                                <button type="button"
                                                        @click="$dispatch('open-quick-view-drawer'); $wire.showQuickView({{ $inscricao->id }})"
                                                        class="p-1.5 text-gray-400 hover:text-purpura-600 rounded transition"
                                                        title="Visualização Rápida">
                                                    <i class="text-base ph ph-info"></i>
                                                </button>
                                            @endif
                                            @if($perms['insc_detalhar'])
                                                <a href="{{ route('inscricoes.show', $inscricao->id) }}" class="p-1.5 text-gray-400 hover:text-ponkan-500 rounded transition" title="Ver Detalhes">
                                                    <i class="text-base ph ph-eye"></i>
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-12 text-center text-gray-400 dark:text-gray-500">Nenhuma inscrição registrada neste ciclo.</td></tr>
                            @endforelse
                        @endif

                        <x-slot name="gridSlot">
                            @if($modoExibicao === 'grid')
                                @foreach($registros as $inscricao)
                                    @php $corHex = $inscricao->statusInscricao->cor ?? '#6B7280'; @endphp
                                    <div wire:key="pd-insc-card-{{ $inscricao->id }}" class="flex flex-col p-4 bg-white border border-gray-100 dark:bg-gray-800 dark:border-gray-700 shadow-sm rounded-xl hover:shadow-md transition">
                                        <div class="flex justify-between mb-3">
                                            <span class="px-2.5 py-1 text-[10px] uppercase font-bold rounded border flex items-center gap-1" style="background-color: {{ $corHex }}15; color: {{ $corHex }}; border-color: {{ $corHex }}40;">{{ $inscricao->statusInscricao->nome ?? 'Pendente' }}</span>
                                            @if($perms['insc_selecionar'])
                                                <input type="checkbox" x-model="selecionadas" value="{{ $inscricao->id }}" class="w-4 h-4 text-purpura-600 rounded border-gray-300 dark:bg-gray-700 dark:border-gray-600 cursor-pointer">
                                            @endif
                                        </div>
                                        <h4 class="text-sm font-bold text-gray-900 dark:text-white truncate">{{ $inscricao->nome }}</h4>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 truncate mb-3">{{ $inscricao->cpf }}</p>
                                        <div class="mt-auto border-t border-gray-50 dark:border-gray-700 pt-3 flex justify-between items-center">
                                            <span class="text-xs text-gray-500 dark:text-gray-400 truncate max-w-[120px]">{{ $inscricao->curso->nome ?? '-' }}</span>
                                            <span class="text-xs font-bold text-gray-600 dark:text-gray-300">{{ $inscricao->pontuacao_total ?? 0 }} pts</span>
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                        </x-slot>
                    </x-table>
                </div>
            </div>

        {{-- ABA: REGRAS --}}
        @elseif($abaAtiva === 'regras')
            <div class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col overflow-hidden" wire:key="aba-regras">
                <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                    <div>
                        <h3 class="font-extrabold text-gray-900 dark:text-white text-xs uppercase tracking-wider flex items-center gap-2">
                            <i class="ph-bold ph-list-numbers text-purpura-600"></i> Regras de Pontuação do Ciclo
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">
                            Regras configuradas para este processo seletivo. Visualização somente leitura.
                        </p>
                    </div>

                    @if($perms['ciclo_regras'])
                        <a href="{{ route('ciclos.regras', $ciclo->id) }}" class="px-3.5 py-2 bg-yellow-50 text-yellow-700 hover:bg-yellow-100 border border-yellow-200 dark:bg-yellow-900/40 dark:text-yellow-400 dark:border-yellow-700 text-xs font-bold rounded-lg transition flex items-center gap-1.5 shadow-sm">
                            <i class="ph-bold ph-pencil-simple text-sm"></i> Editar Regras
                        </a>
                    @endif
                </div>

                @if(count($regrasDecodificadas) > 0)
                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead class="bg-gray-50 dark:bg-gray-900/80 border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider w-12 text-center">#</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Campo Avaliado</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center w-24">Operador</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Valor Comparado</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center w-24">Pontos</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @foreach($regrasDecodificadas as $index => $regra)
                                    <tr wire:key="pd-regra-{{ $index }}" class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                                        <td class="p-3 text-center text-[11px] font-bold text-gray-400">{{ $index + 1 }}</td>
                                        <td class="p-3">
                                            <span class="text-sm font-bold text-gray-900 dark:text-white">{{ $regra['campo'] ?? 'Regra Global' }}</span>
                                        </td>
                                        <td class="p-3 text-center">
                                            <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 text-[11px] font-bold rounded border border-gray-200 dark:border-gray-600">
                                                {{ $regra['operador'] ?? '=' }}
                                            </span>
                                        </td>
                                        <td class="p-3">
                                            <span class="text-xs font-medium text-gray-600 dark:text-gray-400 truncate" title="{{ $regra['valor'] ?? '' }}">
                                                {{ $regra['valor'] ?? 'N/A' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-center">
                                            <span class="inline-flex items-center px-2 py-0.5 bg-green-50 dark:bg-green-950/40 text-green-700 dark:text-green-400 text-[11px] font-black rounded border border-green-200 dark:border-green-800">
                                                +{{ $regra['pontos'] ?? 0 }}{{ ($regra['tipo_regra'] ?? '') === 'multiplicador_percentual' ? '%' : '' }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="p-10 text-center">
                        <i class="ph ph-warning-circle text-3xl text-gray-300 mb-2"></i>
                        <p class="text-sm font-bold text-gray-600 dark:text-gray-400">Nenhuma regra de pontuação configurada.</p>
                        <p class="text-xs text-gray-500 mt-0.5">As inscrições deste ciclo não receberão pontuações automáticas.</p>
                    </div>
                @endif
            </div>

        {{-- ABA: CAMPOS DINÂMICOS --}}
        @elseif($abaAtiva === 'campos')
            <div class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col overflow-hidden" wire:key="aba-campos">
                <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                    <div>
                        <h3 class="font-extrabold text-gray-900 dark:text-white text-xs uppercase tracking-wider flex items-center gap-2">
                            <i class="ph-bold ph-list-dashes text-purpura-600"></i> Estrutura do Formulário de Inscrição
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">
                            Estes são os campos e perguntas customizadas que os candidatos preencherão durante a inscrição deste ciclo.
                        </p>
                    </div>

                    @if($perms['ciclo_construir'])
                        <a href="{{ route('construtor.campos', ['tipo' => 'ciclo', 'id' => $ciclo->id]) }}" class="px-3.5 py-2 bg-purpura-50 text-purpura-700 hover:bg-purpura-100 border border-purpura-200 dark:bg-purpura-900/40 dark:text-purpura-300 dark:border-purpura-700 text-xs font-bold rounded-lg transition flex items-center gap-1.5 shadow-sm">
                            <i class="ph-bold ph-pencil-simple text-sm"></i> Editar Campos
                        </a>
                    @endif
                </div>

                @if(isset($camposDinamicos) && $camposDinamicos->count() > 0)
                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead class="bg-gray-50 dark:bg-gray-900/80 border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider w-16 text-center">Página</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider w-16 text-center">Ordem</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Pergunta / Rótulo</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider">Tipo (Componente)</th>
                                    <th class="p-3 font-bold text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center">Obrigatório</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @foreach($camposDinamicos as $campo)
                                    <tr wire:key="pd-campo-{{ $campo->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                                        <td class="p-3 text-center text-[11px] font-bold text-gray-600 dark:text-gray-400">
                                            Pág. {{ $campo->etapa }}
                                        </td>
                                        <td class="p-3 text-center text-[11px] font-bold text-gray-600 dark:text-gray-400">
                                            #{{ $campo->ordem }}
                                        </td>
                                        <td class="p-3">
                                            <span class="text-sm font-bold text-gray-900 dark:text-white block">{{ strip_tags($campo->label) }}</span>
                                            <span class="text-[10px] text-gray-400 font-mono">{{ $campo->name }}</span>
                                        </td>
                                        <td class="p-3">
                                            <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 text-[11px] font-bold rounded border border-gray-200 dark:border-gray-600">
                                                {{ strtoupper($campo->tipo) }} {{ $campo->subtipo ? '(' . $campo->subtipo . ')' : '' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-center">
                                            @if($campo->obrigatorio)
                                                <i class="ph-fill ph-check-circle text-green-500 text-lg" title="Campo Obrigatório"></i>
                                            @else
                                                <i class="ph-fill ph-minus-circle text-gray-300 dark:text-gray-600 text-lg" title="Campo Opcional"></i>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="p-10 text-center">
                        <i class="ph ph-list-dashes text-3xl text-gray-300 mb-2"></i>
                        <p class="text-sm font-bold text-gray-600 dark:text-gray-400">Nenhum campo customizado foi configurado.</p>
                        <p class="text-xs text-gray-500 mt-0.5">Utilize o construtor de formulários para adicionar perguntas a este ciclo.</p>
                    </div>
                @endif
            </div>
        @endif

    </div>

    {{-- MODAL DE ALTERAÇÃO DE STATUS EM LOTE --}}
    @if($modalLoteAberto)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[999] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 font-sans"
                 @keydown.escape.window="$wire.set('modalLoteAberto', false)"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-md p-6 border border-gray-200 dark:border-gray-700">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white mb-4">Alterar Status em Lote ({{ count($selecionadas) }})</h3>
                    <select wire:model="novoStatusId" class="w-full border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg p-2 text-xs font-bold mb-6">
                        <option value="">-- Selecione o novo status --</option>
                        @foreach($statusInscricoesDb as $status) <option value="{{ $status->id }}">{{ $status->nome }}</option> @endforeach
                    </select>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('modalLoteAberto', false)" class="px-4 py-2 border rounded-lg text-xs font-bold text-gray-600 hover:bg-gray-50">Cancelar</button>
                        <button type="button" wire:click="salvarStatusEmLote" class="px-4 py-2 bg-purpura-600 text-white rounded-lg text-xs font-bold hover:bg-purpura-700 shadow-sm">Confirmar</button>
                    </div>
                </div>
            </div>
        </template>
    @endif

</div>