@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'incorporar' => $pode('inscricao.ciclo.incorporar'),
        'criar'      => $pode('inscricao.ciclo.criar'),
        'selecionar' => $pode('inscricao.ciclo.selecionar'),
        'bloquear'   => $pode('inscricao.ciclo.bloquear'),
        'encerrar'   => $pode('inscricao.ciclo.encerrar'),
        'status'     => $pode('inscricao.ciclo.status'),
        'crm'        => $pode('inscricao.inscritos.listar'),
        'visualizar' => $pode('inscricao.ciclo.visualizar'),
        'detalhar'   => $pode('inscricao.ciclo.detalhar'),
        'duplicar'   => $pode('inscricao.ciclo.duplicar'),
        'editar'     => $pode('inscricao.ciclo.editar'),
        'construir'  => $pode('inscricao.ciclo.construir'),
        'regras'     => $pode('inscricao.ciclo.regras'),
        'excluir'    => $pode('inscricao.ciclo.excluir'),
    ];
@endphp

<div class="w-full font-sans relative"
     x-data="{ selecionadas: $wire.entangle('selecionadas') }">

    <x-page-header
        title="Ciclos de Inscrições"
        subtitle="Gerenciamento de Semestres e Vagas"
        icon="ph ph-calendar-check"
        badge=""
        :breadcrumbs="$breadcrumbs"
        :metricas="$metricas ?? null">

        <x-slot name="actions">

            {{-- BOTÃO E MODAL: INCORPORAR INSCRIÇÃO (COM X-TELEPORT E Z-[999]) --}}
            @if($perms['incorporar'])
                <div x-data="{ showEmbedInscricao: false }" @keydown.escape.window="showEmbedInscricao = false" class="relative inline-block text-left">
                    <button type="button" @click="showEmbedInscricao = true" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700 dark:hover:bg-gray-700">
                        <i class="ph ph-code text-purpura-600"></i> Incorporar / Link
                    </button>

                    <template x-teleport="body">
                        <div x-show="showEmbedInscricao"
                             x-cloak
                             class="fixed inset-0 z-[999] flex items-center justify-center p-4 font-sans"
                             role="dialog"
                             aria-modal="true"
                             x-transition.opacity>

                            <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-xs" @click="showEmbedInscricao = false"></div>

                            <div class="relative z-10 bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-lg w-full border border-gray-200 dark:border-gray-700 overflow-hidden">
                                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
                                    <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                                        Integrar Inscrição Oficial
                                    </h3>
                                    <button type="button" @click="showEmbedInscricao = false" class="text-gray-400 hover:text-gray-700 dark:hover:text-white p-1 rounded-lg transition">
                                        <i class="ph ph-x text-lg"></i>
                                    </button>
                                </div>

                                <div class="p-6 space-y-4 text-left">
                                    <p class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
                                        O link oficial redireciona o candidato para o <b>Ciclo Regular Ativo</b> automaticamente. Para projetos customizados, copie o link diretamente no ícone da linha do ciclo na tabela.
                                    </p>

                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Código Iframe (Embed)</label>
                                            <button type="button" @click="navigator.clipboard.writeText(document.getElementById('embedCodeInscricaoOficial').value); $dispatch('sucesso', {msg: 'Código Iframe copiado!'});" class="text-xs font-medium text-purpura-600 hover:underline">
                                                Copiar código
                                            </button>
                                        </div>
                                        <textarea id="embedCodeInscricaoOficial" readonly class="w-full text-xs font-mono p-3 bg-gray-50 border border-gray-200 rounded-lg dark:bg-gray-900 dark:border-gray-700 dark:text-gray-300 focus:ring-1 focus:ring-purpura-500" rows="3">&lt;iframe src=&quot;{{ url('/inscricao?embed=true') }}&quot; width=&quot;100%&quot; height=&quot;800&quot; frameborder=&quot;0&quot; style=&quot;border:none; background:transparent;&quot;&gt;&lt;/iframe&gt;</textarea>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Link Público Direto</label>
                                        <input type="text" id="linkPublicoInscricao" readonly value="{{ url('/inscricao') }}" class="w-full text-xs font-mono p-2.5 bg-gray-50 border border-gray-200 rounded-lg dark:bg-gray-900 dark:border-gray-700 dark:text-gray-300">
                                    </div>
                                </div>

                                <div class="px-6 py-3.5 bg-gray-50 dark:bg-gray-900 border-t border-gray-200 dark:border-gray-700 flex justify-between items-center">
                                    <a href="{{ url('/inscricao?modo=teste') }}" target="_blank" class="text-xs font-medium text-amber-700 hover:text-amber-800 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-colors">
                                        <i class="ph ph-flask"></i> Testar em Sandbox ↗
                                    </a>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="showEmbedInscricao = false" class="btn btn--secondary btn--small">
                                            Fechar
                                        </button>
                                        <button type="button" @click="navigator.clipboard.writeText(document.getElementById('linkPublicoInscricao').value); $dispatch('sucesso', {msg: 'Link Público copiado!'}); showEmbedInscricao = false;" class="btn btn--primary btn--small bg-purpura-600 hover:bg-purpura-700 border-none">
                                            <i class="ph ph-copy"></i> Copiar Link
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            @endif

            @if($perms['criar'])
                <a href="{{ route('ciclos.create') }}" wire:navigate class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none">
                    <i class="ph ph-plus"></i> Novo Ciclo
                </a>
            @endif
        </x-slot>
    </x-page-header>

    <x-table
        :headers="$this->headers"
        :registros="$registros"
        :ordenacaoCampo="$ordenacaoCampo"
        :ordenacaoDirecao="$ordenacaoDirecao">

        {{-- CAMPO DE BUSCA INLINE NA TABELA --}}
        <x-slot name="search">
            <div class="relative w-full sm:w-72 shrink-0">
                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" wire:model.live.debounce.500ms="filtroNome" placeholder="Pesquisar por nome do ciclo..." class="w-full pl-9 h-9 bg-white border-gray-200 text-sm rounded-lg focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
            </div>
        </x-slot>

        {{-- FILTROS E AÇÕES EM LOTE --}}
        <x-slot name="filters">
            <div class="w-full flex flex-col gap-4 mt-2">
                <div class="flex flex-wrap items-center gap-2 w-full">
                    <div class="flex items-center h-9 px-2 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shrink-0">
                        <span class="text-[11px] text-gray-400 mr-1.5">Ordenar:</span>
                        <select wire:model.live="ordenacao" class="border-none shadow-none bg-transparent text-xs focus:ring-0 py-0 pl-1 pr-6 text-gray-700 dark:text-gray-200 cursor-pointer font-medium">
                            <option value="recentes">Mais Recentes</option>
                            <option value="mais_inscritos">Mais Inscritos</option>
                            <option value="menos_inscritos">Menos Inscritos</option>
                            <option value="nome_asc">Nome (A-Z)</option>
                            <option value="nome_desc">Nome (Z-A)</option>
                        </select>
                    </div>

                    <div wire:ignore.self x-data="{
                        visible: [],
                        allFilters: ['ano', 'semestre', 'status'],
                        init() {
                            if ($wire.filtro_ano && !this.visible.includes('ano')) this.visible.push('ano');
                            if ($wire.filtro_semestre && !this.visible.includes('semestre')) this.visible.push('semestre');
                            if ($wire.filtro_status !== '' && !this.visible.includes('status')) this.visible.push('status');
                        },
                        add(f) { if(!this.visible.includes(f)) this.visible.push(f); },
                        remove(f) {
                            $wire.set('filtro_' + f, '');
                            this.visible = this.visible.filter(i => i !== f);
                        },
                        get canAddMore() { return this.visible.length < this.allFilters.length; }
                    }" class="flex flex-wrap items-center gap-2">

                        <div x-show="visible.includes('ano')" x-cloak class="flex items-center h-9 px-2 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 shrink-0">
                            <span class="text-[11px] text-gray-400 mr-1">Ano:</span>
                            <select wire:model.live="filtro_ano" class="border-none shadow-none bg-transparent text-xs focus:ring-0 py-0 pl-1 pr-6 text-gray-700 dark:text-gray-200 cursor-pointer font-medium">
                                <option value="">Todos</option>
                                @if(isset($anosDisponiveis))
                                    @foreach($anosDisponiveis as $ano)
                                        <option value="{{ $ano }}">{{ $ano }}</option>
                                    @endforeach
                                @endif
                            </select>
                            <button type="button" @click="remove('ano')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xs"></i></button>
                        </div>

                        <div x-show="visible.includes('semestre')" x-cloak class="flex items-center h-9 px-2 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 shrink-0">
                            <span class="text-[11px] text-gray-400 mr-1">Semestre:</span>
                            <select wire:model.live="filtro_semestre" class="border-none shadow-none bg-transparent text-xs focus:ring-0 py-0 pl-1 pr-6 text-gray-700 dark:text-gray-200 cursor-pointer font-medium">
                                <option value="">Todos</option>
                                <option value="1">1º Semestre</option>
                                <option value="2">2º Semestre</option>
                            </select>
                            <button type="button" @click="remove('semestre')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xs"></i></button>
                        </div>

                        <div x-show="visible.includes('status')" x-cloak class="flex items-center h-9 px-2 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 shrink-0">
                            <span class="text-[11px] text-gray-400 mr-1">Status:</span>
                            <select wire:model.live="filtro_status" class="border-none shadow-none bg-transparent text-xs focus:ring-0 py-0 pl-1 pr-6 text-gray-700 dark:text-gray-200 cursor-pointer font-medium">
                                <option value="">Todos</option>
                                <option value="1">Ativos</option>
                                <option value="0">Inativos</option>
                            </select>
                            <button type="button" @click="remove('status')" class="text-gray-400 hover:text-gray-700"><i class="ph ph-x text-xs"></i></button>
                        </div>

                        <div x-show="canAddMore" x-data="{ open: false }" class="relative shrink-0" x-cloak>
                            <button type="button" @click="open = !open" class="text-xs font-medium text-purpura-600 hover:underline flex items-center gap-1 h-9 px-2">
                                + Adicionar Filtro
                            </button>
                            <div x-show="open" @click.away="open = false" class="absolute left-0 top-full mt-1 w-44 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg z-50 py-1">
                                <button type="button" x-show="!visible.includes('ano')" @click="add('ano'); open = false" class="w-full text-left px-3.5 py-2 text-xs text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2"><i class="ph ph-calendar-blank text-gray-400"></i> Ano</button>
                                <button type="button" x-show="!visible.includes('semestre')" @click="add('semestre'); open = false" class="w-full text-left px-3.5 py-2 text-xs text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2"><i class="ph ph-list-numbers text-gray-400"></i> Semestre</button>
                                <button type="button" x-show="!visible.includes('status')" @click="add('status'); open = false" class="w-full text-left px-3.5 py-2 text-xs text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2"><i class="ph ph-toggle-left text-gray-400"></i> Status</button>
                            </div>
                        </div>

                        <button type="button" x-show="$wire.filtro_ano || $wire.filtro_semestre || $wire.filtro_status !== '' || $wire.filtroNome" x-cloak wire:click="limparFiltros" @click="visible = []" class="text-xs font-medium text-gray-500 hover:text-gray-900 h-9 px-2 transition">
                            Limpar
                        </button>
                    </div>
                </div>

                @if($perms['selecionar'])
                    <div x-show="selecionadas.length > 0" x-cloak class="bg-gray-900 dark:bg-gray-800 border border-gray-800 dark:border-gray-700 p-3 rounded-lg flex flex-col lg:flex-row justify-between items-center gap-4 w-full">
                        <div class="flex items-center shrink-0">
                            <span class="font-medium text-white text-xs"><span x-text="selecionadas.length"></span> ciclo(s) selecionado(s)</span>
                            <button type="button" @click="selecionadas = []" class="ml-4 text-xs text-gray-400 hover:text-white transition">Limpar Seleção</button>
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-2 w-full lg:w-auto">
                            @if($perms['excluir'])
                                <button type="button" class="btn btn--secondary btn--small !text-red-500 !border-red-500 hover:!bg-red-500 hover:!text-white" onclick="confirm('Não implementado')">Deletar Selecionados</button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </x-slot>
        
            @forelse ($registros as $ciclo)
                @php
                    $urlPublicaCiclo = (($ciclo->tipo_ciclo ?? 'regular') === 'customizado' && !empty($ciclo->slug_projeto))
                        ? url('/inscricao/' . $ciclo->slug_projeto)
                        : url('/inscricao');
                    $totalMeta = $ciclo->total_meta ?? 0;
                    $inscritos = $ciclo->inscricoes_count ?? 0;
                    $percentualMeta = $totalMeta > 0 ? round(($inscritos / $totalMeta) * 100, 1) : ($inscritos > 0 ? 100 : 0);
                    $corBarraMeta = $percentualMeta >= 100 ? 'bg-emerald-500' : ($percentualMeta >= 50 ? 'bg-blue-500' : 'bg-purpura-500');

                    $totalVagas = $ciclo->total_vagas ?? 0;
                    $preenchidas = $ciclo->vagas_preenchidas ?? 0;
                    $percentualVagas = $totalVagas > 0 ? round(($preenchidas / $totalVagas) * 100, 1) : 0;
                    $corBarraVagas = $percentualVagas >= 100 ? 'bg-red-500' : ($percentualVagas >= 80 ? 'bg-orange-500' : 'bg-emerald-500');
                @endphp
                <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-gray-800/40" wire:key="linha-ciclo-{{ $ciclo->id }}">

                    <td class="px-4 py-2 text-center whitespace-nowrap w-10">
                        @if($perms['selecionar'])
                            <input type="checkbox" x-model="selecionadas" value="{{ $ciclo->id }}" class="rounded text-purpura-600 border-gray-300 w-4 h-4 cursor-pointer" wire:key="checkbox-lista-{{ $ciclo->id }}">
                        @endif
                    </td>

                    <td class="px-4 py-2 whitespace-nowrap text-xs font-mono text-gray-400">#{{ str_pad($ciclo->id, 3, '0', STR_PAD_LEFT) }}</td>

                    <td class="px-4 py-2 whitespace-nowrap min-w-[220px]">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-gray-900 text-sm dark:text-white">{{ $ciclo->nome }}</span>
                            @if(($ciclo->tipo_ciclo ?? 'regular') === 'customizado')
                                <span class="px-1.5 py-0.5 text-[10px] font-medium uppercase bg-gray-100 text-gray-700 border border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700 rounded" title="URL: /inscricao/{{ $ciclo->slug_projeto }}">
                                    Projeto
                                </span>
                            @endif
                        </div>
                        <div class="text-xs text-gray-500 flex items-center gap-1.5 mt-0.5">
                            <span>Ano {{ $ciclo->ano }} • {{ $ciclo->semestre }}º Sem.</span>
                            <span class="text-purpura-600 dark:text-purpura-400 font-medium">• {{ $ciclo->fase_atual_nome }}</span>
                        </div>
                    </td>

                    {{-- Em Edição --}}
                    <td class="px-4 py-2 whitespace-nowrap text-center">
                        <x-editing-lock-badge
                            :id="$ciclo->id"
                            :tipos="[
                                'ciclo_dados'  => 'Ciclo',
                                'ciclo'        => 'Formulário',
                                'ciclo_regras' => 'Regras',
                            ]" />
                    </td>

                    {{-- Abertura --}}
                    <td class="px-4 py-2 whitespace-nowrap text-xs text-gray-600 dark:text-gray-300">
                        {{ $ciclo->data_inicio->format('d/m/Y H:i') }}
                    </td>

                    {{-- Encerramento --}}
                    <td class="px-4 py-2 whitespace-nowrap text-xs text-gray-600 dark:text-gray-300">
                        {{ $ciclo->data_fim->format('d/m/Y H:i') }}
                    </td>

                    {{-- Captação (Meta) --}}
                    <td class="px-4 py-2 whitespace-nowrap">
                        <div class="flex flex-col items-center justify-center w-full min-w-[120px]">
                            <div class="flex justify-between w-full text-[10px] font-medium mb-1">
                                <span class="text-gray-500">{{ $inscritos }} captados</span>
                                <span class="text-gray-700 dark:text-gray-300">{{ $totalMeta }} meta</span>
                            </div>
                            <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden flex">
                                <div class="{{ $corBarraMeta }} h-1.5 rounded-full transition-all duration-500" style="width: {{ min($percentualMeta, 100) }}%"></div>
                            </div>
                        </div>
                    </td>

                    {{-- Ocupação (Vagas) --}}
                    <td class="px-4 py-2 whitespace-nowrap">
                        <div class="flex flex-col items-center justify-center w-full min-w-[120px]">
                            <div class="flex justify-between w-full text-[10px] font-medium mb-1">
                                <span class="text-gray-500">{{ $preenchidas }} ocup.</span>
                                <span class="text-gray-700 dark:text-gray-300">{{ $totalVagas }} vagas</span>
                            </div>
                            <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden flex">
                                <div class="{{ $corBarraVagas }} h-1.5 rounded-full transition-all duration-500" style="width: {{ min($percentualVagas, 100) }}%"></div>
                            </div>
                        </div>
                    </td>

                    {{-- Bloqueio --}}
                    <td class="px-4 py-2 whitespace-nowrap text-center">
                        <div class="inline-flex items-center justify-center gap-1.5">
                            @if($perms['bloquear'])
                                <button type="button" wire:click="toggleBloqueio({{ $ciclo->id }})" class="p-1.5 rounded border transition-colors {{ $ciclo->bloqueado ? 'bg-red-50 text-red-600 border-red-200 hover:bg-red-100 dark:bg-red-900/30 dark:border-red-800 dark:text-red-400' : 'bg-white text-gray-400 border-gray-200 hover:text-gray-700 dark:bg-gray-800 dark:border-gray-700' }}" title="{{ $ciclo->bloqueado ? 'Inscrições Congeladas (Clique para desbloquear inscrições)' : 'Inscrições Liberadas (Clique para congelar inscrições)' }}">
                                    <i class="text-base ph {{ $ciclo->bloqueado ? 'ph-lock-key' : 'ph-lock-key-open' }}"></i>
                                </button>
                            @else
                                <span class="p-1.5 rounded border {{ $ciclo->bloqueado ? 'bg-red-50 text-red-600 border-red-200 dark:bg-red-900/30 dark:border-red-800 dark:text-red-400' : 'bg-gray-50 text-gray-400 border-gray-200 dark:bg-gray-800 dark:border-gray-700' }}" title="{{ $ciclo->bloqueado ? 'Inscrições Congeladas' : 'Inscrições Liberadas' }}">
                                    <i class="text-base ph {{ $ciclo->bloqueado ? 'ph-lock-key' : 'ph-lock-key-open' }}"></i>
                                </span>
                            @endif

                            @if($perms['encerrar'])
                                <button type="button" wire:click="toggleEncerrado({{ $ciclo->id }})" class="px-2 py-1 rounded border text-[10px] font-bold uppercase transition-colors flex items-center gap-1 {{ $ciclo->encerrado ? 'bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-300' : 'bg-white text-gray-400 border-gray-200 hover:text-gray-700 dark:bg-gray-800 dark:border-gray-700' }}" title="{{ $ciclo->encerrado ? 'Ciclo Encerrado: Edição do Ciclo/Formulário bloqueada (Inscrições liberadas). Clique para reabrir.' : 'Clique para Encerrar a edição do Ciclo/Formulário (mantendo inscrições editáveis)' }}">
                                    <i class="text-xs ph-fill {{ $ciclo->encerrado ? 'ph-archive' : 'ph-pencil-slash' }}"></i>
                                </button>
                            @else
                                <span class="px-2 py-1 rounded border text-[10px] font-bold uppercase flex items-center gap-1 {{ $ciclo->encerrado ? 'bg-amber-50 text-amber-800 border-amber-300 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-300' : 'bg-gray-50 text-gray-400 border-gray-200 dark:bg-gray-800 dark:border-gray-700' }}">
                                    <i class="text-xs ph-fill {{ $ciclo->encerrado ? 'ph-archive' : 'ph-pencil-slash' }}"></i>
                                </span>
                            @endif
                        </div>
                    </td>

                    {{-- Status --}}
                    <td class="px-4 py-2 whitespace-nowrap">
                        @if($perms['status'])
                            <div class="flex items-center gap-2">
                                <x-toggle :status="$ciclo->status" action="toggleStatus({{ $ciclo->id }})" />
                                <span class="text-[11px] font-medium {{ $ciclo->status ? 'text-gray-700 dark:text-gray-200' : 'text-gray-400' }}">{{ $ciclo->status ? 'Ativo' : 'Inativo' }}</span>
                            </div>
                        @else
                            <span class="px-2 py-0.5 text-[11px] font-medium rounded border {{ $ciclo->status ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-50 text-gray-500 border-gray-200' }}">{{ $ciclo->status ? 'Ativo' : 'Inativo' }}</span>
                        @endif
                    </td>

                    {{-- Ações --}}
                    <td class="px-4 py-2 whitespace-nowrap text-right">
                        <div class="flex items-center justify-end gap-1">
                            @if($perms['incorporar'])
                                <button type="button"
                                        x-data="{ copiado: false }"
                                        @click="
                                            let code = `<iframe src='{{ $urlPublicaCiclo }}?embed=true' width='100%' height='800' frameborder='0' style='border:none; border-radius: 8px;'></iframe>`;
                                            navigator.clipboard.writeText(code);
                                            copiado = true;
                                            setTimeout(() => copiado = false, 2000);
                                        "
                                        class="p-1.5 transition-colors rounded relative"
                                        :class="copiado ? 'text-emerald-600 bg-emerald-50' : 'text-gray-400 hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800'"
                                        title="Copiar Código de Incorporação (Iframe) - {{ $urlPublicaCiclo }}">
                                    <i class="text-base ph" :class="copiado ? 'ph-check-circle' : 'ph-code'"></i>
                                </button>
                            @endif

                            @if($perms['crm'])
                                <a href="{{ route('ciclos.crm', $ciclo->id) }}" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Ver CRM"><i class="text-base ph ph-kanban"></i></a>
                            @endif

                            @if($perms['visualizar'])
                                <button type="button" wire:click="showQuickView({{ $ciclo->id }})" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Visualização Rápida"><i class="text-base ph ph-info"></i></button>
                            @endif

                            <a href="{{ $urlPublicaCiclo . '?modo=teste&ciclo_id=' . $ciclo->id }}" target="_blank" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Testar Formulário em Sandbox">
                                <i class="text-base ph ph-flask"></i>
                            </a>

                            <a href="{{ $urlPublicaCiclo . '?preview=true&ciclo_id=' . $ciclo->id }}" target="_blank" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Pré-visualizar Formulário de Inscrição">
                                <i class="text-base ph ph-arrow-square-out"></i>
                            </a>

                            @if($perms['detalhar'])
                                <a href="{{ route('ciclos.show', $ciclo->id) }}" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Ver Detalhes"><i class="text-base ph ph-eye"></i></a>
                            @endif

                            @if($perms['duplicar'])
                                <button type="button" wire:click="duplicar({{ $ciclo->id }})" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Duplicar"><i class="text-base ph ph-copy"></i></button>
                            @endif

                            @if($perms['editar'])
                                <a href="{{ route('ciclos.edit', $ciclo->id) }}" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Editar Completo"><i class="text-base ph ph-pencil-simple"></i></a>
                            @endif

                            @if($perms['construir'])
                                <a href="{{ route('construtor.campos', ['tipo' => 'ciclo', 'id' => $ciclo->id]) }}" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Construtor Formulário Público"><i class="text-base ph ph-list-dashes"></i></a>
                            @endif

                            @if($perms['regras'])
                                <a href="{{ route('ciclos.regras', $ciclo->id) }}" class="p-1.5 text-gray-400 transition-colors rounded hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-800" title="Regras de Pontuação"><i class="text-base ph ph-star"></i></a>
                            @endif

                            @if($perms['excluir'])
                                <button type="button" wire:click="delete({{ $ciclo->id }})" class="p-1.5 text-gray-400 transition-colors rounded hover:text-red-600 hover:bg-red-50 dark:hover:bg-gray-800" title="Excluir" onclick="confirm('Excluir permanentemente?') || event.stopImmediatePropagation()"><i class="text-base ph ph-trash"></i></button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400 text-sm">
                        Nenhum ciclo encontrado.
                    </td>
                </tr>
            @endforelse

    </x-table>
</div>