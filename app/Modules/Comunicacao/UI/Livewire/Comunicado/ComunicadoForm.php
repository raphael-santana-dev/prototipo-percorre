<?php

namespace App\Modules\Comunicacao\UI\Livewire\Comunicado;

use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Computed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Models\Ciclo;
use App\Models\User;
use App\Models\Inscricao;
use App\Models\CampoFormulario;
use App\Modules\Student\Domain\Models\Student;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\EmailParserService;
use App\Modules\Comunicacao\Jobs\ProcessarComunicadoJob;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ValidaAcesso;

class ComunicadoForm extends Component
{
    use WithFileUploads, ValidaAcesso;

    public string $canal_envio = 'email'; // 'email', 'whatsapp', 'ambos'
    public $template_id = '';

    public array $destinatarios = [];
    public array $destinatarios_whatsapp = [];
    public array $cc = [];
    public array $bcc = [];

    public $anexos_upload = [];
    public string $tipo_envio = 'imediato';
    public string $data_agendamento = '';

    public array $breadcrumbs = [];

    public string $modo_selecao = 'manual';
    public string $filtro_publico = '';
    public string $filtro_role = '';
    public string $filtro_unidade = '';
    public string $filtro_curso = '';
    public string $filtro_ciclo = '';
    public bool $apenas_matriculados = false;
    public array $regras_dinamicas = [];

    private const SEGMENTOS_COM_CICLO = [
        'inscritos_ciclo',
        'estudantes_ciclo',
        'unidade',
        'curso',
        'respostas_formulario',
    ];

    public function mount(): void
    {
        $this->autorizarTela('comunicacao.comunicados.cadastrar', 'cadastro de comunicado');
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    public function setCanalEnvio(string $canal): void
    {
        if (!in_array($canal, ['email', 'whatsapp', 'ambos'], true)) {
            return;
        }

        $this->canal_envio = $canal;

        if (!empty($this->template_id)) {
            $compativel = $this->templatesCompativeis->contains(fn($t) => (string) $t->id === (string) $this->template_id);
            if (!$compativel) {
                $this->template_id = '';
            }
        }

        $this->resetErrorBag(['template_id', 'destinatarios', 'destinatarios_whatsapp']);
        unset($this->templatesCompativeis, $this->templateSelecionado, $this->alcanceEstimado);
    }

    public function updatedFiltroPublico(string $valor): void
    {
        if (in_array($valor, ['inscritos_ciclo', 'estudantes_ciclo'], true) && empty($this->filtro_ciclo)) {
            $cicloAtivoId = $this->obterIdCicloPadrao();
            if ($cicloAtivoId) {
                $this->filtro_ciclo = (string) $cicloAtivoId;
            }
        }

        if ($valor !== 'estudantes_ciclo') {
            $this->apenas_matriculados = false;
        }

        unset($this->alcanceEstimado);
    }

    public function updatedFiltroCiclo(): void
    {
        unset($this->camposFiltroDisponiveis, $this->alcanceEstimado);
    }

    public function adicionarRegraDinamica(string $conector = 'AND'): void
    {
        $this->modo_selecao = 'dinamico';
        if (empty($this->filtro_publico) || in_array($this->filtro_publico, ['todos', 'grupo'], true)) {
            $this->filtro_publico = 'respostas_formulario';
        }

        $this->regras_dinamicas[] = [
            'conector' => in_array($conector, ['AND', 'OR'], true) ? $conector : 'AND',
            'campo'    => '',
            'operador' => '=',
            'valor'    => '',
        ];

        unset($this->alcanceEstimado);
    }

    public function removerRegraDinamica(int $index): void
    {
        unset($this->regras_dinamicas[$index]);
        $this->regras_dinamicas = array_values($this->regras_dinamicas);
        unset($this->alcanceEstimado);
    }

    public function removerAnexoUpload(int $index): void
    {
        if (isset($this->anexos_upload[$index])) {
            unset($this->anexos_upload[$index]);
            $this->anexos_upload = array_values($this->anexos_upload);
        }
    }

    public static function normalizarTelefone(?string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor);
        $digitos = ltrim($digitos, '0');

        if ($digitos === '') {
            return null;
        }

        $len = strlen($digitos);
        if ($len === 10 || $len === 11) {
            $digitos = '55' . $digitos;
            $len = strlen($digitos);
        }

        if ($len < 12 || $len > 15) {
            return null;
        }

        return $digitos;
    }

