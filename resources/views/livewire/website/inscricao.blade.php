@if($isEmbed ?? request()->boolean('embed'))
    <style>
        header, footer, nav, aside, .navbar, .site-header, .site-footer, .js-topnav, .js-sidebar, .js-public-navbar, .js-public-footer, .js-embed-hide {
            display: none !important;
        }
        body, main {
            padding-top: 0 !important;
            margin-top: 0 !important;
            background: transparent !important;
        }
    </style>
@endif

<style>
    /* Evita estouro horizontal de fieldset, inputs e selects em telas muito estreitas / iframe */
    .form-container fieldset {
        min-width: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
    }

    .form-container input:not([type="checkbox"]):not([type="radio"]),
    .form-container select,
    .form-container textarea {
        min-width: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
        box-sizing: border-box !important;
    }

    /* Corrige col-span-12 dentro de grid-cols-1 no mobile (remove as 11 colunas/gaps fantasmas) */
    @media (max-width: 767px) {
        .form-container .inscricao-grid {
            grid-template-columns: minmax(0, 1fr) !important;
        }
        .form-container .inscricao-grid > * {
            grid-column: 1 / -1 !important;
            min-width: 0 !important;
            max-width: 100% !important;
        }
    }

    /* Campos e espaçamentos mais compactos para mobile muito fino e embed estreito */
    @media (max-width: 480px) {
        .form-container .card-form {
            padding: 1rem !important;
        }
        .form-container input:not([type="checkbox"]):not([type="radio"]),
        .form-container select,
        .form-container textarea {
            padding: 0.45rem 0.65rem !important;
            font-size: 0.875rem !important;
            line-height: 1.25rem !important;
            min-height: 2.25rem !important;
        }
        .form-container label {
            font-size: 0.8125rem;
        }
    }

    html.is-embed .inscricao-wrapper {
        padding-top: 0.75rem !important;
        padding-bottom: 0.75rem !important;
        padding-left: 0.5rem !important;
        padding-right: 0.5rem !important;
    }
</style>

@php
    $formBgUrl = !empty($formSettings['bg_image']) ? asset($formSettings['bg_image']) : null;
    $formBgColor = $formSettings['bg_color'] ?? '#f3f4f6'; 
    $formBgOpacity = $formSettings['bg_opacity'] ?? '0.0';
    $bgSize = $formSettings['bg_size'] ?? 'cover';
    $formWidth = $formSettings['form_width'] ?? 'max-w-4xl';
    $isTranslucent = filter_var($formSettings['translucent_card'] ?? false, FILTER_VALIDATE_BOOLEAN);
    
    $cardClass = $isTranslucent ? 'bg-white/80 dark:bg-gray-900/80 backdrop-blur-md shadow-2xl border border-gray-100 dark:border-gray-800' : 'bg-white dark:bg-gray-900 shadow-xl border border-gray-100 dark:border-gray-800';
    $textoForm = $isTranslucent ? 'text-gray-900 dark:text-white drop-shadow-sm' : 'text-gray-900 dark:text-white';
    
    $inputClassBase = "w-full min-w-0 max-w-full rounded-md border px-2.5 py-1.5 sm:px-3 sm:py-2 text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-purpura-500/25 focus:border-purpura-500 transition-colors bg-white dark:bg-gray-800 text-gray-900 dark:text-white border-gray-300 dark:border-gray-700";
@endphp

