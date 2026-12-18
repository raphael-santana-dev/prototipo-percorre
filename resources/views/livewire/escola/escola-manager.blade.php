@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));
@endphp

<div class="w-full relative font-sans"
     x-data="{
        modalAberto: @entangle('modalAberto'),
        modalDetalhesAberto: @entangle('modalDetalhesAberto')
     }"
     x-effect="document.body.classList.toggle('overflow-hidden', modalAberto || modalDetalhesAberto)">

    <x-page-header
        title="Escolas"
        subtitle="Cadastro e consulta de escolas por município, região e endereço via ViaCEP"
        icon="ph ph-buildings"
        badge=""
        :breadcrumbs="$breadcrumbs">

        @if($pode('instituicao.escolas.cadastrar'))
            <x-slot name="actions">
                <button type="button" wire:click="abrirModal" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none">
                    <i class="ph ph-plus"></i> Nova Escola
                </button>
            </x-slot>
        @endif
    </x-page-header>

    <x-table
        :headers="$this->headers"
        :registros="$registros"
        :ordenacaoCampo="$ordenacaoCampo"
        :ordenacaoDirecao="$ordenacaoDirecao">

        <x-slot name="search">
            <div class="relative w-full sm:w-80 shrink-0">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text"
                       wire:model.live.debounce.300ms="filtro_busca"
                       placeholder="Buscar por nome, município, região ou CEP..."
                       class="w-full pl-9 h-9 bg-white border-gray-200 text-sm rounded-lg focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
            </div>
        </x-slot>

        <x-slot name="filters">
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                    <span class="text-[11px] text-gray-400 mr-1.5">Tipo:</span>
                    <select wire:model.live="filtro_tipo" class="border-none shadow-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                        <option value="">Todos</option>
                        <option value="estadual">Estadual</option>
                        <option value="municipal">Municipal</option>
                    </select>
                </div>

                @if(!empty($regioesDisponiveis))
                    <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                        <span class="text-[11px] text-gray-400 mr-1.5">Região:</span>
                        <select wire:model.live="filtro_regiao" class="border-none shadow-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                            <option value="">Todas</option>
                            @foreach($regioesDisponiveis as $reg)
                                <option value="{{ $reg }}">{{ $reg }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if(!empty($ufsDisponiveis))
                    <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                        <span class="text-[11px] text-gray-400 mr-1.5">UF:</span>
                        <select wire:model.live="filtro_uf" class="border-none shadow-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                            <option value="">Todas</option>
                            @foreach($ufsDisponiveis as $sigla)
                                <option value="{{ $sigla }}">{{ $sigla }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="flex items-center h-9 px-2.5 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700">
                    <span class="text-[11px] text-gray-400 mr-1.5">Status:</span>
                    <select wire:model.live="filtro_status" class="border-none shadow-none bg-transparent text-xs font-medium text-gray-700 dark:text-gray-200 focus:ring-0 py-0 pl-1 pr-6 cursor-pointer">
                        <option value="">Todos</option>
                        <option value="1">Ativas</option>
                        <option value="0">Inativas</option>
                    </select>
                </div>

                @if($filtro_busca !== '' || $filtro_tipo !== '' || $filtro_regiao !== '' || $filtro_uf !== '' || $filtro_status !== '')
                    <button type="button" wire:click="limparFiltros" class="h-9 px-2.5 text-xs font-medium text-gray-500 hover:text-gray-900 transition">
                        Limpar
                    </button>
                @endif
            </div>
        </x-slot>

        @forelse($registros as $escola)
            <tr wire:key="escola-row-{{ $escola->id }}" class="hover:bg-gray-50 dark:hover:bg-gray-800/40 transition-colors">
                <td class="px-4 py-2.5 text-xs font-mono text-gray-400 whitespace-nowrap">
                    #{{ str_pad($escola->id, 3, '0', STR_PAD_LEFT) }}
                </td>

                <td class="px-4 py-2.5">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $escola->nome }}</span>
                        @if($escola->tipo)
                            <span class="px-1.5 py-0.5 text-[10px] font-medium rounded border {{ $escola->tipo === 'estadual' ? 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/30 dark:text-blue-300 dark:border-blue-800' : 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700' }}">
                                {{ ucfirst($escola->tipo) }}
                            </span>
                        @endif
                    </div>
                    @if($escola->endereco_resumido)
                        <div class="text-xs text-gray-500 dark:text-gray-400 truncate max-w-xs">{{ $escola->endereco_resumido }}</div>
                    @endif
                </td>

                <td class="px-4 py-2.5 text-xs text-gray-700 dark:text-gray-300 whitespace-nowrap">
                    @if($escola->municipio || $escola->uf)
                        {{ $escola->municipio ?? '—' }}@if($escola->uf) / <span class="font-semibold">{{ $escola->uf }}</span>@endif
                    @else
                        <span class="text-gray-400">—</span>
                    @endif
                </td>

                <td class="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap">
                    {{ $escola->regiao ?? '—' }}
                </td>

                <td class="px-4 py-2.5 text-xs font-mono text-gray-600 dark:text-gray-300 whitespace-nowrap">
                    {{ $escola->cep_formatado ?? '—' }}
                </td>

                <td class="px-4 py-2.5 text-center whitespace-nowrap">
                    @if($pode('instituicao.escolas.status'))
                        <div class="inline-flex items-center gap-2">
                            <x-toggle :status="$escola->status" action="toggleStatus({{ $escola->id }})" />
                            <span class="text-[11px] font-medium {{ $escola->status ? 'text-gray-700 dark:text-gray-200' : 'text-gray-400' }}">
                                {{ $escola->status ? 'Ativa' : 'Inativa' }}
                            </span>
                        </div>
                    @else
                        <span class="px-2 py-0.5 text-[11px] font-medium rounded border {{ $escola->status ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-50 text-gray-500 border-gray-200' }}">
                            {{ $escola->status ? 'Ativa' : 'Inativa' }}
                        </span>
                    @endif
                </td>

                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center justify-end gap-1">
                        @if($pode('instituicao.escolas.detalhar'))
                            <button type="button" wire:click="abrirDetalhes({{ $escola->id }})" class="p-1.5 text-gray-400 hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800 rounded transition" title="Detalhes">
                                <i class="ph ph-eye text-base"></i>
                            </button>
                        @endif

                        @if($pode('instituicao.escolas.editar'))
                            <button type="button" wire:click="abrirModal({{ $escola->id }})" class="p-1.5 text-gray-400 hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800 rounded transition" title="Editar">
                                <i class="ph ph-pencil-simple text-base"></i>
                            </button>
                        @endif

                        @if($pode('instituicao.escolas.excluir'))
                            <button type="button" wire:click="excluir({{ $escola->id }})" wire:confirm="Excluir esta escola?" class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-gray-800 rounded transition" title="Excluir">
                                <i class="ph ph-trash text-base"></i>
                            </button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="px-4 py-12 text-center text-xs text-gray-500">
                    Nenhuma escola encontrada.
                </td>
            </tr>
        @endforelse
    </x-table>

    {{-- MODAL DE CADASTRO / EDIÇÃO --}}
    @if($modalAberto)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[160] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.fecharModal()"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-700 w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $escolaId ? 'Editar Escola' : 'Nova Escola' }}
                            </h3>
                            <p class="text-[11px] text-gray-500">Apenas o nome da escola é obrigatório. Digite o CEP para preencher via ViaCEP.</p>
                        </div>
                        <button type="button" wire:click="fecharModal" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 p-1">
                            <i class="ph ph-x text-base"></i>
                        </button>
                    </div>

                    <form wire:submit.prevent="salvar" class="p-5 space-y-4 overflow-y-auto">
                        {{-- Identificação --}}
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                            <div class="sm:col-span-8">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Nome da Escola <span class="text-red-500">*</span>
                                </label>
                                <input type="text" wire:model="nome" placeholder="Ex: E.E. Prof. João da Silva" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-sm py-2 px-3">
                                @error('nome') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div class="sm:col-span-4">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Tipo</label>
                                <select wire:model="tipo" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-sm py-2 px-3">
                                    <option value="">Não informado</option>
                                    <option value="estadual">Estadual</option>
                                    <option value="municipal">Municipal</option>
                                </select>
                                @error('tipo') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- Endereço & Dados ViaCEP --}}
                        <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-800/50 border border-gray-200 dark:border-gray-700 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Endereço e Dados ViaCEP (Opcional)</span>
                                <span wire:loading wire:target="cep" class="text-[11px] font-medium text-purpura-600">
                                    Consultando ViaCEP...
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">CEP</label>
                                    <input type="text" wire:model.live.debounce.500ms="cep" x-mask="99999-999" placeholder="00000-000" class="w-full font-mono rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                    @error('cep') <span class="text-[11px] text-red-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div class="sm:col-span-7">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Logradouro</label>
                                    <input type="text" wire:model="logradouro" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Número</label>
                                    <input type="text" wire:model="numero" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Bairro</label>
                                    <input type="text" wire:model="bairro" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Complemento</label>
                                    <input type="text" wire:model="complemento" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Unidade</label>
                                    <input type="text" wire:model="unidade" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Município</label>
                                    <input type="text" wire:model="municipio" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">UF</label>
                                    <input type="text" wire:model="uf" maxlength="2" placeholder="SP" class="w-full uppercase text-center rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-2">
                                    @error('uf') <span class="text-[11px] text-red-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Estado</label>
                                    <input type="text" wire:model="estado" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Região</label>
                                    <input type="text" wire:model="regiao" placeholder="Ex: Sudeste / Zona Sul" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 px-3">
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">IBGE</label>
                                    <input type="text" wire:model="ibge" maxlength="7" class="w-full font-mono rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-1.5 px-3">
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">GIA</label>
                                    <input type="text" wire:model="gia" maxlength="10" class="w-full font-mono rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-1.5 px-3">
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">DDD</label>
                                    <input type="text" wire:model="ddd" maxlength="2" class="w-full font-mono rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-1.5 px-3">
                                </div>

                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">SIAFI</label>
                                    <input type="text" wire:model="siafi" maxlength="10" class="w-full font-mono rounded-md border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-1.5 px-3">
                                </div>
                            </div>
                        </div>

                        <label class="flex items-center gap-2 pt-1 select-none {{ $escolaId && !$pode('instituicao.escolas.status') ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer' }}">
                            <input type="checkbox" wire:model="status" @disabled($escolaId && !$pode('instituicao.escolas.status')) class="w-4 h-4 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">Escola ativa</span>
                        </label>

                        <div class="pt-3 border-t border-gray-200 dark:border-gray-800 flex justify-end gap-2">
                            <button type="button" wire:click="fecharModal" class="px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                                Cancelar
                            </button>
                            <button type="submit" wire:loading.attr="disabled" class="px-4 py-2 rounded-md bg-purpura-600 hover:bg-purpura-700 text-white text-xs font-semibold transition disabled:opacity-50">
                                {{ $escolaId ? 'Salvar Alterações' : 'Cadastrar Escola' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif

    {{-- MODAL DE DETALHES --}}
    @if($modalDetalhesAberto && $escolaDetalhes)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[160] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.fecharDetalhes()"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-700 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between">
                        <div class="flex items-center gap-2 min-w-0">
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $escolaDetalhes->nome }}</h3>
                            <span class="px-2 py-0.5 text-[10px] font-medium rounded border shrink-0 {{ $escolaDetalhes->status ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-50 text-gray-500 border-gray-200' }}">
                                {{ $escolaDetalhes->status ? 'Ativa' : 'Inativa' }}
                            </span>
                        </div>
                        <button type="button" wire:click="fecharDetalhes" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 p-1">
                            <i class="ph ph-x text-base"></i>
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-4 text-xs">
                        <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                            <div><dt class="text-[11px] text-gray-400">ID</dt><dd class="font-mono text-gray-900 dark:text-white mt-0.5">#{{ str_pad($escolaDetalhes->id, 3, '0', STR_PAD_LEFT) }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">Tipo</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->tipo ? ucfirst($escolaDetalhes->tipo) : '—' }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">CEP</dt><dd class="font-mono text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->cep_formatado ?? '—' }}</dd></div>

                            <div class="col-span-2 sm:col-span-3">
                                <dt class="text-[11px] text-gray-400">Logradouro</dt>
                                <dd class="text-gray-900 dark:text-white mt-0.5">
                                    {{ $escolaDetalhes->logradouro ?? '—' }}@if($escolaDetalhes->numero), {{ $escolaDetalhes->numero }}@endif
                                </dd>
                            </div>

                            <div><dt class="text-[11px] text-gray-400">Bairro</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->bairro ?? '—' }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">Complemento</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->complemento ?? '—' }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">Unidade</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->unidade ?? '—' }}</dd></div>

                            <div><dt class="text-[11px] text-gray-400">Município</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->municipio ?? '—' }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">Estado / UF</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->estado ?? '—' }}@if($escolaDetalhes->uf) ({{ $escolaDetalhes->uf }})@endif</dd></div>
                            <div><dt class="text-[11px] text-gray-400">Região</dt><dd class="text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->regiao ?? '—' }}</dd></div>

                            <div><dt class="text-[11px] text-gray-400">IBGE</dt><dd class="font-mono text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->ibge ?? '—' }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">GIA</dt><dd class="font-mono text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->gia ?? '—' }}</dd></div>
                            <div><dt class="text-[11px] text-gray-400">DDD / SIAFI</dt><dd class="font-mono text-gray-900 dark:text-white mt-0.5">{{ $escolaDetalhes->ddd ?? '—' }} / {{ $escolaDetalhes->siafi ?? '—' }}</dd></div>
                        </dl>

                        <div class="pt-3 border-t border-gray-100 dark:border-gray-800 text-[11px] text-gray-400 flex flex-wrap justify-between gap-2">
                            <span>Criado em: {{ $escolaDetalhes->created_at?->format('d/m/Y H:i') }}</span>
                            <span>Atualizado em: {{ $escolaDetalhes->updated_at?->format('d/m/Y H:i') }}</span>
                        </div>
                    </div>

                    <div class="px-5 py-3 border-t border-gray-200 dark:border-gray-800 flex justify-end gap-2">
                        <button type="button" wire:click="fecharDetalhes" class="px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                            Fechar
                        </button>
                        @if($pode('instituicao.escolas.editar'))
                            <button type="button" wire:click="abrirModal({{ $escolaDetalhes->id }})" class="px-4 py-2 rounded-md bg-purpura-600 hover:bg-purpura-700 text-white text-xs font-semibold transition">
                                Editar Escola
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </template>
    @endif
</div>