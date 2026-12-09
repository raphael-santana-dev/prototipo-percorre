@props([
    'schema' => [],
    'filtrosAtivos' => [],
    'mode' => 'sidebar', // 'sidebar' ou 'drawer'
    'aberto' => true,
])

@php
    $secoes = collect($schema)->groupBy(fn($item) => $item['section'] ?? 'Filtros Principais');

    $totalAtivos = collect($filtrosAtivos)->filter(function ($v) {
        if (is_array($v)) {
            return count(array_filter($v, fn($x) => $x !== '' && $x !== null)) > 0;
        }
        return $v !== '' && $v !== null;
    })->count();

    $renderizarCamposFiltro = function () use ($secoes, $filtrosAtivos, $mode) {
        return ['secoes' => $secoes, 'filtrosAtivos' => $filtrosAtivos, 'isDrawer' => $mode === 'drawer'];
    };
@endphp

@if($mode === 'sidebar')
    <aside x-show="$wire.painelFiltrosAberto"
           x-cloak
           x-transition:enter="transition-all ease-out duration-250"
           x-transition:enter-start="opacity-0 -translate-x-4 max-w-0"
           x-transition:enter-end="opacity-100 translate-x-0 max-w-[288px]"
           x-transition:leave="transition-all ease-in duration-150"
           x-transition:leave-start="opacity-100 translate-x-0 max-w-[288px]"
           x-transition:leave-end="opacity-0 -translate-x-4 max-w-0"
           class="w-full lg:w-72 shrink-0 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl shadow-xs flex flex-col overflow-hidden self-start sticky top-4 max-h-[calc(100vh-110px)]">

        <div class="px-4 py-3.5 border-b border-gray-200 dark:border-gray-800 bg-gray-50/70 dark:bg-gray-900/50 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-2">
                <i class="ph-fill ph-funnel text-purpura-600 text-base"></i>
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-gray-800 dark:text-gray-200">Filtros</h3>
                @if($totalAtivos > 0)
                    <span class="px-1.5 py-0.5 text-[10px] font-black rounded-full bg-purpura-100 text-purpura-700 dark:bg-purpura-900/50 dark:text-purpura-300">
                        {{ $totalAtivos }}
                    </span>
                @endif
            </div>

            @if($totalAtivos > 0)
                <button type="button" wire:click="limparTodosFiltrosAvancados" class="text-[11px] font-bold text-red-500 hover:underline">
                    Limpar tudo
                </button>
            @endif
        </div>

        <div class="flex-1 overflow-y-auto custom-scrollbar divide-y divide-gray-100 dark:divide-gray-800">
            @foreach($secoes as $nomeSecao => $itensSecao)
                @if($secoes->count() > 1)
                    <div class="px-4 py-2 bg-gray-100/70 dark:bg-gray-800/60 text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">
                        {{ $nomeSecao }}
                    </div>
                @endif

                @foreach($itensSecao as $filtro)
                    @php
                        $chave  = $filtro['key'];
                        $tipo   = $filtro['type'] ?? 'multiselect';
                        $opcoes = $filtro['options'] ?? [];
                        $rawSel = $filtrosAtivos[$chave] ?? null;

                        if (is_array($rawSel)) {
                            $selecionados = array_values(array_filter($rawSel, fn($v) => $v !== '' && $v !== null));
                        } else {
                            $selecionados = ($rawSel !== '' && $rawSel !== null) ? [$rawSel] : [];
                        }

                        $selecionadosSet = array_flip(array_map('strval', $selecionados));
                        $qtdMarcados     = count($selecionados);
                    @endphp

                    <div wire:key="df-sb-{{ $chave }}"
                         x-data="{ openGroup: {{ ($qtdMarcados > 0 || !empty($filtro['default_open'])) ? 'true' : 'false' }}, searchOpt: '', novoTermo: '' }"
                         class="p-3.5">
                        <button type="button" @click="openGroup = !openGroup" class="w-full flex items-center justify-between text-left group">
                            <span class="text-xs font-bold text-gray-800 dark:text-gray-200 group-hover:text-purpura-600 transition flex items-center gap-2 truncate">
                                @if(!empty($filtro['icon']))
                                    <i class="ph-bold {{ $filtro['icon'] }} text-gray-400 group-hover:text-purpura-500"></i>
                                @endif
                                <span class="truncate">{{ $filtro['label'] }}</span>
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                @if($qtdMarcados > 0)
                                    <span class="px-1.5 py-0.5 text-[10px] font-extrabold rounded bg-purpura-50 text-purpura-700 border border-purpura-200">
                                        {{ $qtdMarcados }}
                                    </span>
                                @endif
                                <i class="ph-bold ph-caret-down text-xs text-gray-400 transition-transform duration-200" :class="openGroup ? 'rotate-180' : ''"></i>
                            </div>
                        </button>

                        <div x-show="openGroup" x-collapse x-cloak class="mt-3 space-y-2">
                            @if($tipo === 'select')
                                <select wire:model.live="filtrosAvancados.{{ $chave }}"
                                        class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1.5 focus:ring-purpura-500 focus:border-purpura-500">
                                    <option value="">Todos</option>
                                    @foreach($opcoes as $valId => $valNome)
                                        <option value="{{ $valId }}">{{ $valNome }}</option>
                                    @endforeach
                                </select>

                            @elseif($tipo === 'multiselect')
                                @if(count($opcoes) > 5)
                                    <div class="relative mb-2">
                                        <i class="ph ph-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                                        <input type="text" x-model="searchOpt" placeholder="Filtrar opções..." class="w-full pl-7 pr-2 py-1 text-xs rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-purpura-500 focus:border-purpura-500">
                                    </div>
                                @endif

                                <div class="max-h-44 overflow-y-auto custom-scrollbar space-y-1 pr-1">
                                    @forelse($opcoes as $valId => $valNome)
                                        @php $isChecked = isset($selecionadosSet[(string) $valId]); @endphp
                                        <label wire:key="df-sb-opt-{{ $chave }}-{{ $valId }}"
                                               x-show="!searchOpt || @js(mb_strtolower((string) $valNome, 'UTF-8')).includes(searchOpt.toLowerCase())"
                                               class="flex items-center gap-2 p-1.5 rounded-md cursor-pointer transition {{ $isChecked ? 'bg-purpura-50/70 dark:bg-purpura-900/30 text-purpura-900 dark:text-purpura-200 font-bold' : 'hover:bg-gray-50 dark:hover:bg-gray-800 text-gray-700 dark:text-gray-300' }}">
                                            <input type="checkbox"
                                                   wire:click="toggleFiltroValor('{{ $chave }}', '{{ addslashes((string) $valId) }}')"
                                                   @checked($isChecked)
                                                   class="w-3.5 h-3.5 rounded text-purpura-600 border-gray-300 focus:ring-purpura-500">
                                            <span class="text-xs truncate" title="{{ $valNome }}">{{ $valNome }}</span>
                                        </label>
                                    @empty
                                        <span class="text-[11px] text-gray-400 italic block py-1">Sem opções disponíveis</span>
                                    @endforelse
                                </div>

                            @elseif($tipo === 'date_range')
                                <div class="grid grid-cols-1 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-gray-400 mb-0.5">De</label>
                                        <input type="date" wire:model.live="filtrosAvancados.{{ $chave }}.inicio" class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1.5">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-gray-400 mb-0.5">Até</label>
                                        <input type="date" wire:model.live="filtrosAvancados.{{ $chave }}.fim" class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1.5">
                                    </div>
                                </div>

                            @elseif($tipo === 'text_multi')
                                <div class="flex gap-1.5">
                                    <input type="text"
                                           x-model="novoTermo"
                                           @keydown.enter.prevent="if(novoTermo.trim() !== '') { $wire.adicionarTermoFiltro('{{ $chave }}', novoTermo); novoTermo = ''; }"
                                           placeholder="Digite e pressione Enter..."
                                           class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1.5 px-2.5">
                                    <button type="button"
                                            @click="if(novoTermo.trim() !== '') { $wire.adicionarTermoFiltro('{{ $chave }}', novoTermo); novoTermo = ''; }"
                                            class="px-2.5 py-1.5 bg-purpura-600 hover:bg-purpura-700 text-white rounded-md text-xs font-bold shrink-0">
                                        +
                                    </button>
                                </div>
                                @if(!empty($selecionados))
                                    <div class="flex flex-wrap gap-1 pt-1">
                                        @foreach($selecionados as $termo)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[11px] font-bold text-gray-700 dark:text-gray-300">
                                                {{ $termo }}
                                                <button type="button" wire:click="removerFiltroItem('{{ $chave }}', '{{ addslashes((string) $termo) }}')" class="text-gray-400 hover:text-red-500">
                                                    <i class="ph-bold ph-x text-[10px]"></i>
                                                </button>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            @endforeach
        </div>
    </aside>

