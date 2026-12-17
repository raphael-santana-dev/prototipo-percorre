@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $perms = [
        'criar_template' => $pode('comunicacao.templates.criar'),
        'cadastrar'      => $pode('comunicacao.comunicados.cadastrar'),
    ];

    $exibirFiltroCiclo   = in_array($filtro_publico, $segmentosComCiclo, true);
    $cicloSelecionadoObj = !empty($filtro_ciclo)
        ? $ciclosDisponiveis->firstWhere('id', (int) $filtro_ciclo)
        : null;
    $tplAtual      = $this->templateSelecionado;
    $alcance       = $this->alcanceEstimado;
    $usaEmail      = in_array($canal_envio, ['email', 'ambos'], true);
    $usaWhatsapp   = in_array($canal_envio, ['whatsapp', 'ambos'], true);
@endphp

<div class="w-full relative font-sans"
     x-data="{
        tipoEnvio: $wire.entangle('tipo_envio'),
        destinatariosManuais: $wire.entangle('destinatarios'),
        destinatariosWppManuais: $wire.entangle('destinatarios_whatsapp'),
        ccEmails: $wire.entangle('cc'),
        bccEmails: $wire.entangle('bcc'),
        emailRegex: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,

        addEmailTo(list, value) {
            const cleaned = (value || '').trim().toLowerCase();
            if (cleaned && this.emailRegex.test(cleaned) && !list.includes(cleaned)) {
                list.push(cleaned);
            }
        },
        pasteEmailsTo(list, event) {
            event.preventDefault();
            const text = (event.clipboardData || window.clipboardData).getData('text') || '';
            text.split(/[,;\s\n]+/).forEach(mail => this.addEmailTo(list, mail));
        },

        normalizePhone(raw) {
            let digits = String(raw || '').replace(/\D/g, '').replace(/^0+/, '');
            if (digits.length === 10 || digits.length === 11) {
                digits = '55' + digits;
            }
            if (digits.length < 12 || digits.length > 15) {
                return null;
            }
            return digits;
        },
        addPhoneTo(list, value) {
            const norm = this.normalizePhone(value);
            if (norm && !list.includes(norm)) {
                list.push(norm);
            }
        },
        pastePhonesTo(list, event) {
            event.preventDefault();
            const text = (event.clipboardData || window.clipboardData).getData('text') || '';
            let parts = text.split(/[,;\n\t]+/);
            if (parts.length === 1 && text.replace(/\D/g, '').length > 15) {
                parts = text.split(/\s+/);
            }
            parts.forEach(p => this.addPhoneTo(list, p));
        },
        formatPhoneChip(digits) {
            const d = String(digits || '');
            if (d.startsWith('55') && d.length === 13) {
                return `+55 (${d.slice(2, 4)}) ${d.slice(4, 9)}-${d.slice(9)}`;
            }
            if (d.startsWith('55') && d.length === 12) {
                return `+55 (${d.slice(2, 4)}) ${d.slice(4, 8)}-${d.slice(8)}`;
            }
            return '+' + d;
        }
     }">

    <x-comunicacao-nav active="comunicados" />

    <x-page-header
        title="Novo Disparo de Comunicado"
        subtitle="Escolha o canal (E-mail, WhatsApp ou Ambos), selecione o template e defina a audiência"
        icon="ph ph-paper-plane-tilt"
        badge=""
        :breadcrumbs="$breadcrumbs">
        <x-slot name="actions">
            <a href="{{ route('comunicados.index') }}" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700">
                <i class="ph ph-clock-counter-clockwise"></i> Histórico de Disparos
            </a>
        </x-slot>
    </x-page-header>

    <form wire:submit.prevent="salvar" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start mt-4">

        {{-- COLUNA ESQUERDA: CONFIGURAÇÃO DO DISPARO --}}
        <div class="lg:col-span-7 xl:col-span-8 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg divide-y divide-gray-200 dark:divide-gray-700">

            {{-- SEÇÃO 1: CANAL DE ENVIO E TEMPLATE --}}
            <div class="p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">1. Canal de Disparo e Template <span class="text-red-500">*</span></h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Defina por onde o comunicado será enviado e escolha um template compatível.</p>
                    </div>
                    @if($perms['criar_template'])
                        <a href="{{ route('templates.create') }}" target="_blank" class="text-xs font-medium text-purpura-600 hover:underline shrink-0">
                            + Criar template
                        </a>
                    @endif
                </div>

                {{-- SELETOR DE CANAL --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <button type="button"
                            wire:click="setCanalEnvio('email')"
                            class="p-3 rounded-lg border text-left transition flex items-center justify-between gap-2 {{ $canal_envio === 'email' ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/30 dark:border-blue-500 ring-1 ring-blue-500/30' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-900/50' }}">
                        <div class="flex items-center gap-2 min-w-0">
                            <i class="ph-fill ph-envelope-simple text-lg text-blue-600 shrink-0"></i>
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-gray-900 dark:text-white truncate">Apenas E-mail</span>
                                <span class="block text-[10px] text-gray-500 truncate">SMTP + Rastreio</span>
                            </div>
                        </div>
                        @if($canal_envio === 'email')
                            <i class="ph-bold ph-check-circle text-blue-600 shrink-0"></i>
                        @endif
                    </button>

                    <button type="button"
                            wire:click="setCanalEnvio('whatsapp')"
                            class="p-3 rounded-lg border text-left transition flex items-center justify-between gap-2 {{ $canal_envio === 'whatsapp' ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/30 dark:border-emerald-500 ring-1 ring-emerald-500/30' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-900/50' }}">
                        <div class="flex items-center gap-2 min-w-0">
                            <i class="ph-fill ph-whatsapp-logo text-lg text-emerald-600 shrink-0"></i>
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-gray-900 dark:text-white truncate">Apenas WhatsApp</span>
                                <span class="block text-[10px] text-gray-500 truncate">Template Suri API</span>
                            </div>
                        </div>
                        @if($canal_envio === 'whatsapp')
                            <i class="ph-bold ph-check-circle text-emerald-600 shrink-0"></i>
                        @endif
                    </button>

                    <button type="button"
                            wire:click="setCanalEnvio('ambos')"
                            class="p-3 rounded-lg border text-left transition flex items-center justify-between gap-2 {{ $canal_envio === 'ambos' ? 'border-purpura-600 bg-purpura-50/70 dark:bg-purpura-950/30 dark:border-purpura-500 ring-1 ring-purpura-500/30' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-900/50' }}">
                        <div class="flex items-center gap-2 min-w-0">
                            <i class="ph-fill ph-intersect text-lg text-purpura-600 shrink-0"></i>
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-gray-900 dark:text-white truncate">Ambos os Canais</span>
                                <span class="block text-[10px] text-gray-500 truncate">E-mail + WhatsApp</span>
                            </div>
                        </div>
                        @if($canal_envio === 'ambos')
                            <i class="ph-bold ph-check-circle text-purpura-600 shrink-0"></i>
                        @endif
                    </button>
                </div>

                {{-- SELECT DE TEMPLATE COMPATÍVEL --}}
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                        Template Compatível ({{ $templates->count() }} disponível/is) <span class="text-red-500">*</span>
                    </label>
                    <select wire:model.live="template_id" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white px-3.5 py-2 text-sm focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500">
                        <option value="">Selecione o template...</option>
                        @foreach($templates as $tpl)
                            <option value="{{ $tpl->id }}">
                                [{{ strtoupper($tpl->canal ?? 'EMAIL') }}] {{ $tpl->nome }}{{ !empty($tpl->suri_template_id) ? ' • Suri: ' . $tpl->suri_template_id : '' }}{{ !empty($tpl->assunto) ? ' — ' . \Illuminate\Support\Str::limit($tpl->assunto, 40) : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('template_id') <span class="text-xs text-red-600 mt-1 block font-medium">{{ $message }}</span> @enderror

                    @if($usaWhatsapp && $tplAtual && empty($tplAtual->suri_template_id))
                        <div class="mt-2 p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 flex items-center gap-2">
                            <i class="ph-fill ph-warning-circle text-base shrink-0"></i>
                            <span>Atenção: este template não possui <strong>ID sincronizado na Suri</strong>. Sincronize-o na tela de Templates antes de disparar por WhatsApp.</span>
                        </div>
                    @endif
                </div>
            </div>

            {{-- SEÇÃO 2: PÚBLICO E DESTINATÁRIOS --}}
            <div class="p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">2. Público e Destinatários</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            @if($canal_envio === 'whatsapp')
                                Insira números de WhatsApp manualmente ou filtre a base cadastrada.
                            @elseif($canal_envio === 'ambos')
                                Insira e-mails e/ou números de WhatsApp manualmente, ou filtre a base cadastrada.
                            @else
                                Insira os e-mails manualmente ou filtre a base cadastrada por ciclo e perfil.
                            @endif
                        </p>
                    </div>

                    <div class="inline-flex items-center bg-gray-100 dark:bg-gray-900 p-1 rounded-lg border border-gray-200 dark:border-gray-700">
                        <button type="button" wire:click="$set('modo_selecao', 'manual')" class="px-3 py-1 rounded-md text-xs font-medium transition {{ $modo_selecao === 'manual' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-200' }}">
                            Lista Manual
                        </button>
                        <button type="button" wire:click="$set('modo_selecao', 'dinamico')" class="px-3 py-1 rounded-md text-xs font-medium transition {{ $modo_selecao === 'dinamico' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-2xs' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-200' }}">
                            Filtro da Base
                        </button>
                    </div>
                </div>

                @if($modo_selecao === 'manual')
                    <div class="space-y-4">
                        {{-- INPUT MANUAL DE E-MAILS --}}
                        @if($usaEmail)
                            <div x-data="{ newEmail: '' }" class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-gray-800 dark:text-gray-200 flex items-center gap-1.5">
                                        <i class="ph-fill ph-envelope-simple text-blue-600"></i>
                                        <span>Lista de E-mails</span>
                                    </label>
                                    <button type="button" x-show="destinatariosManuais.length > 0" x-cloak @click="destinatariosManuais = []" class="text-xs font-medium text-red-600 hover:underline">
                                        Limpar e-mails (<span x-text="destinatariosManuais.length"></span>)
                                    </button>
                                </div>

                                <div class="w-full min-h-[48px] border border-gray-300 dark:border-gray-600 rounded-lg p-2 flex flex-wrap gap-1.5 focus-within:ring-1 focus-within:ring-blue-500 focus-within:border-blue-500 bg-white dark:bg-gray-900 transition">
                                    <template x-for="(email, index) in destinatariosManuais" :key="email">
                                        <span class="inline-flex items-center gap-1.5 bg-blue-50 dark:bg-blue-950/40 text-blue-800 dark:text-blue-200 text-xs font-medium px-2 py-0.5 rounded border border-blue-200 dark:border-blue-800">
                                            <span x-text="email"></span>
                                            <button type="button" @click="destinatariosManuais.splice(index, 1)" class="text-blue-400 hover:text-red-600 transition">
                                                <i class="ph ph-x"></i>
                                            </button>
                                        </span>
                                    </template>
                                    <input type="email"
                                           x-model="newEmail"
                                           @keydown.enter.prevent="addEmailTo(destinatariosManuais, newEmail); newEmail = ''"
                                           @keydown.space.prevent="addEmailTo(destinatariosManuais, newEmail); newEmail = ''"
                                           @blur="addEmailTo(destinatariosManuais, newEmail); newEmail = ''"
                                           @paste="pasteEmailsTo(destinatariosManuais, $event)"
                                           placeholder="Digite o e-mail e pressione Enter, ou cole uma lista..."
                                           class="flex-1 outline-none border-none focus:ring-0 min-w-[200px] text-xs py-1 bg-transparent text-gray-800 dark:text-white">
                                </div>
                                @error('destinatarios') <span class="text-xs text-red-600 block font-medium">{{ $message }}</span> @enderror
                            </div>
                        @endif

                        {{-- INPUT MANUAL DE NÚMEROS DE WHATSAPP --}}
                        @if($usaWhatsapp)
                            <div x-data="{ newPhone: '' }" class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-gray-800 dark:text-gray-200 flex items-center gap-1.5">
                                        <i class="ph-fill ph-whatsapp-logo text-emerald-600"></i>
                                        <span>Lista de Números de WhatsApp (com DDD)</span>
                                    </label>
                                    <button type="button" x-show="destinatariosWppManuais.length > 0" x-cloak @click="destinatariosWppManuais = []" class="text-xs font-medium text-red-600 hover:underline">
                                        Limpar números (<span x-text="destinatariosWppManuais.length"></span>)
                                    </button>
                                </div>

                                <div class="w-full min-h-[48px] border border-gray-300 dark:border-gray-600 rounded-lg p-2 flex flex-wrap gap-1.5 focus-within:ring-1 focus-within:ring-emerald-500 focus-within:border-emerald-500 bg-white dark:bg-gray-900 transition">
                                    <template x-for="(phone, index) in destinatariosWppManuais" :key="phone">
                                        <span class="inline-flex items-center gap-1.5 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-200 text-xs font-mono font-medium px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800">
                                            <span x-text="formatPhoneChip(phone)"></span>
                                            <button type="button" @click="destinatariosWppManuais.splice(index, 1)" class="text-emerald-500 hover:text-red-600 transition">
                                                <i class="ph ph-x"></i>
                                            </button>
                                        </span>
                                    </template>
                                    <input type="text"
                                           x-model="newPhone"
                                           @keydown.enter.prevent="addPhoneTo(destinatariosWppManuais, newPhone); newPhone = ''"
                                           @keydown.,.prevent="addPhoneTo(destinatariosWppManuais, newPhone); newPhone = ''"
                                           @keydown.;.prevent="addPhoneTo(destinatariosWppManuais, newPhone); newPhone = ''"
                                           @blur="addPhoneTo(destinatariosWppManuais, newPhone); newPhone = ''"
                                           @paste="pastePhonesTo(destinatariosWppManuais, $event)"
                                           placeholder="Ex: (11) 99999-8888 — pressione Enter ou cole vários separados por linha/vírgula"
                                           class="flex-1 outline-none border-none focus:ring-0 min-w-[220px] text-xs py-1 bg-transparent text-gray-800 dark:text-white">
                                </div>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Números brasileiros de 10 ou 11 dígitos recebem automaticamente o DDI <code class="font-mono">+55</code>. Se o número pertencer a uma inscrição, as variáveis do template são preenchidas automaticamente.
                                </p>
                                @error('destinatarios_whatsapp') <span class="text-xs text-red-600 block font-medium">{{ $message }}</span> @enderror
                            </div>
                        @endif
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Segmento de Público</label>
                            <select wire:model.live="filtro_publico" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs">
                                <option value="">Escolha o segmento...</option>
                                <optgroup label="Inscritos e Estudantes (por Ciclo)">
                                    <option value="inscritos_ciclo">Inscritos de um Ciclo</option>
                                    <option value="estudantes_ciclo">Estudantes (Students) de um Ciclo</option>
                                    <option value="unidade">Inscritos por Unidade</option>
                                    <option value="curso">Inscritos por Curso</option>
                                    <option value="respostas_formulario">Inscritos por Respostas do Formulário (Avançado)</option>
                                </optgroup>
                                <optgroup label="Usuários do Sistema (Equipe)">
                                    <option value="todos">Todos os Usuários Cadastrados</option>
                                    <option value="grupo">Usuários de um Perfil (Role)</option>
                                </optgroup>
                            </select>
                        </div>

                        {{-- FILTRO DE CICLO --}}
                        @if($exibirFiltroCiclo)
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Ciclo de Inscrição
                                    @if(in_array($filtro_publico, ['inscritos_ciclo', 'estudantes_ciclo'], true))
                                        <span class="text-red-500">*</span>
                                    @else
                                        <span class="text-gray-400 font-normal">(Opcional)</span>
                                    @endif
                                </label>
                                <select wire:model.live="filtro_ciclo" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs">
                                    <option value="">
                                        {{ in_array($filtro_publico, ['inscritos_ciclo', 'estudantes_ciclo'], true) ? 'Selecione o ciclo...' : 'Todos os ciclos' }}
                                    </option>
                                    @foreach($ciclosDisponiveis as $cicloOpt)
                                        <option value="{{ $cicloOpt->id }}">
                                            {{ $cicloOpt->nome }}{{ $cicloOpt->status ? ' (Ativo)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @if($filtro_publico === 'grupo')
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Perfil (Role)</label>
                                <select wire:model.live="filtro_role" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs">
                                    <option value="">Selecione o grupo...</option>
                                    @foreach($rolesDisponiveis as $role)
                                        <option value="{{ $role->name }}">{{ strtoupper($role->name) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @elseif(in_array($filtro_publico, ['unidade', 'inscritos_ciclo', 'estudantes_ciclo'], true))
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Unidade {{ $filtro_publico === 'unidade' ? '*' : '(Opcional)' }}
                                </label>
                                <select wire:model.live="filtro_unidade" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs">
                                    <option value="">{{ $filtro_publico === 'unidade' ? 'Selecione a unidade...' : 'Todas as unidades' }}</option>
                                    @foreach($unidadesDisponiveis as $unidade)
                                        <option value="{{ $unidade->id }}">{{ $unidade->nome }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @if(in_array($filtro_publico, ['curso', 'inscritos_ciclo', 'estudantes_ciclo'], true))
                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Curso {{ $filtro_publico === 'curso' ? '*' : '(Opcional)' }}
                                </label>
                                <select wire:model.live="filtro_curso" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 text-xs">
                                    <option value="">{{ $filtro_publico === 'curso' ? 'Selecione o curso...' : 'Todos os cursos' }}</option>
                                    @foreach($cursosDisponiveis as $curso)
                                        <option value="{{ $curso->id }}">{{ $curso->nome }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @if($filtro_publico === 'estudantes_ciclo')
                            <div class="md:col-span-2 pt-1">
                                <label class="inline-flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                                    <input type="checkbox" wire:model.live="apenas_matriculados" class="w-4 h-4 rounded border-gray-300 text-purpura-600 focus:ring-purpura-500">
                                    <span>Somente estudantes marcados como <strong>Matriculados</strong></span>
                                </label>
                            </div>
                        @endif

                        @if($usaWhatsapp && in_array($filtro_publico, ['todos', 'grupo'], true) && !$usersTemTelefone)
                            <div class="md:col-span-2 p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 flex items-center gap-2">
                                <i class="ph-fill ph-warning-circle text-base shrink-0"></i>
                                <span>A tabela de usuários administrativos não possui coluna de telefone cadastrada; para WhatsApp, use os segmentos de <strong>Inscritos/Estudantes</strong> ou a <strong>Lista Manual</strong>.</span>
                            </div>
                        @endif

                        @if($exibirFiltroCiclo)
                            <div class="md:col-span-2 text-[11px] text-gray-500 dark:text-gray-400 flex items-center gap-1.5 pt-1">
                                <i class="ph ph-info text-purpura-600"></i>
                                <span>Inscrições marcadas como <strong>Legado</strong> são desconsideradas automaticamente neste filtro.</span>
                            </div>
                        @endif
                    </div>

                    @error('destinatarios') <span class="text-xs text-red-600 block font-medium">{{ $message }}</span> @enderror
                    @error('destinatarios_whatsapp') <span class="text-xs text-red-600 block font-medium">{{ $message }}</span> @enderror
                @endif

                {{-- FILTRO AVANÇADO POR RESPOSTAS DO FORMULÁRIO (E / OU) --}}
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-gray-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                                <i class="ph-bold ph-funnel text-purpura-600"></i> Filtro Avançado por Respostas do Formulário (Opcional)
                            </h4>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                Filtre candidatos/estudantes que responderam X no campo A (E) ou escolheram Y, Z nos campos B ou C (OU).
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" wire:click="adicionarRegraDinamica('AND')" class="btn btn--secondary btn--small !h-8">
                                + Condição (E)
                            </button>
                            <button type="button" wire:click="adicionarRegraDinamica('OR')" class="btn btn--secondary btn--small !h-8">
                                + Condição (OU)
                            </button>
                        </div>
                    </div>

                    @if(count($regras_dinamicas) > 0)
                        @php $camposFiltro = $this->camposFiltroDisponiveis; @endphp
                        <div class="space-y-2 pt-2 border-t border-gray-200 dark:border-gray-700">
                            @foreach($regras_dinamicas as $rIdx => $regra)
                                <div wire:key="regra-din-{{ $rIdx }}" class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center bg-white dark:bg-gray-800 p-2.5 rounded-lg border border-gray-200 dark:border-gray-700">
                                    <div class="md:col-span-2">
                                        @if($rIdx === 0)
                                            <span class="inline-flex items-center justify-center w-full py-1.5 px-2 rounded bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-300 text-xs font-semibold">
                                                Quando
                                            </span>
                                        @else
                                            <select wire:model.live="regras_dinamicas.{{ $rIdx }}.conector" class="w-full text-xs font-semibold rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white py-1.5">
                                                <option value="AND">E (AND)</option>
                                                <option value="OR">OU (OR)</option>
                                            </select>
                                        @endif
                                    </div>

                                    <div class="md:col-span-4">
                                        <select wire:model.live="regras_dinamicas.{{ $rIdx }}.campo" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white py-1.5">
                                            <option value="">Selecione o campo do formulário...</option>
                                            @foreach($camposFiltro as $cKey => $cLabel)
                                                <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="md:col-span-3">
                                        <select wire:model.live="regras_dinamicas.{{ $rIdx }}.operador" class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white py-1.5">
                                            <option value="=">Respondeu exatamente (=)</option>
                                            <option value="in">Escolheu uma das opções (sep. vírgula)</option>
                                            <option value="!=">Diferente de (!=)</option>
                                            <option value="not_in">Não escolheu (sep. vírgula)</option>
                                            <option value="contains">Contém o texto</option>
                                            <option value="not_empty">Está preenchido</option>
                                            <option value="empty">Está em branco</option>
                                        </select>
                                    </div>

                                    <div class="md:col-span-2">
                                        @if(!in_array($regra['operador'] ?? '=', ['empty', 'not_empty'], true))
                                            <input type="text"
                                                   wire:model.live.debounce.400ms="regras_dinamicas.{{ $rIdx }}.valor"
                                                   placeholder="{{ in_array($regra['operador'] ?? '=', ['in', 'not_in'], true) ? 'Ex: Opção Y, Opção Z' : 'Valor esperado...' }}"
                                                   class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white py-1.5">
                                        @endif
                                    </div>

                                    <div class="md:col-span-1 flex justify-end">
                                        <button type="button" wire:click="removerRegraDinamica({{ $rIdx }})" class="p-1.5 text-gray-400 hover:text-red-600 rounded transition" title="Remover condição">
                                            <i class="ph ph-trash text-sm"></i>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- CÓPIA (CC) E CÓPIA OCULTA (CCO) — APENAS QUANDO HÁ ENVIO DE E-MAIL --}}
                @if($usaEmail)
                    <div x-data="{ mostrarCopias: false, newCc: '', newBcc: '' }" class="pt-2 border-t border-gray-100 dark:border-gray-700">
                        <button type="button" @click="mostrarCopias = !mostrarCopias" class="text-xs font-medium text-gray-500 hover:text-gray-900 dark:hover:text-white flex items-center gap-1 transition">
                            <i class="ph" :class="mostrarCopias ? 'ph-caret-up' : 'ph-plus'"></i>
                            <span>Adicionar Cópia (CC) ou Cópia Oculta (CCO) — E-mail</span>
                        </button>

                        <div x-show="mostrarCopias" x-collapse x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
                            <div>
                                <label class="block text-[11px] font-medium text-gray-500 mb-1">Cópia (CC)</label>
                                <div class="w-full min-h-[38px] border border-gray-300 dark:border-gray-600 rounded-lg p-1.5 flex flex-wrap gap-1 bg-white dark:bg-gray-900">
                                    <template x-for="(email, index) in ccEmails" :key="email">
                                        <span class="inline-flex items-center gap-1 bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-[11px] px-2 py-0.5 rounded border border-gray-200 dark:border-gray-700">
                                            <span x-text="email"></span>
                                            <button type="button" @click="ccEmails.splice(index, 1)" class="text-gray-400 hover:text-red-500"><i class="ph ph-x"></i></button>
                                        </span>
                                    </template>
                                    <input type="text"
                                           x-model="newCc"
                                           @keydown.enter.prevent="addEmailTo(ccEmails, newCc); newCc = ''"
                                           @keydown.space.prevent="addEmailTo(ccEmails, newCc); newCc = ''"
                                           @blur="addEmailTo(ccEmails, newCc); newCc = ''"
                                           @paste="pasteEmailsTo(ccEmails, $event)"
                                           placeholder="Adicionar CC..."
                                           class="flex-1 outline-none border-none focus:ring-0 min-w-[100px] text-xs py-0.5 bg-transparent dark:text-white">
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-medium text-gray-500 mb-1">Cópia Oculta (CCO)</label>
                                <div class="w-full min-h-[38px] border border-gray-300 dark:border-gray-600 rounded-lg p-1.5 flex flex-wrap gap-1 bg-white dark:bg-gray-900">
                                    <template x-for="(email, index) in bccEmails" :key="email">
                                        <span class="inline-flex items-center gap-1 bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-[11px] px-2 py-0.5 rounded border border-gray-200 dark:border-gray-700">
                                            <span x-text="email"></span>
                                            <button type="button" @click="bccEmails.splice(index, 1)" class="text-gray-400 hover:text-red-500"><i class="ph ph-x"></i></button>
                                        </span>
                                    </template>
                                    <input type="text"
                                           x-model="newBcc"
                                           @keydown.enter.prevent="addEmailTo(bccEmails, newBcc); newBcc = ''"
                                           @keydown.space.prevent="addEmailTo(bccEmails, newBcc); newBcc = ''"
                                           @blur="addEmailTo(bccEmails, newBcc); newBcc = ''"
                                           @paste="pasteEmailsTo(bccEmails, $event)"
                                           placeholder="Adicionar CCO..."
                                           class="flex-1 outline-none border-none focus:ring-0 min-w-[100px] text-xs py-0.5 bg-transparent dark:text-white">
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- SEÇÃO 3: ANEXOS E AGENDAMENTO --}}
            <div class="p-6 space-y-5">
                <div>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-2">
                        3. {{ $usaEmail ? 'Anexos e Agendamento' : 'Programação do Disparo' }}
                    </h3>

                    @if($usaEmail)
                        <label class="flex flex-col items-center justify-center w-full h-20 border border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/50 dark:bg-gray-900/40 hover:bg-gray-50 rounded-lg cursor-pointer transition">
                            <div class="flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300 font-medium">
                                <i class="ph ph-paperclip text-base text-gray-400"></i>
                                <span>
                                    Anexar arquivos ao comunicado (PDF, Imagens ou Documentos até 10MB){{ $canal_envio === 'ambos' ? ' — enviados via E-mail' : '' }}
                                </span>
                            </div>
                            <input type="file" wire:model="anexos_upload" multiple class="hidden">
                        </label>

                        @if($anexos_upload)
                            <div class="mt-2.5 flex flex-wrap gap-1.5">
                                @foreach($anexos_upload as $idx => $file)
                                    <div wire:key="anexo-{{ $idx }}" class="bg-gray-100 dark:bg-gray-900 px-2.5 py-1 border border-gray-200 dark:border-gray-700 rounded text-xs font-medium text-gray-700 dark:text-gray-200 flex items-center gap-1.5">
                                        <span class="truncate max-w-[200px]">{{ $file->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removerAnexoUpload({{ $idx }})" class="text-gray-400 hover:text-red-600">
                                            <i class="ph ph-x"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div wire:loading wire:target="anexos_upload" class="mt-2 text-xs text-gray-500 flex items-center gap-1.5">
                            <i class="ph ph-spinner animate-spin"></i> Carregando anexo(s)...
                        </div>
                        @error('anexos_upload.*') <span class="text-xs text-red-600 block mt-1">{{ $message }}</span> @enderror
                    @endif
                </div>

                <div class="{{ $usaEmail ? 'pt-4 border-t border-gray-100 dark:border-gray-700' : '' }} space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer transition"
                               :class="tipoEnvio === 'imediato' ? 'border-gray-900 bg-gray-50 dark:border-gray-300 dark:bg-gray-900' : 'border-gray-200 dark:border-gray-700'">
                            <input x-model="tipoEnvio" type="radio" value="imediato" class="mt-0.5 text-gray-900 focus:ring-gray-900">
                            <div>
                                <span class="text-xs font-semibold text-gray-900 dark:text-white block">Disparo Imediato</span>
                                <span class="text-[11px] text-gray-500">Envia para a fila de processamento agora.</span>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer transition"
                               :class="tipoEnvio === 'agendado' ? 'border-gray-900 bg-gray-50 dark:border-gray-300 dark:bg-gray-900' : 'border-gray-200 dark:border-gray-700'">
                            <input x-model="tipoEnvio" type="radio" value="agendado" class="mt-0.5 text-gray-900 focus:ring-gray-900">
                            <div>
                                <span class="text-xs font-semibold text-gray-900 dark:text-white block">Programar Data e Hora</span>
                                <span class="text-[11px] text-gray-500">Dispara no horário agendado.</span>
                            </div>
                        </label>
                    </div>

                    <div x-show="tipoEnvio === 'agendado'" x-cloak class="p-3.5 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Data e Hora Programada <span class="text-red-500">*</span></label>
                        <input wire:model="data_agendamento" type="datetime-local" class="w-full sm:w-64 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-1.5 text-xs">
                        @error('data_agendamento') <span class="text-xs text-red-600 block mt-1">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <a href="{{ route('comunicados.index') }}" class="btn btn--secondary btn--medium">Cancelar</a>

                    @if($perms['cadastrar'])
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="salvar, anexos_upload"
                                class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none inline-flex items-center gap-1.5 disabled:opacity-60">
                            <i class="ph-bold ph-spinner animate-spin" wire:loading wire:target="salvar"></i>
                            <span wire:loading.remove wire:target="salvar" x-text="tipoEnvio === 'agendado' ? 'Confirmar Agendamento' : 'Disparar Comunicado'"></span>
                            <span wire:loading wire:target="salvar">Processando...</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- COLUNA DIREITA: ALCANCE E PREVIEW --}}
        <div class="lg:col-span-5 xl:col-span-4 space-y-4 sticky top-6">

            {{-- RESUMO DE ALCANCE --}}
            <div class="bg-white dark:bg-gray-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 block">Alcance Estimado</span>
                        <div class="text-xl font-bold text-gray-900 dark:text-white mt-0.5">
                            @if($modo_selecao === 'manual')
                                @if($canal_envio === 'email')
                                    <span x-text="destinatariosManuais.length"></span>
                                @elseif($canal_envio === 'whatsapp')
                                    <span x-text="destinatariosWppManuais.length"></span>
                                @else
                                    <span x-text="destinatariosManuais.length + destinatariosWppManuais.length"></span>
                                @endif
                            @else
                                <span wire:loading.remove wire:target="canal_envio, setCanalEnvio, filtro_publico, filtro_ciclo, filtro_unidade, filtro_curso, filtro_role, apenas_matriculados, regras_dinamicas">
                                    {{ number_format($alcance['total'], 0, ',', '.') }}
                                </span>
                                <span wire:loading wire:target="canal_envio, setCanalEnvio, filtro_publico, filtro_ciclo, filtro_unidade, filtro_curso, filtro_role, apenas_matriculados, regras_dinamicas" class="text-sm text-purpura-600">
                                    <i class="ph-bold ph-spinner animate-spin"></i>
                                </span>
                            @endif
                            <span class="text-xs font-normal text-gray-500">envio(s)</span>
                        </div>
                    </div>

                    <div class="flex flex-col items-end gap-1 shrink-0">
                        <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded border {{ $canal_envio === 'whatsapp' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($canal_envio === 'ambos' ? 'bg-purpura-50 text-purpura-700 border-purpura-200' : 'bg-blue-50 text-blue-700 border-blue-200') }}">
                            {{ $canal_envio === 'whatsapp' ? 'WhatsApp' : ($canal_envio === 'ambos' ? 'E-mail + WhatsApp' : 'E-mail') }}
                        </span>
                        <span class="text-[10px] text-gray-400">
                            {{ $modo_selecao === 'manual' ? 'Lista Manual' : 'Filtro da Base' }}
                        </span>
                    </div>
                </div>

                {{-- DETALHAMENTO POR CANAL --}}
                <div class="flex flex-wrap gap-2 pt-2 border-t border-gray-100 dark:border-gray-700 text-[11px]">
                    @if($usaEmail)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-blue-50 dark:bg-blue-950/30 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800 font-semibold">
                            <i class="ph-fill ph-envelope-simple"></i>
                            @if($modo_selecao === 'manual')
                                <span x-text="destinatariosManuais.length"></span>
                            @else
                                {{ number_format($alcance['emails'], 0, ',', '.') }}
                            @endif
                            e-mail(s)
                        </span>
                    @endif

                    @if($usaWhatsapp)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 font-semibold">
                            <i class="ph-fill ph-whatsapp-logo"></i>
                            @if($modo_selecao === 'manual')
                                <span x-text="destinatariosWppManuais.length"></span>
                            @else
                                {{ number_format($alcance['whatsapp'], 0, ',', '.') }}
                            @endif
                            WhatsApp(s)
                        </span>
                    @endif
                </div>

                @if($modo_selecao === 'dinamico' && $cicloSelecionadoObj)
                    <div class="pt-2 border-t border-gray-100 dark:border-gray-700 flex items-center gap-1.5 text-[11px] text-purpura-700 dark:text-purpura-300 font-medium">
                        <i class="ph-bold ph-calendar-check shrink-0"></i>
                        <span class="truncate">Ciclo: <strong>{{ $cicloSelecionadoObj->nome }}</strong></span>
                    </div>
                @endif
            </div>

            {{-- PREVIEW DO TEMPLATE --}}
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">
                        Pré-visualização
                    </span>
                    @if($tplAtual)
                        <span class="px-2 py-0.5 text-[10px] font-semibold uppercase rounded bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-600">
                            {{ $tplAtual->canal ?? 'email' }}
                        </span>
                    @endif
                </div>

                @if($tplAtual)
                    <div class="p-4 space-y-3">
                        @if(!empty($tplAtual->assunto))
                            <div>
                                <span class="text-[11px] text-gray-400 block">Assunto</span>
                                <p class="text-xs font-semibold text-gray-900 dark:text-white">{{ $tplAtual->assunto }}</p>
                            </div>
                        @endif

                        @if($usaWhatsapp && !empty($tplAtual->suri_template_id))
                            <div class="flex items-center justify-between text-[11px] bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 rounded-lg px-2.5 py-1.5">
                                <span class="text-emerald-800 dark:text-emerald-300 font-medium">ID Template Suri</span>
                                <code class="font-mono font-bold text-emerald-700 dark:text-emerald-200">{{ $tplAtual->suri_template_id }}</code>
                            </div>
                        @endif

                        <div class="p-3.5 rounded-lg bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 prose prose-sm max-w-none text-xs text-gray-700 dark:text-gray-200 max-h-[360px] overflow-y-auto custom-scrollbar">
                            {!! $tplAtual->corpo !!}
                        </div>
                    </div>
                @else
                    <div class="p-8 text-center text-gray-400">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Nenhum template selecionado</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Selecione um modelo compatível ao lado para pré-visualizar.</p>
                    </div>
                @endif
            </div>
        </div>

    </form>
</div>