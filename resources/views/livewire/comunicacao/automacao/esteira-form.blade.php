@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $publicosOpcoes = [
        'inscricoes'         => ['titulo' => 'Inscritos',      'desc' => 'Candidatos de um ciclo seletivo', 'icone' => 'ph-user-list'],
        'formulario_publico' => ['titulo' => 'Formulários',    'desc' => 'Respostas de formulários gerais', 'icone' => 'ph-clipboard-text'],
        'estudantes'         => ['titulo' => 'Estudantes',     'desc' => 'Alunos ativos no portal',         'icone' => 'ph-student'],
        'usuarios'           => ['titulo' => 'Equipe interna', 'desc' => 'Usuários do sistema',             'icone' => 'ph-users'],
        'lista_manual'       => ['titulo' => 'Lista manual',   'desc' => 'Colar e-mails ou telefones',      'icone' => 'ph-envelope-simple'],
    ];

    $qtdFiltrosAtivos = 0;
    if ($publico_alvo === 'inscricoes' && count($status_ids) > 0) $qtdFiltrosAtivos++;
    if (in_array($publico_alvo, ['inscricoes', 'estudantes']) && (count($unidades_ids) + count($cursos_ids) + count($turnos_ids)) > 0) $qtdFiltrosAtivos++;
    if (in_array($publico_alvo, ['inscricoes', 'formulario_publico']) && $progresso_preenchimento !== 'todos') $qtdFiltrosAtivos++;
    if (in_array($publico_alvo, ['inscricoes', 'formulario_publico']) && count(array_filter($regras_dinamicas, fn($r) => !empty($r['campo']))) > 0) $qtdFiltrosAtivos++;

    $exibirSecaoFiltros  = in_array($publico_alvo, ['inscricoes', 'formulario_publico', 'estudantes'], true);
    $cicloSelecionadoObj = !empty($ciclo_id) ? $ciclos->firstWhere('id', (int) $ciclo_id) : null;

    $labelsEngajamentoCurto = [
        'todos'      => 'Todos da etapa anterior',
        'nao_abriu'  => 'Quem não abriu / visualizou',
        'abriu'      => 'Quem abriu / visualizou',
        'nao_clicou' => 'Quem não clicou no e-mail',
        'clicou'     => 'Quem clicou no e-mail',
    ];

    $descreverQuando = static function (array $et, int $idx, bool $compacto = false): string {
        $tipo     = $et['tipo_agendamento'] ?? 'data_fixa';
        $val      = (int) ($et['atraso_valor'] ?? 0);
        $uniLonga = ($et['atraso_unidade'] ?? 'dias') === 'horas' ? ($val === 1 ? 'hora' : 'horas') : ($val === 1 ? 'dia' : 'dias');
        $uniCurta = ($et['atraso_unidade'] ?? 'dias') === 'horas' ? 'h' : 'd';

        return match ($tipo) {
            'por_evento'               => $compacto ? 'No gatilho' : 'Imediatamente quando o evento gatilho acontecer',
            'imediato'                 => $compacto ? 'Imediato' : 'Assim que entrar na lista',
            'data_fixa'                => !empty($et['data_disparo'])
                ? ($compacto ? \Carbon\Carbon::parse($et['data_disparo'])->format('d/m H:i') : 'Em ' . \Carbon\Carbon::parse($et['data_disparo'])->format('d/m/Y \à\s H:i'))
                : 'Data a definir',
            'apos_etapa_anterior'      => $compacto ? "+{$val}{$uniCurta} da #{$idx}" : "Aguardar {$val} {$uniLonga} após a Mensagem #{$idx}",
            'apos_inscricao'           => $compacto ? "+{$val}{$uniCurta} da inscrição" : "Aguardar {$val} {$uniLonga} após a inscrição",
            'inscricao_incompleta'     => $val > 0 ? ($compacto ? "Incompleta (+{$val}{$uniCurta})" : "Inscrição incompleta há {$val} {$uniLonga}") : 'Inscrição incompleta (imediato)',
            'apos_liberacao_fase'      => $val > 0 ? ($compacto ? "+{$val}{$uniCurta} lib. fase" : "{$val} {$uniLonga} após liberação da fase") : ($compacto ? 'Na liberação da fase' : 'Assim que a nova fase for liberada'),
            'inicio_periodo_matricula' => $compacto ? 'Início da matrícula' : 'No início do período de matrícula',
            'fim_periodo_matricula'    => $compacto ? 'Fim da matrícula' : 'No fim do período de matrícula',
            'antes_inicio_ciclo'       => $compacto ? "-{$val}{$uniCurta} início ciclo" : "{$val} {$uniLonga} antes do início do ciclo",
            'apos_fim_ciclo'           => $compacto ? "+{$val}{$uniCurta} fim ciclo" : "{$val} {$uniLonga} após o encerramento do ciclo",
            'apos_fim_matricula'       => $compacto ? "+{$val}{$uniCurta} fim matrícula" : "{$val} {$uniLonga} após o fim da matrícula",
            'antes_inicio_fase'        => $compacto ? "-{$val}{$uniCurta} início etapa" : "{$val} {$uniLonga} antes do início da etapa",
            default                    => 'Agendamento personalizado',
        };
    };

    $resumoPub = $this->resumoEstimativaPublico;
@endphp