    private function temColunaLegado(): bool
    {
        return Cache::remember('schema_inscricoes_has_legado', 3600, fn() => Schema::hasColumn('inscricoes', 'legado'));
    }

    private function colunaTelefoneTabela(string $tabela): ?string
    {
        return Cache::remember("schema_phone_col_{$tabela}_v1", 3600, function () use ($tabela): ?string {
            foreach (['celular', 'telefone', 'whatsapp'] as $col) {
                if (Schema::hasColumn($tabela, $col)) {
                    return $col;
                }
            }

            return null;
        });
    }

    private function obterIdCicloPadrao(): ?int
    {
        $ciclos = $this->ciclosDisponiveis;
        if ($ciclos->isEmpty()) {
            return null;
        }

        $agora   = now();
        $vigente = $ciclos->first(fn($c) => (bool) $c->status && $c->data_inicio <= $agora && $c->data_fim >= $agora);

        return (int) ($vigente ?? $ciclos->first())->id;
    }

    #[Computed]
    public function ciclosDisponiveis()
    {
        return Cache::remember('comunicado_ciclos_lista_v1', 300, fn() =>
            Ciclo::select(['id', 'nome', 'status', 'data_inicio', 'data_fim'])
                ->orderByDesc('id')
                ->get()
        );
    }

    #[Computed]
    public function templatesCompativeis()
    {
        $todos = Cache::remember('comunicado_form_templates_ativos_v2', 120, fn() =>
            EmailTemplate::ativos()
                ->orderBy('nome')
                ->get(['id', 'nome', 'assunto', 'canal', 'suri_template_id'])
        );

        return $todos->filter(function ($tpl) {
            $canalTpl = $tpl->canal ?: 'email';

            return match ($this->canal_envio) {
                'email'    => in_array($canalTpl, ['email', 'ambos'], true),
                'whatsapp' => in_array($canalTpl, ['whatsapp', 'ambos'], true),
                'ambos'    => $canalTpl === 'ambos',
                default    => false,
            };
        })->values();
    }

    #[Computed]
    public function templateSelecionado()
    {
        if (empty($this->template_id)) {
            return null;
        }

        return EmailTemplate::select(['id', 'nome', 'assunto', 'corpo', 'canal', 'suri_template_id'])
            ->find($this->template_id);
    }

    #[Computed]
    public function camposFiltroDisponiveis(): array
    {
        if (empty($this->regras_dinamicas)) {
            return [];
        }

        $cicloKey = $this->filtro_ciclo !== '' ? (string) $this->filtro_ciclo : 'todos';

        return Cache::remember("comunicado_campos_filtro_{$cicloKey}_v1", 300, function () {
            $campos = [
                'fixo:possui_deficiencia'   => '[Fixo] Pessoa com Deficiência (sim/nao)',
                'fixo:natureza_deficiencia' => '[Fixo] Natureza da Deficiência',
                'fixo:estado'               => '[Fixo] Estado (UF)',
                'fixo:cidade'               => '[Fixo] Cidade',
                'fixo:bairro'               => '[Fixo] Bairro',
                'fixo:regiao'               => '[Fixo] Região (centro, norte, sul, leste, oeste)',
                'fixo:etapa_atual'          => '[Fixo] Etapa / Passo Atual (99 = Finalizado)',
            ];

            $queryDin = CampoFormulario::select(['id', 'etapa', 'name', 'label'])
                ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                ->orderBy('etapa')
                ->orderBy('ordem');

            if (!empty($this->filtro_ciclo)) {
                $queryDin->where('ciclo_id', (int) $this->filtro_ciclo);
            }

            foreach ($queryDin->limit(150)->get() as $c) {
                $label = trim(strip_tags((string) $c->label)) ?: $c->name;
                $campos[$c->name] = "Pág. #{$c->etapa} — " . Str::limit($label, 48) . " ({$c->name})";
            }

            return $campos;
        });
    }

