<?php

namespace App\Modules\Comunicacao\UI\Livewire\Automacao;

use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\AvaliadorRegrasService;
use App\Modules\Comunicacao\Services\CatalogoGatilhosService;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
use App\Modules\Comunicacao\Services\EmailParserService;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\Cache;

class AutomacaoForm extends Component
{
    use ValidaAcesso;

    public ?int $automacaoId = null;
    public $nome = '';
    public $evento_gatilho = '';
    public $parametro_dias = 3;
    public string $canal_disparo = 'email'; // 'email', 'whatsapp', 'ambos'
    public $template_id = '';
    public $tipo_acao = 'enviar_email';
    public bool $status = true;
    public string $abaPreview = 'email';

    public array $variaveisTemplateMap = [];
    public array $regras_dinamicas = [];
    public array $breadcrumbs = [];

    public function adicionarRegraDinamica(string $conector = 'AND'): void
    {
        $this->regras_dinamicas[] = [
            'conector' => in_array($conector, ['AND', 'OR'], true) ? $conector : 'AND',
            'campo'    => '',
            'operador' => '=',
            'valor'    => '',
        ];
    }

    public function removerRegraDinamica(int $index): void
    {
        unset($this->regras_dinamicas[$index]);
        $this->regras_dinamicas = array_values($this->regras_dinamicas);
    }

    #[Computed]
    public function eventosAgrupados(): array
    {
        return CatalogoGatilhosService::listarAgrupados();
    }

    #[Computed]
    public function camposFiltroDisponiveis(): array
    {
        return AvaliadorRegrasService::camposDisponiveisParaFiltro(incluirFixos: true);
    }