<div class="w-full relative font-sans">

    <x-comunicacao-nav active="esteiras" />

    <x-page-header
        title="{{ $esteiraId ? 'Editar Esteira de Comunicação' : 'Nova Esteira de Comunicação' }}"
        subtitle="Monte envios em etapas disparados por eventos do sistema ou por agendamento de datas e prazos"
        icon="ph ph-git-merge"
        badge="{{ $status ? 'Ativa' : 'Pausada' }}"
        :breadcrumbs="$breadcrumbs">
        <x-slot name="actions">
            <a href="{{ route('esteiras.index') }}" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700">
                <i class="ph ph-arrow-left"></i> Voltar
            </a>
        </x-slot>
    </x-page-header>

    <form wire:submit.prevent="salvar" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start mt-4">

        {{-- COLUNA PRINCIPAL (ESQUERDA) --}}
        <div class="lg:col-span-8 space-y-6">

            {{-- PASSO 1: IDENTIFICAÇÃO, MODO DE DISPARO (GATILHO OU AGENDA) E PÚBLICO --}}
            <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full bg-purpura-600 text-white text-xs font-bold flex items-center justify-center shrink-0">1</span>
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Nome, início da esteira e público</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Escolha se a esteira inicia por um evento gatilho do sistema ou por agendamento de público.</p>
                        </div>
                    </div>

                    <label class="inline-flex items-center gap-2.5 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/60 select-none {{ $esteiraId && !$pode('comunicacao.esteira_disparo.pausar') ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer' }}">
                        <input type="checkbox"
                               wire:model.live="status"
                               @disabled($esteiraId && !$pode('comunicacao.esteira_disparo.pausar'))
                               class="w-4 h-4 rounded text-purpura-600 focus:ring-purpura-500 border-gray-300">
                        <span class="text-xs font-medium {{ $status ? 'text-emerald-700 dark:text-emerald-400' : 'text-gray-500' }}">
                            {{ $status ? 'Ativa para envios' : 'Pausada (rascunho)' }}
                        </span>
                    </label>
                </div>

                <div class="p-6 space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <div class="md:col-span-7">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                Nome da esteira <span class="text-red-500">*</span>
                            </label>
                            <input wire:model="nome" type="text" placeholder="Ex: Boas-vindas + Lembrete de Matrícula" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white px-3.5 py-2 text-sm focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500">
                            @error('nome') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="md:col-span-5">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                Descrição interna <span class="text-gray-400 font-normal">(opcional)</span>
                            </label>
                            <input wire:model="descricao" type="text" placeholder="Objetivo desta régua de avisos" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white px-3.5 py-2 text-sm focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500">
                        </div>
                    </div>

                    {{-- COMO ESTA ESTEIRA É INICIADA (UNIFICAÇÃO COM AUTOMAÇÕES) --}}
                    <div class="space-y-3">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                            Como esta esteira é iniciada? <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <button type="button"
                                    wire:click="setModoDisparo('agendada')"
                                    class="p-3.5 rounded-lg border text-left transition flex items-start justify-between gap-2 {{ $modo_disparo === 'agendada' ? 'border-purpura-600 bg-purpura-50/50 dark:bg-purpura-950/30 ring-1 ring-purpura-600/20' : 'border-gray-200 dark:border-gray-700 hover:border-gray-300' }}">
                                <div class="flex items-start gap-2.5">
                                    <i class="ph-fill ph-calendar-dots text-lg mt-0.5 {{ $modo_disparo === 'agendada' ? 'text-purpura-600' : 'text-gray-400' }}"></i>
                                    <div>
                                        <span class="block text-xs font-bold text-gray-900 dark:text-white">Por Público / Agendamento</span>
                                        <span class="block text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">Filtra a base e dispara por data fixa, atraso da inscrição ou datas do ciclo.</span>
                                    </div>
                                </div>
                                @if($modo_disparo === 'agendada')
                                    <i class="ph-fill ph-check-circle text-purpura-600 shrink-0"></i>
                                @endif
                            </button>

                            <button type="button"
                                    wire:click="setModoDisparo('evento')"
                                    class="p-3.5 rounded-lg border text-left transition flex items-start justify-between gap-2 {{ $modo_disparo === 'evento' ? 'border-indigo-600 bg-indigo-50/50 dark:bg-indigo-950/30 ring-1 ring-indigo-600/20' : 'border-gray-200 dark:border-gray-700 hover:border-gray-300' }}">
                                <div class="flex items-start gap-2.5">
                                    <i class="ph-fill ph-lightning text-lg mt-0.5 {{ $modo_disparo === 'evento' ? 'text-indigo-600' : 'text-gray-400' }}"></i>
                                    <div>
                                        <span class="block text-xs font-bold text-gray-900 dark:text-white">Por Evento Gatilho (Automação)</span>
                                        <span class="block text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">Dispara a 1ª mensagem na hora do evento e segue os lembretes das etapas 2, 3...</span>
                                    </div>
                                </div>
                                @if($modo_disparo === 'evento')
                                    <i class="ph-fill ph-check-circle text-indigo-600 shrink-0"></i>
                                @endif
                            </button>
                        </div>

                        @if($modo_disparo === 'evento')
                            <div class="p-4 rounded-lg bg-indigo-50/50 dark:bg-indigo-950/20 border border-indigo-200 dark:border-indigo-800 space-y-3">
                                <div>
                                    <label class="block text-xs font-semibold text-indigo-900 dark:text-indigo-200 mb-1">
                                        Evento Gatilho que inicia a Esteira <span class="text-red-500">*</span>
                                    </label>
                                    <select wire:model.live="evento_gatilho" class="w-full rounded-lg border-indigo-300 dark:border-indigo-700 dark:bg-gray-900 dark:text-white px-3 py-2 text-xs font-medium focus:ring-1 focus:ring-indigo-500">
                                        <option value="">Selecione um evento do sistema...</option>
                                        @foreach($this->eventosAgrupados as $grupoEv => $listaEv)
                                            <optgroup label="{{ $grupoEv }}">
                                                @foreach($listaEv as $evKey => $evLabel)
                                                    <option value="{{ $evKey }}">{{ $evLabel }} ({{ $evKey }})</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                    @error('evento_gatilho') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                @if($this->exigeParametroDias)
                                    <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                        <label class="text-xs font-medium text-indigo-900 dark:text-indigo-200">
                                            {{ $evento_gatilho === 'inscricao.fim_proximo' ? 'Disparar quantos dias antes do encerramento?' : 'Disparar após quantos dias sem finalizar?' }}
                                        </label>
                                        <input type="number" min="1" max="365" wire:model="parametro_dias" class="w-20 rounded-lg border-indigo-300 dark:border-indigo-700 dark:bg-gray-900 dark:text-white text-xs text-center py-1.5">
                                        <span class="text-xs text-indigo-700 dark:text-indigo-300">dia(s)</span>
                                        @error('parametro_dias') <span class="text-xs text-red-600 block w-full">{{ $message }}</span> @enderror
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- SELETOR VISUAL DE PÚBLICO --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-2">
                            Público / Escopo <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2.5">
                            @foreach($publicosOpcoes as $chavePub => $pub)
                                @continue($modo_disparo === 'evento' && $chavePub === 'lista_manual')
                                @php $ativoPub = $publico_alvo === $chavePub; @endphp
                                <label class="relative flex flex-col p-3 rounded-lg border cursor-pointer transition {{ $ativoPub ? 'border-purpura-600 bg-purpura-50/50 dark:bg-purpura-950/30 dark:border-purpura-500 ring-1 ring-purpura-600/20' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 hover:border-gray-300 dark:hover:border-gray-600' }}">
                                    <input type="radio" wire:model.live="publico_alvo" value="{{ $chavePub }}" class="sr-only">
                                    <div class="flex items-center justify-between mb-1.5">
                                        <i class="ph {{ $pub['icone'] }} text-lg {{ $ativoPub ? 'text-purpura-600 dark:text-purpura-400' : 'text-gray-400' }}"></i>
                                        @if($ativoPub)
                                            <i class="ph-fill ph-check-circle text-sm text-purpura-600 dark:text-purpura-400"></i>
                                        @endif
                                    </div>
                                    <span class="text-xs font-semibold text-gray-900 dark:text-white leading-tight">{{ $pub['titulo'] }}</span>
                                    <span class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5 leading-snug">{{ $pub['desc'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- ORIGEM ESPECÍFICA CONFORME PÚBLICO --}}
                    @if($publico_alvo === 'inscricoes')
                        <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 space-y-2">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                                De qual ciclo / processo seletivo?
                            </label>
                            <select wire:model.live="ciclo_id" class="w-full md:w-96 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs font-medium">
                                <option value="">Todos os ciclos (usa o ciclo ativo nas regras de datas)</option>
                                @foreach($ciclos as $c)
                                    <option value="{{ $c->id }}">{{ $c->nome }}</option>
                                @endforeach
                            </select>

                            @if($cicloSelecionadoObj)
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-gray-500 pt-1">
                                    <span>
                                        <strong>Inscrições:</strong>
                                        {{ $cicloSelecionadoObj->data_inicio ? $cicloSelecionadoObj->data_inicio->format('d/m/Y H:i') : '-' }}
                                        até
                                        {{ $cicloSelecionadoObj->data_fim ? $cicloSelecionadoObj->data_fim->format('d/m/Y H:i') : '-' }}
                                    </span>
                                    @if($cicloSelecionadoObj->data_inicio_matricula || $cicloSelecionadoObj->data_fim_matricula)
                                        <span>
                                            <strong>Matrículas:</strong>
                                            {{ $cicloSelecionadoObj->data_inicio_matricula ? \Carbon\Carbon::parse($cicloSelecionadoObj->data_inicio_matricula)->format('d/m/Y H:i') : '-' }}
                                            até
                                            {{ $cicloSelecionadoObj->data_fim_matricula ? \Carbon\Carbon::parse($cicloSelecionadoObj->data_fim_matricula)->format('d/m/Y H:i') : '-' }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @elseif($publico_alvo === 'formulario_publico')
                        <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                Qual formulário? <span class="text-red-500">*</span>
                            </label>
                            <select wire:model.live="formulario_id" class="w-full md:w-96 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs font-medium">
                                <option value="">Escolha o formulário...</option>
                                @foreach($formularios as $f)
                                    <option value="{{ $f->id }}">{{ $f->titulo }} ({{ strtoupper($f->tipo) }})</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif($publico_alvo === 'lista_manual')
                        <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                E-mails ou telefones com DDD <span class="text-gray-400 font-normal">(um por linha ou separados por vírgula)</span>
                            </label>
                            <textarea wire:model.live.debounce.500ms="emails_manuais_texto"
                                      rows="4"
                                      placeholder="maria@email.com&#10;11999998888"
                                      class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs font-mono p-3"></textarea>
                        </div>
                    @endif
                </div>
            </section>

            {{-- PASSO 2: REFINAR QUEM ENTRA NA LISTA (FILTROS OPCIONAIS) --}}
            @if($exibirSecaoFiltros)
                <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full bg-purpura-600 text-white text-xs font-bold flex items-center justify-center shrink-0">2</span>
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                                    Quem entra na esteira <span class="text-xs font-normal text-gray-400">(filtros opcionais)</span>
                                </h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Restrinja o público por status, unidade/curso/turno, andamento ou respostas do formulário.
                                </p>
                            </div>
                        </div>

                        <span class="px-2.5 py-1 rounded-full text-[11px] font-medium border {{ $qtdFiltrosAtivos > 0 ? 'bg-purpura-50 text-purpura-700 border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800' : 'bg-gray-50 text-gray-500 border-gray-200 dark:bg-gray-900 dark:text-gray-400 dark:border-gray-700' }}">
                            {{ $qtdFiltrosAtivos > 0 ? "{$qtdFiltrosAtivos} filtro(s) ativo(s)" : 'Sem filtros (todos)' }}
                        </span>
                    </div>

                    <div class="p-6 space-y-5">
                        @if($publico_alvo === 'inscricoes')
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <label class="text-xs font-semibold text-gray-800 dark:text-gray-200">Situação da inscrição</label>
                                    @if(count($status_ids) > 0)
                                        <button type="button" wire:click="$set('status_ids', [])" class="text-[11px] text-gray-500 hover:text-red-600 transition">Limpar seleção</button>
                                    @endif
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($statusInscricoes as $st)
                                        @php $marcado = in_array((string) $st->id, $status_ids, true); @endphp
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-medium cursor-pointer transition {{ $marcado ? 'bg-gray-900 border-gray-900 text-white dark:bg-white dark:border-white dark:text-gray-900' : 'bg-white dark:bg-gray-900 border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:border-gray-300' }}">
                                            <input type="checkbox" wire:model.live="status_ids" value="{{ $st->id }}" class="sr-only">
                                            @if($marcado) <i class="ph-bold ph-check text-[11px]"></i> @endif
                                            <span>{{ $st->nome }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(in_array($publico_alvo, ['inscricoes', 'estudantes']))
                            @php
                                $qtdUniCfg      = count($unidades_ids);
                                $qtdCurCfg      = count($cursos_ids);
                                $qtdTurCfg      = count($turnos_ids);
                                $temFiltroCombo = ($qtdUniCfg + $qtdCurCfg + $qtdTurCfg) > 0;
                            @endphp
                            <div class="pt-4 border-t border-gray-100 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <span class="text-xs font-semibold text-gray-800 dark:text-gray-200 block">Unidade, curso e turno</span>
                                    @if($temFiltroCombo)
                                        <div class="flex flex-wrap items-center gap-2 mt-1">
                                            <span class="text-xs text-purpura-700 dark:text-purpura-300 font-medium">
                                                {{ $qtdUniCfg }} unidade(s) · {{ $qtdCurCfg }} curso(s) · {{ $qtdTurCfg }} turno(s)
                                            </span>
                                            <button type="button" wire:click="limparRestricaoComboAcademico" class="text-[11px] text-red-600 hover:underline">Limpar</button>
                                        </div>
                                    @else
                                        <span class="text-[11px] text-gray-500">Incluindo todas as unidades, cursos e turnos.</span>
                                    @endif
                                </div>

                                <button type="button" wire:click="abrirModalConfigCombo" class="btn btn--secondary btn--small shrink-0">
                                    <i class="ph ph-funnel"></i> {{ $temFiltroCombo ? 'Alterar seleção' : 'Escolher unidades / cursos' }}
                                </button>
                            </div>
                        @endif

                        @if(in_array($publico_alvo, ['inscricoes', 'formulario_publico']))
                            <div class="pt-4 border-t border-gray-100 dark:border-gray-700">
                                <label class="block text-xs font-semibold text-gray-800 dark:text-gray-200 mb-2">Andamento do formulário</label>
                                <div class="inline-flex flex-wrap gap-1.5 p-1 bg-gray-100 dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-700">
                                    @foreach([
                                        'todos'      => 'Todos (iniciados e concluídos)',
                                        'incompleto' => 'Ainda não finalizaram',
                                        'finalizado' => 'Já finalizaram',
                                    ] as $valProg => $labelProg)
                                        <label class="px-3 py-1.5 rounded-md text-xs font-medium cursor-pointer transition {{ $progresso_preenchimento === $valProg ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900' }}">
                                            <input type="radio" wire:model.live="progresso_preenchimento" value="{{ $valProg }}" class="sr-only">
                                            {{ $labelProg }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            {{-- FILTRO AVANÇADO UNIFICADO (E / OU) --}}
                            <div x-data="{ aberto: {{ count($regras_dinamicas) > 0 ? 'true' : 'false' }} }"
                                 class="pt-4 border-t border-gray-100 dark:border-gray-700">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <button type="button" @click="aberto = !aberto" class="text-left group">
                                        <span class="text-xs font-semibold text-gray-800 dark:text-gray-200 inline-flex items-center gap-1.5">
                                            <i class="ph ph-sliders-horizontal text-gray-400 group-hover:text-purpura-600"></i>
                                            Filtrar por campos e respostas do formulário (E / OU)
                                            @if(count($regras_dinamicas) > 0)
                                                <span class="px-1.5 py-0.5 text-[10px] rounded bg-purpura-50 text-purpura-700 border border-purpura-200">
                                                    {{ count($regras_dinamicas) }}
                                                </span>
                                            @endif
                                        </span>
                                    </button>

                                    <div class="flex items-center gap-1.5">
                                        <button type="button" wire:click="adicionarRegraDinamica('AND')" @click="aberto = true" class="btn btn--secondary btn--small !h-7">+ Condição (E)</button>
                                        <button type="button" wire:click="adicionarRegraDinamica('OR')" @click="aberto = true" class="btn btn--secondary btn--small !h-7">+ Condição (OU)</button>
                                    </div>
                                </div>

                                <div x-show="aberto" x-cloak class="mt-3 space-y-2">
                                    @forelse($regras_dinamicas as $rIdx => $regra)
                                        <div wire:key="regra-din-{{ $rIdx }}" class="p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700 grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                                            <div class="md:col-span-2">
                                                @if($rIdx === 0)
                                                    <span class="inline-flex items-center justify-center w-full py-1.5 px-2 rounded bg-gray-200/70 dark:bg-gray-800 text-gray-600 dark:text-gray-300 text-xs font-semibold">Quando</span>
                                                @else
                                                    <select wire:model.live="regras_dinamicas.{{ $rIdx }}.conector" class="w-full text-xs font-semibold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5">
                                                        <option value="AND">E (AND)</option>
                                                        <option value="OR">OU (OR)</option>
                                                    </select>
                                                @endif
                                            </div>
                                            <div class="md:col-span-4">
                                                <select wire:model.live="regras_dinamicas.{{ $rIdx }}.campo" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5">
                                                    <option value="">Escolha o campo...</option>
                                                    @foreach($this->camposFiltroDisponiveis as $cKey => $cLabel)
                                                        <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="md:col-span-3">
                                                <select wire:model.live="regras_dinamicas.{{ $rIdx }}.operador" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5">
                                                    <option value="=">Igual a (=)</option>
                                                    <option value="in">Uma das opções (vírgula)</option>
                                                    <option value="!=">Diferente de (!=)</option>
                                                    <option value="not_in">Não escolheu (vírgula)</option>
                                                    <option value="contains">Contém o texto</option>
                                                    <option value="not_empty">Está preenchido</option>
                                                    <option value="empty">Está em branco</option>
                                                </select>
                                            </div>
                                            <div class="md:col-span-2">
                                                @if(!in_array($regra['operador'] ?? '=', ['empty', 'not_empty', 'preenchido', 'vazio'], true))
                                                    <input type="text" wire:model.live.debounce.400ms="regras_dinamicas.{{ $rIdx }}.valor" placeholder="Valor..." class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1.5">
                                                @endif
                                            </div>
                                            <div class="md:col-span-1 flex justify-end">
                                                <button type="button" wire:click="removerRegraDinamica({{ $rIdx }})" class="text-gray-400 hover:text-red-600 p-1.5 rounded transition" title="Remover regra">
                                                    <i class="ph ph-trash text-sm"></i>
                                                </button>
                                            </div>
                                        </div>
                                    @empty
                                        <p class="text-xs text-gray-400 italic">Nenhuma regra adicional configurada.</p>
                                    @endforelse
                                </div>
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            {{-- PASSO 3: SEQUÊNCIA DE MENSAGENS --}}
            <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full bg-purpura-600 text-white text-xs font-bold flex items-center justify-center shrink-0">
                            {{ $exibirSecaoFiltros ? '3' : '2' }}
                        </span>
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Sequência de mensagens</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Configure cada mensagem, canal, ação e regra de continuidade.</p>
                        </div>
                    </div>
                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ count($etapas) }} {{ count($etapas) === 1 ? 'mensagem' : 'mensagens' }}
                    </span>
                </div>

                <div class="p-6">
                    <div class="space-y-0">
                        @foreach($etapas as $index => $etapa)
                            @php
                                $canalEtapaAtual    = $etapa['canal_disparo'] ?? 'email';
                                $agendAtual         = ($index === 0 && $modo_disparo === 'evento') ? 'por_evento' : ($etapa['tipo_agendamento'] ?? 'data_fixa');
                                $filtroEngAtual     = $etapa['filtro_engajamento_anterior'] ?? 'todos';
                                $usaFiltroClique    = in_array($filtroEngAtual, ['clicou', 'nao_clicou'], true);
                                $linksEtapaAnterior = ($index > 0 && $usaFiltroClique) ? $this->obterLinksDaEtapaAnterior($index) : [];
                                $canalEtapaAnterior = $index > 0 ? ($etapas[$index - 1]['canal_disparo'] ?? 'email') : 'email';
                                $varsMapEtapa       = is_array($etapa['variaveis_map'] ?? null) ? $etapa['variaveis_map'] : [];

                                $usaAtrasoObrigatorio = in_array($agendAtual, ['apos_etapa_anterior', 'apos_inscricao', 'antes_inicio_ciclo', 'apos_fim_ciclo', 'apos_fim_matricula', 'antes_inicio_fase'], true);
                                $usaAtrasoOpcional    = in_array($agendAtual, ['inscricao_incompleta', 'apos_liberacao_fase'], true);
                                $usaSeletorFase       = in_array($agendAtual, ['apos_liberacao_fase', 'antes_inicio_fase'], true);
                                $opcoesFasesRef       = $usaSeletorFase ? $this->fasesEtapasReferencia : ['fases_formulario' => [], 'datas_ciclo' => []];

                                $templatesEtapa = $templates->filter(function ($t) use ($canalEtapaAtual) {
                                    $ct = $t->canal ?? 'email';

                                    return match ($canalEtapaAtual) {
                                        'email'    => in_array($ct, ['email', 'ambos'], true),
                                        'whatsapp' => in_array($ct, ['whatsapp', 'ambos'], true),
                                        'ambos'    => $ct === 'ambos',
                                        default    => true,
                                    };
                                });

                                $resumoQuando = $descreverQuando($etapa, $index, false);
                            @endphp

                            @if($index > 0)
                                <div class="flex flex-col items-center py-2">
                                    <div class="w-px h-3 bg-gray-300 dark:bg-gray-600"></div>
                                    <div class="inline-flex flex-wrap items-center justify-center gap-2 px-3 py-1 rounded-full bg-gray-100 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-[11px] text-gray-600 dark:text-gray-300">
                                        <span class="inline-flex items-center gap-1 font-medium"><i class="ph ph-clock text-purpura-600"></i> {{ $resumoQuando }}</span>
                                        <span class="text-gray-300 dark:text-gray-600">·</span>
                                        <span class="inline-flex items-center gap-1"><i class="ph ph-funnel text-gray-400"></i> {{ $labelsEngajamentoCurto[$filtroEngAtual] ?? 'Todos' }}</span>
                                    </div>
                                    <div class="w-px h-3 bg-gray-300 dark:bg-gray-600"></div>
                                </div>
                            @endif

                            <div wire:key="esteira-etapa-{{ $index }}" x-data="{ expandido: true }" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 overflow-hidden">
                                <div class="px-4 py-3 bg-gray-50/80 dark:bg-gray-900/80 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-2.5 flex-1 min-w-0">
                                        <span class="px-2 py-0.5 rounded-md bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-[11px] font-bold shrink-0">
                                            Mensagem #{{ $index + 1 }}
                                        </span>
                                        <input type="text" wire:model="etapas.{{ $index }}.nome" placeholder="Ex: Lembrete para concluir cadastro" class="w-full max-w-md bg-transparent border-transparent hover:border-gray-300 focus:bg-white dark:focus:bg-gray-800 focus:border-purpura-500 rounded-md text-xs font-semibold text-gray-900 dark:text-white px-2 py-1 transition">
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" @click="expandido = !expandido" class="px-2 py-1 text-[11px] font-medium text-gray-500 hover:text-gray-800 dark:hover:text-white rounded hover:bg-gray-200/60 dark:hover:bg-gray-700 transition inline-flex items-center gap-1">
                                            <span x-text="expandido ? 'Recolher' : 'Editar'"></span>
                                            <i class="ph text-xs" :class="expandido ? 'ph-caret-up' : 'ph-caret-down'"></i>
                                        </button>

                                        @if(count($etapas) > 1)
                                            <button type="button" wire:click="removerEtapa({{ $index }})" class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40 rounded transition" title="Remover esta mensagem">
                                                <i class="ph ph-trash text-sm"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                @error("etapas.{$index}.nome")
                                    <div class="px-4 pt-2 text-[11px] text-red-600">{{ $message }}</div>
                                @enderror

                                <div x-show="expandido" class="p-4 space-y-4">
                                    {{-- BLOCO A: QUANDO DISPARAR --}}
                                    <div class="p-3.5 rounded-lg bg-gray-50/70 dark:bg-gray-900/60 border border-gray-200/80 dark:border-gray-700/80 space-y-3">
                                        <span class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 block">
                                            Quando e para quem enviar
                                        </span>

                                        @if($index === 0 && $modo_disparo === 'evento')
                                            <div class="p-3 rounded-lg bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800 text-xs text-indigo-900 dark:text-indigo-200 flex items-center gap-2">
                                                <i class="ph-fill ph-lightning text-indigo-600 text-base shrink-0"></i>
                                                <span>
                                                    Dispara automaticamente assim que o evento gatilho
                                                    <code class="font-mono font-bold">{{ $evento_gatilho ?: '(selecione acima)' }}</code>
                                                    acontecer.
                                                </span>
                                            </div>
                                        @else
                                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                                                <div class="{{ $agendAtual === 'imediato' ? 'md:col-span-12' : 'md:col-span-6' }}">
                                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Quando disparar?</label>
                                                    <select wire:model.live="etapas.{{ $index }}.tipo_agendamento" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs py-2 px-2.5">
                                                        <optgroup label="Geral">
                                                            <option value="data_fixa">Em uma data e hora marcada</option>
                                                            <option value="imediato">Assim que a pessoa entrar na lista (imediato)</option>
                                                            @if($index > 0)
                                                                <option value="apos_etapa_anterior">Após um tempo da Mensagem #{{ $index }}</option>
                                                            @endif
                                                        </optgroup>
                                                        @if(in_array($publico_alvo, ['inscricoes', 'formulario_publico'], true))
                                                            <optgroup label="Inscrição / Preenchimento">
                                                                <option value="inscricao_incompleta">Inscrição incompleta (não finalizada)</option>
                                                                <option value="apos_inscricao">X dias/horas após a data da inscrição</option>
                                                            </optgroup>
                                                        @endif
                                                        @if(in_array($publico_alvo, ['inscricoes', 'estudantes', 'usuarios', 'lista_manual'], true))
                                                            <optgroup label="Ciclo e Matrícula">
                                                                <option value="antes_inicio_ciclo">X dias/horas antes do início do ciclo</option>
                                                                <option value="apos_fim_ciclo">X dias/horas após o encerramento do ciclo</option>
                                                                <option value="inicio_periodo_matricula">No início do período de matrícula do ciclo</option>
                                                                <option value="fim_periodo_matricula">No fim do período de matrícula do ciclo</option>
                                                                <option value="apos_fim_matricula">X dias/horas após o fim da matrícula</option>
                                                            </optgroup>
                                                        @endif
                                                        @if(in_array($publico_alvo, ['inscricoes', 'formulario_publico'], true))
                                                            <optgroup label="Fases / Etapas do Ciclo">
                                                                <option value="apos_liberacao_fase">Após liberação de uma nova fase do ciclo</option>
                                                                <option value="antes_inicio_fase">X dias/horas antes do início de uma etapa do ciclo</option>
                                                            </optgroup>
                                                        @endif
                                                    </select>
                                                </div>

                                                @if($agendAtual === 'data_fixa')
                                                    <div class="md:col-span-6">
                                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Data e hora do envio <span class="text-red-500">*</span></label>
                                                        <input type="datetime-local" wire:model.live.debounce.400ms="etapas.{{ $index }}.data_disparo" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs py-2 px-2.5">
                                                        @error("etapas.{$index}.data_disparo") <span class="text-[11px] text-red-600 block mt-1">{{ $message }}</span> @enderror
                                                    </div>
                                                @elseif($usaAtrasoObrigatorio || $usaAtrasoOpcional)
                                                    <div class="md:col-span-6">
                                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Tempo de espera @if($usaAtrasoObrigatorio)<span class="text-red-500">*</span>@endif</label>
                                                        <div class="flex items-center gap-2">
                                                            <input type="number" min="{{ $usaAtrasoOpcional ? 0 : 1 }}" max="365" wire:model.live.debounce.400ms="etapas.{{ $index }}.atraso_valor" class="w-20 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs text-center py-2">
                                                            <select wire:model.live="etapas.{{ $index }}.atraso_unidade" class="flex-1 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs py-2 px-2.5">
                                                                <option value="dias">dia(s)</option>
                                                                <option value="horas">hora(s)</option>
                                                            </select>
                                                        </div>
                                                        @error("etapas.{$index}.atraso_valor") <span class="text-[11px] text-red-600 block mt-1">{{ $message }}</span> @enderror
                                                    </div>
                                                @endif
                                            </div>

                                            @if($usaSeletorFase)
                                                <div class="p-3 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 space-y-1.5">
                                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                                                        {{ $agendAtual === 'antes_inicio_fase' ? 'Qual fase ou etapa do ciclo monitorar?' : 'Qual fase de liberação?' }}
                                                    </label>
                                                    <select wire:model.live="etapas.{{ $index }}.fase_referencia" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-xs py-2 px-2.5">
                                                        <option value="">{{ $agendAtual === 'apos_liberacao_fase' ? 'Qualquer nova fase liberada no ciclo' : 'Escolha a fase ou etapa...' }}</option>
                                                        @if(!empty($opcoesFasesRef['fases_formulario']))
                                                            <optgroup label="Fases do Formulário">
                                                                @foreach($opcoesFasesRef['fases_formulario'] as $refKey => $refLabel)
                                                                    <option value="{{ $refKey }}">{{ $refLabel }}</option>
                                                                @endforeach
                                                            </optgroup>
                                                        @endif
                                                        @if($agendAtual === 'antes_inicio_fase' && !empty($opcoesFasesRef['datas_ciclo']))
                                                            <optgroup label="Datas / Etapas do Ciclo">
                                                                @foreach($opcoesFasesRef['datas_ciclo'] as $refKey => $refLabel)
                                                                    <option value="{{ $refKey }}">{{ $refLabel }}</option>
                                                                @endforeach
                                                            </optgroup>
                                                        @endif
                                                    </select>
                                                    @error("etapas.{$index}.fase_referencia") <span class="text-[11px] text-red-600 block">{{ $message }}</span> @enderror
                                                </div>
                                            @endif
                                        @endif

                                        @if($index > 0)
                                            <div class="pt-3 border-t border-gray-200/70 dark:border-gray-700/70 space-y-2.5">
                                                <div>
                                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                                        Quem deve receber? <span class="text-gray-400 font-normal">(com base na Mensagem #{{ $index }})</span>
                                                    </label>
                                                    <select wire:model.live="etapas.{{ $index }}.filtro_engajamento_anterior" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs py-2 px-2.5">
                                                        <option value="todos">Todos que receberam a Mensagem #{{ $index }}</option>
                                                        <option value="nao_abriu">Apenas quem NÃO abriu / visualizou a Mensagem #{{ $index }}</option>
                                                        <option value="abriu">Apenas quem ABRIU / visualizou a Mensagem #{{ $index }}</option>
                                                        <option value="nao_clicou">Apenas quem NÃO clicou no e-mail da Mensagem #{{ $index }}</option>
                                                        <option value="clicou">Apenas quem CLICOU no e-mail da Mensagem #{{ $index }}</option>
                                                    </select>
                                                </div>

                                                @if($usaFiltroClique)
                                                    <div class="p-3 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 space-y-2">
                                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Qual link da Mensagem #{{ $index }} monitorar?</label>
                                                        <select wire:model.live="etapas.{{ $index }}.filtro_link_alvo" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-xs py-1.5 px-2.5">
                                                            <option value="">Qualquer link do e-mail</option>
                                                            @foreach($linksEtapaAnterior as $linkOpt)
                                                                <option value="{{ $linkOpt['chave'] }}">{{ $linkOpt['label'] }}</option>
                                                            @endforeach
                                                            <option value="__custom__">Informar outro link ou texto do botão...</option>
                                                        </select>
                                                        @if(($etapa['filtro_link_alvo'] ?? '') === '__custom__')
                                                            <input type="text" wire:model="etapas.{{ $index }}.filtro_link_custom" placeholder="Cole a URL ou o texto do botão" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-xs py-1.5 px-2.5">
                                                            @error("etapas.{$index}.filtro_link_custom") <span class="text-[11px] text-red-600 block">{{ $message }}</span> @enderror
                                                        @elseif($canalEtapaAnterior === 'whatsapp')
                                                            <p class="text-[11px] text-amber-600">Cliques em links são rastreados apenas em E-mail. Para WhatsApp, use "abriu / visualizou".</p>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        @endif
                                    </div>

                                    {{-- BLOCO B: CANAL, AÇÃO E TEMPLATE --}}
                                    <div class="space-y-3">
                                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                                            <div class="md:col-span-5">
                                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Canal de envio <span class="text-red-500">*</span></label>
                                                <div class="grid grid-cols-3 gap-1.5">
                                                    @foreach([
                                                        'email'    => ['label' => 'E-mail',   'icone' => 'ph-envelope-simple'],
                                                        'whatsapp' => ['label' => 'WhatsApp', 'icone' => 'ph-whatsapp-logo'],
                                                        'ambos'    => ['label' => 'Ambos',    'icone' => 'ph-intersect'],
                                                    ] as $cKey => $cInfo)
                                                        <button type="button"
                                                                wire:click="setCanalEtapa({{ $index }}, '{{ $cKey }}')"
                                                                class="py-2 px-2 rounded-lg border text-[11px] font-semibold transition flex items-center justify-center gap-1 {{ $canalEtapaAtual === $cKey ? 'border-gray-900 bg-gray-900 text-white dark:bg-white dark:border-white dark:text-gray-900' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50' }}">
                                                            <i class="ph {{ $cInfo['icone'] }} text-sm"></i>
                                                            <span>{{ $cInfo['label'] }}</span>
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>

                                            <div class="md:col-span-7">
                                                <div class="flex items-center justify-between mb-1">
                                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">Modelo de mensagem <span class="text-red-500">*</span></label>
                                                    <div class="flex items-center gap-2.5">
                                                        @if(!empty($etapa['template_id']) && $pode('comunicacao.esteira_disparo.visualizar'))
                                                            <button type="button" wire:click="previewTemplate({{ (int) $etapa['template_id'] }})" class="text-[11px] font-medium text-purpura-600 hover:underline inline-flex items-center gap-1">
                                                                <i class="ph ph-eye"></i> Visualizar
                                                            </button>
                                                        @endif
                                                        @if($pode('comunicacao.templates.criar'))
                                                            <a href="{{ route('templates.create') }}" target="_blank" class="text-[11px] text-gray-500 hover:underline">+ Novo modelo</a>
                                                        @endif
                                                    </div>
                                                </div>
                                                <select wire:model.live="etapas.{{ $index }}.template_id" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs py-2 px-2.5">
                                                    <option value="">Escolha um modelo compatível ({{ $templatesEtapa->count() }})...</option>
                                                    @foreach($templatesEtapa as $tpl)
                                                        <option value="{{ $tpl->id }}">
                                                            {{ $tpl->nome }} ({{ strtoupper($tpl->canal ?? 'EMAIL') }}){{ $tpl->suri_template_id ? ' • Suri' : '' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error("etapas.{$index}.template_id") <span class="text-[11px] text-red-600 block mt-1">{{ $message }}</span> @enderror
                                            </div>
                                        </div>

                                        {{-- AÇÃO EXECUTADA NA ETAPA (COMPATÍVEL COM AUTOMAÇÕES) --}}
                                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100 dark:border-gray-800">
                                            <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                                                <span class="font-medium">Ação:</span>
                                                <select wire:model="etapas.{{ $index }}.tipo_acao" class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-xs py-1 px-2">
                                                    <option value="enviar_email">Apenas enviar comunicação</option>
                                                    <option value="criar_aluno_enviar_email">Criar acesso de estudante + enviar credenciais</option>
                                                </select>
                                            </label>

                                            @if(count($varsMapEtapa) > 0)
                                                <div x-data="{ verVars: false }" class="w-full">
                                                    <button type="button" @click="verVars = !verVars" class="text-[11px] font-medium text-gray-500 hover:text-purpura-600 inline-flex items-center gap-1.5">
                                                        <i class="ph ph-brackets-curly"></i>
                                                        <span>Campos dinâmicos deste modelo ({{ count($varsMapEtapa) }})</span>
                                                        <i class="ph text-[10px]" :class="verVars ? 'ph-caret-up' : 'ph-caret-down'"></i>
                                                    </button>

                                                    <div x-show="verVars" x-cloak class="mt-2 p-3 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 space-y-2">
                                                        @foreach($varsMapEtapa as $varNome => $colSel)
                                                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                                                <div class="sm:col-span-5">
                                                                    <span class="font-mono text-[11px] px-2 py-0.5 rounded bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300">
                                                                        &#123;&#123;{{ $varNome }}&#125;&#125;
                                                                    </span>
                                                                </div>
                                                                <div class="sm:col-span-7">
                                                                    <select wire:model="etapas.{{ $index }}.variaveis_map.{{ $varNome }}" class="w-full text-[11px] rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white py-1 px-2">
                                                                        @foreach($colunasBanco as $grupoCol => $listaCols)
                                                                            <optgroup label="{{ $grupoCol }}">
                                                                                @foreach($listaCols as $colKey => $colLabel)
                                                                                    <option value="{{ $colKey }}">{{ $colLabel }}</option>
                                                                                @endforeach
                                                                            </optgroup>
                                                                        @endforeach
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-4 flex flex-col items-center">
                        <div class="w-px h-3 bg-gray-300 dark:bg-gray-600"></div>
                        <button type="button" wire:click="adicionarEtapa" class="w-full py-2.5 px-4 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 hover:border-purpura-500 hover:bg-purpura-50/40 dark:hover:bg-purpura-950/20 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:text-purpura-700 transition inline-flex items-center justify-center gap-1.5">
                            <i class="ph-bold ph-plus"></i> Adicionar próxima mensagem na sequência
                        </button>
                    </div>
                </div>
            </section>
        </div>

        {{-- COLUNA LATERAL DIREITA (RESUMO + REGRAS DE PARADA) --}}
        <aside class="lg:col-span-4 space-y-5 sticky top-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700 overflow-hidden">

                <div class="p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ $modo_disparo === 'evento' ? 'Base monitorada pelo gatilho' : 'Pessoas elegíveis agora' }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-300">
                            {{ $modo_disparo === 'evento' ? 'Evento' : ($publicosOpcoes[$publico_alvo]['titulo'] ?? 'Público') }}
                        </span>
                    </div>
                    <div class="text-3xl font-bold text-gray-900 dark:text-white mt-1.5">
                        {{ number_format($resumoPub['total_elegiveis'] ?? 0, 0, ',', '.') }}
                    </div>

                    @if($modo_disparo === 'evento')
                        <p class="text-[11px] text-indigo-700 dark:text-indigo-300 mt-2">
                            A 1ª mensagem dispara automaticamente quando o evento gatilho acontecer; as etapas seguintes seguem a linha do tempo.
                        </p>
                    @else
                        <div class="mt-3.5 pt-3 border-t border-gray-100 dark:border-gray-700 space-y-1.5 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span> Recebem agora (1ª msg)
                                </span>
                                <span class="font-bold text-emerald-700 dark:text-emerald-400">{{ number_format($resumoPub['recebem_agora'] ?? 0, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-600 dark:text-gray-400 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span> Aguardando prazo
                                </span>
                                <span class="font-bold text-amber-700 dark:text-amber-400">{{ number_format($resumoPub['aguardando_prazo'] ?? 0, 0, ',', '.') }}</span>
                            </div>
                            @if(($resumoPub['fora_prazo_retroativo'] ?? 0) > 0)
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-500 dark:text-gray-400 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-gray-400 shrink-0"></span> Poupados (prazo passado)
                                    </span>
                                    <span class="font-semibold text-gray-600 dark:text-gray-300">{{ number_format($resumoPub['fora_prazo_retroativo'], 0, ',', '.') }}</span>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- MAPA RESUMIDO DA SEQUÊNCIA --}}
                <div class="p-5 space-y-3">
                    <h4 class="text-xs font-semibold text-gray-800 dark:text-gray-200">Resumo da sequência</h4>
                    <ol class="space-y-2.5">
                        @foreach($etapas as $rIndex => $rEtapa)
                            @php
                                $rCanal  = match ($rEtapa['canal_disparo'] ?? 'email') { 'whatsapp' => 'WhatsApp', 'ambos' => 'E-mail + WPP', default => 'E-mail' };
                                $rQuando = $descreverQuando($rEtapa, $rIndex, true);
                            @endphp
                            <li class="flex items-start gap-2.5 text-xs">
                                <span class="w-5 h-5 rounded-full bg-gray-100 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-[10px] font-bold text-gray-700 dark:text-gray-300 flex items-center justify-center shrink-0 mt-0.5">
                                    {{ $rIndex + 1 }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium text-gray-900 dark:text-white truncate">{{ $rEtapa['nome'] ?: 'Mensagem #' . ($rIndex + 1) }}</div>
                                    <div class="text-[11px] text-gray-500">{{ $rCanal }} · {{ $rQuando }}</div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>

                {{-- REGRAS DE PARADA E CONTROLE --}}
                <div class="p-5 space-y-3">
                    <h4 class="text-xs font-semibold text-gray-800 dark:text-gray-200">Regras de envio e parada</h4>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" wire:model.live="revalidar_condicoes_no_envio" class="mt-0.5 rounded text-purpura-600 border-gray-300">
                        <div class="text-xs">
                            <span class="font-medium text-gray-900 dark:text-white block">Parar se a pessoa sair dos filtros</span>
                            <span class="text-[11px] text-gray-500">Revalida antes de cada etapa se ela ainda atende às regras.</span>
                        </div>
                    </label>

                    @if(in_array($publico_alvo, ['inscricoes', 'formulario_publico'], true))
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" wire:model.live="sair_ao_concluir_formulario" class="mt-0.5 rounded text-purpura-600 border-gray-300">
                            <div class="text-xs">
                                <span class="font-medium text-gray-900 dark:text-white block">Parar ao finalizar o formulário</span>
                                <span class="text-[11px] text-gray-500">Interrompe lembretes assim que o preenchimento for concluído.</span>
                            </div>
                        </label>
                    @endif

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" wire:model.live="apenas_horario_comercial" class="mt-0.5 rounded text-purpura-600 border-gray-300">
                        <div class="text-xs">
                            <span class="font-medium text-gray-900 dark:text-white block">Respeitar horário comercial</span>
                            <span class="text-[11px] text-gray-500">Envia mensagens apenas entre 08h e 20h.</span>
                        </div>
                    </label>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" wire:model="ignorar_antispam" class="mt-0.5 rounded text-purpura-600 border-gray-300">
                        <div class="text-xs">
                            <span class="font-medium text-gray-900 dark:text-white block">Ignorar trava anti-spam</span>
                            <span class="text-[11px] text-gray-500">Permite disparar mesmo se o destinatário já recebeu este template antes.</span>
                        </div>
                    </label>

                    @if($modo_disparo === 'agendada')
                        <label class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer transition {{ $incluir_retroativos ? 'border-amber-300 bg-amber-50/50 dark:border-amber-800 dark:bg-amber-950/20' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-900/40' }}">
                            <input type="checkbox" wire:model.live="incluir_retroativos" class="mt-0.5 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                            <div class="text-xs">
                                <span class="font-semibold text-gray-900 dark:text-white block">Disparar para prazos já vencidos (retroativo)</span>
                                <span class="text-[11px] text-gray-500 dark:text-gray-400">Inclui quem atingiu o prazo antes da criação desta esteira.</span>
                            </div>
                        </label>
                    @endif
                </div>

                @if($esteiraId ? $pode('comunicacao.esteira_disparo.editar') : $pode('comunicacao.esteira_disparo.criar'))
                    <div class="p-5 bg-gray-50/70 dark:bg-gray-900/50">
                        <button type="submit" wire:loading.attr="disabled" class="w-full py-2.5 px-4 bg-purpura-600 hover:bg-purpura-700 disabled:opacity-60 text-white font-semibold text-xs rounded-lg transition inline-flex items-center justify-center gap-2">
                            <i class="ph ph-check-circle text-base"></i>
                            <span wire:loading.remove wire:target="salvar">{{ $esteiraId ? 'Salvar alterações' : 'Salvar esteira' }}</span>
                            <span wire:loading wire:target="salvar">Salvando...</span>
                        </button>
                    </div>
                @endif
            </div>
        </aside>
    </form>

    {{-- MODAL DE UNIDADES / CURSOS / TURNOS --}}
    @if($modalConfigComboAberto)
        <div class="fixed inset-0 z-[260] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm px-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-4xl border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">
                <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Escolher unidades, cursos e turnos</h3>
                        <p class="text-xs text-gray-500">Deixando tudo desmarcado, inclui todas as opções.</p>
                    </div>
                    <button type="button" wire:click="$set('modalConfigComboAberto', false)" class="text-gray-400 hover:text-gray-700 p-1">
                        <i class="ph ph-x text-lg"></i>
                    </button>
                </div>

                <div class="flex flex-col md:flex-row h-[400px] bg-white dark:bg-gray-800 divide-y md:divide-y-0 md:divide-x divide-gray-200 dark:divide-gray-700">
                    <div class="flex-1 flex flex-col overflow-hidden">
                        <div class="p-2.5 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase text-gray-500">1. Unidades</span>
                            <span class="text-[11px] text-gray-500">{{ count($comboUnidadesSelecionadas) }} sel.</span>
                        </div>
                        <div class="flex-1 overflow-y-auto p-2 custom-scrollbar space-y-1">
                            @foreach($unidadesDb as $u)
                                <div wire:key="esteira-uni-{{ $u->id }}" wire:click="setComboActiveUnidade({{ $u->id }})" class="flex items-center justify-between p-2 rounded-lg cursor-pointer transition {{ $comboActiveUnidadeId == $u->id ? 'bg-gray-100 dark:bg-gray-700 font-semibold' : 'hover:bg-gray-50 dark:hover:bg-gray-700/50' }}">
                                    <label class="flex items-center gap-2 cursor-pointer flex-1" wire:click.stop>
                                        <input type="checkbox" wire:model.live="comboUnidadesSelecionadas" value="{{ $u->id }}" class="w-4 h-4 border-gray-300 rounded text-purpura-600">
                                        <span class="text-xs text-gray-800 dark:text-gray-200">{{ $u->nome }}</span>
                                    </label>
                                    <i class="ph ph-caret-right text-xs text-gray-400"></i>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex-1 flex flex-col overflow-hidden">
                        <div class="p-2.5 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase text-gray-500">2. Cursos</span>
                            <span class="text-[11px] text-gray-500">{{ count($comboCursosSelecionados) }} sel.</span>
                        </div>
                        <div class="flex-1 overflow-y-auto p-2 custom-scrollbar space-y-1">
                            @if($comboActiveUnidadeId)
                                @foreach($cursosDb->filter(fn($c) => $c->unidades->contains('id', $comboActiveUnidadeId)) as $c)
                                    @php $chaveCursoUnidade = $comboActiveUnidadeId . '-' . $c->id; @endphp
                                    <div wire:key="esteira-cur-{{ $chaveCursoUnidade }}" wire:click="setComboActiveCurso({{ $c->id }})" class="flex items-center justify-between p-2 rounded-lg cursor-pointer transition {{ $comboActiveCursoId == $c->id ? 'bg-gray-100 dark:bg-gray-700 font-semibold' : 'hover:bg-gray-50 dark:hover:bg-gray-700/50' }}">
                                        <label class="flex items-center gap-2 cursor-pointer flex-1" wire:click.stop>
                                            <input type="checkbox" wire:model.live="comboCursosSelecionados" value="{{ $chaveCursoUnidade }}" class="w-4 h-4 border-gray-300 rounded text-purpura-600">
                                            <span class="text-xs text-gray-800 dark:text-gray-200">{{ $c->nome }}</span>
                                        </label>
                                        <i class="ph ph-caret-right text-xs text-gray-400"></i>
                                    </div>
                                @endforeach
                            @else
                                <div class="h-full flex items-center justify-center text-gray-400 text-xs p-4 text-center">Clique em uma unidade à esquerda</div>
                            @endif
                        </div>
                    </div>

                    <div class="flex-1 flex flex-col overflow-hidden">
                        <div class="p-2.5 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase text-gray-500">3. Turnos</span>
                            <span class="text-[11px] text-gray-500">{{ count($comboTurnosSelecionados) }} sel.</span>
                        </div>
                        <div class="flex-1 overflow-y-auto p-2 custom-scrollbar space-y-1">
                            @if($comboActiveUnidadeId && $comboActiveCursoId)
                                @php
                                    $cursoComboObj   = $cursosDb->firstWhere('id', $comboActiveCursoId);
                                    $turnosComboList = $cursoComboObj
                                        ? (method_exists($cursoComboObj, 'turnosNaUnidade') ? $cursoComboObj->turnosNaUnidade((int) $comboActiveUnidadeId) : $cursoComboObj->turnosVinculados)
                                        : collect();
                                @endphp
                                @foreach($turnosComboList as $t)
                                    @php $chaveTurnoCompleta = $comboActiveUnidadeId . '-' . $comboActiveCursoId . '-' . $t->id; @endphp
                                    <div wire:key="esteira-tur-{{ $chaveTurnoCompleta }}" class="flex items-center p-2 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <label class="flex items-center gap-2 cursor-pointer flex-1">
                                            <input type="checkbox" wire:model.live="comboTurnosSelecionados" value="{{ $chaveTurnoCompleta }}" class="w-4 h-4 border-gray-300 rounded text-purpura-600">
                                            <span class="text-xs text-gray-800 dark:text-gray-200">{{ $t->nome }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            @else
                                <div class="h-full flex items-center justify-center text-gray-400 text-xs p-4 text-center">Clique em um curso ao centro</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="px-5 py-3 bg-gray-50 dark:bg-gray-900 border-t border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <span class="text-xs text-gray-500">Sem seleção = inclui todas as opções.</span>
                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="$set('modalConfigComboAberto', false)" class="btn btn--secondary btn--small">Cancelar</button>
                        <button type="button" wire:click="confirmarConfigComboAcademico" class="btn btn--primary btn--small bg-purpura-600 hover:bg-purpura-700 border-none">Aplicar filtro</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>