    protected function avaliarRegraEmRegistro(object $insc, array $regra): bool
    {
        $campo = trim((string) ($regra['campo'] ?? ''));
        if ($campo === '') {
            return true;
        }

        $op   = (string) ($regra['operador'] ?? '=');
        $alvo = mb_strtolower(trim((string) ($regra['valor'] ?? '')), 'UTF-8');

        if (str_starts_with($campo, 'fixo:')) {
            $col      = substr($campo, 5);
            $valBruto = $insc->{$col} ?? '';
        } else {
            $din = is_array($insc->dados_dinamicos)
                ? $insc->dados_dinamicos
                : (json_decode((string) ($insc->dados_dinamicos ?? '{}'), true) ?: []);
            $valBruto = $din[$campo] ?? '';
        }

        $respostasCandidato = is_array($valBruto)
            ? array_map(fn($v) => mb_strtolower(trim((string) $v), 'UTF-8'), $valBruto)
            : [mb_strtolower(trim((string) $valBruto), 'UTF-8')];

        $respostasCandidato = array_values(array_filter($respostasCandidato, fn($v) => $v !== ''));
        $opcoesAlvo         = array_values(array_filter(array_map(fn($v) => mb_strtolower(trim($v), 'UTF-8'), explode(',', $alvo)), fn($v) => $v !== ''));

        return match ($op) {
            'empty'        => empty($respostasCandidato),
            'not_empty'    => !empty($respostasCandidato),
            '='            => in_array($alvo, $respostasCandidato, true),
            '!='           => !in_array($alvo, $respostasCandidato, true),
            'in'           => !empty(array_intersect($respostasCandidato, $opcoesAlvo)),
            'not_in'       => empty(array_intersect($respostasCandidato, $opcoesAlvo)),
            'contains'     => $alvo !== '' && collect($respostasCandidato)->contains(fn($r) => str_contains($r, $alvo)),
            'not_contains' => $alvo === '' || collect($respostasCandidato)->every(fn($r) => !str_contains($r, $alvo)),
            default        => false,
        };
    }

    protected function montarQueryBaseInscricoes()
    {
        $query = Inscricao::query();

        if ($this->temColunaLegado()) {
            $query->where(function ($q) {
                $q->where('inscricoes.legado', false)->orWhereNull('inscricoes.legado');
            });
        }

        if (!empty($this->filtro_ciclo)) {
            $query->where('inscricoes.ciclo_id', (int) $this->filtro_ciclo);
        }

        if (!empty($this->filtro_unidade) && in_array($this->filtro_publico, ['unidade', 'inscritos_ciclo', 'estudantes_ciclo'], true)) {
            $query->where('inscricoes.unidade_id', (int) $this->filtro_unidade);
        }

        if (!empty($this->filtro_curso) && in_array($this->filtro_publico, ['curso', 'inscritos_ciclo', 'estudantes_ciclo'], true)) {
            $query->where('inscricoes.curso_id', (int) $this->filtro_curso);
        }

        return $query;
    }

    protected function regrasDinamicasValidas(): array
    {
        return array_values(array_filter($this->regras_dinamicas, fn($r) => !empty($r['campo'])));
    }

    /**
     * Filtra registros por regras dinâmicas retornando e-mails, telefones e student_ids únicos.
     *
     * @return array{emails: array<int, string>, whatsapp: array<int, string>, student_ids: array<int, int>}
     */
    protected function filtrarInscricoesPorRegrasDinamicas($query, array $regrasValidas): array
    {
        $cols = [
            'inscricoes.id',
            'inscricoes.email',
            'inscricoes.celular',
            'inscricoes.student_id',
            'inscricoes.possui_deficiencia',
            'inscricoes.natureza_deficiencia',
            'inscricoes.estado',
            'inscricoes.cidade',
            'inscricoes.bairro',
            'inscricoes.regiao',
            'inscricoes.etapa_atual',
            'inscricoes.dados_dinamicos',
        ];

        $emailsSet     = [];
        $phonesSet     = [];
        $studentIdsSet = [];

        foreach ($query->toBase()->select($cols)->cursor() as $row) {
            $passouTudo = null;
            foreach ($regrasValidas as $regra) {
                $passou     = $this->avaliarRegraEmRegistro($row, $regra);
                $conector   = strtoupper((string) ($regra['conector'] ?? 'AND')) === 'OR' ? 'OR' : 'AND';
                $passouTudo = ($passouTudo === null)
                    ? $passou
                    : ($conector === 'OR' ? ($passouTudo || $passou) : ($passouTudo && $passou));
            }

            if ($passouTudo) {
                $mail = mb_strtolower(trim((string) ($row->email ?? '')), 'UTF-8');
                if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                    $emailsSet[$mail] = true;
                }

                $tel = self::normalizarTelefone($row->celular ?? null);
                if ($tel !== null) {
                    $phonesSet[$tel] = true;
                }

                if (!empty($row->student_id)) {
                    $studentIdsSet[(int) $row->student_id] = true;
                }
            }
        }

