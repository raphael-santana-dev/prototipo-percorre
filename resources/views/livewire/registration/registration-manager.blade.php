@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'incorporar'             => $pode('inscricao.ciclo.incorporar'),
        'visualizar_ciclo'       => $pode('inscricao.ciclo.visualizar'),
        'exportar'               => $pode('inscricao.inscritos.exportar'),
        'criar'                  => $pode('inscricao.inscritos.criar'),
        'selecionar'             => $pode('inscricao.inscritos.selecionar'),
        'legado'                 => $pode('inscricao.inscritos.legado'),
        'criar_acesso'           => $pode('inscricao.inscritos.criar_acesso'),
        'status'                 => $pode('inscricao.inscritos.status'),
        'avancar'                => $pode('inscricao.inscritos.avancar'),
        'editar'                 => $pode('inscricao.inscritos.editar'),
        'visualizar_laudo'       => $pode('inscricao.inscritos.visualizar_laudo'),
        'registrar_contato'      => $pode('inscricao.inscritos.registrar_contato'),
        'matricular'             => $pode('inscricao.inscritos.matricular'),
        'visualizar_comunicados' => $pode('inscricao.inscritos.visualizar_comunicados'),
        'retomar'                => $pode('inscricao.inscritos.retomar'),
        'enviar_docs'            => $pode('inscricao.inscritos.enviar_docs'),
        'validar_docs'           => $pode('inscricao.inscritos.validar_docs'),
        'baixar_fichar'          => $pode('inscricao.inscritos.baixar_fichar'),
        'visualizar'             => $pode('inscricao.inscritos.visualizar'),
        'detalhar'               => $pode('inscricao.inscritos.detalhar'),
        'comunicar_retomada'     => $pode('inscricao.inscritos.comunicar_retomada'),
        'comunicar'              => $pode('inscricao.inscritos.comunicar'),
        'excluir'                => $pode('inscricao.inscritos.excluir'),
    ];
@endphp

