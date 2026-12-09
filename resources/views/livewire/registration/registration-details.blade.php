@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'baixar_fichar'          => $pode('inscricao.inscritos.baixar_fichar'),
        'status'                 => $pode('inscricao.inscritos.status'),
        'visualizar_comunicados' => $pode('inscricao.inscritos.visualizar_comunicados'),
        'visualizar_laudo'       => $pode('inscricao.inscritos.visualizar_laudo'),
        'visualizar'             => $pode('inscricao.inscritos.visualizar'),
        'enviar_docs'            => $pode('inscricao.inscritos.enviar_docs'),
        'validar_docs'           => $pode('inscricao.inscritos.validar_docs'),
    ];

    $dinamicos = is_string($inscricao->dados_dinamicos) ? json_decode($inscricao->dados_dinamicos, true) : ($inscricao->dados_dinamicos ?? []);
    if (!is_array($dinamicos)) $dinamicos = [];

    $mapaParticipante = $dinamicos['_preenchido_por_participante'] ?? [];
    $ultimoAtendimentoParticipante = $mapaParticipante['_ultimo_atendimento'] ?? null;
    $podeEditarAssistido = $this->usuarioPodeEditarAssistido();
    $podeAlterarVinculo = $this->usuarioPodeAlterarVinculoAcademico();

    $partesNomeCab = preg_split('/\s+/', trim((string) $inscricao->nome)) ?: ['?'];
    $avatarIniciais = mb_strtoupper(
        mb_substr($partesNomeCab[0] ?? '', 0, 1)
        . (count($partesNomeCab) > 1 ? mb_substr(end($partesNomeCab), 0, 1) : mb_substr($partesNomeCab[0] ?? '', 1, 1))
    );

    $statusAtualNome = $inscricao->statusInscricao->nome ?? 'Sem Status';
    $corBg = match(mb_strtolower(trim($statusAtualNome), 'UTF-8')) {
        'aprovado'   => 'tag--filled tag--pistache',
        'reprovado'  => 'tag--filled tag--pitaya',
        'lead'       => 'tag--filled tag--purpura',
        'incompleto' => 'tag--filled tag--neutral',
        default      => 'tag--filled tag--ponkan',
    };

    $dataNascCarbon = $inscricao->data_nascimento ? \Carbon\Carbon::parse($inscricao->data_nascimento) : null;
    $docsExigidos = $this->documentosExigidos;
    $qtdDocsExigidos = $docsExigidos->count();
@endphp

