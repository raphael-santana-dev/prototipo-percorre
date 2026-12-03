<?php

namespace App\Modules\Comunicacao\UI\Livewire\Automacao;

use Livewire\Component;
use Livewire\Attributes\Computed;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraEtapa;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\EsteiraComunicacaoService;
use App\Modules\Comunicacao\Services\EmailParserService;
use App\Modules\Comunicacao\Services\EmailTrackingService;
use App\Models\Ciclo;
use App\Models\Formulario;
use App\Models\StatusInscricao;
use App\Models\Curso;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Models\CampoFormulario;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\DB;

class EsteiraForm extends Component
{
    use ValidaAcesso;

    public ?int $esteiraId = null;
    public string $nome = '';
    public string $descricao = '';
    public bool $status = true;

    public string $publico_alvo = 'inscricoes';
    public $ciclo_id = '';
    public $formulario_id = '';

    public array $status_ids = [];
    public array $unidades_ids = [];
    public array $cursos_ids = [];
    public array $turnos_ids = [];
    public string $progresso_preenchimento = 'todos';
    public array $regras_dinamicas = [];
    public string $emails_manuais_texto = '';

    public bool $modalConfigComboAberto = false;
    public array $comboUnidadesSelecionadas = [];
    public array $comboCursosSelecionados = [];
    public array $comboTurnosSelecionados = [];
    public $comboActiveUnidadeId = null;
    public $comboActiveCursoId = null;

    public bool $sair_ao_concluir_formulario = false;
    public array $status_saida_ids = [];

    public bool $revalidar_condicoes_no_envio = true;
    public bool $apenas_horario_comercial = false;

    public array $etapas = [];
    public array $breadcrumbs = [];

    public function mount($id = null)
    {
        $this->autorizarTela(
            $id ? 'comunicacao.esteira_disparo.editar' : 'comunicacao.esteira_disparo.criar',
            $id ? 'edição de esteira de disparo' : 'criação de esteira de disparo'
        );

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Esteiras de Disparo', 'url' => route('esteiras.index')],
            ['label' => $id ? 'Editar Esteira' : 'Nova Esteira', 'url' => '#'],
        ];

