<?php

namespace App\Modules\Comunicacao\UI\Livewire\Template;

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Modules\Comunicacao\Services\EmailParserService;
use App\Modules\Teste\Suri\Services\SuriApiService;
use App\Helpers\BreadcrumbHelper;
use App\Models\ConfiguracaoGeral;
use App\Traits\WithEditingLock;
use App\Traits\ValidaAcesso;

class TemplateForm extends Component
{
    use WithEditingLock;
    use WithFileUploads;
    use ValidaAcesso;

    public $templateId = null;
    public string $nome = '';
    public string $canal = 'email'; // 'email', 'whatsapp', 'ambos'
    public bool $status = true;
    public string $assunto = '';
    public string $corpo = '';

    // Configurações avançadas de Template WhatsApp / Suri
    public string $suriCategory = 'MARKETING'; // 'MARKETING' ou 'UTILITY'
    public string $suriFooter = '';
    public string $suriHeaderMode = 'none'; // 'none', 'image', 'document'
    public string $sampleFileUrl = '';
    public string $sampleFileName = '';
    public string $sampleFileBase64 = '';
    public $samplePdfUpload = null;
    public array $bodyExamples = [];
    public array $suriVariableMap = [];

    public ?array $feedbackSuri = null;
    public array $botoes = [];

    public string $abaPreview = 'email'; // 'email', 'whatsapp' ou 'json_suri'
    public string $buscaVariavel = '';

    // Gestão de Variáveis Globais (Personalizadas)
    public bool $modalVariavelGlobalAberto = false;
    public array $variaveisGlobais = [];
    public string $globalVarChave = '';
    public string $globalVarValor = '';
    public string $globalVarDescricao = '';
    public ?string $globalVarEditandoKey = null;

    public array $breadcrumbs = [];

