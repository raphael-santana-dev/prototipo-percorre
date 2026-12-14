<div class="w-full pb-10 relative font-sans"
     x-data="{
        secaoAtiva: 'todos',
        init() {
            this.$watch('secaoAtiva', () => {
                this.$nextTick(() => window.dispatchEvent(new Event('resize')));
            });
        }
     }"
     wire:init="carregarDados(true)"
     wire:poll.300s.visible="carregarDados">

    {{-- CABEÇALHO + CONTROLES + FILTROS --}}
    <div class="mb-6 bg-white dark:bg-gray-800 p-4 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 space-y-3.5">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div class="min-w-0">
                <h2 class="text-xl font-black text-gray-900 dark:text-white flex items-center gap-2">
                    <i class="ph-fill ph-chart-pie-slice text-purpura-500"></i>
                    <span>Dashboard de Relatórios</span>
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Indicadores gerenciais, ocupação de vagas e perfil de inscritos com filtros combinados
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
                <select wire:model.live="filtroCiclo"
                        class="w-full sm:w-60 h-9 px-3 text-xs font-semibold border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white rounded-lg shadow-2xs focus:ring-purpura-500 focus:border-purpura-500">
                    @foreach($ciclosDb as $ciclo)
                        <option value="{{ $ciclo->id }}">{{ $ciclo->nome }}</option>
                    @endforeach
                </select>

                @if(!empty($filtrosAvancados))
                    <button type="button"
                            wire:click="limparTodosFiltros"
                            class="h-9 px-3 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 font-bold text-xs rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition inline-flex items-center gap-1.5">
                        <i class="ph-bold ph-funnel-x"></i> Limpar Filtros
                    </button>
                @endif

                {{-- MENU DE EXPORTAÇÃO (PDF / EXCEL / CSV) --}}
                <div x-data="{ openExport: false }" @keydown.escape.window="openExport = false" class="relative inline-block text-left">
                    <button type="button"
                            @click="openExport = !openExport"
                            @click.away="openExport = false"
                            wire:loading.attr="disabled"
                            wire:target="exportarPdf, exportarExcel, exportarCsv"
                            class="h-9 px-3.5 bg-white dark:bg-gray-900 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 font-bold text-xs rounded-lg hover:bg-gray-50 dark:hover:bg-gray-800 transition inline-flex items-center gap-2 disabled:opacity-60">
                        <i class="ph-bold ph-export text-purpura-600 text-sm" wire:loading.remove wire:target="exportarPdf, exportarExcel, exportarCsv"></i>
                        <i class="ph-bold ph-spinner animate-spin text-purpura-600 text-sm" wire:loading wire:target="exportarPdf, exportarExcel, exportarCsv"></i>
                        <span wire:loading.remove wire:target="exportarPdf, exportarExcel, exportarCsv">Exportar</span>
                        <span wire:loading wire:target="exportarPdf, exportarExcel, exportarCsv">Gerando...</span>
                        <i class="ph-bold ph-caret-down text-[11px] text-gray-400"></i>
                    </button>

                    <div x-show="openExport"
                         x-cloak
                         x-transition
                         class="absolute right-0 w-64 mt-2 origin-top-right bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700 rounded-xl shadow-xl z-50 overflow-hidden">
                        <div class="py-1">
                            <button type="button"
                                    wire:click="exportarPdf"
                                    @click="openExport = false"
                                    class="flex items-start w-full px-4 py-2.5 text-left gap-2.5 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <i class="ph-fill ph-file-pdf text-lg text-red-500 mt-0.5 shrink-0"></i>
                                <div>
                                    <span class="block text-xs font-bold text-gray-800 dark:text-gray-100">Relatório Gerencial (PDF)</span>
                                    <span class="block text-[10px] text-gray-500 dark:text-gray-400">KPIs, intervalos e tabelas filtradas</span>
                                </div>
                            </button>

                            <button type="button"
                                    wire:click="exportarExcel"
                                    @click="openExport = false"
                                    class="flex items-start w-full px-4 py-2.5 text-left gap-2.5 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <i class="ph-fill ph-file-xls text-lg text-emerald-600 mt-0.5 shrink-0"></i>
                                <div>
                                    <span class="block text-xs font-bold text-gray-800 dark:text-gray-100">Planilha Completa (Excel)</span>
                                    <span class="block text-[10px] text-gray-500 dark:text-gray-400">Aba de indicadores + base filtrada</span>
                                </div>
                            </button>

                            <button type="button"
                                    wire:click="exportarCsv"
                                    @click="openExport = false"
                                    class="flex items-start w-full px-4 py-2.5 text-left gap-2.5 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <i class="ph-fill ph-file-csv text-lg text-purpura-600 mt-0.5 shrink-0"></i>
                                <div>
                                    <span class="block text-xs font-bold text-gray-800 dark:text-gray-100">Base Filtrada (CSV)</span>
                                    <span class="block text-[10px] text-gray-500 dark:text-gray-400">Apenas inscritos com campos dinâmicos</span>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="button"
                        wire:click="atualizarManualmente"
                        wire:loading.attr="disabled"
                        wire:target="atualizarManualmente"
                        class="h-9 px-3.5 bg-purpura-100 dark:bg-purpura-900/40 text-purpura-700 dark:text-purpura-300 font-bold text-xs rounded-lg hover:bg-purpura-200 dark:hover:bg-purpura-900/60 transition inline-flex items-center gap-1.5 disabled:opacity-60 disabled:cursor-wait">
                    <i class="ph-bold ph-arrows-clockwise text-sm" wire:loading.class="animate-spin" wire:target="atualizarManualmente"></i>
                    <span wire:loading.remove wire:target="atualizarManualmente">Atualizar</span>
                    <span wire:loading wire:target="atualizarManualmente">Atualizando...</span>
                </button>
            </div>
        </div>

        {{-- CHIPS DE FILTROS + NAVEGAÇÃO RÁPIDA DE SEÇÕES (0ms ALPINE) --}}
        <div class="pt-3 border-t border-gray-100 dark:border-gray-700 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <div class="flex-1 min-w-0">
                <x-dynamic-filter-chips
                    :chips="$this->obterChipsAtivos($this->esquemaFiltros)"
                    :showToggleDrawer="true" />
            </div>

            <div class="inline-flex items-center gap-1 bg-gray-100 dark:bg-gray-900 p-1 rounded-lg border border-gray-200 dark:border-gray-700 overflow-x-auto shrink-0">
                <button type="button" @click="secaoAtiva = 'todos'" :class="secaoAtiva === 'todos' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'" class="px-2.5 py-1 rounded-md text-[11px] font-bold transition whitespace-nowrap">Todos</button>
                <button type="button" @click="secaoAtiva = 'funil'" :class="secaoAtiva === 'funil' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'" class="px-2.5 py-1 rounded-md text-[11px] font-bold transition whitespace-nowrap">Evolução &amp; Funil</button>
                <button type="button" @click="secaoAtiva = 'oferta'" :class="secaoAtiva === 'oferta' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'" class="px-2.5 py-1 rounded-md text-[11px] font-bold transition whitespace-nowrap">Cursos &amp; Unidades</button>
                <button type="button" @click="secaoAtiva = 'perfil'" :class="secaoAtiva === 'perfil' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'" class="px-2.5 py-1 rounded-md text-[11px] font-bold transition whitespace-nowrap">Perfil &amp; Formulário</button>
            </div>
        </div>
    </div>

    @if($carregando)
        <div class="space-y-6 animate-pulse">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @for ($i = 0; $i < 8; $i++)
                    <div class="h-24 bg-gray-200 dark:bg-gray-700 rounded-xl"></div>
                @endfor
            </div>
            <div class="h-72 bg-gray-200 dark:bg-gray-700 rounded-xl w-full"></div>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="h-80 bg-gray-200 dark:bg-gray-700 rounded-xl"></div>
                <div class="h-80 bg-gray-200 dark:bg-gray-700 rounded-xl"></div>
            </div>
        </div>
    @else
        <div wire:loading.class="opacity-60 transition-opacity"
             wire:target="filtroCiclo, alternarIntervaloMetrica, limparTodosFiltros, atualizarManualmente">

            {{-- KPIs PRINCIPAIS (8 CARDS EM 2 LINHAS DE 4) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                {{-- 1. Inscritos (Filtrados) --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Inscritos (Filtrados)</span>
                        <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">
                            {{ number_format($resumoKpis['total_inscricoes'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 block truncate">
                            {{ number_format($resumoKpis['total_pendentes'] ?? 0, 0, ',', '.') }} em andamento na fase
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-purpura-50 dark:bg-purpura-900/30 text-purpura-600 dark:text-purpura-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-users text-lg"></i>
                    </span>
                </div>

                {{-- 2. Concluídos Fase X (última fase liberada do ciclo) --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400 truncate block"
                              title="{{ $resumoKpis['fase_atual_nome'] ?? '' }}">
                            {{ $resumoKpis['fase_atual_label'] ?? 'Concluídos Fase 1' }}
                        </span>
                        <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                            {{ number_format($resumoKpis['total_concluidos_fase'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-emerald-600/80 dark:text-emerald-400/80 font-semibold mt-1 block truncate"
                              title="{{ $resumoKpis['fase_atual_subtitulo'] ?? '' }}">
                            {{ $resumoKpis['taxa_conclusao'] ?? 0 }}% de conclusão{{ !empty($resumoKpis['fase_atual_subtitulo']) ? ' · ' . $resumoKpis['fase_atual_subtitulo'] : '' }}
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-check-circle text-lg"></i>
                    </span>
                </div>

                {{-- 3. Vagas Ofertadas --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Vagas Ofertadas</span>
                        <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">
                            {{ number_format($resumoKpis['total_vagas'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 block truncate">
                            {{ number_format($resumoKpis['vagas_preenchidas'] ?? 0, 0, ',', '.') }} ocupadas ({{ $resumoKpis['taxa_ocupacao'] ?? 0 }}%)
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-chair text-lg"></i>
                    </span>
                </div>

                {{-- 4. Candidatos / Vaga --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Candidatos / Vaga</span>
                        <div class="text-2xl font-black text-purpura-600 dark:text-purpura-400 mt-1">
                            {{ $resumoKpis['candidatos_por_vaga'] ?? 0 }}
                        </div>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 block truncate">
                            Relação demanda × oferta
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-scales text-lg"></i>
                    </span>
                </div>

                {{-- 5. Sem Unidade / Curso / Turno --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400 truncate block"
                              title="Inscritos com unidade, curso ou turno em branco">
                            Sem Unid. / Curso / Turno
                        </span>
                        <div class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">
                            {{ number_format($resumoKpis['total_sem_oferta'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-rose-600/80 dark:text-rose-400/80 font-semibold mt-1 block truncate">
                            {{ $resumoKpis['percentual_sem_oferta'] ?? 0 }}% com seleção incompleta
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-rose-50 dark:bg-rose-900/30 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-warning-circle text-lg"></i>
                    </span>
                </div>

                {{-- 6. Matriculados --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Matriculados</span>
                        <div class="text-2xl font-black text-teal-600 dark:text-teal-400 mt-1">
                            {{ number_format($resumoKpis['total_matriculados'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 block truncate">
                            {{ $resumoKpis['taxa_matricula'] ?? 0 }}% dos inscritos filtrados
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-teal-50 dark:bg-teal-900/30 text-teal-600 dark:text-teal-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-student text-lg"></i>
                    </span>
                </div>

                {{-- 7. Candidatos PcD --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Candidatos PcD</span>
                        <div class="text-2xl font-black text-sky-600 dark:text-sky-400 mt-1">
                            {{ number_format($resumoKpis['total_pcd'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 block truncate">
                            {{ $resumoKpis['percentual_pcd'] ?? 0 }}% do total filtrado
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-sky-50 dark:bg-sky-900/30 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-wheelchair text-lg"></i>
                    </span>
                </div>

                {{-- 8. Inscrições nos Últimos 7 Dias --}}
                <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Últimos 7 Dias</span>
                        <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1">
                            {{ number_format($resumoKpis['total_ultimos_7_dias'] ?? 0, 0, ',', '.') }}
                        </div>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 block truncate">
                            Média de {{ number_format($resumoKpis['media_diaria_7_dias'] ?? 0, 1, ',', '.') }}/dia
                        </span>
                    </div>
                    <span class="w-9 h-9 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                        <i class="ph-fill ph-trend-up text-lg"></i>
                    </span>
                </div>
            </div>

            {{-- CARDS CLICÁVEIS DE INTERVALOS DE DATAS --}}
            @if(!empty($metricasPorIntervalo))
                @php $intervaloAtivoId = (string) ($filtrosAvancados['intervalo_metrica'] ?? ''); @endphp
                <div class="mb-6 bg-white dark:bg-gray-800 p-4 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-bold text-gray-600 dark:text-gray-300 uppercase tracking-widest text-[11px] flex items-center gap-1.5">
                            <i class="ph-bold ph-calendar-dots text-purpura-500"></i> Inscritos por Intervalo de Datas
                        </h3>
                        <span class="text-[11px] text-gray-400">Clique em um card para filtrar os gráficos por período</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach($metricasPorIntervalo as $itemInt)
                            @php $isAtivoInt = $intervaloAtivoId === (string) $itemInt['id']; @endphp
                            <button type="button"
                                    wire:key="dash-int-{{ $itemInt['id'] }}"
                                    wire:click="alternarIntervaloMetrica('{{ $itemInt['id'] }}')"
                                    class="text-left p-3.5 rounded-xl border transition flex flex-col justify-between gap-1.5 min-w-0 {{ $isAtivoInt ? 'border-purpura-600 bg-purpura-50/50 dark:bg-purpura-950/30 ring-1 ring-purpura-600/30' : 'border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/40 hover:border-gray-300' }}">
                                <div class="flex items-start justify-between gap-2 w-full">
                                    <span class="text-xs font-bold text-gray-900 dark:text-white truncate">{{ $itemInt['nome'] }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purpura-50 text-purpura-700 border border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800 shrink-0">
                                        {{ $itemInt['percentual'] }}%
                                    </span>
                                </div>
                                <div class="text-[11px] text-gray-500 dark:text-gray-400 font-mono">
                                    {{ $itemInt['data_inicio'] }} → {{ $itemInt['data_fim'] }}
                                </div>
                                <div class="flex items-baseline justify-between gap-2 pt-0.5">
                                    <div>
                                        <span class="text-xl font-black text-gray-900 dark:text-white">{{ number_format($itemInt['total'], 0, ',', '.') }}</span>
                                        <span class="text-[11px] text-gray-500 ml-1">{{ $itemInt['total'] === 1 ? 'inscrito' : 'inscritos' }}</span>
                                    </div>
                                    @if($isAtivoInt)
                                        <span class="text-[10px] font-bold text-purpura-600 dark:text-purpura-400">Filtro ativo</span>
                                    @endif
                                </div>
                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                                    <div class="bg-purpura-600 h-1.5 rounded-full transition-all" style="width: {{ min($itemInt['percentual'], 100) }}%"></div>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- DRILL-DOWN INTERATIVO (APARECE AO CLICAR EM UMA BARRA DE STATUS) --}}
            @if(!empty($graficoDetalhado))
                <div class="mb-6 bg-white dark:bg-gray-800 p-5 rounded-xl shadow-sm border border-indigo-200 dark:border-indigo-800 border-t-4 border-t-indigo-500 transition-all min-w-0"
                     wire:key="painel-drilldown">
                    <div class="flex justify-between items-center gap-3 mb-3">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white flex items-center gap-2 min-w-0">
                            <i class="ph-fill ph-magnifying-glass-plus text-indigo-500 shrink-0"></i>
                            <span class="truncate">{{ $tituloDetalhado }}</span>
                        </h3>
                        <button type="button"
                                wire:click="fecharDrilldown"
                                class="text-gray-400 hover:text-red-500 bg-gray-100 dark:bg-gray-700 hover:bg-red-50 p-1.5 rounded-lg transition shrink-0"
                                title="Fechar detalhamento">
                            <i class="ph-bold ph-x text-base"></i>
                        </button>
                    </div>
                    <x-report-chart
                        chartId="grafico-drilldown"
                        :config="$graficoDetalhado"
                        class="!p-0 !border-0 !shadow-none !bg-transparent" />
                </div>
            @endif

            {{-- SEÇÃO 1: EVOLUÇÃO & FUNIL --}}
            <section x-show="secaoAtiva === 'todos' || secaoAtiva === 'funil'" class="mb-7 space-y-4">
                <h3 class="font-bold text-gray-500 dark:text-gray-400 uppercase tracking-widest text-[11px] flex items-center gap-1.5">
                    <i class="ph-bold ph-trend-up text-purpura-500"></i> Evolução, Funil e Ocupação
                </h3>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                    <div class="lg:col-span-12 min-w-0">
                        <x-report-chart chartId="grafico-inscricoes-dia" :config="$graficos['grafico-inscricoes-dia'] ?? []" />
                    </div>
                    <div class="lg:col-span-8 min-w-0">
                        <x-report-chart chartId="grafico-status" :config="$graficos['grafico-status'] ?? []" />
                    </div>
                    <div class="lg:col-span-4 min-w-0">
                        <x-report-chart chartId="grafico-vagas" :config="$graficos['grafico-vagas'] ?? []" />
                    </div>
                </div>
            </section>

            {{-- SEÇÃO 2: CURSOS & UNIDADES --}}
            <section x-show="secaoAtiva === 'todos' || secaoAtiva === 'oferta'" class="mb-7 space-y-4">
                <h3 class="font-bold text-gray-500 dark:text-gray-400 uppercase tracking-widest text-[11px] flex items-center gap-1.5">
                    <i class="ph-bold ph-map-pin text-purpura-500"></i> Distribuição por Curso e Unidade
                </h3>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                    <div class="lg:col-span-7 min-w-0">
                        <x-report-chart chartId="grafico-cursos" :config="$graficos['grafico-cursos'] ?? []" />
                    </div>
                    <div class="lg:col-span-5 min-w-0">
                        <x-report-chart chartId="grafico-unidades" :config="$graficos['grafico-unidades'] ?? []" />
                    </div>
                </div>
            </section>

            {{-- SEÇÃO 3: PERFIL, DEMOGRAFIA & FORM BUILDER --}}
            <section x-show="secaoAtiva === 'todos' || secaoAtiva === 'perfil'" class="space-y-4">
                <h3 class="font-bold text-gray-500 dark:text-gray-400 uppercase tracking-widest text-[11px] flex items-center gap-1.5">
                    <i class="ph-bold ph-users-three text-purpura-500"></i> Perfil, Demografia e Campos do Formulário
                </h3>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-stretch">
                    <div class="min-w-0">
                        <x-report-chart chartId="grafico-idades" :config="$graficos['grafico-idades'] ?? []" />
                    </div>
                    <div class="min-w-0">
                        <x-report-chart chartId="grafico-pcd" :config="$graficos['grafico-pcd'] ?? []" />
                    </div>

                    @foreach($graficosDinamicos as $grafico)
                        <div class="min-w-0" wire:key="dyn-chart-{{ $filtroCiclo }}-{{ $grafico['id'] }}">
                            <x-report-chart :chartId="$grafico['id']" :config="$grafico['config']" />
                        </div>
                    @endforeach
                </div>
            </section>

        </div>
    @endif

    {{-- DRAWER LATERAL DE FILTROS AVANÇADOS --}}
    <div>
        <x-dynamic-filter
            mode="drawer"
            :schema="$this->esquemaFiltros"
            :filtrosAtivos="$filtrosAvancados" />
    </div>
</div>