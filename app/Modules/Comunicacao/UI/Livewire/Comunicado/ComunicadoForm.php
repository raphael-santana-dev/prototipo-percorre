<?php

namespace App\Modules\Comunicacao\UI\Livewire\Comunicado;

use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Computed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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

    public $template_id = '';

    public array $destinatarios = [];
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

        unset($this->totalDestinatariosEstimado);
    }

    public function updatedFiltroCiclo(): void
    {
        unset($this->camposFiltroDisponiveis, $this->totalDestinatariosEstimado);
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

        unset($this->totalDestinatariosEstimado);
    }

    public function removerRegraDinamica(int $index): void
    {
        unset($this->regras_dinamicas[$index]);
        $this->regras_dinamicas = array_values($this->regras_dinamicas);
        unset($this->totalDestinatariosEstimado);
    }

    public function removerAnexoUpload(int $index): void
    {
        if (isset($this->anexos_upload[$index])) {
            unset($this->anexos_upload[$index]);
            $this->anexos_upload = array_values($this->anexos_upload);
        }
    }

    private function temColunaLegado(): bool
    {
        return Cache::remember('schema_inscricoes_has_legado', 3600, fn() => Schema::hasColumn('inscricoes', 'legado'));
    }

    private function obterIdCicloPadrao(): ?int
    {
        $ciclos = $this->ciclosDisponiveis;
        if ($ciclos->isEmpty()) {
            return null;
        }

        $agora = now();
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

    #[Computed]
    public function templateSelecionado()
    {
        if (empty($this->template_id)) {
            return null;
        }

        return EmailTemplate::select(['id', 'nome', 'assunto', 'corpo', 'canal'])->find($this->template_id);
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

    protected function filtrarRegistrosPorRegrasDinamicas($query, array $regrasValidas, string $campoRetorno = 'email'): array
    {
        $cols = [
            'inscricoes.id',
            'inscricoes.email',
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

        $resultado = [];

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
                if ($campoRetorno === 'student_id') {
                    if (!empty($row->student_id)) {
                        $resultado[(int) $row->student_id] = true;
                    }
                } else {
                    $mail = mb_strtolower(trim((string) ($row->email ?? '')), 'UTF-8');
                    if ($mail !== '') {
                        $resultado[$mail] = true;
                    }
                }
            }
        }

        return array_keys($resultado);
    }

    protected function obterQueryStudentsFiltrados()
    {
        $queryInsc = $this->montarQueryBaseInscricoes()->whereNotNull('inscricoes.student_id');
        $regras    = $this->regrasDinamicasValidas();

        $queryStudents = Student::query()
            ->whereNotNull('students.email')
            ->where('students.email', '!=', '');

        if ($this->apenas_matriculados) {
            $queryStudents->where('students.matriculado', true);
        }

        if (empty($regras)) {
            return $queryStudents->whereIn('students.id', $queryInsc->select('inscricoes.student_id'));
        }

        $studentIds = $this->filtrarRegistrosPorRegrasDinamicas($queryInsc, $regras, 'student_id');
        if (empty($studentIds)) {
            return $queryStudents->whereRaw('1 = 0');
        }

        return $queryStudents->whereIn('students.id', $studentIds);
    }

    protected function obterEmailsInscricoesFiltradas(): array
    {
        $query = $this->montarQueryBaseInscricoes()
            ->whereNotNull('inscricoes.email')
            ->where('inscricoes.email', '!=', '');

        $regrasValidas = $this->regrasDinamicasValidas();

        if (empty($regrasValidas)) {
            return $query
                ->selectRaw('LOWER(TRIM(inscricoes.email)) AS email_norm')
                ->distinct()
                ->pluck('email_norm')
                ->filter()
                ->values()
                ->all();
        }

        return $this->filtrarRegistrosPorRegrasDinamicas($query, $regrasValidas, 'email');
    }

    protected function obterEmailsStudentsFiltrados(): array
    {
        return $this->obterQueryStudentsFiltrados()
            ->selectRaw('LOWER(TRIM(students.email)) AS email_norm')
            ->distinct()
            ->pluck('email_norm')
            ->filter()
            ->values()
            ->all();
    }

    #[Computed]
    public function totalDestinatariosEstimado(): int
    {
        if ($this->modo_selecao === 'manual') {
            return count(array_filter($this->destinatarios));
        }

        if ($this->filtro_publico === 'todos') {
            return (int) User::whereNotNull('email')
                ->where('email', '!=', '')
                ->selectRaw('COUNT(DISTINCT LOWER(TRIM(email))) AS total')
                ->value('total');
        }

        if ($this->filtro_publico === 'grupo' && !empty($this->filtro_role)) {
            return (int) User::role($this->filtro_role)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->selectRaw('COUNT(DISTINCT LOWER(TRIM(email))) AS total')
                ->value('total');
        }

        if ($this->filtro_publico === 'estudantes_ciclo') {
            if (empty($this->filtro_ciclo)) {
                return 0;
            }

            return (int) $this->obterQueryStudentsFiltrados()
                ->selectRaw('COUNT(DISTINCT LOWER(TRIM(students.email))) AS total')
                ->value('total');
        }

        if (in_array($this->filtro_publico, ['inscritos_ciclo', 'unidade', 'curso', 'respostas_formulario'], true)) {
            if ($this->filtro_publico === 'inscritos_ciclo' && empty($this->filtro_ciclo)) {
                return 0;
            }
            if ($this->filtro_publico === 'unidade' && empty($this->filtro_unidade)) {
                return 0;
            }
            if ($this->filtro_publico === 'curso' && empty($this->filtro_curso)) {
                return 0;
            }

            $regrasValidas = $this->regrasDinamicasValidas();
            if (empty($regrasValidas)) {
                return (int) $this->montarQueryBaseInscricoes()
                    ->whereNotNull('inscricoes.email')
                    ->where('inscricoes.email', '!=', '')
                    ->selectRaw('COUNT(DISTINCT LOWER(TRIM(inscricoes.email))) AS total')
                    ->value('total');
            }

            return count($this->obterEmailsInscricoesFiltradas());
        }

        return 0;
    }

    private function coletarDestinatariosFinais(): array
    {
        if ($this->modo_selecao === 'manual') {
            return array_values(array_unique(array_filter(
                array_map(fn($e) => mb_strtolower(trim((string) $e), 'UTF-8'), $this->destinatarios)
            )));
        }

        $emails = match ($this->filtro_publico) {
            'todos' => User::whereNotNull('email')
                ->where('email', '!=', '')
                ->selectRaw('LOWER(TRIM(email)) AS email_norm')
                ->distinct()
                ->pluck('email_norm')
                ->all(),

            'grupo' => !empty($this->filtro_role)
                ? User::role($this->filtro_role)
                    ->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->selectRaw('LOWER(TRIM(email)) AS email_norm')
                    ->distinct()
                    ->pluck('email_norm')
                    ->all()
                : [],

            'estudantes_ciclo' => !empty($this->filtro_ciclo)
                ? $this->obterEmailsStudentsFiltrados()
                : [],

            'inscritos_ciclo' => !empty($this->filtro_ciclo)
                ? $this->obterEmailsInscricoesFiltradas()
                : [],

            'unidade' => !empty($this->filtro_unidade)
                ? $this->obterEmailsInscricoesFiltradas()
                : [],

            'curso' => !empty($this->filtro_curso)
                ? $this->obterEmailsInscricoesFiltradas()
                : [],

            'respostas_formulario' => $this->obterEmailsInscricoesFiltradas(),

            default => [],
        };

        return array_values(array_unique(array_filter($emails, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    public function salvar()
    {
        if (!$this->autorizarAcao('comunicacao.comunicados.cadastrar', 'disparar ou agendar comunicado')) {
            return null;
        }

        $this->cc            = array_values(array_filter(array_map('trim', $this->cc)));
        $this->bcc           = array_values(array_filter(array_map('trim', $this->bcc)));
        $destinatariosFinais = $this->coletarDestinatariosFinais();

        if ($this->modo_selecao === 'dinamico') {
            $this->destinatarios = $destinatariosFinais;
        } else {
            $this->destinatarios = array_values(array_filter(array_map('trim', $this->destinatarios)));
            $destinatariosFinais = $this->destinatarios;
        }

        $regras = [
            'template_id'     => 'required|exists:email_templates,id',
            'destinatarios'   => 'required|array|min:1',
            'destinatarios.*' => 'email',
            'anexos_upload.*' => 'max:10240',
        ];

        if ($this->tipo_envio === 'agendado') {
            $regras['data_agendamento'] = 'required|date|after_or_equal:now';
        }

        $this->validate($regras, [
            'template_id.required'            => 'Selecione um template para o comunicado.',
            'destinatarios.required'          => 'Nenhum destinatário válido foi encontrado ou informado.',
            'destinatarios.min'               => 'Informe pelo menos 1 destinatário para realizar o disparo.',
            'data_agendamento.required'       => 'Informe a data e hora para o envio programado.',
            'data_agendamento.after_or_equal' => 'A data de agendamento não pode estar no passado.',
        ]);

        $caminhosAnexos = [];
        if (!empty($this->anexos_upload)) {
            foreach ($this->anexos_upload as $anexo) {
                $caminhosAnexos[] = $anexo->store('comunicados/anexos', 'public');
            }
        }

        $dataEnvio   = $this->tipo_envio === 'agendado' ? Carbon::parse($this->data_agendamento) : now();
        $template    = EmailTemplate::findOrFail($this->template_id);
        $temLegado   = $this->temColunaLegado();
        $colsLogMeta = Cache::remember('schema_com_logs_meta_comunicado_v1', 3600, fn() => [
            'inscricao_id'   => Schema::hasColumn('comunicacao_logs', 'inscricao_id'),
            'template_nome'  => Schema::hasColumn('comunicacao_logs', 'template_nome'),
            'tracking_token' => Schema::hasColumn('comunicacao_logs', 'tracking_token'),
        ]);

        $comunicado = DB::transaction(function () use ($destinatariosFinais, $caminhosAnexos, $dataEnvio, $template, $temLegado, $colsLogMeta) {
            $comunicado = Comunicado::create([
                'template_id'      => $this->template_id,
                'inscricao_id'     => null,
                'destinatarios'    => $destinatariosFinais,
                'cc'               => $this->cc,
                'bcc'              => $this->bcc,
                'anexos'           => $caminhosAnexos,
                'data_agendamento' => $dataEnvio,
                'status'           => 'pendente',
            ]);

            $agora      = now();
            $anexosJson = json_encode($caminhosAnexos, JSON_UNESCAPED_UNICODE);

            // Carregamento e inserção em lote (elimina N+1 de User/Inscricao/Student e INSERT individual)
            foreach (array_chunk($destinatariosFinais, 300) as $chunkEmails) {
                $emailsLower = array_values(array_unique(array_map(
                    fn($e) => mb_strtolower(trim($e), 'UTF-8'),
                    $chunkEmails
                )));

                $placeholders = implode(',', array_fill(0, count($emailsLower), '?'));

                $usersMap = User::whereRaw("LOWER(email) IN ({$placeholders})", $emailsLower)
                    ->get()
                    ->keyBy(fn($u) => mb_strtolower(trim((string) $u->email), 'UTF-8'));

                $studentsMap = Student::whereRaw("LOWER(email) IN ({$placeholders})", $emailsLower)
                    ->get()
                    ->keyBy(fn($s) => mb_strtolower(trim((string) $s->email), 'UTF-8'));

                $inscQuery = Inscricao::with([
                    'curso:id,nome',
                    'unidade:id,nome',
                    'turno:id,nome',
                    'ciclo:id,nome',
                    'statusInscricao:id,nome',
                ])->whereRaw("LOWER(email) IN ({$placeholders})", $emailsLower);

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
                    $emailLower = mb_strtolower(trim($email), 'UTF-8');
                    $user       = $usersMap->get($emailLower);
                    $student    = $studentsMap->get($emailLower);
                    $inscricao  = $inscricoesMap[$emailLower] ?? null;
                    $extras     = array_filter(['user' => $user, 'student' => $student]);

                    $linha = [
                        'comunicado_id'    => $comunicado->id,
                        'origem'           => 'comunicado',
                        'destinatario'     => $email,
                        'assunto'          => EmailParserService::parseTexto($template->assunto, $inscricao, $extras),
                        'corpo'            => EmailParserService::parseTexto($template->corpo, $inscricao, $extras),
                        'anexos'           => $anexosJson,
                        'data_agendamento' => $dataEnvio,
                        'status'           => 'pendente',
                        'created_at'       => $agora,
                        'updated_at'       => $agora,
                    ];

                    if ($colsLogMeta['inscricao_id']) {
                        $linha['inscricao_id'] = $inscricao?->id;
                    }
                    if ($colsLogMeta['template_nome']) {
                        $linha['template_nome'] = $template->nome;
                    }
                    if ($colsLogMeta['tracking_token']) {
                        $linha['tracking_token'] = (string) Str::uuid();
                    }

                    $loteLogs[] = $linha;
                }

                if (!empty($loteLogs)) {
                    ComunicacaoLog::insert($loteLogs);
                }
            }

            return $comunicado;
        });

        if ($this->tipo_envio === 'imediato') {
            ProcessarComunicadoJob::dispatch($comunicado);
        }

        $this->dispatch('sucesso', msg: $this->tipo_envio === 'agendado'
            ? 'Comunicado agendado com sucesso!'
            : 'Disparo colocado na fila de envio!');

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

        $templates = Cache::remember('comunicado_form_templates_ativos_v1', 120, fn() =>
            EmailTemplate::ativos()
                ->orderBy('nome')
                ->get(['id', 'nome', 'assunto', 'canal'])
        );

        return view('livewire.comunicacao.comunicado.comunicado-form', [
            'templates'           => $templates,
            'ciclosDisponiveis'   => $this->ciclosDisponiveis,
            'rolesDisponiveis'    => $catalogos['roles'],
            'unidadesDisponiveis' => $catalogos['unidades'],
            'cursosDisponiveis'   => $catalogos['cursos'],
            'segmentosComCiclo'   => self::SEGMENTOS_COM_CICLO,
        ])->layout('components.layouts.app', ['title' => 'Novo Disparo de Comunicado']);
    }
}