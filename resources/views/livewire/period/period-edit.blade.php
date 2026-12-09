@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'encerrar'  => $pode('inscricao.ciclo.encerrar'),
        'detalhar'  => $pode('inscricao.ciclo.detalhar'),
        'regras'    => $pode('inscricao.ciclo.regras'),
        'construir' => $pode('inscricao.ciclo.construir'),
        'editar'    => $pode('inscricao.ciclo.editar'),
        'status'    => $pode('inscricao.ciclo.status'),
    ];

    $unidadesSelSet = array_flip(array_map('strval', $unidadesSelecionadas));
    $cursosSelSet   = array_flip(array_map('strval', $cursosSelecionados));
    $turnosSelSet   = array_flip(array_map('strval', $turnosSelecionados));
    $statusSelSet   = array_flip(array_map('strval', $statusSelecionados));
    $statusById     = $statusDisponiveis->keyBy('id');

    $estruturaEdit = [
        'unidades'         => $unidadesDb->map(fn($uObj) => ['id' => (string) $uObj->id, 'nome' => $uObj->nome])->values()->all(),
        'cursosPorUnidade' => collect($cursosPorUnidadeMap ?? [])->map(
            fn($lista) => array_values(array_map(fn($cObj) => ['id' => (string) $cObj['id'], 'nome' => $cObj['nome']], $lista))
        )->all(),
        'turnosPorUC'      => collect($turnosPorUCMap ?? [])->map(
            fn($lista) => array_values(array_map(fn($tObj) => ['id' => (string) $tObj['id'], 'nome' => $tObj['nome']], $lista))
        )->all(),
    ];
@endphp