<div class="min-h-screen flex flex-col relative w-full font-sans bg-transparent"
     x-data="{
        storageKey: 'percorre_inscricao_ciclo_{{ $cicloAtivoId ?? 'default' }}{{ $isTeste ? '_TESTE' : '' }}',
        readyToSave: false,
        modalAbandonoAberto: false,
        jaExibiuModalAbandono: false,
        init() {
            if (@js($isPreview) || !@js($inscricoesAbertas)) return;

            document.addEventListener('mouseleave', (e) => {
                if (
                    e.clientY <= 12 &&
                    !this.jaExibiuModalAbandono &&
                    !this.modalAbandonoAberto &&
                    !$wire.faseAtualConcluidaAguardando &&
                    ![99, 100].includes(Number($wire.etapaAtual))
                ) {
                    this.modalAbandonoAberto = true;
                    this.jaExibiuModalAbandono = true;
                }
            });

            if (@js($veioPorLinkRetomada)) {
                this.readyToSave = true;
                this.salvarNoLocalStorage();
                return;
            }

            const raw = localStorage.getItem(this.storageKey);
            if (raw) {
                try {
                    const parsed = JSON.parse(raw);
                    if (parsed && typeof parsed === 'object') {
                        $wire.restaurarRascunhoLocal(parsed).then(() => {
                            this.readyToSave = true;
                            this.salvarNoLocalStorage();
                        });
                        return;
                    }
                } catch (e) {
                    localStorage.removeItem(this.storageKey);
                }
            }
            this.readyToSave = true;
        },
        salvarNoLocalStorage() {
            if (!this.readyToSave || @js($isPreview) || @js($isTeste)) return;
            if ([99, 100].includes(Number($wire.etapaAtual))) {
                localStorage.removeItem(this.storageKey);
                return;
            }

            const payload = {
                resumeToken: $wire.resumeToken,
                etapaAtual: $wire.etapaAtual,
                nome: $wire.nome,
                possui_nome_social: $wire.possui_nome_social,
                nome_social: $wire.nome_social,
                cpf: $wire.cpf,
                email: $wire.email,
                celular: $wire.celular,
                data_nascimento: $wire.data_nascimento,
                possui_deficiencia: $wire.possui_deficiencia,
                natureza_deficiencia: $wire.natureza_deficiencia,
                cep: $wire.cep,
                logradouro: $wire.logradouro,
                numero: $wire.numero,
                bairro: $wire.bairro,
                cidade: $wire.cidade,
                estado: $wire.estado,
                complemento: $wire.complemento,
                regiao: $wire.regiao,
                unidade: $wire.unidade,
                curso: $wire.curso,
                turno: $wire.turno,
                deseja_informar: $wire.deseja_informar,
                unidade_interesse: $wire.unidade_interesse,
                curso_interesse: $wire.curso_interesse,
                turno_interesse: $wire.turno_interesse,
                autorizacao_uso_infos: $wire.autorizacao_uso_infos,
                respostas: $wire.respostas
            };

            try {
                localStorage.setItem(this.storageKey, JSON.stringify(payload));
            } catch (e) {}
        }
     }"
     @input.debounce.400ms="salvarNoLocalStorage()"
     @change="salvarNoLocalStorage()"
     @mouseup.debounce.300ms="salvarNoLocalStorage()"
     @touchend.debounce.300ms="salvarNoLocalStorage()"
     @limpar-storage-inscricao.window="localStorage.removeItem(storageKey)"
     @fase-concluida.window="window.scrollTo({ top: 0, behavior: 'smooth' })"
     @inscricao-concluida.window="window.scrollTo({ top: 0, behavior: 'smooth' })">

    @if($formBgUrl)
        <div class="fixed inset-0 z-0 bg-center bg-no-repeat" style="background-image: url('{{ $formBgUrl }}'); background-size: {{ $bgSize }};"></div>
    @endif
    <div class="fixed inset-0 z-0 pointer-events-none" style="background-color: {{ $formBgColor }}; opacity: {{ $formBgOpacity }};"></div>

    @if(!$isEmbed)
        <div class="js-embed-hide flex md:hidden relative z-10 w-full bg-[#2b0940] h-20 items-center justify-center shadow-md shrink-0">
            <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" class="max-h-11 object-contain" alt="Instituto Percorre">
        </div>
    @endif

    <div class="inscricao-wrapper relative z-10 w-full {{ $isEmbed ? 'py-3 px-2 sm:px-4' : 'py-12 px-3 sm:px-6' }} flex-1 flex flex-col justify-center">
        <div class="w-full mx-auto {{ $formWidth }} form-container">
            @if($inscricoesAbertas)
                @if($isPreview)
                    <div class="mb-6 p-4 bg-amber-500/10 border border-amber-500/30 text-amber-800 dark:text-amber-300 rounded-xl text-xs font-bold flex items-center justify-between shadow-sm">
                        <span class="flex items-center gap-2">
                            <i class="ph-fill ph-eye text-lg text-amber-600"></i> 
                            Modo de Pré-visualização: Pode avançar e voltar entre as etapas livremente sem preenchimento obrigatório.
                        </span>
                        <span class="px-2 py-0.5 bg-amber-500/20 text-amber-800 dark:text-amber-200 rounded text-[10px] font-extrabold uppercase tracking-wider">
                            Simulação
                        </span>
                    </div>
                @endif

                @if($isTeste)
                    <div class="mb-6 p-4 bg-amber-400 text-amber-900 rounded-xl text-xs font-bold flex items-center justify-between shadow-md ring-2 ring-amber-500 ring-offset-2 ring-offset-gray-50 dark:ring-offset-gray-900 z-50">
                        <span class="flex items-center gap-2">
                            <i class="ph-fill ph-flask text-lg text-amber-800"></i> 
                            MODO DE TESTE ATIVADO: A testar como um candidato real, mas nenhum dado será gravado na base de dados.
                        </span>
                        <button onclick="window.close()" class="px-3 py-1 bg-amber-900 text-amber-100 hover:bg-black hover:text-white transition-colors rounded text-[10px] font-extrabold uppercase tracking-wider">
                            Encerrar Teste
                        </button>
                    </div>
                @endif

                @if($faseAtualConcluidaAguardando && $etapaAtual <= $totalEtapas)
                    <div class="{{ $cardClass }} text-center p-6 sm:p-8 md:p-12 rounded-xl border-t-4 border-emerald-500 mt-4 sm:mt-8">
                        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 mb-4 shadow-sm border border-emerald-200 dark:border-emerald-800">
                            <i class="ph-fill ph-check-circle text-3xl"></i>
                        </div>

                        <h2 class="text-2xl sm:text-3xl font-extrabold {{ $textoForm }} mb-3">
                            Cadastro Registrado com Sucesso!
                        </h2>

                        <p class="text-sm sm:text-base text-gray-700 dark:text-gray-300 mb-5 leading-relaxed font-medium max-w-lg mx-auto">
                            Recebemos os seus dados desta fase com segurança.
                        </p>

                        <div class="mb-6 p-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-xs sm:text-sm leading-relaxed text-left max-w-lg mx-auto flex items-start gap-2.5">
                            <i class="ph-fill ph-clock-countdown text-xl text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"></i>
                            <div>
                                @if(($this->bloqueioFaseSeguinte['tipo'] ?? '') === 'futura')
                                    A próxima fase <strong>({{ $this->bloqueioFaseSeguinte['nome'] }})</strong> será liberada em <strong>{{ $this->bloqueioFaseSeguinte['data_liberacao'] }}</strong>.
                                @elseif(($this->bloqueioFaseSeguinte['tipo'] ?? '') === 'encerrada')
                                    O prazo da próxima fase <strong>({{ $this->bloqueioFaseSeguinte['nome'] }})</strong> foi encerrado em <strong>{{ $this->bloqueioFaseSeguinte['data_encerramento'] }}</strong>.
                                @else
                                    As próximas etapas do processo seletivo serão liberadas em breve.
                                @endif
                                Assim que abrir, avisaremos pelo seu e-mail ou WhatsApp e você poderá continuar exatamente de onde parou informando seu CPF e Data de Nascimento.
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                            @if($inscricaoId)
                                <button type="button" wire:click="baixarFichaPdf" wire:loading.attr="disabled" class="w-full sm:w-auto bg-purpura-600 hover:bg-purpura-700 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition duration-200 inline-flex items-center justify-center gap-2 text-sm">
                                    <i class="ph-bold ph-file-pdf text-lg" wire:loading.remove wire:target="baixarFichaPdf"></i>
                                    <i class="ph-bold ph-spinner animate-spin text-lg" wire:loading wire:target="baixarFichaPdf"></i>
                                    <span>Baixar Comprovante (PDF)</span>
                                </button>
                            @endif

                            @if(!$this->bloqueioFaseAtual)
                                <button type="button" wire:click="revisarFaseAtual" class="w-full sm:w-auto bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-800 dark:text-gray-200 font-bold py-2.5 px-6 rounded-lg transition duration-200 inline-flex items-center justify-center gap-2 text-sm">
                                    <i class="ph-bold ph-pencil-simple text-base"></i>
                                    <span>Revisar ou atualizar dados</span>
                                </button>
                            @endif
                        </div>
                    </div>
                @elseif($etapaAtual <= $totalEtapas)
                    
                    @php
                        $totalExibido = $this->totalEtapasVisiveis;
                    @endphp

                    <div class="mb-8 progresso-container flex flex-col items-center sm:items-start">
                        <div class="inline-flex items-center gap-2 bg-white/80 dark:bg-gray-900/80 backdrop-blur-md border border-gray-200/50 dark:border-white/10 shadow-lg text-gray-800 dark:text-white px-4 py-1.5 rounded-full text-xs font-bold uppercase tracking-widest mb-3 transition-colors duration-300">
                            <i class="ph-bold ph-list-numbers text-purpura-600 dark:text-yellow-400"></i>
                            Passo {{ $etapaAtual }} de {{ $totalExibido }}
                        </div>
                        
                        <div class="flex gap-2 w-full bg-white/60 dark:bg-gray-900/40 p-1.5 rounded-full backdrop-blur-md border border-gray-200/50 dark:border-white/10 shadow-inner transition-colors duration-300">
                            @for($i = 1; $i <= $totalExibido; $i++)
                                <div class="h-2 rounded-full w-full transition-all duration-500 {{ $etapaAtual >= $i ? 'bg-purpura-600 shadow-[0_0_8px_rgba(147,51,234,0.5)] dark:bg-yellow-400 dark:shadow-[0_0_10px_rgba(250,204,21,0.6)]' : 'bg-gray-300/80 dark:bg-white/20' }}"></div>
                            @endfor
                        </div>
                    </div>
                    
                    <div class="{{ $cardClass }} rounded-xl p-4 sm:p-6 md:p-10 card-form overflow-hidden transition-all duration-300">
                        
                        @if($this->bloqueioFaseAtual)
                            <div class="mb-6 p-4 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl text-xs font-bold flex items-start gap-3 shadow-sm text-amber-900 dark:text-amber-300">
                                <i class="ph-fill ph-lock-key text-xl text-amber-600 shrink-0 mt-0.5"></i>
                                <div>
                                    <p class="text-sm font-extrabold mb-1">Acesso Temporariamente Restrito</p>
                                    <p class="font-medium leading-relaxed">
                                        @if(($this->bloqueioFaseAtual['tipo'] ?? '') === 'futura')
                                            Esta fase <strong>({{ $this->bloqueioFaseAtual['nome'] }})</strong>
                                            somente será liberada em <strong>{{ $this->bloqueioFaseAtual['data_liberacao'] }}</strong>.
                                        @elseif(($this->bloqueioFaseAtual['tipo'] ?? '') === 'encerrada')
                                            O prazo da fase <strong>({{ $this->bloqueioFaseAtual['nome'] }})</strong>
                                            foi encerrado em <strong>{{ $this->bloqueioFaseAtual['data_encerramento'] }}</strong>.
                                        @else
                                            Esta página ainda não foi liberada nas configurações de fases deste ciclo.
                                        @endif
                                        Os campos abaixo encontram-se em modo de visualização.
                                    </p>
                                </div>
                            </div>
                        @endif

                        <fieldset class="min-w-0 w-full max-w-full border-0 p-0 m-0 {{ $this->bloqueioFaseAtual ? 'opacity-75 pointer-events-none' : '' }}" @if($this->bloqueioFaseAtual) disabled @endif>
                            <div class="inscricao-grid grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-6 min-w-0">
                                @php
                                    $paginaFixos = (int) ($etapaCamposFixos ?? ($formSettings['fixed_fields_etapa'] ?? 1));
                                    $camposDaPaginaAtual = $camposDinamicos ? $camposDinamicos->where('etapa', $etapaAtual) : collect();
                                    $camposTopo = $camposDaPaginaAtual->filter(function($c) {
                                        $cfg = is_string($c->configuracoes) ? json_decode($c->configuracoes, true) : ($c->configuracoes ?? []);
                                        return !empty($cfg['exibir_no_topo']);
                                    });
                                    $camposRodape = $camposDaPaginaAtual->filter(function($c) {
                                        $cfg = is_string($c->configuracoes) ? json_decode($c->configuracoes, true) : ($c->configuracoes ?? []);
                                        return empty($cfg['exibir_no_topo']);
                                    });
                                @endphp

                                @if((int) $etapaAtual === 1 && $paginaFixos === 1)
                                    {{-- Caso 1: Todos os campos fixos estão na Página 1 --}}
                                    @if($camposTopo->count() > 0)
                                        <div class="col-span-12 mb-2 border-b border-gray-200 dark:border-gray-800 pb-2">
                                            <h4 class="text-xl font-bold {{ $textoForm }}">Informações Preliminares</h4>
                                        </div>
                                        @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposTopo])
                                    @endif

                                    @include('livewire.website.partials.campos-fixos-inscricao', ['modoRenderizacaoFixos' => 'completo'])

                                    @if($camposRodape->count() > 0)
                                        <div class="col-span-12 mt-6 pt-4 border-t border-gray-200 dark:border-gray-800 mb-2 border-b pb-2">
                                            <h4 class="text-xl font-bold {{ $textoForm }}">Informações Adicionais</h4>
                                        </div>
                                        @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposRodape])
                                    @endif

                                @elseif((int) $etapaAtual === 1 && $paginaFixos > 1)
                                    {{-- Caso 2: Página 1 exibe SEMPRE Nome, CPF e Nascimento; conjuntos móveis estão em outra página --}}
                                    @if($camposTopo->count() > 0)
                                        <div class="col-span-12 mb-2 border-b border-gray-200 dark:border-gray-800 pb-2">
                                            <h4 class="text-xl font-bold {{ $textoForm }}">Informações Preliminares</h4>
                                        </div>
                                        @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposTopo])
                                    @endif

                                    @include('livewire.website.partials.campos-fixos-inscricao', ['modoRenderizacaoFixos' => 'identificacao_etapa_1'])

                                    @if($camposRodape->count() > 0)
                                        <div class="col-span-12 mt-6 pt-4 border-t border-gray-200 dark:border-gray-800 mb-2 border-b pb-2">
                                            <h4 class="text-xl font-bold {{ $textoForm }}">Informações Adicionais</h4>
                                        </div>
                                        @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposRodape])
                                    @endif

                                @elseif((int) $etapaAtual === $paginaFixos && $paginaFixos > 1)
                                    {{-- Caso 3: Página escolhida para receber os conjuntos de campos fixos móveis --}}
                                    @if($camposTopo->count() > 0)
                                        <div class="col-span-12 mb-2 border-b border-gray-200 dark:border-gray-800 pb-2">
                                            <h4 class="text-xl font-bold {{ $textoForm }}">Informações Preliminares</h4>
                                        </div>
                                        @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposTopo])
                                    @endif

                                    @include('livewire.website.partials.campos-fixos-inscricao', ['modoRenderizacaoFixos' => 'complementares_moveis'])

                                    @if($camposRodape->count() > 0)
                                        <div class="col-span-12 mt-6 pt-4 border-t border-gray-200 dark:border-gray-800 mb-2 border-b pb-2">
                                            <h4 class="text-xl font-bold {{ $textoForm }}">Informações Adicionais</h4>
                                        </div>
                                        @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposRodape])
                                    @endif

                                @elseif($camposDaPaginaAtual->count() > 0)
                                    <div class="col-span-12 mb-2 border-b border-gray-200 dark:border-gray-800 pb-2">
                                        <h4 class="text-xl font-bold {{ $textoForm }}">Informações Complementares</h4>
                                    </div>
                                    @include('livewire.website.partials.render-dinamico', ['camposVigentes' => $camposDaPaginaAtual])
                                @endif
                                
                                @if($etapaAtual === $totalEtapas)
                                    <div class="col-span-12 mt-6 pt-4 border-t border-gray-200 dark:border-gray-800">
                                        <h4 class="text-xl font-bold {{ $textoForm }} mb-4">Informações Finais</h4>
                                        <div class="p-4 bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-md">
                                            <div class="flex items-start">
                                                <div class="flex items-center h-5">
                                                    <input wire:model.live="autorizacao_uso_infos" id="checkTermos" type="checkbox" class="focus:ring-purpura-500 h-4 w-4 text-purpura-600 border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded">
                                                </div>
                                                <div class="ml-3 text-sm">
                                                    <label for="checkTermos" class="font-bold text-gray-800 dark:text-gray-200 text-xs uppercase cursor-pointer">
                                                        Autorizo uso das informações para fins educacionais e de empregabilidade, conforme política de privacidade.
                                                    </label>
                                                    @error('autorizacao_uso_infos') <p class="text-red-500 dark:text-red-400 text-xs mt-1 font-bold">{{ $message }}</p> @enderror
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </fieldset>
                        
                        <div class="flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-4 mt-8 pt-6 border-t border-gray-200 dark:border-gray-800">
                            @if($etapaAtual > 1)
                                <button type="button" wire:click="voltarEtapa" wire:loading.attr="disabled" wire:target="avancarEtapa, voltarEtapa, concluirFaseAtualEAguardar, uploads" class="border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 font-bold py-2 px-6 rounded-md transition duration-200 disabled:opacity-50">Voltar</button>
                            @else
                                <div></div>
                            @endif
                            
                            @if($this->bloqueioFaseAtual)
                                <div></div>
                            @elseif($this->bloqueioFaseSeguinte)
                                <div class="flex flex-col sm:items-end gap-3 w-full sm:w-auto">
                                    <button type="button"
                                            wire:click="concluirFaseAtualEAguardar"
                                            wire:loading.attr="disabled"
                                            wire:target="concluirFaseAtualEAguardar, uploads"
                                            class="text-white transition-colors rounded-lg shadow-sm bg-purpura-600 hover:bg-purpura-700 font-bold py-2.5 px-6 flex items-center justify-center gap-2 disabled:opacity-50">
                                        <i class="ph-bold ph-floppy-disk text-base"></i>
                                        <span wire:loading.remove wire:target="concluirFaseAtualEAguardar, uploads">
                                            {{ $faseAtualConcluidaAguardando ? 'Atualizar Dados desta Fase' : 'Tenho Interesse' }}
                                        </span>
                                        <span wire:loading wire:target="concluirFaseAtualEAguardar, uploads">Salvando...</span>
                                    </button>

                                    <div class="px-4 py-3 {{ $faseAtualConcluidaAguardando ? 'bg-emerald-50 border-emerald-200 text-emerald-900 dark:bg-emerald-900/30 dark:border-emerald-800 dark:text-emerald-200' : 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-900/30 dark:border-amber-800 dark:text-amber-300' }} border rounded-lg text-xs font-bold flex items-start gap-2.5 shadow-sm max-w-xl">
                                        <i class="ph-fill {{ $faseAtualConcluidaAguardando ? 'ph-check-circle text-emerald-600' : 'ph-lock-key text-amber-500' }} text-lg shrink-0 mt-0.5"></i>
                                        <div class="leading-relaxed">
                                            @if($faseAtualConcluidaAguardando)
                                                <span class="block font-extrabold">Etapa validada e guardada com segurança!</span>
                                            @endif
                                            <span>
                                                @if(($this->bloqueioFaseSeguinte['tipo'] ?? '') === 'futura')
                                                    A fase seguinte <strong>({{ $this->bloqueioFaseSeguinte['nome'] }})</strong>
                                                    será liberada em <strong>{{ $this->bloqueioFaseSeguinte['data_liberacao'] }}</strong>.
                                                @elseif(($this->bloqueioFaseSeguinte['tipo'] ?? '') === 'encerrada')
                                                    O prazo da fase seguinte <strong>({{ $this->bloqueioFaseSeguinte['nome'] }})</strong>
                                                    foi encerrado em <strong>{{ $this->bloqueioFaseSeguinte['data_encerramento'] }}</strong>.
                                                @else
                                                    As próximas páginas deste formulário ainda não foram liberadas.
                                                @endif
                                                Você poderá continuar de qualquer dispositivo (computador ou celular) informando seu CPF e Data de Nascimento ou através do link que enviaremos no seu e-mail/WhatsApp.
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <button type="button" wire:click="avancarEtapa" wire:loading.attr="disabled" wire:target="avancarEtapa, uploads" class="text-white transition-colors rounded-lg shadow-sm bg-purpura-600 hover:bg-purpura-700 font-bold py-2.5 px-6 flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span wire:loading.remove wire:target="avancarEtapa, uploads">
                                        @if(($isPreview || $isTeste) && $etapaAtual === $totalEtapas)
                                            Finalizar Simulação
                                        @else
                                            {{ $etapaAtual === $totalEtapas ? 'Finalizar Inscrição' : 'Próximo Passo' }}
                                        @endif
                                    </span>
                                    <span wire:loading wire:target="uploads" class="inline-flex items-center gap-2">
                                        <i class="ph-bold ph-spinner animate-spin"></i> A carregar anexo(s)...
                                    </span>
                                    <span wire:loading wire:target="avancarEtapa" class="inline-flex items-center gap-2">
                                        <i class="ph-bold ph-spinner animate-spin"></i> A processar...
                                    </span>
                                </button>
                            @endif
                        </div>
                    </div>
                @endif
                
                @if($etapaAtual === 99)
                <div class="{{ $cardClass }} text-center p-8 md:p-12 rounded-xl border-t-4 border-green-500 mt-10">
                    <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-green-100 text-green-600 mb-4 shadow-sm">
                        <i class="ph-bold ph-check text-3xl"></i>
                    </div>
                    <h2 class="text-3xl font-extrabold {{ $textoForm }} mb-4">Inscrição Concluída!</h2>
                    <p class="text-gray-700 dark:text-gray-300 mb-8 leading-relaxed font-medium">
                        Olá! Recebemos a sua inscrição!<br>
                        Fique de olho em nossas redes sociais, em breve divulgaremos a lista de selecionados.<br>
                        Qualquer dúvida, acione nossa Central de Atendimento. Desejamos muito sucesso!
                    </p>
                    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                        <button type="button" wire:click="baixarFichaPdf" wire:loading.attr="disabled" class="bg-purpura-600 hover:bg-purpura-700 text-white font-bold py-3 px-6 rounded-lg shadow-md transition duration-200 inline-flex items-center gap-2">
                            <i class="ph-bold ph-file-pdf text-lg" wire:loading.remove wire:target="baixarFichaPdf"></i>
                            <i class="ph-bold ph-spinner animate-spin text-lg" wire:loading wire:target="baixarFichaPdf"></i>
                            <span>Baixar Ficha de Inscrição (PDF)</span>
                        </button>
                        @if(!($isEmbed ?? false))
                            <button type="button" onclick="window.location.reload()" class="bg-gray-900 dark:bg-white dark:text-gray-900 hover:bg-black dark:hover:bg-gray-200 text-white font-bold py-3 px-8 rounded-lg shadow-md transition duration-200">
                                Voltar ao Início
                            </button>
                        @endif
                    </div>
                </div>
                @endif

                @if($etapaAtual === 100)
                <div class="{{ $cardClass }} text-center p-8 md:p-12 rounded-xl border-t-4 border-yellow-500 mt-10">
                    <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-yellow-100 text-yellow-600 mb-4 shadow-sm">
                        <i class="ph-fill ph-warning-circle text-3xl"></i>
                    </div>
                    <h2 class="text-3xl font-extrabold {{ $textoForm }} mb-4">Inscrição na Lista de Espera!</h2>
                    <p class="text-gray-700 dark:text-gray-300 mb-8 leading-relaxed font-medium">
                        Seus dados foram salvos no banco de dados. Enviaremos uma notificação assim que novas vagas forem abertas para o seu perfil e localidade.
                    </p>
                    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                        <button type="button" wire:click="baixarFichaPdf" wire:loading.attr="disabled" class="bg-purpura-600 hover:bg-purpura-700 text-white font-bold py-3 px-6 rounded-lg shadow-md transition duration-200 inline-flex items-center gap-2">
                            <i class="ph-bold ph-file-pdf text-lg" wire:loading.remove wire:target="baixarFichaPdf"></i>
                            <i class="ph-bold ph-spinner animate-spin text-lg" wire:loading wire:target="baixarFichaPdf"></i>
                            <span>Baixar Comprovante (PDF)</span>
                        </button>
                        <button type="button" onclick="window.location.reload()" class="bg-gray-900 dark:bg-white dark:text-gray-900 hover:bg-black dark:hover:bg-gray-200 text-white font-bold py-3 px-8 rounded-lg shadow-md transition duration-200">
                            Voltar ao Início
                        </button>
                    </div>
                </div>
                @endif
                
            @else
                <div class="{{ $cardClass }} rounded-xl border-t-4 border-red-500 p-8 md:p-12 text-center mt-10">
                    <div class="inline-flex items-center justify-center w-20 h-20 rounded-full bg-red-50 text-red-500 mb-6 shadow-sm">
                        <i class="ph-fill ph-x-circle text-4xl"></i>
                    </div>
                    
                    <h2 class="text-3xl font-extrabold {{ $textoForm }} mb-4">Inscrições Fechadas</h2>
                    <p class="text-gray-700 dark:text-gray-300 mb-8 leading-relaxed text-lg font-medium">
                        No momento, não temos nenhum processo seletivo com inscrições abertas.<br>
                        Fique de olho em nossas redes sociais para não perder as próximas datas!
                    </p>
                    @if(!$isEmbed)
                        <a href="/" class="js-embed-hide inline-block bg-purpura-600 hover:bg-purpura-700 text-white font-bold py-3 px-8 rounded-lg transition duration-200 shadow-sm">
                            Voltar ao Início
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- MODAL EXIT-INTENT: RETENÇÃO E MOTIVO DE ABANDONO DO FORMULÁRIO --}}
    <template x-teleport="body">
        <div x-show="modalAbandonoAberto"
             x-cloak
             @keydown.escape.window="modalAbandonoAberto = false"
             class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/50 p-4 font-sans overflow-y-auto"
             role="dialog"
             aria-modal="true">
            
            <div @click.away="modalAbandonoAberto = false"
                 class="bg-white dark:bg-gray-900 w-full max-w-md rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden max-h-[90vh] flex flex-col">
                
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Antes de sair</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Falta pouco para concluir sua inscrição.</p>
                    </div>
                    <button type="button" @click="modalAbandonoAberto = false" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 p-1 rounded transition" aria-label="Fechar">
                        <i class="ph ph-x text-base"></i>
                    </button>
                </div>

                <div class="p-5 space-y-4 overflow-y-auto">
                    @if($abandonoRegistradoSucesso)
                        <div class="p-4 rounded-md bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 space-y-2">
                            <h4 class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $abandono_opcao === 'preencher_depois' ? 'Progresso salvo' : 'Resposta registrada' }}
                            </h4>
                            <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                                {{ $abandono_opcao === 'preencher_depois'
                                    ? 'As informações preenchidas até aqui foram salvas para você continuar depois.'
                                    : 'Obrigado pelo retorno. Sua resposta foi registrada.' }}
                            </p>
                            <div class="pt-2">
                                <button type="button"
                                        @click="modalAbandonoAberto = false; $wire.set('abandonoRegistradoSucesso', false)"
                                        class="w-full sm:w-auto px-4 py-2 bg-purpura-600 hover:bg-purpura-700 text-white text-xs font-semibold rounded-md transition">
                                    Voltar ao formulário
                                </button>
                            </div>
                        </div>
                    @else
                        <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                            Notamos que você está saindo da página. Se não puder finalizar agora, informe rapidamente o motivo:
                        </p>

                        <div class="space-y-2">
                            <label class="flex items-start gap-3 p-3 rounded-md border cursor-pointer transition {{ $abandono_opcao === 'preencher_depois' ? 'border-gray-900 dark:border-gray-300 bg-gray-50 dark:bg-gray-800' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800' }}">
                                <input type="radio" wire:model.live="abandono_opcao" value="preencher_depois" class="mt-0.5 text-purpura-600 focus:ring-purpura-500 border-gray-300">
                                <div class="text-xs">
                                    <span class="font-semibold text-gray-900 dark:text-white block">Irei preencher depois</span>
                                    <span class="text-gray-500 dark:text-gray-400">Manter o rascunho atual salvo para retomar em outro momento.</span>
                                </div>
                            </label>

                            <label class="flex items-start gap-3 p-3 rounded-md border cursor-pointer transition {{ $abandono_opcao === 'desisti' ? 'border-gray-900 dark:border-gray-300 bg-gray-50 dark:bg-gray-800' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800' }}">
                                <input type="radio" wire:model.live="abandono_opcao" value="desisti" class="mt-0.5 text-purpura-600 focus:ring-purpura-500 border-gray-300">
                                <div class="text-xs">
                                    <span class="font-semibold text-gray-900 dark:text-white block">Desisti</span>
                                    <span class="text-gray-500 dark:text-gray-400">Não pretendo dar continuidade a esta inscrição.</span>
                                </div>
                            </label>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Comentário ou motivo (opcional)
                            </label>
                            <textarea wire:model="abandono_observacao"
                                      rows="3"
                                      placeholder="Descreva brevemente caso tenha tido alguma dúvida ou dificuldade..."
                                      class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs p-2.5 focus:ring-1 focus:ring-purpura-500 focus:border-purpura-500"></textarea>
                            @error('abandono_observacao') <span class="text-xs text-red-600 block mt-1">{{ $message }}</span> @enderror
                        </div>

                        <div class="pt-3 border-t border-gray-200 dark:border-gray-800 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2">
                            <button type="button"
                                    wire:click="registrarMotivoAbandono"
                                    wire:loading.attr="disabled"
                                    class="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 text-xs font-medium text-gray-700 dark:text-gray-200 transition">
                                Registrar motivo
                            </button>
                            <button type="button"
                                    @click="modalAbandonoAberto = false"
                                    class="px-4 py-2 rounded-md bg-purpura-600 hover:bg-purpura-700 text-white text-xs font-semibold transition">
                                Continuar preenchimento
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>