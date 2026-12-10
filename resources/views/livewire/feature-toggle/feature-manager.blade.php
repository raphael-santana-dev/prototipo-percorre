@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'criar'   => $pode('administracao.features.criar'),
        'status'  => $pode('administracao.features.status'),
        'editar'  => $pode('administracao.features.editar'),
        'excluir' => $pode('administracao.features.excluir'),
    ];
@endphp

<div class="w-full relative font-sans">

    <x-page-header
        title="Gerenciamento de Features"
        icon="ph ph-toggle-right"
        badge="Sistema"
        :breadcrumbs="$breadcrumbs ?? []">

        @if($perms['criar'])
            <x-slot name="actions">
                <button type="button"
                        wire:click="abrirModal"
                        class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none shadow-sm">
                    <i class="ph-bold ph-plus"></i> Nova Feature
                </button>
            </x-slot>
        @endif
    </x-page-header>

    <x-table
        :headers="$this->headers"
        :registros="$registros"
        :ordenacaoCampo="$ordenacaoCampo"
        :ordenacaoDirecao="$ordenacaoDirecao">

        {{-- CAMPO DE BUSCA INLINE NA TABELA --}}
        <x-slot name="search">
            <div class="relative w-full">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-lg"></i>
                <input type="text"
                       wire:model.live.debounce.400ms="filtro_keyword"
                       placeholder="Buscar feature por nome ou descrição..."
                       class="w-full pl-9 h-9 bg-white border-gray-200 text-sm rounded-lg focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500 shadow-sm transition-colors dark:bg-gray-800 dark:border-gray-700 dark:text-white">
            </div>
        </x-slot>

        {{-- FILTROS EM FORMATO CHIPS --}}
        <x-slot name="filters">
            <div class="w-full flex flex-col gap-4">
                <div wire:ignore.self x-data="{
                    visible: [],
                    allFilters: ['modulo', 'status'],
                    init() {
                        if ($wire.filtro_module && !this.visible.includes('modulo')) this.visible.push('modulo');
                        if ($wire.filtro_status !== '' && !this.visible.includes('status')) this.visible.push('status');
                    },
                    add(f) { if (!this.visible.includes(f)) this.visible.push(f); },
                    remove(f) {
                        if (f === 'modulo') $wire.set('filtro_module', '');
                        if (f === 'status') $wire.set('filtro_status', '');
                        this.visible = this.visible.filter(i => i !== f);
                    },
                    get canAddMore() { return this.visible.length < this.allFilters.length; }
                }" class="flex flex-wrap items-center gap-2">

                    {{-- Chip: Módulo --}}
                    <div x-show="visible.includes('modulo')" x-cloak class="flex items-center h-9 px-1.5 rounded-lg border border-indigo-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm shrink-0">
                        <span class="pl-1.5 text-[10px] font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Módulo</span>
                        <select wire:model.live="filtro_module" class="border-none shadow-none bg-transparent text-sm focus:ring-0 py-0 pl-2 pr-7 text-gray-800 dark:text-gray-200 cursor-pointer font-medium max-w-[160px] truncate">
                            <option value="">Todos</option>
                            @foreach($modulosDisponiveis as $modulo)
                                <option value="{{ $modulo }}">{{ ucfirst($modulo) }}</option>
                            @endforeach
                        </select>
                        <button type="button" @click="remove('modulo')" class="pr-1 text-indigo-400 hover:text-indigo-600 flex items-center justify-center transition-colors">
                            <i class="ph-bold ph-x text-sm"></i>
                        </button>
                    </div>

                    {{-- Chip: Status --}}
                    <div x-show="visible.includes('status')" x-cloak class="flex items-center h-9 px-1.5 rounded-lg border border-indigo-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm shrink-0">
                        <span class="pl-1.5 text-[10px] font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Status</span>
                        <select wire:model.live="filtro_status" class="border-none shadow-none bg-transparent text-sm focus:ring-0 py-0 pl-2 pr-7 text-gray-800 dark:text-gray-200 cursor-pointer font-medium max-w-[150px] truncate">
                            <option value="">Todos</option>
                            <option value="1">Apenas Ativos</option>
                            <option value="0">Apenas Inativos</option>
                        </select>
                        <button type="button" @click="remove('status')" class="pr-1 text-indigo-400 hover:text-indigo-600 flex items-center justify-center transition-colors">
                            <i class="ph-bold ph-x text-sm"></i>
                        </button>
                    </div>

                    {{-- Adicionar Filtro --}}
                    <div x-show="canAddMore" x-data="{ open: false }" class="relative ml-1 shrink-0" x-cloak>
                        <button type="button" @click="open = !open" class="text-sm font-bold text-blue-600 hover:text-blue-800 flex items-center gap-1 transition-colors h-9 px-2 focus:outline-none">
                            + Adicionar Filtro
                        </button>
                        <div x-show="open" @click.away="open = false" class="absolute left-0 top-full mt-1 w-56 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-xl z-50 py-2">
                            <button type="button" x-show="!visible.includes('modulo')" @click="add('modulo'); open = false" class="w-full text-left px-4 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-3">
                                <i class="ph-bold ph-squares-four text-gray-400 text-lg"></i> Módulo
                            </button>
                            <button type="button" x-show="!visible.includes('status')" @click="add('status'); open = false" class="w-full text-left px-4 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-3">
                                <i class="ph-bold ph-toggle-left text-gray-400 text-lg"></i> Status
                            </button>
                        </div>
                    </div>

                    <button type="button"
                            x-show="$wire.filtro_module || $wire.filtro_status !== '' || $wire.filtro_keyword"
                            x-cloak
                            wire:click="limparFiltros"
                            @click="visible = []"
                            class="text-sm font-medium text-gray-400 hover:text-red-500 flex items-center gap-1 h-9 px-2 ml-1 transition">
                        Limpar Todos
                    </button>
                </div>
            </div>
        </x-slot>

        {{-- CORPO DA TABELA --}}
        @forelse($registros as $feature)
            <tr wire:key="row-{{ $feature->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-800/80 transition-colors">
                <td class="px-4 py-2.5 t-label-12 text-gray-500 whitespace-nowrap font-mono">#{{ $feature->id }}</td>

                <td class="px-4 py-2.5 whitespace-nowrap">
                    <span class="inline-flex px-2 py-0.5 text-[10px] font-bold text-purpura-700 bg-purpura-100 border border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800 rounded uppercase">
                        {{ $feature->module }}
                    </span>
                </td>

                <td class="px-4 py-2.5">
                    <div class="text-sm font-bold text-gray-900 dark:text-white truncate max-w-[260px]" title="{{ $feature->name }}">
                        {{ $feature->name }}
                    </div>
                </td>

                <td class="px-4 py-2.5">
                    <div class="text-xs text-gray-500 dark:text-gray-400 truncate max-w-[320px]" title="{{ $feature->description }}">
                        {{ $feature->description ?: '-' }}
                    </div>
                </td>

                <td class="px-4 py-2.5 whitespace-nowrap">
                    <div class="flex items-center gap-2">
                        @if($perms['status'])
                            <x-toggle :status="(bool) $feature->is_active" action="toggleStatus({{ $feature->id }})" />
                        @else
                            <span class="w-2 h-2 rounded-full {{ $feature->is_active ? 'bg-emerald-500' : 'bg-gray-400' }}"></span>
                        @endif

                        <span class="text-[10px] font-bold {{ $feature->is_active ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400' }}">
                            {{ $feature->is_active ? 'ATIVO' : 'INATIVO' }}
                        </span>
                    </div>
                </td>

                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center justify-end gap-1">
                        @if($perms['editar'])
                            <button type="button"
                                    wire:click="abrirModal({{ $feature->id }})"
                                    class="p-1.5 text-gray-400 transition-colors rounded hover:text-blue-500 hover:bg-blue-50 dark:hover:bg-gray-700"
                                    title="Editar">
                                <i class="text-lg ph-bold ph-pencil-simple"></i>
                            </button>
                        @endif
                        @if($perms['excluir'])
                            <button type="button"
                                    wire:click="excluir({{ $feature->id }})"
                                    wire:confirm="Excluir esta feature permanentemente?"
                                    class="p-1.5 text-gray-400 transition-colors rounded hover:text-red-500 hover:bg-red-50 dark:hover:bg-gray-700"
                                    title="Excluir">
                                <i class="text-lg ph-bold ph-trash"></i>
                            </button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="px-4 py-12 text-center text-gray-400 text-sm">
                    Nenhuma feature encontrada.
                </td>
            </tr>
        @endforelse
    </x-table>

    {{-- MODAL DE CADASTRO / EDIÇÃO --}}
    @if($modalAberto && !$modalConfirmacaoAberto)
        <x-modal
            title="{{ $featureId ? 'Editar Feature' : 'Nova Feature' }}"
            subtitle="Configure a chave de ativação do módulo e, opcionalmente, replique para Permissões (ACL)"
            max-width="4xl"
            close-method="fecharModal">

            <form wire:submit.prevent="salvar" class="space-y-4">
                <div class="hidden md:grid md:grid-cols-12 md:gap-4 mb-2">
                    <div class="col-span-2 text-xs font-bold text-gray-500 uppercase tracking-wider">Módulo <span class="text-red-500">*</span></div>
                    <div class="col-span-3 text-xs font-bold text-gray-500 uppercase tracking-wider">Submódulo</div>
                    <div class="col-span-3 text-xs font-bold text-gray-500 uppercase tracking-wider">Ação <span class="text-red-500">*</span></div>
                    <div class="col-span-3 text-xs font-bold text-gray-500 uppercase tracking-wider">Descrição</div>
                    <div class="col-span-1"></div>
                </div>

                @foreach($items as $index => $item)
                    <div wire:key="feat-item-{{ $index }}"
                         class="grid grid-cols-1 gap-4 p-4 mb-3 border border-gray-200 rounded-lg md:p-0 md:border-none md:grid-cols-12 dark:border-gray-700 bg-gray-50/50 md:bg-transparent dark:bg-gray-800/50 items-start">

                        <div class="md:col-span-2">
                            <label class="block mb-1 text-xs font-semibold text-gray-700 md:hidden dark:text-gray-300">Módulo *</label>
                            <input type="text"
                                   wire:model="items.{{ $index }}.module"
                                   class="w-full text-sm rounded-md border-gray-300 shadow-sm focus:border-purpura-500 focus:ring-purpura-500 dark:bg-gray-900 dark:border-gray-600 dark:text-white"
                                   placeholder="ex: sistema">
                            @error("items.{$index}.module") <span class="text-xs text-red-500 mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="md:col-span-3">
                            <label class="block mb-1 text-xs font-semibold text-gray-700 md:hidden dark:text-gray-300">Submódulo (Opcional)</label>
                            <input type="text"
                                   wire:model="items.{{ $index }}.submodule"
                                   class="w-full text-sm rounded-md border-gray-300 shadow-sm focus:border-purpura-500 focus:ring-purpura-500 dark:bg-gray-900 dark:border-gray-600 dark:text-white"
                                   placeholder="ex: tema">
                            @error("items.{$index}.submodule") <span class="text-xs text-red-500 mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="md:col-span-3">
                            <label class="block mb-1 text-xs font-semibold text-gray-700 md:hidden dark:text-gray-300">Ação *</label>
                            <input type="text"
                                   wire:model="items.{{ $index }}.action"
                                   class="w-full text-sm rounded-md border-gray-300 shadow-sm focus:border-purpura-500 focus:ring-purpura-500 dark:bg-gray-900 dark:border-gray-600 dark:text-white"
                                   placeholder="ex: criar">
                            <p class="mt-1 text-[10px] text-gray-500 dark:text-gray-400 truncate">
                                Chave: <strong class="font-mono" x-text="[$wire.items[{{ $index }}]?.module, $wire.items[{{ $index }}]?.submodule, $wire.items[{{ $index }}]?.action].filter(Boolean).map(s => String(s).toLowerCase().trim()).join('.') || 'modulo.submodulo.acao'"></strong>
                            </p>
                            @error("items.{$index}.action") <span class="text-xs text-red-500 mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="md:col-span-3">
                            <label class="block mb-1 text-xs font-semibold text-gray-700 md:hidden dark:text-gray-300">Descrição</label>
                            <textarea wire:model="items.{{ $index }}.description"
                                      rows="2"
                                      class="w-full text-sm rounded-md border-gray-300 shadow-sm focus:border-purpura-500 focus:ring-purpura-500 dark:bg-gray-900 dark:border-gray-600 dark:text-white"
                                      placeholder="O que esta feature controla?"></textarea>
                            @error("items.{$index}.description") <span class="text-xs text-red-500 mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="flex items-center justify-end md:justify-center md:col-span-1 md:mt-1">
                            @if(count($items) > 1 && !$featureId)
                                <button type="button"
                                        wire:click="removeItem({{ $index }})"
                                        class="p-2 text-red-500 transition-colors rounded-lg hover:bg-red-50 dark:hover:bg-gray-700"
                                        title="Remover Linha">
                                    <i class="text-lg ph-bold ph-trash"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach

                @if(!$featureId)
                    <div class="pt-1">
                        <button type="button"
                                wire:click="addItem"
                                class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-bold text-purpura-600 transition-colors bg-purpura-100 rounded-lg hover:bg-purpura-200 dark:bg-gray-700 dark:text-purpura-400">
                            <i class="ph-bold ph-plus"></i> Adicionar outra linha
                        </button>
                    </div>
                @endif

                <div class="flex items-center p-3 mt-4 bg-purpura-50 dark:bg-gray-900/50 rounded-lg border border-purpura-100 dark:border-gray-700">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox"
                               wire:model="replicar_para_permissoes"
                               class="w-4 h-4 text-purpura-600 border-gray-300 rounded focus:ring-purpura-500 dark:bg-gray-700 dark:border-gray-600">
                        <div class="flex flex-col">
                            <span class="text-xs font-bold text-gray-800 dark:text-gray-200">Replicar em Permissões (ACL)</span>
                            <span class="text-[11px] text-gray-500">Cria ou atualiza uma permissão com o mesmo módulo, ação e descrição.</span>
                        </div>
                    </label>
                </div>

                <div class="flex justify-end gap-2.5 pt-4 mt-4 border-t border-gray-100 dark:border-gray-700">
                    <button type="button" wire:click="fecharModal" class="btn btn--secondary btn--medium">
                        Cancelar
                    </button>
                    <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="salvar"
                            class="btn btn--primary btn--medium bg-ponkan-500 hover:bg-ponkan-600 border-none disabled:opacity-60">
                        <span wire:loading.remove wire:target="salvar">Salvar Tudo</span>
                        <span wire:loading wire:target="salvar">Salvando...</span>
                    </button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- MODAL DE CONFIRMAÇÃO: PERMISSÕES ACL AUSENTES --}}
    @if($modalConfirmacaoAberto)
        <x-modal
            title="Permissões correspondentes não encontradas"
            subtitle="Confirme se deseja criar automaticamente as permissões ACL vinculadas"
            max-width="lg"
            close-method="fecharConfirmacao">

            <div class="space-y-4">
                <div class="flex items-start gap-3">
                    <div class="flex items-center justify-center shrink-0 w-10 h-10 bg-amber-100 rounded-full dark:bg-amber-900/30">
                        <i class="text-xl text-amber-600 ph-fill ph-warning-circle dark:text-amber-400"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                            O sistema não encontrou as seguintes <strong>Permissões (ACL)</strong> cadastradas para atualizar:
                        </p>
                        <ul class="mt-2.5 space-y-1 text-xs font-mono font-bold text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 p-3 rounded-lg border border-gray-200 dark:border-gray-700">
                            @foreach($pendenciasReplicacao as $idxPend => $pendencia)
                                <li wire:key="pend-acl-{{ $idxPend }}" class="flex items-center gap-2">
                                    <i class="text-red-500 ph-bold ph-x shrink-0"></i>
                                    <span class="truncate">{{ $pendencia }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-3 text-xs font-medium text-gray-600 dark:text-gray-400">
                            Deseja criar essas permissões automaticamente agora?
                        </p>
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <button type="button"
                            wire:click="ignorarCriacaoAusentes"
                            wire:loading.attr="disabled"
                            class="btn btn--secondary btn--small">
                        Não, salvar só a Feature
                    </button>
                    <button type="button"
                            wire:click="confirmarCriacaoAusentes"
                            wire:loading.attr="disabled"
                            class="btn btn--primary btn--small bg-purpura-600 hover:bg-purpura-700 border-none">
                        Sim, criar permissões ausentes
                    </button>
                </div>
            </div>
        </x-modal>
    @endif
</div>