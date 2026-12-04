@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $podeVerDashboard = feature('principal.dashboard.visualizar') && ($isDev || ($u && $u->can('principal.dashboard.visualizar')));
@endphp

<div class="w-full relative space-y-6 font-sans">

    @if(!$podeVerDashboard)
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-6">
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Visão Geral</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Bem-vindo ao painel administrativo do sistema.</p>
        </div>
    @else
        {{-- CABEÇALHO E BARRA DE FILTROS AVANÇADOS --}}
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 dark:text-white flex items-center gap-2">
                        <i class="ph-fill ph-chart-line-up text-purpura-600"></i> Visão Geral & Métricas
                    </h1>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Acompanhe os indicadores de captação por ciclo, intervalos de datas, unidades, cursos e respostas do formulário.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center h-9 px-2 rounded-lg border border-indigo-200 bg-white dark:bg-gray-900 dark:border-gray-700">
                        <span class="pl-1 text-[10px] font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Ciclo</span>
                        <select wire:model.live="cicloId" class="border-none shadow-none bg-transparent text-xs font-semibold focus:ring-0 py-0 pl-2 pr-7 text-gray-800 dark:text-gray-200 cursor-pointer max-w-[210px] truncate">
                            <option value="">Todos os Ciclos</option>
                            @foreach($ciclosDb as $cId => $cNome)
                                <option value="{{ $cId }}">{{ $cNome }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if(!empty($filtrosAvancados))
                        <button type="button" wire:click="limparFiltros" class="h-9 px-3 text-xs font-semibold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-900 hover:bg-gray-200 rounded-lg transition">
                            Limpar Filtros
                        </button>
                    @endif
                </div>
            </div>

            {{-- CHIPS DE FILTROS AVANÇADOS + BOTÃO PARA ABRIR O DRAWER --}}
            <div class="pt-3 border-t border-gray-100 dark:border-gray-700">
                <x-dynamic-filter-chips
                    :chips="$this->obterChipsAtivos($this->esquemaFiltros)"
                    :showToggleDrawer="true" />
            </div>
        </div>

        {{-- CARDS DE RESUMO (KPIs) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5">
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Total de Inscrições</span>
                <div class="text-3xl font-bold text-gray-900 dark:text-white mt-1.5">
                    {{ number_format($totalInscricoes, 0, ',', '.') }}
                </div>
                <p class="text-xs text-gray-500 mt-2">
                    {{ $totalVagas > 0 ? round($totalInscricoes / $totalVagas, 1) . ' candidato(s) por vaga' : 'Sem limite de vagas definido' }}
                </p>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5">
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Formulários Concluídos</span>
                <div class="text-3xl font-bold text-emerald-600 dark:text-emerald-400 mt-1.5">
                    {{ number_format($totalFinalizados, 0, ',', '.') }}
                </div>
                <p class="text-xs text-gray-500 mt-2">
                    {{ $totalInscricoes > 0 ? round(($totalFinalizados / $totalInscricoes) * 100, 1) : 0 }}% de conclusão
                </p>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5">
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Vagas Ofertadas</span>
                <div class="text-3xl font-bold text-gray-900 dark:text-white mt-1.5">
                    {{ number_format($totalVagas, 0, ',', '.') }}
                </div>
                <p class="text-xs text-gray-500 mt-2">
                    {{ $cicloAtual ? $cicloAtual->nome : 'Todos os ciclos' }}
                </p>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5">
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Candidatos PcD</span>
                <div class="text-3xl font-bold text-indigo-600 dark:text-indigo-400 mt-1.5">
                    {{ number_format($totalPcd, 0, ',', '.') }}
                </div>
                <p class="text-xs text-gray-500 mt-2">
                    {{ $totalInscricoes > 0 ? round(($totalPcd / $totalInscricoes) * 100, 1) : 0 }}% do público filtrado
                </p>
            </div>
        </div>

        {{-- MÉTRICAS POR INTERVALO DE DATAS DO CICLO (CLICÁVEL PARA FILTRAR) --}}
        @if(!empty($metricasPorIntervalo))
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-gray-800 dark:text-gray-200 flex items-center gap-2">
                            <i class="ph-bold ph-calendar-dots text-purpura-600"></i> Inscritos por Intervalo de Datas
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            Clique em um intervalo para filtrar todo o painel pelos candidatos daquele período.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($metricasPorIntervalo as $itemInt)
                        <button type="button"
                                wire:click="$set('filtrosAvancados.intervalo_metrica', '{{ $itemInt['ativo'] ? '' : $itemInt['id'] }}')"
                                class="text-left p-4 rounded-xl border transition flex flex-col justify-between gap-2 {{ $itemInt['ativo'] ? 'border-purpura-600 bg-purpura-50/50 dark:bg-purpura-950/30 ring-1 ring-purpura-600/30' : 'border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/40 hover:border-gray-300' }}">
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
                                <span class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($itemInt['total'], 0, ',', '.') }}</span>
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

        {{-- DISTRIBUIÇÃO POR STATUS, UNIDADES E CURSOS --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Por Status --}}
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-800 dark:text-gray-200">
                    Por Status da Inscrição
                </h3>
                <div class="space-y-3">
                    @forelse($contagemPorStatus as $st)
                        @php $pctSt = $totalInscricoes > 0 ? round(($st->total / $totalInscricoes) * 100, 1) : 0; @endphp
                        <div class="space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium text-gray-700 dark:text-gray-300 truncate pr-2">{{ $st->nome }}</span>
                                <span class="font-bold text-gray-900 dark:text-white shrink-0">{{ $st->total }} ({{ $pctSt }}%)</span>
                            </div>
                            <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                                <div class="h-1.5 rounded-full" style="width: {{ min($pctSt, 100) }}%; background-color: {{ $st->cor ?: '#6B21A8' }};"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400 py-4 text-center">Sem dados para os filtros atuais.</p>
                    @endforelse
                </div>
            </div>

            {{-- Por Unidade --}}
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-800 dark:text-gray-200">
                    Top Unidades
                </h3>
                <div class="space-y-3">
                    @forelse($porUnidade as $un)
                        @php $pctUn = $totalInscricoes > 0 ? round(($un->total / $totalInscricoes) * 100, 1) : 0; @endphp
                        <div class="space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium text-gray-700 dark:text-gray-300 truncate pr-2">{{ $un->nome }}</span>
                                <span class="font-bold text-gray-900 dark:text-white shrink-0">{{ $un->total }} ({{ $pctUn }}%)</span>
                            </div>
                            <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                                <div class="bg-indigo-600 h-1.5 rounded-full" style="width: {{ min($pctUn, 100) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400 py-4 text-center">Sem dados para os filtros atuais.</p>
                    @endforelse
                </div>
            </div>

            {{-- Por Curso --}}
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-5 space-y-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-800 dark:text-gray-200">
                    Top Cursos
                </h3>
                <div class="space-y-3">
                    @forelse($porCurso as $cur)
                        @php $pctCur = $totalInscricoes > 0 ? round(($cur->total / $totalInscricoes) * 100, 1) : 0; @endphp
                        <div class="space-y-1">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium text-gray-700 dark:text-gray-300 truncate pr-2">{{ $cur->nome }}</span>
                                <span class="font-bold text-gray-900 dark:text-white shrink-0">{{ $cur->total }} ({{ $pctCur }}%)</span>
                            </div>
                            <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                                <div class="bg-emerald-600 h-1.5 rounded-full" style="width: {{ min($pctCur, 100) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-gray-400 py-4 text-center">Sem dados para os filtros atuais.</p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- DRAWER DE FILTROS AVANÇADOS DO DASHBOARD --}}
        <x-dynamic-filter
            mode="drawer"
            :schema="$this->esquemaFiltros"
            :filtrosAtivos="$filtrosAvancados" />
    @endif
</div>