<div class="p-6 max-w-[1400px] mx-auto font-sans"
     wire:poll.15s.visible="verificarLockInscricao"
     x-data="{
        emailModal: $wire.entangle('modalEmailAberto'),
        urlEmbedAtiva: $wire.entangle('urlEmbedAtiva'),
        historicoAberto: $wire.entangle('modalHistoricoFormularioAberto'),
        trocaVinculoAberto: $wire.entangle('modalTrocaVinculoAberto'),
        antiSpamAberto: $wire.entangle('modalAntiSpamAberto')
     }"
     x-effect="document.body.classList.toggle('overflow-hidden', Boolean(emailModal || urlEmbedAtiva || historicoAberto || trocaVinculoAberto || antiSpamAberto))">

    <x-breadcrumb :items="[
        ['label' => 'Admin', 'url' => '#'],
        ['label' => 'Inscrições', 'url' => route('inscricoes.index') ?? '#'],
        ['label' => 'Ficha do Candidato', 'url' => '#']
    ]" />

    @if($isLockedByOther)
        <div class="mb-4 px-4 py-3 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 flex items-center gap-2.5 text-xs text-amber-900 dark:text-amber-200">
            <i class="ph-fill ph-lock-key text-base text-amber-600 shrink-0"></i>
            <span>
                <strong>Inscrição em edição por {{ $lockOwnerName }}.</strong>
                Alteração de dados, mudança de status e upload de documentos estão desabilitados no momento (apenas visualização).
            </span>
        </div>
    @endif

    <x-details-card
        title="Ficha do Candidato"
        subtitle="Inscrição iniciada em {{ $this->getDataInscricao()->format('d/m/Y \à\s H:i') }}"
        backUrl="{{ route('inscricoes.index') ?? '#' }}"
        backLabel="Voltar à Lista"
        avatarInitials="{{ $avatarIniciais }}"
        itemName="{{ $inscricao->nome }}"
        itemDescription="CPF: {{ $inscricao->cpf }} • {{ $inscricao->email }}">

        <x-slot name="badge">
            @if($inscricao->legado)
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase bg-amber-50 text-amber-800 border border-amber-300 shadow-2xs"
                      title="Registro Legado: alterações e movimentações estão desativadas">
                    <i class="ph-fill ph-lock-key text-sm text-amber-600"></i>
                    <span>Legado (Somente Leitura)</span>
                </span>
            @endif
            <div class="flex flex-col sm:flex-row items-end sm:items-center gap-2.5 flex-wrap justify-end">
                @if($ultimoAtendimentoParticipante || $inscricao->origem === 'manual')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-2xs"
                          title="Esta inscrição possui dados preenchidos ou enviados por um Participante (funcionário)">
                        <i class="ph-fill ph-user-switch text-sm text-indigo-600"></i>
                        <span>Preenchido por Participante{{ !empty($ultimoAtendimentoParticipante['user_nome']) ? ': ' . $ultimoAtendimentoParticipante['user_nome'] : '' }}</span>
                    </span>
                @endif

                <span class="tag tag--small {{ $corBg }} border-0 uppercase">
                    {{ $statusAtualNome }}
                </span>

                @if($perms['baixar_fichar'])
                    <button type="button"
                            wire:click="baixarFichaInscricaoPdf({{ $inscricao->id }})"
                            wire:loading.attr="disabled"
                            wire:target="baixarFichaInscricaoPdf"
                            class="btn btn--secondary btn--small !h-[30px] !px-3 !text-[11px] bg-white border border-gray-200 text-purpura-700 hover:bg-purpura-50 flex items-center gap-1.5 shadow-2xs disabled:opacity-60">
                        <i class="ph-bold ph-file-pdf text-sm text-purpura-600"></i> Ficha de Inscrição (PDF)
                    </button>
                @endif

                @if(!$inscricao->legado && $perms['status'])
                    <div class="flex items-center gap-1.5 bg-gray-50 p-1 rounded-lg border border-gray-200 {{ $isLockedByOther ? 'opacity-60' : '' }}"
                         @if($isLockedByOther) title="Desabilitado: inscrição em edição por {{ $lockOwnerName }}" @endif>
                        <select wire:model="status_selecionado" @disabled($isLockedByOther) class="border-none bg-transparent rounded-md text-[11px] font-bold text-gray-700 focus:ring-0 py-1 pl-2 pr-6 {{ $isLockedByOther ? 'cursor-not-allowed' : 'cursor-pointer hover:bg-gray-100' }} transition-colors shadow-none">
                            @foreach($todosStatus as $status)
                                <option value="{{ $status->id }}">{{ $status->nome }}</option>
                            @endforeach
                        </select>
                        <button type="button"
                                wire:click="atualizarStatus"
                                wire:loading.attr="disabled"
                                wire:target="atualizarStatus"
                                @disabled($isLockedByOther)
                                class="btn btn--primary btn--small !h-[28px] !px-3 !text-[10px] uppercase disabled:opacity-50 disabled:cursor-not-allowed">
                            <span wire:loading.remove wire:target="atualizarStatus">Mover</span>
                            <span wire:loading wire:target="atualizarStatus">...</span>
                        </button>
                    </div>
                @endif
            </div>
        </x-slot>

        <div>
            <span class="block t-label-12-semibold text-gray-500 uppercase tracking-wider mb-1">Nascimento (Idade)</span>
            <span class="block text-sm font-bold text-gray-900 mt-1">
                {{ $dataNascCarbon ? $dataNascCarbon->format('d/m/Y') : 'Não informada' }}
                @if($dataNascCarbon)
                    <span class="text-purpura-600 ml-1">({{ $dataNascCarbon->age }} anos)</span>
                @endif
            </span>
        </div>
        <div>
            <span class="block t-label-12-semibold text-gray-500 uppercase tracking-wider mb-1">Celular / Telefone</span>
            <span class="block text-sm font-bold text-gray-900 mt-1">{{ $inscricao->celular ?? 'Não informado' }}</span>
        </div>
        <div>
            <span class="block t-label-12-semibold text-gray-500 uppercase tracking-wider mb-1">Oferta / Situação</span>
            <span class="block text-sm font-bold text-gray-900 mt-1">
                @if($inscricao->deseja_informar)
                    <span class="text-ponkan-600 font-bold"><i class="ph-fill ph-clock"></i> Lista de Espera</span>
                @else
                    {{ $inscricao->unidade->nome ?? 'Não informada' }}
                @endif
            </span>
        </div>
        <div>
            <span class="block t-label-12-semibold text-gray-500 uppercase tracking-wider mb-1">Última Atualização</span>
            <span class="block text-sm font-bold text-gray-900 mt-1">{{ $this->getDataAtualizacao()->format('d/m/Y \à\s H:i') }}</span>
        </div>
    </x-details-card>

    {{-- MENU DE NAVEGAÇÃO EM ABAS --}}
    <div class="mt-8 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-4 px-2">
        <div class="flex gap-6 overflow-x-auto no-scrollbar">
            <button type="button" wire:click="setAba('geral')" class="pb-3 text-sm font-bold transition-colors border-b-2 whitespace-nowrap flex items-center gap-1.5 {{ $abaAtiva === 'geral' ? 'border-purpura-600 text-purpura-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
                <i class="ph-bold ph-identification-card"></i> Geral e Dados
            </button>

            <button type="button" wire:click="setAba('documentacao')" class="pb-3 text-sm font-bold transition-colors border-b-2 whitespace-nowrap flex items-center gap-1.5 {{ $abaAtiva === 'documentacao' ? 'border-purpura-600 text-purpura-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
                <i class="ph-bold ph-folder-open"></i> Documentação
                @if($qtdDocsExigidos > 0)
                    <span class="px-1.5 py-0.5 text-[10px] rounded-full bg-purpura-50 text-purpura-700 border border-purpura-200">
                        {{ $qtdDocsExigidos }}
                    </span>
                @endif
            </button>

            <button type="button" wire:click="setAba('formularios')" class="pb-3 text-sm font-bold transition-colors border-b-2 whitespace-nowrap flex items-center gap-1.5 {{ $abaAtiva === 'formularios' ? 'border-purpura-600 text-purpura-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
                <i class="ph-bold ph-browsers"></i> Formulários
            </button>

            <button type="button" wire:click="setAba('movimentacao')" class="pb-3 text-sm font-bold transition-colors border-b-2 whitespace-nowrap flex items-center gap-1.5 {{ $abaAtiva === 'movimentacao' ? 'border-purpura-600 text-purpura-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
                <i class="ph-bold ph-clock-counter-clockwise"></i> Movimentação
            </button>

            @if($perms['visualizar_comunicados'])
                <button type="button" wire:click="setAba('comunicacao')" class="pb-3 text-sm font-bold transition-colors border-b-2 whitespace-nowrap flex items-center gap-1.5 {{ $abaAtiva === 'comunicacao' ? 'border-purpura-600 text-purpura-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
                    <i class="ph-bold ph-envelope-simple"></i> Comunicação
                </button>
            @endif
        </div>

        <span wire:loading wire:target="setAba" class="text-xs font-semibold text-purpura-600 inline-flex items-center gap-1.5 pb-2 shrink-0">
            <i class="ph-bold ph-spinner animate-spin"></i> Carregando...
        </span>
    </div>

    <div wire:loading.class="opacity-60 pointer-events-none transition-opacity" wire:target="setAba">

    {{-- ===================================================================== --}}
    {{-- ABA 1: GERAL E EDIÇÃO ASSISTIDA POR PARTICIPANTE                      --}}
    {{-- ===================================================================== --}}
    @if($abaAtiva === 'geral')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mt-6 animate-fade-in-down" wire:key="rd-aba-geral">
            <div class="lg:col-span-2">
                <div class="card p-6 md:p-8 space-y-10">

                    @php
                        $regAbandono = $dinamicos['_registro_abandono'] ?? null;
                    @endphp
                    @if(!empty($regAbandono) && (int) $inscricao->etapa_atual !== 99)
                        <div class="p-4 rounded-lg border {{ ($regAbandono['opcao'] ?? '') === 'desisti' ? 'bg-red-50 border-red-200 text-red-900' : 'bg-amber-50 border-amber-200 text-amber-900' }} flex items-start justify-between gap-4">
                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-md flex items-center justify-center shrink-0 mt-0.5 {{ ($regAbandono['opcao'] ?? '') === 'desisti' ? 'bg-red-100 text-red-600' : 'bg-amber-100 text-amber-600' }}">
                                    <i class="ph-fill {{ ($regAbandono['opcao'] ?? '') === 'desisti' ? 'ph-x-circle' : 'ph-clock-clockwise' }} text-lg"></i>
                                </div>
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h4 class="text-xs font-bold uppercase tracking-wider">
                                            Motivo de Interrupção / Abandono: {{ $regAbandono['opcao_label'] ?? ucfirst($regAbandono['opcao'] ?? '-') }}
                                        </h4>
                                        <span class="px-2 py-0.5 text-[10px] font-mono rounded bg-white border border-gray-200 text-gray-700">
                                            Passo #{{ $regAbandono['etapa_atual'] ?? $inscricao->etapa_atual }} · {{ $regAbandono['data_hora'] ?? '-' }}
                                        </span>
                                    </div>
                                    @if(!empty($regAbandono['observacao']))
                                        <p class="text-xs mt-1.5 font-medium leading-relaxed">
                                            <b>Comentário do candidato:</b> "{{ $regAbandono['observacao'] }}"
                                        </p>
                                    @else
                                        <p class="text-xs text-gray-600 mt-1">
                                            Nenhum comentário adicional foi digitado pelo candidato.
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- BARRA DE ATENDIMENTO ASSISTIDO PELO PARTICIPANTE --}}
                    @if($podeEditarAssistido)
                        <div class="p-4 rounded-lg border {{ $modoEdicaoAssistida ? 'bg-indigo-50 border-indigo-300' : 'bg-gray-50 border-gray-200' }} flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-lg bg-indigo-600 text-white flex items-center justify-center shrink-0 mt-0.5">
                                    <i class="ph-fill ph-user-switch text-lg"></i>
                                </div>
                                <div>
                                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-gray-900">
                                        Modo Participante (Preenchimento Assistido)
                                    </h4>
                                    <p class="text-xs text-gray-600 mt-0.5">
                                        Edite os dados abaixo caso o candidato tenha dificuldade com tecnologia. Os campos alterados receberão o selo <b>Preenchido por Participante</b>.
                                    </p>
                                </div>
                            </div>

                            <div class="shrink-0 flex items-center gap-2">
                                @if(!$modoEdicaoAssistida)
                                    <button type="button"
                                            wire:click="iniciarEdicaoAssistida"
                                            wire:loading.attr="disabled"
                                            wire:target="iniciarEdicaoAssistida"
                                            @disabled($isLockedByOther)
                                            @if($isLockedByOther) title="Em edição por {{ $lockOwnerName }}" @endif
                                            class="px-3.5 py-2 text-xs font-bold rounded-lg transition flex items-center gap-1.5 {{ $isLockedByOther ? 'bg-gray-200 text-gray-500 cursor-not-allowed' : 'bg-indigo-600 hover:bg-indigo-700 text-white' }}">
                                        <i class="ph-bold {{ $isLockedByOther ? 'ph-lock-key' : 'ph-pencil-simple' }}"></i>
                                        {{ $isLockedByOther ? "Em edição ({$lockOwnerName})" : 'Editar Dados da Inscrição' }}
                                    </button>
                                @else
                                    <button type="button" wire:click="cancelarEdicaoAssistida" class="px-3 py-2 bg-white border border-gray-300 text-gray-700 text-xs font-bold rounded-lg hover:bg-gray-50 transition">
                                        Cancelar
                                    </button>
                                    <button type="button"
                                            wire:click="salvarEdicaoAssistida"
                                            wire:loading.attr="disabled"
                                            wire:target="salvarEdicaoAssistida"
                                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow-xs transition flex items-center gap-1.5 disabled:opacity-60">
                                        <i class="ph-bold ph-floppy-disk"></i>
                                        <span wire:loading.remove wire:target="salvarEdicaoAssistida">Salvar como Participante</span>
                                        <span wire:loading wire:target="salvarEdicaoAssistida">Salvando...</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if($modoEdicaoAssistida)
                        {{-- FORMULÁRIO DE EDIÇÃO ASSISTIDA PELO PARTICIPANTE --}}
                        <form wire:submit.prevent="salvarEdicaoAssistida"
                              x-data="{ pcdAssistido: $wire.entangle('formFixo.possui_deficiencia') }"
                              class="space-y-8">
                            <section class="space-y-4">
                                <h3 class="t-label-12-semibold tracking-wider text-indigo-700 uppercase flex items-center gap-2 border-b border-indigo-100 pb-2">
                                    <i class="ph-fill ph-identification-card text-lg"></i> 1. Dados Pessoais e Curso
                                </h3>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Nome Completo *</label>
                                        <input type="text" wire:model="formFixo.nome" class="w-full rounded-lg border-gray-300 text-sm">
                                        @error('formFixo.nome') <span class="text-xs text-red-500 font-bold">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">CPF *</label>
                                        <input type="text" wire:model="formFixo.cpf" class="w-full rounded-lg border-gray-300 text-sm">
                                        @error('formFixo.cpf') <span class="text-xs text-red-500 font-bold">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Data de Nascimento</label>
                                        <input type="date" wire:model="formFixo.data_nascimento" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Celular / Telefone</label>
                                        <input type="text" wire:model="formFixo.celular" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">E-mail *</label>
                                        <input type="email" wire:model="formFixo.email" class="w-full rounded-lg border-gray-300 text-sm">
                                        @error('formFixo.email') <span class="text-xs text-red-500 font-bold">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Unidade</label>
                                        <select wire:model="formFixo.unidade_id" @disabled(!$podeAlterarVinculo) class="w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100 disabled:cursor-not-allowed">
                                            <option value="">Selecione...</option>
                                            @foreach($unidadesDb as $uObj)
                                                <option value="{{ $uObj->id }}">{{ $uObj->nome }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Curso</label>
                                        <select wire:model="formFixo.curso_id" @disabled(!$podeAlterarVinculo) class="w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100 disabled:cursor-not-allowed">
                                            <option value="">Selecione...</option>
                                            @foreach($cursosDb as $cObj)
                                                <option value="{{ $cObj->id }}">{{ $cObj->nome }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Turno</label>
                                        <select wire:model="formFixo.turno_id" @disabled(!$podeAlterarVinculo) class="w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100 disabled:cursor-not-allowed">
                                            <option value="">Selecione...</option>
                                            @foreach($turnosDb as $tObj)
                                                <option value="{{ $tObj->id }}">{{ $tObj->nome }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Possui Deficiência (PcD)?</label>
                                        <select x-model="pcdAssistido" class="w-full rounded-lg border-gray-300 text-sm">
                                            <option value="nao">Não</option>
                                            <option value="sim">Sim</option>
                                        </select>
                                    </div>
                                    <div x-show="pcdAssistido === 'sim'" x-cloak>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Natureza da Deficiência</label>
                                        <select wire:model="formFixo.natureza_deficiencia" class="w-full rounded-lg border-gray-300 text-sm">
                                            <option value="">Selecione...</option>
                                            <option value="fisica">Física</option>
                                            <option value="auditiva">Auditiva</option>
                                            <option value="visual">Visual</option>
                                            <option value="intelectual">Intelectual</option>
                                            <option value="multipla">Múltipla</option>
                                        </select>
                                    </div>
                                    <div x-show="pcdAssistido === 'sim'" x-cloak>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Anexar / Substituir Laudo PcD (PDF ou Imagem)</label>
                                        <input type="file" wire:model="laudoPcdAssistidoUpload" accept=".pdf,.jpg,.jpeg,.png,.webp" class="block w-full text-xs text-gray-600 border border-gray-300 rounded-lg p-1.5 bg-white">
                                        @error('laudoPcdAssistidoUpload') <span class="text-xs text-red-500 font-bold block mt-1">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            </section>

                            <section class="space-y-4">
                                <h3 class="t-label-12-semibold tracking-wider text-indigo-700 uppercase flex items-center gap-2 border-b border-indigo-100 pb-2">
                                    <i class="ph-fill ph-map-pin text-lg"></i> 2. Endereço
                                </h3>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">CEP</label>
                                        <input type="text" wire:model="formFixo.cep" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Logradouro / Rua</label>
                                        <input type="text" wire:model="formFixo.logradouro" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Número</label>
                                        <input type="text" wire:model="formFixo.numero" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Complemento</label>
                                        <input type="text" wire:model="formFixo.complemento" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Bairro</label>
                                        <input type="text" wire:model="formFixo.bairro" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Cidade</label>
                                        <input type="text" wire:model="formFixo.cidade" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Estado (UF)</label>
                                        <input type="text" wire:model="formFixo.estado" maxlength="2" class="w-full rounded-lg border-gray-300 text-sm uppercase">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-700 mb-1">Região</label>
                                        <input type="text" wire:model="formFixo.regiao" class="w-full rounded-lg border-gray-300 text-sm">
                                    </div>
                                </div>
                            </section>

                            @php $camposDinCiclo = $this->camposDinamicosCiclo; @endphp
                            @if($camposDinCiclo->count() > 0)
                                <section class="space-y-4">
                                    <h3 class="t-label-12-semibold tracking-wider text-indigo-700 uppercase flex items-center gap-2 border-b border-indigo-100 pb-2">
                                        <i class="ph-fill ph-list-dashes text-lg"></i> 3. Questionário Complementar do Ciclo
                                    </h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        @foreach($camposDinCiclo as $cDin)
                                            @continue(in_array($cDin->tipo, ['file', 'signature']))
                                            @php
                                                $opcoesCampo = is_array($cDin->opcoes) ? $cDin->opcoes : (json_decode($cDin->opcoes ?? '[]', true) ?: []);
                                            @endphp
                                            <div wire:key="rd-edit-din-{{ $cDin->id }}">
                                                <label class="block text-xs font-bold text-gray-700 mb-1">{{ strip_tags($cDin->label) }}</label>
                                                @if(in_array($cDin->tipo, ['select', 'radio']) && !empty($opcoesCampo))
                                                    <select wire:model="formDinamico.{{ $cDin->name }}" class="w-full rounded-lg border-gray-300 text-sm">
                                                        <option value="">Selecione...</option>
                                                        @foreach($opcoesCampo as $opt)
                                                            <option value="{{ $opt }}">{{ $opt }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="text" wire:model="formDinamico.{{ $cDin->name }}" class="w-full rounded-lg border-gray-300 text-sm">
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                                <button type="button" wire:click="cancelarEdicaoAssistida" class="btn btn--secondary btn--medium">Cancelar</button>
                                <button type="submit" wire:loading.attr="disabled" wire:target="salvarEdicaoAssistida" class="btn btn--primary btn--medium bg-emerald-600 hover:bg-emerald-700 border-none flex items-center gap-2 disabled:opacity-60">
                                    <i class="ph-bold ph-floppy-disk"></i>
                                    <span wire:loading.remove wire:target="salvarEdicaoAssistida">Salvar Alterações como Participante</span>
                                    <span wire:loading wire:target="salvarEdicaoAssistida">Salvando...</span>
                                </button>
                            </div>
                        </form>
                    @else
                        {{-- VISUALIZAÇÃO PADRÃO DOS DADOS COM BADGES DE PARTICIPANTE --}}
                        <section>
                            <div class="flex flex-wrap justify-between items-center gap-2 mb-5 border-b border-gray-100 pb-2">
                                <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2">
                                    <i class="ph-fill ph-student text-lg text-purpura-500"></i> Dados da Inscrição
                                </h3>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if($podeAlterarVinculo)
                                        <button type="button"
                                                wire:click="abrirModalTrocaVinculo"
                                                @disabled($isLockedByOther)
                                                @if($isLockedByOther) title="Em edição por {{ $lockOwnerName }}" @endif
                                                class="px-3 py-1.5 rounded-md border text-xs font-medium inline-flex items-center gap-1.5 transition {{ $isLockedByOther ? 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed' : 'bg-white hover:bg-gray-50 text-gray-800 border-gray-300' }}">
                                            <i class="ph {{ $isLockedByOther ? 'ph-lock-key' : 'ph-arrows-left-right' }}"></i>
                                            <span>Alterar Unidade / Curso / Turno</span>
                                        </button>
                                    @endif
                                    <span class="tag tag--small tag--outline tag--neutral">Origem: {{ ucfirst($inscricao->origem ?? 'Não informada') }}</span>
                                </div>
                            </div>

                            <dl class="grid grid-cols-1 md:grid-cols-3 gap-y-6 gap-x-4">
                                @if($inscricao->deseja_informar)
                                    @php
                                        $uniIntNome = $inscricao->unidade_interesse_id
                                            ? (\Illuminate\Support\Facades\Cache::remember('period_unidades_map_v1', 300, fn() => \App\Modules\Unidade\Domain\Models\Unidade::pluck('nome', 'id')->all())[$inscricao->unidade_interesse_id] ?? 'N/A')
                                            : 'Não informada';
                                        $curIntNome = $inscricao->curso_interesse_id
                                            ? (\Illuminate\Support\Facades\Cache::remember('period_cursos_map_v1', 300, fn() => \App\Models\Curso::pluck('nome', 'id')->all())[$inscricao->curso_interesse_id] ?? 'N/A')
                                            : 'Não informado';
                                        $turIntNome = $inscricao->turno_interesse_id
                                            ? (\Illuminate\Support\Facades\Cache::remember('period_turnos_map_v1', 300, fn() => \App\Modules\Turno\Domain\Models\Turno::pluck('nome', 'id')->all())[$inscricao->turno_interesse_id] ?? 'N/A')
                                            : 'Não informado';
                                    @endphp
                                    <div class="md:col-span-3">
                                        <div class="bg-ponkan-50 border border-ponkan-200 text-ponkan-900 p-4 rounded-lg flex items-start gap-3 shadow-sm">
                                            <i class="ph-fill ph-warning-circle text-2xl text-ponkan-500 mt-0.5"></i>
                                            <div>
                                                <h4 class="font-bold text-sm">Lista de Espera (Interesse Registrado)</h4>
                                                <p class="text-xs mt-1 text-ponkan-800">Este candidato não encontrou vagas no momento da inscrição e registrou interesse para ser avisado futuramente.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div>
                                        <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Unidade de Interesse</dt>
                                        <dd class="text-sm font-bold text-gray-900">{{ $uniIntNome }}</dd>
                                    </div>
                                    <div>
                                        <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Curso de Interesse</dt>
                                        <dd class="text-sm font-bold text-gray-900">{{ $curIntNome }}</dd>
                                    </div>
                                    <div>
                                        <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Turno de Interesse</dt>
                                        <dd class="text-sm font-bold text-gray-900">{{ $turIntNome }}</dd>
                                    </div>
                                @else
                                    <div>
                                        <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                            <span>Unidade Selecionada</span>
                                            @if(!empty($mapaParticipante['fixo_unidade_id']))
                                                <span class="px-1.5 py-0.5 text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 rounded" title="Alterado por {{ $mapaParticipante['fixo_unidade_id']['user_nome'] }} em {{ $mapaParticipante['fixo_unidade_id']['data'] }}">Participante</span>
                                            @endif
                                        </dt>
                                        <dd class="text-sm font-bold text-gray-900">{{ $inscricao->unidade->nome ?? 'Não informada' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                            <span>Curso Selecionado</span>
                                            @if(!empty($mapaParticipante['fixo_curso_id']))
                                                <span class="px-1.5 py-0.5 text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 rounded" title="Alterado por {{ $mapaParticipante['fixo_curso_id']['user_nome'] }} em {{ $mapaParticipante['fixo_curso_id']['data'] }}">Participante</span>
                                            @endif
                                        </dt>
                                        <dd class="text-sm font-bold text-gray-900">{{ $inscricao->curso->nome ?? 'Não informado' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                            <span>Turno Selecionado</span>
                                            @if(!empty($mapaParticipante['fixo_turno_id']))
                                                <span class="px-1.5 py-0.5 text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 rounded" title="Alterado por {{ $mapaParticipante['fixo_turno_id']['user_nome'] }} em {{ $mapaParticipante['fixo_turno_id']['data'] }}">Participante</span>
                                            @endif
                                        </dt>
                                        <dd class="text-sm font-bold text-gray-900">{{ $inscricao->turno->nome ?? 'Não informado' }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </section>

                        <section>
                            <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2 mb-5 border-b border-gray-100 pb-2">
                                <i class="ph-fill ph-map-pin text-lg text-purpura-500"></i> Endereço Completo
                            </h3>

                            <dl class="grid grid-cols-1 md:grid-cols-3 gap-y-6 gap-x-4">
                                <div class="md:col-span-3">
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1.5">
                                        <span>Logradouro</span>
                                        @if(!empty($mapaParticipante['fixo_logradouro']) || !empty($mapaParticipante['fixo_numero']))
                                            <span class="px-1.5 py-0.5 text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 rounded">Preenchido por Participante</span>
                                        @endif
                                    </dt>
                                    <dd class="text-sm font-bold text-gray-900">{{ $inscricao->logradouro ?? '-' }}, {{ $inscricao->numero ?? 'S/N' }} {{ $inscricao->complemento ? ' - ' . $inscricao->complemento : '' }}</dd>
                                </div>
                                <div>
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Bairro</dt>
                                    <dd class="text-sm font-bold text-gray-900">{{ $inscricao->bairro ?? '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Cidade / UF</dt>
                                    <dd class="text-sm font-bold text-gray-900">{{ $inscricao->cidade ?? '-' }} / {{ $inscricao->estado ?? '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">CEP & Região</dt>
                                    <dd class="text-sm font-bold text-gray-900">{{ $inscricao->cep ?? '-' }} {{ $inscricao->regiao ? '(' . ucfirst($inscricao->regiao) . ')' : '' }}</dd>
                                </div>
                            </dl>
                        </section>

                        <section x-data="{ previewLaudoOpen: false }">
                            <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2 mb-5 border-b border-gray-100 pb-2">
                                <i class="ph-fill ph-identification-card text-lg text-purpura-500"></i> Informações Adicionais
                            </h3>

                            @php
                                $laudoPcdPath = $dinamicos['laudo_pcd'] ?? null;
                                $isCandidatoPcd = in_array(strtolower((string) ($inscricao->possui_deficiencia ?? 'nao')), ['sim', '1', 'true', 's'], true);
                            @endphp

                            <dl class="grid grid-cols-1 md:grid-cols-3 gap-y-6 gap-x-4">
                                <div>
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Nome Social</dt>
                                    <dd class="text-sm font-bold text-gray-900">{{ $inscricao->nome_social ?: 'Não possui' }}</dd>
                                </div>
                                <div>
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">PcD (Deficiência)</dt>
                                    <dd class="text-sm font-bold text-gray-900">
                                        @if($isCandidatoPcd)
                                            <span class="tag tag--small tag--filled tag--pitaya mt-1">Sim - {{ ucfirst($inscricao->natureza_deficiencia ?: 'Declarada') }}</span>
                                        @else
                                            Não declarada
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1">Autoriza Uso de Imagem/Dados</dt>
                                    <dd class="text-sm font-bold text-gray-900">{{ $inscricao->autorizacao_uso_infos ? 'Sim' : 'Não' }}</dd>
                                </div>

                                @if($isCandidatoPcd || !empty($laudoPcdPath))
                                    <div class="md:col-span-3 pt-2">
                                        <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                            <div class="flex items-start gap-3">
                                                <div class="w-9 h-9 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center shrink-0 mt-0.5">
                                                    <i class="ph-fill ph-wheelchair text-lg"></i>
                                                </div>
                                                <div>
                                                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-gray-900 dark:text-white flex items-center gap-2">
                                                        <span>Laudo Médico PcD</span>
                                                        @if(!empty($mapaParticipante['din_laudo_pcd']))
                                                            <span class="px-1.5 py-0.5 text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 rounded">Enviado por Participante</span>
                                                        @endif
                                                    </h4>
                                                    @if(!empty($laudoPcdPath) && $perms['visualizar_laudo'])
                                                        <p class="text-xs text-gray-600 dark:text-gray-300 mt-0.5 font-mono">
                                                            {{ basename($laudoPcdPath) }}
                                                        </p>
                                                    @elseif(!empty($laudoPcdPath))
                                                        <p class="text-xs text-gray-500 mt-0.5">
                                                            Laudo anexado (sem permissão para visualizar).
                                                        </p>
                                                    @else
                                                        <p class="text-xs text-amber-700 dark:text-amber-400 mt-0.5">
                                                            Laudo não anexado no formulário de inscrição (será exigido na etapa de matrícula).
                                                        </p>
                                                    @endif
                                                </div>
                                            </div>

                                            @if(!empty($laudoPcdPath) && $perms['visualizar_laudo'])
                                                @php
                                                    $urlLaudoCompleta = asset('storage/' . $laudoPcdPath);
                                                    $nomeArquivoLaudo = basename($laudoPcdPath);
                                                    $isLaudoPdf       = str_ends_with(strtolower($laudoPcdPath), '.pdf');
                                                @endphp
                                                <div class="flex items-center gap-2 shrink-0">
                                                    <button type="button"
                                                            @click="previewLaudoOpen = true"
                                                            class="btn btn--secondary btn--small">
                                                        <i class="ph-bold ph-eye"></i> Visualizar Laudo
                                                    </button>
                                                    <a href="{{ $urlLaudoCompleta }}"
                                                       download="{{ $nomeArquivoLaudo }}"
                                                       target="_blank"
                                                       class="btn btn--primary btn--small bg-purpura-600 hover:bg-purpura-700 border-none">
                                                        <i class="ph-bold ph-download-simple"></i> Baixar Laudo
                                                    </a>
                                                </div>

                                                <template x-teleport="body">
                                                    <div x-show="previewLaudoOpen"
                                                         x-cloak
                                                         @keydown.escape.window="previewLaudoOpen = false"
                                                         class="fixed inset-0 z-[999] flex items-center justify-center bg-black/50 p-4 font-sans">
                                                        <div @click.away="previewLaudoOpen = false"
                                                             class="bg-white dark:bg-gray-900 w-full max-w-4xl rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">
                                                            <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between">
                                                                <span class="text-sm font-bold text-gray-900 dark:text-white truncate">
                                                                    Laudo Médico PcD — {{ $inscricao->nome }} ({{ $nomeArquivoLaudo }})
                                                                </span>
                                                                <div class="flex items-center gap-2">
                                                                    <a href="{{ $urlLaudoCompleta }}" download="{{ $nomeArquivoLaudo }}" class="btn btn--secondary btn--small !h-8">
                                                                        <i class="ph ph-download-simple"></i> Baixar
                                                                    </a>
                                                                    <button type="button" @click="previewLaudoOpen = false" class="p-1.5 text-gray-400 hover:text-gray-700 dark:hover:text-white rounded-lg">
                                                                        <i class="ph ph-x text-lg"></i>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                            <div class="flex-1 overflow-y-auto p-4 bg-gray-100 dark:bg-gray-950 flex items-center justify-center min-h-[65vh]">
                                                                @if($isLaudoPdf)
                                                                    <iframe :src="previewLaudoOpen ? '{{ $urlLaudoCompleta }}' : ''" class="w-full h-[70vh] rounded border border-gray-300 bg-white"></iframe>
                                                                @else
                                                                    <img src="{{ $urlLaudoCompleta }}" alt="Laudo Médico" class="max-w-full max-h-[70vh] object-contain rounded shadow-sm bg-white p-2">
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </template>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </dl>
                        </section>

                        <section>
                            <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2 mb-5 border-b border-gray-100 pb-2">
                                <i class="ph-fill ph-list-dashes text-lg text-purpura-500"></i> Questionário Complementar
                            </h3>

                            @if(count($dinamicos) > 0)
                                <dl class="grid grid-cols-1 md:grid-cols-2 gap-y-6 gap-x-4">
                                    @foreach($dinamicos as $chave => $valor)
                                        @continue($chave === 'laudo_pcd')
                                        @continue(str_contains(strtolower((string) $chave), 'form_config'))
                                        @continue(str_starts_with(strtolower((string) $chave), 'ui_'))
                                        @continue(str_starts_with((string) $chave, '_'))
                                        @continue(in_array(strtolower(trim((string) $chave)), ['submission started', 'last updated'], true))

                                        @php
                                            $infoPartCampo = $mapaParticipante['din_' . $chave] ?? null;
                                            $isAssociative = is_array($valor) && count(array_filter(array_keys($valor), 'is_string')) > 0;
                                            $isAssinatura = is_string($valor) && str_starts_with($valor, 'data:image/');
                                            $valorFormatado = !empty($valor)
                                                ? (is_array($valor) ? implode(', ', array_map(fn($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $valor)) : (string) $valor)
                                                : '-';
                                            $isArquivo = is_string($valorFormatado) && preg_match('/\/(uploads|documentos|links)\//', $valorFormatado);
                                        @endphp

                                        @if($isAssociative)
                                            @foreach($valor as $rede => $usuario)
                                                @continue(empty($usuario))
                                                <div class="flex items-center gap-3">
                                                    <div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 bg-gray-50 border border-gray-200">
                                                        <i class="ph-fill ph-link text-lg text-gray-500"></i>
                                                    </div>
                                                    <div class="overflow-hidden">
                                                        <dt class="block t-label-12-semibold text-gray-400 uppercase tracking-wider mb-0.5 truncate">Rede Social ({{ ucfirst((string) $rede) }})</dt>
                                                        <dd class="block text-sm font-bold text-gray-900 truncate" title="{{ $usuario }}">{{ $usuario }}</dd>
                                                    </div>
                                                </div>
                                            @endforeach

                                        @elseif($isAssinatura)
                                            <div class="md:col-span-2">
                                                <dt class="block t-label-12-semibold text-gray-400 uppercase tracking-wider mb-2">
                                                    {{ str_replace('_', ' ', (string) $chave) }}
                                                </dt>
                                                <dd class="inline-flex flex-col items-center p-3 bg-white border border-gray-200 rounded-xl shadow-sm">
                                                    <img src="{{ $valor }}" alt="Assinatura" class="max-h-28 w-auto object-contain">
                                                </dd>
                                            </div>

                                        @elseif($isArquivo)
                                            <div class="md:col-span-2">
                                                <dt class="block t-label-12-semibold text-gray-400 uppercase tracking-wider mb-2">
                                                    {{ str_replace('_', ' ', (string) $chave) }}
                                                </dt>
                                                <dd class="flex flex-wrap gap-2">
                                                    @foreach(explode(', ', $valorFormatado) as $caminhoArquivo)
                                                        @continue(empty(trim($caminhoArquivo)))
                                                        <a href="{{ asset('storage/' . trim($caminhoArquivo)) }}" target="_blank" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-xs font-bold text-purpura-600 hover:border-purpura-400 shadow-sm transition">
                                                            <i class="ph-bold ph-paperclip text-sm"></i>
                                                            <span class="truncate max-w-[220px]">{{ basename(trim($caminhoArquivo)) }}</span>
                                                            <i class="ph-bold ph-arrow-square-out"></i>
                                                        </a>
                                                    @endforeach
                                                </dd>
                                            </div>

                                        @else
                                            <div>
                                                <dt class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1.5 flex-wrap">
                                                    <span>{{ str_replace('_', ' ', (string) $chave) }}</span>
                                                    @if($infoPartCampo)
                                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                                              title="Preenchido por Participante: {{ $infoPartCampo['user_nome'] }} em {{ $infoPartCampo['data'] }}">
                                                            <i class="ph-fill ph-user-switch"></i> Participante ({{ $infoPartCampo['user_nome'] }})
                                                        </span>
                                                    @endif
                                                </dt>
                                                <dd class="block text-sm font-bold text-gray-900 break-words">
                                                    {{ $valorFormatado }}
                                                </dd>
                                            </div>
                                        @endif
                                    @endforeach
                                </dl>
                            @else
                                <p class="text-gray-500 text-sm font-medium">Nenhum dado complementar registrado para este candidato.</p>
                            @endif
                        </section>
                    @endif
                </div>
            </div>

            <div class="lg:col-span-1 space-y-6">
                <div class="card !p-0 relative overflow-hidden">
                    <div class="p-6 w-full">
                        <div class="flex justify-between items-start border-b border-gray-100 pb-4 mb-4">
                            <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2">
                                <i class="ph-fill ph-calculator text-lg text-ponkan-500"></i> Pontuação
                            </h3>
                            <div class="text-center">
                                <span class="bg-gray-900 text-ponkan-400 font-extrabold text-xl px-3 py-1 rounded-lg shadow-sm border border-gray-800">
                                    {{ $inscricao->pontuacao_total ?? 0 }} <span class="text-[10px] text-gray-400">pts</span>
                                </span>
                            </div>
                        </div>

                        @if($inscricao->pontuacao_detalhes)
                            @php
                                $detalhes = is_string($inscricao->pontuacao_detalhes) ? json_decode($inscricao->pontuacao_detalhes, true) : $inscricao->pontuacao_detalhes;
                            @endphp

                            @if(isset($detalhes['auditoria_detalhada']) && count($detalhes['auditoria_detalhada']) > 0)
                                <div class="space-y-3 mb-4">
                                    <p class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-2">Regras Atendidas / Cálculos:</p>
                                    @foreach($detalhes['auditoria_detalhada'] as $idxAud => $info)
                                        @php
                                            $isPadrao = ($info['tipo_regra'] ?? 'padrao') === 'padrao';
                                        @endphp
                                        <div wire:key="rd-aud-{{ $idxAud }}" class="bg-white border border-gray-100 p-3 rounded-lg flex justify-between items-center group hover:border-ponkan-400 transition-colors shadow-sm">
                                            <div class="flex-1 pr-3">
                                                <span class="text-[10px] font-bold text-gray-900 uppercase block mb-1">
                                                    {{ str_replace('_', ' ', $info['campo_avaliado'] ?? 'Regra Padrão') }}
                                                </span>

                                                @if($isPadrao)
                                                    <p class="text-xs text-gray-600 mb-1">
                                                        Resposta: <b class="text-gray-900">{{ $info['resposta_dada'] ?? '-' }}</b>
                                                    </p>
                                                    <p class="text-[9px] text-gray-400 font-bold mt-1 leading-tight">
                                                        <i class="ph-fill ph-info"></i> Condição atendida: {{ str_replace('Exigência: ', '', $info['condicao'] ?? '') }}
                                                    </p>
                                                @else
                                                    <p class="text-[10px] text-petunia-600 font-bold mt-1 leading-tight">
                                                        <i class="ph-fill ph-info"></i> {{ str_replace('Exigência: ', '', $info['condicao'] ?? 'Bônus/Multiplicador aplicado') }}
                                                    </p>
                                                @endif
                                            </div>
                                            <span class="text-pistache-700 font-extrabold bg-pistache-50 px-2 py-1 rounded-md text-[11px] border border-pistache-200 shrink-0">
                                                +{{ $info['pontos_ganhos'] ?? 0 }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                                @if($perms['visualizar'])
                                    <div class="mt-3 text-right">
                                        <button type="button" wire:click="abrirRegras" class="btn btn--secondary btn--small w-full">
                                            <i class="ph-bold ph-list-numbers text-sm"></i> Ver mapa completo
                                        </button>
                                    </div>
                                @endif
                            @endif
                        @else
                            <div class="py-10 text-center">
                                <i class="ph-fill ph-calculator text-3xl text-gray-200 mb-2"></i>
                                <p class="text-gray-400 text-xs font-bold leading-snug">Nenhuma pontuação vinculada.<br>Cálculos não foram realizados.</p>
                            </div>
                        @endif

                        @if($inscricao->posicao_ranking_geral || $inscricao->posicao_ranking)
                            <div class="mt-6 border-t border-gray-100 pt-5">
                                <h4 class="t-label-12-semibold text-gray-400 uppercase tracking-wider mb-3">Classificação (Ranking)</h4>
                                <div class="grid grid-cols-2 gap-3">
                                    @if($inscricao->posicao_ranking_geral)
                                        <div class="bg-gray-50 border border-gray-200 p-2 rounded-lg text-center shadow-sm">
                                            <span class="block text-xl font-black text-gray-700">{{ $inscricao->posicao_ranking_geral }}º</span>
                                            <span class="block text-[9px] text-gray-500 uppercase font-bold mt-1">Geral</span>
                                        </div>
                                    @endif
                                    @if($inscricao->posicao_ranking_unidade)
                                        <div class="bg-gray-50 border border-gray-200 p-2 rounded-lg text-center shadow-sm">
                                            <span class="block text-xl font-black text-gray-700">{{ $inscricao->posicao_ranking_unidade }}º</span>
                                            <span class="block text-[9px] text-gray-500 uppercase font-bold mt-1">Unidade</span>
                                        </div>
                                    @endif
                                    @if($inscricao->posicao_ranking_curso)
                                        <div class="bg-gray-50 border border-gray-200 p-2 rounded-lg text-center shadow-sm">
                                            <span class="block text-xl font-black text-gray-700">{{ $inscricao->posicao_ranking_curso }}º</span>
                                            <span class="block text-[9px] text-gray-500 uppercase font-bold mt-1">Curso</span>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-5 text-center">
                    <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1 w-full">Ciclo Operacional</span>
                    <span class="block text-sm font-bold text-gray-900 dark:text-white w-full">{{ $inscricao->ciclo->nome ?? 'Formulário Legado' }}</span>
                </div>
            </div>
        </div>

    {{-- ===================================================================== --}}
    {{-- ABA 2: DOCUMENTAÇÃO (ENVIO ASSISTIDO COM CHAVE DE VALIDAÇÃO POR IA)   --}}
    {{-- ===================================================================== --}}
    @elseif($abaAtiva === 'documentacao')
        @php
            $uploadHabilitado = $this->uploadDocumentacaoHabilitado;
            $nomeStatusDocExigido = $this->nomeStatusDocumentacaoExigido;
        @endphp
        <div class="mt-6 space-y-6 animate-fade-in-down" wire:key="rd-aba-documentacao">
            <div class="card !p-6 md:!p-8 space-y-6">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-gray-100 pb-5">
                    <div>
                        <h3 class="text-base font-extrabold text-gray-900 flex items-center gap-2">
                            <i class="ph-fill ph-folder-open text-purpura-600 text-xl"></i> Envio de Documentação Assistido (Modo Participante)
                        </h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Envie os documentos de matrícula em nome do candidato. Todos os arquivos enviados por aqui serão identificados com o badge <b>Enviado por Participante</b>.
                        </p>
                    </div>

                    {{-- INTERRUPTOR EM ALPINE (0ms): ATIVAR / DESATIVAR VALIDAÇÃO POR IA --}}
                    @if($uploadHabilitado && !$inscricao->legado && $perms['enviar_docs'])
                        <label x-data="{ validarIa: $wire.entangle('validarComIa') }"
                               class="flex items-center gap-3 px-4 py-3 rounded-lg border cursor-pointer transition shrink-0"
                               :class="validarIa ? 'bg-purpura-50 border-purpura-300 text-purpura-900' : 'bg-amber-50 border-amber-300 text-amber-900'">
                            <input type="checkbox" x-model="validarIa" class="w-4 h-4 rounded text-purpura-600 focus:ring-purpura-500 border-gray-300">
                            <div class="text-xs">
                                <span class="font-bold block flex items-center gap-1.5">
                                    <i class="ph-fill" :class="validarIa ? 'ph-sparkle text-purpura-600' : 'ph-shield-check text-amber-600'"></i>
                                    <span x-text="validarIa ? 'Validação por IA: ATIVADA' : 'Validação por IA: DESATIVADA (Aprovação Direta)'"></span>
                                </span>
                                <span class="text-[11px] text-gray-600 block"
                                      x-text="validarIa ? 'O documento será analisado pela IA antes de aprovar.' : 'O documento enviado pelo participante será aprovado automaticamente.'"></span>
                            </div>
                        </label>
                    @endif
                </div>

                @if(!$uploadHabilitado)
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex items-start gap-3">
                        <i class="ph-fill ph-lock-key text-xl text-amber-600 shrink-0 mt-0.5"></i>
                        <div class="text-xs leading-relaxed">
                            <span class="font-extrabold block text-sm">Upload de Documentação Aguardando Status</span>
                            Para este ciclo, o envio dos documentos exigidos só é habilitado quando a inscrição estiver no status
                            <strong class="underline">{{ $nomeStatusDocExigido }}</strong>.
                            Altere o status da inscrição no topo da ficha para liberar o envio.
                        </div>
                    </div>
                @endif

                @if($qtdDocsExigidos > 0)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach($docsExigidos as $doc)
                            @php
                                $infoDoc = $arquivosEnviados[$doc->id] ?? ['status' => 'pendente'];
                                $statusDoc = $infoDoc['status'] ?? 'pendente';
                                $aprovadoDoc = in_array($statusDoc, ['valido_ia', 'aprovado_manual'], true);
                            @endphp
                            <div wire:key="rd-doc-{{ $doc->id }}" class="p-5 rounded-lg border bg-white flex flex-col justify-between gap-4 {{ $aprovadoDoc ? 'border-emerald-300' : 'border-gray-200' }}">
                                <div>
                                    <div class="flex items-start justify-between gap-2">
                                        <h4 class="text-sm font-bold text-gray-900 flex items-center gap-2 flex-wrap">
                                            <span>{{ $doc->nome }}</span>
                                            @if($doc->is_obrigatorio)
                                                <span class="px-2 py-0.5 text-[9px] font-bold uppercase bg-red-50 text-red-600 border border-red-200 rounded">Obrigatório</span>
                                            @endif
                                        </h4>

                                        @if($aprovadoDoc)
                                            <span class="px-2.5 py-1 text-[10px] font-extrabold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg flex items-center gap-1">
                                                <i class="ph-bold ph-check"></i> Aprovado
                                            </span>
                                        @elseif($statusDoc === 'invalido_ia' || $statusDoc === 'reprovado_manual')
                                            <span class="px-2.5 py-1 text-[10px] font-extrabold uppercase bg-red-50 text-red-700 border border-red-200 rounded-lg flex items-center gap-1">
                                                <i class="ph-bold ph-x"></i> Rejeitado
                                            </span>
                                        @elseif($statusDoc === 'analise_manual')
                                            <span class="px-2.5 py-1 text-[10px] font-extrabold uppercase bg-amber-50 text-amber-700 border border-amber-200 rounded-lg flex items-center gap-1">
                                                <i class="ph-bold ph-clock"></i> Análise Manual
                                            </span>
                                        @else
                                            <span class="px-2.5 py-1 text-[10px] font-bold uppercase bg-gray-100 text-gray-600 rounded-lg">
                                                Pendente
                                            </span>
                                        @endif
                                    </div>

                                    <p class="text-xs text-gray-500 mt-1">{{ $doc->descricao }}</p>

                                    @if(!empty($infoDoc['enviado_por_participante']))
                                        <div class="mt-3 p-2.5 rounded-md bg-indigo-50 border border-indigo-200 flex items-center justify-between gap-2 text-[11px] text-indigo-800">
                                            <span class="font-bold flex items-center gap-1.5">
                                                <i class="ph-fill ph-user-switch text-indigo-600 text-sm"></i>
                                                Enviado por Participante: {{ $infoDoc['participante_nome'] ?? 'Equipe' }}
                                            </span>
                                            <span class="text-[10px] font-mono text-indigo-600">
                                                {{ !empty($infoDoc['validacao_ia_ativa']) ? 'IA Ativa' : 'IA Desativada' }}
                                                {{ !empty($infoDoc['data_envio_participante']) ? '• ' . $infoDoc['data_envio_participante'] : '' }}
                                            </span>
                                        </div>
                                    @endif

                                    @if(!empty($infoDoc['motivo_rejeicao']))
                                        <div class="mt-2 p-2.5 rounded-lg bg-red-50 border border-red-200 text-xs text-red-700">
                                            <b>Motivo IA:</b> {{ $infoDoc['motivo_rejeicao'] }}
                                        </div>
                                    @endif
                                </div>

                                <div class="pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        @if(!empty($infoDoc['arquivo_caminho']))
                                            <a href="{{ asset('storage/' . $infoDoc['arquivo_caminho']) }}" target="_blank" class="px-3 py-1.5 text-xs font-bold text-purpura-700 bg-purpura-50 hover:bg-purpura-100 border border-purpura-200 rounded-lg transition inline-flex items-center gap-1">
                                                <i class="ph-bold ph-eye"></i> Ver Arquivo
                                            </a>
                                        @endif

                                        @if(!empty($infoDoc['id']) && !$aprovadoDoc && $perms['validar_docs'])
                                            <button type="button"
                                                    wire:click="aprovarDocumentoManualmente({{ $doc->id }})"
                                                    wire:loading.attr="disabled"
                                                    @disabled($isLockedByOther)
                                                    class="px-3 py-1.5 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition inline-flex items-center gap-1 disabled:opacity-50 disabled:cursor-not-allowed">
                                                <i class="ph-bold ph-check"></i> Aprovar
                                            </button>
                                        @endif
                                    </div>

                                    @if($isLockedByOther)
                                        <button type="button" disabled class="px-3 py-1.5 rounded-lg bg-gray-100 text-gray-500 text-xs font-semibold inline-flex items-center gap-1.5 cursor-not-allowed" title="Em edição por {{ $lockOwnerName }}">
                                            <i class="ph-fill ph-lock-key"></i> Upload bloqueado (Em edição)
                                        </button>
                                    @elseif(!$inscricao->legado && $perms['enviar_docs'] && $uploadHabilitado)
                                        <label class="px-3.5 py-2 bg-gray-900 hover:bg-black text-white text-xs font-bold rounded-lg cursor-pointer transition inline-flex items-center gap-1.5">
                                            <i class="ph-bold ph-upload-simple"></i>
                                            <span wire:loading.remove wire:target="uploads.{{ $doc->id }}">
                                                {{ !empty($infoDoc['id']) ? 'Substituir Arquivo' : 'Enviar pelo Candidato' }}
                                            </span>
                                            <span wire:loading wire:target="uploads.{{ $doc->id }}">Enviando...</span>
                                            <input type="file" wire:model="uploads.{{ $doc->id }}" accept=".jpg,.jpeg,.png,.webp,.pdf" class="hidden">
                                        </label>
                                    @elseif(!$uploadHabilitado)
                                        <span class="px-3 py-1.5 rounded-lg bg-gray-100 text-gray-400 text-[11px] font-bold flex items-center gap-1 cursor-not-allowed" title="Mova a inscrição para o status '{{ $nomeStatusDocExigido }}' para liberar o envio">
                                            <i class="ph-fill ph-lock-key"></i> Bloqueado pelo Status
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="py-12 text-center text-gray-400">
                        <i class="ph-duotone ph-folder-open text-4xl mb-2 block mx-auto"></i>
                        <p class="text-sm font-bold text-gray-600">Nenhum documento exigido cadastrado para o ciclo desta inscrição.</p>
                    </div>
                @endif
            </div>
        </div>

    {{-- ===================================================================== --}}
    {{-- ABA 3: FORMULÁRIOS E PREENCHIMENTO ASSISTIDO (EMBED EM TABELA)        --}}
    {{-- ===================================================================== --}}
    @elseif($abaAtiva === 'formularios')
        @php $formulariosLista = $this->formulariosPaginados; @endphp
        <div class="mt-6 space-y-6 animate-fade-in-down w-full block" wire:key="rd-aba-formularios">
            <div class="card !p-0 space-y-0 w-full block overflow-hidden">
                <div class="p-6 md:p-8 border-b border-gray-100 flex flex-col lg:flex-row lg:items-end justify-between gap-6 w-full">
                    <div class="flex-1 min-w-0">
                        <h3 class="text-base font-extrabold text-gray-900 flex items-center gap-2">
                            <i class="ph-fill ph-browsers text-purpura-600 text-xl"></i> Preencher Formulário em Nome do Candidato (Embed)
                        </h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Escolha o formulário de inscrição do candidato ou qualquer formulário ativo do sistema para preenchê-lo diretamente nesta tela.
                        </p>
                    </div>
                </div>

                <div class="w-full">
                    <x-table
                        :headers="$this->headers"
                        :registros="$formulariosLista"
                        :ordenacaoCampo="$ordenacaoCampo"
                        :ordenacaoDirecao="$ordenacaoDirecao"
                        :permiteGrid="false">

                        <x-slot name="search">
                            <div class="relative w-full sm:w-72 shrink-0 my-2 mx-4">
                                <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-lg"></i>
                                <input type="text" wire:model.live.debounce.300ms="searchFormulario" placeholder="Buscar formulário..." class="w-full pl-9 h-9 bg-white border-gray-200 text-sm rounded-lg focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500 shadow-sm transition-colors dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                            </div>
                        </x-slot>

                        @forelse($formulariosLista as $form)
                            <tr wire:key="rd-form-{{ $form['ref'] }}-{{ $form['id'] ?? 'insc' }}" class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-3">
                                    <span class="font-bold text-gray-900 block truncate max-w-sm">{{ $form['titulo'] }}</span>
                                    <span class="block text-[10px] font-bold text-gray-500 mt-0.5 tracking-wider">{{ $form['tipo'] }}</span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @if($form['total_preenchimentos'] > 0)
                                        <span class="px-2 py-0.5 rounded-full bg-purpura-100 text-purpura-700 font-bold text-[10px]">
                                            {{ $form['total_preenchimentos'] }}x
                                        </span>
                                    @else
                                        <span class="text-gray-400 text-xs font-medium">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($form['ultimo_preenchimento'])
                                        <div class="text-xs font-bold text-gray-800 flex items-center gap-1.5 truncate max-w-[200px]">
                                            <i class="ph-fill ph-user-switch text-indigo-500"></i> {{ $form['ultimo_preenchimento']['participante_nome'] ?? 'Participante' }}
                                        </div>
                                        <div class="text-[10px] text-gray-500 font-mono mt-0.5">{{ $form['ultimo_preenchimento']['data'] ?? '-' }}</div>
                                    @else
                                        <span class="text-gray-400 text-xs italic">Nunca preenchido</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2 justify-end">
                                        @if($form['total_preenchimentos'] > 0)
                                            <button type="button" wire:click="verHistoricoFormulario('{{ $form['ref'] }}', '{{ $form['id'] }}')" class="px-3 py-1.5 text-[11px] font-bold text-gray-600 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition inline-flex items-center gap-1 shadow-sm" title="Ver histórico completo de edições">
                                                <i class="ph-bold ph-clock-counter-clockwise"></i> Histórico
                                            </button>
                                        @endif
                                        @if($podeEditarAssistido)
                                            <button type="button"
                                                    wire:click="abrirFormularioEmbedTable('{{ $form['ref'] }}', '{{ $form['id'] }}')"
                                                    @disabled($isLockedByOther)
                                                    @if($isLockedByOther) title="Em edição por {{ $lockOwnerName }}" @endif
                                                    class="px-3.5 py-1.5 text-[11px] font-bold rounded-lg transition inline-flex items-center gap-1.5 {{ $isLockedByOther ? 'bg-gray-200 text-gray-500 cursor-not-allowed' : 'text-white bg-purpura-600 hover:bg-purpura-700' }}">
                                                <i class="ph-bold {{ $isLockedByOther ? 'ph-lock-key' : 'ph-play' }}"></i>
                                                {{ $isLockedByOther ? 'Em edição' : 'Iniciar Preenchimento' }}
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center text-gray-500">
                                    <i class="ph-duotone ph-browsers text-4xl mb-2 block mx-auto text-gray-300"></i>
                                    <p class="text-sm font-bold text-gray-700">Nenhum formulário localizado.</p>
                                </td>
                            </tr>
                        @endforelse
                    </x-table>
                </div>
            </div>
        </div>

    {{-- ===================================================================== --}}
    {{-- ABA 4: MOVIMENTAÇÃO (COM BADGE DE PARTICIPANTE)                       --}}
    {{-- ===================================================================== --}}
    @elseif($abaAtiva === 'movimentacao')
        @php $logsMov = $this->logsMovimentacao; @endphp
        <div class="mt-6 card !p-6 md:!p-8 animate-fade-in-down w-full block" wire:key="rd-aba-movimentacao">
            <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2 mb-8">
                <i class="ph-fill ph-clock-counter-clockwise text-lg text-purpura-500"></i> Histórico de Movimentação do CRM
            </h3>

            @if(count($logsMov) > 0)
                <div class="relative border-l-2 border-gray-200 dark:border-gray-700 ml-3 mt-4 space-y-8 pb-4">
                    @foreach($logsMov as $idxMov => $mov)
                        <div wire:key="rd-mov-{{ $idxMov }}" class="relative pl-6">
                            <div class="absolute w-4 h-4 rounded-full {{ $mov['tipo'] === 'criacao' ? 'bg-emerald-500' : ($mov['tipo'] === 'participante' ? 'bg-indigo-600' : 'bg-purpura-500') }} border-4 border-white dark:border-gray-900 left-[-9px] top-1 shadow-sm"></div>

                            <div class="bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm border {{ !empty($mov['is_participante']) ? 'border-indigo-200' : 'border-gray-100 dark:border-gray-700' }} flex flex-col gap-1.5 w-full">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <i class="ph-fill {{ $mov['tipo'] === 'criacao' ? 'ph-rocket text-emerald-500' : 'ph-user text-purpura-500' }}"></i>
                                    <span class="font-bold text-gray-900 dark:text-white text-sm">{{ $mov['usuario'] }}</span>
                                    @if(!empty($mov['is_participante']))
                                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 flex items-center gap-1">
                                            <i class="ph-fill ph-user-switch"></i> Preenchido por Participante
                                        </span>
                                    @endif
                                </div>
                                <p class="text-sm text-gray-700 dark:text-gray-300 w-full">
                                    {!! $mov['mensagem'] !!}
                                </p>
                                <span class="text-xs font-bold text-gray-400 mt-1">{{ $mov['data']->format('d/m/Y \à\s H:i') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="py-12 text-center text-gray-500">
                    <i class="ph-fill ph-clock-counter-clockwise text-5xl mb-3 text-gray-300"></i>
                    <p class="font-medium text-sm">Nenhuma movimentação registrada até o momento.</p>
                </div>
            @endif
        </div>

    {{-- ===================================================================== --}}
    {{-- ABA 5: COMUNICAÇÃO                                                    --}}
    {{-- ===================================================================== --}}
    @elseif($abaAtiva === 'comunicacao' && $perms['visualizar_comunicados'])
        @php
            $contatosReg = $this->contatosRegistrados;
            $msgsWpp     = $this->mensagensWhatsappSuri;
            $logsCom     = $this->logsComunicacao;
        @endphp
        <div class="mt-6 space-y-6 animate-fade-in-down w-full block" wire:key="rd-aba-comunicacao">
            <div class="card !p-0 overflow-hidden w-full block">
                <div class="p-6 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2">
                        <i class="ph-fill ph-chat-circle-text text-lg text-emerald-500"></i> Contatos Registrados (WhatsApp / Telefone / E-mail)
                    </h3>
                    <span class="text-xs font-bold text-gray-400">{{ $contatosReg->count() }} registro(s)</span>
                </div>

                @if($contatosReg->count() > 0)
                    <div class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach($contatosReg as $contato)
                            <div wire:key="rd-contato-{{ $contato->id }}" class="p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-gray-50 transition">
                                <div class="flex items-start gap-3.5">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 border
                                        {{ $contato->canal === 'whatsapp' ? 'bg-emerald-50 text-emerald-600 border-emerald-200' : ($contato->canal === 'email' ? 'bg-blue-50 text-blue-600 border-blue-200' : 'bg-amber-50 text-amber-600 border-amber-200') }}">
                                        <i class="ph-fill {{ $contato->canal === 'whatsapp' ? 'ph-whatsapp-logo' : ($contato->canal === 'email' ? 'ph-envelope-simple' : 'ph-phone-call') }} text-xl"></i>
                                    </div>
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-bold text-gray-900 uppercase">{{ $contato->canal }}</span>
                                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full {{ $contato->houve_resposta ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">
                                                {{ $contato->houve_resposta ? 'Houve Resposta' : 'Aguardando / Sem Resposta' }}
                                            </span>
                                            <span class="text-xs text-gray-400">• Registrado por {{ $contato->user_nome ?? 'Sistema' }}</span>
                                        </div>
                                        <p class="text-sm text-gray-700 mt-1 whitespace-pre-line">{{ $contato->conteudo ?: 'Contato registrado sem descrição detalhada.' }}</p>
                                    </div>
                                </div>
                                <div class="text-xs font-bold text-gray-500 shrink-0">
                                    {{ $contato->data_contato ? $contato->data_contato->format('d/m/Y \à\s H:i') : $contato->created_at->format('d/m/Y \à\s H:i') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="py-10 text-center text-gray-400 text-sm">
                        Nenhum contato manual registrado para este candidato.
                    </div>
                @endif
            </div>

            {{-- HISTÓRICO DE MENSAGENS DO WHATSAPP (SURI WEBHOOK) --}}
            @if($msgsWpp->count() > 0)
                <div class="card !p-0 overflow-hidden w-full block">
                    <div class="p-5 border-b border-gray-200 flex items-center justify-between w-full bg-gray-50">
                        <h3 class="t-label-12-semibold tracking-wider text-gray-700 uppercase flex items-center gap-2">
                            <i class="ph-fill ph-whatsapp-logo text-lg text-emerald-600"></i> Mensagens WhatsApp Sincronizadas (Webhook Suri)
                        </h3>
                        <span class="text-xs font-semibold text-gray-500">{{ $msgsWpp->count() }} mensagem(ns)</span>
                    </div>

                    <div class="divide-y divide-gray-100 max-h-96 overflow-y-auto custom-scrollbar">
                        @foreach($msgsWpp as $msgSuri)
                            <div wire:key="rd-suri-{{ $msgSuri->id }}" class="p-4 flex items-start justify-between gap-4 hover:bg-gray-50">
                                <div class="flex items-start gap-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase {{ $msgSuri->direcao === 'in' ? 'bg-blue-100 text-blue-800' : 'bg-emerald-100 text-emerald-800' }}">
                                        {{ $msgSuri->direcao === 'in' ? 'Recebida do Candidato' : 'Enviada p/ Candidato' }}
                                    </span>
                                    <div>
                                        <p class="text-xs font-semibold text-gray-900 whitespace-pre-line">{{ $msgSuri->texto ?: '(Template / Anexo)' }}</p>
                                        @if($msgSuri->error_reason)
                                            <p class="text-[11px] text-red-600 font-bold mt-1">Erro ({{ $msgSuri->error_code }}): {{ $msgSuri->error_reason }}</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    @if($msgSuri->status === 'read')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200 flex items-center gap-1" title="Lida em {{ $msgSuri->read_at?->format('d/m/Y H:i:s') }}">
                                            <i class="ph-bold ph-checks text-blue-600"></i> Lida
                                        </span>
                                    @elseif($msgSuri->status === 'delivered')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center gap-1" title="Entregue em {{ $msgSuri->delivered_at?->format('d/m/Y H:i:s') }}">
                                            <i class="ph-bold ph-checks"></i> Entregue
                                        </span>
                                    @elseif($msgSuri->status === 'error')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-red-50 text-red-700 border border-red-200">
                                            Falha no Envio
                                        </span>
                                    @elseif($msgSuri->direcao === 'in')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                                            Recebida
                                        </span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-gray-100 text-gray-700 border border-gray-200">
                                            Enviada
                                        </span>
                                    @endif
                                    <span class="text-[11px] font-mono text-gray-400">{{ $msgSuri->created_at?->format('d/m/Y H:i') }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- TABELA UNIFICADA DE E-MAILS E WHATSAPP DISPARADOS --}}
            <div class="card !p-0 overflow-hidden w-full block">
                <div class="p-6 border-b border-gray-100 flex items-center justify-between w-full">
                    <h3 class="t-label-12-semibold tracking-wider text-gray-500 uppercase flex items-center gap-2">
                        <i class="ph-fill ph-paper-plane-tilt text-lg text-purpura-500"></i> Histórico de Comunicações Disparadas (E-mail & WhatsApp)
                    </h3>
                    <span class="text-xs font-bold text-gray-400">{{ $logsCom->count() }} disparo(s)</span>
                </div>

                @if($logsCom->count() > 0)
                    <div class="overflow-x-auto w-full">
                        <table class="w-full min-w-full text-left whitespace-nowrap">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase">Canal</th>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase">Assunto / Template</th>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase">Gatilho</th>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase">Recebimento / Leitura</th>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase">Data de Envio</th>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase text-center">Status</th>
                                    <th class="px-6 py-3 font-semibold text-xs text-gray-500 uppercase text-center">Ação</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($logsCom as $log)
                                    @php
                                        $isWppLog = ($log->canal ?? '') === 'whatsapp' || str_contains(strtolower((string) $log->template_nome), 'whatsapp');
                                    @endphp
                                    <tr wire:key="rd-comlog-{{ $log->id }}" class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-4">
                                            @if($isWppLog)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-[10px] font-extrabold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-full uppercase">
                                                    <i class="ph-fill ph-whatsapp-logo"></i> WhatsApp
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-[10px] font-extrabold text-blue-700 bg-blue-50 border border-blue-200 rounded-full uppercase">
                                                    <i class="ph-fill ph-envelope-simple"></i> E-mail
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-bold text-sm text-gray-900">{{ \Illuminate\Support\Str::limit($log->assunto, 45) }}</div>
                                            <div class="text-xs text-gray-500 mt-0.5">Template: {{ $log->template_nome ?? 'N/A' }}</div>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-600">
                                            {{ $log->gatilho ? str_replace('inscricao.status.', 'Status: ', $log->gatilho) : '-' }}
                                        </td>
                                        <td class="px-6 py-4">
                                            @if($isWppLog)
                                                @if($log->status === 'lido' || ($log->aberturas_count ?? 0) > 0)
                                                    <span class="px-2.5 py-0.5 text-[10px] font-extrabold rounded-full bg-blue-50 text-blue-700 border border-blue-200 inline-flex items-center gap-1">
                                                        <i class="ph-bold ph-checks"></i> Lida pelo Contato
                                                    </span>
                                                @elseif($log->status === 'entregue' || !empty($log->entregue_em))
                                                    <span class="px-2.5 py-0.5 text-[10px] font-extrabold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 inline-flex items-center gap-1">
                                                        <i class="ph-bold ph-checks"></i> Entregue no Aparelho
                                                    </span>
                                                @elseif($log->status === 'erro')
                                                    <span class="px-2.5 py-0.5 text-[10px] font-extrabold rounded-full bg-red-50 text-red-700 border border-red-200">
                                                        Falha na Entrega
                                                    </span>
                                                @else
                                                    <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-gray-100 text-gray-600 border border-gray-200">
                                                        Enviada (Aguardando Confirmação)
                                                    </span>
                                                @endif
                                            @else
                                                @if(($log->aberturas_count ?? 0) > 0)
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                        Aberto ({{ $log->aberturas_count }}x)
                                                    </span>
                                                @else
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-gray-100 text-gray-500 border border-gray-200">
                                                        Não aberto
                                                    </span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-600">
                                            {{ $log->data_envio ? \Carbon\Carbon::parse($log->data_envio)->format('d/m/Y H:i') : $log->created_at->format('d/m/Y H:i') }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <span class="px-2.5 py-1 text-[10px] font-bold rounded-full uppercase border {{ $log->status === 'erro' ? 'text-red-700 bg-red-50 border-red-200' : 'text-green-700 bg-green-100 border-green-200' }}">
                                                {{ $log->status }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <button type="button" wire:click="verConteudoEmail({{ $log->id }})" class="p-2 bg-gray-100 hover:bg-purpura-100 hover:text-purpura-600 text-gray-600 rounded-lg transition-colors shadow-sm" title="Visualizar conteúdo">
                                                <i class="ph-bold ph-eye text-lg"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="py-16 text-center text-gray-500 w-full">
                        <p class="font-medium text-sm">Nenhuma comunicação disparada para este candidato.</p>
                    </div>
                @endif
            </div>
        </div>
    @endif

    </div>

    {{-- MODAL DE SPAM --}}
    @if($modalAntiSpamAberto)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[120] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.cancelarAntiSpam()"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-700 w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-800 flex justify-between items-center">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white flex items-center gap-2">
                            <i class="ph-fill ph-warning-circle text-lg text-pitaya-600"></i> Alerta Anti-Spam
                        </h3>
                    </div>
                    <div class="p-5">
                        <p class="text-xs text-gray-700 dark:text-gray-300 leading-relaxed">
                            Este candidato <strong>já recebeu</strong> o e-mail automático configurado para esta etapa anteriormente. Deseja reenviar mesmo assim?
                        </p>
                    </div>
                    <div class="px-5 py-3.5 border-t border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-800 flex justify-end gap-2">
                        <button type="button" wire:click="cancelarAntiSpam" class="btn btn--secondary btn--small">Cancelar</button>
                        <button type="button"
                                wire:click="executarMudancaStatusFinal"
                                wire:loading.attr="disabled"
                                wire:target="executarMudancaStatusFinal"
                                class="btn btn--primary btn--small !bg-pitaya-600 !text-white border-none disabled:opacity-60">
                            Sim, reenviar e-mail
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- MODAL DE VISUALIZAÇÃO DE E-MAIL --}}
    @if($modalEmailAberto && $emailVisualizacao)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[130] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.fecharModalEmail()"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-700 w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-800 flex justify-between items-center bg-white dark:bg-gray-900">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white truncate pr-4">
                            {{ $emailVisualizacao->assunto }}
                        </h3>
                        <button type="button" wire:click="fecharModalEmail" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 p-1 transition">
                            <i class="ph ph-x text-lg"></i>
                        </button>
                    </div>
                    <div class="p-5 overflow-y-auto bg-gray-50 dark:bg-gray-950 flex-1">
                        <div class="bg-white border border-gray-200 rounded-md p-6 min-h-[300px]">
                            {!! $emailVisualizacao->corpo !!}
                        </div>
                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- MODAL EM TELA CHEIA PARA PREENCHIMENTO DE FORMULÁRIO (EMBED) --}}
    @if($urlEmbedAtiva)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[200] flex flex-col bg-white dark:bg-gray-900 font-sans"
                 role="dialog"
                 aria-modal="true">
                <div class="px-5 py-3.5 bg-gray-900 text-white border-b border-gray-800 flex justify-between items-center shrink-0 z-10">
                    <div class="flex-1 min-w-0">
                        <h3 class="text-sm font-semibold flex items-center gap-2 truncate">
                            <i class="ph ph-user-switch text-base"></i>
                            Atendimento Assistido: {{ $tituloEmbedAtivo }}
                        </h3>
                        <p class="text-[11px] text-gray-400 mt-0.5">
                            Candidato: <strong class="text-white">{{ $inscricao->nome }}</strong> · Participante: {{ $u?->name ?? 'Equipe' }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 pl-4">
                        <a href="{{ $urlEmbedAtiva }}" target="_blank" class="hidden sm:inline-flex text-xs text-gray-200 hover:text-white transition items-center gap-1.5 font-medium bg-gray-800 hover:bg-gray-700 px-3 py-1.5 rounded-md border border-gray-700">
                            Abrir em nova guia <i class="ph ph-arrow-square-out text-sm"></i>
                        </a>
                        <button type="button" wire:click="fecharFormularioEmbed" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-md transition">
                            <i class="ph ph-x text-sm"></i> Fechar e sincronizar
                        </button>
                    </div>
                </div>

                <div class="flex-1 w-full bg-gray-50 dark:bg-gray-950 relative">
                    <iframe src="{{ $urlEmbedAtiva }}" class="absolute inset-0 w-full h-full border-0"></iframe>
                </div>
            </div>
        </template>
    @endif

    {{-- MODAL DE HISTÓRICO DE PREENCHIMENTOS DO FORMULÁRIO --}}
    @if($modalHistoricoFormularioAberto)
        <template x-teleport="body">
            <div class="fixed inset-0 z-[150] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.set('modalHistoricoFormularioAberto', false)"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg max-w-xl w-full overflow-hidden flex flex-col my-8 border border-gray-200 dark:border-gray-700">
                    <div class="p-5 border-b border-gray-100 flex justify-between items-center bg-gray-50">
                        <h3 class="text-base font-extrabold text-gray-900 flex items-center gap-2">
                            <i class="ph-fill ph-clock-counter-clockwise text-purpura-600 text-xl"></i>
                            Histórico de Acessos ao Formulário
                        </h3>
                        <button type="button" wire:click="$set('modalHistoricoFormularioAberto', false)" class="text-gray-400 hover:text-red-500 transition">
                            <i class="ph-bold ph-x text-xl"></i>
                        </button>
                    </div>

                    <div class="p-4 border-b border-gray-100 bg-white">
                        <p class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-1">Formulário:</p>
                        <p class="text-sm font-bold text-gray-900">{{ $tituloHistoricoFormulario }}</p>
                    </div>

                    <div class="p-0 overflow-y-auto max-h-[60vh] custom-scrollbar">
                        <table class="w-full text-left text-sm whitespace-nowrap">
                            <thead class="bg-gray-50 border-b border-gray-100 text-[10px] font-bold uppercase text-gray-500 sticky top-0">
                                <tr>
                                    <th class="px-4 py-3">Data e Hora do Atendimento</th>
                                    <th class="px-4 py-3">Participante (Autor)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($historicoFormularioSelecionado as $idxHist => $hist)
                                    <tr wire:key="rd-fhist-{{ $idxHist }}" class="hover:bg-gray-50">
                                        <td class="px-4 py-3 text-xs font-mono font-bold text-gray-600">{{ $hist['data'] ?? '-' }}</td>
                                        <td class="px-4 py-3 text-xs font-bold text-gray-900 flex items-center gap-2">
                                            <div class="w-6 h-6 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center shrink-0">
                                                <i class="ph-fill ph-user-switch text-xs"></i>
                                            </div>
                                            {{ $hist['participante_nome'] ?? 'Desconhecido' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="p-6 text-center text-gray-500">
                                            Nenhum registro de preenchimento assistido para este formulário.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 bg-gray-50 border-t border-gray-100 flex justify-end">
                        <button type="button" wire:click="$set('modalHistoricoFormularioAberto', false)" class="btn btn--secondary btn--medium">Fechar Histórico</button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- MODAL MINIMALISTA: ALTERAÇÃO DIRETA DE UNIDADE / CURSO / TURNO --}}
    @if($modalTrocaVinculoAberto)
        @php
            $compatTroca = $this->resumoCompatibilidadeTrocaDireta;
        @endphp
        <template x-teleport="body">
            <div class="fixed inset-0 z-[160] flex items-center justify-center bg-black/50 p-4 font-sans"
                 @keydown.escape.window="$wire.fecharModalTrocaVinculo()"
                 role="dialog"
                 aria-modal="true">
                <div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-700 w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh]">
                    <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                                Alterar Unidade, Curso e Turno
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Inscrição #{{ $inscricao->id }} — {{ $inscricao->nome }}
                            </p>
                        </div>
                        <button type="button" wire:click="fecharModalTrocaVinculo" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 p-1" aria-label="Fechar">
                            <i class="ph ph-x text-base"></i>
                        </button>
                    </div>

                    <form wire:submit.prevent="salvarTrocaVinculoDireta" class="p-5 space-y-4 overflow-y-auto">
                        <div class="p-3 rounded-md bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-xs">
                            <span class="text-gray-500 dark:text-gray-400 block mb-0.5">Vínculo atual:</span>
                            <span class="font-semibold text-gray-900 dark:text-white">
                                {{ $inscricao->unidade->nome ?? 'Não informada' }} · {{ $inscricao->curso->nome ?? 'Não informado' }} · {{ $inscricao->turno->nome ?? 'Não informado' }}
                            </span>
                        </div>

                        @if($inscricao->ciclo_id)
                            <label class="flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                                <input type="checkbox" wire:model.live="trocaIgnorarOfertasCiclo" class="w-4 h-4 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                                <span>Listar todas as unidades/cursos ativos (incluindo combinações fora da oferta do ciclo)</span>
                            </label>
                        @endif

                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Nova unidade <span class="text-red-500">*</span>
                            </label>
                            <select wire:model.live="trocaUnidadeId" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2">
                                <option value="">Selecione a unidade...</option>
                                @foreach($this->unidadesDisponiveisTrocaDireta as $uOpt)
                                    <option value="{{ $uOpt->id }}">{{ $uOpt->nome }}</option>
                                @endforeach
                            </select>
                            @error('trocaUnidadeId') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Novo curso <span class="text-red-500">*</span>
                            </label>
                            <select wire:model.live="trocaCursoId" @disabled(empty($trocaUnidadeId)) class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 disabled:opacity-50">
                                <option value="">{{ empty($trocaUnidadeId) ? 'Selecione a unidade primeiro...' : 'Selecione o curso...' }}</option>
                                @foreach($this->cursosDisponiveisTrocaDireta as $cOpt)
                                    <option value="{{ $cOpt->id }}">{{ $cOpt->nome }}</option>
                                @endforeach
                            </select>
                            @error('trocaCursoId') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Novo turno <span class="text-red-500">*</span>
                            </label>
                            <select wire:model.live="trocaTurnoId" @disabled(empty($trocaCursoId)) class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs py-2 disabled:opacity-50">
                                <option value="">{{ empty($trocaCursoId) ? 'Selecione o curso primeiro...' : 'Selecione o turno...' }}</option>
                                @foreach($this->turnosDisponiveisTrocaDireta as $tOpt)
                                    <option value="{{ $tOpt->id }}">{{ $tOpt->nome }}</option>
                                @endforeach
                            </select>
                            @error('trocaTurnoId') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        @if($compatTroca['alerta_uf'])
                            <div class="p-3 rounded-md bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200">
                                <strong>Atenção (UF diferente):</strong> o candidato reside em <strong>{{ $compatTroca['uf_candidato'] }}</strong> e a unidade selecionada pertence a <strong>{{ $compatTroca['uf_unidade'] }}</strong>.
                            </div>
                        @endif

                        @if($compatTroca['vagas_texto'])
                            <div class="p-3 rounded-md border text-xs {{ $compatTroca['sem_vagas'] ? 'bg-red-50 border-red-200 text-red-800 dark:bg-red-950/30 dark:border-red-800 dark:text-red-300' : 'bg-gray-50 border-gray-200 text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300' }}">
                                {{ $compatTroca['vagas_texto'] }}
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Motivo da alteração <span class="text-red-500">*</span>
                            </label>
                            <textarea wire:model="trocaMotivo" rows="3" placeholder="Descreva o motivo da transferência de unidade, curso ou turno..." class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs p-2.5"></textarea>
                            @error('trocaMotivo') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="pt-3 border-t border-gray-200 dark:border-gray-800 flex flex-col-reverse sm:flex-row justify-end gap-2">
                            <button type="button" wire:click="fecharModalTrocaVinculo" class="px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                                Cancelar
                            </button>
                            <button type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="salvarTrocaVinculoDireta"
                                    class="px-4 py-2 rounded-md bg-purpura-600 hover:bg-purpura-700 text-white text-xs font-semibold transition disabled:opacity-60">
                                <span wire:loading.remove wire:target="salvarTrocaVinculoDireta">Confirmar alteração</span>
                                <span wire:loading wire:target="salvarTrocaVinculoDireta">Salvando...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>