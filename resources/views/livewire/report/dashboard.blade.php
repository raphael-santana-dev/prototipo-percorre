<div class="w-full relative"
     wire:init="carregarDados"
     wire:poll.60s="carregarDados">

    {{-- CABEÇALHO + SELETOR DE CICLO + BARRA DE FILTROS AVANÇADOS --}}
    <div class="mb-6 bg-white dark:bg-gray-800 p-4 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 space-y-4">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <h2 class="text-2xl font-black text-gray-900 dark:text-white flex items-center gap-2">
                    <i class="ph-fill ph-chart-pie-slice text-purpura-500"></i>Gráficos
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Relatórios e métricas de inscrições com filtros avançados</p>
            </div>

            <div class="flex flex-wrap items-center gap-3 w-full md:w-auto">
                <select wire:model.live="filtroCiclo" class="w-full sm:w-64 px-4 py-2 text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white rounded-lg shadow-sm focus:ring-purpura-500">
                    @foreach($ciclosDb as $ciclo)
                        <option value="{{ $ciclo->id }}">{{ $ciclo->nome }}</option>
                    @endforeach
                </select>

                @if(!empty($filtrosAvancados))
                    <button type="button"
                            wire:click="limparTodosFiltros"
                            class="px-3.5 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 font-bold text-xs rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition">
                        Limpar Filtros
                    </button>
                @endif

                {{-- MENU DE EXPORTAÇÃO (PDF / EXCEL / CSV) --}}
                <div x-data="{ openExport: false }" class="relative inline-block text-left">
                    <button type="button"
                            @click="openExport = !openExport"
                            @click.away="openExport = false"
                            wire:loading.attr="disabled"
                            wire:target="exportarPdf, exportarExcel, exportarCsv"
                            class="px-4 py-2 bg-white dark:bg-gray-900 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 font-bold text-sm rounded-lg hover:bg-gray-50 dark:hover:bg-gray-800 transition flex items-center gap-2 disabled:opacity-60">
                        <i class="ph-bold ph-export text-purpura-600" wire:loading.remove wire:target="exportarPdf, exportarExcel, exportarCsv"></i>
                        <i class="ph-bold ph-spinner animate-spin text-purpura-600" wire:loading wire:target="exportarPdf, exportarExcel, exportarCsv"></i>
                        <span wire:loading.remove wire:target="exportarPdf, exportarExcel, exportarCsv">Exportar</span>
                        <span wire:loading wire:target="exportarPdf, exportarExcel, exportarCsv">Gerando...</span>
                        <i class="ph-bold ph-caret-down text-xs text-gray-400"></i>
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

                <button wire:click="atualizarManualmente"
                        wire:loading.attr="disabled"
                        class="px-4 py-2 bg-purpura-100 text-purpura-700 font-bold text-sm rounded-lg hover:bg-purpura-200 transition flex items-center gap-2 disabled:opacity-60 disabled:cursor-wait">
                    <i class="ph-bold ph-arrows-clockwise inline-block" wire:loading.class="animate-spin" wire:target="atualizarManualmente"></i>
                    <span wire:loading.remove wire:target="atualizarManualmente">Atualizar</span>
                    <span wire:loading wire:target="atualizarManualmente">Atualizando...</span>
                </button>
            </div>
        </div>

        {{-- CHIPS DE FILTROS ATIVOS + BOTÃO DO DRAWER DE FILTROS AVANÇADOS --}}
        <div class="pt-3 border-t border-gray-100 dark:border-gray-700">
            <x-dynamic-filter-chips
                :chips="$this->obterChipsAtivos($this->esquemaFiltros)"
                :showToggleDrawer="true" />
        </div>
    </div>

    @if($carregando)
        <div class="flex flex-col gap-6 animate-pulse">
            @for ($i = 0; $i < 4; $i++)
                <div class="h-80 bg-gray-200 dark:bg-gray-700 rounded-xl w-full"></div>
            @endfor
        </div>
    @else
        {{-- KPIs RESUMIDOS CONFORME OS FILTROS ATIVOS --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Inscritos (Filtrados)</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">
                    {{ number_format($resumoKpis['total_inscricoes'] ?? 0, 0, ',', '.') }}
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Concluídos</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ number_format($resumoKpis['total_finalizados'] ?? 0, 0, ',', '.') }}
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Vagas Ofertadas</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">
                    {{ number_format($resumoKpis['total_vagas'] ?? 0, 0, ',', '.') }}
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Candidatos / Vaga</span>
                <div class="text-2xl font-black text-purpura-600 dark:text-purpura-400 mt-1">
                    {{ $resumoKpis['candidatos_por_vaga'] ?? 0 }}
                </div>
            </div>
        </div>

        {{-- CARDS CLICÁVEIS DE INTERVALOS DE DATAS PARA MÉTRICAS DO CICLO --}}
        @if(!empty($metricasPorIntervalo))
            @php
                $intervaloAtivoId = (string) ($filtrosAvancados['intervalo_metrica'] ?? '');
            @endphp
            <div class="mb-8 bg-white dark:bg-gray-800 p-5 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold text-gray-600 dark:text-gray-300 uppercase tracking-widest text-xs flex items-center gap-2">
                        <i class="ph-bold ph-calendar-dots text-purpura-500"></i> Inscritos por Intervalo de Datas
                    </h3>
                    <span class="text-[11px] text-gray-400">Clique em um card para filtrar os gráficos por este período</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($metricasPorIntervalo as $itemInt)
                        @php $isAtivoInt = $intervaloAtivoId === (string) $itemInt['id']; @endphp
                        <button type="button"
                                wire:click="alternarIntervaloMetrica('{{ $itemInt['id'] }}')"
                                class="text-left p-4 rounded-xl border transition flex flex-col justify-between gap-2 {{ $isAtivoInt ? 'border-purpura-600 bg-purpura-50/50 dark:bg-purpura-950/30 ring-1 ring-purpura-600/30' : 'border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/40 hover:border-gray-300' }}">
                            <div class="flex items-start justify-between gap-2 w-full">
                                <span class="text-xs font-bold text-gray-900 dark:text-white">{{ $itemInt['nome'] }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purpura-50 text-purpura-700 border border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800 shrink-0">
                                    {{ $itemInt['percentual'] }}%
                                </span>
                            </div>
                            <div class="text-[11px] text-gray-500 dark:text-gray-400 font-mono">
                                {{ $itemInt['data_inicio'] }} → {{ $itemInt['data_fim'] }}
                            </div>
                            <div class="pt-1 flex items-baseline gap-1.5">
                                <span class="text-2xl font-black text-gray-900 dark:text-white">{{ number_format($itemInt['total'], 0, ',', '.') }}</span>
                                <span class="text-xs text-gray-500">{{ $itemInt['total'] === 1 ? 'inscrito' : 'inscritos' }}</span>
                            </div>
                            <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                                <div class="bg-purpura-600 h-1.5 rounded-full transition-all" style="width: {{ min($itemInt['percentual'], 100) }}%"></div>
                            </div>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        @php
            $chaveGraficos = $filtroCiclo . '-' . $filtrosHash . '-' . $versaoGraficos;
        @endphp

        @if(!empty($graficoDetalhado))
            <div class="mb-8 bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border border-indigo-200 border-t-4 border-t-indigo-500 transition-all">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-bold text-gray-800 dark:text-white">{{ $tituloDetalhado }}</h3>
                    <button wire:click="$set('graficoDetalhado', [])" class="text-gray-400 hover:text-red-500 bg-gray-100 hover:bg-red-50 p-1.5 rounded-lg transition"><i class="ph-bold ph-x text-xl"></i></button>
                </div>
                <livewire:chart-widget chartId="grafico-drilldown" :config="$graficoDetalhado" wire:key="widget-drilldown-{{ $chaveGraficos }}-{{ md5($tituloDetalhado) }}" />
            </div>
        @endif

        <h3 class="font-bold text-gray-600 dark:text-gray-400 mb-4 uppercase tracking-widest text-xs"><i class="ph-bold ph-trend-up text-purpura-500"></i> Evolução das Inscrições</h3>
        <div class="grid grid-cols-1 gap-6 mb-8">
            <livewire:chart-widget chartId="grafico-inscricoes-dia" :config="$graficoInscricoesDia" wire:key="widget-inscricoes-dia-{{ $chaveGraficos }}" />
        </div>

        <h3 class="font-bold text-gray-600 dark:text-gray-400 mb-4 uppercase tracking-widest text-xs"><i class="ph-bold ph-funnel text-purpura-500"></i> Funil e Ocupação</h3>
        <div class="grid grid-cols-1 gap-6 mb-8">
            <livewire:chart-widget chartId="grafico-vagas" :config="$graficoVagas" wire:key="widget-vagas-{{ $chaveGraficos }}" />
            <livewire:chart-widget chartId="grafico-status" :config="$graficoInscricoes" wire:key="widget-status-{{ $chaveGraficos }}" />
        </div>

        <h3 class="font-bold text-gray-600 dark:text-gray-400 mb-4 uppercase tracking-widest text-xs"><i class="ph-bold ph-map-pin text-purpura-500"></i> Distribuição por Curso</h3>
        <div class="grid grid-cols-1 gap-6 mb-8">
            <livewire:chart-widget chartId="grafico-cursos" :config="$graficoCursos" wire:key="widget-cursos-{{ $chaveGraficos }}" />
            <livewire:chart-widget chartId="grafico-unidades" :config="$graficoUnidades" wire:key="widget-unidades-{{ $chaveGraficos }}" />
        </div>

        <h3 class="font-bold text-gray-600 dark:text-gray-400 mb-4 uppercase tracking-widest text-xs"><i class="ph-bold ph-users-three text-purpura-500"></i> Perfil e Demografia (Campos Nativos e Form Builder)</h3>
        <div class="grid grid-cols-1 gap-6">
            <livewire:chart-widget chartId="grafico-idades" :config="$graficoIdades" wire:key="widget-idades-{{ $chaveGraficos }}" />
            <livewire:chart-widget chartId="grafico-pcd" :config="$graficoPCD" wire:key="widget-pcd-{{ $chaveGraficos }}" />

            @foreach($graficosDinamicos as $grafico)
                <livewire:chart-widget
                    chartId="{{ $grafico['id'] }}"
                    :config="$grafico['config']"
                    wire:key="widget-{{ $grafico['id'] }}-{{ $chaveGraficos }}" />
            @endforeach
        </div>
    @endif

    {{-- DRAWER LATERAL DE FILTROS AVANÇADOS --}}
    <x-dynamic-filter
        mode="drawer"
        :schema="$this->esquemaFiltros"
        :filtrosAtivos="$filtrosAvancados" />
</div>