@elseif($mode === 'drawer')
    <template x-teleport="body">
        <div class="relative z-[999] font-sans"
             role="dialog"
             aria-modal="true"
             @keydown.escape.window="$wire.drawerFiltrosAberto = false"
             x-show="$wire.drawerFiltrosAberto"
             x-cloak>
            <div x-show="$wire.drawerFiltrosAberto"
                 x-transition.opacity
                 class="fixed inset-0 bg-gray-900/60 backdrop-blur-xs transition-opacity"
                 @click="$wire.drawerFiltrosAberto = false"></div>

            <div class="fixed inset-0 overflow-hidden pointer-events-none">
                <div class="fixed inset-y-0 left-0 flex max-w-full pr-10 pointer-events-auto">
                    <div x-show="$wire.drawerFiltrosAberto"
                         x-transition:enter="transform transition ease-in-out duration-250"
                         x-transition:enter-start="-translate-x-full"
                         x-transition:enter-end="translate-x-0"
                         x-transition:leave="transform transition ease-in-out duration-200"
                         x-transition:leave-start="translate-x-0"
                         x-transition:leave-end="-translate-x-full"
                         class="w-screen max-w-sm bg-white dark:bg-gray-900 shadow-2xl flex flex-col h-full border-r border-gray-200 dark:border-gray-800">

                        <div class="px-5 py-4 bg-gray-900 text-white flex items-center justify-between shrink-0">
                            <div class="flex items-center gap-2">
                                <i class="ph-fill ph-funnel text-purpura-400 text-lg"></i>
                                <h2 class="text-sm font-bold">Filtros Avançados</h2>
                                @if($totalAtivos > 0)
                                    <span class="px-1.5 py-0.5 text-[10px] font-black rounded-full bg-purpura-600 text-white">
                                        {{ $totalAtivos }}
                                    </span>
                                @endif
                            </div>
                            <div class="flex items-center gap-3">
                                @if($totalAtivos > 0)
                                    <button type="button" wire:click="limparTodosFiltrosAvancados" class="text-xs font-bold text-red-400 hover:underline">
                                        Limpar tudo
                                    </button>
                                @endif
                                <button type="button" @click="$wire.drawerFiltrosAberto = false" class="text-gray-400 hover:text-white p-1" aria-label="Fechar">
                                    <i class="ph-bold ph-x text-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="flex-1 overflow-y-auto custom-scrollbar divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach($secoes as $nomeSecao => $itensSecao)
                                @if($secoes->count() > 1)
                                    <div class="px-4 py-2 bg-gray-100 dark:bg-gray-800 text-[10px] font-black uppercase tracking-widest text-gray-500">
                                        {{ $nomeSecao }}
                                    </div>
                                @endif

                                @foreach($itensSecao as $filtro)
                                    @php
                                        $chave  = $filtro['key'];
                                        $tipo   = $filtro['type'] ?? 'multiselect';
                                        $opcoes = $filtro['options'] ?? [];
                                        $rawSel = $filtrosAtivos[$chave] ?? null;

                                        if (is_array($rawSel)) {
                                            $selecionados = array_values(array_filter($rawSel, fn($v) => $v !== '' && $v !== null));
                                        } else {
                                            $selecionados = ($rawSel !== '' && $rawSel !== null) ? [$rawSel] : [];
                                        }

                                        $selecionadosSet = array_flip(array_map('strval', $selecionados));
                                        $qtdMarcados     = count($selecionados);
                                    @endphp

                                    <div wire:key="df-dr-{{ $chave }}"
                                         x-data="{ openGroup: {{ ($qtdMarcados > 0 || !empty($filtro['default_open'])) ? 'true' : 'false' }}, searchOpt: '', novoTermo: '' }"
                                         class="p-4">
                                        <button type="button" @click="openGroup = !openGroup" class="w-full flex items-center justify-between text-left">
                                            <span class="text-xs font-bold text-gray-800 dark:text-gray-200 flex items-center gap-2 truncate">
                                                @if(!empty($filtro['icon'])) <i class="ph-bold {{ $filtro['icon'] }} text-purpura-500"></i> @endif
                                                <span class="truncate">{{ $filtro['label'] }}</span>
                                            </span>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                @if($qtdMarcados > 0)
                                                    <span class="px-1.5 py-0.5 text-[10px] font-extrabold rounded bg-purpura-50 text-purpura-700 border border-purpura-200">{{ $qtdMarcados }}</span>
                                                @endif
                                                <i class="ph-bold ph-caret-down text-xs text-gray-400 transition-transform" :class="openGroup ? 'rotate-180' : ''"></i>
                                            </div>
                                        </button>

                                        <div x-show="openGroup" x-collapse x-cloak class="mt-3 space-y-2">
                                            @if($tipo === 'select')
                                                <select wire:model.live="filtrosAvancados.{{ $chave }}"
                                                        class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1.5 focus:ring-purpura-500 focus:border-purpura-500">
                                                    <option value="">Todos</option>
                                                    @foreach($opcoes as $valId => $valNome)
                                                        <option value="{{ $valId }}">{{ $valNome }}</option>
                                                    @endforeach
                                                </select>

                                            @elseif($tipo === 'multiselect')
                                                @if(count($opcoes) > 5)
                                                    <input type="text" x-model="searchOpt" placeholder="Buscar opção..." class="w-full px-2.5 py-1 text-xs rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white mb-2">
                                                @endif
                                                <div class="max-h-48 overflow-y-auto custom-scrollbar space-y-1">
                                                    @forelse($opcoes as $valId => $valNome)
                                                        @php $isChecked = isset($selecionadosSet[(string) $valId]); @endphp
                                                        <label wire:key="df-dr-opt-{{ $chave }}-{{ $valId }}"
                                                               x-show="!searchOpt || @js(mb_strtolower((string) $valNome, 'UTF-8')).includes(searchOpt.toLowerCase())"
                                                               class="flex items-center gap-2 p-1.5 rounded-md cursor-pointer {{ $isChecked ? 'bg-purpura-50 dark:bg-purpura-900/30 font-bold text-purpura-900 dark:text-purpura-200' : 'hover:bg-gray-50 dark:hover:bg-gray-800 text-gray-700 dark:text-gray-300' }}">
                                                            <input type="checkbox"
                                                                   wire:click="toggleFiltroValor('{{ $chave }}', '{{ addslashes((string) $valId) }}')"
                                                                   @checked($isChecked)
                                                                   class="w-4 h-4 rounded text-purpura-600 border-gray-300">
                                                            <span class="text-xs truncate" title="{{ $valNome }}">{{ $valNome }}</span>
                                                        </label>
                                                    @empty
                                                        <span class="text-[11px] text-gray-400 italic block py-1">Sem opções disponíveis</span>
                                                    @endforelse
                                                </div>

                                            @elseif($tipo === 'date_range')
                                                <div class="grid grid-cols-2 gap-2">
                                                    <div>
                                                        <label class="block text-[10px] font-bold uppercase text-gray-400 mb-0.5">De</label>
                                                        <input type="date" wire:model.live="filtrosAvancados.{{ $chave }}.inicio" class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-bold uppercase text-gray-400 mb-0.5">Até</label>
                                                        <input type="date" wire:model.live="filtrosAvancados.{{ $chave }}.fim" class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                                                    </div>
                                                </div>

                                            @elseif($tipo === 'text_multi')
                                                <div class="flex gap-1.5">
                                                    <input type="text"
                                                           x-model="novoTermo"
                                                           @keydown.enter.prevent="if(novoTermo.trim() !== '') { $wire.adicionarTermoFiltro('{{ $chave }}', novoTermo); novoTermo = ''; }"
                                                           placeholder="Digite e Enter..."
                                                           class="w-full text-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1.5 px-2.5">
                                                    <button type="button"
                                                            @click="if(novoTermo.trim() !== '') { $wire.adicionarTermoFiltro('{{ $chave }}', novoTermo); novoTermo = ''; }"
                                                            class="px-2.5 py-1.5 bg-purpura-600 text-white rounded-md text-xs font-bold">+</button>
                                                </div>
                                                @if(!empty($selecionados))
                                                    <div class="flex flex-wrap gap-1 pt-1">
                                                        @foreach($selecionados as $termo)
                                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[11px] font-bold text-gray-700 dark:text-gray-300">
                                                                {{ $termo }}
                                                                <button type="button" wire:click="removerFiltroItem('{{ $chave }}', '{{ addslashes((string) $termo) }}')" class="text-gray-400 hover:text-red-500">
                                                                    <i class="ph-bold ph-x text-[10px]"></i>
                                                                </button>
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @endforeach
                        </div>

                        <div class="p-4 border-t border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900 shrink-0">
                            <button type="button" @click="$wire.drawerFiltrosAberto = false" class="w-full py-2.5 bg-purpura-600 hover:bg-purpura-700 text-white font-bold text-xs rounded-lg shadow-xs">
                                Ver Resultados
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>
@endif