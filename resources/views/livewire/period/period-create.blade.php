@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $podeConstruir = feature('inscricao.ciclo.construir') && ($isDev || ($u && $u->can('inscricao.ciclo.construir')));

    $passosLista = [
        1 => ['titulo' => 'Informações Gerais', 'desc' => 'Nome, modalidade e datas'],
        2 => ['titulo' => 'Estrutura Acadêmica', 'desc' => 'Unidades, cursos e turnos'],
        3 => ['titulo' => 'Distribuição de Vagas', 'desc' => 'Capacidade e faixa etária'],
        4 => ['titulo' => 'Etapas do Ciclo', 'desc' => 'Funil de status (CRM)'],
        5 => ['titulo' => 'Documentos Exigidos', 'desc' => 'Exigências de matrícula'],
        6 => ['titulo' => 'Conclusão', 'desc' => 'Formulários e liberação'],
    ];
@endphp

<div class="w-full pb-8 font-sans">

    <x-page-header
        title="Assistente de Configuração de Ciclo"
        subtitle="Preencha os passos sequenciais para estruturar o processo seletivo."
        icon="ph ph-calendar-plus"
        :breadcrumbs="$breadcrumbs">

        <x-slot name="actions">
            <a href="{{ route('ciclos.index') }}" wire:navigate class="btn btn--secondary btn--small">
                <i class="ph ph-arrow-left text-sm"></i> Voltar para Ciclos
            </a>
        </x-slot>
    </x-page-header>

    <div class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden flex flex-col lg:flex-row min-h-[600px]">

        {{-- MENU LATERAL ESQUERDO (PASSOS) --}}
        <aside class="w-full lg:w-72 bg-white dark:bg-gray-800 border-b lg:border-b-0 lg:border-r border-gray-200 dark:border-gray-700 p-4 lg:p-5 flex lg:flex-col gap-1.5 shrink-0 overflow-x-auto lg:overflow-y-auto custom-scrollbar">
            @foreach($passosLista as $num => $info)
                <div wire:click="irParaPasso({{ $num }})"
                     class="flex items-start gap-3 p-2.5 rounded-lg transition cursor-pointer shrink-0 min-w-[180px] lg:min-w-0 {{ $passoAtual === $num ? 'bg-gray-100 dark:bg-gray-700/70 font-semibold' : ($cicloIdEmEdicao && $num < $passoAtual ? 'hover:bg-gray-50 dark:hover:bg-gray-700/40' : 'opacity-50 pointer-events-none') }}">
                    <div class="flex items-center justify-center w-6 h-6 rounded-full text-xs font-semibold shrink-0 {{ $passoAtual === $num ? 'bg-purpura-600 text-white' : ($cicloIdEmEdicao && $num < $passoAtual ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-400') }}">
                        @if($cicloIdEmEdicao && $num < $passoAtual)
                            <i class="ph ph-check"></i>
                        @else
                            {{ $num }}
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h4 class="text-xs font-semibold {{ $passoAtual === $num ? 'text-gray-900 dark:text-white' : 'text-gray-700 dark:text-gray-300' }}">{{ $info['titulo'] }}</h4>
                        <p class="text-[11px] text-gray-400 dark:text-gray-500 leading-tight mt-0.5">{{ $info['desc'] }}</p>
                    </div>
                </div>
            @endforeach
        </aside>

        {{-- CONTEÚDO PRINCIPAL DO PASSO --}}
        <div class="flex-1 p-5 sm:p-6 md:p-8 bg-gray-50 dark:bg-gray-900/60 flex flex-col justify-between min-w-0">
            <div class="max-w-4xl mx-auto w-full">

                {{-- PASSO 1: DADOS BÁSICOS --}}
                @if($passoAtual === 1)
                    @php
                        $inputCicloClass = 'w-full h-10 px-3.5 py-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-white border border-gray-300 dark:border-gray-600 rounded-lg shadow-2xs focus:outline-none focus:ring-2 focus:ring-purpura-500/20 focus:border-purpura-500 transition-colors';
                    @endphp
                    <div x-data="{ tipoCiclo: $wire.entangle('tipo_ciclo') }"
                         class="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-5">
                        <div class="border-b border-gray-100 dark:border-gray-700 pb-3">
                            <h3 class="text-sm font-bold text-gray-900 dark:text-white">Passo 1: Informações Básicas</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Defina o nome de exibição, a modalidade do processo seletivo e as datas de abertura e encerramento.</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="md:col-span-3">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Nome do Ciclo</label>
                                <input type="text" wire:model="nome" placeholder="Ex: Processo Seletivo 2026.2" class="{{ $inputCicloClass }}">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Ano <span class="text-red-500">*</span></label>
                                <input type="number" wire:model="ano" class="{{ $inputCicloClass }}">
                                @error('ano') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Semestre <span class="text-red-500">*</span></label>
                                <select wire:model="semestre" class="{{ $inputCicloClass }}">
                                    <option value="1">1º Semestre</option>
                                    <option value="2">2º Semestre</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Modalidade <span class="text-red-500">*</span></label>
                                <select x-model="tipoCiclo" class="{{ $inputCicloClass }}">
                                    <option value="regular">Regular (/inscricao)</option>
                                    <option value="customizado">Projeto Customizado</option>
                                </select>
                            </div>
                        </div>

                        <div x-show="tipoCiclo === 'customizado'" x-cloak class="p-4 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Slug do Projeto (URL Exclusiva) <span class="text-red-500">*</span></label>
                            <div class="flex items-center">
                                <span class="h-10 px-3 inline-flex items-center bg-gray-100 dark:bg-gray-800 border border-r-0 border-gray-300 dark:border-gray-600 rounded-l-lg text-xs font-mono text-gray-500">/inscricao/</span>
                                <input type="text" wire:model="slug_projeto" placeholder="projeto-verao-2026" class="{{ $inputCicloClass }} !rounded-l-none font-mono">
                            </div>
                            <p class="text-[11px] text-gray-500 mt-1">Este ciclo poderá ficar ativo simultaneamente com o ciclo regular em seu próprio endereço.</p>
                            @error('slug_projeto') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Data e Hora de Abertura <span class="text-red-500">*</span></label>
                                <input type="datetime-local" wire:model="data_inicio" class="{{ $inputCicloClass }}">
                                @error('data_inicio') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Data e Hora de Encerramento <span class="text-red-500">*</span></label>
                                <input type="datetime-local" wire:model="data_fim" class="{{ $inputCicloClass }}">
                                @error('data_fim') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Início do Período de Matrícula</label>
                                <input type="datetime-local" wire:model="data_inicio_matricula" class="{{ $inputCicloClass }}">
                                @error('data_inicio_matricula') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Fim do Período de Matrícula</label>
                                <input type="datetime-local" wire:model="data_fim_matricula" class="{{ $inputCicloClass }}">
                                @error('data_fim_matricula') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- DATAS ADICIONAIS PARA MÉTRICAS --}}
                        <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-semibold text-gray-900 dark:text-white">Datas para Métricas (Opcional)</h4>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                        Defina intervalos personalizados para acompanhar quantos inscritos preencheram o formulário em cada período. Pode ultrapassar o encerramento do ciclo, mas nunca ser anterior à abertura.
                                    </p>
                                </div>
                                <button type="button" wire:click="adicionarDataMetrica" class="btn btn--secondary btn--small shrink-0">
                                    <i class="ph ph-plus"></i> Nova data
                                </button>
                            </div>

                            @if(count($datasMetricas) > 0)
                                <div class="space-y-2.5 pt-1">
                                    @foreach($datasMetricas as $dmIndex => $dm)
                                        <div wire:key="pc-dm-{{ $dm['id'] ?? $dmIndex }}" class="p-3 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                                            <div class="md:col-span-5">
                                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-300 mb-1">
                                                    Descrição do intervalo <span class="text-red-500">*</span>
                                                </label>
                                                <input type="text"
                                                       wire:model="datasMetricas.{{ $dmIndex }}.nome"
                                                       placeholder="Ex: 1ª Onda / Campanha Redes Sociais"
                                                       class="{{ $inputCicloClass }}">
                                                @error("datasMetricas.{$dmIndex}.nome") <span class="text-[11px] text-red-600 mt-1 block">{{ $message }}</span> @enderror
                                            </div>

                                            <div class="md:col-span-3">
                                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-300 mb-1">
                                                    De <span class="text-red-500">*</span>
                                                </label>
                                                <input type="datetime-local"
                                                       wire:model="datasMetricas.{{ $dmIndex }}.data_inicio"
                                                       @if($data_inicio) min="{{ $data_inicio }}" @endif
                                                       class="{{ $inputCicloClass }}">
                                                @error("datasMetricas.{$dmIndex}.data_inicio") <span class="text-[11px] text-red-600 mt-1 block">{{ $message }}</span> @enderror
                                            </div>

                                            <div class="md:col-span-3">
                                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-300 mb-1">
                                                    Até <span class="text-gray-400 font-normal">(opcional)</span>
                                                </label>
                                                <input type="datetime-local"
                                                       wire:model="datasMetricas.{{ $dmIndex }}.data_fim"
                                                       @if(!empty($dm['data_inicio']) || $data_inicio) min="{{ $dm['data_inicio'] ?: $data_inicio }}" @endif
                                                       class="{{ $inputCicloClass }}">
                                                @error("datasMetricas.{$dmIndex}.data_fim") <span class="text-[11px] text-red-600 mt-1 block">{{ $message }}</span> @enderror
                                            </div>

                                            <div class="md:col-span-1 flex justify-end md:pt-6">
                                                <button type="button" wire:click="removerDataMetrica({{ $dmIndex }})" class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-lg transition" title="Remover intervalo">
                                                    <i class="ph ph-trash text-base"></i>
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="space-y-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                            <div class="flex items-center">
                                <input type="checkbox" wire:model="status" id="status" class="w-4 h-4 border-gray-300 rounded text-purpura-600 focus:ring-purpura-500">
                                <label for="status" class="block ml-2 text-xs font-medium text-gray-900 dark:text-gray-300 cursor-pointer">
                                    Ativar este ciclo imediatamente <span x-text="tipoCiclo === 'regular' ? '(desativará outro ciclo regular ativo)' : '(projetos customizados não desativam o ciclo regular)'"></span>
                                </label>
                            </div>

                            <div class="p-3.5 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <span class="block text-xs font-semibold text-gray-900 dark:text-white">
                                        Criar acesso ao concluir o formulário
                                    </span>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                        Cria e ativa automaticamente o acesso do estudante ao concluir o formulário ou a 1ª fase.
                                    </p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" wire:model="liberar_acesso_estudante" class="sr-only peer">
                                    <div class="w-9 h-5 bg-gray-200 rounded-full peer dark:bg-gray-700 peer-checked:bg-purpura-600 peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all"></div>
                                </label>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- PASSO 2: UNIDADE / CURSO / TURNO (100% ALPINE SEM ROUNDTRIPS) --}}
                @if($passoAtual === 2)
                    @php
                        $estruturaWizard = [
                            'unidades'         => [],
                            'cursosPorUnidade' => [],
                            'turnosPorUC'      => [],
                        ];

                        foreach ($unidadesDb as $uObj) {
                            $uKey = (string) $uObj->id;
                            $estruturaWizard['unidades'][] = ['id' => $uKey, 'nome' => $uObj->nome];

                            $cursosDaUni = [];
                            foreach ($cursosDb as $cObj) {
                                if ($cObj->unidades->contains('id', $uObj->id)) {
                                    $cKey = (string) $cObj->id;
                                    $cursosDaUni[] = ['id' => $cKey, 'nome' => $cObj->nome];

                                    $chaveUC = "{$uKey}-{$cKey}";
                                    $turnosLista = $turnosPorUnidadeCursoMap[$chaveUC]
                                        ?? $cObj->turnosVinculados->map(fn($t) => ['id' => $t->id, 'nome' => $t->nome])->values()->all();

                                    $estruturaWizard['turnosPorUC'][$chaveUC] = array_values(array_map(
                                        fn($t) => ['id' => (string) $t['id'], 'nome' => $t['nome']],
                                        $turnosLista
                                    ));
                                }
                            }
                            $estruturaWizard['cursosPorUnidade'][$uKey] = $cursosDaUni;
                        }
                    @endphp

                    <div x-data="{
                            estrutura: @js($estruturaWizard),
                            unidades: $wire.entangle('unidadesSelecionadas'),
                            cursos: $wire.entangle('cursosSelecionados'),
                            turnos: $wire.entangle('turnosSelecionados'),
                            activeUnidadeId: null,
                            activeCursoId: null,
                            init() {
                                this.unidades = (this.unidades || []).map(String);
                                this.cursos   = (this.cursos || []).map(String);
                                this.turnos   = (this.turnos || []).map(String);
                                if (this.unidades.length > 0) {
                                    this.activeUnidadeId = this.unidades[0];
                                }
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
                                if (this.unidades.includes(uId)) {
                                    this.unidades = this.unidades.filter(v => v !== uId);
                                    this.cursos   = this.cursos.filter(v => !v.startsWith(uId + '-'));
                                    this.turnos   = this.turnos.filter(v => !v.startsWith(uId + '-'));
                                } else {
                                    this.unidades = [...this.unidades, uId];
                                }
                                this.activeUnidadeId = uId;
                                this.activeCursoId = null;
                            },
                            toggleCurso(cId) {
                                const uId = String(this.activeUnidadeId);
                                const cKey = uId + '-' + String(cId);
                                if (this.cursos.includes(cKey)) {
                                    this.cursos = this.cursos.filter(v => v !== cKey);
                                    this.turnos = this.turnos.filter(v => !v.startsWith(cKey + '-'));
                                } else {
                                    this.cursos = [...this.cursos, cKey];
                                    if (!this.unidades.includes(uId)) {
                                        this.unidades = [...this.unidades, uId];
                                    }
                                }
                                this.activeCursoId = String(cId);
                            },
                            toggleTurno(tId) {
                                const uId  = String(this.activeUnidadeId);
                                const cKey = uId + '-' + String(this.activeCursoId);
                                const tKey = cKey + '-' + String(tId);
                                if (this.turnos.includes(tKey)) {
                                    this.turnos = this.turnos.filter(v => v !== tKey);
                                } else {
                                    this.turnos = [...this.turnos, tKey];
                                    if (!this.unidades.includes(uId)) {
                                        this.unidades = [...this.unidades, uId];
                                    }
                                    if (!this.cursos.includes(cKey)) {
                                        this.cursos = [...this.cursos, cKey];
                                    }
                                }
                            },
                            contarTurnos(cId) {
                                const prefix = String(this.activeUnidadeId) + '-' + String(cId) + '-';
                                return this.turnos.filter(t => t.startsWith(prefix)).length;
                            }
                         }"
                         class="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-5">
                        <div class="border-b border-gray-100 dark:border-gray-700 pb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900 dark:text-white">Passo 2: Estrutura Acadêmica</h3>
                                <p class="text-xs text-gray-500 mt-0.5">Selecione as Unidades, os Cursos da Unidade e os Turnos disponíveis neste processo seletivo.</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-purpura-50 text-purpura-700 border border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800 shrink-0">
                                <span x-text="unidades.length"></span> unidade(s) • <span x-text="turnos.length"></span> combinação(ões)
                            </span>
                        </div>

                        <div class="flex flex-col md:flex-row h-[380px] bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                            {{-- COLUNA 1: UNIDADES --}}
                            <div class="flex-1 flex flex-col border-b md:border-b-0 md:border-r border-gray-200 dark:border-gray-700">
                                <div class="p-2.5 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-medium uppercase text-gray-500">1. Unidades</div>
                                <div class="flex-1 overflow-y-auto p-2 space-y-1 custom-scrollbar">
                                    <template x-for="u in estrutura.unidades" :key="u.id">
                                        <div @click="activeUnidadeId = u.id; activeCursoId = null"
                                             :class="activeUnidadeId === u.id ? 'bg-gray-100 dark:bg-gray-700 font-semibold' : 'hover:bg-gray-50 dark:hover:bg-gray-700/50'"
                                             class="flex items-center justify-between p-2 rounded cursor-pointer transition">
                                            <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0" @click.stop>
                                                <input type="checkbox"
                                                       :checked="unidades.includes(u.id)"
                                                       @change="toggleUnidade(u.id)"
                                                       class="w-4 h-4 rounded text-purpura-600">
                                                <span class="text-xs text-gray-800 dark:text-gray-200 truncate" x-text="u.nome"></span>
                                            </label>
                                            <i class="ph ph-caret-right text-xs text-gray-400 shrink-0"></i>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            {{-- COLUNA 2: CURSOS --}}
                            <div class="flex-1 flex flex-col border-b md:border-b-0 md:border-r border-gray-200 dark:border-gray-700">
                                <div class="p-2.5 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-medium uppercase text-gray-500">2. Cursos</div>
                                <div class="flex-1 overflow-y-auto p-2 space-y-1 custom-scrollbar">
                                    <template x-if="activeUnidadeId">
                                        <div class="space-y-1">
                                            <template x-for="c in cursosAtivos" :key="activeUnidadeId + '-' + c.id">
                                                <div @click="activeCursoId = c.id"
                                                     :class="activeCursoId === c.id ? 'bg-gray-100 dark:bg-gray-700 font-semibold' : 'hover:bg-gray-50 dark:hover:bg-gray-700/50'"
                                                     class="flex items-center justify-between p-2 rounded cursor-pointer transition">
                                                    <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0" @click.stop>
                                                        <input type="checkbox"
                                                               :checked="cursos.includes(activeUnidadeId + '-' + c.id)"
                                                               @change="toggleCurso(c.id)"
                                                               class="w-4 h-4 rounded text-purpura-600">
                                                        <span class="text-xs text-gray-800 dark:text-gray-200 truncate" x-text="c.nome"></span>
                                                    </label>
                                                    <div class="flex items-center gap-1.5 shrink-0">
                                                        <span x-show="contarTurnos(c.id) > 0"
                                                              x-text="contarTurnos(c.id)"
                                                              class="px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200"></span>
                                                        <i class="ph ph-caret-right text-xs text-gray-400"></i>
                                                    </div>
                                                </div>
                                            </template>
                                            <div x-show="cursosAtivos.length === 0" class="py-12 text-center text-gray-400 text-xs">
                                                Nenhum curso vinculado a esta unidade.
                                            </div>
                                        </div>
                                    </template>
                                    <div x-show="!activeUnidadeId" class="h-full flex items-center justify-center text-gray-400 text-xs">
                                        Selecione uma Unidade
                                    </div>
                                </div>
                            </div>

                            {{-- COLUNA 3: TURNOS --}}
                            <div class="flex-1 flex flex-col">
                                <div class="p-2.5 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-medium uppercase text-gray-500">3. Turnos</div>
                                <div class="flex-1 overflow-y-auto p-2 space-y-1 custom-scrollbar">
                                    <template x-if="activeUnidadeId && activeCursoId">
                                        <div class="space-y-1">
                                            <template x-for="t in turnosAtivos" :key="activeUnidadeId + '-' + activeCursoId + '-' + t.id">
                                                <div class="flex items-center p-2.5 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                    <label class="flex items-center gap-2 cursor-pointer flex-1">
                                                        <input type="checkbox"
                                                               :checked="turnos.includes(activeUnidadeId + '-' + activeCursoId + '-' + t.id)"
                                                               @change="toggleTurno(t.id)"
                                                               class="w-4 h-4 rounded text-purpura-600">
                                                        <span class="text-sm font-bold text-gray-700 dark:text-gray-300" x-text="t.nome"></span>
                                                    </label>
                                                </div>
                                            </template>
                                            <div x-show="turnosAtivos.length === 0" class="py-12 text-center text-gray-400 text-xs p-4">
                                                Nenhum turno habilitado para este curso nesta unidade.
                                            </div>
                                        </div>
                                    </template>
                                    <div x-show="!activeUnidadeId || !activeCursoId" class="h-full flex flex-col items-center justify-center text-gray-400 text-xs font-bold uppercase">
                                        Selecione um Curso
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- PASSO 3: DISTRIBUIÇÃO DE VAGAS --}}
                @if($passoAtual === 3)
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-5">
                        <div class="border-b border-gray-100 dark:border-gray-700 pb-3">
                            <h3 class="text-sm font-bold text-gray-900 dark:text-white">Passo 3: Distribuição de Vagas</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Preencha o limite de vagas e faixas etárias para cada combinação selecionada.</p>
                        </div>

                        <div class="space-y-2.5">
                            @forelse($ofertasVagas as $index => $oferta)
                                <div wire:key="pc-oferta-{{ $index }}" class="p-3 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg flex flex-col xl:flex-row gap-3 items-end">
                                    <div class="flex-1 w-full">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1">Unidade</label>
                                        <div class="text-xs font-medium text-gray-800 dark:text-gray-200 bg-white dark:bg-gray-800 px-3 py-2 rounded border border-gray-200 dark:border-gray-700">{{ $oferta['unidade_nome'] ?? '' }}</div>
                                    </div>
                                    <div class="flex-1 w-full">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1">Curso</label>
                                        <div class="text-xs font-medium text-gray-800 dark:text-gray-200 bg-white dark:bg-gray-800 px-3 py-2 rounded border border-gray-200 dark:border-gray-700 truncate" title="{{ $oferta['curso_nome'] ?? '' }}">{{ $oferta['curso_nome'] ?? '' }}</div>
                                    </div>
                                    <div class="w-full xl:w-28">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1">Turno</label>
                                        <div class="text-xs font-medium text-gray-800 dark:text-gray-200 bg-white dark:bg-gray-800 px-3 py-2 rounded border border-gray-200 dark:border-gray-700">{{ $oferta['turno_nome'] ?? '' }}</div>
                                    </div>
                                    <div class="w-full xl:w-20 shrink-0">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1 text-center">Vagas *</label>
                                        <input type="number"
                                               wire:model="ofertasVagas.{{ $index }}.vagas"
                                               @input="const v = $event.target.value; if (v !== '' && !isNaN(v)) { $wire.set('ofertasVagas.{{ $index }}.meta', Number(v) * 3, false); }"
                                               min="0"
                                               class="w-full text-xs rounded border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5 font-bold text-center">
                                    </div>
                                    <div class="w-full xl:w-20 shrink-0">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1 text-center">Meta</label>
                                        <input type="number" wire:model="ofertasVagas.{{ $index }}.meta" placeholder="-" class="w-full text-xs rounded border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5 text-center">
                                    </div>
                                    <div class="w-full xl:w-16 shrink-0">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1 text-center">Id. Mín</label>
                                        <input type="number" wire:model="ofertasVagas.{{ $index }}.idade_min" placeholder="Livre" class="w-full text-xs rounded border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5 text-center">
                                    </div>
                                    <div class="w-full xl:w-16 shrink-0">
                                        <label class="block text-[10px] font-medium text-gray-500 uppercase mb-1 text-center">Id. Máx</label>
                                        <input type="number" wire:model="ofertasVagas.{{ $index }}.idade_max" placeholder="Livre" class="w-full text-xs rounded border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5 text-center">
                                    </div>
                                </div>
                            @empty
                                <div class="p-8 text-center border border-dashed border-gray-200 dark:border-gray-700 rounded-lg text-gray-400 text-xs">Volte ao Passo 2 e selecione as combinações acadêmicas.</div>
                            @endforelse
                        </div>
                    </div>
                @endif

                {{-- PASSO 4: ETAPAS DO CICLO (PIPELINE) --}}
                @if($passoAtual === 4)
                    @php
                        $statusSelStr = array_map('strval', $statusSelecionados);
                    @endphp
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-5">
                        <div class="border-b border-gray-100 dark:border-gray-700 pb-3">
                            <h3 class="text-sm font-bold text-gray-900 dark:text-white">Passo 4: Etapas do Ciclo (Pipeline / Kanban)</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Organize as colunas de status pelas quais os candidatos passarão no funil seletivo.</p>
                        </div>

                        <div class="w-full" x-data="{
                             initSortable() {
                                 const start = () => {
                                     if (!this.$refs.statusList) return;
                                     if (this.$refs.statusList._sortable) {
                                         this.$refs.statusList._sortable.destroy();
                                     }
                                     this.$refs.statusList._sortable = new Sortable(this.$refs.statusList, {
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
                                     const check = setInterval(() => {
                                         if (typeof Sortable !== 'undefined') {
                                             clearInterval(check);
                                             start();
                                         }
                                     }, 100);
                                 }
                             }
                         }" x-init="$nextTick(() => initSortable())">

                            <div class="flex gap-2 mb-4">
                                <select wire:model="novoStatusSelecionado" class="flex-1 text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white py-2">
                                    <option value="">Adicionar etapa ao funil...</option>
                                    @foreach($statusDisponiveis as $st)
                                        @if(!in_array((string) $st->id, $statusSelStr, true))
                                            <option value="{{ $st->id }}">{{ $st->nome }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button type="button" wire:click="adicionarStatusPipeline" class="btn btn--primary btn--small bg-purpura-600 hover:bg-purpura-700 border-none">
                                    + Inserir
                                </button>
                            </div>

                            <div x-ref="statusList" class="flex flex-col gap-2">
                                @foreach($statusSelecionados as $index => $statusId)
                                    @php $stObj = $statusDisponiveis->firstWhere('id', (int) $statusId); @endphp
                                    @if($stObj)
                                        <div data-id="{{ $statusId }}" wire:key="pc-st-{{ $statusId }}" class="flex items-center justify-between p-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg">
                                            <div class="flex items-center gap-3">
                                                <i class="ph ph-dots-six-vertical text-gray-400 cursor-grab active:cursor-grabbing drag-handle text-lg"></i>
                                                <span class="px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 text-[10px] font-mono font-semibold">#{{ $index + 1 }}</span>
                                                <span class="font-medium text-xs text-gray-800 dark:text-gray-200">{{ $stObj->nome }}</span>
                                            </div>
                                            <button type="button" wire:click="removerStatusPipeline('{{ $statusId }}')" class="text-gray-400 hover:text-red-600 p-1 rounded transition">
                                                <i class="ph ph-trash text-sm"></i>
                                            </button>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                {{-- PASSO 5: DOCUMENTOS EXIGIDOS --}}
                @if($passoAtual === 5)
                    @php
                        $statusSelStr = array_map('strval', $statusSelecionados);
                    @endphp
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700 space-y-5">
                        <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-3">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900 dark:text-white">Passo 5: Documentos Exigidos</h3>
                                <p class="text-xs text-gray-500 mt-0.5">Defina em qual status o envio será habilitado e as exigências documentais para a matrícula.</p>
                            </div>
                            <button type="button" wire:click="addDocumento" class="btn btn--secondary btn--small">
                                + Novo Documento
                            </button>
                        </div>

                        <div class="space-y-3">
                            <div class="p-3.5 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-900 dark:text-white">
                                        Status da Inscrição que Habilita o Upload
                                    </label>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                        O envio dos documentos será liberado quando o candidato atingir este status.
                                    </p>
                                </div>
                                <select wire:model="status_documentacao_id" class="w-full sm:w-64 text-xs font-medium rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2">
                                    <option value="">Selecione o status...</option>
                                    @foreach($statusDisponiveis as $stDoc)
                                        @if(empty($statusSelStr) || in_array((string) $stDoc->id, $statusSelStr, true))
                                            <option value="{{ $stDoc->id }}">{{ $stDoc->nome }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>

                            <div class="p-3.5 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-900 dark:text-white">
                                        Status da Inscrição que Cria o Acesso do Estudante
                                    </label>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                        Ao mover a inscrição para este status, o acesso ao Portal do Estudante é criado automaticamente.
                                    </p>
                                </div>
                                <select wire:model="status_acesso_estudante_id" class="w-full sm:w-64 text-xs font-medium rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2">
                                    <option value="">Nenhum (não criar por status)</option>
                                    @foreach($statusDisponiveis as $stAcesso)
                                        @if(empty($statusSelStr) || in_array((string) $stAcesso->id, $statusSelStr, true))
                                            <option value="{{ $stAcesso->id }}">{{ $stAcesso->nome }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="space-y-2.5">
                            @forelse($documentosExigidos as $index => $doc)
                                <div wire:key="pc-doc-{{ $index }}" class="p-3 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg flex flex-col md:flex-row gap-3 items-end">
                                    <div class="flex-1 w-full">
                                        <label class="block text-[11px] font-medium text-gray-500 mb-1">Nome do Documento *</label>
                                        <input type="text" wire:model="documentosExigidos.{{ $index }}.nome" placeholder="Ex: Histórico Escolar" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5">
                                    </div>
                                    <div class="flex-1 w-full">
                                        <label class="block text-[11px] font-medium text-gray-500 mb-1">Instruções</label>
                                        <input type="text" wire:model="documentosExigidos.{{ $index }}.descricao" placeholder="Ex: Assinado e carimbado" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5">
                                    </div>
                                    <div class="w-full md:w-auto flex items-center justify-between gap-4 pb-1">
                                        <label class="flex items-center cursor-pointer">
                                            <input type="checkbox" wire:model="documentosExigidos.{{ $index }}.is_obrigatorio" class="w-4 h-4 rounded text-purpura-600">
                                            <span class="ml-2 text-xs text-gray-700 dark:text-gray-300">Obrigatório</span>
                                        </label>
                                        <button type="button" wire:click="removeDocumento({{ $index }})" class="p-1.5 text-gray-400 hover:text-red-600 rounded transition"><i class="ph ph-trash"></i></button>
                                    </div>
                                </div>
                            @empty
                                <div class="p-8 text-center border border-dashed border-gray-200 dark:border-gray-700 rounded-lg text-gray-400 text-xs">Nenhum documento exigido cadastrado.</div>
                            @endforelse
                        </div>
                    </div>
                @endif

                {{-- PASSO 6: SUCESSO E FORM BUILDER --}}
                @if($passoAtual === 6)
                    <div class="bg-white dark:bg-gray-800 p-8 rounded-lg border border-gray-200 dark:border-gray-700 text-center space-y-4">
                        <div class="inline-flex items-center justify-center w-12 h-12 bg-emerald-50 text-emerald-600 rounded-full border border-emerald-200 mx-auto text-2xl">
                            <i class="ph ph-check"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Ciclo Criado e Configurado</h3>
                            <p class="text-xs text-gray-500 mt-1 max-w-md mx-auto">Todas as etapas, vagas e regras acadêmicas foram guardadas com sucesso. Avance para o Construtor de Formulários para configurar os campos da inscrição.</p>
                        </div>

                        @if($cicloCriadoId)
                            <div class="pt-3 flex flex-wrap justify-center gap-3">
                                @if($podeConstruir)
                                    <a href="{{ route('construtor.campos', ['tipo' => 'ciclo', 'id' => $cicloCriadoId]) }}" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none">
                                        Ir para o Construtor de Formulário
                                    </a>
                                @endif
                                <button type="button" wire:click="reiniciarWizard" class="btn btn--secondary btn--medium">
                                    <i class="ph ph-plus"></i> Criar Outro Ciclo
                                </button>
                                <a href="{{ route('ciclos.index') }}" wire:navigate class="btn btn--secondary btn--medium">
                                    Voltar para Ciclos
                                </a>
                            </div>
                        @endif
                    </div>
                @endif

            </div>

            {{-- BOTÕES DE RODAPÉ DO WIZARD --}}
            @if($passoAtual < 6)
                <div class="max-w-4xl mx-auto w-full pt-5 mt-6 border-t border-gray-200 dark:border-gray-700 flex justify-between items-center shrink-0">
                    <button type="button" wire:click="passoAnterior" @if($passoAtual === 1) disabled @endif class="btn btn--secondary btn--medium disabled:opacity-40">
                        <i class="ph ph-arrow-left"></i> Anterior
                    </button>
                    <button type="button" wire:click="proximoPasso" wire:loading.attr="disabled" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none disabled:opacity-60">
                        <span wire:loading.remove wire:target="proximoPasso">{{ $passoAtual === 5 ? 'Finalizar Configuração' : 'Próximo Passo' }}</span>
                        <span wire:loading wire:target="proximoPasso">Salvando...</span>
                        <i class="ph ph-arrow-right"></i>
                    </button>
                </div>
            @endif
        </div>

    </div>
</div>