<div class="p-6 max-w-7xl mx-auto font-sans relative"
     x-data="{
        abaAtiva: 'geral',
        tipoCiclo: $wire.entangle('tipo_ciclo')
     }"
     wire:poll.15s.visible="pingLock">

    <x-editing-lock-overlay
       :isLockedByOther="$isLockedByOther"
       :lockOwnerName="$lockOwnerName"
       :transferRejected="$transferRejected"
       :hasTransferRequest="$hasTransferRequest"
       :requesterName="$requesterName"
       :transferKey="$this->getTransferKey()"
       :backUrl="route('ciclos.index')"
       backLabel="Voltar para Ciclos"
       contextoDescricao="as configurações deste ciclo" />

    @if($encerrado)
        <div class="mb-5 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-300 dark:border-amber-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <i class="ph-fill ph-archive text-2xl text-amber-600 shrink-0 mt-0.5"></i>
                <div>
                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-300">
                        Ciclo Encerrado — Somente Visualização
                    </h4>
                    <p class="text-xs text-amber-800 dark:text-amber-400 mt-0.5">
                        A edição das configurações e do formulário deste ciclo está bloqueada. As inscrições vinculadas a este ciclo continuam liberadas para gestão e movimentação normalmente.
                    </p>
                </div>
            </div>
            @if($perms['encerrar'])
                <button type="button" wire:click="toggleEncerrado" class="px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-lg shrink-0 transition shadow-2xs flex items-center gap-1.5">
                    <i class="ph-bold ph-lock-key-open"></i> Reabrir Edição do Ciclo
                </button>
            @endif
        </div>
    @endif

    <fieldset @if($isLockedByOther) disabled class="pointer-events-none opacity-60 blur-[2px] transition-all duration-300" @endif>
        <x-page-header
            title="Edição do Ciclo"
            icon="ph ph-calendar-check"
            badge="{{ $encerrado ? 'Encerrado (Somente Leitura)' : 'Administrativo' }}">

            <x-slot name="actions">
                <div class="flex items-center gap-2 flex-wrap justify-end">
                    @if($perms['encerrar'])
                        <button type="button" wire:click="toggleEncerrado" class="btn btn--secondary btn--small {{ $encerrado ? '!bg-amber-50 !border-amber-300 !text-amber-800' : '' }}">
                            <i class="ph-fill {{ $encerrado ? 'ph-lock-key-open' : 'ph-archive' }} text-sm"></i>
                            {{ $encerrado ? 'Reabrir Ciclo' : 'Encerrar Edição do Ciclo' }}
                        </button>
                    @endif

                    @if($perms['detalhar'])
                        <a href="{{ route('ciclos.show', $cicloId) }}" class="btn btn--secondary btn--small !bg-purpura-50 !border-purpura-200 !text-purpura-700">
                            <i class="ph-bold ph-eye text-sm"></i> Ver Detalhes
                        </a>
                    @endif

                    @if($perms['regras'])
                        <a href="{{ route('ciclos.regras', $cicloId) }}" class="btn btn--secondary btn--small !bg-ponkan-50 !border-ponkan-200 !text-ponkan-700">
                            <i class="ph-bold ph-star text-sm"></i> Editar Regras
                        </a>
                    @endif

                    @if($perms['construir'])
                        <a href="{{ route('construtor.campos', ['tipo' => 'ciclo', 'id' => $cicloId]) }}" class="btn btn--secondary btn--small">
                            <i class="ph-bold ph-list-dashes text-sm"></i> Construtor (Campos)
                        </a>
                    @endif

                    <a href="{{ route('ciclos.index') }}" wire:navigate class="btn btn--secondary btn--small ml-2">
                        <i class="ph-bold ph-arrow-left text-sm"></i> Voltar
                    </a>
                </div>
            </x-slot>
        </x-page-header>

        <div class="relative z-10 bg-white dark:bg-gray-800 rounded-t-xl px-4 pt-2 shadow-sm border border-b-0 border-gray-200 dark:border-gray-700">
            <nav class="flex flex-wrap gap-2 -mb-px" aria-label="Abas">
                <button type="button" @click="abaAtiva = 'geral'" :class="abaAtiva === 'geral' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'" class="py-3 px-4 border-b-2 t-label-12-semibold flex items-center gap-2 transition-all">
                    <i class="ph-bold ph-sliders text-base"></i><span>Config. Geral</span>
                </button>
                <button type="button" @click="abaAtiva = 'estrutura'" :class="abaAtiva === 'estrutura' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'" class="py-3 px-4 border-b-2 t-label-12-semibold flex items-center gap-2 transition-all">
                    <i class="ph-bold ph-tree-structure text-base"></i><span>Unidades/Curso/Turno</span>
                    @if(count($turnosSelecionados) > 0)<span class="tag tag--small tag--filled tag--purpura !px-1.5 !py-0.5 !text-[9px]">{{ count($turnosSelecionados) }}</span>@endif
                </button>
                <button type="button" @click="abaAtiva = 'vagas'" :class="abaAtiva === 'vagas' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'" class="py-3 px-4 border-b-2 t-label-12-semibold flex items-center gap-2 transition-all">
                    <i class="ph-bold ph-users-three text-base"></i><span>Distribuição de Vagas</span>
                    @if(count($ofertasVagas) > 0)<span class="tag tag--small tag--filled tag--neutral !px-1.5 !py-0.5 !text-[9px]">{{ count($ofertasVagas) }}</span>@endif
                </button>
                <button type="button" @click="abaAtiva = 'crm'" :class="abaAtiva === 'crm' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'" class="py-3 px-4 border-b-2 t-label-12-semibold flex items-center gap-2 transition-all">
                    <i class="ph-bold ph-funnel text-base"></i><span>Etapas do Ciclo</span>
                    @if(count($statusSelecionados) > 0)<span class="tag tag--small tag--filled tag--neutral !px-1.5 !py-0.5 !text-[9px]">{{ count($statusSelecionados) }}</span>@endif
                </button>
                <button type="button" @click="abaAtiva = 'documentos'" :class="abaAtiva === 'documentos' ? 'border-purpura-600 text-purpura-600 dark:text-purpura-400 dark:border-purpura-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'" class="py-3 px-4 border-b-2 t-label-12-semibold flex items-center gap-2 transition-all">
                    <i class="ph-bold ph-files text-base"></i><span>Documentos Exigidos</span>
                    @if(count($documentosExigidos) > 0)<span class="tag tag--small tag--filled tag--purpura !px-1.5 !py-0.5 !text-[9px]">{{ count($documentosExigidos) }}</span>@endif
                </button>
            </nav>
        </div>

        <form id="formCicloPrincipal" wire:submit.prevent="salvar" @if($encerrado) class="opacity-80" @endif>
            <fieldset @if($encerrado) disabled @endif class="contents">

                {{-- ABA 1: CONFIGURAÇÃO GERAL --}}
                <div x-show="abaAtiva === 'geral'" x-cloak class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col p-6 space-y-6">
                    <div class="border-b border-gray-100 dark:border-gray-700 pb-3">
                        <h3 class="t-body-16-bold text-gray-900 dark:text-white flex items-center gap-2"><i class="ph-fill ph-calendar text-purpura-600"></i> Informações Gerais</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Defina o nome de exibição, a modalidade do ciclo, os semestres e a janela de tempo.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                        <div class="md:col-span-2">
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Nome de Exibição</label>
                            <input type="text" wire:model="nome" placeholder="Ex: 2º Semestre 2026" class="w-full">
                            @error('nome') <span class="text-pitaya-500 text-[10px] font-bold mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Ano *</label>
                            <input type="number" wire:model="ano" class="w-full">
                            @error('ano') <span class="text-pitaya-500 text-[10px] font-bold mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Semestre *</label>
                            <select wire:model="semestre" class="w-full">
                                <option value="1">1º Semestre</option>
                                <option value="2">2º Semestre</option>
                            </select>
                            @error('semestre') <span class="text-pitaya-500 text-[10px] font-bold mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                        <div>
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Modalidade do Ciclo *</label>
                            <select x-model="tipoCiclo" class="w-full">
                                <option value="regular">Regular (URL padrão /inscricao)</option>
                                <option value="customizado">Projeto Customizado (URL própria /inscricao/{slug})</option>
                            </select>
                        </div>

                        <div x-show="tipoCiclo === 'customizado'" x-cloak>
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Slug da URL do Projeto *</label>
                            <div class="flex items-center">
                                <span class="px-3 py-2 bg-gray-100 dark:bg-gray-700 border border-r-0 border-gray-300 dark:border-gray-600 rounded-l-lg text-xs font-mono text-gray-500">/inscricao/</span>
                                <input type="text" wire:model="slug_projeto" placeholder="projeto-verao-2026" class="w-full !rounded-l-none font-mono text-sm">
                            </div>
                            @error('slug_projeto') <span class="text-pitaya-500 text-[10px] font-bold mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                        <div>
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Data e Hora de Abertura *</label>
                            <input type="datetime-local" wire:model="data_inicio" class="w-full">
                            @error('data_inicio') <span class="text-pitaya-500 text-[10px] font-bold mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="t-label-12-semibold text-gray-500 uppercase mb-1 block">Data e Hora de Encerramento *</label>
                            <input type="datetime-local" wire:model="data_fim" class="w-full">
                            @error('data_fim') <span class="text-pitaya-500 text-[10px] font-bold mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Início do Período de Matrícula</label>
                            <input type="datetime-local" wire:model="data_inicio_matricula" class="w-full rounded-lg border-gray-300 dark:bg-gray-800 dark:border-gray-700 text-sm">
                            @error('data_inicio_matricula') <span class="text-xs text-red-500 font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Fim do Período de Matrícula</label>
                            <input type="datetime-local" wire:model="data_fim_matricula" class="w-full rounded-lg border-gray-300 dark:bg-gray-800 dark:border-gray-700 text-sm">
                            @error('data_fim_matricula') <span class="text-xs text-red-500 font-bold">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    {{-- DATAS ADICIONAIS PARA MÉTRICAS --}}
                    <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h4 class="text-xs font-bold text-gray-900 dark:text-white flex items-center gap-1.5">
                                    <i class="ph-bold ph-calendar-plus text-purpura-600"></i> Datas para Métricas (Opcional)
                                </h4>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                    Cadastre intervalos para acompanhar quantos inscritos preencheram o formulário em cada janela. Pode ultrapassar o encerramento do ciclo, mas nunca ser anterior à abertura.
                                </p>
                            </div>
                            @if(!$encerrado && $perms['editar'])
                                <button type="button" wire:click="adicionarDataMetrica" class="btn btn--secondary btn--small shrink-0">
                                    <i class="ph-bold ph-plus"></i> Nova data
                                </button>
                            @endif
                        </div>

                        @if(count($datasMetricas) > 0)
                            <div class="space-y-2.5 pt-1">
                                @foreach($datasMetricas as $dmIndex => $dm)
                                    <div wire:key="pe-dm-{{ $dm['id'] ?? $dmIndex }}" class="p-3 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                                        <div class="md:col-span-5">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">
                                                Descrição do intervalo <span class="text-red-500">*</span>
                                            </label>
                                            <input type="text"
                                                   wire:model="datasMetricas.{{ $dmIndex }}.nome"
                                                   placeholder="Ex: 1ª Onda / Campanha Redes Sociais"
                                                   class="w-full rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-xs">
                                            @error("datasMetricas.{$dmIndex}.nome") <span class="text-[10px] text-red-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                                        </div>

                                        <div class="md:col-span-3">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">
                                                De <span class="text-red-500">*</span>
                                            </label>
                                            <input type="datetime-local"
                                                   wire:model="datasMetricas.{{ $dmIndex }}.data_inicio"
                                                   @if($data_inicio) min="{{ $data_inicio }}" @endif
                                                   class="w-full rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-xs">
                                            @error("datasMetricas.{$dmIndex}.data_inicio") <span class="text-[10px] text-red-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                                        </div>

                                        <div class="md:col-span-3">
                                            <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">
                                                Até <span class="text-gray-400 font-normal normal-case">(opcional)</span>
                                            </label>
                                            <input type="datetime-local"
                                                   wire:model="datasMetricas.{{ $dmIndex }}.data_fim"
                                                   @if(!empty($dm['data_inicio']) || $data_inicio) min="{{ $dm['data_inicio'] ?: $data_inicio }}" @endif
                                                   class="w-full rounded-lg border-gray-300 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-xs">
                                            @error("datasMetricas.{$dmIndex}.data_fim") <span class="text-[10px] text-red-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                                        </div>

                                        <div class="md:col-span-1 flex justify-end md:pt-5">
                                            @if(!$encerrado && $perms['editar'])
                                                <button type="button" wire:click="removerDataMetrica({{ $dmIndex }})" class="p-2 bg-white dark:bg-gray-800 text-red-500 border border-red-200 dark:border-red-800 rounded-lg hover:bg-red-500 hover:text-white transition" title="Remover intervalo">
                                                    <i class="ph-bold ph-trash text-sm"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="space-y-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                        @if($perms['status'])
                            <div class="flex items-center">
                                <input type="checkbox" wire:model="status" id="status" class="w-4 h-4 border-gray-300 rounded text-purpura-600 focus:ring-purpura-500 dark:bg-gray-700 dark:border-gray-600">
                                <label for="status" class="block ml-2 text-xs font-bold text-gray-900 dark:text-gray-300 cursor-pointer">
                                    Ativar este ciclo imediatamente <span x-text="tipoCiclo === 'regular' ? '(desativará outros ciclos regulares ativos)' : '(projetos customizados não desativam o ciclo regular)'"></span>
                                </label>
                            </div>
                        @endif

                        <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <span class="block text-xs font-bold text-gray-900 dark:text-white">
                                        Criar acesso ao concluir o formulário
                                    </span>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                        Cria e ativa automaticamente o acesso do estudante assim que ele concluir o formulário ou a 1ª fase configurada.
                                    </p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" wire:model="liberar_acesso_estudante" class="sr-only peer">
                                    <div class="w-9 h-5 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:bg-purpura-600 peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all"></div>
                                </label>
                            </div>

                            <div class="pt-3 border-t border-gray-200 dark:border-gray-700 flex flex-col md:flex-row md:items-center justify-between gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-900 dark:text-white">
                                        Status da inscrição que cria o acesso do estudante
                                    </label>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                        Opcional. Quando a inscrição for movida para este status, o acesso do estudante será criado automaticamente.
                                    </p>
                                </div>
                                <div class="w-full md:w-72 shrink-0">
                                    <select wire:model="status_acesso_estudante_id" class="w-full text-xs font-semibold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2">
                                        <option value="">Nenhum (não criar por status)</option>
                                        @foreach($statusDisponiveis as $stAcesso)
                                            @if(empty($statusSelSet) || isset($statusSelSet[(string) $stAcesso->id]))
                                                <option value="{{ $stAcesso->id }}">{{ $stAcesso->nome }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ABA 2: ESTRUTURA ACADÊMICA (NAVEGAÇÃO 0ms EM ALPINE + SYNC SEM N+1) --}}
                <div x-show="abaAtiva === 'estrutura'"
                     x-cloak
                     x-data="{
                        estrutura: @js($estruturaEdit),
                        unidadesSel: $wire.entangle('unidadesSelecionadas').live,
                        cursosSel: $wire.entangle('cursosSelecionados').live,
                        turnosSel: $wire.entangle('turnosSelecionados').live,
                        activeUnidadeId: @js($activeUnidadeId ? (string) $activeUnidadeId : null),
                        activeCursoId: @js($activeCursoId ? (string) $activeCursoId : null),
                        get unidadesNorm() {
                            return (this.unidadesSel || []).map(String);
                        },
                        get cursosNorm() {
                            return (this.cursosSel || []).map(String);
                        },
                        get turnosNorm() {
                            return (this.turnosSel || []).map(String);
                        },
                        get cursosAtivos() {
                            if (!this.activeUnidadeId) return [];
                            return this.estrutura.cursosPorUnidade[this.activeUnidadeId] || [];
                        },
                        get turnosAtivos() {
                            if (!this.activeUnidadeId || !this.activeCursoId) return [];
                            return this.estrutura.turnosPorUC[this.activeUnidadeId + '-' + this.activeCursoId] || [];
                        },
                        toggleUnidade(uId) {
                            uId = String(uId);
                            const atual = this.unidadesNorm;
                            this.unidadesSel = atual.includes(uId)
                                ? atual.filter(v => v !== uId)
                                : [...atual, uId];
                            this.activeUnidadeId = uId;
                            this.activeCursoId = null;
                        },
                        toggleCurso(cId) {
                            const cKey = String(this.activeUnidadeId) + '-' + String(cId);
                            const atual = this.cursosNorm;
                            this.cursosSel = atual.includes(cKey)
                                ? atual.filter(v => v !== cKey)
                                : [...atual, cKey];
                            this.activeCursoId = String(cId);
                        },
                        toggleTurno(tId) {
                            const tKey = String(this.activeUnidadeId) + '-' + String(this.activeCursoId) + '-' + String(tId);
                            const atual = this.turnosNorm;
                            this.turnosSel = atual.includes(tKey)
                                ? atual.filter(v => v !== tKey)
                                : [...atual, tKey];
                        },
                        contarTurnos(cId) {
                            const prefixo = String(this.activeUnidadeId) + '-' + String(cId) + '-';
                            return this.turnosNorm.filter(v => v.startsWith(prefixo)).length;
                        }
                     }"
                     class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col overflow-hidden">

                    <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-gray-900 dark:text-white flex items-center gap-1.5">
                                <i class="ph-fill ph-tree-structure text-purpura-500"></i> Estrutura Acadêmica (Unidade → Curso → Turno)
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Selecione a Unidade, depois os Cursos da Unidade e os Turnos específicos. Cada combinação gera automaticamente uma linha na aba de Distribuição de Vagas.</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-purpura-50 text-purpura-700 border border-purpura-200 shrink-0">
                            <span x-text="unidadesNorm.length"></span> unidade(s) • <span x-text="turnosNorm.length"></span> combinação(ões)
                        </span>
                    </div>

                    <div class="flex flex-col md:flex-row h-[420px] bg-white dark:bg-gray-800 border-t-0 border-gray-200 dark:border-gray-700">
                        {{-- COLUNA 1: UNIDADES --}}
                        <div class="flex-1 flex flex-col border-b md:border-b-0 md:border-r border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
                            <div class="p-3 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-bold uppercase text-gray-500 tracking-wider">
                                1. Unidades Ofertadas
                            </div>
                            <div class="flex-1 overflow-y-auto p-2 custom-scrollbar space-y-1">
                                <template x-for="u in estrutura.unidades" :key="u.id">
                                    <div @click="activeUnidadeId = u.id; activeCursoId = null"
                                         :class="activeUnidadeId === u.id ? 'bg-purpura-50 dark:bg-purpura-900/30 ring-1 ring-purpura-200 dark:ring-purpura-800' : 'hover:bg-gray-50 dark:hover:bg-gray-700'"
                                         class="flex items-center justify-between p-2.5 rounded-lg cursor-pointer transition">
                                        <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0" @click.stop>
                                            <input type="checkbox"
                                                   :checked="unidadesNorm.includes(u.id)"
                                                   @change="toggleUnidade(u.id)"
                                                   class="w-4 h-4 border-gray-300 rounded text-purpura-600 focus:ring-purpura-500 dark:bg-gray-700 dark:border-gray-600">
                                            <span class="text-sm font-bold truncate"
                                                  :class="activeUnidadeId === u.id ? 'text-purpura-700 dark:text-purpura-400' : 'text-gray-700 dark:text-gray-300'"
                                                  x-text="u.nome"></span>
                                        </label>
                                        <i class="ph ph-caret-right text-lg shrink-0"
                                           :class="activeUnidadeId === u.id ? 'text-purpura-500' : 'text-gray-300 dark:text-gray-600'"></i>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- COLUNA 2: CURSOS DA UNIDADE --}}
                        <div class="flex-1 flex flex-col border-b md:border-b-0 md:border-r border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/80">
                            <div class="p-3 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-bold uppercase text-gray-500 tracking-wider">
                                2. Cursos da Unidade
                            </div>
                            <div class="flex-1 overflow-y-auto p-2 custom-scrollbar space-y-1">
                                <template x-if="activeUnidadeId">
                                    <div class="space-y-1">
                                        <template x-for="c in cursosAtivos" :key="activeUnidadeId + '-' + c.id">
                                            <div @click="activeCursoId = c.id"
                                                 :class="activeCursoId === c.id ? 'bg-purpura-50 dark:bg-purpura-900/30 ring-1 ring-purpura-200 dark:ring-purpura-800' : 'hover:bg-white dark:hover:bg-gray-700'"
                                                 class="flex items-center justify-between p-2.5 rounded-lg cursor-pointer transition">
                                                <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0" @click.stop>
                                                    <input type="checkbox"
                                                           :checked="cursosNorm.includes(activeUnidadeId + '-' + c.id)"
                                                           @change="toggleCurso(c.id)"
                                                           class="w-4 h-4 border-gray-300 rounded text-purpura-600 focus:ring-purpura-500 dark:bg-gray-700 dark:border-gray-600">
                                                    <span class="text-sm font-bold truncate"
                                                          :class="activeCursoId === c.id ? 'text-purpura-700 dark:text-purpura-400' : 'text-gray-700 dark:text-gray-300'"
                                                          x-text="c.nome"></span>
                                                </label>
                                                <div class="flex items-center gap-1.5 shrink-0">
                                                    <span x-show="contarTurnos(c.id) > 0"
                                                          x-text="contarTurnos(c.id)"
                                                          class="px-2 py-0.5 text-[10px] font-extrabold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200"></span>
                                                    <i class="ph ph-caret-right text-lg"
                                                       :class="activeCursoId === c.id ? 'text-purpura-500' : 'text-gray-300 dark:text-gray-600'"></i>
                                                </div>
                                            </div>
                                        </template>
                                        <div x-show="cursosAtivos.length === 0" class="py-16 text-center text-gray-400 text-xs">
                                            Nenhum curso vinculado a esta unidade.
                                        </div>
                                    </div>
                                </template>
                                <div x-show="!activeUnidadeId" class="h-full flex flex-col items-center justify-center text-gray-400 dark:text-gray-500 opacity-60">
                                    <i class="ph ph-buildings text-3xl mb-2"></i>
                                    <span class="text-xs font-bold uppercase tracking-wider">Selecione uma Unidade</span>
                                </div>
                            </div>
                        </div>

                        {{-- COLUNA 3: TURNOS DO CURSO NAQUELA UNIDADE --}}
                        <div class="flex-1 flex flex-col bg-gray-50 dark:bg-gray-900/30">
                            <div class="p-3 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-bold uppercase text-gray-500 tracking-wider">
                                3. Turnos na Unidade
                            </div>
                            <div class="flex-1 overflow-y-auto p-2 custom-scrollbar space-y-1">
                                <template x-if="activeUnidadeId && activeCursoId">
                                    <div class="space-y-1">
                                        <template x-for="t in turnosAtivos" :key="activeUnidadeId + '-' + activeCursoId + '-' + t.id">
                                            <div class="flex items-center p-2.5 rounded-lg transition hover:bg-white dark:hover:bg-gray-700">
                                                <label class="flex items-center gap-2 cursor-pointer flex-1">
                                                    <input type="checkbox"
                                                           :checked="turnosNorm.includes(activeUnidadeId + '-' + activeCursoId + '-' + t.id)"
                                                           @change="toggleTurno(t.id)"
                                                           class="w-4 h-4 border-gray-300 rounded text-purpura-600 focus:ring-purpura-500 dark:bg-gray-700 dark:border-gray-600">
                                                    <span class="text-sm font-bold text-gray-700 dark:text-gray-300" x-text="t.nome"></span>
                                                </label>
                                            </div>
                                        </template>
                                        <div x-show="turnosAtivos.length === 0" class="py-16 text-center text-gray-400 p-4 text-xs">
                                            Nenhum turno habilitado para este curso nesta unidade.
                                        </div>
                                    </div>
                                </template>
                                <div x-show="!activeUnidadeId || !activeCursoId" class="h-full flex flex-col items-center justify-center text-gray-400 dark:text-gray-500 opacity-60">
                                    <i class="ph ph-graduation-cap text-3xl mb-2"></i>
                                    <span class="text-xs font-bold uppercase tracking-wider">Selecione um Curso</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ABA 3: DISTRIBUIÇÃO DE VAGAS (ZERO N+1 + META CALCULADA NO CLIENTE) --}}
                <div x-show="abaAtiva === 'vagas'" x-cloak class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col overflow-hidden">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between border-b border-gray-100 dark:border-gray-700 p-4 gap-3 bg-gray-50/40 dark:bg-gray-900/20">
                        <div>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <i class="ph-fill ph-users-three text-purpura-500"></i> Distribuição de Vagas
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Defina a quantidade de vagas, meta e restrições de idade para cada combinação selecionada.
                            </p>
                        </div>
                        @if($perms['editar'])
                            <button type="button" wire:click="addOferta" class="px-3.5 py-2 bg-purpura-50 text-purpura-700 hover:bg-purpura-100 border border-purpura-200 dark:bg-purpura-900/40 dark:text-purpura-300 dark:border-purpura-700 text-xs font-bold rounded-lg transition flex items-center gap-1.5 shadow-sm">
                                <i class="ph-bold ph-plus text-sm"></i> Adicionar Linha Manual
                            </button>
                        @endif
                    </div>

                    <div class="space-y-3 p-6">
                        @forelse($ofertasVagas as $index => $oferta)
                            @php
                                $uIdOf = (string) ($oferta['unidade_id'] ?? '');
                                $cIdOf = (string) ($oferta['curso_id'] ?? '');
                            @endphp
                            <div wire:key="pedit-oferta-{{ $index }}" class="p-3.5 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm flex flex-col xl:flex-row gap-3 items-end transition-colors hover:border-purpura-300">
                                <div class="flex-1 w-full">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Unidade</label>
                                    <select wire:model.live="ofertasVagas.{{ $index }}.unidade_id" class="w-full text-xs font-bold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500">
                                        <option value="">Selecione...</option>
                                        @foreach($unidadesDb as $uObj)
                                            @if(isset($unidadesSelSet[(string) $uObj->id]))
                                                <option value="{{ $uObj->id }}">{{ $uObj->nome }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>

                                <div class="flex-1 w-full">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Curso</label>
                                    <select wire:model.live="ofertasVagas.{{ $index }}.curso_id" class="w-full text-xs font-bold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500" @if($uIdOf === '') disabled @endif>
                                        <option value="">Selecione...</option>
                                        @if($uIdOf !== '')
                                            @foreach($cursosPorUnidadeMap[$uIdOf] ?? [] as $cObj)
                                                @if(isset($cursosSelSet["{$uIdOf}-{$cObj['id']}"]) || isset($cursosSelSet[(string) $cObj['id']]))
                                                    <option value="{{ $cObj['id'] }}">{{ $cObj['nome'] }}</option>
                                                @endif
                                            @endforeach
                                        @endif
                                    </select>
                                </div>

                                <div class="flex-1 w-full">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Turno</label>
                                    <select wire:model="ofertasVagas.{{ $index }}.turno_id" class="w-full text-xs font-bold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500" @if($cIdOf === '') disabled @endif>
                                        <option value="">Selecione...</option>
                                        @if($uIdOf !== '' && $cIdOf !== '')
                                            @foreach($turnosPorUCMap["{$uIdOf}-{$cIdOf}"] ?? [] as $tObj)
                                                @if(isset($turnosSelSet["{$uIdOf}-{$cIdOf}-{$tObj['id']}"]) || isset($turnosSelSet[(string) $tObj['id']]))
                                                    <option value="{{ $tObj['id'] }}">{{ $tObj['nome'] }}</option>
                                                @endif
                                            @endforeach
                                        @endif
                                    </select>
                                </div>

                                <div class="w-full xl:w-20 shrink-0">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1 text-center">Vagas *</label>
                                    <input type="number"
                                           wire:model="ofertasVagas.{{ $index }}.vagas"
                                           @input="const v = $event.target.value; if (v !== '' && !isNaN(v)) { $wire.set('ofertasVagas.{{ $index }}.meta', Number(v) * 3, false); }"
                                           min="0"
                                           class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 text-center font-black text-purpura-600 focus:ring-purpura-500">
                                </div>
                                <div class="w-full xl:w-20 shrink-0">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1 text-center text-ponkan-600">Meta</label>
                                    <input type="number" wire:model="ofertasVagas.{{ $index }}.meta" placeholder="-" class="w-full text-sm rounded-lg border-ponkan-200 dark:border-ponkan-800 dark:bg-gray-700 dark:text-white py-2 focus:ring-ponkan-500 font-bold text-center">
                                </div>
                                <div class="w-full xl:w-20 shrink-0">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1 text-center">Id. Mín</label>
                                    <input type="number" wire:model="ofertasVagas.{{ $index }}.idade_min" min="0" placeholder="Livre" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500 font-semibold text-center">
                                </div>
                                <div class="w-full xl:w-20 shrink-0">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1 text-center">Id. Máx</label>
                                    <input type="number" wire:model="ofertasVagas.{{ $index }}.idade_max" min="0" placeholder="Livre" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500 font-semibold text-center">
                                </div>

                                @if($perms['editar'])
                                    <div class="w-full xl:w-auto">
                                        <button type="button" wire:click="removeOferta({{ $index }})" class="w-full xl:w-auto p-2 bg-white dark:bg-gray-800 text-red-500 border border-red-200 dark:border-red-800 rounded-lg flex items-center justify-center shadow-sm hover:bg-red-500 hover:text-white transition" title="Remover Oferta">
                                            <i class="ph-bold ph-trash text-base"></i>
                                        </button>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="p-8 text-center border-2 border-dashed border-gray-200 dark:border-gray-700 rounded-xl bg-gray-50 dark:bg-gray-900/30">
                                <i class="ph ph-warning-circle text-4xl text-gray-400 mb-2"></i>
                                <p class="text-sm font-bold text-gray-600 dark:text-gray-400">Nenhuma oferta de vaga configurada neste ciclo.</p>
                                <p class="text-xs text-gray-500 mt-0.5">Marque as combinações na aba Unidades/Curso/Turno para gerar as linhas automaticamente.</p>
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- ABA 4: ETAPAS DO CICLO (CRM — SORTABLEJS SOB DEMANDA) --}}
                <div x-show="abaAtiva === 'crm'" x-cloak class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col overflow-hidden">
                    <div class="w-full"
                         x-data="{
                            sortableInicializado: false,
                            initSortable() {
                                if (this.sortableInicializado || !this.$refs.statusList) return;
                                const start = () => {
                                    if (!this.$refs.statusList || this.sortableInicializado) return;
                                    this.sortableInicializado = true;
                                    new Sortable(this.$refs.statusList, {
                                        animation: 150,
                                        handle: '.drag-handle',
                                        ghostClass: 'opacity-50',
                                        onEnd: () => {
                                            let items = Array.from(this.$refs.statusList.children).map(el => el.dataset.id);
                                            $wire.atualizarOrdemStatus(items);
                                        }
                                    });
                                };
                                if (typeof Sortable !== 'undefined') {
                                    start();
                                    return;
                                }
                                if (!document.getElementById('sortablejs-cdn')) {
                                    const s = document.createElement('script');
                                    s.id = 'sortablejs-cdn';
                                    s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js';
                                    s.onload = start;
                                    document.head.appendChild(s);
                                } else {
                                    const timer = setInterval(() => {
                                        if (typeof Sortable !== 'undefined') {
                                            clearInterval(timer);
                                            start();
                                        }
                                    }, 100);
                                }
                            }
                         }"
                         x-effect="if (abaAtiva === 'crm') $nextTick(() => initSortable())">

                        <div class="flex flex-col md:flex-row items-start md:items-center justify-between p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/20 gap-4">
                            <div>
                                <h3 class="text-base font-bold text-gray-900 dark:text-white m-0 flex items-center gap-2">
                                    <i class="ph-fill ph-funnel text-purpura-500"></i> Etapas do Ciclo
                                </h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Status de Inscrições disponíveis no Ciclo.</p>
                            </div>

                            <div class="flex items-center gap-2 w-full md:w-auto">
                                <select wire:model="novoStatusSelecionado" class="flex-1 md:w-56 text-xs font-bold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500">
                                    <option value="">Adicionar etapa ao funil...</option>
                                    @foreach($statusDisponiveis as $st)
                                        @if(!isset($statusSelSet[(string) $st->id]))
                                            <option value="{{ $st->id }}">{{ $st->nome }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button type="button" wire:click="adicionarStatusPipeline" class="bg-purpura-600 text-white hover:bg-purpura-700 px-3.5 py-2 rounded-lg font-bold text-xs transition flex items-center gap-1 shadow-sm">
                                    <i class="ph-bold ph-plus"></i> Inserir
                                </button>
                            </div>
                        </div>

                        <div x-ref="statusList" class="flex flex-col gap-2 p-6">
                            @forelse($statusSelecionados as $index => $statusId)
                                @php $statusObj = $statusById->get((int) $statusId); @endphp
                                @if($statusObj)
                                    <div data-id="{{ $statusId }}" wire:key="status-pipeline-{{ $statusId }}" class="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-lg group transition-colors hover:border-purpura-300">
                                        <div class="flex items-center gap-3">
                                            <i class="ph-bold ph-dots-six-vertical text-gray-400 cursor-grab active:cursor-grabbing drag-handle text-xl hover:text-gray-700 dark:hover:text-gray-200"></i>
                                            <span class="flex items-center justify-center w-6 h-6 rounded-full bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 text-[10px] font-black">
                                                {{ $index + 1 }}
                                            </span>
                                            <span class="font-bold text-sm text-gray-800 dark:text-gray-200">{{ $statusObj->nome }}</span>
                                        </div>
                                        <button type="button" wire:click="removerStatusPipeline('{{ $statusId }}')" class="text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/30 p-1.5 rounded-lg transition" title="Remover Etapa">
                                            <i class="ph-bold ph-trash text-base"></i>
                                        </button>
                                    </div>
                                @endif
                            @empty
                                <div class="text-center p-8 border-2 border-dashed border-gray-200 dark:border-gray-700 rounded-xl text-gray-400">
                                    Nenhum status configurado para a pipeline deste ciclo.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                {{-- ABA 5: DOCUMENTOS EXIGIDOS --}}
                <div x-show="abaAtiva === 'documentos'" x-cloak class="bg-white dark:bg-gray-800 rounded-b-xl shadow-sm border border-gray-200 dark:border-gray-700 relative z-0 -mt-px flex flex-col overflow-hidden">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between border-b border-gray-100 dark:border-gray-700 p-4 gap-3 bg-gray-50/40 dark:bg-gray-900/20">
                        <div>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                <i class="ph-fill ph-files text-purpura-500"></i> Documentos exigidos no Portal de Matrícula
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Defina em qual status o envio será liberado e quais documentos serão solicitados aos candidatos deste ciclo.
                            </p>
                        </div>

                        @if($perms['editar'])
                            <button type="button" wire:click="addDocumento" class="px-3.5 py-2 bg-purpura-50 text-purpura-700 hover:bg-purpura-100 border border-purpura-200 dark:bg-purpura-900/40 dark:text-purpura-300 dark:border-purpura-700 text-xs font-bold rounded-lg transition flex items-center gap-1.5 shadow-sm">
                                <i class="ph-bold ph-plus text-sm"></i> Novo Documento
                            </button>
                        @endif
                    </div>

                    <div class="px-6 pt-5 pb-2">
                        <div class="p-4 rounded-xl bg-purpura-50/50 dark:bg-purpura-900/15 border border-purpura-200 dark:border-purpura-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <div>
                                <label class="block text-xs font-extrabold uppercase tracking-wider text-purpura-900 dark:text-purpura-300 flex items-center gap-1.5">
                                    <i class="ph-fill ph-lock-key-open text-purpura-600 text-base"></i>
                                    Status da Inscrição que Habilita o Upload de Documentos
                                </label>
                                <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5">
                                    Quando a inscrição for movida para este status, o botão de envio da documentação exigida será liberado na Listagem de Inscrições e na Ficha de Detalhes.
                                </p>
                            </div>
                            <div class="w-full md:w-72 shrink-0">
                                <select wire:model="status_documentacao_id" class="w-full text-xs font-bold rounded-lg border-purpura-300 dark:border-purpura-700 dark:bg-gray-800 dark:text-white py-2 focus:ring-purpura-500">
                                    <option value="">Selecione o status gatilho...</option>
                                    @foreach($statusDisponiveis as $stDoc)
                                        @if(empty($statusSelSet) || isset($statusSelSet[(string) $stDoc->id]))
                                            <option value="{{ $stDoc->id }}">{{ $stDoc->nome }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 p-6">
                        @forelse($documentosExigidos as $index => $doc)
                            <div wire:key="pedit-doc-{{ $doc['id'] ?? 'new-'.$index }}" class="p-3.5 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm flex flex-col md:flex-row gap-4 items-end transition-colors hover:border-purpura-300">
                                <div class="flex-1 w-full md:w-1/3">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Nome do Documento <span class="text-red-500">*</span></label>
                                    <input type="text" wire:model="documentosExigidos.{{ $index }}.nome" placeholder="Ex: RG Frente e Verso" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500 font-bold">
                                    @error("documentosExigidos.$index.nome") <span class="text-[10px] text-red-500 font-bold block mt-1">{{ $message }}</span> @enderror
                                </div>

                                <div class="flex-1 w-full md:w-1/2">
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Instruções aos Alunos</label>
                                    <input type="text" wire:model="documentosExigidos.{{ $index }}.descricao" placeholder="Ex: Foto nítida e sem reflexos" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white py-2 focus:ring-purpura-500">
                                </div>

                                <div class="w-full md:w-auto flex items-center justify-between gap-4 pb-1.5">
                                    <label class="flex items-center cursor-pointer select-none">
                                        <input type="checkbox" wire:model="documentosExigidos.{{ $index }}.is_obrigatorio" class="w-4 h-4 rounded text-purpura-600 border-gray-300 focus:ring-purpura-500">
                                        <span class="ml-2 text-xs font-bold text-gray-700 dark:text-gray-300">Obrigatório</span>
                                    </label>

                                    @if($perms['editar'])
                                        <button type="button" wire:click="removeDocumento({{ $index }})" class="p-2 bg-white dark:bg-gray-800 text-red-500 border border-red-200 dark:border-red-800 rounded-lg shadow-sm hover:bg-red-500 hover:text-white transition" title="Remover Documento">
                                            <i class="ph-bold ph-trash text-base"></i>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center border-2 border-dashed border-gray-200 dark:border-gray-700 rounded-xl bg-gray-50 dark:bg-gray-900/30">
                                <i class="ph ph-files text-4xl text-gray-400 mb-2"></i>
                                <p class="text-sm font-bold text-gray-600 dark:text-gray-400">Nenhum documento exigido neste ciclo.</p>
                                <p class="text-xs text-gray-500 mt-0.5">Adicione exigências documentais para ativar o portal de validação automática por IA.</p>
                            </div>
                        @endforelse
                    </div>
                </div>

                @if(!$encerrado && $perms['editar'])
                    <div class="flex items-center justify-between bg-white dark:bg-gray-800 p-4 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm mt-6">
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-medium"></span>
                        <button type="submit" wire:loading.attr="disabled" class="btn btn--primary btn--large uppercase tracking-wider disabled:opacity-60">
                            <i class="ph-bold ph-floppy-disk text-base" wire:loading.remove wire:target="salvar"></i>
                            <i class="ph-bold ph-spinner animate-spin text-base" wire:loading wire:target="salvar"></i>
                            <span wire:loading.remove wire:target="salvar">Salvar Ciclo</span>
                            <span wire:loading wire:target="salvar">Salvando...</span>
                        </button>
                    </div>
                @endif
            </fieldset>
        </form>
    </fieldset>

</div>