        if ($id) {
            $esteira = EsteiraComunicacao::with('etapas.template')->findOrFail($id);
            $this->esteiraId = $esteira->id;
            $this->nome = $esteira->nome;
            $this->descricao = $esteira->descricao ?? '';
            $this->status = (bool) $esteira->status;
            $this->publico_alvo = $esteira->publico_alvo;
            $this->ciclo_id = $esteira->ciclo_id ?? '';
            $this->formulario_id = $esteira->formulario_id ?? '';

            $cond = is_array($esteira->condicoes) ? $esteira->condicoes : [];
            $this->status_ids = array_values(array_map('strval', $cond['status_ids'] ?? []));
            $this->unidades_ids = array_values(array_map('strval', $cond['unidades_ids'] ?? []));
            $this->cursos_ids = array_values(array_map('strval', $cond['cursos_ids'] ?? []));
            $this->turnos_ids = array_values(array_map('strval', $cond['turnos_ids'] ?? []));
            $this->progresso_preenchimento = $cond['progresso_preenchimento'] ?? 'todos';
            $this->regras_dinamicas = $cond['regras_dinamicas'] ?? [];
            $this->emails_manuais_texto = implode("\n", $cond['emails_manuais'] ?? []);

            $saida = is_array($esteira->condicao_saida) ? $esteira->condicao_saida : [];
            $this->sair_ao_concluir_formulario = (bool) ($saida['sair_ao_concluir_formulario'] ?? false);
            $this->status_saida_ids = array_values(array_map('strval', $saida['status_saida_ids'] ?? []));

            $this->revalidar_condicoes_no_envio = (bool) $esteira->revalidar_condicoes_no_envio;
            $this->apenas_horario_comercial = (bool) $esteira->apenas_horario_comercial;

            foreach ($esteira->etapas as $et) {
                $condEtapa = is_array($et->condicoes_etapa) ? $et->condicoes_etapa : [];
                $this->etapas[] = [
                    'id'                          => $et->id,
                    'nome'                        => $et->nome,
                    'template_id'                 => (string) $et->template_id,
                    'canal_disparo'               => $et->canal_disparo ?? ($et->template->canal ?? 'email'),
                    'tipo_acao'                   => $et->tipo_acao ?? 'enviar_email',
                    'tipo_agendamento'            => $et->tipo_agendamento ?? 'data_fixa',
                    'data_disparo'                => $et->data_disparo ? $et->data_disparo->format('Y-m-d\TH:i') : '',
                    'atraso_valor'                => $et->atraso_valor ?? 7,
                    'atraso_unidade'              => $et->atraso_unidade ?? 'dias',
                    'filtro_engajamento_anterior' => $et->filtro_engajamento_anterior ?? 'todos',
                    'filtro_link_alvo'            => (string) ($condEtapa['filtro_link_alvo'] ?? ''),
                    'filtro_link_texto'           => (string) ($condEtapa['filtro_link_texto'] ?? ''),
                    'filtro_link_custom'          => (string) ($condEtapa['filtro_link_custom'] ?? ''),
                    'variaveis_map'               => $condEtapa['variaveis_map'] ?? $this->extrairMapaPadraoDoTemplate($et->template),
                ];
            }
        } else {
            $cicloPadrao = Ciclo::where('status', true)->latest('id')->first() ?? Ciclo::latest('id')->first();
            if ($cicloPadrao) {
                $this->ciclo_id = $cicloPadrao->id;
            }
            $this->adicionarEtapa();
        }
    }

    public function updatedPublicoAlvo(): void
    {
        if (!in_array($this->publico_alvo, ['inscricoes', 'formulario_publico'], true)) {
            foreach ($this->etapas as $idx => $et) {
                if (($et['tipo_agendamento'] ?? '') === 'apos_inscricao') {
                    $this->etapas[$idx]['tipo_agendamento'] = 'data_fixa';
                }
            }
        }
    }

    private function extrairMapaPadraoDoTemplate(?EmailTemplate $tpl): array
    {
        if (!$tpl) return [];
        $vars = EmailParserService::extrairVariaveisDoCorpo($tpl->corpo);
        $cfg  = is_array($tpl->configuracoes_suri) ? $tpl->configuracoes_suri : (json_decode($tpl->configuracoes_suri ?? '{}', true) ?: []);
        $salvo = is_array($cfg['variable_map'] ?? null) ? $cfg['variable_map'] : [];

        $mapa = [];
        foreach ($vars as $v) {
            $mapa[$v] = $salvo[$v] ?? (is_numeric($v) ? 'nome' : strtolower($v));
        }
        return $mapa;
    }

    public function obterLinksDaEtapaAnterior(int $index): array
    {
        if ($index <= 0 || !isset($this->etapas[$index - 1])) {
            return [];
        }

        $tplIdAnterior = $this->etapas[$index - 1]['template_id'] ?? null;
        if (empty($tplIdAnterior)) {
            return [];
        }

        return EmailTrackingService::extrairLinksDoTemplate(EmailTemplate::find($tplIdAnterior));
    }

    public function updatedEtapas($value, $key): void
    {
        // 1. Quando troca o template de uma etapa, atualiza variáveis e limpa filtro de link da etapa seguinte
        if (preg_match('/^(\d+)\.template_id$/', (string) $key, $m)) {
            $idx = (int) $m[1];
            $tpl = $value ? EmailTemplate::find($value) : null;
            $this->etapas[$idx]['variaveis_map'] = $this->extrairMapaPadraoDoTemplate($tpl);

            if (isset($this->etapas[$idx + 1])) {
                $this->etapas[$idx + 1]['filtro_link_alvo']   = '';
                $this->etapas[$idx + 1]['filtro_link_texto']  = '';
                $this->etapas[$idx + 1]['filtro_link_custom'] = '';
            }
            return;
        }

        // 2. Quando troca o tipo de engajamento, limpa o link se não for filtro de clique
        if (preg_match('/^(\d+)\.filtro_engajamento_anterior$/', (string) $key, $m)) {
            $idx = (int) $m[1];
            if (!in_array((string) $value, ['clicou', 'nao_clicou'], true)) {
                $this->etapas[$idx]['filtro_link_alvo']   = '';
                $this->etapas[$idx]['filtro_link_texto']  = '';
                $this->etapas[$idx]['filtro_link_custom'] = '';
            }
            return;
        }

        // 3. Quando escolhe um link específico da etapa anterior, grava o texto do botão/link para matching de URLs dinâmicas
        if (preg_match('/^(\d+)\.filtro_link_alvo$/', (string) $key, $m)) {
            $idx = (int) $m[1];
            $valorAlvo = (string) $value;

            if ($valorAlvo !== '__custom__') {
                $this->etapas[$idx]['filtro_link_custom'] = '';
            }

            $textoEncontrado = '';
            if ($valorAlvo !== '' && $valorAlvo !== '__custom__') {
                foreach ($this->obterLinksDaEtapaAnterior($idx) as $lk) {
                    if ($lk['chave'] === $valorAlvo) {
                        $textoEncontrado = $lk['texto'];
                        break;
                    }
                }
            }
            $this->etapas[$idx]['filtro_link_texto'] = $textoEncontrado;
        }
    }

    public function abrirModalConfigCombo(): void
    {
        $this->comboUnidadesSelecionadas = array_values(array_map('strval', $this->unidades_ids));
        $this->comboCursosSelecionados   = array_values(array_map('strval', $this->cursos_ids));
        $this->comboTurnosSelecionados   = array_values(array_map('strval', $this->turnos_ids));

        if (!empty($this->comboUnidadesSelecionadas) && !$this->comboActiveUnidadeId) {
            $this->comboActiveUnidadeId = $this->comboUnidadesSelecionadas[0];
        }

        $this->modalConfigComboAberto = true;
    }

    public function updatedComboUnidadesSelecionadas(): void
    {
        $unidadesAtivas = array_map('strval', $this->comboUnidadesSelecionadas);

        $this->comboCursosSelecionados = array_values(array_filter($this->comboCursosSelecionados, function ($item) use ($unidadesAtivas) {
            $uId = explode('-', (string) $item)[0] ?? '';
            return in_array($uId, $unidadesAtivas, true);
        }));

        $this->comboTurnosSelecionados = array_values(array_filter($this->comboTurnosSelecionados, function ($item) use ($unidadesAtivas) {
            $uId = explode('-', (string) $item)[0] ?? '';
            return in_array($uId, $unidadesAtivas, true);
        }));
    }

    public function updatedComboCursosSelecionados(): void
    {
        $cursosAtivos = array_map('strval', $this->comboCursosSelecionados);

        foreach ($cursosAtivos as $cKey) {
            if (str_contains($cKey, '-')) {
                [$uId] = explode('-', $cKey, 2);
                if (!in_array($uId, $this->comboUnidadesSelecionadas, true)) {
                    $this->comboUnidadesSelecionadas[] = $uId;
                }
            }
        }

        $this->comboTurnosSelecionados = array_values(array_filter($this->comboTurnosSelecionados, function ($item) use ($cursosAtivos) {
            $partes = explode('-', (string) $item);
            if (count($partes) === 3) {
                $chaveCurso = $partes[0] . '-' . $partes[1];
                return in_array($chaveCurso, $cursosAtivos, true);
            }
            return true;
        }));
    }

    public function updatedComboTurnosSelecionados(): void
    {
        foreach ($this->comboTurnosSelecionados as $tKey) {
            $partes = explode('-', (string) $tKey);
            if (count($partes) === 3) {
                [$uId, $cId] = $partes;
                $chaveCurso = "{$uId}-{$cId}";

                if (!in_array($uId, $this->comboUnidadesSelecionadas, true)) {
                    $this->comboUnidadesSelecionadas[] = $uId;
                }
                if (!in_array($chaveCurso, $this->comboCursosSelecionados, true)) {
                    $this->comboCursosSelecionados[] = $chaveCurso;
                }
            }
        }
    }

    public function setComboActiveUnidade($id): void
    {
        $this->comboActiveUnidadeId = $id;
        $this->comboActiveCursoId = null;
    }

    public function setComboActiveCurso($id): void
    {
        $this->comboActiveCursoId = $id;
    }

    public function confirmarConfigComboAcademico(): void
    {
        $this->unidades_ids = array_values(array_unique(array_map('strval', $this->comboUnidadesSelecionadas)));
        $this->cursos_ids   = array_values(array_unique(array_map('strval', $this->comboCursosSelecionados)));
        $this->turnos_ids   = array_values(array_unique(array_map('strval', $this->comboTurnosSelecionados)));

        $this->modalConfigComboAberto = false;
        $this->dispatch('sucesso', msg: 'Filtro de Unidades, Cursos e Turnos aplicado à esteira!');
    }

    public function limparRestricaoComboAcademico(): void
    {
        $this->comboUnidadesSelecionadas = [];
        $this->comboCursosSelecionados   = [];
        $this->comboTurnosSelecionados   = [];
        $this->unidades_ids = [];
        $this->cursos_ids   = [];
        $this->turnos_ids   = [];
    }

    public function setCanalEtapa(int $index, string $novoCanal): void
    {
        if (!isset($this->etapas[$index]) || !in_array($novoCanal, ['email', 'whatsapp', 'ambos'], true)) {
            return;
        }

        $this->etapas[$index]['canal_disparo'] = $novoCanal;
        $tplId = $this->etapas[$index]['template_id'] ?? '';

        if (!empty($tplId)) {
            $tpl = EmailTemplate::find($tplId);
            $canalTpl = $tpl->canal ?? 'email';
            $compativel = match ($novoCanal) {
                'email'    => in_array($canalTpl, ['email', 'ambos'], true),
                'whatsapp' => in_array($canalTpl, ['whatsapp', 'ambos'], true),
                'ambos'    => $canalTpl === 'ambos',
                default    => false,
            };

            if (!$compativel) {
                $this->etapas[$index]['template_id']   = '';
                $this->etapas[$index]['variaveis_map'] = [];

                if (isset($this->etapas[$index + 1])) {
                    $this->etapas[$index + 1]['filtro_link_alvo']   = '';
                    $this->etapas[$index + 1]['filtro_link_texto']  = '';
                    $this->etapas[$index + 1]['filtro_link_custom'] = '';
                }
            }
        }
    }

    public function adicionarEtapa(): void
    {
        $num = count($this->etapas) + 1;
        $this->etapas[] = [
            'id'                          => null,
            'nome'                        => $num === 1 ? '1ª Mensagem (Boas-vindas / Aviso)' : "{$num}ª Mensagem (Lembrete)",
            'template_id'                 => '',
            'canal_disparo'               => 'email',
            'tipo_acao'                   => 'enviar_email',
            'tipo_agendamento'            => $num === 1 ? 'data_fixa' : 'apos_etapa_anterior',
            'data_disparo'                => now()->addHours(1)->format('Y-m-d\TH:i'),
            'atraso_valor'                => 7,
            'atraso_unidade'              => 'dias',
            'filtro_engajamento_anterior' => $num === 1 ? 'todos' : 'nao_clicou',
            'filtro_link_alvo'            => '',
            'filtro_link_texto'           => '',
            'filtro_link_custom'          => '',
            'variaveis_map'               => [],
        ];
    }

    public function removerEtapa(int $index): void
    {
        if (count($this->etapas) <= 1) {
            $this->dispatch('erro', msg: 'A esteira precisa ter pelo menos 1 etapa de disparo.');
            return;
        }
        unset($this->etapas[$index]);
        $this->etapas = array_values($this->etapas);

        if (($this->etapas[0]['tipo_agendamento'] ?? '') === 'apos_etapa_anterior') {
            $this->etapas[0]['tipo_agendamento'] = 'data_fixa';
        }
    }

    public function adicionarRegraDinamica(): void
    {
        $this->regras_dinamicas[] = [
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
    public function camposDinamicosDisponiveis()
    {
        if ($this->publico_alvo === 'inscricoes' && $this->ciclo_id) {
            return CampoFormulario::where('ciclo_id', $this->ciclo_id)
                ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get();
        }
        if ($this->publico_alvo === 'formulario_publico' && $this->formulario_id) {
            return CampoFormulario::where('formulario_id', $this->formulario_id)
                ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get();
        }
        return collect();
    }

    #[Computed]
    public function estimativaPublicoAtual(): int
    {
        $temp = new EsteiraComunicacao([
            'publico_alvo'   => $this->publico_alvo,
            'ciclo_id'       => $this->publico_alvo === 'inscricoes' ? ($this->ciclo_id ?: null) : null,
            'formulario_id'  => $this->publico_alvo === 'formulario_publico' ? ($this->formulario_id ?: null) : null,
            'condicoes'      => $this->montarArrayCondicoes(),
            'condicao_saida' => [
                'sair_ao_concluir_formulario' => $this->sair_ao_concluir_formulario,
                'status_saida_ids'            => $this->status_saida_ids,
            ],
        ]);

        return EsteiraComunicacaoService::contarPublicoElegivel($temp);
    }

    private function montarArrayCondicoes(): array
    {
        $emailsManuais = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $this->emails_manuais_texto))));

        return [
            'status_ids'              => array_values(array_map('strval', $this->status_ids)),
            'unidades_ids'            => array_values(array_map('strval', $this->unidades_ids)),
            'cursos_ids'              => array_values(array_map('strval', $this->cursos_ids)),
            'turnos_ids'              => array_values(array_map('strval', $this->turnos_ids)),
            'progresso_preenchimento' => $this->progresso_preenchimento,
            'regras_dinamicas'        => array_values(array_filter($this->regras_dinamicas, fn($r) => !empty($r['campo']))),
            'emails_manuais'          => $emailsManuais,
        ];
    }

    public function previewTemplate(int $templateId): void
    {
        if (!$this->autorizarAcao('comunicacao.esteira_disparo.visualizar', 'pré-visualizar template da etapa')) {
            return;
        }

        $template = EmailTemplate::find($templateId);
        if (!$template) {
            $this->dispatch('erro', msg: 'Template não encontrado.');
            return;
        }

        $canal = strtoupper($template->canal ?? 'email');
        $this->dispatch('load-quick-view', [
            'title'    => 'Pré-visualização: ' . $template->nome,
            'subtitle' => "Canal: {$canal}",
            'icon'     => 'ph-eye',
            'maxWidth' => '2xl',
            'data'     => [
                'Assunto'  => '<span class="font-bold text-sm">' . e($template->assunto ?: $template->nome) . '</span>',
                'Mensagem' => '<div class="p-4 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl prose prose-sm max-w-none">' . $template->corpo . '</div>',
            ],
        ]);
    }

    public function salvar()
    {
        $chave = $this->esteiraId ? 'comunicacao.esteira_disparo.editar' : 'comunicacao.esteira_disparo.criar';
        if (!$this->autorizarAcao($chave, $this->esteiraId ? 'atualizar esteira de disparo' : 'criar esteira de disparo')) {
            return null;
        }

        $this->validate([
            'nome'                      => 'required|string|min:3|max:255',
            'publico_alvo'              => 'required|in:inscricoes,formulario_publico,estudantes,usuarios,lista_manual',
            'etapas'                    => 'required|array|min:1',
            'etapas.*.nome'             => 'required|string|max:255',
            'etapas.*.template_id'      => 'required|exists:email_templates,id',
            'etapas.*.tipo_agendamento' => 'required|in:data_fixa,apos_etapa_anterior,apos_inscricao,imediato',
        ], [
            'nome.required'                 => 'Informe o nome da esteira de comunicação.',
            'etapas.*.nome.required'        => 'Informe o título de cada etapa.',
            'etapas.*.template_id.required' => 'Selecione o template em todas as etapas.',
        ]);

        foreach ($this->etapas as $idx => $et) {
            if ($et['tipo_agendamento'] === 'data_fixa' && empty($et['data_disparo'])) {
                $this->addError("etapas.{$idx}.data_disparo", 'Informe a data e hora do disparo desta etapa.');
                return;
            }
            if (in_array($et['tipo_agendamento'], ['apos_etapa_anterior', 'apos_inscricao'], true) && (empty($et['atraso_valor']) || (int) $et['atraso_valor'] < 1)) {
                $this->addError("etapas.{$idx}.atraso_valor", 'Informe um intervalo válido (mínimo 1).');
                return;
            }

            if (
                $idx > 0
                && in_array($et['filtro_engajamento_anterior'] ?? 'todos', ['clicou', 'nao_clicou'], true)
                && ($et['filtro_link_alvo'] ?? '') === '__custom__'
                && trim((string) ($et['filtro_link_custom'] ?? '')) === ''
            ) {
                $this->addError("etapas.{$idx}.filtro_link_custom", 'Informe a URL ou trecho do link específico para filtrar.');
                return;
            }

            $numEtapa = $idx + 1;
            $canalEtapa = $et['canal_disparo'] ?? 'email';
            $tpl = EmailTemplate::find($et['template_id']);

            if ($tpl) {
                if (!($tpl->status ?? true)) {
                    $this->addError("etapas.{$idx}.template_id", "Etapa #{$numEtapa}: O template '{$tpl->nome}' está inativo.");
                    return;
                }

                $canalTpl = $tpl->canal ?? 'email';
                $compativel = match ($canalEtapa) {
                    'email'    => in_array($canalTpl, ['email', 'ambos'], true),
                    'whatsapp' => in_array($canalTpl, ['whatsapp', 'ambos'], true),
                    'ambos'    => $canalTpl === 'ambos',
                    default    => false,
                };

                if (!$compativel) {
                    $this->addError("etapas.{$idx}.template_id", "Etapa #{$numEtapa}: O template '{$tpl->nome}' ({$canalTpl}) não é compatível com o disparo '{$canalEtapa}'.");
                    return;
                }

                if (in_array($canalEtapa, ['whatsapp', 'ambos'], true) && empty($tpl->suri_template_id)) {
                    $this->addError("etapas.{$idx}.template_id", "Etapa #{$numEtapa}: O template '{$tpl->nome}' não está sincronizado na Suri.");
                    return;
                }
            }
        }

        $statusFinal = (bool) $this->status;
        if ($this->esteiraId) {
            $podePausar = feature('comunicacao.esteira_disparo.pausar')
                && (auth()->user()->hasRole('dev') || auth()->user()->can('comunicacao.esteira_disparo.pausar'));
            if (!$podePausar) {
                $statusFinal = (bool) EsteiraComunicacao::findOrFail($this->esteiraId)->status;
            }
        }

        DB::transaction(function () use ($statusFinal) {
            $dadosEsteira = [
                'nome'                         => $this->nome,
                'descricao'                    => $this->descricao,
                'status'                       => $statusFinal,
                'publico_alvo'                 => $this->publico_alvo,
                'ciclo_id'                     => $this->publico_alvo === 'inscricoes' ? ($this->ciclo_id ?: null) : null,
                'formulario_id'                => $this->publico_alvo === 'formulario_publico' ? ($this->formulario_id ?: null) : null,
                'condicoes'                    => $this->montarArrayCondicoes(),
                'condicao_saida'               => [
                    'sair_ao_concluir_formulario' => $this->sair_ao_concluir_formulario,
                    'status_saida_ids'            => array_values(array_map('strval', $this->status_saida_ids)),
                ],
                'revalidar_condicoes_no_envio' => $this->revalidar_condicoes_no_envio,
                'apenas_horario_comercial'     => $this->apenas_horario_comercial,
                'criado_por'                   => auth()->id(),
            ];

            if ($this->esteiraId) {
                $esteira = EsteiraComunicacao::findOrFail($this->esteiraId);
                $esteira->update($dadosEsteira);
            } else {
                $esteira = EsteiraComunicacao::create($dadosEsteira);
                $this->esteiraId = $esteira->id;
            }

            $idsMantidos = [];
            foreach ($this->etapas as $idx => $et) {
                $dadosEtapa = [
                    'esteira_id'                  => $esteira->id,
                    'ordem'                       => $idx + 1,
                    'nome'                        => $et['nome'],
                    'template_id'                 => (int) $et['template_id'],
                    'canal_disparo'               => $et['canal_disparo'] ?? 'email',
                    'tipo_acao'                   => $et['tipo_acao'] ?? 'enviar_email',
                    'tipo_agendamento'            => ($idx === 0 && $et['tipo_agendamento'] === 'apos_etapa_anterior') ? 'data_fixa' : $et['tipo_agendamento'],
                    'data_disparo'                => $et['tipo_agendamento'] === 'data_fixa' ? $et['data_disparo'] : null,
                    'atraso_valor'                => in_array($et['tipo_agendamento'], ['apos_etapa_anterior', 'apos_inscricao'], true) ? (int) $et['atraso_valor'] : null,
                    'atraso_unidade'              => $et['atraso_unidade'] ?? 'dias',
                    'filtro_engajamento_anterior' => $idx === 0 ? 'todos' : ($et['filtro_engajamento_anterior'] ?? 'todos'),
                    'condicoes_etapa'             => [
                        'variaveis_map'      => $et['variaveis_map'] ?? [],
                        'filtro_link_alvo'   => ($idx > 0 && in_array($et['filtro_engajamento_anterior'] ?? 'todos', ['clicou', 'nao_clicou'], true))
                            ? trim((string) ($et['filtro_link_alvo'] ?? ''))
                            : '',
                        'filtro_link_texto'  => ($idx > 0 && in_array($et['filtro_engajamento_anterior'] ?? 'todos', ['clicou', 'nao_clicou'], true))
                            ? trim((string) ($et['filtro_link_texto'] ?? ''))
                            : '',
                        'filtro_link_custom' => ($idx > 0 && in_array($et['filtro_engajamento_anterior'] ?? 'todos', ['clicou', 'nao_clicou'], true) && ($et['filtro_link_alvo'] ?? '') === '__custom__')
                            ? trim((string) ($et['filtro_link_custom'] ?? ''))
                            : '',
                    ],
                ];

                if (!empty($et['id'])) {
                    $etapaModel = EsteiraEtapa::where('esteira_id', $esteira->id)->find($et['id']);
                    if ($etapaModel) {
                        $etapaModel->update($dadosEtapa);
                        $idsMantidos[] = $etapaModel->id;
                        continue;
                    }
                }

                $novaEtapa = EsteiraEtapa::create($dadosEtapa);
                $idsMantidos[] = $novaEtapa->id;
            }

            EsteiraEtapa::where('esteira_id', $esteira->id)->whereNotIn('id', $idsMantidos)->delete();
        });

        $this->dispatch('sucesso', msg: 'Esteira de disparos configurada e agendada com sucesso!');
        return redirect()->route('esteiras.index');
    }

    public function render()
    {
        return view('livewire.comunicacao.automacao.esteira-form', [
            'templates' => EmailTemplate::ativos()->orderBy('nome')->get(),
            'colunasBanco'     => EmailParserService::getColunasBancoDisponiveis(),
            'ciclos'           => Ciclo::orderBy('id', 'desc')->get(),
            'formularios'      => Formulario::orderBy('id', 'desc')->get(),
            'statusInscricoes' => StatusInscricao::orderBy('nome')->get(),
            'unidadesDb'       => Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->get(),
            'cursosDb'         => Curso::with(['unidades', 'turnosVinculados'])->whereIn('status', ['Ativo', '1', true])->orderBy('nome')->get(),
        ])->layout('components.layouts.app', [
            'title' => $this->esteiraId ? 'Editar Esteira de Disparos' : 'Nova Esteira de Disparos'
        ]);
    }
}