    public function mount($id = null): void
    {
        $this->autorizarTela(
            $id ? 'comunicacao.templates.editar' : 'comunicacao.templates.criar',
            $id ? 'edição de template' : 'criação de template'
        );

        if ($id) {
            $template         = EmailTemplate::findOrFail($id);
            $this->templateId = $template->id;
            $this->nome       = (string) $template->nome;
            $this->canal      = $template->canal ?? 'email';
            $this->status     = (bool) ($template->status ?? true);
            $this->assunto    = (string) ($template->assunto ?? '');
            $this->corpo      = (string) ($template->corpo ?? '');
            $this->botoes     = is_array($template->botoes)
                ? $template->botoes
                : (json_decode((string) ($template->botoes ?? '[]'), true) ?? []);

            $cfgSuri = is_array($template->configuracoes_suri)
                ? $template->configuracoes_suri
                : (json_decode((string) ($template->configuracoes_suri ?? '{}'), true) ?? []);

            $this->suriCategory     = $cfgSuri['category'] ?? 'MARKETING';
            $this->suriFooter       = (string) ($cfgSuri['footer'] ?? '');
            $this->suriHeaderMode   = $cfgSuri['header_mode'] ?? 'none';
            $this->sampleFileUrl    = (string) ($cfgSuri['sample_file_url'] ?? '');
            $this->sampleFileName   = (string) ($cfgSuri['sample_file_name'] ?? '');
            $this->sampleFileBase64 = (string) ($cfgSuri['sample_file_base64'] ?? '');
            $this->bodyExamples     = is_array($cfgSuri['body_examples'] ?? null) ? $cfgSuri['body_examples'] : [];
            $this->suriVariableMap  = is_array($cfgSuri['variable_map'] ?? null) ? $cfgSuri['variable_map'] : [];

            $this->resourceLockType = 'template_comunicacao';
            $this->resourceLockId   = (int) $this->templateId;
            $this->checkAndAcquireLock();
        }

        $this->carregarVariaveisGlobais();
        $this->sincronizarVariaveisCorpo();
        $this->abaPreview  = ($this->canal === 'whatsapp') ? 'whatsapp' : 'email';
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    private function limparCacheTemplates(): void
    {
        Cache::forget('com_templates_ativos_select_v1');
        Cache::forget('comunicado_form_templates_ativos_v2');
        Cache::forget('comunicado_mgr_templates_v1');
        Cache::forget('esteira_form_catalogos_v2');
    }

    public function carregarVariaveisGlobais(): void
    {
        $this->variaveisGlobais = EmailParserService::obterVariaveisGlobais();
    }

    public function abrirModalVariavelGlobal(?string $chaveEditar = null): void
    {
        $this->resetErrorBag(['globalVarChave', 'globalVarValor', 'globalVarDescricao']);
        $this->carregarVariaveisGlobais();

        if ($chaveEditar && isset($this->variaveisGlobais[$chaveEditar])) {
            $this->globalVarEditandoKey = $chaveEditar;
            $this->globalVarChave       = $chaveEditar;
            $this->globalVarValor       = (string) ($this->variaveisGlobais[$chaveEditar]['valor'] ?? '');
            $this->globalVarDescricao   = (string) ($this->variaveisGlobais[$chaveEditar]['descricao'] ?? '');
        } else {
            $this->globalVarEditandoKey = null;
            $this->globalVarChave       = '';
            $this->globalVarValor       = '';
            $this->globalVarDescricao   = '';
        }

        $this->modalVariavelGlobalAberto = true;
    }

    public function salvarVariavelGlobal(): void
    {
        $chaveNormalizada     = Str::slug(trim($this->globalVarChave), '_');
        $this->globalVarChave = $chaveNormalizada;

        $this->validate([
            'globalVarChave'     => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'globalVarValor'     => ['required', 'string', 'max:2000'],
            'globalVarDescricao' => ['nullable', 'string', 'max:180'],
        ], [
            'globalVarChave.required' => 'Informe o identificador da variável.',
            'globalVarChave.regex'    => 'Use apenas letras minúsculas, números e underline (_).',
            'globalVarValor.required' => 'Defina o valor que esta variável irá exibir.',
        ]);

        $globais = EmailParserService::obterVariaveisGlobais();

        if ($this->globalVarEditandoKey && $this->globalVarEditandoKey !== $chaveNormalizada) {
            unset($globais[$this->globalVarEditandoKey]);
        }

        $globais[$chaveNormalizada] = [
            'valor'     => trim($this->globalVarValor),
            'descricao' => trim($this->globalVarDescricao),
        ];

        ConfiguracaoGeral::updateOrCreate(
            ['chave' => 'comunicacao_variaveis_globais'],
            ['valor' => json_encode($globais, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
        );

        EmailParserService::limparCache();

        $this->variaveisGlobais     = $globais;
        $this->globalVarEditandoKey = null;
        $this->globalVarChave       = '';
        $this->globalVarValor       = '';
        $this->globalVarDescricao   = '';

        $this->sincronizarVariaveisCorpo();
        $this->dispatch('sucesso', msg: "Variável global '{{{$chaveNormalizada}}}' salva com sucesso!");
    }

    public function removerVariavelGlobal(string $chave): void
    {
        $globais = EmailParserService::obterVariaveisGlobais();
        unset($globais[$chave]);

        ConfiguracaoGeral::updateOrCreate(
            ['chave' => 'comunicacao_variaveis_globais'],
            ['valor' => json_encode($globais, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
        );

        EmailParserService::limparCache();

        $this->variaveisGlobais = $globais;
        if ($this->globalVarEditandoKey === $chave) {
            $this->globalVarEditandoKey = null;
            $this->globalVarChave       = '';
            $this->globalVarValor       = '';
            $this->globalVarDescricao   = '';
        }

        $this->dispatch('sucesso', msg: "Variável global '{{{$chave}}}' removida.");
    }

    public function fecharFeedbackSuri(): void
    {
        $this->feedbackSuri = null;
    }

    public function updatedCorpo(): void
    {
        $this->sincronizarVariaveisCorpo();
    }

    public function updatedSamplePdfUpload(): void
    {
        $this->validate([
            'samplePdfUpload' => 'file|mimes:pdf|max:10240',
        ], [
            'samplePdfUpload.mimes' => 'O cabeçalho de documento deve ser um arquivo PDF.',
        ]);

        if ($this->samplePdfUpload) {
            $conteudo               = file_get_contents($this->samplePdfUpload->getRealPath());
            $this->sampleFileBase64 = 'data:application/pdf;base64,' . base64_encode($conteudo);
            if (empty($this->sampleFileName)) {
                $this->sampleFileName = $this->samplePdfUpload->getClientOriginalName();
            }
        }
    }

    public function sincronizarVariaveisCorpo(): void
    {
        $clean   = strip_tags(html_entity_decode($this->corpo, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $clean, $matches);
        $vars    = array_values(array_unique($matches[1] ?? []));
        $globais = $this->variaveisGlobais ?: EmailParserService::obterVariaveisGlobais();

        $novosExemplos = [];
        foreach ($vars as $v) {
            $vLower      = strtolower($v);
            $valorGlobal = isset($globais[$vLower]['valor']) ? trim((string) $globais[$vLower]['valor']) : null;

            $novosExemplos[$v] = $this->bodyExamples[$v] ?? ($valorGlobal !== null && $valorGlobal !== ''
                ? Str::limit($valorGlobal, 60)
                : match (true) {
                    str_contains($vLower, 'nome')  => 'Maria',
                    str_contains($vLower, 'valor') => 'R$ 249,90',
                    str_contains($vLower, 'data')  => '10/08/2026',
                    default                        => strtoupper($v),
                });

            if (!isset($this->suriVariableMap[$v])) {
                $this->suriVariableMap[$v] = isset($globais[$vLower])
                    ? 'global:' . $vLower
                    : (is_numeric($v) ? 'nome' : $vLower);
            }
        }

        $this->bodyExamples = $novosExemplos;
    }

    public function setCanal(string $novoCanal): void
    {
        if (!in_array($novoCanal, ['email', 'whatsapp', 'ambos'], true)) {
            return;
        }

        $this->canal = $novoCanal;

        if ($novoCanal === 'whatsapp') {
            $this->abaPreview = 'whatsapp';
        } elseif ($novoCanal === 'email') {
            $this->abaPreview = 'email';
        }
    }

    public function adicionarBotao(int $tipoSuri = 2): void
    {
        if (count($this->botoes) >= 10) {
            $this->dispatch('erro', msg: 'Limite máximo de 10 botões por template atingido.');
            return;
        }

        $this->botoes[] = [
            'id'           => 'btn_' . uniqid(),
            'suri_type'    => $tipoSuri,
            'texto'        => '',
            'url'          => '',
            'phone'        => '',
            'example'      => '',
            'exibir_email' => true,
            'cor'          => 'purpura',
        ];
    }

    public function removerBotao(int $index): void
    {
        unset($this->botoes[$index]);
        $this->botoes = array_values($this->botoes);
    }

    #[Computed]
    public function payloadSuriPreview(): array
    {
        $temp = new EmailTemplate([
            'nome'               => $this->nome ?: 'Titulo do template',
            'assunto'            => $this->assunto ?: 'TESTE',
            'corpo'              => $this->corpo ?: 'Olá {{1}}, mensagem de teste.',
            'canal'              => $this->canal,
            'botoes'             => $this->botoes,
            'configuracoes_suri' => [
                'category'           => $this->suriCategory,
                'footer'             => $this->suriFooter,
                'header_mode'        => $this->suriHeaderMode,
                'sample_file_url'    => $this->sampleFileUrl,
                'sample_file_name'   => $this->sampleFileName,
                'sample_file_base64' => $this->sampleFileBase64
                    ? substr($this->sampleFileBase64, 0, 48) . '...'
                    : '',
                'body_examples'      => $this->bodyExamples,
                'variable_map'       => $this->suriVariableMap,
            ],
        ]);

        return app(SuriApiService::class)->montarPayloadTemplate($temp);
    }

    public function salvar()
    {
        $chave = $this->templateId ? 'comunicacao.templates.editar' : 'comunicacao.templates.criar';
        if (!$this->autorizarAcao($chave, $this->templateId ? 'atualizar template' : 'criar template')) {
            return null;
        }

        if ($this->isLockedByOther) {
            $this->dispatch('erro', msg: 'Este template está sendo editado por outro usuário.');
            return null;
        }

        $this->feedbackSuri = null;

        $regras = [
            'nome'  => 'required|min:3|max:255',
            'canal' => 'required|in:email,whatsapp,ambos',
            'corpo' => 'required',
        ];

        $mensagens = [
            'nome.required'    => 'Informe o título/nome do template.',
            'assunto.required' => 'O assunto é obrigatório para templates de E-mail.',
            'corpo.required'   => 'O conteúdo da mensagem não pode ficar vazio.',
        ];

        $regras['assunto'] = in_array($this->canal, ['email', 'ambos'], true)
            ? 'required|min:3|max:255'
            : 'nullable|max:255';

        if (in_array($this->canal, ['whatsapp', 'ambos'], true)) {
            if ($this->suriHeaderMode === 'image') {
                $regras['sampleFileUrl']              = 'required|url';
                $regras['sampleFileName']             = 'required|string|max:120';
                $mensagens['sampleFileUrl.required']  = 'Informe a URL pública da imagem de exemplo do cabeçalho.';
                $mensagens['sampleFileName.required'] = 'Informe o nome do arquivo da imagem (ex: promo.png).';
            } elseif ($this->suriHeaderMode === 'document') {
                $regras['sampleFileBase64']             = 'required|string|starts_with:data:application/pdf;base64,';
                $regras['sampleFileName']               = 'required|string|max:120';
                $mensagens['sampleFileBase64.required'] = 'Faça o upload de um PDF ou cole o Base64 do documento de exemplo.';
                $mensagens['sampleFileName.required']   = 'Informe o nome do arquivo PDF (ex: fatura-exemplo.pdf).';
            }

            if (!empty($this->botoes)) {
                $qtdLigar  = 0;
                $qtdCopiar = 0;
                $qtdUrl    = 0;

                foreach ($this->botoes as $idx => $btn) {
                    $num      = $idx + 1;
                    $tipoSuri = (int) ($btn['suri_type'] ?? 2);

                    $regras["botoes.{$idx}.texto"]              = 'required|string|max:60';
                    $mensagens["botoes.{$idx}.texto.required"]  = "Informe o texto do botão #{$num}.";

                    if ($tipoSuri === 0) {
                        $qtdUrl++;
                        $regras["botoes.{$idx}.url"] = [
                            'required',
                            'string',
                            function ($attr, $val, $fail) use ($btn, $num) {
                                if (str_contains((string) $val, '{{')) {
                                    if (!preg_match('/\{\{1\}\}$/', trim((string) $val))) {
                                        $fail("No botão #{$num}, a variável dinâmica só é permitida no final da URL (ex: https://site.com/rota/{{1}}).");
                                    }
                                    if (empty(trim((string) ($btn['example'] ?? '')))) {
                                        $fail("No botão #{$num} com URL dinâmica, o campo 'Exemplo do trecho final' é obrigatório.");
                                    }
                                }
                            },
                        ];
                    } elseif ($tipoSuri === 1) {
                        $qtdLigar++;
                        $regras["botoes.{$idx}.phone"]             = ['required', 'regex:/^\+\d{10,15}$/'];
                        $mensagens["botoes.{$idx}.phone.required"] = "Informe o telefone com +DDI+DDD+Número no botão #{$num} (ex: +5585991976502).";
                        $mensagens["botoes.{$idx}.phone.regex"]    = "O telefone do botão #{$num} deve começar com + seguido de DDI, DDD e número (ex: +5585991976502).";
                    } elseif ($tipoSuri === 3) {
                        $qtdCopiar++;
                        $regras["botoes.{$idx}.example"]             = 'required|string|max:60';
                        $mensagens["botoes.{$idx}.example.required"] = "Informe o código de exemplo obrigatório no botão de copiar código #{$num} (ex: SURI20).";
                    }
                }

                if ($qtdLigar > 1) {
                    $this->addError('botoes', 'A Meta permite no máximo 1 botão de LIGAR por template.');
                    return null;
                }
                if ($qtdCopiar > 1) {
                    $this->addError('botoes', 'A Meta permite no máximo 1 botão de COPIAR CÓDIGO por template.');
                    return null;
                }
                if ($qtdUrl > 2) {
                    $this->addError('botoes', 'A Meta permite no máximo 2 botões de URL por template.');
                    return null;
                }
            }
        }

        $this->validate($regras, $mensagens);

        $configSuri = [
            'category'           => $this->suriCategory,
            'footer'             => trim($this->suriFooter),
            'header_mode'        => $this->suriHeaderMode,
            'sample_file_url'    => trim($this->sampleFileUrl),
            'sample_file_name'   => trim($this->sampleFileName),
            'sample_file_base64' => $this->sampleFileBase64,
            'body_examples'      => $this->bodyExamples,
            'variable_map'       => $this->suriVariableMap,
        ];

        $dados = [
            'nome'    => $this->nome,
            'assunto' => $this->assunto ?: 'TESTE',
            'corpo'   => $this->corpo,
        ];

        if (ComunicacaoSchemaService::temColuna('email_templates', 'canal')) {
            $dados['canal'] = $this->canal;
        }
        if (ComunicacaoSchemaService::temColuna('email_templates', 'status')) {
            $statusFinal = (bool) $this->status;
            if ($this->templateId) {
                $podeStatus = feature('comunicacao.templates.status')
                    && (auth()->user()->hasRole('dev') || auth()->user()->can('comunicacao.templates.status'));
                if (!$podeStatus) {
                    $statusFinal = (bool) (EmailTemplate::findOrFail($this->templateId)->status ?? true);
                }
            }
            $dados['status'] = $statusFinal;
        }
        if (ComunicacaoSchemaService::temColuna('email_templates', 'botoes')) {
            $dados['botoes'] = in_array($this->canal, ['whatsapp', 'ambos'], true) ? array_values($this->botoes) : [];
        }
        if (ComunicacaoSchemaService::temColuna('email_templates', 'configuracoes_suri')) {
            $dados['configuracoes_suri'] = $configSuri;
        }

        if ($this->templateId) {
            $template = EmailTemplate::findOrFail($this->templateId);
            $template->update($dados);
        } else {
            $template         = EmailTemplate::create($dados);
            $this->templateId = $template->id;
        }

        $this->limparCacheTemplates();

        if (in_array($this->canal, ['whatsapp', 'ambos'], true) && empty($template->suri_template_id)) {
            $resSync = app(SuriApiService::class)->syncTemplateComDetalhes($template);

            if (!empty($resSync['suri_template_id'])) {
                $template->update(['suri_template_id' => $resSync['suri_template_id']]);
                $this->limparCacheTemplates();

                $this->feedbackSuri = [
                    'sucesso' => true,
                    'titulo'  => 'Sincronizado com a Suri!',
                    'detalhe' => "Template registrado na Suri com ID: {$resSync['suri_template_id']}",
                    'http'    => $resSync['http_status'] ?? 200,
                ];
                $this->dispatch('sucesso', msg: "Template salvo e sincronizado com a Suri (ID: {$resSync['suri_template_id']})!");
            } else {
                $erroDetalhe = data_get($resSync, 'resposta.error.message')
                    ?? data_get($resSync, 'resposta.error')
                    ?? data_get($resSync, 'resposta.message')
                    ?? data_get($resSync, 'resposta.erro')
                    ?? 'Verifique o console HTTP da Suri.';
                if (is_array($erroDetalhe)) {
                    $erroDetalhe = json_encode($erroDetalhe, JSON_UNESCAPED_UNICODE);
                }

                $this->feedbackSuri = [
                    'sucesso' => false,
                    'titulo'  => 'Falha na Integração com a Suri',
                    'detalhe' => (string) $erroDetalhe,
                    'http'    => $resSync['http_status'] ?? 500,
                ];
                $this->dispatch('erro', msg: "Template salvo no sistema, mas a Suri retornou erro: {$erroDetalhe}");
                return null;
            }
        } else {
            $this->dispatch('sucesso', msg: 'Template salvo com sucesso!');
        }

        return redirect()->route('templates.index');
    }

    public function render()
    {
        $dicionarioCompleto = EmailParserService::getDicionarioDisponivel();

        if (!empty(trim($this->buscaVariavel))) {
            $termo    = mb_strtolower(trim($this->buscaVariavel), 'UTF-8');
            $filtrado = [];
            foreach ($dicionarioCompleto as $categoria => $vars) {
                $catMatch = str_contains(mb_strtolower($categoria, 'UTF-8'), $termo);
                foreach ($vars as $chave => $desc) {
                    if ($catMatch || str_contains(mb_strtolower($chave, 'UTF-8'), $termo) || str_contains(mb_strtolower($desc, 'UTF-8'), $termo)) {
                        $filtrado[$categoria][$chave] = $desc;
                    }
                }
            }
            $dicionarioCompleto = $filtrado;
        }

        return view('livewire.comunicacao.template.template-form', [
            'dicionario'   => $dicionarioCompleto,
            'colunasBanco' => EmailParserService::getColunasBancoDisponiveis(),
        ])->layout('components.layouts.app', ['title' => $this->templateId ? 'Editar Template' : 'Novo Template']);
    }
}