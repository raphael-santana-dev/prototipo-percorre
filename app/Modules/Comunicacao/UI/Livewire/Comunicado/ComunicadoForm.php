<?php

namespace App\Modules\Comunicacao\UI\Livewire\Comunicado;

use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Computed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Ciclo;
use App\Models\User;
use App\Models\Inscricao;
use App\Modules\Student\Domain\Models\Student;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Services\AvaliadorRegrasService;
use App\Modules\Comunicacao\Services\CanalDisparoService;
use App\Modules\Comunicacao\Services\ComunicacaoSchemaService;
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
        return CanalDisparoService::normalizarTelefone($valor);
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
        $todos = Cache::remember('com_templates_ativos_select_v1', 120, fn() =>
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

        return AvaliadorRegrasService::camposDisponiveisParaFiltro(
            cicloId: $this->filtro_ciclo !== '' ? (int) $this->filtro_ciclo : null,
            incluirFixos: true
        );
    }

    protected function montarQueryBaseInscricoes()
    {
        $query = Inscricao::query();

        if (ComunicacaoSchemaService::temColuna('inscricoes', 'legado')) {
            $query->where(fn($q) => $q->where('inscricoes.legado', false)->orWhereNull('inscricoes.legado'));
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
     * @return array{emails: array<int, string>, whatsapp: array<int, string>, student_ids: array<int, int>}
     */
    protected function filtrarInscricoesPorRegrasDinamicas($query, array $regrasValidas): array
    {
        $cols = [
            'inscricoes.id',
            'inscricoes.email',
            'inscricoes.celular',
            'inscricoes.student_id',
            'inscricoes.unidade_id',
            'inscricoes.curso_id',
            'inscricoes.turno_id',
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
            if (!AvaliadorRegrasService::avaliar($regrasValidas, $row)) {
                continue;
            }

            $mail = CanalDisparoService::normalizarEmail($row->email ?? null);
            if ($mail !== '') {
                $emailsSet[$mail] = true;
            }

            $tel = CanalDisparoService::normalizarTelefone($row->celular ?? null);
            if ($tel !== null) {
                $phonesSet[$tel] = true;
            }

            if (!empty($row->student_id)) {
                $studentIdsSet[(int) $row->student_id] = true;
            }
        }

        return [
            'emails'      => array_keys($emailsSet),
            'whatsapp'    => array_keys($phonesSet),
            'student_ids' => array_keys($studentIdsSet),
        ];
    }

    /**
     * @return array{emails: array<int, string>, whatsapp: array<int, string>}
     */
    private function coletarContatosPorCanal(): array
    {
        $precisaEmail = in_array($this->canal_envio, ['email', 'ambos'], true);
        $precisaWpp   = in_array($this->canal_envio, ['whatsapp', 'ambos'], true);

        if ($this->modo_selecao === 'manual') {
            $emails = $precisaEmail
                ? array_values(array_unique(array_filter(array_map(fn($e) => CanalDisparoService::normalizarEmail((string) $e), $this->destinatarios))))
                : [];

            $phones = $precisaWpp
                ? array_values(array_unique(array_filter(array_map(fn($p) => CanalDisparoService::normalizarTelefone((string) $p), $this->destinatarios_whatsapp))))
                : [];

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        if (empty($this->filtro_publico)) {
            return ['emails' => [], 'whatsapp' => []];
        }

        // Usuários do Sistema (Equipe)
        if (in_array($this->filtro_publico, ['todos', 'grupo'], true)) {
            if ($this->filtro_publico === 'grupo' && empty($this->filtro_role)) {
                return ['emails' => [], 'whatsapp' => []];
            }

            $userQuery = $this->filtro_publico === 'grupo' ? User::role($this->filtro_role) : User::query();

            $emails = $precisaEmail
                ? (clone $userQuery)
                    ->whereNotNull('email')->where('email', '!=', '')
                    ->selectRaw('LOWER(TRIM(email)) AS email_norm')->distinct()
                    ->pluck('email_norm')
                    ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->values()->all()
                : [];

            $phones     = [];
            $colTelUser = ComunicacaoSchemaService::colunaTelefone('users');
            if ($precisaWpp && $colTelUser) {
                $brutos = (clone $userQuery)->whereNotNull($colTelUser)->where($colTelUser, '!=', '')->pluck($colTelUser)->all();
                $phones = array_values(array_unique(array_filter(array_map(fn($p) => CanalDisparoService::normalizarTelefone((string) $p), $brutos))));
            }

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        // Estudantes (Students) de um Ciclo
        if ($this->filtro_publico === 'estudantes_ciclo') {
            if (empty($this->filtro_ciclo)) {
                return ['emails' => [], 'whatsapp' => []];
            }

            $queryInsc            = $this->montarQueryBaseInscricoes()->whereNotNull('inscricoes.student_id');
            $regras               = $this->regrasDinamicasValidas();
            $studentIdsPermitidos = null;

            if (!empty($regras)) {
                $filtrado             = $this->filtrarInscricoesPorRegrasDinamicas($queryInsc, $regras);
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

            $emails = $precisaEmail
                ? (clone $queryStudents)
                    ->whereNotNull('students.email')->where('students.email', '!=', '')
                    ->selectRaw('LOWER(TRIM(students.email)) AS email_norm')->distinct()
                    ->pluck('email_norm')
                    ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->values()->all()
                : [];

            $phones = [];
            if ($precisaWpp) {
                $idsStudentsFinais = (clone $queryStudents)->pluck('students.id')->all();
                if (!empty($idsStudentsFinais)) {
                    $telefonesBrutos = [];
                    $colTelStudent   = ComunicacaoSchemaService::colunaTelefone('students');

                    if ($colTelStudent) {
                        $telefonesBrutos = array_merge(
                            $telefonesBrutos,
                            Student::whereIn('id', $idsStudentsFinais)->whereNotNull($colTelStudent)->where($colTelStudent, '!=', '')->pluck($colTelStudent)->all()
                        );
                    }

                    $telefonesBrutos = array_merge(
                        $telefonesBrutos,
                        (clone $queryInsc)->whereIn('inscricoes.student_id', $idsStudentsFinais)->whereNotNull('inscricoes.celular')->where('inscricoes.celular', '!=', '')->pluck('inscricoes.celular')->all()
                    );

                    $phones = array_values(array_unique(array_filter(array_map(fn($p) => CanalDisparoService::normalizarTelefone((string) $p), $telefonesBrutos))));
                }
            }

            return ['emails' => $emails, 'whatsapp' => $phones];
        }

        // Segmentos de Inscrições
        if (in_array($this->filtro_publico, ['inscritos_ciclo', 'unidade', 'curso', 'respostas_formulario'], true)) {
            if (
                ($this->filtro_publico === 'inscritos_ciclo' && empty($this->filtro_ciclo)) ||
                ($this->filtro_publico === 'unidade' && empty($this->filtro_unidade)) ||
                ($this->filtro_publico === 'curso' && empty($this->filtro_curso))
            ) {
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

            $emails = $precisaEmail
                ? (clone $query)
                    ->whereNotNull('inscricoes.email')->where('inscricoes.email', '!=', '')
                    ->selectRaw('LOWER(TRIM(inscricoes.email)) AS email_norm')->distinct()
                    ->pluck('email_norm')
                    ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->values()->all()
                : [];

            $phones = [];
            if ($precisaWpp) {
                $brutos = (clone $query)->whereNotNull('inscricoes.celular')->where('inscricoes.celular', '!=', '')->pluck('inscricoes.celular')->all();
                $phones = array_values(array_unique(array_filter(array_map(fn($p) => CanalDisparoService::normalizarTelefone((string) $p), $brutos))));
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
            'canal_envio'      => 'required|in:email,whatsapp,ambos',
            'template_id'      => 'required|exists:email_templates,id',
            'anexos_upload.*'  => 'max:10240',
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
        $temLegado   = ComunicacaoSchemaService::temColuna('inscricoes', 'legado');
        $operador    = auth()->user()?->name ?? 'Sistema';
        $colsLogMeta = [
            'inscricao_id'   => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'inscricao_id'),
            'template_id'    => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'template_id'),
            'template_nome'  => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'template_nome'),
            'tracking_token' => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'tracking_token'),
            'canal'          => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'canal'),
            'usuario_nome'   => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'usuario_nome'),
            'gatilho'        => ComunicacaoSchemaService::temColuna('comunicacao_logs', 'gatilho'),
        ];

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

            // 1. Logs de E-mail em lote
            foreach (array_chunk($emailsFinais, 300) as $chunkEmails) {
                $placeholders = implode(',', array_fill(0, count($chunkEmails), '?'));

                $usersMap    = User::whereRaw("LOWER(email) IN ({$placeholders})", $chunkEmails)->get()->keyBy(fn($u) => CanalDisparoService::normalizarEmail($u->email));
                $studentsMap = Student::with('empresa')->whereRaw("LOWER(email) IN ({$placeholders})", $chunkEmails)->get()->keyBy(fn($s) => CanalDisparoService::normalizarEmail($s->email));

                $inscQuery = Inscricao::with(['curso:id,nome', 'unidade:id,nome', 'turno:id,nome', 'ciclo:id,nome', 'statusInscricao:id,nome'])
                    ->whereRaw("LOWER(email) IN ({$placeholders})", $chunkEmails);

                if ($temLegado) {
                    $inscQuery->where(fn($q) => $q->where('legado', false)->orWhereNull('legado'));
                }
                if (!empty($this->filtro_ciclo)) {
                    $inscQuery->where('ciclo_id', (int) $this->filtro_ciclo);
                }

                $inscricoesMap = [];
                foreach ($inscQuery->orderByDesc('id')->get() as $insc) {
                    $keyMail = CanalDisparoService::normalizarEmail($insc->email);
                    if ($keyMail !== '' && !isset($inscricoesMap[$keyMail])) {
                        $inscricoesMap[$keyMail] = $insc;
                    }
                }

                $loteLogs = [];
                foreach ($chunkEmails as $email) {
                    $inscricao = $inscricoesMap[$email] ?? null;
                    $extras    = array_filter([
                        'user'               => $usersMap->get($email),
                        'student'            => $studentsMap->get($email),
                        'disparado_por_nome' => $operador,
                        'link_retomada_url'  => $inscricao ? route('inscricao.retomar', ['token' => Crypt::encrypt($inscricao->id)]) : null,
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

            // 2. Logs de WhatsApp (Suri) em lote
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

                $inscQuery = Inscricao::with(['curso:id,nome', 'unidade:id,nome', 'turno:id,nome', 'ciclo:id,nome', 'statusInscricao:id,nome'])
                    ->whereRaw("REGEXP_REPLACE(COALESCE(celular, ''), '[^0-9]', '', 'g') IN ({$placeholders})", $variantesBusca);

                if ($temLegado) {
                    $inscQuery->where(fn($q) => $q->where('legado', false)->orWhereNull('legado'));
                }
                if (!empty($this->filtro_ciclo)) {
                    $inscQuery->where('ciclo_id', (int) $this->filtro_ciclo);
                }

                $inscPorFone = [];
                foreach ($inscQuery->orderByDesc('id')->get() as $insc) {
                    $foneNorm = CanalDisparoService::normalizarTelefone($insc->celular);
                    if ($foneNorm && !isset($inscPorFone[$foneNorm])) {
                        $inscPorFone[$foneNorm] = $insc;
                    }
                }

                $loteWpp = [];
                foreach ($chunkPhones as $phoneNorm) {
                    $inscricao = $inscPorFone[$phoneNorm] ?? null;
                    $extras    = array_filter([
                        'celular'            => $phoneNorm,
                        'telefone'           => $phoneNorm,
                        'disparado_por_nome' => $operador,
                        'link_retomada_url'  => $inscricao ? route('inscricao.retomar', ['token' => Crypt::encrypt($inscricao->id)]) : null,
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

        $this->dispatch('sucesso', msg: $this->tipo_envio === 'agendado'
            ? 'Comunicado agendado com sucesso (' . implode(' e ', $resumoPartes) . ')!'
            : 'Disparo colocado na fila de envio (' . implode(' e ', $resumoPartes) . ')!');

        return redirect()->route('comunicados.index');
    }

    public function render()
    {
        $catalogos = $this->modo_selecao === 'dinamico'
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
            'usersTemTelefone'    => ComunicacaoSchemaService::colunaTelefone('users') !== null,
        ])->layout('components.layouts.app', ['title' => 'Novo Disparo de Comunicado']);
    }
}