        return [
            'emails'      => array_keys($emailsSet),
            'whatsapp'    => array_keys($phonesSet),
            'student_ids' => array_keys($studentIdsSet),
        ];
    }

    /**
     * Coleta e-mails e/ou telefones conforme o modo, segmento e canal selecionado.
     *
     * @return array{emails: array<int, string>, whatsapp: array<int, string>}
     */
    private function coletarContatosPorCanal(): array
    {
        $precisaEmail = in_array($this->canal_envio, ['email', 'ambos'], true);
        $precisaWpp   = in_array($this->canal_envio, ['whatsapp', 'ambos'], true);

        if ($this->modo_selecao === 'manual') {
            $emails = [];
            if ($precisaEmail) {
                $emails = array_values(array_unique(array_filter(
                    array_map(fn($e) => mb_strtolower(trim((string) $e), 'UTF-8'), $this->destinatarios),
                    fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)
                )));
            }

            $phones = [];
            if ($precisaWpp) {
                $phones = array_values(array_unique(array_filter(
                    array_map(fn($p) => self::normalizarTelefone((string) $p), $this->destinatarios_whatsapp)
                )));
            }

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        if (empty($this->filtro_publico)) {
            return ['emails' => [], 'whatsapp' => []];
        }

        // Segmentos de Usuários do Sistema (Equipe)
        if (in_array($this->filtro_publico, ['todos', 'grupo'], true)) {
            if ($this->filtro_publico === 'grupo' && empty($this->filtro_role)) {
                return ['emails' => [], 'whatsapp' => []];
            }

            $userQuery = $this->filtro_publico === 'grupo'
                ? User::role($this->filtro_role)
                : User::query();

            $emails = [];
            if ($precisaEmail) {
                $emails = (clone $userQuery)
                    ->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->selectRaw('LOWER(TRIM(email)) AS email_norm')
                    ->distinct()
                    ->pluck('email_norm')
                    ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->values()
                    ->all();
            }

            $phones = [];
            $colTelUser = $this->colunaTelefoneTabela('users');
            if ($precisaWpp && $colTelUser) {
                $brutos = (clone $userQuery)
                    ->whereNotNull($colTelUser)
                    ->where($colTelUser, '!=', '')
                    ->pluck($colTelUser)
                    ->all();

                $phones = array_values(array_unique(array_filter(
                    array_map(fn($p) => self::normalizarTelefone((string) $p), $brutos)
                )));
            }

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        // Segmento: Estudantes (Students) de um Ciclo
        if ($this->filtro_publico === 'estudantes_ciclo') {
            if (empty($this->filtro_ciclo)) {
                return ['emails' => [], 'whatsapp' => []];
            }

            $queryInsc = $this->montarQueryBaseInscricoes()->whereNotNull('inscricoes.student_id');
            $regras    = $this->regrasDinamicasValidas();

            $studentIdsPermitidos = null;
            if (!empty($regras)) {
                $filtrado = $this->filtrarInscricoesPorRegrasDinamicas($queryInsc, $regras);
                $studentIdsPermitidos = $filtrado['student_ids'];
                if (empty($studentIdsPermitidos)) {
                    return ['emails' => [], 'whatsapp' => []];
                }
            }

            $queryStudents = Student::query();
            if ($this->apenas_matriculados) {
                $queryStudents->where('students.matriculado', true);
            }

            if ($studentIdsPermitidos !== null) {
                $queryStudents->whereIn('students.id', $studentIdsPermitidos);
            } else {
                $queryStudents->whereIn('students.id', (clone $queryInsc)->select('inscricoes.student_id'));
            }

            $emails = [];
            if ($precisaEmail) {
                $emails = (clone $queryStudents)
                    ->whereNotNull('students.email')
                    ->where('students.email', '!=', '')
                    ->selectRaw('LOWER(TRIM(students.email)) AS email_norm')
                    ->distinct()
                    ->pluck('email_norm')
                    ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->values()
                    ->all();
            }

            $phones = [];
            if ($precisaWpp) {
                $idsStudentsFinais = (clone $queryStudents)->pluck('students.id')->all();
                if (!empty($idsStudentsFinais)) {
                    $telefonesBrutos = [];

                    $colTelStudent = $this->colunaTelefoneTabela('students');
                    if ($colTelStudent) {
                        $telefonesBrutos = array_merge(
                            $telefonesBrutos,
                            Student::whereIn('id', $idsStudentsFinais)
                                ->whereNotNull($colTelStudent)
                                ->where($colTelStudent, '!=', '')
                                ->pluck($colTelStudent)
                                ->all()
                        );
                    }

                    $telefonesBrutos = array_merge(
                        $telefonesBrutos,
                        (clone $queryInsc)
                            ->whereIn('inscricoes.student_id', $idsStudentsFinais)
                            ->whereNotNull('inscricoes.celular')
                            ->where('inscricoes.celular', '!=', '')
                            ->pluck('inscricoes.celular')
                            ->all()
                    );

                    $phones = array_values(array_unique(array_filter(
                        array_map(fn($p) => self::normalizarTelefone((string) $p), $telefonesBrutos)
                    )));
                }
            }

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        // Segmentos de Inscrições (ciclo, unidade, curso, respostas do formulário)
        if (in_array($this->filtro_publico, ['inscritos_ciclo', 'unidade', 'curso', 'respostas_formulario'], true)) {
            if ($this->filtro_publico === 'inscritos_ciclo' && empty($this->filtro_ciclo)) {
                return ['emails' => [], 'whatsapp' => []];
            }
            if ($this->filtro_publico === 'unidade' && empty($this->filtro_unidade)) {
                return ['emails' => [], 'whatsapp' => []];
            }
            if ($this->filtro_publico === 'curso' && empty($this->filtro_curso)) {
                return ['emails' => [], 'whatsapp' => []];
            }

            $query  = $this->montarQueryBaseInscricoes();
            $regras = $this->regrasDinamicasValidas();

            if (!empty($regras)) {
                $filtrado = $this->filtrarInscricoesPorRegrasDinamicas($query, $regras);

                return [
                    'emails'   => $precisaEmail ? $filtrado['emails'] : [],
                    'whatsapp' => $precisaWpp ? $filtrado['whatsapp'] : [],
                ];
            }

            $emails = [];
            if ($precisaEmail) {
                $emails = (clone $query)
                    ->whereNotNull('inscricoes.email')
                    ->where('inscricoes.email', '!=', '')
                    ->selectRaw('LOWER(TRIM(inscricoes.email)) AS email_norm')
                    ->distinct()
                    ->pluck('email_norm')
                    ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->values()
                    ->all();
            }

            $phones = [];
            if ($precisaWpp) {
                $brutos = (clone $query)
                    ->whereNotNull('inscricoes.celular')
                    ->where('inscricoes.celular', '!=', '')
                    ->pluck('inscricoes.celular')
                    ->all();

                $phones = array_values(array_unique(array_filter(
                    array_map(fn($p) => self::normalizarTelefone((string) $p), $brutos)
                )));
            }

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        return ['emails' => [], 'whatsapp' => []];
    }

    #[Computed]
    public function alcanceEstimado(): array
    {
        $contatos = $this->coletarContatosPorCanal();
        $qtdEmail = count($contatos['emails']);
        $qtdWpp   = count($contatos['whatsapp']);

        return [
            'emails'   => $qtdEmail,
            'whatsapp' => $qtdWpp,
            'total'    => $qtdEmail + $qtdWpp,
        ];
    }

    public function salvar()
    {
        if (!$this->autorizarAcao('comunicacao.comunicados.cadastrar', 'disparar ou agendar comunicado')) {
            return null;
        }

        $this->validate([
            'canal_envio'     => 'required|in:email,whatsapp,ambos',
            'template_id'     => 'required|exists:email_templates,id',
            'anexos_upload.*' => 'max:10240',
            'data_agendamento' => $this->tipo_envio === 'agendado' ? 'required|date|after_or_equal:now' : 'nullable',
        ], [
            'template_id.required'            => 'Selecione um template compatível para o comunicado.',
            'data_agendamento.required'       => 'Informe a data e hora para o envio programado.',
            'data_agendamento.after_or_equal' => 'A data de agendamento não pode estar no passado.',
        ]);

        $template   = EmailTemplate::findOrFail($this->template_id);
        $canalTpl   = $template->canal ?: 'email';
        $compativel = match ($this->canal_envio) {
            'email'    => in_array($canalTpl, ['email', 'ambos'], true),
            'whatsapp' => in_array($canalTpl, ['whatsapp', 'ambos'], true),
            'ambos'    => $canalTpl === 'ambos',
            default    => false,
        };

        if (!$compativel) {
            $this->addError('template_id', 'O template escolhido não é compatível com o canal de disparo selecionado.');
            return null;
        }

        $enviarEmail = in_array($this->canal_envio, ['email', 'ambos'], true);
        $enviarWpp   = in_array($this->canal_envio, ['whatsapp', 'ambos'], true);

        if ($enviarWpp && empty($template->suri_template_id)) {
            $this->addError('template_id', 'Este template não possui ID sincronizado na Suri para disparo via WhatsApp.');
            return null;
        }

        $this->cc  = $enviarEmail ? array_values(array_filter(array_map('trim', $this->cc), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))) : [];
        $this->bcc = $enviarEmail ? array_values(array_filter(array_map('trim', $this->bcc), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))) : [];

        $contatos     = $this->coletarContatosPorCanal();
        $emailsFinais = $contatos['emails'];
        $phonesFinais = $contatos['whatsapp'];

        if ($this->canal_envio === 'email' && empty($emailsFinais)) {
            $this->addError('destinatarios', 'Informe ou filtre pelo menos 1 e-mail válido para o disparo.');
            return null;
        }

        if ($this->canal_envio === 'whatsapp' && empty($phonesFinais)) {
            $this->addError('destinatarios_whatsapp', 'Informe ou filtre pelo menos 1 número de WhatsApp válido (com DDD).');
            return null;
        }

        if ($this->canal_envio === 'ambos' && empty($emailsFinais) && empty($phonesFinais)) {
            $this->addError('destinatarios', 'Nenhum e-mail ou número de WhatsApp válido foi encontrado para o disparo.');
            return null;
        }

        $caminhosAnexos = [];
        if ($enviarEmail && !empty($this->anexos_upload)) {
            foreach ($this->anexos_upload as $anexo) {
                $caminhosAnexos[] = $anexo->store('comunicados/anexos', 'public');
            }
        }

        $dataEnvio   = $this->tipo_envio === 'agendado' ? Carbon::parse($this->data_agendamento) : now();
        $temLegado   = $this->temColunaLegado();
        $operador    = auth()->user()?->name ?? 'Sistema';
        $colsLogMeta = Cache::remember('schema_com_logs_meta_comunicado_v2', 3600, fn() => [
            'inscricao_id'   => Schema::hasColumn('comunicacao_logs', 'inscricao_id'),
            'template_id'    => Schema::hasColumn('comunicacao_logs', 'template_id'),
            'template_nome'  => Schema::hasColumn('comunicacao_logs', 'template_nome'),
            'tracking_token' => Schema::hasColumn('comunicacao_logs', 'tracking_token'),
            'canal'          => Schema::hasColumn('comunicacao_logs', 'canal'),
            'usuario_nome'   => Schema::hasColumn('comunicacao_logs', 'usuario_nome'),
            'gatilho'        => Schema::hasColumn('comunicacao_logs', 'gatilho'),
        ]);

        $destinatariosResumo = array_values(array_unique(array_merge($emailsFinais, $phonesFinais)));

        $comunicado = DB::transaction(function () use (
            $destinatariosResumo,
            $emailsFinais,
            $phonesFinais,
            $caminhosAnexos,
            $dataEnvio,
            $template,
            $temLegado,
            $operador,
            $colsLogMeta,
            $enviarWpp
        ) {
            $comunicado = Comunicado::create([
                'template_id'      => $template->id,
                'inscricao_id'     => null,
                'destinatarios'    => $destinatariosResumo,
                'cc'               => $this->cc,
                'bcc'              => $this->bcc,
                'anexos'           => $caminhosAnexos,
                'data_agendamento' => $dataEnvio,
                'status'           => 'pendente',
            ]);

            $agora      = now();
            $anexosJson = json_encode($caminhosAnexos, JSON_UNESCAPED_UNICODE);

            // =================================================================
            // 1. LOGS DE E-MAIL EM LOTE
            // =================================================================
            foreach (array_chunk($emailsFinais, 300) as $chunkEmails) {
                $placeholders = implode(',', array_fill(0, count($chunkEmails), '?'));

                $usersMap = User::whereRaw("LOWER(email) IN ({$placeholders})", $chunkEmails)
                    ->get()
                    ->keyBy(fn($u) => mb_strtolower(trim((string) $u->email), 'UTF-8'));

                $studentsMap = Student::whereRaw("LOWER(email) IN ({$placeholders})", $chunkEmails)
                    ->get()
                    ->keyBy(fn($s) => mb_strtolower(trim((string) $s->email), 'UTF-8'));

                $inscQuery = Inscricao::with([
                    'curso:id,nome',
                    'unidade:id,nome',
                    'turno:id,nome',
                    'ciclo:id,nome',
                    'statusInscricao:id,nome',
                ])->whereRaw("LOWER(email) IN ({$placeholders})", $chunkEmails);

                if ($temLegado) {
                    $inscQuery->where(function ($q) {
                        $q->where('legado', false)->orWhereNull('legado');
                    });
                }

                if (!empty($this->filtro_ciclo)) {
                    $inscQuery->where('ciclo_id', (int) $this->filtro_ciclo);
                }

                $inscricoesMap = [];
                foreach ($inscQuery->orderByDesc('id')->get() as $insc) {
                    $keyMail = mb_strtolower(trim((string) $insc->email), 'UTF-8');
                    if (!isset($inscricoesMap[$keyMail])) {
                        $inscricoesMap[$keyMail] = $insc;
                    }
                }

                $loteLogs = [];
                foreach ($chunkEmails as $email) {
                    $user      = $usersMap->get($email);
                    $student   = $studentsMap->get($email);
                    $inscricao = $inscricoesMap[$email] ?? null;

                    $extras = array_filter([
                        'user'               => $user,
                        'student'            => $student,
                        'disparado_por_nome' => $operador,
                        'link_retomada_url'  => $inscricao
                            ? route('inscricao.retomar', ['token' => Crypt::encrypt($inscricao->id)])
                            : null,
                    ]);

                    $linha = [
                        'comunicado_id'    => $comunicado->id,
                        'origem'           => 'comunicado',
                        'destinatario'     => $email,
                        'assunto'          => EmailParserService::parseTexto($template->assunto ?: $template->nome, $inscricao, $extras, $template),
                        'corpo'            => EmailParserService::parseTexto($template->corpo, $inscricao, $extras, $template),
                        'anexos'           => $anexosJson,
                        'data_agendamento' => $dataEnvio,
                        'status'           => 'pendente',
                        'created_at'       => $agora,
                        'updated_at'       => $agora,
                    ];

                    if ($colsLogMeta['inscricao_id'])   $linha['inscricao_id']   = $inscricao?->id;
                    if ($colsLogMeta['template_id'])    $linha['template_id']    = $template->id;
                    if ($colsLogMeta['template_nome'])  $linha['template_nome']  = $template->nome . ($enviarWpp ? ' (E-mail)' : '');
                    if ($colsLogMeta['tracking_token']) $linha['tracking_token'] = (string) Str::uuid();
                    if ($colsLogMeta['canal'])          $linha['canal']          = 'email';
                    if ($colsLogMeta['usuario_nome'])   $linha['usuario_nome']   = $operador;
                    if ($colsLogMeta['gatilho'])        $linha['gatilho']        = 'comunicado.manual';

                    $loteLogs[] = $linha;
                }

                if (!empty($loteLogs)) {
                    ComunicacaoLog::insert($loteLogs);
                }
            }

            // =================================================================
            // 2. LOGS DE WHATSAPP (SURI) EM LOTE
            // =================================================================
            foreach (array_chunk($phonesFinais, 300) as $chunkPhones) {
                $variantesBusca = [];
                foreach ($chunkPhones as $phoneNorm) {
                    $variantesBusca[] = $phoneNorm;
                    if (str_starts_with($phoneNorm, '55') && in_array(strlen($phoneNorm), [12, 13], true)) {
                        $variantesBusca[] = substr($phoneNorm, 2);
                    }
                }
                $variantesBusca = array_values(array_unique($variantesBusca));
                $placeholders   = implode(',', array_fill(0, count($variantesBusca), '?'));

                $inscQuery = Inscricao::with([
                    'curso:id,nome',
                    'unidade:id,nome',
                    'turno:id,nome',
                    'ciclo:id,nome',
                    'statusInscricao:id,nome',
                ])->whereRaw("REGEXP_REPLACE(COALESCE(celular, ''), '[^0-9]', '', 'g') IN ({$placeholders})", $variantesBusca);

                if ($temLegado) {
                    $inscQuery->where(function ($q) {
                        $q->where('legado', false)->orWhereNull('legado');
                    });
                }

                if (!empty($this->filtro_ciclo)) {
                    $inscQuery->where('ciclo_id', (int) $this->filtro_ciclo);
                }

                $inscPorFone = [];
                foreach ($inscQuery->orderByDesc('id')->get() as $insc) {
                    $foneNorm = self::normalizarTelefone($insc->celular);
                    if ($foneNorm && !isset($inscPorFone[$foneNorm])) {
                        $inscPorFone[$foneNorm] = $insc;
                    }
                }

                $loteWpp = [];
                foreach ($chunkPhones as $phoneNorm) {
                    $inscricao = $inscPorFone[$phoneNorm] ?? null;

                    $extras = array_filter([
                        'celular'            => $phoneNorm,
                        'telefone'           => $phoneNorm,
                        'disparado_por_nome' => $operador,
                        'link_retomada_url'  => $inscricao
                            ? route('inscricao.retomar', ['token' => Crypt::encrypt($inscricao->id)])
                            : null,
                    ]);

                    $linha = [
                        'comunicado_id'    => $comunicado->id,
                        'origem'           => 'comunicado',
                        'destinatario'     => $phoneNorm,
                        'assunto'          => 'WhatsApp: ' . $template->nome,
                        'corpo'            => EmailParserService::parseTexto($template->corpo, $inscricao, $extras, $template),
                        'anexos'           => '[]',
                        'data_agendamento' => $dataEnvio,
                        'status'           => 'pendente',
                        'created_at'       => $agora,
                        'updated_at'       => $agora,
                    ];

                    if ($colsLogMeta['inscricao_id'])   $linha['inscricao_id']   = $inscricao?->id;
                    if ($colsLogMeta['template_id'])    $linha['template_id']    = $template->id;
                    if ($colsLogMeta['template_nome'])  $linha['template_nome']  = $template->nome . ' (WhatsApp)';
                    if ($colsLogMeta['tracking_token']) $linha['tracking_token'] = null;
                    if ($colsLogMeta['canal'])          $linha['canal']          = 'whatsapp';
                    if ($colsLogMeta['usuario_nome'])   $linha['usuario_nome']   = $operador;
                    if ($colsLogMeta['gatilho'])        $linha['gatilho']        = 'comunicado.manual';

                    $loteWpp[] = $linha;
                }

                if (!empty($loteWpp)) {
                    ComunicacaoLog::insert($loteWpp);
                }
            }

            return $comunicado;
        });

        if ($this->tipo_envio === 'imediato') {
            ProcessarComunicadoJob::dispatch($comunicado);
        }

        $resumoPartes = [];
        if (count($emailsFinais) > 0) $resumoPartes[] = count($emailsFinais) . ' e-mail(s)';
        if (count($phonesFinais) > 0) $resumoPartes[] = count($phonesFinais) . ' WhatsApp(s)';
        $resumoStr = implode(' e ', $resumoPartes);

        $this->dispatch('sucesso', msg: $this->tipo_envio === 'agendado'
            ? "Comunicado agendado com sucesso ({$resumoStr})!"
            : "Disparo colocado na fila de envio ({$resumoStr})!");

        return redirect()->route('comunicados.index');
    }

    public function render()
    {
        $precisaCatalogos = $this->modo_selecao === 'dinamico';

        $catalogos = $precisaCatalogos
            ? Cache::remember('comunicado_form_catalogos_v1', 300, fn() => [
                'roles'    => DB::table('roles')->orderBy('name')->get(['id', 'name']),
                'unidades' => DB::table('unidades')->orderBy('nome')->get(['id', 'nome']),
                'cursos'   => DB::table('cursos')->orderBy('nome')->get(['id', 'nome']),
            ])
            : ['roles' => collect(), 'unidades' => collect(), 'cursos' => collect()];

        return view('livewire.comunicacao.comunicado.comunicado-form', [
            'templates'           => $this->templatesCompativeis,
            'ciclosDisponiveis'   => $this->ciclosDisponiveis,
            'rolesDisponiveis'    => $catalogos['roles'],
            'unidadesDisponiveis' => $catalogos['unidades'],
            'cursosDisponiveis'   => $catalogos['cursos'],
            'segmentosComCiclo'   => self::SEGMENTOS_COM_CICLO,
            'usersTemTelefone'    => $this->colunaTelefoneTabela('users') !== null,
        ])->layout('components.layouts.app', ['title' => 'Novo Disparo de Comunicado']);
    }
}