    public function mount($id = null): void
    {
        $this->autorizarTela(
            $id ? 'comunicacao.automacao.editar' : 'comunicacao.automacao.criar',
            $id ? 'edição de automação' : 'criação de automação'
        );

        if ($id) {
            $automacao            = Automacao::with('template')->findOrFail($id);
            $this->automacaoId    = $automacao->id;
            $this->nome           = $automacao->nome;
            $this->evento_gatilho = $automacao->evento_gatilho;
            $this->parametro_dias = $automacao->parametro_dias ?? 3;
            $this->template_id    = $automacao->template_id;
            $this->canal_disparo  = $automacao->canal_disparo ?: ($automacao->template->canal ?? 'email');
            $this->tipo_acao      = $automacao->tipo_acao ?? 'enviar_email';
            $this->status         = (bool) $automacao->status;

            if (ComunicacaoSchemaService::temColuna('automacoes', 'condicoes') && !empty($automacao->condicoes)) {
                $condRaw = is_array($automacao->condicoes)
                    ? $automacao->condicoes
                    : (json_decode((string) $automacao->condicoes, true) ?: []);
                $this->regras_dinamicas = array_values($condRaw);
            }

            $this->carregarMapaVariaveisDoTemplate($this->template_id);
        }

        $this->abaPreview  = $this->canal_disparo === 'whatsapp' ? 'whatsapp' : 'email';
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    #[Computed]
    public function exigeParametroDias(): bool
    {
        return CatalogoGatilhosService::exigeParametroDias($this->evento_gatilho);
    }

    public function updatedCanalDisparo(string $novoCanal): void
    {
        $this->abaPreview = $novoCanal === 'whatsapp' ? 'whatsapp' : 'email';

        if ($this->template_id) {
            $tpl = EmailTemplate::select(['id', 'canal'])->find($this->template_id);
            if ($tpl && !$this->templateCompativelComCanal($tpl, $novoCanal)) {
                $this->template_id          = '';
                $this->variaveisTemplateMap = [];
            }
        }

        unset($this->templatesCompativeis, $this->templateSelecionado);
    }

    public function updatedTemplateId($id): void
    {
        $this->carregarMapaVariaveisDoTemplate($id);
        unset($this->templateSelecionado);
    }

    public function carregarMapaVariaveisDoTemplate($id): void
    {
        $this->variaveisTemplateMap = [];
        if (!$id) {
            return;
        }

        $tpl = EmailTemplate::select(['id', 'corpo', 'configuracoes_suri'])->find($id);
        if (!$tpl) {
            return;
        }

        $vars = EmailParserService::extrairVariaveisDoCorpo($tpl->corpo);
        $cfg  = is_array($tpl->configuracoes_suri)
            ? $tpl->configuracoes_suri
            : (json_decode((string) ($tpl->configuracoes_suri ?? '{}'), true) ?: []);

        $mapaSalvo = is_array($cfg['variable_map'] ?? null) ? $cfg['variable_map'] : [];

        foreach ($vars as $v) {
            $this->variaveisTemplateMap[$v] = $mapaSalvo[$v] ?? (is_numeric($v) ? 'nome' : strtolower($v));
        }

        if (empty($this->regras_dinamicas) && !empty($this->evento_gatilho)) {
            $this->regras_dinamicas = $cfg['regras_dinamicas_gatilho'][$this->evento_gatilho] ?? [];
        }
    }

    public function templateCompativelComCanal(EmailTemplate $tpl, string $canalDisparo): bool
    {
        $canalTpl = $tpl->canal ?? 'email';

        return match ($canalDisparo) {
            'email'    => in_array($canalTpl, ['email', 'ambos'], true),
            'whatsapp' => in_array($canalTpl, ['whatsapp', 'ambos'], true),
            'ambos'    => $canalTpl === 'ambos',
            default    => false,
        };
    }

    #[Computed]
    public function templatesCompativeis()
    {
        $todos = Cache::remember('com_templates_ativos_select_v1', 120, fn() =>
            EmailTemplate::ativos()
                ->orderBy('nome')
                ->get(['id', 'nome', 'canal', 'suri_template_id'])
        );

        return $todos->filter(fn(EmailTemplate $tpl) => $this->templateCompativelComCanal($tpl, $this->canal_disparo))->values();
    }

    #[Computed]
    public function templateSelecionado()
    {
        if (empty($this->template_id)) {
            return null;
        }

        return EmailTemplate::select(['id', 'nome', 'assunto', 'corpo', 'canal', 'botoes', 'suri_template_id'])
            ->find($this->template_id);
    }

    #[Renderless]
    public function abrirQuickViewTemplate(): void
    {
        $tpl = $this->templateSelecionado;
        if (!$tpl) {
            return;
        }

        $canal    = strtoupper($tpl->canal ?? 'email');
        $suriInfo = $tpl->suri_template_id ? "<span class='font-mono text-xs text-emerald-600'>Suri ID: {$tpl->suri_template_id}</span>" : '';

        $this->dispatch('load-quick-view', [
            'title'    => 'Pré-visualização: ' . $tpl->nome,
            'subtitle' => "Canal do Template: {$canal}",
            'icon'     => 'ph-eye',
            'maxWidth' => '2xl',
            'data'     => [
                'Assunto / Identificação' => "<div class='flex items-center justify-between'><span class='font-bold'>" . e($tpl->assunto ?: $tpl->nome) . "</span>{$suriInfo}</div>",
                'Conteúdo da Mensagem'    => "<div class='p-4 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700 prose prose-sm max-w-none'>{$tpl->corpo}</div>",
            ],
        ]);
    }

    public function salvar()
    {
        $chave = $this->automacaoId ? 'comunicacao.automacao.editar' : 'comunicacao.automacao.criar';
        if (!$this->autorizarAcao($chave, $this->automacaoId ? 'atualizar regra de automação' : 'criar regra de automação')) {
            return null;
        }

        $regras = [
            'nome'           => 'required|string|min:3|max:255',
            'evento_gatilho' => 'required|string',
            'canal_disparo'  => 'required|in:email,whatsapp,ambos',
            'template_id'    => 'required|exists:email_templates,id',
            'tipo_acao'      => 'required|string',
        ];

        if ($this->exigeParametroDias) {
            $regras['parametro_dias'] = 'required|integer|min:1|max:365';
        }

        $this->validate($regras, [
            'nome.required'           => 'Defina um nome identificador para esta regra.',
            'evento_gatilho.required' => 'Selecione qual evento do sistema disparará esta automação.',
            'template_id.required'    => 'Selecione um template compatível com o canal escolhido.',
            'parametro_dias.required' => 'Informe a quantidade de dias (N dias) para acionar este gatilho.',
        ]);

        $template = EmailTemplate::findOrFail($this->template_id);

        if (!($template->status ?? true)) {
            $this->addError('template_id', "O template '{$template->nome}' está desativado e não pode ser utilizado.");
            return null;
        }

        if (!$this->templateCompativelComCanal($template, $this->canal_disparo)) {
            $this->addError('template_id', "O template '{$template->nome}' é do tipo [" . strtoupper($template->canal ?? 'email') . "] e não pode ser usado para disparo [" . strtoupper($this->canal_disparo) . "].");
            return null;
        }

        if (in_array($this->canal_disparo, ['whatsapp', 'ambos'], true) && empty($template->suri_template_id)) {
            $this->addError('template_id', 'O template selecionado ainda não possui ID sincronizado na Suri (suri_template_id). Sincronize-o antes de ativar o disparo via WhatsApp.');
            return null;
        }

        $regrasFiltradas = array_values(array_filter($this->regras_dinamicas, fn($r) => !empty($r['campo'])));

        if (ComunicacaoSchemaService::temColuna('email_templates', 'configuracoes_suri')) {
            $cfgSuri = is_array($template->configuracoes_suri)
                ? $template->configuracoes_suri
                : (json_decode((string) ($template->configuracoes_suri ?? '{}'), true) ?: []);

            if (!empty($this->variaveisTemplateMap)) {
                $cfgSuri['variable_map'] = $this->variaveisTemplateMap;
            }
            $cfgSuri['regras_dinamicas_gatilho'][$this->evento_gatilho] = $regrasFiltradas;
            $template->update(['configuracoes_suri' => $cfgSuri]);
        }

        $statusFinal = (bool) $this->status;
        if ($this->automacaoId) {
            $podeStatus = feature('comunicacao.automacao.status')
                && (auth()->user()->hasRole('dev') || auth()->user()->can('comunicacao.automacao.status'));
            if (!$podeStatus) {
                $statusFinal = (bool) Automacao::findOrFail($this->automacaoId)->status;
            }
        }

        $dados = [
            'nome'           => $this->nome,
            'evento_gatilho' => $this->evento_gatilho,
            'canal_disparo'  => $this->canal_disparo,
            'template_id'    => $this->template_id,
            'tipo_acao'      => $this->tipo_acao,
            'status'         => $statusFinal,
        ];

        if (ComunicacaoSchemaService::temColuna('automacoes', 'parametro_dias')) {
            $dados['parametro_dias'] = $this->exigeParametroDias ? (int) $this->parametro_dias : null;
        }
        if (ComunicacaoSchemaService::temColuna('automacoes', 'condicoes')) {
            $dados['condicoes'] = $regrasFiltradas;
        }

        if ($this->automacaoId) {
            Automacao::findOrFail($this->automacaoId)->update($dados);
            $this->dispatch('sucesso', msg: 'Regra de automação atualizada com sucesso!');
        } else {
            Automacao::create($dados);
            $this->dispatch('sucesso', msg: 'Nova regra de automação criada com sucesso!');
        }

        return redirect()->route('automacoes.index');
    }

    public function render()
    {
        return view('livewire.comunicacao.automacao.automacao-form', [
            'templates'    => $this->templatesCompativeis,
            'colunasBanco' => EmailParserService::getColunasBancoDisponiveis(),
        ])->layout('components.layouts.app', [
            'title' => $this->automacaoId ? 'Editar Automação' : 'Nova Automação',
        ]);
    }
}