<div class="w-full relative"
     x-data="{
        selecionadas: $wire.entangle('selecionadas'),
        loteAberto: $wire.entangle('modalLoteAberto'),
        selecaoAberto: $wire.entangle('modalSelecaoAvancadaAberto'),
        antiSpamAberto: $wire.entangle('modalAntiSpamAberto'),
        moverCicloAberto: $wire.entangle('modalMoverCicloAberto'),
        togglePagina(marcar, idsPagina) {
            if (marcar) {
                this.selecionadas = Array.from(new Set([...this.selecionadas.map(String), ...idsPagina.map(String)]));
            } else {
                const remover = new Set(idsPagina.map(String));
                this.selecionadas = this.selecionadas.filter(id => !remover.has(String(id)));
            }
        }
     }"
     x-effect="document.body.classList.toggle('overflow-hidden', loteAberto || selecaoAberto || antiSpamAberto || moverCicloAberto)"> 
    
    <x-page-header 
        title="Gestão de Inscrições" 
        subtitle="Controlo e Triagem de Candidatos"
        :breadcrumbs="null" 
        :metricas="$metricas ?? null">

        <x-slot name="actions">
            
            {{-- BOTÃO E MODAL: INCORPORAR INSCRIÇÃO --}}
            @if($pode('inscricao.ciclo.incorporar'))
            <div x-data="{ showEmbedInscricao: false }" class="relative inline-block text-left">
                <button @click="showEmbedInscricao = true" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700 dark:hover:bg-gray-700">
                    <i class="ph-bold ph-code text-purpura-600"></i> Incorporar / Link
                </button>

                <!-- MODAL EMBED ALPINE -->
                <div x-show="showEmbedInscricao" x-cloak class="fixed inset-0 z-[150] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4" x-transition.opacity>
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-2xl max-w-lg w-full" @click.away="showEmbedInscricao = false" x-transition>
                        
                        @php
                            $cicloModalRef = $cicloAtualModel;
                            $urlInscricaoModal = ($cicloModalRef && ($cicloModalRef->tipo_ciclo ?? 'regular') === 'customizado' && !empty($cicloModalRef->slug_projeto))
                                ? url('/inscricao/' . $cicloModalRef->slug_projeto)
                                : url('/inscricao');
                        @endphp

                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <i class="ph-fill ph-code text-purpura-600"></i> Integrar Inscrição Oficial
                            </h3>
                            <button @click="showEmbedInscricao = false" class="text-gray-400 hover:text-red-500 transition-colors"><i class="ph-bold ph-x text-xl"></i></button>
                        </div>
                        
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4 text-left whitespace-normal">
                            O link oficial redireciona o candidato para o <b>Ciclo Regular Ativo</b> de forma automática. Para projetos customizados, selecione o ciclo no filtro e este link será atualizado.
                        </p>
                        
                        <div class="space-y-4 text-left">
                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 uppercase tracking-widest mb-1">Código Iframe (Embed)</label>
                                <textarea id="embedCodeInscricaoOficial" readonly class="w-full text-xs font-mono p-3 bg-gray-50 border border-gray-200 rounded-lg dark:bg-gray-900 dark:border-gray-700 dark:text-gray-300 focus:ring-purpura-500 focus:border-purpura-500" rows="3">&lt;iframe src=&quot;{{ $urlInscricaoModal }}?embed=true&quot; width=&quot;100%&quot; height=&quot;800&quot; frameborder=&quot;0&quot; style=&quot;border:none; background:transparent;&quot;&gt;&lt;/iframe&gt;</textarea>
                                <div class="flex justify-end mt-1">
                                    <button @click="navigator.clipboard.writeText(document.getElementById('embedCodeInscricaoOficial').value); $dispatch('sucesso', {msg: 'Código Iframe copiado!'});" class="text-xs font-bold text-purpura-600 hover:text-purpura-800 dark:text-purpura-400 transition-colors">
                                        Copiar Iframe
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 uppercase tracking-widest mb-1">Link Público Direto</label>
                                <input type="text" id="linkPublicoInscricao" readonly value="{{ $urlInscricaoModal }}" class="w-full text-sm p-2.5 bg-gray-50 border border-gray-200 rounded-lg dark:bg-gray-900 dark:border-gray-700 dark:text-gray-300 focus:ring-purpura-500 focus:border-purpura-500">
                            </div>
                        </div>
                        
                        <div class="mt-6 flex justify-between items-center border-t border-gray-100 dark:border-gray-700 pt-5">
                            @if($pode('inscricao.ciclo.visualizar') || $pode('inscricao.inscritos.criar'))
                                <a href="{{ $urlInscricaoModal }}?modo=teste" target="_blank" class="text-xs font-bold text-amber-700 hover:text-amber-800 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg flex items-center gap-1.5 transition-colors">
                                    <i class="ph-fill ph-flask"></i> Testar (Sandbox) <i class="ph-bold ph-arrow-up-right"></i>
                                </a>
                            @else
                                <span></span>
                            @endif
                            <button @click="navigator.clipboard.writeText(document.getElementById('linkPublicoInscricao').value); $dispatch('sucesso', {msg: 'Link Público copiado!'}); showEmbedInscricao = false;" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none shadow-sm">
                                <i class="ph-bold ph-copy"></i> Copiar Link
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            @endif
            
            @if($perms['exportar'])
                <div x-data="{ openExport: false }" class="relative inline-block text-left">
                    <button @click="openExport = !openExport" @click.away="openExport = false" class="btn btn--secondary btn--medium bg-white">
                        <i class="ph-bold ph-export text-purpura-600"></i>
                        <span>Exportar <span x-show="selecionadas.length > 0" x-text="'(' + selecionadas.length + ')'"></span></span>
                    </button>
                    <div x-show="openExport" x-cloak class="absolute right-0 w-56 mt-2 origin-top-right bg-white border border-gray-200 divide-y divide-gray-100 rounded-lg shadow-xl z-50 dark:bg-gray-800 dark:border-gray-700">
                        <div class="py-1">
                            <button wire:click="solicitarExportacao('csv')" @click="openExport = false" class="flex items-center w-full px-4 py-2 text-xs text-gray-700 hover:bg-gray-50 font-bold text-left gap-2 dark:text-gray-300 dark:hover:bg-gray-700">
                                <i class="ph-fill ph-file-csv text-lg text-purpura-500"></i>
                                <span>CSV (.csv) — <span x-text="selecionadas.length > 0 ? selecionadas.length + ' Selecionadas' : 'Todas Filtradas'"></span></span>
                            </button>
                            <button wire:click="solicitarExportacao('xlsx')" @click="openExport = false" class="flex items-center w-full px-4 py-2 text-xs text-gray-700 hover:bg-gray-50 font-bold text-left gap-2 dark:text-gray-300 dark:hover:bg-gray-700">
                                <i class="ph-fill ph-file-xls text-lg text-emerald-500"></i>
                                <span>Excel (.xlsx) — <span x-text="selecionadas.length > 0 ? selecionadas.length + ' Selecionadas' : 'Todas Filtradas'"></span></span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            @if($pode('inscricao.inscritos.criar'))
                <button wire:click="abrirModal" class="btn btn--primary btn--medium bg-blue-600 hover:bg-blue-700 border-none shadow-none">
                    Novo Registo
                </button>
            @endif
        </x-slot>
    </x-page-header>

    {{-- LAYOUT LADO A LADO: SIDEBAR DE FILTROS À ESQUERDA + TABELA À DIREITA --}}
    <div class="flex flex-col lg:flex-row gap-5 items-start w-full mt-2">
        
        {{-- SIDEBAR ESQUERDA DE FILTROS DINÂMICOS --}}
        <x-dynamic-filter 
            mode="sidebar" 
            :schema="$this->esquemaFiltros" 
            :filtrosAtivos="$filtrosAvancados" />

        {{-- COLUNA PRINCIPAL DA LISTAGEM --}}
        <div class="flex-1 min-w-0 w-full">
            <x-table
                :headers="$this->headers"
                :registros="$registros"
                :ordenacaoCampo="$ordenacaoCampo"
                :ordenacaoDirecao="$ordenacaoDirecao"
                :permiteGrid="$permiteGrid"
                :modoExibicao="$modoExibicao">

                {{-- CAMPO DE BUSCA INLINE NA TABELA --}}
                <x-slot name="search">
                    <div class="relative w-full">
                        <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-lg"></i>
                        <input type="text" wire:model.live.debounce.500ms="filtroNome" placeholder="Nome, E-mail ou CPF" class="w-full pl-9 h-9 bg-white border-gray-200 text-sm rounded-lg focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500 shadow-sm transition-colors dark:bg-gray-800 dark:border-gray-700">
                    </div>
                </x-slot>

                <x-slot name="filters">
                    <div class="w-full flex flex-col gap-3">
                        
                        {{-- LINHA 1: Seletor de Ciclo Fixo + Botão Mostrar/Ocultar Sidebar + Chips Ativos --}}
                        <div class="flex flex-wrap items-center gap-2">
                            @php
                                $cicloSelecionadoObj = $cicloAtualModel;
                            @endphp

                            <div class="flex items-center h-9 px-1.5 rounded-lg border border-indigo-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm shrink-0 gap-1.5">
                                <span class="pl-1.5 text-[10px] font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Ciclo</span>
                                <select wire:model.live="filtroCiclo" class="border-none shadow-none bg-transparent text-sm focus:ring-0 py-0 pl-1 pr-7 text-gray-800 dark:text-gray-200 cursor-pointer font-medium max-w-[160px] truncate">
                                    <option value="">Qualquer Ciclo</option>
                                    @foreach($ciclosDb as $id => $nome) 
                                        <option value="{{ $id }}">{{ $nome }}</option> 
                                    @endforeach
                                </select>

                                @if($cicloSelecionadoObj)
                                    @if($cicloSelecionadoObj->status && $cicloSelecionadoObj->data_inicio <= now() && $cicloSelecionadoObj->data_fim >= now())
                                        <span class="hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300" title="Ciclo com inscrições abertas e vigentes">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Ativo
                                        </span>
                                    @else
                                        <span class="hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" title="Exibindo último ciclo registado">
                                            Histórico
                                        </span>
                                    @endif
                                @endif
                            </div>

                            <div class="flex-1 min-w-[200px]">
                                <x-dynamic-filter-chips 
                                    :chips="$this->obterChipsAtivos($this->esquemaFiltros)" 
                                    :showToggleSidebar="true" 
                                    :painelAberto="$painelFiltrosAberto" />
                            </div>
                        </div>

                        {{-- LINHA 2: Área de Ações em Lote e Quick Select --}}
                        @if($perms['selecionar'])
                            <div class="flex flex-wrap items-center gap-3 text-sm mt-1">
                                <label class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-700 dark:text-gray-300 cursor-pointer mr-2">
                                    <input type="checkbox"
                                           @change="togglePagina($event.target.checked, @js($idsPaginaStrings))"
                                           :checked="@js($idsPaginaStrings).length > 0 && @js($idsPaginaStrings).every(id => selecionadas.map(String).includes(id))"
                                           class="rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                                    <span>Selecionar Página</span>
                                </label>
                                <span class="text-[10px] font-bold text-gray-500 uppercase tracking-widest">Seleção Rápida:</span>
                                <button wire:click="selecionarTop(10)" class="text-purpura-600 font-bold hover:underline">Top 10</button> &middot;
                                <button wire:click="selecionarTop(50)" class="text-purpura-600 font-bold hover:underline">Top 50</button> &middot;
                                <button wire:click="selecionarTop(100)" class="text-purpura-600 font-bold hover:underline">Top 100</button> &middot;
                                <button type="button" wire:click="abrirModalSelecaoAvancada" class="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 font-bold hover:underline">
                                    <i class="ph-bold ph-faders"></i> Seleção Inteligente
                                </button>
                                <button type="button" x-show="selecionadas.length > 0" x-cloak @click="selecionadas = []" class="text-gray-400 font-bold hover:text-red-500 hover:underline ml-2">
                                    Desmarcar Todos (<span x-text="selecionadas.length"></span>)
                                </button>
                            </div>

                            <div x-show="selecionadas.length > 0" x-cloak class="bg-gray-900 dark:bg-gray-800 border border-gray-800 dark:border-gray-700 p-3 rounded-lg flex flex-col lg:flex-row justify-between items-center gap-4 shadow-sm w-full transition-all mt-1">
                                <div class="flex items-center shrink-0">
                                    <span class="font-medium text-white text-sm"><span x-text="selecionadas.length"></span> inscrições selecionadas</span>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($pode('inscricao.inscritos.exportar'))
                                        <button type="button" wire:click="solicitarExportacao('xlsx')" class="btn btn--ondark btn--small !bg-emerald-600 hover:!bg-emerald-700 border-none" title="Exportar Selecionadas para Excel">
                                            <i class="ph-bold ph-file-xls"></i> Excel
                                        </button>
                                        <button type="button" wire:click="solicitarExportacao('csv')" class="btn btn--ondark btn--small !bg-blue-600 hover:!bg-blue-700 border-none" title="Exportar Selecionadas para CSV">
                                            <i class="ph-bold ph-file-csv"></i> CSV
                                        </button>
                                        <div class="h-5 w-px bg-gray-700 mx-1"></div>
                                    @endif

                                    @if($pode('inscricao.inscritos.legado'))
                                        <button type="button"
                                                wire:click="definirLegadoEmLote(true)"
                                                wire:confirm="Marcar as inscrições selecionadas como Legado (somente visualização)?"
                                                class="btn btn--ondark btn--small !bg-amber-600 hover:!bg-amber-700 border-none"
                                                title="Definir selecionadas como Legado (Somente Leitura)">
                                            <i class="ph-fill ph-archive"></i> Marcar Legado
                                        </button>

                                        <button type="button"
                                                wire:click="definirLegadoEmLote(false)"
                                                wire:confirm="Remover a trava de Legado das inscrições selecionadas?"
                                                class="btn btn--ondark btn--small border-gray-600 hover:bg-gray-700"
                                                title="Desmarcar Legado e liberar edição">
                                            <i class="ph-bold ph-lock-key-open"></i> Remover Legado
                                        </button>
                                        <div class="h-5 w-px bg-gray-700 mx-1"></div>
                                    @endif

                                    @if($pode('inscricao.inscritos.criar_acesso'))
                                        <button type="button"
                                                wire:click="criarAcessosEmLote"
                                                wire:confirm="Criar/ativar o acesso ao Portal do Estudante para as inscrições selecionadas?"
                                                class="btn btn--ondark btn--small !bg-purpura-600 hover:!bg-purpura-700 border-none"
                                                title="Criar acesso ao Portal do Estudante em lote">
                                            <i class="ph-bold ph-user-plus"></i> Criar Acessos
                                        </button>
                                    @endif
                                </div>
                                
                                @if($cicloBloqueado)
                                    @if($pode('inscricao.inscritos.status'))
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-amber-300 font-bold flex items-center gap-1 mr-2">
                                                <i class="ph-bold ph-lock-key"></i> Ciclo Bloqueado
                                            </span>
                                            <button wire:click="abrirModalSolicitacao" class="btn btn--primary btn--small bg-amber-600 hover:bg-amber-700 border-none shadow-sm flex items-center gap-1.5">
                                                <i class="ph-bold ph-paper-plane-tilt"></i> Solicitar Alteração
                                            </button>
                                        </div>
                                    @endif
                                @else
                                    @if($pode('inscricao.inscritos.status'))
                                        <div class="flex items-center gap-2 w-full sm:w-auto">
                                            <select wire:model="novoStatusId" class="w-full sm:w-auto h-9 !py-0 text-sm border-transparent bg-gray-800 text-white focus:ring-1 focus:ring-white rounded-lg">
                                                <option value="">Alterar status para...</option>
                                                @foreach($statusInscricoesDb as $id => $nome)
                                                    <option value="{{ $id }}">{{ $nome }}</option>
                                                @endforeach
                                            </select>
                                            <button wire:click="salvarStatusEmLote" class="btn btn--primary btn--small bg-blue-600 hover:bg-blue-700 border-none">Aplicar</button>
                                        </div>
                                    @endif
                                    
                                    @if($pode('inscricao.inscritos.avancar'))
                                        <button wire:click="avancarSelecionadas" class="btn btn--ondark btn--small">
                                            Avançar Etapa <i class="ph-bold ph-arrow-right"></i>
                                        </button>
                                    @endif

                                    @if($pode('inscricao.inscritos.editar'))
                                        <button wire:click="abrirModalMoverCiclo" class="btn btn--ondark btn--small border-transparent hover:bg-gray-800 px-3" title="Mover para outro Ciclo">
                                            Alterar ciclo <i class="ph-bold ph-calendar text-lg"></i>
                                        </button>
                                    @endif
                                    
                                    @if($perms['status'])
                                        <button wire:click="abrirModalLote" class="btn btn--ondark btn--small border-transparent hover:bg-gray-800 px-3" title="Visualizar Lote">
                                            <i class="ph-bold ph-list-dashes text-lg"></i>
                                        </button>
                                    @endif
                                @endif
                            </div>
                        @endif

                    </div>
                </x-slot>

                @if($modoExibicao !== 'grid')
                    @forelse($registros as $inscricao)
                        <tr wire:key="linha-inscricao-{{ $inscricao->id }}" class="bg-white hover:bg-gray-50 dark:bg-gray-900 dark:hover:bg-gray-800/50 transition-colors">

                            <td class="px-4 py-1.5 text-center whitespace-nowrap w-12">
                                @if($perms['selecionar'])
                                    <input type="checkbox" x-model="selecionadas" value="{{ $inscricao->id }}" wire:key="checkbox-lista-{{ $inscricao->id }}">
                                @endif
                            </td>

                            <td class="px-4 py-1.5 whitespace-nowrap min-w-[200px]">
                                @php
                                    $partesNome = preg_split('/\s+/', trim((string) $inscricao->nome)) ?: ['?'];
                                    $iniciais   = mb_strtoupper(mb_substr($partesNome[0] ?? '', 0, 1) . (count($partesNome) > 1 ? mb_substr(end($partesNome), 0, 1) : ''));
                                @endphp
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 hidden sm:flex items-center justify-center text-xs font-bold shrink-0 select-none">
                                        {{ $iniciais }}
                                    </div>
                                    <div class="flex flex-col">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-bold text-gray-900 text-[13px] leading-tight dark:text-white truncate max-w-[185px]" title="{{ $inscricao->nome }}">{{ $inscricao->nome }}</span>
                                            @if($inscricao->legado)
                                                <i class="ph-fill ph-lock-key text-amber-500 text-xs shrink-0" title="Registro Legado (Somente Visualização)"></i>
                                            @endif
                                        </div>
                                        <span class="text-xs text-gray-500 leading-tight truncate max-w-[200px]">{{ $inscricao->email ?? $inscricao->cpf }}</span>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                @if($perms['legado'])
                                    <div class="inline-flex items-center justify-center gap-1.5" title="{{ $inscricao->legado ? 'Registro Legado: clique para liberar edição' : 'Clique para marcar como Legado (somente leitura)' }}">
                                        <x-toggle :status="(bool) $inscricao->legado" action="toggleLegado({{ $inscricao->id }})" />
                                        @if($inscricao->legado)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-extrabold uppercase bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/40 dark:text-amber-300 dark:border-amber-800">
                                                Legado
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    @if($inscricao->legado)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/40 dark:text-amber-300 dark:border-amber-800">
                                            <i class="ph-fill ph-archive text-xs"></i> Legado
                                        </span>
                                    @else
                                        <span class="text-xs text-gray-300 dark:text-gray-600">-</span>
                                    @endif
                                @endif
                            </td>

                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                @php
                                    $isPcd       = in_array(strtolower((string) ($inscricao->possui_deficiencia ?? 'nao')), ['sim', '1', 'true', 's'], true);
                                    $temLaudoPcd = (bool) ($inscricao->tem_laudo_pcd ?? false);
                                @endphp
                                @if($isPcd)
                                    @if($temLaudoPcd && $perms['visualizar_laudo'])
                                        <button type="button"
                                                wire:click.stop="abrirModalLaudoPcd({{ $inscricao->id }})"
                                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-300 hover:bg-indigo-100 hover:border-indigo-400 dark:bg-indigo-900/40 dark:text-indigo-300 dark:border-indigo-700 transition cursor-pointer shadow-2xs"
                                                title="PcD ({{ $inscricao->natureza_deficiencia ?: 'Deficiência declarada' }}) — Clique para visualizar ou baixar o Laudo Médico">
                                            <i class="ph-fill ph-wheelchair text-xs"></i>
                                            <span>Sim</span>
                                            <i class="ph-bold ph-file-text text-xs text-purpura-600 dark:text-purpura-400 ml-0.5"></i>
                                        </button>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-900/40 dark:text-indigo-300 dark:border-indigo-800"
                                              title="PcD: {{ $inscricao->natureza_deficiencia ?: 'Deficiência declarada' }}">
                                            <i class="ph-fill ph-wheelchair text-xs"></i> Sim
                                        </span>
                                    @endif
                                @else
                                    <span class="text-xs text-gray-300 dark:text-gray-600">-</span>
                                @endif
                            </td>

                            {{-- COLUNA DE FLAGS DE CONTATO: E-MAIL, WHATSAPP E TELEFONE --}}
                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                @php
                                    $cMap      = $contatosResumoMap[$inscricao->id] ?? [];
                                    $qtdEmail  = $cMap['email']['total'] ?? 0;
                                    $temEmail  = $qtdEmail > 0;
                                    $respEmail = $cMap['email']['teve_resposta'] ?? false;

                                    $qtdWpp    = $cMap['whatsapp']['total'] ?? 0;
                                    $temWpp    = $qtdWpp > 0;
                                    $respWpp   = $cMap['whatsapp']['teve_resposta'] ?? false;

                                    $qtdTel    = $cMap['telefone']['total'] ?? 0;
                                    $temTel    = $qtdTel > 0;
                                    $respTel   = $cMap['telefone']['teve_resposta'] ?? false;
                                    $podeRegistrarContato = $perms['registrar_contato'];
                                @endphp
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <button type="button"
                                            @if($podeRegistrarContato) wire:click="abrirModalContato({{ $inscricao->id }}, 'email')" @else disabled @endif
                                            class="relative w-7 h-7 rounded-lg flex items-center justify-center border transition-all shadow-2xs {{ $temEmail ? 'bg-blue-600 text-white border-blue-700' : 'bg-gray-50 text-gray-400 border-gray-200 dark:bg-gray-800 dark:border-gray-700' }} {{ $podeRegistrarContato ? ($temEmail ? 'hover:bg-blue-700' : 'hover:text-blue-600 hover:border-blue-300') : 'cursor-default opacity-80' }}"
                                            title="{{ $temEmail ? 'E-mail: ' . $qtdEmail . ' tentativa(s) registrada(s)' . ($respEmail ? ' (Respondido)' : '') : 'Contato por E-mail' }}">
                                        <i class="{{ $temEmail ? 'ph-fill' : 'ph-bold' }} ph-envelope-simple text-sm"></i>
                                        @if($respEmail)
                                            <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-emerald-400 ring-2 ring-white dark:ring-gray-900"></span>
                                        @endif
                                    </button>

                                    <button type="button"
                                            @if($podeRegistrarContato) wire:click="abrirModalContato({{ $inscricao->id }}, 'whatsapp')" @else disabled @endif
                                            class="relative w-7 h-7 rounded-lg flex items-center justify-center border transition-all shadow-2xs {{ $temWpp ? 'bg-emerald-600 text-white border-emerald-700' : 'bg-gray-50 text-gray-400 border-gray-200 dark:bg-gray-800 dark:border-gray-700' }} {{ $podeRegistrarContato ? ($temWpp ? 'hover:bg-emerald-700' : 'hover:text-emerald-600 hover:border-emerald-300') : 'cursor-default opacity-80' }}"
                                            title="{{ $temWpp ? 'WhatsApp: ' . $qtdWpp . ' tentativa(s) registrada(s)' . ($respWpp ? ' (Respondido)' : '') : 'Contato por WhatsApp' }}">
                                        <i class="{{ $temWpp ? 'ph-fill' : 'ph-bold' }} ph-whatsapp-logo text-sm"></i>
                                        @if($respWpp)
                                            <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-amber-400 ring-2 ring-white dark:ring-gray-900"></span>
                                        @endif
                                    </button>

                                    <button type="button"
                                            @if($podeRegistrarContato) wire:click="abrirModalContato({{ $inscricao->id }}, 'telefone')" @else disabled @endif
                                            class="relative w-7 h-7 rounded-lg flex items-center justify-center border transition-all shadow-2xs {{ $temTel ? 'bg-purpura-600 text-white border-purpura-700' : 'bg-gray-50 text-gray-400 border-gray-200 dark:bg-gray-800 dark:border-gray-700' }} {{ $podeRegistrarContato ? ($temTel ? 'hover:bg-purpura-700' : 'hover:text-purpura-600 hover:border-purpura-300') : 'cursor-default opacity-80' }}"
                                            title="{{ $temTel ? 'Telefone: ' . $qtdTel . ' tentativa(s) registrada(s)' . ($respTel ? ' (Atendido/Respondido)' : '') : 'Contato por Telefone' }}">
                                        <i class="{{ $temTel ? 'ph-fill' : 'ph-bold' }} ph-phone-call text-sm"></i>
                                        @if($respTel)
                                            <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-emerald-400 ring-2 ring-white dark:ring-gray-900"></span>
                                        @endif
                                    </button>
                                </div>
                            </td>

                            {{-- COLUNA: DISPARO DO GATILHO INSCRICAO.FINALIZADA --}}
                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                @php
                                    $statusFin = $statusFinalizacaoMap[$inscricao->id] ?? ['tipo' => null, 'data' => null];
                                @endphp
                                @if($statusFin['tipo'] === 'ambos')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-purpura-50 text-purpura-700 border border-purpura-200"
                                          title="Enviado por E-mail e WhatsApp em {{ $statusFin['data'] }}">
                                        <i class="ph-fill ph-envelope-simple"></i>
                                        <i class="ph-fill ph-whatsapp-logo"></i>
                                        <span>Ambos</span>
                                    </span>
                                @elseif($statusFin['tipo'] === 'whatsapp')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                          title="Enviado por WhatsApp em {{ $statusFin['data'] }}">
                                        <i class="ph-fill ph-whatsapp-logo"></i>
                                        <span>WhatsApp</span>
                                    </span>
                                @elseif($statusFin['tipo'] === 'email')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200"
                                          title="Enviado por E-mail em {{ $statusFin['data'] }}">
                                        <i class="ph-fill ph-envelope-simple"></i>
                                        <span>E-mail</span>
                                    </span>
                                @else
                                    <span class="text-[11px] text-gray-300 dark:text-gray-600" title="Nenhuma comunicação do gatilho inscricao.finalizada disparada">-</span>
                                @endif
                            </td>

                            <td class="px-4 py-1.5 whitespace-nowrap">
                                @if($inscricao->origem === 'importacao')
                                    <span class="text-[13px] font-medium text-gray-600 dark:text-gray-400 flex items-center gap-1.5"><i class="ph-bold ph-upload-simple"></i> Importação</span>
                                @elseif($inscricao->origem === 'manual')
                                    <span class="text-[13px] font-medium text-gray-600 dark:text-gray-400 flex items-center gap-1.5"><i class="ph-bold ph-hand-pointing"></i> Manual</span>
                                @else
                                    <span class="text-[13px] font-medium text-gray-600 dark:text-gray-400 flex items-center gap-1.5"><i class="ph-bold ph-globe"></i> Formulário</span>
                                @endif
                            </td>

                            <td class="px-4 py-1.5 whitespace-nowrap">
                                <div class="font-medium text-gray-700 text-[13px] dark:text-gray-300 truncate max-w-[150px]">{{ $inscricao->curso->nome ?? 'Não selecionado' }}</div>
                                <div class="text-[11px] text-gray-400 truncate max-w-[150px]">{{ $inscricao->unidade->nome ?? '-' }}</div>
                            </td>

                            <td class="px-4 py-1.5 text-[13px] text-gray-600 dark:text-gray-400 whitespace-nowrap">
                                @if($inscricao->etapa_atual == 99)
                                    <span class="font-medium text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5"><i class="ph-bold ph-check-circle"></i> Finalizado</span>
                                @elseif($inscricao->etapa_atual == 100)
                                    <span class="font-medium text-orange-500 flex items-center gap-1.5"><i class="ph-bold ph-clock"></i> Em Espera</span>
                                @else
                                    Passo {{ $inscricao->etapa_atual }}
                                @endif
                            </td>

                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                <span class="font-bold text-gray-800 dark:text-gray-200">
                                    {{ $inscricao->pontuacao_total ?? 0 }}
                                </span>
                            </td>

                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                @if($inscricao->posicao_ranking_geral)
                                    <span class="text-[13px] font-medium text-gray-600 dark:text-gray-400">
                                        {{ $inscricao->posicao_ranking_geral }}º
                                    </span>
                                @else
                                    <span class="text-gray-300 dark:text-gray-600">-</span>
                                @endif
                            </td>

                            <td class="px-4 py-1.5 whitespace-nowrap">
                                @php $corHex = $inscricao->statusInscricao->cor ?? '#9CA3AF'; @endphp
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider rounded border" style="background-color: {{ $corHex }}10; color: {{ $corHex }}; border-color: {{ $corHex }}30;">
                                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: {{ $corHex }};"></span>
                                    {{ $inscricao->statusInscricao->nome ?? 'Pendente' }}
                                </span>
                            </td>

                            <td class="px-4 py-1.5 text-center whitespace-nowrap">
                                @php
                                    $isMatriculadoRow = $inscricao->student_id ? (bool) ($matriculadosMap[$inscricao->student_id] ?? false) : false;
                                @endphp
                                @if(!$inscricao->legado && $perms['matricular'])
                                    <div class="inline-flex items-center justify-center gap-1.5"
                                         title="{{ $isMatriculadoRow ? 'Matriculado (acesso do estudante ativo)' : 'Ativar matrícula e criar acesso do estudante' }}">
                                        <x-toggle :status="$isMatriculadoRow" action="toggleMatriculaInscricao({{ $inscricao->id }})" />
                                        <span class="text-[10px] font-semibold {{ $isMatriculadoRow ? 'text-emerald-700 dark:text-emerald-400' : 'text-gray-400' }}">
                                            {{ $isMatriculadoRow ? 'Sim' : 'Não' }}
                                        </span>
                                    </div>
                                @else
                                    <span class="text-[11px] font-medium {{ $isMatriculadoRow ? 'text-emerald-700 dark:text-emerald-400' : 'text-gray-400' }}">
                                        {{ $isMatriculadoRow ? 'Matriculado' : '-' }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-1.5 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1">
                                    @if($perms['visualizar_comunicados'])
                                        <button type="button"
                                                wire:click="abrirDrawerComunicacoes({{ $inscricao->id }})"
                                                class="p-1.5 text-indigo-600 transition-colors rounded hover:text-indigo-800 hover:bg-indigo-50 dark:hover:bg-gray-600"
                                                title="Ver Comunicações Disparadas (Todas, WhatsApp e E-mail)">
                                            <i class="text-lg ph-bold ph-chats-circle"></i>
                                        </button>
                                    @endif

                                    @if($perms['retomar'])
                                        <button type="button"
                                            @click="
                                                $wire.gerarLinkRetomada({{ $inscricao->id }});
                                                window.addEventListener('copiar-para-clipboard', event => {
                                                    navigator.clipboard.writeText(event.detail.text);
                                                }, { once: true });
                                            "
                                            class="p-1.5 text-gray-400 transition-colors rounded hover:text-purpura-600 hover:bg-purpura-50 dark:hover:bg-gray-600"
                                            title="Copiar Link de Retomada">
                                            <i class="text-lg ph-bold ph-link"></i>
                                        </button>
                                    @endif

                                    @if($this->inscricaoPodeEnviarDocumentos($inscricao) && ($perms['enviar_docs'] || $perms['validar_docs']))
                                        <button type="button"
                                                wire:click="abrirModalDocumentacao({{ $inscricao->id }})"
                                                class="p-1.5 text-purpura-600 bg-purpura-50 hover:bg-purpura-100 border border-purpura-200 transition-colors rounded dark:bg-purpura-900/30 dark:border-purpura-800 dark:text-purpura-300"
                                                title="Enviar / Gerenciar Documentação Exigida de Matrícula">
                                            <i class="text-lg ph-fill ph-folder-open"></i>
                                        </button>
                                    @endif

                                    @if($perms['baixar_fichar'])
                                        <button type="button"
                                                wire:click="baixarFichaInscricaoPdf({{ $inscricao->id }})"
                                                wire:loading.attr="disabled"
                                                class="p-1.5 text-gray-400 transition-colors rounded hover:text-emerald-600 hover:bg-emerald-50 dark:hover:bg-gray-600"
                                                title="Baixar Ficha de Inscrição (PDF)">
                                            <i class="text-lg ph-bold ph-file-pdf"></i>
                                        </button>
                                    @endif

                                    @if($perms['visualizar'])
                                        <button wire:click="showQuickView({{ $inscricao->id }})" class="p-1.5 text-gray-400 transition-colors rounded hover:text-purpura-500 hover:bg-purpura-50 dark:hover:bg-gray-600" title="Visualização Rápida"><i class="text-lg ph ph-info"></i></button>
                                        <button wire:click="abrirRegras({{ $inscricao->id }})" class="p-1.5 text-gray-400 transition-colors rounded hover:text-purpura-500 hover:bg-purpura-50 dark:hover:bg-gray-600" title="Visualizar Critérios e Acertos"><i class="text-lg ph ph-star"></i></button>
                                    @endif

                                    @if($perms['detalhar'])
                                        <a href="{{ route('inscricoes.show', $inscricao->id) }}" class="p-1.5 text-gray-400 font-bold hover:text-blue-400" title="Ver Perfil Completo">
                                            <i class="text-lg ph-bold ph-eye"></i>
                                        </a>
                                    @endif

                                    @if(!$inscricao->legado && $perms['avancar'])
                                        <button type="button"
                                                wire:click="avancarEtapaIndividual({{ $inscricao->id }})"
                                                class="p-1.5 text-blue-600 transition-colors rounded hover:text-blue-800 hover:bg-blue-50 dark:hover:bg-gray-600"
                                                title="Avançar Etapa no Funil">
                                            <i class="text-lg ph-bold ph-arrow-circle-right"></i>
                                        </button>
                                    @endif

                                    @if(!in_array((int) $inscricao->etapa_atual, [99, 100], true) && $perms['comunicar_retomada'])
                                        <button type="button"
                                                wire:click="abrirModalContinuidade({{ $inscricao->id }})"
                                                class="p-1.5 text-amber-600 transition-colors rounded hover:text-amber-700 hover:bg-amber-50 dark:hover:bg-gray-600"
                                                title="Formulário não concluído (Passo {{ $inscricao->etapa_atual }}) — Disparar Mensagem de Continuidade">
                                            <i class="text-lg ph-bold ph-clock-clockwise"></i>
                                        </button>
                                    @endif

                                    @if($perms['comunicar'])
                                        <button type="button"
                                                wire:click="abrirModalPrimeiroContato({{ $inscricao->id }})"
                                                class="p-1.5 text-emerald-600 transition-colors rounded hover:text-emerald-700 hover:bg-emerald-50 dark:hover:bg-gray-600"
                                                title="Disparar 1ª Mensagem de Contato (E-mail / WhatsApp Suri)">
                                            <i class="text-lg ph-bold ph-paper-plane-tilt"></i>
                                        </button>
                                    @endif

                                    @if(!$inscricao->legado && $perms['excluir'])
                                        <button wire:click="excluirInscricao({{ $inscricao->id }})" class="p-1.5 text-gray-400 hover:text-red-600 transition" title="Excluir" onclick="confirm('Excluir permanentemente essa inscrição do sistema?') || event.stopImmediatePropagation()">
                                            <i class="text-lg ph-bold ph-trash"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">
                                <div class="flex flex-col items-center justify-center">
                                    <i class="ph ph-magnifying-glass text-4xl text-gray-300 dark:text-gray-600 mb-3"></i>
                                    <p class="font-medium text-gray-600 dark:text-gray-300">Nenhuma inscrição encontrada.</p>
                                    <p class="text-xs mt-1">Tente ajustar ou limpar os filtros de busca.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                @endif

                <x-slot name="gridSlot">
                    @if($modoExibicao === 'grid')
                        @foreach($registros as $inscricao)
                            <div wire:key="card-inscricao-{{ $inscricao->id }}" class="card !p-4 !gap-0 hover:border-gray-300 dark:hover:border-gray-600 transition-colors">
                                <div class="flex items-center justify-between mb-4 w-full">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @php
                                            $corHex       = $inscricao->statusInscricao->cor ?? '#6B7280';
                                            $isPcdCard    = in_array(strtolower((string) ($inscricao->possui_deficiencia ?? 'nao')), ['sim', '1', 'true', 's'], true);
                                            $temLaudoCard = (bool) ($inscricao->tem_laudo_pcd ?? false);
                                            $partesCard   = preg_split('/\s+/', trim((string) $inscricao->nome)) ?: ['?'];
                                            $iniciaisCard = mb_strtoupper(mb_substr($partesCard[0] ?? '', 0, 1) . (count($partesCard) > 1 ? mb_substr(end($partesCard), 0, 1) : ''));
                                        @endphp
                                        <span class="inline-flex items-center gap-1.5 px-2 py-1 text-[10px] font-bold uppercase tracking-wider rounded border" style="background-color: {{ $corHex }}10; color: {{ $corHex }}; border-color: {{ $corHex }}30;">
                                            <span class="w-1.5 h-1.5 rounded-full" style="background-color: {{ $corHex }};"></span>
                                            {{ $inscricao->statusInscricao->nome ?? 'Pendente' }}
                                        </span>

                                        @if($isPcdCard)
                                            @if($temLaudoCard && $perms['visualizar_laudo'])
                                                <button type="button"
                                                        wire:click.stop="abrirModalLaudoPcd({{ $inscricao->id }})"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-300 hover:bg-indigo-100 transition cursor-pointer"
                                                        title="Clique para visualizar/baixar o Laudo PcD">
                                                    <i class="ph-fill ph-wheelchair"></i> PcD <i class="ph-bold ph-file-text text-purpura-600"></i>
                                                </button>
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200" title="PcD: {{ $inscricao->natureza_deficiencia ?: 'Sim' }}">
                                                    <i class="ph-fill ph-wheelchair"></i> PcD
                                                </span>
                                            @endif
                                        @endif
                                    </div>

                                    @if($perms['selecionar'])
                                        <div class="flex items-center gap-2">
                                            <input type="checkbox" x-model="selecionadas" value="{{ $inscricao->id }}" wire:key="checkbox-card-{{ $inscricao->id }}">
                                        </div>
                                    @endif
                                </div>

                                <div class="flex items-center gap-3 mb-4 w-full">
                                    <div class="w-10 h-10 rounded-full bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 flex items-center justify-center text-sm font-bold shrink-0 select-none">
                                        {{ $iniciaisCard }}
                                    </div>
                                    <div class="overflow-hidden">
                                        <h4 class="text-sm font-medium text-gray-900 truncate dark:text-white">{{ $inscricao->nome }}</h4>
                                        <p class="text-xs text-gray-500 truncate dark:text-gray-400">ID: {{ $inscricao->id }} • {{ $inscricao->cpf }}</p>
                                    </div>
                                </div>

                                <div class="divider divider--horizontal border-dashed my-2"></div>

                                <div class="flex items-center justify-between mt-2 w-full">
                                    <div class="flex items-center gap-1.5 text-[10px] font-medium text-gray-600 dark:text-gray-400">
                                        <i class="text-xs ph-fill ph-{{ $inscricao->origem === 'importacao' ? 'upload-simple' : ($inscricao->origem === 'manual' ? 'hand-pointing' : 'globe') }}"></i>
                                        @if($inscricao->etapa_atual == 99)
                                            <span class="text-emerald-600 dark:text-emerald-400">Finalizado</span>
                                        @elseif($inscricao->etapa_atual == 100)
                                            <span class="text-orange-500">Em Espera</span>
                                        @else
                                            Passo {{ $inscricao->etapa_atual }}
                                        @endif
                                    </div>
                                    <div class="flex flex-col items-end gap-1">
                                        <div class="text-xs font-bold text-gray-900 dark:text-white">
                                            {{ $inscricao->pontuacao_total ?? 0 }} pts
                                        </div>
                                        <div class="flex flex-wrap justify-end gap-1 mt-1">
                                            @if($inscricao->posicao_ranking_geral)
                                                <span class="tag tag--small tag--outline tag--neutral" title="Ranking Geral">G: {{ $inscricao->posicao_ranking_geral }}º</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center justify-end gap-1 mt-4 pt-4 border-t border-gray-100 dark:border-gray-700 w-full">
                                    @if($perms['visualizar'])
                                        <button wire:click="showQuickView({{ $inscricao->id }})" class="p-1.5 text-gray-400 hover:text-purpura-600 hover:bg-purpura-50 dark:hover:bg-gray-700 rounded-md transition" title="Visualização Rápida"><i class="text-lg ph ph-info"></i></button>
                                    @endif
                                    @if($perms['detalhar'])
                                        <a href="{{ route('inscricoes.show', $inscricao->id) }}" class="p-1.5 text-gray-400 hover:text-gray-900 hover:bg-gray-100 dark:hover:text-white dark:hover:bg-gray-700 rounded-md transition" title="Ver Perfil Completo"><i class="text-lg ph ph-arrow-right"></i></a>
                                    @endif
                                    @if(!$inscricao->legado && $perms['excluir'])
                                        <button wire:click="excluirInscricao({{ $inscricao->id }})" class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-gray-700 rounded-md transition" title="Excluir" onclick="confirm('Excluir permanentemente essa inscrição?') || event.stopImmediatePropagation()"><i class="text-lg ph ph-trash"></i></button>
                                    @endif
                                </div>

                            </div>
                        @endforeach
                    @endif
                </x-slot>

            </x-table>
        </div>
    </div>

    {{-- MODAL DE LOTE E OUTROS --}}
    @if($modalLoteAberto)
        <div class="fixed inset-0 z-[100] flex flex-col bg-gray-50 dark:bg-gray-900 overflow-hidden">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 p-4 lg:px-8 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 shadow-sm shrink-0">
                <div class="flex items-center gap-4 w-full md:w-auto">
                    <button wire:click="$set('modalLoteAberto', false)" class="p-2 text-gray-400 hover:text-gray-900 hover:bg-gray-100 dark:hover:bg-gray-700 dark:hover:text-white rounded-md transition" title="Fechar e Cancelar">
                        <i class="text-xl ph-bold ph-x"></i>
                    </button>
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center gap-2 tracking-tight">
                            <i class="ph-fill ph-check-square-offset text-purpura-500"></i> Alteração em Lote
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Selecionou <strong>{{ count($selecionadas) }}</strong> inscrições para alterar simultaneamente.</p>
                    </div>
                </div>
                
                <div class="flex items-center gap-3 w-full md:w-auto bg-gray-50 dark:bg-gray-900 p-2 lg:px-4 rounded-lg border border-gray-200 dark:border-gray-700">
                    <span class="text-xs font-medium text-gray-600 dark:text-gray-400 uppercase hidden lg:block">Mover para:</span>
                    <select wire:model="novoStatusId" class="w-full md:w-56 font-medium text-sm border-gray-300">
                        <option value="">Selecione o novo status...</option>
                        @foreach($statusInscricoesDb as $id => $nome)
                            <option value="{{ $id }}">{{ $nome }}</option>
                        @endforeach
                    </select>
                    <button wire:click="salvarStatusEmLote" class="btn btn--primary btn--medium whitespace-nowrap bg-blue-600 hover:bg-blue-700 border-none">
                        Confirmar Ação
                    </button>
                </div>
            </div>
            
            <div class="flex-1 overflow-auto p-4 md:p-6 lg:px-8 custom-scrollbar">
                <div class="max-w-7xl mx-auto card !p-0 overflow-hidden">
                    <div class="overflow-x-auto w-full">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead class="bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-800">
                                <tr>
                                    <th class="p-3 font-semibold text-xs text-gray-500 uppercase">Ação</th>
                                    <th class="p-3 font-semibold text-xs text-gray-500 uppercase">Candidato</th>
                                    <th class="p-3 font-semibold text-xs text-gray-500 uppercase">Interesse</th>
                                    <th class="p-3 font-semibold text-xs text-gray-500 uppercase text-center">Pontuação</th>
                                    <th class="p-3 font-semibold text-xs text-gray-500 uppercase">Status Atual</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach($this->getInscricoesModal() as $insc)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors" wire:key="lote-{{ $insc->id }}">
                                        <td class="p-3 text-center">
                                            <button wire:click="desmarcarIndividual({{ $insc->id }})" class="text-gray-400 hover:text-red-500 transition">
                                                <i class="ph-bold ph-minus-circle text-lg"></i>
                                            </button>
                                        </td>
                                        <td class="p-3">
                                            <div class="font-medium text-sm text-gray-900 dark:text-white">{{ $insc->nome }}</div>
                                            <div class="text-xs text-gray-500">{{ $insc->cpf }}</div>
                                        </td>
                                        <td class="p-3">
                                            <div class="font-medium text-sm text-gray-700 dark:text-gray-300">{{ $insc->curso->nome ?? '-' }}</div>
                                            <div class="text-[11px] text-gray-400">{{ $insc->unidade->nome ?? '-' }}</div>
                                        </td>
                                        <td class="p-3 text-center">
                                            <span class="font-bold text-gray-700 dark:text-gray-300">
                                                {{ $insc->pontuacao_total ?? 0 }} pts
                                            </span>
                                        </td>
                                        <td class="p-3">
                                            @php $corHexStatus = $insc->statusInscricao->cor ?? '#9CA3AF'; @endphp
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider rounded border" style="background-color: {{ $corHexStatus }}10; color: {{ $corHexStatus }}; border-color: {{ $corHexStatus }}30;">
                                                <span class="w-1.5 h-1.5 rounded-full" style="background-color: {{ $corHexStatus }};"></span>
                                                {{ $insc->statusInscricao->nome ?? 'Pendente' }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL DE SELEÇÃO AVANÇADA --}}
    @if($modalSelecaoAvancadaAberto)
        <div class="fixed inset-0 z-[110] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="card !w-full !max-w-2xl !p-0 shadow-2xl overflow-hidden">
                
                <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-gray-800 w-full bg-gray-50/50 dark:bg-gray-800/50">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center gap-2"><i class="ph-fill ph-faders text-purpura-500"></i> Seleção Inteligente</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">Defina os parâmetros para capturar candidatos em lote.</p>
                    </div>
                    <button wire:click="$set('modalSelecaoAvancadaAberto', false)" class="text-gray-400 hover:text-gray-900 dark:hover:text-white transition"><i class="text-xl ph ph-x"></i></button>
                </div>
                
                <div class="p-6 space-y-5 overflow-y-auto max-h-[60vh] w-full">
                    <label class="flex items-start gap-3 p-4 transition border rounded-xl cursor-pointer hover:bg-purpura-50 dark:hover:bg-gray-800 {{ $selecaoPreencherVagas ? 'border-purpura-500 bg-purpura-50/50 dark:bg-purpura-900/30 ring-1 ring-purpura-500' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900' }}">
                        <input type="checkbox" wire:model.live="selecaoPreencherVagas" class="mt-0.5 w-4 h-4 text-purpura-600 rounded border-gray-300">
                        <div class="flex flex-col">
                            <span class="font-medium text-gray-900 text-sm dark:text-white">Preencher Vagas Automaticamente</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">O sistema lerá as matrizes de ofertas do semestre e selecionará o Top X de cada turma exatamente até o limite configurado de vagas de cada uma.</span>
                        </div>
                    </label>

                    @if(!$selecaoPreencherVagas)
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 border-t border-gray-100 dark:border-gray-800">
                            <div>
                                <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Quantidade</label>
                                <input type="number" wire:model="selecaoQtd" min="1" class="w-full">
                            </div>
                            <div>
                                <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Base de Referência</label>
                                <select wire:model="selecaoBase" class="w-full">
                                    <option value="pontuacao">Pontuação</option>
                                    <option value="ranking_geral">Ranking Geral</option>
                                    <option value="ranking_turma">Ranking da Turma</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Modo de Seleção</label>
                            <select wire:model="selecaoModo" class="w-full">
                                <option value="global">Selecionar os {{$selecaoQtd}} melhores do contexto atual</option>
                                <option value="por_turma">Selecionar os {{$selecaoQtd}} melhores DE CADA Turma (Unidade + Curso + Turno)</option>
                            </select>
                        </div>
                    @endif
                </div>
                
                <div class="flex justify-end gap-3 p-5 border-t bg-gray-50 dark:bg-gray-900 border-gray-200 dark:border-gray-800 w-full">
                    <button wire:click="$set('modalSelecaoAvancadaAberto', false)" class="btn btn--secondary btn--medium">Cancelar</button>
                    <button wire:click="executarSelecaoAvancada" class="btn btn--primary btn--medium bg-blue-600 hover:bg-blue-700 border-none">
                        <i class="ph-bold ph-magic-wand"></i> Executar Filtro
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if(count($this->fabActions) > 0)
        <x-fab :actions="$this->fabActions"
        main-color="bg-purpura-600 hover:bg-purpura-700"
        mainIcon="ph ph-plus" />
    @endif

    {{-- MODAL DE NOVA INSCRIÇÃO --}}
    @if($modalAberto)
        <div class="fixed inset-0 z-[110] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="card !w-full !max-w-md !p-0 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-gray-800 w-full bg-gray-50/50 dark:bg-gray-800/50">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white tracking-tight">Cadastrar Nova Inscrição</h3>
                    <button wire:click="fecharModal" class="text-gray-400 hover:text-gray-900 dark:hover:text-white transition"><i class="text-xl ph ph-x"></i></button>
                </div>

                <form wire:submit.prevent="salvarNovaInscricao" class="p-6 space-y-4">
                    
                    <div class="bg-blue-50 border border-blue-100 dark:bg-blue-900/20 dark:border-blue-800 p-4 rounded-lg text-sm text-blue-800 dark:text-blue-300 font-medium mb-4 flex items-start gap-3">
                        <i class="ph-fill ph-info text-xl text-blue-500 mt-0.5"></i>
                        <p class="leading-snug">O candidato receberá o link seguro de retoma no e-mail para concluir as demais etapas académicas após a efetivação deste registo.</p>
                    </div>

                    <div>
                        <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Nome Completo <span class="text-red-500">*</span></label>
                        <input type="text" wire:model="nome" class="w-full" required>
                        @error('nome') <span class="text-red-500 text-[11px] font-medium mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">CPF <span class="text-red-500">*</span></label>
                            <input type="text" wire:model="cpf" x-mask="999.999.999-99" placeholder="000.000.000-00" class="w-full" required>
                            @error('cpf') <span class="text-red-500 text-[11px] font-medium mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Telemóvel / Telefone</label>
                            <input type="text" wire:model="celular" x-mask="(99) 99999-9999" placeholder="(00) 00000-0000" class="w-full">
                            @error('celular') <span class="text-red-500 text-[11px] font-medium mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">E-mail de Contacto <span class="text-red-500">*</span></label>
                        <input type="email" wire:model="email" class="w-full" required>
                        @error('email') <span class="text-red-500 text-[11px] font-medium mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    
                    <div>
                        <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Ciclo de Ingresso <span class="text-red-500">*</span></label>
                        <select wire:model="ciclo_id" class="w-full" required>
                            <option value="">Selecione o Semestre/Ciclo...</option>
                            @foreach($ciclosDb as $id => $nome)
                                <option value="{{ $id }}">{{ $nome }}</option>
                            @endforeach
                        </select>
                        @error('ciclo_id') <span class="text-red-500 text-[11px] font-medium mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    
                    <div class="flex justify-end gap-3 pt-5 mt-2 border-t border-gray-200 dark:border-gray-800">
                        <button type="button" wire:click="fecharModal" class="btn btn--secondary btn--medium">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" class="btn btn--primary btn--medium bg-blue-600 hover:bg-blue-700 border-none">
                            <span wire:loading.remove>Salvar e Processar</span>
                            <span wire:loading>Aguarde...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL ANTI-SPAM MULTICANAL (E-MAIL & WHATSAPP SURI) --}}
    @if($modalAntiSpamAberto)
        <div class="fixed inset-0 z-[120] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="card !w-full !max-w-2xl !p-0 shadow-2xl overflow-hidden">
                <div class="p-5 border-b border-gray-200 dark:border-gray-800 flex justify-between items-center bg-red-50 dark:bg-red-900/20 w-full">
                    <h3 class="text-lg font-semibold text-red-700 dark:text-red-400 flex items-center gap-2">
                        <i class="ph-fill ph-warning-circle text-2xl"></i> Alerta Anti-Spam (E-mail / WhatsApp Suri)
                    </h3>
                    <button wire:click="cancelarAntiSpam" class="text-gray-400 hover:text-red-600 transition"><i class="ph-bold ph-x text-xl"></i></button>
                </div>
                
                <div class="p-6 overflow-y-auto custom-scrollbar w-full max-h-[55vh]">
                    <p class="text-sm text-gray-700 dark:text-gray-300 mb-4 font-medium leading-relaxed">
                        O sistema detectou que <strong>{{ count($conflitosAntiSpam) }}</strong> {{ count($conflitosAntiSpam) == 1 ? 'candidato já recebeu' : 'candidatos já receberam' }} a comunicação automática (E-mail e/ou WhatsApp) configurada para a etapa <strong>{{ $acaoPendenteNomeStatus ?? 'selecionada' }}</strong>.
                    </p>

                    <div class="border border-gray-200 dark:border-gray-800 rounded-lg overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm whitespace-nowrap">
                                <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-800">
                                    <tr>
                                        <th class="px-4 py-3 font-semibold text-xs uppercase">Candidato</th>
                                        <th class="px-4 py-3 font-semibold text-xs uppercase text-center">Canal Já Disparado</th>
                                        <th class="px-4 py-3 font-semibold text-xs uppercase text-right">Ação</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @foreach($conflitosAntiSpam as $conflito)
                                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition" wire:key="conflito-{{ $conflito['id'] }}">
                                            <td class="px-4 py-3">
                                                <span class="block font-medium text-gray-900 dark:text-white">{{ $conflito['nome'] }}</span>
                                                <span class="text-xs text-gray-500">{{ $conflito['email'] ?: $conflito['celular'] }}</span>
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <div class="inline-flex items-center gap-1.5">
                                                    @foreach($conflito['canais'] ?? ['E-mail'] as $cSp)
                                                        @if($cSp === 'WhatsApp')
                                                            <span class="px-2 py-0.5 text-[10px] font-extrabold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 inline-flex items-center gap-1">
                                                                <i class="ph-fill ph-whatsapp-logo"></i> WhatsApp
                                                            </span>
                                                        @else
                                                            <span class="px-2 py-0.5 text-[10px] font-extrabold rounded-full bg-blue-50 text-blue-700 border border-blue-200 inline-flex items-center gap-1">
                                                                <i class="ph-fill ph-envelope-simple"></i> E-mail
                                                            </span>
                                                        @endif
                                                    @endforeach
                                                </div>
                                                @if(!empty($conflito['ultimo_envio']))
                                                    <span class="block text-[10px] text-gray-400 mt-0.5">{{ $conflito['ultimo_envio'] }}</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <button wire:click="removerConflitoAntiSpam({{ $conflito['id'] }})" class="btn btn--secondary btn--small !text-red-600 !border-red-200 hover:!bg-red-50">
                                                    Remover da Fila
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="p-5 border-t border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900/50 flex flex-col sm:flex-row justify-end items-center gap-3 w-full">
                    <button wire:click="cancelarAntiSpam" class="btn btn--secondary btn--medium w-full sm:w-auto">
                        Cancelar
                    </button>
                    <button wire:click="prosseguirComReenvioAntiSpam" class="btn btn--primary btn--medium !bg-red-600 hover:!bg-red-700 focus:!ring-red-500 w-full sm:w-auto border-none">
                        <i class="ph-bold ph-paper-plane-tilt"></i> Prosseguir e Reenviar (E-mail / WhatsApp)
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- NAVIGATION DRAWER MINIMALISTA: HISTÓRICO DE COMUNICAÇÕES E DIAGNÓSTICO DE ERROS --}}
    @if($drawerComunicacoesAberto)
        <template x-teleport="body">
            <div x-data="{ abaCom: 'todas', erroExpandidoId: null, msgExpandidaId: null }"
                 @keydown.escape.window="$wire.fecharDrawerComunicacoes()"
                 class="fixed inset-0 z-[999] overflow-hidden font-sans"
                 aria-modal="true"
                 role="dialog">
                
                {{-- Backdrop --}}
                <div wire:click="fecharDrawerComunicacoes" class="fixed inset-0 bg-gray-900/60 backdrop-blur-xs transition-opacity"></div>

                <div class="fixed inset-y-0 right-0 flex max-w-full pl-10 pointer-events-none">
                    <div class="w-screen max-w-xl bg-white dark:bg-gray-900 shadow-2xl flex flex-col h-full border-l border-gray-200 dark:border-gray-800 pointer-events-auto">
                        
                        {{-- Header Sóbrio --}}
                        <div class="px-6 py-4 bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-800 flex items-start justify-between gap-4 shrink-0">
                            <div class="min-w-0">
                                <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                                    Histórico de Comunicações Disparadas
                                </h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate mt-0.5">
                                    Candidato: <strong class="text-gray-800 dark:text-gray-200">{{ $comunicacoesInscricaoNome }}</strong>
                                    @if($comunicacoesInscricaoEmail) • {{ $comunicacoesInscricaoEmail }} @endif
                                    @if($comunicacoesInscricaoCelular) • {{ $comunicacoesInscricaoCelular }} @endif
                                </p>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <a href="{{ route('inscricoes.show', $comunicacoesInscricaoId) }}" class="btn btn--secondary btn--small !h-8">
                                    Abrir Ficha Completa ↗
                                </a>
                                <button type="button" wire:click="fecharDrawerComunicacoes" class="p-1.5 text-gray-400 hover:text-gray-700 dark:hover:text-white rounded-lg transition">
                                    <i class="ph ph-x text-lg"></i>
                                </button>
                            </div>
                        </div>

                        {{-- Barra de Filtro por Abas (Todas | WhatsApp | E-mail) --}}
                        <div class="px-6 py-3 bg-gray-50 dark:bg-gray-950 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between gap-2 shrink-0">
                            <div class="inline-flex items-center bg-gray-200/70 dark:bg-gray-800 p-0.5 rounded-lg border border-gray-200 dark:border-gray-700">
                                <button type="button"
                                        @click="abaCom = 'todas'"
                                        :class="abaCom === 'todas' ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-2xs font-semibold' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900'"
                                        class="px-3 py-1 rounded-md text-xs transition flex items-center gap-1.5">
                                    <span>Todas</span>
                                    <span class="text-[10px] font-mono text-gray-400">({{ count($comunicacoesListaTodas) }})</span>
                                </button>

                                <button type="button"
                                        @click="abaCom = 'whatsapp'"
                                        :class="abaCom === 'whatsapp' ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-2xs font-semibold' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900'"
                                        class="px-3 py-1 rounded-md text-xs transition flex items-center gap-1.5">
                                    <span>WhatsApp (Suri)</span>
                                    <span class="text-[10px] font-mono text-gray-400">({{ count($comunicacoesListaWhatsapp) }})</span>
                                </button>

                                <button type="button"
                                        @click="abaCom = 'email'"
                                        :class="abaCom === 'email' ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-2xs font-semibold' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900'"
                                        class="px-3 py-1 rounded-md text-xs transition flex items-center gap-1.5">
                                    <span>E-mail</span>
                                    <span class="text-[10px] font-mono text-gray-400">({{ count($comunicacoesListaEmail) }})</span>
                                </button>
                            </div>

                            @php
                                $qtdErrosDrawer = collect($comunicacoesListaTodas)->where('status', 'erro')->count();
                            @endphp
                            @if($qtdErrosDrawer > 0)
                                <span class="text-xs font-medium text-red-600 dark:text-red-400">
                                    {{ $qtdErrosDrawer }} {{ $qtdErrosDrawer === 1 ? 'erro' : 'erros' }}
                                </span>
                            @endif
                        </div>

                        {{-- Lista Unificada de Comunicações --}}
                        <div class="flex-1 overflow-y-auto divide-y divide-gray-200 dark:divide-gray-800 custom-scrollbar bg-white dark:bg-gray-900">
                            @forelse($comunicacoesListaTodas as $item)
                                <div x-show="abaCom === 'todas' || abaCom === '{{ $item['canal'] }}'"
                                     class="p-5 hover:bg-gray-50/60 dark:hover:bg-gray-800/40 transition space-y-2.5">
                                    
                                    {{-- Linha 1: Canal + Template + Gatilho + Data e Badges de Status/Leitura --}}
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <span class="px-2 py-0.5 text-[10px] font-semibold uppercase rounded border {{ $item['canal'] === 'whatsapp' ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300 dark:border-blue-800' }}">
                                                {{ $item['canal'] === 'whatsapp' ? 'WhatsApp' : 'E-mail' }}
                                            </span>
                                            <code class="text-[11px] font-mono text-gray-400 truncate max-w-[190px]" title="Gatilho: {{ $item['gatilho'] }}">
                                                {{ $item['gatilho'] }}
                                            </code>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0">
                                            <span class="text-[11px] font-mono text-gray-400">{{ $item['data'] }}</span>

                                            @if($item['status'] === 'erro')
                                                <span class="px-2 py-0.5 text-[11px] font-semibold rounded border bg-red-50 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800">
                                                    Erro
                                                </span>
                                            @elseif($item['canal'] === 'whatsapp')
                                                @if($item['status'] === 'lido' || $item['aberturas'] > 0)
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-emerald-50 text-emerald-700 border-emerald-200">
                                                        Lida
                                                    </span>
                                                @elseif($item['status'] === 'entregue')
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-gray-100 text-gray-700 border-gray-200">
                                                        Entregue
                                                    </span>
                                                @else
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-gray-100 text-gray-700 border-gray-200">
                                                        Enviada
                                                    </span>
                                                @endif
                                            @else
                                                @if($item['aberturas'] > 0)
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-emerald-50 text-emerald-700 border-emerald-200">
                                                        Aberto ({{ $item['aberturas'] }}x)
                                                    </span>
                                                @else
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-gray-50 text-gray-500 border-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700">
                                                        Não aberto
                                                    </span>
                                                @endif

                                                @if(($item['cliques'] ?? 0) > 0)
                                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-purpura-50 text-purpura-700 border-purpura-200">
                                                        {{ $item['cliques'] }} clique(s)
                                                    </span>
                                                @endif
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Linha 2: Título / Template, Destinatário e Resumo com opção de expandir --}}
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-xs font-semibold text-gray-900 dark:text-white truncate" title="{{ $item['assunto'] }}">
                                                {{ $item['assunto'] }}
                                            </p>
                                            @if(!empty($item['template_nome']) && $item['template_nome'] !== $item['assunto'])
                                                <span class="text-[11px] text-gray-400 truncate max-w-[160px]" title="Template: {{ $item['template_nome'] }}">
                                                    {{ $item['template_nome'] }}
                                                </span>
                                            @endif
                                        </div>

                                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">
                                            {{ $item['resumo_corpo'] }}
                                        </p>

                                        <div class="flex items-center justify-between mt-1.5 text-[11px] text-gray-400">
                                            <span>Para: <strong class="font-mono text-gray-600 dark:text-gray-300">{{ $item['destinatario'] ?: '-' }}</strong></span>
                                            @if(!empty($item['corpo_completo']))
                                                <button type="button"
                                                        @click="msgExpandidaId = (msgExpandidaId === {{ $item['id'] }} ? null : {{ $item['id'] }})"
                                                        class="text-xs font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white underline">
                                                    <span x-text="msgExpandidaId === {{ $item['id'] }} ? 'Ocultar mensagem' : 'Ver mensagem completa'"></span>
                                                </button>
                                            @endif
                                        </div>

                                        @if(!empty($item['corpo_completo']))
                                            <div x-show="msgExpandidaId === {{ $item['id'] }}" x-cloak class="mt-2 p-3 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 prose prose-sm max-w-none text-xs text-gray-700 dark:text-gray-200 max-h-60 overflow-y-auto custom-scrollbar">
                                                {!! $item['corpo_completo'] !!}
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Linha 3: BLOCO DE DIAGNÓSTICO DE ERRO (APARECE QUANDO STATUS === 'erro') --}}
                                    @if($item['status'] === 'erro')
                                        <div class="mt-2 p-3 rounded-lg bg-red-50/70 dark:bg-red-950/30 border border-red-200 dark:border-red-800/80 space-y-2">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="text-xs text-red-800 dark:text-red-300 font-mono break-words leading-relaxed">
                                                    <strong class="font-sans font-semibold text-red-900 dark:text-red-200 block mb-0.5">Detalhes do erro:</strong>
                                                    {{ $item['erro_mensagem'] ?? 'Erro reportado no disparo.' }}
                                                </div>

                                                @if(!empty($item['erro_payload']))
                                                    <button type="button"
                                                            @click="erroExpandidoId = (erroExpandidoId === {{ $item['id'] }} ? null : {{ $item['id'] }})"
                                                            class="shrink-0 px-2 py-1 rounded bg-white dark:bg-gray-900 border border-red-200 dark:border-red-800 text-[11px] font-medium text-red-700 dark:text-red-300 hover:bg-red-100 transition">
                                                        <span x-text="erroExpandidoId === {{ $item['id'] }} ? 'Ocultar JSON' : 'Ver JSON API'"></span>
                                                    </button>
                                                @endif
                                            </div>

                                            @if(!empty($item['erro_payload']))
                                                <div x-show="erroExpandidoId === {{ $item['id'] }}" x-cloak class="pt-2 border-t border-red-200/70 dark:border-red-800/70 space-y-2">
                                                    <div>
                                                        <span class="text-[10px] font-semibold uppercase text-red-700 dark:text-red-300 block mb-1">Payload Enviado para a Suri:</span>
                                                        <pre class="p-2.5 rounded bg-gray-950 text-gray-200 font-mono text-[11px] overflow-x-auto">{{ json_encode($item['erro_payload']['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                                    </div>
                                                    <div>
                                                        <span class="text-[10px] font-semibold uppercase text-red-700 dark:text-red-300 block mb-1">Resposta HTTP ({{ $item['erro_payload']['http_status'] }}):</span>
                                                        <pre class="p-2.5 rounded bg-gray-950 text-red-300 font-mono text-[11px] overflow-x-auto">{{ json_encode($item['erro_payload']['resposta'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                </div>
                            @empty
                                <div class="py-16 text-center text-xs text-gray-400">
                                    Nenhuma comunicação registrada para este candidato.
                                </div>
                            @endforelse
                        </div>

                        {{-- Footer --}}
                        <div class="px-6 py-3.5 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-800 flex items-center justify-between shrink-0">
                            <a href="{{ route('suri.dashboard') }}" target="_blank" class="text-xs font-medium text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white underline">
                                Abrir Laboratório de Logs Suri ↗
                            </a>
                            <button type="button" wire:click="fecharDrawerComunicacoes" class="btn btn--secondary btn--small">
                                Fechar
                            </button>
                        </div>

                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- MODAL TRANSFERIR DE CICLO --}}
    @if($modalMoverCicloAberto)
        <div class="fixed inset-0 z-[110] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="card !w-full !max-w-md !p-0 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-gray-800 w-full bg-gray-50/50 dark:bg-gray-800/50">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white tracking-tight flex items-center gap-2">
                        <i class="ph-fill ph-calendar-forward text-purpura-600"></i> Transferir de Ciclo
                    </h3>
                    <button wire:click="$set('modalMoverCicloAberto', false)" class="text-gray-400 hover:text-gray-900 dark:hover:text-white transition"><i class="text-xl ph ph-x"></i></button>
                </div>

                <div class="p-6 space-y-4">
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        Está prestes a mover <strong>{{ count($selecionadas) }}</strong> inscrições selecionadas para um novo Ciclo Operacional.
                    </p>
                    
                    <div>
                        <label class="text-xs font-medium text-gray-700 dark:text-gray-300 mb-1 block">Ciclo de Destino <span class="text-red-500">*</span></label>
                        <select wire:model="cicloDestinoId" class="w-full text-sm rounded-lg border-gray-300 focus:ring-purpura-500 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                            <option value="">Selecione o novo ciclo...</option>
                            @foreach($ciclosDb as $id => $nome)
                                <option value="{{ $id }}">{{ $nome }}</option>
                            @endforeach
                        </select>
                        @error('cicloDestinoId') <span class="text-red-500 text-[11px] font-medium mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="flex justify-end gap-3 p-5 border-t border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900/50">
                    <button type="button" wire:click="$set('modalMoverCicloAberto', false)" class="btn btn--secondary btn--medium">Cancelar</button>
                    <button type="button" wire:click="moverCicloLote" class="btn btn--primary btn--medium bg-blue-600 hover:bg-blue-700 border-none">
                        Confirmar Transferência
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL SOLICITAR ALTERAÇÃO (CICLO BLOQUEADO) --}}
    @if($modalSolicitarAlteracaoAberto)
        <div class="fixed inset-0 z-[120] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="card !w-full !max-w-2xl !p-0 shadow-2xl overflow-hidden bg-white dark:bg-gray-800 flex flex-col max-h-[90vh]">
                
                <div class="p-5 border-b border-gray-200 dark:border-gray-800 flex justify-between items-center bg-amber-50 dark:bg-amber-950/30 w-full shrink-0">
                    <div class="flex items-center gap-3">
                        <span class="p-2 bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-400 rounded-lg text-xl shrink-0">
                            <i class="ph-fill ph-lock-key"></i>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-amber-900 dark:text-amber-300 leading-tight">
                                Solicitar Alteração em Ciclo Bloqueado
                            </h3>
                            <p class="text-xs text-amber-700 dark:text-amber-400 mt-0.5">
                                O ciclo atual está bloqueado. As alterações solicitadas serão submetidas para aprovação da coordenação.
                            </p>
                        </div>
                    </div>
                    <button wire:click="$set('modalSolicitarAlteracaoAberto', false)" class="text-gray-400 hover:text-gray-700 dark:hover:text-white transition p-1">
                        <i class="ph-bold ph-x text-lg"></i>
                    </button>
                </div>

                <div class="p-6 space-y-5 overflow-y-auto custom-scrollbar w-full flex-1">
                    <div>
                        <label class="text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5 block">
                            Novo Status Desejado <span class="text-red-500">*</span>
                        </label>
                        <select wire:model="statusDesejadoSolicitacao" class="w-full text-sm rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white shadow-sm focus:ring-amber-500 focus:border-amber-500">
                            <option value="">Selecione o status de destino...</option>
                            @foreach($statusInscricoesDb as $id => $nome)
                                <option value="{{ $id }}">{{ $nome }}</option>
                            @endforeach
                        </select>
                        @error('statusDesejadoSolicitacao') <span class="text-red-500 text-xs font-bold mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5 block">
                            Justificativa da Alteração <span class="text-red-500">*</span>
                        </label>
                        <textarea wire:model="justificativaSolicitacao" rows="3" placeholder="Explique o motivo da alteração das inscrições neste ciclo bloqueado..." class="w-full text-sm rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white shadow-sm focus:ring-amber-500 focus:border-amber-500"></textarea>
                        @error('justificativaSolicitacao') <span class="text-red-500 text-xs font-bold mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-1 mb-2">
                            <label class="text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                                Inscrições Selecionadas ({{ count($inscricoesParaSolicitar) }})
                            </label>
                            <span class="text-[11px] text-gray-400">Pode remover itens individuais abaixo se necessário</span>
                        </div>
                        
                        <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden max-h-48 overflow-y-auto custom-scrollbar w-full">
                            <table class="w-full text-left text-xs whitespace-nowrap">
                                <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                    <tr>
                                        <th class="p-2.5">Candidato</th>
                                        <th class="p-2.5">Curso / Unidade</th>
                                        <th class="p-2.5 text-right w-16">Remover</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @php
                                        $inscricoesModal = \App\Models\Inscricao::with(['curso', 'unidade'])->whereIn('id', $inscricoesParaSolicitar)->get();
                                    @endphp
                                    @foreach($inscricoesModal as $item)
                                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/40" wire:key="solicitar-item-{{ $item->id }}">
                                            <td class="p-2.5">
                                                <div class="font-bold text-gray-900 dark:text-white">{{ $item->nome }}</div>
                                                <div class="text-[10px] text-gray-400">{{ $item->cpf }}</div>
                                            </td>
                                            <td class="p-2.5">
                                                <div class="text-gray-700 dark:text-gray-300">{{ $item->curso->nome ?? '-' }}</div>
                                                <div class="text-[10px] text-gray-400">{{ $item->unidade->nome ?? '-' }}</div>
                                            </td>
                                            <td class="p-2.5 text-right">
                                                <button type="button" wire:click="removerDaSolicitacao({{ $item->id }})" class="text-red-500 hover:text-red-700 p-1" title="Remover desta solicitação">
                                                    <i class="ph-bold ph-trash text-sm"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="p-4 border-t border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900/50 flex justify-end items-center gap-3 w-full shrink-0">
                    <button type="button" wire:click="$set('modalSolicitarAlteracaoAberto', false)" class="btn btn--secondary btn--medium">
                        Cancelar
                    </button>
                    <button type="button" wire:click="enviarSolicitacaoAlteracao" class="btn btn--primary btn--medium !bg-amber-600 hover:!bg-amber-700 border-none shadow-sm flex items-center gap-1.5">
                        <i class="ph-bold ph-paper-plane-tilt"></i> Submeter Solicitação
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL DE REGISTRO E EDIÇÃO DE CONTATO (E-MAIL, WHATSAPP, TELEFONE) --}}
    @if($modalContatoAberto)
        <div class="fixed inset-0 z-[140] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">
                @php
                    $metaCanal = match($contatoCanal) {
                        'email'    => ['titulo' => 'Contato por E-mail', 'icone' => 'ph-envelope-simple', 'cor' => 'text-blue-600 bg-blue-50 border-blue-200'],
                        'whatsapp' => ['titulo' => 'Contato por WhatsApp', 'icone' => 'ph-whatsapp-logo', 'cor' => 'text-emerald-600 bg-emerald-50 border-emerald-200'],
                        default    => ['titulo' => 'Contato por Telefone', 'icone' => 'ph-phone-call', 'cor' => 'text-amber-600 bg-amber-50 border-amber-200'],
                    };
                @endphp

                <div class="p-5 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between bg-gray-50 dark:bg-gray-900/50">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-lg border flex items-center justify-center text-xl {{ $metaCanal['cor'] }}">
                            <i class="ph-fill {{ $metaCanal['icone'] }}"></i>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white">{{ $metaCanal['titulo'] }}</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Candidato: <strong>{{ $contatoInscricaoNome }}</strong></p>
                        </div>
                    </div>
                    <button type="button" wire:click="$set('modalContatoAberto', false)" class="text-gray-400 hover:text-gray-700 dark:hover:text-white p-1">
                        <i class="ph-bold ph-x text-lg"></i>
                    </button>
                </div>

                <div class="p-6 space-y-4 overflow-y-auto custom-scrollbar flex-1">
                    {{-- Seletor rápido de canal dentro do modal --}}
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" wire:click="abrirModalContato({{ $contatoInscricaoId }}, 'email')" class="py-2 px-3 rounded-lg border text-xs font-bold flex items-center justify-center gap-1.5 transition {{ $contatoCanal === 'email' ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                            <i class="ph-fill ph-envelope-simple"></i> E-mail
                        </button>
                        <button type="button" wire:click="abrirModalContato({{ $contatoInscricaoId }}, 'whatsapp')" class="py-2 px-3 rounded-lg border text-xs font-bold flex items-center justify-center gap-1.5 transition {{ $contatoCanal === 'whatsapp' ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                            <i class="ph-fill ph-whatsapp-logo"></i> WhatsApp
                        </button>
                        <button type="button" wire:click="abrirModalContato({{ $contatoInscricaoId }}, 'telefone')" class="py-2 px-3 rounded-lg border text-xs font-bold flex items-center justify-center gap-1.5 transition {{ $contatoCanal === 'telefone' ? 'border-amber-500 bg-amber-50 text-amber-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                            <i class="ph-fill ph-phone-call"></i> Telefone
                        </button>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-xs font-bold text-gray-700 dark:text-gray-300">Data e Hora do Contato (Opcional)</label>
                            @if($contatoRegistroId)
                                <button type="button" wire:click="novoRegistroContatoNoModal" class="text-[11px] font-bold text-purpura-600 hover:underline flex items-center gap-1">
                                    <i class="ph-bold ph-plus"></i> Novo Registro neste Canal
                                </button>
                            @endif
                        </div>
                        <input type="datetime-local" wire:model="contatoData" class="w-full text-sm rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-purpura-500 focus:border-purpura-500">
                    </div>

                    <div>
                        <label class="text-xs font-bold text-gray-700 dark:text-gray-300 mb-1 block">Conteúdo / Resumo da Conversa (Opcional)</label>
                        <textarea wire:model="contatoConteudo" rows="3" placeholder="Descreva o que foi tratado no contato..." class="w-full text-sm rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-purpura-500 focus:border-purpura-500"></textarea>
                    </div>

                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 cursor-pointer">
                        <input type="checkbox" wire:model="contatoHouveResposta" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-gray-300">
                        <div class="flex flex-col">
                            <span class="text-xs font-bold text-gray-800 dark:text-gray-200">Já houve resposta do candidato?</span>
                            <span class="text-[11px] text-gray-500">Exibe um indicador verde no ícone de contato.</span>
                        </div>
                    </label>

                    @if(count($historicoContatosCanal) > 0)
                        <div class="pt-3 border-t border-gray-100 dark:border-gray-700">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block mb-2">Registros Salvos neste Canal ({{ count($historicoContatosCanal) }})</span>
                            <div class="space-y-2 max-h-40 overflow-y-auto custom-scrollbar pr-1">
                                @foreach($historicoContatosCanal as $hist)
                                    <div class="p-2.5 rounded-lg border text-xs flex items-start justify-between gap-2 {{ $contatoRegistroId == $hist['id'] ? 'border-purpura-400 bg-purpura-50/40 dark:bg-purpura-900/20' : 'border-gray-200 bg-white dark:bg-gray-800' }}">
                                        <div class="min-w-0 flex-1 cursor-pointer" wire:click="editarRegistroContato({{ $hist['id'] }})">
                                            <div class="flex items-center gap-2">
                                                <span class="font-bold text-gray-800 dark:text-gray-200">
                                                    {{ !empty($hist['data_contato']) ? \Carbon\Carbon::parse($hist['data_contato'])->format('d/m/Y H:i') : 'Sem data' }}
                                                </span>
                                                @if(!empty($hist['houve_resposta']))
                                                    <span class="px-1.5 py-0.5 text-[9px] font-bold bg-emerald-100 text-emerald-700 rounded">Respondeu</span>
                                                @else
                                                    <span class="px-1.5 py-0.5 text-[9px] font-bold bg-gray-100 text-gray-600 rounded">Sem resposta</span>
                                                @endif
                                            </div>
                                            <p class="text-gray-600 dark:text-gray-400 truncate mt-0.5">{{ $hist['conteudo'] ?: 'Sem observações registradas.' }}</p>
                                        </div>
                                        <div class="flex items-center gap-1 shrink-0">
                                            <button type="button" wire:click="editarRegistroContato({{ $hist['id'] }})" class="p-1 text-gray-400 hover:text-purpura-600" title="Editar"><i class="ph-bold ph-pencil-simple"></i></button>
                                            <button type="button" wire:click="excluirRegistroContato({{ $hist['id'] }})" class="p-1 text-gray-400 hover:text-red-600" title="Excluir"><i class="ph-bold ph-trash"></i></button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="p-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modalContatoAberto', false)" class="btn btn--secondary btn--medium">Cancelar</button>
                    <button type="button" wire:click="salvarContato" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none">
                        <i class="ph-bold ph-floppy-disk"></i> {{ $contatoRegistroId ? 'Atualizar Contato' : 'Registrar Contato' }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL DE DISPARO DA 1ª MENSAGEM DE CONTATO (COM PREVIEW DO TEMPLATE) --}}
    @if($modalPrimeiroContatoAberto)
        <div class="fixed inset-0 z-[150] flex items-center justify-center bg-gray-900/65 backdrop-blur-sm px-4">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">
                <div class="px-6 py-4 bg-gray-900 text-white flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <span class="w-9 h-9 rounded-xl {{ $modoDisparoManual === 'continuidade' ? 'bg-amber-500' : 'bg-emerald-600' }} text-white flex items-center justify-center">
                            <i class="ph-bold {{ $modoDisparoManual === 'continuidade' ? 'ph-clock-clockwise' : 'ph-paper-plane-tilt' }} text-lg"></i>
                        </span>
                        <div>
                            <h3 class="text-sm font-extrabold uppercase tracking-wider">
                                {{ $modoDisparoManual === 'continuidade' ? 'Disparar Mensagem de Continuidade (Retomada)' : 'Disparar 1ª Mensagem de Contato' }}
                            </h3>
                            <p class="text-xs text-gray-300">Candidato: <b>{{ $primeiroContatoNome }}</b></p>
                        </div>
                    </div>
                    <button type="button" wire:click="$set('modalPrimeiroContatoAberto', false)" class="text-gray-400 hover:text-white">
                        <i class="ph-bold ph-x text-lg"></i>
                    </button>
                </div>

                <div class="p-6 space-y-4 overflow-y-auto custom-scrollbar flex-1">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-2">1. Escolha o Canal de Envio</label>
                        <div class="grid grid-cols-3 gap-2.5">
                            <button type="button" wire:click="$set('primeiroContatoCanal', 'whatsapp')" class="py-2.5 px-3 rounded-xl border text-xs font-extrabold flex items-center justify-center gap-1.5 transition {{ $primeiroContatoCanal === 'whatsapp' ? 'border-emerald-500 bg-emerald-50 text-emerald-700 ring-1 ring-emerald-500' : 'border-gray-200 text-gray-600' }}">
                                <i class="ph-fill ph-whatsapp-logo text-base"></i> Apenas WhatsApp
                            </button>
                            <button type="button" wire:click="$set('primeiroContatoCanal', 'email')" class="py-2.5 px-3 rounded-xl border text-xs font-extrabold flex items-center justify-center gap-1.5 transition {{ $primeiroContatoCanal === 'email' ? 'border-blue-500 bg-blue-50 text-blue-700 ring-1 ring-blue-500' : 'border-gray-200 text-gray-600' }}">
                                <i class="ph-fill ph-envelope-simple text-base"></i> Apenas E-mail
                            </button>
                            <button type="button" wire:click="$set('primeiroContatoCanal', 'ambos')" class="py-2.5 px-3 rounded-xl border text-xs font-extrabold flex items-center justify-center gap-1.5 transition {{ $primeiroContatoCanal === 'ambos' ? 'border-purpura-500 bg-purpura-50 text-purpura-700 ring-1 ring-purpura-500' : 'border-gray-200 text-gray-600' }}">
                                <i class="ph-fill ph-intersect text-base"></i> E-mail + WhatsApp
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1.5">2. Template Compatível *</label>
                        <select wire:model.live="primeiroContatoTemplateId" class="w-full rounded-xl border-gray-300 dark:bg-gray-900 dark:text-white text-xs font-semibold py-2.5 px-3">
                            <option value="">-- Selecione o Template --</option>
                            @foreach($this->templatesPrimeiroContato as $tpl)
                                <option value="{{ $tpl->id }}">[{{ strtoupper($tpl->canal ?? 'EMAIL') }}] {{ $tpl->nome }}</option>
                            @endforeach
                        </select>
                        @error('primeiroContatoTemplateId') <span class="text-xs text-red-500 font-bold block mt-1">{{ $message }}</span> @enderror
                    </div>

                    {{-- PRÉ-VISUALIZAÇÃO DO TEMPLATE SELECIONADO --}}
                    @if($this->templatePrimeiroContatoSelecionado)
                        @php $tplPv = $this->templatePrimeiroContatoSelecionado; @endphp
                        <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 space-y-2">
                            <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-700 pb-2">
                                <span class="text-[10px] font-extrabold uppercase text-purpura-600 flex items-center gap-1">
                                    <i class="ph-fill ph-eye"></i> Pré-visualização do Template
                                </span>
                                <span class="text-[10px] font-mono text-gray-500">{{ $tplPv->assunto }}</span>
                            </div>
                            <div class="prose prose-sm max-w-none text-xs text-gray-700 dark:text-gray-200 max-h-48 overflow-y-auto custom-scrollbar">
                                {!! $tplPv->corpo !!}
                            </div>
                        </div>
                    @endif
                </div>

                <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modalPrimeiroContatoAberto', false)" class="btn btn--secondary btn--medium">Cancelar</button>
                    <button type="button" wire:click="dispararPrimeiroContato" class="btn btn--primary btn--medium bg-emerald-600 hover:bg-emerald-700 border-none flex items-center gap-1.5">
                        <i class="ph-bold ph-paper-plane-tilt"></i> Confirmar e Disparar
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL DE UPLOAD DE DOCUMENTAÇÃO EXIGIDA DIRETO NA LISTAGEM --}}
    @if($modalDocumentacaoAberto)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[160] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.fecharModalDocumentacao()"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg w-full max-w-2xl border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">
                    
                    {{-- Cabeçalho limpo --}}
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-800 flex items-start justify-between gap-4 shrink-0">
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                                Documentação Exigida
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 truncate">
                                {{ $docModalInscricaoNome }}@if(!empty($docModalInscricaoCpf)) · CPF: {{ $docModalInscricaoCpf }}@endif
                            </p>
                        </div>
                        <button type="button" wire:click="fecharModalDocumentacao" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 p-1 rounded transition shrink-0" aria-label="Fechar">
                            <i class="ph ph-x text-base"></i>
                        </button>
                    </div>

                    {{-- Barra de controle de validação por IA --}}
                    <div class="px-5 py-3 bg-gray-50 dark:bg-gray-800/60 border-b border-gray-200 dark:border-gray-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2 shrink-0">
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            Envie ou valide os documentos exigidos para este candidato.
                        </span>

                        <label class="inline-flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer select-none shrink-0">
                            <input type="checkbox" wire:model.live="docModalValidarComIa" class="w-4 h-4 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                            <span class="font-medium">{{ $docModalValidarComIa ? 'Validar com IA' : 'Aprovação direta (sem IA)' }}</span>
                        </label>
                    </div>

                    {{-- Lista vertical de documentos (sem buracos em tela quando há 1 item) --}}
                    <div class="overflow-y-auto custom-scrollbar flex-1 divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($docModalExigidos as $docItem)
                            @php
                                $infoDocM = $docModalArquivosEnviados[$docItem['id']] ?? ['status' => 'pendente'];
                                $stDocM   = $infoDocM['status'] ?? 'pendente';
                                $aprovadoDoc = in_array($stDocM, ['valido_ia', 'aprovado_manual'], true);
                            @endphp
                            <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-gray-50 dark:hover:bg-gray-800/40 transition">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-xs font-semibold text-gray-900 dark:text-white">
                                            {{ $docItem['nome'] }}@if($docItem['is_obrigatorio'])<span class="text-red-500 ml-0.5">*</span>@endif
                                        </span>
                                        <span class="px-2 py-0.5 text-[10px] font-medium rounded border {{ $aprovadoDoc ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800' : ($stDocM === 'pendente' ? 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700' : 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/30 dark:text-red-300 dark:border-red-800') }}">
                                            {{ $aprovadoDoc ? 'Aprovado' : ($stDocM === 'pendente' ? 'Pendente' : 'Em análise / Recusado') }}
                                        </span>
                                    </div>

                                    @if(!empty($docItem['descricao']))
                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $docItem['descricao'] }}</p>
                                    @endif

                                    @if(!empty($infoDocM['motivo_rejeicao']))
                                        <p class="text-xs text-red-600 dark:text-red-400">{{ $infoDocM['motivo_rejeicao'] }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    @if(!empty($infoDocM['arquivo_caminho']))
                                        <a href="{{ asset('storage/' . $infoDocM['arquivo_caminho']) }}" target="_blank" class="px-2.5 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-700 rounded-md hover:bg-gray-50 transition">
                                            Ver arquivo ↗
                                        </a>
                                    @endif

                                    @if(!empty($infoDocM['id']) && !$aprovadoDoc && $pode('inscricao.inscritos.validar_docs'))
                                        <button type="button" wire:click="aprovarDocumentoModalManualmente({{ $docItem['id'] }})" class="px-2.5 py-1.5 text-xs font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-md hover:bg-emerald-100 transition">
                                            Aprovar
                                        </button>
                                    @endif

                                    @if($pode('inscricao.inscritos.enviar_docs'))
                                        <label class="px-3 py-1.5 bg-purpura-600 hover:bg-purpura-700 text-white text-xs font-semibold rounded-md cursor-pointer transition inline-flex items-center gap-1.5">
                                            <i class="ph ph-upload-simple text-sm"></i>
                                            <span wire:loading.remove wire:target="uploadsDocModal.{{ $docItem['id'] }}">
                                                {{ !empty($infoDocM['id']) ? 'Substituir' : 'Enviar arquivo' }}
                                            </span>
                                            <span wire:loading wire:target="uploadsDocModal.{{ $docItem['id'] }}">Enviando...</span>
                                            <input type="file" wire:model="uploadsDocModal.{{ $docItem['id'] }}" accept=".jpg,.jpeg,.png,.webp,.pdf" class="hidden">
                                        </label>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="py-10 px-5 text-center text-xs text-gray-500">
                                Nenhum documento exigido cadastrado para este ciclo.
                            </div>
                        @endforelse
                    </div>

                    {{-- Rodapé --}}
                    <div class="px-5 py-3.5 bg-gray-50 dark:bg-gray-800/60 border-t border-gray-200 dark:border-gray-800 flex flex-wrap items-center justify-between gap-2 shrink-0">
                        <a href="{{ route('inscricoes.show', $docModalInscricaoId) }}" class="text-xs font-medium text-purpura-600 dark:text-purpura-400 hover:underline">
                            Abrir ficha completa do candidato ↗
                        </a>
                        <button type="button" wire:click="fecharModalDocumentacao" class="px-3.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                            Fechar
                        </button>
                    </div>

                </div>
            </div>
        </template>
    @endif

    {{-- MODAL DE VISUALIZAÇÃO E DOWNLOAD DO LAUDO PCD --}}
    @if($modalLaudoPcdAberto && $laudoPcdDados)
        <x-modal
            title="Laudo Médico PcD — {{ $laudoPcdDados['nome'] }}"
            subtitle="CPF: {{ $laudoPcdDados['cpf'] }} • Natureza da Deficiência: {{ $laudoPcdDados['natureza'] }}"
            max-width="4xl"
            close-method="fecharModalLaudoPcd">

            <div class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-xs">
                    <div class="flex items-center gap-2 min-w-0">
                        <i class="ph-fill ph-file-text text-lg text-purpura-600 shrink-0"></i>
                        <span class="font-mono text-gray-700 dark:text-gray-200 truncate">{{ $laudoPcdDados['arquivo_nome'] }}</span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ $laudoPcdDados['url'] }}"
                           target="_blank"
                           class="btn btn--secondary btn--small !h-8">
                            Abrir em nova guia ↗
                        </a>
                        <a href="{{ $laudoPcdDados['url'] }}"
                           download="{{ $laudoPcdDados['arquivo_nome'] }}"
                           class="btn btn--primary btn--small !h-8 bg-purpura-600 hover:bg-purpura-700 border-none">
                            <i class="ph ph-download-simple"></i> Baixar Laudo
                        </a>
                    </div>
                </div>

                <div class="bg-gray-100 dark:bg-gray-950 rounded-lg border border-gray-200 dark:border-gray-800 p-3 flex items-center justify-center min-h-[60vh]">
                    @if($laudoPcdDados['is_pdf'])
                        <iframe src="{{ $laudoPcdDados['url'] }}" class="w-full h-[65vh] rounded border border-gray-300 bg-white"></iframe>
                    @else
                        <img src="{{ $laudoPcdDados['url'] }}" alt="Laudo Médico PcD" class="max-w-full max-h-[65vh] object-contain rounded shadow-sm bg-white p-2">
                    @endif
                </div>

                <div class="flex justify-end pt-3 border-t border-gray-100 dark:border-gray-800">
                    <button type="button" wire:click="fecharModalLaudoPcd" class="btn btn--secondary btn--small">
                        Fechar
                    </button>
                </div>
            </div>
        </x-modal>
    @endif
</div>