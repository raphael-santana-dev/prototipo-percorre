<aside class="w-80 xl:w-96 bg-white dark:bg-gray-900 border-l border-gray-200 dark:border-gray-800 flex flex-col shrink-0 h-full overflow-hidden relative z-20">

    {{-- ESTADO DE MULTI-SELEÇÃO EM LOTE (INSTANTÂNEO VIA ALPINE) --}}
    <div x-show="camposSelecionados.length > 1"
         x-cloak
         class="flex-1 flex flex-col items-center justify-center p-8 text-center">
        <span class="px-2.5 py-1 rounded bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-xs font-semibold mb-2">
            <span x-text="camposSelecionados.length"></span> Inputs Selecionados
        </span>
        <h4 class="text-sm font-bold text-gray-900 dark:text-white">Modo de Movimentação em Lote</h4>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1.5 leading-relaxed">
            Utilize a barra superior escura para mover ou excluir os itens selecionados em bloco.
        </p>
        <button type="button" @click="limparSelecaoLocal()" class="mt-4 btn btn--secondary btn--small">
            Desmarcar Todos
        </button>
    </div>

    <div x-show="camposSelecionados.length <= 1" class="flex-1 flex flex-col h-full overflow-hidden">
        @if($painelCampoAtivo || $campoId)
            <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between shrink-0">
                <span class="text-xs font-semibold text-gray-800 dark:text-gray-200">
                    {{ $campoId ? 'Editar Input' : 'Novo Input' }}
                </span>
                <div class="flex items-center gap-2">
                    @if($campoId)
                        <span class="bg-gray-100 text-gray-700 text-[10px] font-semibold px-2 py-0.5 rounded border border-gray-200">Em Edição</span>
                    @endif
                    <button type="button" wire:click="cancelarEdicao" class="text-gray-400 hover:text-gray-700 p-1 rounded transition" title="Fechar">
                        <i class="ph ph-x text-sm"></i>
                    </button>
                </div>
            </div>

            <form wire:submit.prevent="salvar" class="flex-1 flex flex-col overflow-hidden">
                <div class="p-4 overflow-y-auto flex-1 custom-scrollbar space-y-4">

                    {{-- PÁGINA E ORDEM --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Página (Fase) e Posição</label>
                        <div class="grid grid-cols-2 gap-2">
                            <select wire:model.live="etapa" class="w-full text-xs">
                                @foreach($etapasDisponiveis as $et)
                                    <option value="{{ $et->numero }}">{{ $et->nome }}</option>
                                @endforeach
                            </select>
                            <input type="number" wire:model="ordem" min="1" max="{{ $this->limiteOrdem }}" class="w-full text-xs text-center">
                        </div>
                        @error('ordem') <span class="text-xs text-red-600 mt-1 block">{{ $message }}</span> @enderror

                        @if((int) $etapa === (int) ($formSettings['fixed_fields_etapa'] ?? 1) && $contextoTipo === 'ciclo')
                            <label class="flex items-center gap-2 p-2.5 mt-2 border border-gray-200 rounded-lg cursor-pointer bg-gray-50">
                                <input type="checkbox" wire:model="configuracoes.exibir_no_topo">
                                <div class="flex flex-col">
                                    <span class="text-xs text-gray-900 font-semibold">Exibir no Topo da Página #{{ $etapa }}</span>
                                    <span class="text-[10px] text-gray-500">Antes dos campos fixos.</span>
                                </div>
                            </label>
                        @endif
                    </div>

                    {{-- TÍTULO / LABEL COM EDITOR QUILL (ZERO REQUISIÇÕES POR TECLA) --}}
                    @if(!in_array($tipo, ['divider', 'spacer'], true))
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                {{ in_array($tipo, ['html', 'media'], true) ? 'Conteúdo Principal (Texto/Título)' : ($tipo === 'link' ? 'Texto de Exibição do Link / Botão' : 'Título da Pergunta') }} <span class="text-red-500">*</span>
                            </label>
                            <div class="builder-quill"
                                 wire:ignore
                                 x-data="{
                                    val: $wire.entangle('label'),
                                    quill: null,
                                    interno: false,
                                    syncHandler: null,
                                    slugificar(texto) {
                                        return (texto || '')
                                            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                                            .toLowerCase()
                                            .replace(/[^a-z0-9]+/g, '_')
                                            .replace(/^_+|_+$/g, '')
                                            .slice(0, 50);
                                    },
                                    init() {
                                        this.quill = new Quill(this.$refs.editorLabel, {
                                            theme: 'snow',
                                            placeholder: 'Digite e formate o texto...',
                                            modules: {
                                                toolbar: [
                                                    ['bold', 'italic', 'underline', 'strike'],
                                                    [{ 'size': ['small', false, 'large', 'huge'] }],
                                                    [{ 'color': [] }, { 'background': [] }],
                                                    ['clean']
                                                ]
                                            }
                                        });
                                        this.quill.root.innerHTML = this.val || '';

                                        this.quill.on('text-change', () => {
                                            this.interno = true;
                                            const html = this.quill.root.innerHTML;
                                            this.val = (html === '<p><br></p>' || html === '<p></p>') ? '' : html;

                                            const tiposUi = ['html', 'divider', 'media', 'social', 'spacer', 'link'];
                                            if (!$wire.campoId && !tiposUi.includes($wire.tipo)) {
                                                const textoPuro = (this.quill.getText() || '').trim();
                                                const slug = this.slugificar(textoPuro);
                                                if (slug) {
                                                    $wire.set('name', slug, false);
                                                }
                                            }
                                            setTimeout(() => { this.interno = false; }, 0);
                                        });

                                        this.$watch('val', (novoVal) => {
                                            if (!this.interno && this.quill && this.quill.root.innerHTML !== (novoVal || '')) {
                                                this.quill.root.innerHTML = novoVal || '';
                                            }
                                        });

                                        this.syncHandler = () => {
                                            setTimeout(() => {
                                                if (this.quill && this.quill.root.innerHTML !== (this.val || '')) {
                                                    this.quill.root.innerHTML = this.val || '';
                                                }
                                            }, 40);
                                        };
                                        window.addEventListener('sincronizar-quill-builder', this.syncHandler);
                                    },
                                    destroy() {
                                        if (this.syncHandler) {
                                            window.removeEventListener('sincronizar-quill-builder', this.syncHandler);
                                        }
                                    }
                                 }">
                                <div x-ref="editorLabel"></div>
                            </div>
                        </div>
                    @endif

                    {{-- ID E LARGURA --}}
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">ID no Banco <span class="text-red-500">*</span></label>
                            <input type="text" wire:model="name" class="w-full text-xs font-mono bg-gray-50">
                            @error('name') <span class="text-[11px] text-red-600 mt-0.5 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Largura na Grelha</label>
                            <select wire:model="largura" class="w-full text-xs">
                                <option value="12">100% (12/12)</option>
                                <option value="9">75% (9/12)</option>
                                <option value="8">66% (8/12)</option>
                                <option value="6">50% (6/12)</option>
                                <option value="4">33% (4/12)</option>
                                <option value="3">25% (3/12)</option>
                                <option value="2">16% (2/12)</option>
                                <option value="1">8% (1/12)</option>
                                <option value="0">Ocupar Restante</option>
                            </select>
                        </div>
                    </div>

                    {{-- DATA DE NASCIMENTO (CALCULAR IDADE) --}}
                    @if($tipo === 'text' && $subtipo === 'date')
                        <label class="flex items-start gap-2.5 p-3 bg-gray-50 border border-gray-200 rounded-lg cursor-pointer">
                            <input type="checkbox" wire:model="configuracoes.calcular_idade" class="mt-0.5">
                            <div class="text-xs">
                                <span class="font-semibold text-gray-900 block">Data de Nascimento (Calcular Idade)</span>
                                <span class="text-[11px] text-gray-500">Calcula e exibe automaticamente a idade em anos ao preencher esta data.</span>
                            </div>
                        </label>
                    @endif

                    {{-- DICAS E ORIENTAÇÕES (100% ALPINE 0ms + QUILL DEFERRED) --}}
                    @if(!in_array($tipo, ['divider', 'spacer'], true))
                        <div x-data="{
                                dicaModo: $wire.entangle('configuracoes.dica_modo'),
                                dica1Tipo: $wire.entangle('configuracoes.dica_1_tipo'),
                                dica2Tipo: $wire.entangle('configuracoes.dica_2_tipo'),
                                aoMudarModo() {
                                    if (this.dicaModo === 'legenda') {
                                        this.dica1Tipo = 'legenda';
                                    } else if (this.dicaModo === 'tooltip') {
                                        this.dica1Tipo = 'tooltip';
                                    } else if (this.dicaModo === 'ambos') {
                                        this.dica1Tipo = this.dica1Tipo || 'legenda';
                                        this.dica2Tipo = (this.dica1Tipo === 'legenda') ? 'tooltip' : 'legenda';
                                    }
                                },
                                aoMudarTipo1() {
                                    if (this.dicaModo === 'ambos') {
                                        this.dica2Tipo = (this.dica1Tipo === 'legenda') ? 'tooltip' : 'legenda';
                                    }
                                },
                                aoMudarTipo2() {
                                    if (this.dicaModo === 'ambos') {
                                        this.dica1Tipo = (this.dica2Tipo === 'legenda') ? 'tooltip' : 'legenda';
                                    }
                                }
                             }"
                             class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-800 mb-1">Dicas e Orientações</label>
                                <select x-model="dicaModo" @change="aoMudarModo()" class="w-full text-xs">
                                    <option value="nenhum">Sem dica / orientação</option>
                                    <option value="legenda">Abaixo do input (Legenda)</option>
                                    <option value="tooltip">Ícone ao lado do título (Tooltip)</option>
                                    <option value="ambos">Ambos (Legenda + Tooltip)</option>
                                </select>
                            </div>

                            <div x-show="dicaModo && dicaModo !== 'nenhum'" x-cloak class="space-y-3">
                                <div class="p-2.5 bg-white border border-gray-200 rounded-lg space-y-2">
                                    <span class="text-[11px] font-semibold text-gray-700 block"
                                          x-text="dicaModo === 'ambos' ? '1ª Dica / Orientação' : 'Texto da Dica / Orientação'"></span>

                                    <select x-show="dicaModo === 'ambos'" x-cloak x-model="dica1Tipo" @change="aoMudarTipo1()" class="w-full text-xs">
                                        <option value="legenda">Legenda (Abaixo do Input)</option>
                                        <option value="tooltip">Tooltip (Ícone Interativo)</option>
                                    </select>

                                    <select x-show="dicaModo === 'tooltip' || (dicaModo === 'ambos' && dica1Tipo === 'tooltip')"
                                            x-cloak
                                            wire:model="configuracoes.dica_1_trigger"
                                            class="w-full text-xs">
                                        <option value="hover">Acionar ao passar o mouse (Hover)</option>
                                        <option value="click">Acionar ao clicar no ícone (Click)</option>
                                    </select>

                                    <div class="builder-quill"
                                         wire:ignore
                                         x-data="{
                                            val: $wire.entangle('configuracoes.dica_1_texto'),
                                            quill: null,
                                            interno: false,
                                            syncHandler: null,
                                            init() {
                                                this.quill = new Quill(this.$refs.editorDica1, {
                                                    theme: 'snow',
                                                    placeholder: 'Escreva a orientação aqui...',
                                                    modules: { toolbar: [['bold', 'italic', 'underline'], [{ 'color': [] }], ['clean']] }
                                                });
                                                this.quill.root.innerHTML = this.val || '';
                                                this.quill.on('text-change', () => {
                                                    this.interno = true;
                                                    const html = this.quill.root.innerHTML;
                                                    this.val = (html === '<p><br></p>' || html === '<p></p>') ? '' : html;
                                                    setTimeout(() => { this.interno = false; }, 0);
                                                });
                                                this.$watch('val', (novoVal) => {
                                                    if (!this.interno && this.quill && this.quill.root.innerHTML !== (novoVal || '')) {
                                                        this.quill.root.innerHTML = novoVal || '';
                                                    }
                                                });
                                                this.syncHandler = () => {
                                                    setTimeout(() => {
                                                        if (this.quill && this.quill.root.innerHTML !== (this.val || '')) {
                                                            this.quill.root.innerHTML = this.val || '';
                                                        }
                                                    }, 40);
                                                };
                                                window.addEventListener('sincronizar-quill-builder', this.syncHandler);
                                            },
                                            destroy() {
                                                if (this.syncHandler) window.removeEventListener('sincronizar-quill-builder', this.syncHandler);
                                            }
                                         }">
                                        <div x-ref="editorDica1"></div>
                                    </div>
                                </div>

                                <div x-show="dicaModo === 'ambos'" x-cloak class="p-2.5 bg-white border border-gray-200 rounded-lg space-y-2">
                                    <span class="text-[11px] font-semibold text-gray-700 block">2ª Dica / Orientação</span>
                                    <select x-model="dica2Tipo" @change="aoMudarTipo2()" class="w-full text-xs">
                                        <option value="tooltip">Tooltip (Ícone Interativo)</option>
                                        <option value="legenda">Legenda (Abaixo do Input)</option>
                                    </select>

                                    <select x-show="dica2Tipo === 'tooltip'" x-cloak wire:model="configuracoes.dica_2_trigger" class="w-full text-xs">
                                        <option value="hover">Acionar ao passar o mouse (Hover)</option>
                                        <option value="click">Acionar ao clicar no ícone (Click)</option>
                                    </select>

                                    <div class="builder-quill"
                                         wire:ignore
                                         x-data="{
                                            val: $wire.entangle('configuracoes.dica_2_texto'),
                                            quill: null,
                                            interno: false,
                                            syncHandler: null,
                                            init() {
                                                this.quill = new Quill(this.$refs.editorDica2, {
                                                    theme: 'snow',
                                                    placeholder: 'Escreva a segunda orientação...',
                                                    modules: { toolbar: [['bold', 'italic', 'underline'], [{ 'color': [] }], ['clean']] }
                                                });
                                                this.quill.root.innerHTML = this.val || '';
                                                this.quill.on('text-change', () => {
                                                    this.interno = true;
                                                    const html = this.quill.root.innerHTML;
                                                    this.val = (html === '<p><br></p>' || html === '<p></p>') ? '' : html;
                                                    setTimeout(() => { this.interno = false; }, 0);
                                                });
                                                this.$watch('val', (novoVal) => {
                                                    if (!this.interno && this.quill && this.quill.root.innerHTML !== (novoVal || '')) {
                                                        this.quill.root.innerHTML = novoVal || '';
                                                    }
                                                });
                                                this.syncHandler = () => {
                                                    setTimeout(() => {
                                                        if (this.quill && this.quill.root.innerHTML !== (this.val || '')) {
                                                            this.quill.root.innerHTML = this.val || '';
                                                        }
                                                    }, 40);
                                                };
                                                window.addEventListener('sincronizar-quill-builder', this.syncHandler);
                                            },
                                            destroy() {
                                                if (this.syncHandler) window.removeEventListener('sincronizar-quill-builder', this.syncHandler);
                                            }
                                         }">
                                        <div x-ref="editorDica2"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- CONFIGURAÇÕES POR TIPO --}}
                    @if($tipo === 'signature')
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2">
                            <label class="block text-xs font-medium text-gray-700">Quem irá assinar este campo?</label>
                            <select wire:model.live="configuracoes.tipo_assinante" class="w-full text-xs">
                                <option value="usuario">Assinatura do Utilizador ("Sua assinatura")</option>
                                <option value="responsavel">Assinatura do Responsável ("Assinatura do responsável")</option>
                            </select>
                        </div>
                    @endif

                    @if($tipo === 'link')
                        <div x-data="{ tipoDestino: $wire.entangle('configuracoes.tipo_destino') }"
                             class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Tipo de Destino</label>
                                <select x-model="tipoDestino" class="w-full text-xs">
                                    <option value="externo">Link Externo (URL Completa)</option>
                                    <option value="interno">Página ou Rota Interna do Sistema</option>
                                    <option value="arquivo">Arquivo Interno (Upload PDF, Word ou Excel)</option>
                                </select>
                            </div>

                            <div x-show="tipoDestino === 'arquivo'" x-cloak class="space-y-2.5">
                                <input type="file" wire:model="link_file_upload" accept=".pdf,.doc,.docx,.xls,.xlsx" class="block w-full text-xs text-gray-600">
                                <div wire:loading wire:target="link_file_upload" class="text-[11px] text-purpura-600 font-semibold">Carregando arquivo...</div>
                                @error('link_file_upload') <span class="text-xs text-red-600 block">{{ $message }}</span> @enderror

                                @if(!empty($configuracoes['arquivo_nome']) && !$link_file_upload)
                                    <div class="p-2 bg-white border border-gray-200 rounded flex items-center justify-between text-[11px]">
                                        <span class="font-medium text-gray-700 truncate">{{ $configuracoes['arquivo_nome'] }}</span>
                                        <span class="uppercase font-mono text-[10px] px-1.5 py-0.5 bg-gray-100 rounded">{{ $configuracoes['arquivo_extensao'] ?? '' }}</span>
                                    </div>
                                @endif

                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="configuracoes.abrir_preview">
                                    <span class="text-xs text-gray-700">Abrir pré-visualização no navegador</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="configuracoes.permitir_download">
                                    <span class="text-xs text-gray-700">Permitir download do arquivo</span>
                                </label>
                            </div>

                            <div x-show="tipoDestino !== 'arquivo'" x-cloak>
                                <input type="text"
                                       wire:model="configuracoes.url"
                                       :placeholder="tipoDestino === 'interno' ? '/portal' : 'https://exemplo.com.br'"
                                       class="w-full text-xs font-mono">
                                @error('configuracoes.url') <span class="text-xs text-red-600 block mt-1">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    @endif

                    @if($tipo === 'text' && $subtipo === 'cep')
                        <div x-data="{ viacepAtivo: $wire.entangle('configuracoes.viacep') }"
                             class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2.5">
                            <label class="flex items-start gap-2 cursor-pointer">
                                <input type="checkbox" x-model="viacepAtivo" class="mt-0.5">
                                <div class="text-xs">
                                    <span class="font-semibold text-gray-900 block">Consultar ViaCEP automaticamente?</span>
                                    <span class="text-[11px] text-gray-500">Preenche os campos de endereço ao digitar o CEP.</span>
                                </div>
                            </label>
                            @if(!$campoId)
                                <label x-show="viacepAtivo" x-cloak class="flex items-start gap-2 cursor-pointer pt-2 border-t border-gray-200">
                                    <input type="checkbox" wire:model="configuracoes.criar_campos_endereco" class="mt-0.5">
                                    <span class="text-xs text-gray-700 font-medium">Gerar campos de endereço (Logradouro, Nº, Complemento, Bairro, Cidade e UF)</span>
                                </label>
                            @endif
                        </div>
                    @endif

                    @if($tipo === 'text' && in_array($subtipo, ['text', 'number', 'cpf', 'cnpj', 'tel', 'email'], true))
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-3">
                            @if($subtipo === 'number')
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[11px] text-gray-600 mb-1">Valor Mínimo</label>
                                        <input type="number" wire:model="tamanho_min" class="w-full text-xs">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 mb-1">Valor Máximo</label>
                                        <input type="number" wire:model="tamanho_max" class="w-full text-xs">
                                    </div>
                                </div>
                            @else
                                <div>
                                    <label class="block text-[11px] text-gray-600 mb-1">Máscara (x-mask)</label>
                                    <input type="text" wire:model="regex_mascara" placeholder="Ex: 999.999.999-99" class="w-full text-xs font-mono">
                                </div>
                            @endif

                            @if(in_array($subtipo, ['cpf', 'email'], true))
                                <div class="border-t border-gray-200 pt-2.5 space-y-2">
                                    @if($subtipo === 'cpf')
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="checkbox" wire:model="configuracoes.validar_cpf">
                                            <span class="text-xs text-gray-800">Validar CPF (Cálculo Real)</span>
                                        </label>
                                    @endif
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" wire:model="configuracoes.unico">
                                        <span class="text-xs text-gray-800">Travar Resposta Única</span>
                                    </label>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if($tipo === 'file')
                        <div x-data="{
                                tipoArq: $wire.entangle('configuracoes.tipo_arquivo'),
                                extensoes: $wire.entangle('configuracoes.extensoes_permitidas'),
                                multi: $wire.entangle('configuracoes.aceita_multiplos'),
                                aoMudarTipo() {
                                    const mapa = {
                                        imagem: 'jpg, jpeg, png, webp, gif',
                                        video: 'mp4, mov, avi, webm, mkv',
                                        documento: 'pdf, doc, docx, xls, xlsx, txt',
                                        todos: 'pdf, docx, jpg, png, mp4'
                                    };
                                    if (mapa[this.tipoArq]) this.extensoes = mapa[this.tipoArq];
                                }
                             }"
                             class="p-3 bg-gray-50 rounded-lg border border-gray-200 space-y-2.5">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Categoria de Arquivos</label>
                                <select x-model="tipoArq" @change="aoMudarTipo()" class="w-full text-xs">
                                    <option value="todos">Todos os Tipos</option>
                                    <option value="imagem">Apenas Imagens</option>
                                    <option value="video">Apenas Vídeos</option>
                                    <option value="documento">Apenas Documentos</option>
                                    <option value="custom">Personalizado</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Extensões Permitidas</label>
                                <input type="text" x-model="extensoes" class="w-full text-xs font-mono">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Tamanho Máx (MB)</label>
                                    <input type="number" min="1" max="100" wire:model="configuracoes.max_size_mb" class="w-full text-xs">
                                </div>
                                <div x-show="multi" x-cloak>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Qtd. Máxima</label>
                                    <input type="number" min="2" max="20" wire:model="configuracoes.max_arquivos" class="w-full text-xs">
                                </div>
                            </div>
                            <label class="flex items-center gap-2 cursor-pointer pt-1">
                                <input type="checkbox" x-model="multi">
                                <span class="text-xs text-gray-700 font-medium">Permitir múltiplos arquivos?</span>
                            </label>
                        </div>
                    @endif

                    @if(in_array($tipo, ['select', 'radio', 'check'], true))
                        <div x-data="{ usarTabela: $wire.entangle('configuracoes.usar_fonte_tabela') }"
                             class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-3">
                            <label class="flex items-start gap-2 cursor-pointer">
                                <input type="checkbox" x-model="usarTabela" class="mt-0.5">
                                <div class="text-xs">
                                    <span class="font-semibold text-gray-900 block">Usar tabela do sistema como fonte</span>
                                    <span class="text-[11px] text-gray-500">Preenche as opções automaticamente a partir de um cadastro do banco.</span>
                                </div>
                            </label>

                            <div x-show="usarTabela" x-cloak>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Fonte de Dados (Tabela) <span class="text-red-500">*</span></label>
                                <select wire:model="configuracoes.fonte_tabela" class="w-full text-xs">
                                    <option value="">Selecione a tabela...</option>
                                    @foreach($this->fontesOpcoesTabela as $chaveFonte => $metaFonte)
                                        <option value="{{ $chaveFonte }}">{{ $metaFonte['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('configuracoes.fonte_tabela') <span class="text-[11px] text-red-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div x-show="!usarTabela" x-cloak>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Opções de Resposta (1 por linha)</label>
                                <textarea wire:model="opcoes" rows="4" placeholder="Sim&#10;Não" class="w-full text-xs"></textarea>
                            </div>

                            <label class="flex items-start gap-2 pt-2 border-t border-gray-200 cursor-pointer">
                                <input type="checkbox" wire:model="configuracoes.habilitar_outro" class="mt-0.5">
                                <div class="text-xs">
                                    <span class="font-semibold text-gray-900 block">Habilitar opção "Outro"</span>
                                    <span class="text-[11px] text-gray-500">Insere automaticamente a opção "Outro" e exibe um campo de texto livre ao selecioná-la.</span>
                                </div>
                            </label>

                            @if(in_array($tipo, ['radio', 'check'], true))
                                <div class="pt-2 border-t border-gray-200">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">Alinhamento</label>
                                    <select wire:model="configuracoes.layout_opcoes" class="w-full text-xs">
                                        <option value="horizontal">Horizontal (Lado a Lado)</option>
                                        <option value="vertical">Vertical (Lista)</option>
                                    </select>
                                </div>
                            @endif
                        </div>
                    @elseif($tipo === 'matriz')
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2.5">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Linhas (1 por linha)</label>
                                <textarea wire:model="matriz_linhas" rows="3" class="w-full text-xs"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Colunas (separadas por vírgula)</label>
                                <input type="text" wire:model="matriz_colunas" class="w-full text-xs">
                            </div>
                        </div>
                    @elseif($tipo === 'system')
                        @php
                            $qtdUniCfg = count($configuracoes['unidades_permitidas'] ?? []);
                            $qtdCurCfg = count($configuracoes['cursos_permitidos'] ?? []);
                            $qtdTurCfg = count($configuracoes['turnos_permitidos'] ?? []);
                        @endphp
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold text-gray-800">Opções Disponíveis</span>
                                @if($qtdUniCfg > 0 || $qtdCurCfg > 0 || $qtdTurCfg > 0)
                                    <button type="button" wire:click="limparRestricaoComboAcademico" class="text-[11px] font-medium text-red-600 hover:underline">
                                        Usar Todas
                                    </button>
                                @endif
                            </div>

                            @if($qtdUniCfg > 0 || $qtdCurCfg > 0 || $qtdTurCfg > 0)
                                <div class="flex flex-wrap gap-1.5 text-[10px] font-semibold">
                                    <span class="px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-700">{{ $qtdUniCfg }} Unidade(s)</span>
                                    <span class="px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-700">{{ $qtdCurCfg }} Curso(s)</span>
                                    <span class="px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-700">{{ $qtdTurCfg }} Turno(s)</span>
                                </div>
                            @endif

                            <button type="button" wire:click="abrirModalConfigCombo" class="btn btn--secondary btn--small w-full">
                                Configurar Unidades / Cursos / Turnos
                            </button>

                            @if(in_array($subtipo, ['unidade', 'combo_academico'], true))
                                <label class="flex items-center gap-2 cursor-pointer pt-1">
                                    <input type="checkbox" wire:model="configuracoes.filtrar_por_uf">
                                    <span class="text-xs text-gray-700">Filtrar Unidades pela UF do usuário</span>
                                </label>
                            @endif
                            @if(in_array($subtipo, ['curso', 'combo_academico'], true))
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="configuracoes.vincular_curso_unidade">
                                    <span class="text-xs text-gray-700">Relacionar Cursos à Unidade escolhida</span>
                                </label>
                            @endif
                            @if(in_array($subtipo, ['turno', 'combo_academico'], true))
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="configuracoes.vincular_turno_curso">
                                    <span class="text-xs text-gray-700">Vincular Turnos ao Curso escolhido</span>
                                </label>
                            @endif
                        </div>
                    @elseif($tipo === 'html')
                        <div x-data="{ htmlSub: $wire.entangle('subtipo') }"
                             class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2.5">
                            <label class="block text-xs font-medium text-gray-700">Estilo do Texto</label>
                            <select x-model="htmlSub" class="w-full text-xs">
                                <option value="h1">Título Grande (H1)</option>
                                <option value="h2">Título Médio (H2)</option>
                                <option value="h3">Título Pequeno (H3)</option>
                                <option value="p">Parágrafo Normal</option>
                                <option value="info_card">Caixa de Aviso (Azul)</option>
                            </select>
                            <div x-show="htmlSub === 'info_card'" x-cloak>
                                <label class="block text-[11px] font-medium text-gray-700 mb-1">Texto Adicional do Aviso</label>
                                <div class="builder-quill"
                                     wire:ignore
                                     x-data="{
                                        val: $wire.entangle('configuracoes.descricao'),
                                        quill: null,
                                        interno: false,
                                        syncHandler: null,
                                        init() {
                                            this.quill = new Quill(this.$refs.editorAvisoDesc, {
                                                theme: 'snow',
                                                placeholder: 'Texto complementar do aviso...',
                                                modules: { toolbar: [['bold', 'italic', 'underline'], ['clean']] }
                                            });
                                            this.quill.root.innerHTML = this.val || '';
                                            this.quill.on('text-change', () => {
                                                this.interno = true;
                                                const html = this.quill.root.innerHTML;
                                                this.val = (html === '<p><br></p>' || html === '<p></p>') ? '' : html;
                                                setTimeout(() => { this.interno = false; }, 0);
                                            });
                                            this.$watch('val', (novoVal) => {
                                                if (!this.interno && this.quill && this.quill.root.innerHTML !== (novoVal || '')) {
                                                    this.quill.root.innerHTML = novoVal || '';
                                                }
                                            });
                                            this.syncHandler = () => {
                                                setTimeout(() => {
                                                    if (this.quill && this.quill.root.innerHTML !== (this.val || '')) {
                                                        this.quill.root.innerHTML = this.val || '';
                                                    }
                                                }, 40);
                                            };
                                            window.addEventListener('sincronizar-quill-builder', this.syncHandler);
                                        },
                                        destroy() {
                                            if (this.syncHandler) window.removeEventListener('sincronizar-quill-builder', this.syncHandler);
                                        }
                                     }">
                                    <div x-ref="editorAvisoDesc"></div>
                                </div>
                            </div>
                        </div>
                    @elseif($tipo === 'media')
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2">
                            <select wire:model="subtipo" class="w-full text-xs">
                                <option value="image">Imagem Estática</option>
                                <option value="video">Vídeo Externo</option>
                            </select>
                            <input type="url" wire:model="configuracoes.url" placeholder="URL da Imagem ou YouTube" class="w-full text-xs">
                        </div>
                    @elseif($tipo === 'social')
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2">
                            <label class="block text-xs font-medium text-gray-700">Redes Solicitadas</label>
                            <div class="grid grid-cols-2 gap-1.5">
                                @foreach(['instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'vsco' => 'VSCO', 'linkedin' => 'LinkedIn'] as $k => $nomeRede)
                                    <label class="flex items-center gap-1.5 cursor-pointer bg-white p-2 rounded border border-gray-200 text-xs">
                                        <input type="checkbox" wire:model="configuracoes.redes_permitidas" value="{{ $k }}">
                                        <span>{{ $nomeRede }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @elseif($tipo === 'rating')
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Total de Estrelas</label>
                            <input type="number" wire:model="configuracoes.max_stars" min="3" max="10" placeholder="5" class="w-full text-xs">
                        </div>
                    @elseif($tipo === 'scale')
                        <div class="p-3 bg-gray-50 border border-gray-200 rounded-lg space-y-2">
                            <select wire:model="configuracoes.escala_maxima" class="w-full text-xs">
                                <option value="5">Escala de 0 a 5</option>
                                <option value="10">Escala de 0 a 10</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="text" wire:model="configuracoes.label_min" placeholder="Rótulo Mín (0)" class="w-full text-xs">
                                <input type="text" wire:model="configuracoes.label_max" placeholder="Rótulo Máx" class="w-full text-xs">
                            </div>
                        </div>
                    @endif

                    {{-- OBRIGATORIEDADE --}}
                    @if(!in_array($tipo, ['html', 'divider', 'media', 'social', 'spacer', 'link'], true))
                        <label class="flex items-center gap-2.5 p-2.5 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                            <input type="checkbox" wire:model="obrigatorio">
                            <div class="flex flex-col">
                                <span class="text-xs font-semibold text-gray-900">Campo Obrigatório</span>
                                <span class="text-[10px] text-gray-500">Impede o avanço sem preenchimento.</span>
                            </div>
                        </label>
                    @endif

                    {{-- CONDIÇÃO DE VISIBILIDADE --}}
                    <div class="p-3 border border-gray-200 rounded-lg space-y-3 bg-gray-50/60">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-gray-800">Condição de Visibilidade</span>
                            @if($modoCondicional !== 'nenhum')
                                <span class="px-2 py-0.5 text-[10px] font-medium rounded bg-gray-200 text-gray-800">
                                    {{ $modoCondicional === 'avancado' ? 'Avançado' : 'Simples' }}
                                </span>
                            @endif
                        </div>

                        <select wire:model.live="modoCondicional" class="w-full text-xs">
                            <option value="nenhum">Sempre visível (Sem condição)</option>
                            <option value="simples">Condição Simples (1 Campo)</option>
                            <option value="avancado">Condição Avançada (Múltiplos Grupos E / OU)</option>
                        </select>

                        @if($modoCondicional === 'simples')
                            <div x-data="{
                                    depDe: $wire.entangle('depende_de'),
                                    depOp: $wire.entangle('depende_operador')
                                 }"
                                 class="space-y-2 pt-2 border-t border-gray-200">
                                <select x-model="depDe" class="w-full text-xs">
                                    <option value="">Selecione o campo gatilho...</option>
                                    @foreach($this->camposDisponiveisParaCondicao as $cKey => $cLabel)
                                        <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                    @endforeach
                                </select>

                                <div x-show="Boolean(depDe)" x-cloak class="space-y-2">
                                    <select x-model="depOp" class="w-full text-xs">
                                        @foreach($this->operadoresCondicionais as $opKey => $opNome)
                                            <option value="{{ $opKey }}">{{ $opNome }}</option>
                                        @endforeach
                                    </select>

                                    <div x-show="depOp !== 'empty' && depOp !== 'not_empty'" x-cloak>
                                        <div x-show="depOp === 'between'" x-cloak class="grid grid-cols-2 gap-2">
                                            <input type="text" wire:model="depende_valor" placeholder="Mínimo" class="w-full text-xs">
                                            <input type="text" wire:model="depende_valor_max" placeholder="Máximo" class="w-full text-xs">
                                        </div>
                                        <div x-show="depOp !== 'between'" x-cloak>
                                            <input type="text" wire:model="depende_valor" placeholder="Valor esperado..." class="w-full text-xs">
                                        </div>
                                    </div>
                                </div>
                            </div>

                        @elseif($modoCondicional === 'avancado')
                            @php $diagPainel = $this->diagnosticoSimulacaoCondicional; @endphp
                            <div class="space-y-2 pt-2 border-t border-gray-200">
                                <div class="p-2 bg-white rounded border border-gray-200 font-mono text-[11px] text-gray-600 break-words">
                                    {{ $diagPainel['expressao_humana'] }}
                                </div>
                                <button type="button" wire:click="abrirModalCondicoesAvancadas" class="btn btn--secondary btn--small w-full">
                                    Abrir Construtor de Condições ({{ count($gruposCondicionais) }} grupo/s)
                                </button>
                            </div>
                        @endif
                    </div>

                </div>

                <div class="p-3.5 bg-gray-50 border-t border-gray-200 shrink-0 flex gap-2">
                    <button type="button" wire:click="cancelarEdicao" class="flex-1 btn btn--secondary btn--small">Cancelar</button>
                    <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="salvar"
                            class="flex-1 btn btn--primary btn--small bg-purpura-600 hover:bg-purpura-700 border-none disabled:opacity-60">
                        <span wire:loading.remove wire:target="salvar">{{ $campoId ? 'Atualizar Bloco' : 'Inserir Bloco' }}</span>
                        <span wire:loading wire:target="salvar">Salvando...</span>
                    </button>
                </div>
            </form>
        @else
            <div class="flex-1 flex flex-col items-center justify-center p-8 text-center text-gray-400">
                <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">Nenhum Input Selecionado</p>
                <p class="text-[11px] text-gray-400 mt-1">
                    Escolha um tipo de campo à esquerda para adicionar ou clique sobre um item no centro para editá-lo.
                </p>
            </div>
        @endif
    </div>
</aside>