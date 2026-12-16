<?php

namespace App\Modules\Registration\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\Inscricao;
use App\Models\Ciclo;
use App\Models\Etapa;
use App\Models\ConfiguracaoGeral;
use App\Models\StatusInscricao;
use App\Models\OfertaVaga;
use App\Models\SystemTask;
use App\Models\Solicitacao;
use App\Models\User;
use App\Modules\Comunicacao\Services\AutomacaoService;
use App\Traits\ComPadraoListagem;
use App\Traits\ComFiltroAvancado;
use App\Traits\ValidaAcesso;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Inscrições - Administrativo')]
class RegistrationManager extends Component
{
    use WithPagination, WithFileUploads, ComPadraoListagem, ComFiltroAvancado, ValidaAcesso;
    use \App\Traits\WithFichaPdfDownload {
        baixarFichaInscricaoPdf as traitBaixarFichaInscricaoPdf;
    }

    public $filtroNome = '';
    public $filtroStatus = '';
    public $filtroCiclo = '';
    public $filtroUnidade = '';
    public $filtroTurno = '';
    public $filtroCurso = '';
    public $filtroEtapa = '';

    public bool $modalMoverCicloAberto = false;
    public $cicloDestinoId = '';

    public array $selecionadas = [];
    public bool $modalLoteAberto = false;
    public $novoStatusId = '';

    public bool $modalSolicitarAlteracaoAberto = false;
    public string $justificativaSolicitacao = '';
    public string $statusDesejadoSolicitacao = '';
    public array $inscricoesParaSolicitar = [];

    public bool $modalSelecaoAvancadaAberto = false;
    public int $selecaoQtd = 40;
    public string $selecaoBase = 'pontuacao';
    public string $selecaoModo = 'global';
    public bool $selecaoPreencherVagas = false;

    public array $breadcrumbs = [];

    public $nome, $cpf, $email, $celular, $ciclo_id;
    public $modalAberto = false;

    public bool $modalAntiSpamAberto = false;
    public array $conflitosAntiSpam = [];

    public $acaoPendenteStatusId = null;
    public array $acaoPendenteIds = [];
    public string $acaoPendenteNomeStatus = '';

    public bool $modalContatoAberto = false;
    public ?int $contatoInscricaoId = null;
    public string $contatoInscricaoNome = '';
    public string $contatoCanal = 'whatsapp'; // email, whatsapp, telefone
    public ?int $contatoRegistroId = null;
    public $contatoData = '';
    public string $contatoConteudo = '';
    public bool $contatoHouveResposta = false;
    public array $historicoContatosCanal = [];

    public bool $selecionarTudo = false;

    // Controle do Modal de Disparo Manual (1º Contato ou Continuidade de Formulário)
    public bool $modalPrimeiroContatoAberto = false;
    public string $modoDisparoManual = 'primeiro_contato'; // 'primeiro_contato' ou 'continuidade'
    public ?int $primeiroContatoInscricaoId = null;
    public string $primeiroContatoNome = '';
    public string $primeiroContatoCanal = 'whatsapp'; // 'email', 'whatsapp', 'ambos'
    public $primeiroContatoTemplateId = '';

    // Navigation Drawer de Histórico de Comunicações (Todas, WhatsApp, E-mail)
    public bool $drawerComunicacoesAberto = false;
    public ?int $comunicacoesInscricaoId = null;
    public string $comunicacoesInscricaoNome = '';
    public string $comunicacoesInscricaoEmail = '';
    public string $comunicacoesInscricaoCelular = '';
    public array $comunicacoesListaTodas = [];
    public array $comunicacoesListaWhatsapp = [];
    public array $comunicacoesListaEmail = [];

    // Controle do Modal de Visualização Rápida do Laudo PcD
    public bool $modalLaudoPcdAberto = false;
    public ?array $laudoPcdDados = null;

    // Modal de Upload de Documentação Exigida direto na Listagem
    public bool $modalDocumentacaoAberto = false;
    public ?int $docModalInscricaoId = null;
    public string $docModalInscricaoNome = '';
    public string $docModalInscricaoCpf = '';
    public bool $docModalValidarComIa = true;
    public bool $docModalMatriculado = false;
    public array $docModalExigidos = [];
    public array $docModalArquivosEnviados = [];
    public array $uploadsDocModal = [];

    // Modal de Disparo de Automação em Lote (FAB)
    public bool $modalDisparoAutomacaoAberto = false;
    public $automacaoLoteId = '';
    public bool $automacaoLoteForcarReenvio = true;

    private ?Ciclo $cicloPadraoMemo = null;
    private bool $cicloPadraoCarregado = false;

    private function obterCatalogosListagem(): array
    {
        return Cache::remember('reg_manager_catalogos_v2', 300, function () {
            $statusRows = StatusInscricao::orderBy('nome')->get(['id', 'nome', 'cor']);
            $statusMap  = [];
            $statusArr  = [];

            foreach ($statusRows as $st) {
                $statusMap[$st->id] = [
                    'id'   => $st->id,
                    'nome' => $st->nome,
                    'cor'  => $st->cor ?? '#9CA3AF',
                ];
                $statusArr[$st->id] = $st->nome;
            }

            return [
                'status'         => $statusArr,
                'status_map'     => $statusMap,
                'ciclos'         => Ciclo::orderBy('id', 'desc')->pluck('nome', 'id')->toArray(),
                'ciclos_doc_map' => Ciclo::pluck('status_documentacao_id', 'id')->toArray(),
                'unidades'       => \App\Modules\Unidade\Domain\Models\Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->pluck('nome', 'id')->toArray(),
                'unidades_todas' => \App\Modules\Unidade\Domain\Models\Unidade::pluck('nome', 'id')->toArray(),
                'turnos'         => \App\Modules\Turno\Domain\Models\Turno::orderBy('nome')->pluck('nome', 'id')->toArray(),
                'cursos'         => \App\Models\Curso::whereIn('status', ['Ativo', '1', true])->orderBy('nome')->pluck('nome', 'id')->toArray(),
                'cursos_todos'   => \App\Models\Curso::pluck('nome', 'id')->toArray(),
            ];
        });
    }

    private function obterCicloComPipeline(?int $cicloId): ?Ciclo
    {
        if (empty($cicloId)) {
            return null;
        }

        return Cache::remember("reg_manager_ciclo_pipeline_{$cicloId}", 300, fn() =>
            Ciclo::select([
                'id',
                'nome',
                'status',
                'bloqueado',
                'tipo_ciclo',
                'slug_projeto',
                'data_inicio',
                'data_fim',
                'status_documentacao_id',
            ])
                ->with('statusPipeline:id,nome,cor')
                ->find($cicloId)
        );
    }

    private function obterVersaoCacheListagem(?int $cicloId): int
    {
        $chave = 'reg_list_ver_' . ($cicloId ?: 'all');
        return (int) Cache::get($chave, 1);
    }

    private function invalidarCacheListagem(?int $cicloId = null): void
    {
        $chaves = ['reg_list_ver_all'];

        if (!empty($cicloId)) {
            $chaves[] = "reg_list_ver_{$cicloId}";
        } elseif (!empty($this->filtroCiclo)) {
            $chaves[] = "reg_list_ver_{$this->filtroCiclo}";
        }

        foreach (array_unique($chaves) as $chave) {
            $novaVersao = ((int) Cache::get($chave, 1)) + 1;
            Cache::put($chave, $novaVersao, 86400);
        }
    }

    private function obterChaveCacheResumo(?int $cicloIdRef): string
    {
        $user = auth()->user();
        $escopoUser = ($user && method_exists($user, 'temVisaoGlobal') && !$user->temVisaoGlobal('inscricoes'))
            ? 'u_' . $user->id
            : 'global';

        $filtrosOrdenados = $this->filtrosAvancados;
        ksort($filtrosOrdenados);

        $hash = md5(json_encode([
            'nome'      => trim((string) $this->filtroNome),
            'status'    => (string) $this->filtroStatus,
            'ciclo'     => (string) $this->filtroCiclo,
            'unidade'   => (string) $this->filtroUnidade,
            'turno'     => (string) $this->filtroTurno,
            'curso'     => (string) $this->filtroCurso,
            'etapa'     => (string) $this->filtroEtapa,
            'avancados' => $filtrosOrdenados,
        ]));

        $ver = $this->obterVersaoCacheListagem($cicloIdRef);

        return "reg_list_resumo_v2_{$escopoUser}_c" . ($cicloIdRef ?: 'all') . "_v{$ver}_{$hash}";
    }

    public function baixarFichaInscricaoPdf(int $inscricaoId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.baixar_fichar', 'baixar ficha de inscrição em PDF')) {
            return null;
        }

        return $this->traitBaixarFichaInscricaoPdf($inscricaoId);
    }

    public function abrirModalLaudoPcd(int $inscricaoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar_laudo', 'visualizar laudo médico PcD')) {
            return;
        }

        $insc = Inscricao::select(['id', 'nome', 'cpf', 'natureza_deficiencia', 'dados_dinamicos'])
            ->findOrFail($inscricaoId);

        $dinamicos = is_string($insc->dados_dinamicos)
            ? (json_decode($insc->dados_dinamicos, true) ?: [])
            : ($insc->dados_dinamicos ?? []);

        $caminho = $dinamicos['laudo_pcd'] ?? null;
        if (empty($caminho)) {
            $this->dispatch('erro', msg: 'Este candidato não anexou laudo médico no momento da inscrição.');
            return;
        }

        $ext = strtolower(pathinfo((string) $caminho, PATHINFO_EXTENSION));

        $this->laudoPcdDados = [
            'inscricao_id' => $insc->id,
            'nome'         => $insc->nome,
            'cpf'          => $insc->cpf,
            'natureza'     => ucfirst((string) ($insc->natureza_deficiencia ?: 'Não especificada')),
            'arquivo_nome' => basename((string) $caminho),
            'url'          => asset('storage/' . $caminho),
            'is_pdf'       => $ext === 'pdf',
        ];

        $this->modalLaudoPcdAberto = true;
    }

    public function fecharModalLaudoPcd(): void
    {
        $this->modalLaudoPcdAberto = false;
        $this->laudoPcdDados = null;
    }

    public function abrirDrawerComunicacoes(int $inscricaoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar_comunicados', 'visualizar histórico de comunicados')) {
            return;
        }

        $insc = Inscricao::select(['id', 'nome', 'email', 'celular'])->findOrFail($inscricaoId);
        $this->comunicacoesInscricaoId      = $insc->id;
        $this->comunicacoesInscricaoNome    = (string) $insc->nome;
        $this->comunicacoesInscricaoEmail   = (string) ($insc->email ?? '');
        $this->comunicacoesInscricaoCelular = (string) ($insc->celular ?? '');

        $temColunaCanal = Cache::remember('schema_com_logs_has_canal', 3600, fn() => Schema::hasColumn('comunicacao_logs', 'canal'));

        $logs = \App\Modules\Comunicacao\Domain\Models\ComunicacaoLog::query()
            ->where(function ($q) use ($insc) {
                $q->where('inscricao_id', $insc->id);
                if (!empty($insc->email)) {
                    $q->orWhereRaw('LOWER(destinatario) = ?', [strtolower(trim($insc->email))]);
                }
            })
            ->orderBy('created_at', 'desc')
            ->get();

        // Só consulta logs de erro da Suri quando existir ao menos um registro com status 'erro'
        $temErroNosLogs   = $logs->contains(fn($l) => $l->status === 'erro');
        $errosWebhookSuri = collect();
        $errosHttpSuri    = collect();

        if ($temErroNosLogs) {
            if (class_exists(\App\Models\SuriMensagem::class)) {
                $errosWebhookSuri = \App\Models\SuriMensagem::where('inscricao_id', $insc->id)
                    ->where('status', 'error')
                    ->orderByDesc('id')
                    ->get();
            }

            $digitosCelular = preg_replace('/\D/', '', (string) $insc->celular);
            $ultimos8Fone   = strlen($digitosCelular) >= 8 ? substr($digitosCelular, -8) : null;

            if ($ultimos8Fone && class_exists(\App\Modules\Teste\Suri\Models\SuriTestLog::class)) {
                $errosHttpSuri = \App\Modules\Teste\Suri\Models\SuriTestLog::where('sucesso', false)
                    ->where('payload', 'like', "%{$ultimos8Fone}%")
                    ->orderByDesc('id')
                    ->limit(25)
                    ->get();
            }
        }

        $todas = [];
        $wpp   = [];
        $email = [];

        foreach ($logs as $log) {
            $isWpp = ($temColunaCanal && $log->canal === 'whatsapp')
                || str_contains(strtolower((string) $log->template_nome), 'whatsapp')
                || str_starts_with(strtolower((string) $log->assunto), 'whatsapp:');

            $erroDetalhe = trim((string) ($log->erro_mensagem ?? ''));
            $erroPayload = null;

            if ($log->status === 'erro' && $isWpp) {
                if ($erroDetalhe === '' && $errosWebhookSuri->isNotEmpty()) {
                    $msgErr = $errosWebhookSuri->first(function ($m) use ($log) {
                        return $m->created_at && $log->created_at && abs($m->created_at->diffInMinutes($log->created_at)) <= 10;
                    }) ?? $errosWebhookSuri->first();

                    if ($msgErr && ($msgErr->error_reason || $msgErr->error_code)) {
                        $erroDetalhe = ($msgErr->error_code ? "[Código #{$msgErr->error_code}] " : '') . $msgErr->error_reason;
                    }
                }

                $httpErr = $errosHttpSuri->first(function ($h) use ($log) {
                    return $h->created_at && $log->created_at && abs($h->created_at->diffInMinutes($log->created_at)) <= 5;
                });

                if ($httpErr) {
                    $respArr = is_array($httpErr->resposta) ? $httpErr->resposta : (json_decode((string) $httpErr->resposta, true) ?: []);
                    if ($erroDetalhe === '') {
                        $msgExtraida = data_get($respArr, 'error')
                            ?? data_get($respArr, 'message')
                            ?? data_get($respArr, 'errors.0.message')
                            ?? data_get($respArr, 'erro')
                            ?? data_get($respArr, 'exception')
                            ?? (is_string($httpErr->resposta) ? $httpErr->resposta : json_encode($respArr, JSON_UNESCAPED_UNICODE));

                        $erroDetalhe = "HTTP {$httpErr->http_status}: " . (is_string($msgExtraida) ? $msgExtraida : json_encode($msgExtraida, JSON_UNESCAPED_UNICODE));
                    }
                    $erroPayload = [
                        'http_status' => $httpErr->http_status,
                        'url'         => $httpErr->url,
                        'payload'     => $httpErr->payload,
                        'resposta'    => $httpErr->resposta,
                    ];
                }

                if ($erroDetalhe === '') {
                    $erroDetalhe = 'Falha reportada pela API da Suri / WhatsApp (verifique se o template está aprovado na Meta, se o número possui WhatsApp válido e se as variáveis do corpo não estão vazias).';
                }
            } elseif ($log->status === 'erro' && $erroDetalhe === '') {
                $erroDetalhe = 'Falha no servidor de envio de e-mail (SMTP).';
            }

            $assuntoLimpo = preg_replace('/^WhatsApp:\s*/i', '', (string) ($log->assunto ?: $log->template_nome ?: 'Comunicação'));

            $item = [
                'id'             => $log->id,
                'canal'          => $isWpp ? 'whatsapp' : 'email',
                'template_nome'  => $log->template_nome ?: 'Comunicação',
                'assunto'        => $assuntoLimpo,
                'gatilho'        => $log->gatilho ?: 'manual',
                'destinatario'   => $log->destinatario,
                'status'         => $log->status ?: 'enviado',
                'aberturas'      => (int) ($log->aberturas_count ?? 0),
                'cliques'        => (int) ($log->cliques_count ?? 0),
                'data'           => ($log->data_envio ?? $log->created_at)?->format('d/m/Y H:i') ?? '-',
                'resumo_corpo'   => Str::limit(trim(strip_tags((string) $log->corpo)), 160),
                'corpo_completo' => (string) $log->corpo,
                'erro_mensagem'  => $erroDetalhe,
                'erro_payload'   => $erroPayload,
            ];

            $todas[] = $item;
            if ($isWpp) {
                $wpp[] = $item;
            } else {
                $email[] = $item;
            }
        }

        $this->comunicacoesListaTodas    = $todas;
        $this->comunicacoesListaWhatsapp = $wpp;
        $this->comunicacoesListaEmail    = $email;
        $this->drawerComunicacoesAberto  = true;
    }

    public function fecharDrawerComunicacoes(): void
    {
        $this->drawerComunicacoesAberto     = false;
        $this->comunicacoesInscricaoId      = null;
        $this->comunicacoesInscricaoNome    = '';
        $this->comunicacoesInscricaoEmail   = '';
        $this->comunicacoesInscricaoCelular = '';
        $this->comunicacoesListaTodas       = [];
        $this->comunicacoesListaWhatsapp    = [];
        $this->comunicacoesListaEmail       = [];
    }

    public function inscricaoPodeEnviarDocumentos(Inscricao $inscricao): bool
    {
        if ($inscricao->legado || !$inscricao->ciclo) {
            return false;
        }

        $statusAlvoId = $inscricao->ciclo->status_documentacao_id ?? null;
        if (empty($statusAlvoId)) {
            return false;
        }

        return (int) $inscricao->status_inscricao_id === (int) $statusAlvoId;
    }

    public function abrirModalDocumentacao(int $inscricaoId): void
    {
        $u = auth()->user();
        $podeEnviar  = feature('inscricao.inscritos.enviar_docs') && ($u->hasRole('dev') || $u->can('inscricao.inscritos.enviar_docs'));
        $podeValidar = feature('inscricao.inscritos.validar_docs') && ($u->hasRole('dev') || $u->can('inscricao.inscritos.validar_docs'));

        if (!$podeEnviar && !$podeValidar) {
            $this->autorizarAcao('inscricao.inscritos.enviar_docs', 'acessar documentação da inscrição');
            return;
        }

        $insc = Inscricao::select(['id', 'ciclo_id', 'student_id', 'status_inscricao_id', 'nome', 'cpf', 'legado'])
            ->with('ciclo:id,status_documentacao_id')
            ->findOrFail($inscricaoId);

        if (!$this->inscricaoPodeEnviarDocumentos($insc)) {
            $this->dispatch('erro', msg: 'Esta inscrição ainda não está no status que habilita o envio de documentação exigida.');
            return;
        }

        $matriculado = $insc->student_id
            ? (bool) \App\Modules\Student\Domain\Models\Student::where('id', $insc->student_id)->value('matriculado')
            : false;

        $this->docModalInscricaoId   = $insc->id;
        $this->docModalInscricaoNome = (string) $insc->nome;
        $this->docModalInscricaoCpf  = trim((string) ($insc->cpf ?? ''));
        $this->docModalMatriculado   = $matriculado;
        $this->uploadsDocModal       = [];

        $this->carregarStatusArquivosModal();
        $this->modalDocumentacaoAberto = true;
    }

    public function fecharModalDocumentacao(): void
    {
        $this->modalDocumentacaoAberto  = false;
        $this->docModalInscricaoId      = null;
        $this->docModalMatriculado      = false;
        $this->docModalExigidos         = [];
        $this->docModalArquivosEnviados = [];
        $this->uploadsDocModal          = [];
    }

    public function criarAcessosEmLote(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.criar_acesso', 'criar acessos de estudantes em lote')) {
            return;
        }

        if (empty($this->selecionadas)) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição.');
            return;
        }

        $inscricoes = Inscricao::whereIn('id', $this->selecionadas)
            ->where('legado', false)
            ->get();

        if ($inscricoes->isEmpty()) {
            $this->dispatch('erro', msg: 'Nenhuma inscrição válida (não legada) selecionada.');
            return;
        }

        $criados   = 0;
        $ativados  = 0;
        $jaAtivos  = 0;
        $ignorados = 0;

        foreach ($inscricoes as $insc) {
            $res = \App\Modules\Student\Services\StudentAccessService::garantirAcesso(
                $insc,
                marcarMatriculado: false,
                dispararNotificacao: true
            );

            if (!$res['ok']) {
                $ignorados++;
            } elseif ($res['criado']) {
                $criados++;
            } elseif (!$res['ja_existia_ativo']) {
                $ativados++;
            } else {
                $jaAtivos++;
            }
        }

        $this->invalidarCacheListagem();
        $this->desmarcarTodas();

        $partes = [];
        if ($criados > 0)   $partes[] = "{$criados} acesso(s) criado(s)";
        if ($ativados > 0)  $partes[] = "{$ativados} reativado(s)";
        if ($jaAtivos > 0)  $partes[] = "{$jaAtivos} já ativo(s)";
        if ($ignorados > 0) $partes[] = "{$ignorados} ignorado(s) sem e-mail";

        $this->dispatch('sucesso', msg: 'Processamento concluído: ' . implode(', ', $partes) . '.');
    }

    public function toggleMatriculaInscricao(int $inscricaoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.matricular', 'alterar matrícula do candidato')) {
            return;
        }

        $inscricao = Inscricao::findOrFail($inscricaoId);

        if ($inscricao->legado) {
            $this->dispatch('erro', msg: 'Inscrições marcadas como Legado são somente leitura.');
            return;
        }

        $emailLimpo = strtolower(trim((string) ($inscricao->email ?? '')));
        $cpfLimpo   = preg_replace('/\D/', '', (string) ($inscricao->cpf ?? ''));

        $student = $inscricao->student_id
            ? \App\Modules\Student\Domain\Models\Student::find($inscricao->student_id)
            : null;

        if (!$student && ($emailLimpo !== '' || strlen($cpfLimpo) === 11)) {
            $student = \App\Modules\Student\Domain\Models\Student::query()
                ->where(function ($q) use ($emailLimpo, $cpfLimpo) {
                    if ($emailLimpo !== '') {
                        $q->orWhereRaw('LOWER(email) = ?', [$emailLimpo]);
                    }
                    if (strlen($cpfLimpo) === 11) {
                        $q->orWhereRaw("REGEXP_REPLACE(cpf, '[^0-9]', '', 'g') = ?", [$cpfLimpo]);
                    }
                })
                ->first();
        }

        $jaMatriculado = (bool) ($student?->matriculado ?? false);

        if ($jaMatriculado) {
            $student->matriculado = false;
            $student->save();

            if ($this->docModalInscricaoId === $inscricao->id) {
                $this->docModalMatriculado = false;
            }

            $this->invalidarCacheListagem((int) $inscricao->ciclo_id);
            $this->dispatch('sucesso', msg: "Matrícula de {$inscricao->nome} desativada.");
            return;
        }

        if (!$student && $emailLimpo === '') {
            $this->dispatch('erro', msg: 'Não é possível criar o acesso do estudante porque a inscrição não possui e-mail cadastrado.');
            return;
        }

        $contaNova       = false;
        $senhaProvisoria = strlen($cpfLimpo) >= 6 ? substr($cpfLimpo, 0, 6) : Str::random(8);

        if (!$student) {
            $student = \App\Modules\Student\Domain\Models\Student::create([
                'name'        => $inscricao->nome,
                'email'       => $emailLimpo,
                'cpf'         => $inscricao->cpf ?: null,
                'unidade_id'  => $inscricao->unidade_id,
                'password'    => $senhaProvisoria,
                'is_active'   => true,
                'matriculado' => true,
                'slug'        => Str::slug($inscricao->nome) . '-' . rand(100, 999),
            ]);
            $contaNova = true;
        } else {
            $student->is_active   = true;
            $student->matriculado = true;
            if (empty($student->unidade_id) && $inscricao->unidade_id) {
                $student->unidade_id = $inscricao->unidade_id;
            }
            if (empty($student->cpf) && $inscricao->cpf) {
                $student->cpf = $inscricao->cpf;
            }
            $student->save();
        }

        if ((int) $inscricao->student_id !== (int) $student->id) {
            $inscricao->student_id = $student->id;
            $inscricao->save();
        }

        try {
            $dadosExtrasAcesso = [
                'nome_candidato'   => $inscricao->nome,
                'email_acesso'     => $student->email,
                'senha_provisoria' => $contaNova
                    ? $senhaProvisoria
                    : 'Utilize sua senha já cadastrada (ou os 6 primeiros dígitos do CPF)',
                'link_login'       => route('login'),
                'link_painel'      => route('student.dashboard'),
            ];

            AutomacaoService::disparar(
                'estudante.acesso_liberado',
                $inscricao,
                $dadosExtrasAcesso
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Falha ao disparar automação de acesso do estudante (Inscrição #{$inscricao->id}): " . $e->getMessage());
        }

        if ($this->docModalInscricaoId === $inscricao->id) {
            $this->docModalMatriculado = true;
        }

        $this->invalidarCacheListagem((int) $inscricao->ciclo_id);
        $this->dispatch('sucesso', msg: $contaNova
            ? "Matrícula confirmada, acesso criado e notificação enviada para {$inscricao->nome}!"
            : "Matrícula confirmada, acesso ativado e notificação enviada para {$inscricao->nome}!");
    }

    public function carregarStatusArquivosModal(): void
    {
        if (!$this->docModalInscricaoId) return;

        $insc     = Inscricao::select(['id', 'ciclo_id'])->findOrFail($this->docModalInscricaoId);
        $exigidos = \App\Modules\Matricula\Domain\Models\DocumentoExigido::where('ciclo_id', $insc->ciclo_id)->get();
        $salvos   = \App\Modules\Matricula\Domain\Models\DocumentoMatricula::where('inscricao_id', $insc->id)
            ->get()
            ->keyBy('documento_exigido_id');

        $this->docModalExigidos = $exigidos->map(fn($d) => [
            'id'             => $d->id,
            'nome'           => $d->nome,
            'descricao'      => $d->descricao,
            'is_obrigatorio' => (bool) $d->is_obrigatorio,
        ])->toArray();

        $this->docModalArquivosEnviados = [];
        foreach ($exigidos as $doc) {
            if ($salvos->has($doc->id)) {
                $s     = $salvos->get($doc->id);
                $logIa = is_array($s->log_ia) ? $s->log_ia : (json_decode($s->log_ia ?? '{}', true) ?: []);
                $this->docModalArquivosEnviados[$doc->id] = [
                    'id'              => $s->id,
                    'status'          => $s->status_analise,
                    'arquivo_caminho' => $s->arquivo_caminho,
                    'motivo_rejeicao' => $logIa['motivo_rejeicao'] ?? '',
                ];
            } else {
                $this->docModalArquivosEnviados[$doc->id] = [
                    'id'              => null,
                    'status'          => 'pendente',
                    'arquivo_caminho' => null,
                    'motivo_rejeicao' => '',
                ];
            }
        }
    }

    public function updatedUploadsDocModal($value, $documentoExigidoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.enviar_docs', 'enviar documentação da inscrição')) {
            unset($this->uploadsDocModal[$documentoExigidoId]);
            return;
        }

        if (!$this->docModalInscricaoId) return;

        $insc = Inscricao::with('ciclo:id,status_documentacao_id')->findOrFail($this->docModalInscricaoId);
        if (!$this->inscricaoPodeEnviarDocumentos($insc)) {
            $this->dispatch('erro', msg: 'Status da inscrição não permite o envio de documentação.');
            return;
        }

        $this->validate([
            "uploadsDocModal.{$documentoExigidoId}" => 'required|file|mimes:jpeg,png,jpg,webp,pdf|max:10240',
        ], [
            "uploadsDocModal.{$documentoExigidoId}.mimes" => 'Formatos aceitos: JPEG, PNG, WebP ou PDF.',
            "uploadsDocModal.{$documentoExigidoId}.max"   => 'O tamanho máximo do documento é de 10MB.',
        ]);

        $file           = $this->uploadsDocModal[$documentoExigidoId];
        $documentoModel = \App\Modules\Matricula\Domain\Models\DocumentoExigido::findOrFail($documentoExigidoId);
        $participante   = auth()->user();

        $docMatricula = \App\Modules\Matricula\Domain\Models\DocumentoMatricula::firstOrNew([
            'inscricao_id'         => $insc->id,
            'documento_exigido_id' => $documentoExigidoId,
        ]);

        $caminho = $file->store("matriculas/{$insc->id}");
        try {
            \Illuminate\Support\Facades\Storage::disk('public')->put($caminho, file_get_contents($file->getRealPath()));
        } catch (\Throwable $e) {}

        $docMatricula->arquivo_caminho  = $caminho;
        $docMatricula->arquivo_extensao = $file->getClientOriginalExtension();

        $metaParticipante = [
            'enviado_por_participante' => true,
            'participante_id'          => $participante->id,
            'participante_nome'        => $participante->name,
            'data_envio_participante'  => now()->format('d/m/Y H:i'),
            'validacao_ia_ativa'       => $this->docModalValidarComIa,
        ];

        if ($this->docModalValidarComIa) {
            $docMatricula->tentativas_ia = ((int) $docMatricula->tentativas_ia) + 1;
            $docMatricula->save();

            $resultadoIa = \App\Modules\Matricula\Services\AiValidationService::validarDocumento($insc, $documentoModel, $caminho);

            if ($resultadoIa['valido']) {
                $docMatricula->status_analise = 'valido_ia';
                $docMatricula->log_ia         = array_merge($resultadoIa['raw'] ?? [], $metaParticipante);
            } else {
                $docMatricula->status_analise = 'analise_manual';
                $docMatricula->log_ia         = array_merge([
                    'motivo_rejeicao' => $resultadoIa['motivo_rejeicao'] ?? 'Recusado pela IA e encaminhado para análise manual.',
                    'raw'             => $resultadoIa['raw'] ?? [],
                ], $metaParticipante);
            }
        } else {
            $docMatricula->status_analise = 'aprovado_manual';
            $docMatricula->log_ia         = array_merge([
                'observacao' => 'Documento enviado pela Listagem de Inscrições com validação por IA desativada.',
            ], $metaParticipante);
        }

        $docMatricula->save();

        unset($this->uploadsDocModal[$documentoExigidoId]);
        $this->carregarStatusArquivosModal();

        $this->dispatch('sucesso', msg: "Documento '{$documentoModel->nome}' enviado com sucesso!");
    }

    public function aprovarDocumentoModalManualmente(int $documentoExigidoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.validar_docs', 'aprovar documento manualmente')) {
            return;
        }

        if (!$this->docModalInscricaoId) return;

        $docMatricula = \App\Modules\Matricula\Domain\Models\DocumentoMatricula::where('inscricao_id', $this->docModalInscricaoId)
            ->where('documento_exigido_id', $documentoExigidoId)
            ->firstOrFail();

        $logAtual                              = is_array($docMatricula->log_ia) ? $docMatricula->log_ia : [];
        $logAtual['aprovado_por_participante'] = auth()->user()->name;
        $logAtual['data_aprovacao_manual']     = now()->format('d/m/Y H:i');

        $docMatricula->update([
            'status_analise' => 'aprovado_manual',
            'log_ia'         => $logAtual,
        ]);

        $this->carregarStatusArquivosModal();
        $this->dispatch('sucesso', msg: 'Documento aprovado manualmente!');
    }

    public function abrirModalPrimeiroContato(int $inscricaoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.comunicar', 'disparar 1ª mensagem de contato')) {
            return;
        }

        $insc = Inscricao::select(['id', 'nome'])->findOrFail($inscricaoId);
        $this->modoDisparoManual          = 'primeiro_contato';
        $this->primeiroContatoInscricaoId = $insc->id;
        $this->primeiroContatoNome        = (string) $insc->nome;

        $autoPadrao = \App\Modules\Comunicacao\Domain\Models\Automacao::where('evento_gatilho', 'inscricao.primeiro_contato')
            ->where('status', true)
            ->first(['canal_disparo', 'template_id']);

        if ($autoPadrao) {
            $this->primeiroContatoCanal      = $autoPadrao->canal_disparo ?: 'whatsapp';
            $this->primeiroContatoTemplateId = (string) $autoPadrao->template_id;
        } else {
            $this->primeiroContatoCanal      = 'whatsapp';
            $this->primeiroContatoTemplateId = '';
        }

        $this->modalPrimeiroContatoAberto = true;
    }

    public function abrirModalContinuidade(int $inscricaoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.comunicar_retomada', 'disparar mensagem de continuidade')) {
            return;
        }

        $insc = Inscricao::select(['id', 'nome', 'celular', 'etapa_atual'])->findOrFail($inscricaoId);

        if (in_array((int) $insc->etapa_atual, [99, 100], true)) {
            $this->dispatch('erro', msg: 'Este candidato já concluiu o preenchimento do formulário.');
            return;
        }

        $this->modoDisparoManual          = 'continuidade';
        $this->primeiroContatoInscricaoId = $insc->id;
        $this->primeiroContatoNome        = (string) $insc->nome;

        $autoContinuidade = \App\Modules\Comunicacao\Domain\Models\Automacao::whereIn('evento_gatilho', [
                'inscricao.continuidade',
                'inscricao.abandono',
                'inscricao.criada',
            ])
            ->where('status', true)
            ->orderByRaw("CASE 
                WHEN evento_gatilho = 'inscricao.continuidade' THEN 1 
                WHEN evento_gatilho = 'inscricao.abandono' THEN 2 
                ELSE 3 END")
            ->first(['canal_disparo', 'template_id']);

        if ($autoContinuidade) {
            $this->primeiroContatoCanal      = $autoContinuidade->canal_disparo ?: 'whatsapp';
            $this->primeiroContatoTemplateId = (string) $autoContinuidade->template_id;
        } else {
            $this->primeiroContatoCanal      = !empty($insc->celular) ? 'whatsapp' : 'email';
            $this->primeiroContatoTemplateId = '';
        }

        $this->modalPrimeiroContatoAberto = true;
    }

    public function getTemplatesPrimeiroContatoProperty()
    {
        $todos = Cache::remember('email_templates_ativos_disparo_v1', 120, fn() =>
            \App\Modules\Comunicacao\Domain\Models\EmailTemplate::ativos()
                ->orderBy('nome')
                ->get(['id', 'nome', 'canal', 'suri_template_id'])
        );

        return $todos->filter(function ($tpl) {
            $c = $tpl->canal ?? 'email';
            return match ($this->primeiroContatoCanal) {
                'email'    => in_array($c, ['email', 'ambos'], true),
                'whatsapp' => in_array($c, ['whatsapp', 'ambos'], true),
                'ambos'    => $c === 'ambos',
                default    => false,
            };
        })->values();
    }

    public function getTemplatePrimeiroContatoSelecionadoProperty()
    {
        if (empty($this->primeiroContatoTemplateId)) return null;
        return \App\Modules\Comunicacao\Domain\Models\EmailTemplate::find($this->primeiroContatoTemplateId);
    }

    public function dispararPrimeiroContato(): void
    {
        $chaveDisparo = $this->modoDisparoManual === 'continuidade'
            ? 'inscricao.inscritos.comunicar_retomada'
            : 'inscricao.inscritos.comunicar';

        if (!$this->autorizarAcao($chaveDisparo, 'disparar comunicação manual')) {
            return;
        }

        $this->validate([
            'primeiroContatoCanal'      => 'required|in:email,whatsapp,ambos',
            'primeiroContatoTemplateId' => 'required|exists:email_templates,id',
        ], [
            'primeiroContatoTemplateId.required' => 'Selecione um template compatível para realizar o disparo.',
        ]);

        $inscricao = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo'])->findOrFail($this->primeiroContatoInscricaoId);
        $template  = \App\Modules\Comunicacao\Domain\Models\EmailTemplate::findOrFail($this->primeiroContatoTemplateId);

        if (in_array($this->primeiroContatoCanal, ['whatsapp', 'ambos'], true) && empty($template->suri_template_id)) {
            $this->addError('primeiroContatoTemplateId', 'Este template não possui ID sincronizado na Suri.');
            return;
        }

        $isContinuidade = $this->modoDisparoManual === 'continuidade';
        $gatilhoDisparo = $isContinuidade ? 'inscricao.continuidade' : 'inscricao.primeiro_contato';

        $tokenRetomada = \Illuminate\Support\Facades\Crypt::encrypt($inscricao->id);
        $urlRetomada   = route('inscricao.retomar', ['token' => $tokenRetomada]);

        $dadosExtras = [
            'disparado_por_nome' => auth()->user()->name ?? 'Equipe',
            'link_retomada_url'  => $urlRetomada,
        ];

        \App\Modules\Comunicacao\Jobs\DispararAutomacaoJob::dispatch(
            $template,
            (string) $inscricao->email,
            $inscricao,
            $dadosExtras,
            $gatilhoDisparo,
            $this->primeiroContatoCanal,
            true // Força o envio manual mesmo que já tenha recebido lembrete anterior
        );

        $rotuloHistorico = $isContinuidade ? 'Mensagem de Continuidade (Retomada)' : '1º Contato';
        $canaisRegistrar = $this->primeiroContatoCanal === 'ambos' ? ['email', 'whatsapp'] : [$this->primeiroContatoCanal];

        foreach ($canaisRegistrar as $cReg) {
            \App\Models\InscricaoContato::create([
                'inscricao_id'   => $inscricao->id,
                'canal'          => $cReg,
                'data_contato'   => now(),
                'conteudo'       => "{$rotuloHistorico} disparado usando o template '{$template->nome}'.",
                'houve_resposta' => false,
                'user_id'        => auth()->id(),
                'user_nome'      => auth()->user()->name ?? 'Sistema',
            ]);
        }

        $this->modalPrimeiroContatoAberto = false;
        $this->dispatch('sucesso', msg: "{$rotuloHistorico} ({$this->primeiroContatoCanal}) enviado para a fila de disparo!");
    }

    public function mount()
    {
        $this->autorizarTela('inscricao.inscritos.listar', 'gestão de inscrições');

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Processos Seletivos', 'url' => route('ciclos.index')],
            ['label' => 'Inscrições', 'url' => route('inscricoes.index')],
        ];

        $cicloPadrao = $this->obterCicloPadrao();
        if ($cicloPadrao) {
            $this->filtroCiclo = $cicloPadrao->id;
            $this->ciclo_id    = $cicloPadrao->id;
        }
    }

    #[Renderless]
    public function gerarLinkRetomada(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.retomar', 'gerar link de retomada')) {
            return;
        }

        $inscricao   = Inscricao::select(['id'])->findOrFail($id);
        $token       = \Illuminate\Support\Facades\Crypt::encrypt($inscricao->id);
        $urlRetomada = route('inscricao.retomar', ['token' => $token]);

        $this->dispatch('sucesso', msg: 'Link gerado com sucesso! Copiado para a área de transferência.');
        $this->dispatch('copiar-para-clipboard', text: $urlRetomada);
    }

    #[Computed]
    public function esquemaFiltros(): array
    {
        $cicloIdRef = $this->filtroCiclo ?: $this->obterCicloPadrao()?->id;
        $dropdowns  = $this->obterCatalogosListagem();

        $dadosCicloCache = $cicloIdRef
            ? Cache::remember("filtros_ciclo_meta_{$cicloIdRef}", 300, function () use ($cicloIdRef) {
                $etapasOpcoes     = [];
                $intervalosOpcoes = [];

                foreach (Etapa::where('ciclo_id', $cicloIdRef)->orderBy('numero')->get(['numero', 'nome']) as $et) {
                    $etapasOpcoes[(string) $et->numero] = "Passo {$et->numero} - {$et->nome}";
                }

                $cicloRef         = Ciclo::select(['id', 'datas_metricas'])->find($cicloIdRef);
                $datasMetricasRaw = is_string($cicloRef?->datas_metricas)
                    ? (json_decode($cicloRef->datas_metricas, true) ?: [])
                    : (is_array($cicloRef?->datas_metricas) ? $cicloRef->datas_metricas : []);

                foreach ($datasMetricasRaw as $idx => $dm) {
                    if (empty($dm['data_inicio'])) {
                        continue;
                    }
                    $chaveDm = (string) ($dm['id'] ?? $idx);
                    $iniFmt  = \Carbon\Carbon::parse($dm['data_inicio'])->format('d/m/Y H:i');
                    $fimFmt  = !empty($dm['data_fim']) ? \Carbon\Carbon::parse($dm['data_fim'])->format('d/m/Y H:i') : 'Em aberto';
                    $nomeDm  = trim((string) ($dm['nome'] ?? 'Intervalo ' . ($idx + 1)));

                    $intervalosOpcoes[$chaveDm] = "{$nomeDm} ({$iniFmt} até {$fimFmt})";
                }

                $camposCiclo = \App\Models\CampoFormulario::where('ciclo_id', $cicloIdRef)
                    ->orderBy('etapa')
                    ->orderBy('ordem')
                    ->get();

                return [
                    'etapas'     => $etapasOpcoes,
                    'intervalos' => $intervalosOpcoes,
                    'dinamicos'  => $this->mapearCamposDinamicosParaFiltro($camposCiclo),
                ];
            })
            : ['etapas' => [], 'intervalos' => [], 'dinamicos' => []];

        $etapasOpcoes               = $dadosCicloCache['etapas'];
        $intervalosOpcoes           = $dadosCicloCache['intervalos'];
        $etapasOpcoes['Finalizado'] = 'Finalizado (Concluído)';

        $fixos = [];

        if (!empty($intervalosOpcoes)) {
            $fixos[] = [
                'key'          => 'intervalo_metrica',
                'column'       => 'intervalo_metrica',
                'label'        => 'Intervalo de Datas (Métricas)',
                'icon'         => 'ph-calendar-dots',
                'type'         => 'select',
                'options'      => $intervalosOpcoes,
                'default_open' => true,
                'section'      => 'Filtros Principais',
            ];
        }

        $fixos = array_merge($fixos, [
            ['key' => 'status_inscricao_id', 'column' => 'status_inscricao_id', 'label' => 'Status da Inscrição', 'icon' => 'ph-tag', 'type' => 'multiselect', 'options' => $dropdowns['status'], 'default_open' => true, 'section' => 'Filtros Principais'],
            ['key' => 'unidade_id', 'column' => 'unidade_id', 'label' => 'Unidades (1 ou mais)', 'icon' => 'ph-buildings', 'type' => 'multiselect', 'options' => $dropdowns['unidades'], 'default_open' => true, 'section' => 'Filtros Principais'],
            ['key' => 'curso_id', 'column' => 'curso_id', 'label' => 'Cursos (1 ou mais)', 'icon' => 'ph-graduation-cap', 'type' => 'multiselect', 'options' => $dropdowns['cursos'], 'default_open' => true, 'section' => 'Filtros Principais'],
            ['key' => 'turno_id', 'column' => 'turno_id', 'label' => 'Turnos', 'icon' => 'ph-clock', 'type' => 'multiselect', 'options' => $dropdowns['turnos'], 'section' => 'Filtros Principais'],
            [
                'key'     => 'vinculos_pendentes',
                'column'  => 'vinculos_pendentes',
                'label'   => 'Sem Vínculo Selecionado',
                'icon'    => 'ph-warning-circle',
                'type'    => 'multiselect',
                'options' => [
                    'qualquer_vazio' => 'Sem Unidade, Curso ou Turno (Qualquer)',
                    'sem_unidade'    => 'Sem Unidade',
                    'sem_curso'      => 'Sem Curso',
                    'sem_turno'      => 'Sem Turno',
                ],
                'section' => 'Filtros Principais',
            ],
            ['key' => 'origem', 'column' => 'origem', 'label' => 'Origem da Inscrição', 'icon' => 'ph-globe', 'type' => 'multiselect', 'options' => ['formulario' => 'Formulário Web', 'importacao' => 'Importação', 'manual' => 'Cadastro Manual'], 'section' => 'Filtros Principais'],
            [
                'key'     => 'possui_deficiencia',
                'column'  => 'possui_deficiencia',
                'label'   => 'Pessoa com Deficiência (PcD)',
                'icon'    => 'ph-wheelchair',
                'type'    => 'select',
                'options' => [
                    'sim' => 'Declarou ser PcD (Sim)',
                    'nao' => 'Sem PcD / Não declarou (Não)',
                ],
                'section' => 'Filtros Principais',
            ],
            [
                'key'     => 'laudo_pcd_status',
                'column'  => 'laudo_pcd_status',
                'label'   => 'Laudo Médico PcD',
                'icon'    => 'ph-file-text',
                'type'    => 'select',
                'options' => [
                    '1' => 'Enviou Laudo PcD',
                    '0' => 'Não enviou Laudo PcD',
                ],
                'section' => 'Filtros Principais',
            ],
            ['key' => 'matriculado', 'column' => 'matriculado', 'label' => 'Situação da Matrícula', 'icon' => 'ph-student', 'type' => 'select', 'options' => ['1' => 'Matriculado (Acesso Ativo)', '0' => 'Não Matriculado / Pendente'], 'section' => 'Filtros Principais'],
            ['key' => 'legado', 'column' => 'legado', 'label' => 'Registro Legado', 'icon' => 'ph-archive', 'type' => 'select', 'options' => ['0' => 'Não (Atuais)', '1' => 'Sim (Somente Leitura)'], 'section' => 'Filtros Principais'],
            ['key' => 'etapa_atual', 'column' => 'etapa_atual', 'label' => 'Etapa do Funil', 'icon' => 'ph-steps', 'type' => 'multiselect', 'options' => $etapasOpcoes, 'section' => 'Filtros Principais'],
            ['key' => 'created_at', 'column' => 'created_at', 'label' => 'Período de Cadastro', 'icon' => 'ph-calendar', 'type' => 'date_range', 'section' => 'Filtros Principais'],
            ['key' => 'data_inscricao', 'column' => 'data_inscricao', 'label' => 'Data da Submissão', 'icon' => 'ph-calendar-check', 'type' => 'date_range', 'section' => 'Filtros Principais'],
        ]);

        return array_merge($fixos, $dadosCicloCache['dinamicos']);
    }

    protected function obterCicloPadrao(?int $cicloId = null): ?Ciclo
    {
        if ($cicloId) {
            return $this->obterCicloComPipeline($cicloId);
        }

        if ($this->cicloPadraoCarregado) {
            return $this->cicloPadraoMemo;
        }

        $this->cicloPadraoMemo = Cache::remember('reg_manager_ciclo_padrao_v1', 180, function () {
            $agora = now();

            $cicloAtivo = Ciclo::select(['id', 'nome', 'status', 'data_inicio', 'data_fim'])
                ->where('status', true)
                ->where('data_inicio', '<=', $agora)
                ->where('data_fim', '>=', $agora)
                ->first();

            return $cicloAtivo ?? Ciclo::select(['id', 'nome', 'status', 'data_inicio', 'data_fim'])->latest('id')->first();
        });

        $this->cicloPadraoCarregado = true;

        return $this->cicloPadraoMemo;
    }

    public function abrirModalMoverCiclo()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'alterar ciclo das inscrições')) {
            return;
        }

        if (count($this->selecionadas) === 0) return;
        $this->cicloDestinoId       = '';
        $this->modalMoverCicloAberto = true;
    }

    public function moverCicloLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'alterar ciclo das inscrições')) {
            return;
        }

        $this->validate(['cicloDestinoId' => 'required|exists:ciclos,id']);

        Inscricao::whereIn('id', $this->selecionadas)
            ->where('legado', false)
            ->update(['ciclo_id' => $this->cicloDestinoId]);

        $this->invalidarCacheListagem($this->filtroCiclo ? (int) $this->filtroCiclo : null);
        $this->invalidarCacheListagem((int) $this->cicloDestinoId);

        $this->modalMoverCicloAberto = false;
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: 'As inscrições foram transferidas de ciclo com sucesso!');
    }

    private function getVagasConfig(): array
    {
        return Cache::remember('vagas_config_ocupacao_v1', 300, function () {
            $regra      = ConfiguracaoGeral::where('chave', 'regra_ocupacao_vaga')->value('valor') ?? 'por_status';
            $statusJson = ConfiguracaoGeral::where('chave', 'status_ocupacao_vaga')->value('valor');
            $statusIds  = $statusJson ? json_decode($statusJson, true) : [];

            if (empty($statusIds)) {
                $statusIds = StatusInscricao::whereIn('nome', ['Aprovado', 'aprovado', 'Selecionado', 'selecionado', 'Matriculado'])
                    ->pluck('id')
                    ->all();
            }

            return ['regra' => $regra, 'status_ids' => $statusIds];
        });
    }

    public function fecharModal()
    {
        $this->modalAberto = false;
        $this->resetInputFields();
    }

    private function resetInputFields()
    {
        $this->nome    = '';
        $this->cpf     = '';
        $this->email   = '';
        $this->celular = '';
        $this->resetErrorBag();
    }

    public function abrirModal()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.criar', 'cadastrar novas inscrições')) {
            return;
        }

        $this->resetValidation();
        $this->reset(['nome', 'cpf', 'email', 'celular']);
        $this->modalAberto = true;
    }

    public function salvarNovaInscricao()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.criar', 'cadastrar novas inscrições')) {
            return;
        }

        $this->validate([
            'nome'     => 'required|string|min:3',
            'cpf'      => 'required|string|min:11',
            'email'    => 'required|email',
            'celular'  => 'nullable|string',
            'ciclo_id' => 'required|exists:ciclos,id',
        ]);

        $cpfLimpo = preg_replace('/[^0-9]/', '', $this->cpf);

        if (Inscricao::where('cpf', $cpfLimpo)->where('ciclo_id', $this->ciclo_id)->exists()) {
            $this->addError('cpf', 'Este CPF já está cadastrado neste ciclo.');
            return;
        }

        $payload = [
            'nome'                => $this->nome,
            'cpf'                 => $cpfLimpo,
            'email'               => $this->email,
            'celular'             => $this->celular,
            'ciclo_id'            => $this->ciclo_id,
            'origem'              => 'manual',
            'etapa_atual'         => 1,
            'status_inscricao_id' => 1,
            'criado_por'          => auth()->id(),
        ];

        if (auth()->user()->hasAnyRole(['dev', 'admin']) || auth()->user()->can('secretaria.solicitacoes.aprovar')) {
            $inscricao = Inscricao::create($payload);
            $this->invalidarCacheListagem((int) $this->ciclo_id);
            AutomacaoService::disparar('inscricao.criada', $inscricao);

            if (!empty($this->celular)) {
                \App\Jobs\SincronizarContatoSuriJob::dispatch(
                    inscricaoId: (int) $inscricao->id,
                    studentId: null,
                    nomeManual: trim((string) $this->nome),
                    telefoneManual: preg_replace('/\D/', '', (string) $this->celular),
                    emailManual: $this->email,
                    cpfManual: $cpfLimpo
                )->afterResponse();
            }

            $this->dispatch('sucesso', msg: 'Inscrição efetivada e e-mail de acesso enviado ao estudante!');
        } else {
            $solicitacao = Solicitacao::create([
                'tema'             => 'cadastro_nova_inscricao',
                'solicitante_type' => User::class,
                'solicitante_id'   => auth()->id(),
                'justificativa'    => 'Cadastro inserido por ' . auth()->user()->name . '. Aguardando análise para liberação oficial.',
                'status'           => 'pendente',
                'payload'          => $payload,
            ]);

            $emailSistema = ConfiguracaoGeral::where('chave', 'email_sistema')->value('valor') ?? 'admin@percorre.com';

            AutomacaoService::disparar('inscricao.solicitacao_cadastro', $emailSistema, [
                'nome_solicitante' => auth()->user()->name,
                'justificativa'    => $solicitacao->justificativa,
            ]);

            $this->dispatch('sucesso', msg: 'A solicitação de cadastro foi encaminhada para aprovação da coordenação.');
        }

        $this->fecharModal();
    }

    public function toggleLegado(int $id): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.legado', 'alterar status de legado da inscrição')) {
            return;
        }

        $insc = Inscricao::select(['id', 'ciclo_id', 'legado'])->findOrFail($id);
        $insc->legado = !$insc->legado;
        $insc->save();

        $this->invalidarCacheListagem((int) $insc->ciclo_id);
        $this->dispatch('sucesso', msg: $insc->legado
            ? "Inscrição #{$insc->id} marcada como Legado (somente leitura)!"
            : "Inscrição #{$insc->id} desmarcada como Legado (edição liberada)!");
    }

    public function definirLegadoEmLote(bool $statusLegado): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.legado', 'definir inscrições como legado em lote')) {
            return;
        }

        if (empty($this->selecionadas)) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição.');
            return;
        }

        $qtd = Inscricao::whereIn('id', $this->selecionadas)->update(['legado' => $statusLegado]);

        $this->invalidarCacheListagem();
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: $statusLegado
            ? "{$qtd} inscrição(ões) marcada(s) como Legado (somente visualização)!"
            : "{$qtd} inscrição(ões) desmarcada(s) como Legado (edição reativada)!");
    }

    public function excluirInscricao($id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.excluir', 'excluir inscrições')) {
            return;
        }

        $insc = Inscricao::select(['id', 'ciclo_id', 'legado'])->findOrFail($id);
        if ($insc->legado) {
            $this->dispatch('erro', msg: 'Inscrições marcadas como Legado não podem ser excluídas ou alteradas.');
            return;
        }
        $cicloId = (int) $insc->ciclo_id;
        $insc->delete();

        $this->invalidarCacheListagem($cicloId);

        if (($key = array_search((string) $id, $this->selecionadas, true)) !== false || ($key = array_search((int) $id, $this->selecionadas, true)) !== false) {
            unset($this->selecionadas[$key]);
            $this->selecionadas = array_values($this->selecionadas);
        }

        $this->dispatch('sucesso', msg: 'Inscrição removida permanentemente com sucesso!');
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtroUnidade', 'filtroTurno', 'filtroCurso', 'filtroCiclo', 'filtroNome', 'filtroStatus', 'filtroEtapa'], true)) {
            $this->resetPage();
            $this->desmarcarTodas();

            if ($nomePropriedade === 'filtroCiclo') {
                $this->filtroEtapa = '';
                unset($this->esquemaFiltros);
                unset($this->filtrosAvancados['intervalo_metrica'], $this->filtrosAvancados['etapa_atual']);
                foreach (array_keys($this->filtrosAvancados) as $kFiltro) {
                    if (str_starts_with((string) $kFiltro, 'dinamico:')) {
                        unset($this->filtrosAvancados[$kFiltro]);
                    }
                }
            }
        }
    }

    protected function aplicarFiltrosVirtuais($query, ?int $cicloIdRef): void
    {
        $intervaloId = $this->filtrosAvancados['intervalo_metrica'] ?? null;
        if (!empty($intervaloId) && $cicloIdRef) {
            $datasMetricasRaw = Cache::remember("ciclo_datas_metricas_{$cicloIdRef}", 300, function () use ($cicloIdRef) {
                $raw = Ciclo::where('id', $cicloIdRef)->value('datas_metricas');
                return is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            });

            foreach ($datasMetricasRaw as $idx => $dm) {
                $chaveDm = (string) ($dm['id'] ?? $idx);
                if ($chaveDm === (string) $intervaloId && !empty($dm['data_inicio'])) {
                    $inicioDt = \Carbon\Carbon::parse($dm['data_inicio'])->format('Y-m-d H:i:s');
                    $query->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) >= ?', [$inicioDt]);

                    if (!empty($dm['data_fim'])) {
                        $fimDt = \Carbon\Carbon::parse($dm['data_fim'])->format('Y-m-d H:i:s');
                        $query->whereRaw('COALESCE(inscricoes.data_inscricao, inscricoes.created_at) <= ?', [$fimDt]);
                    }
                    break;
                }
            }
        }

        $filtroMatriculado = $this->filtrosAvancados['matriculado'] ?? null;
        if ($filtroMatriculado !== null && $filtroMatriculado !== '') {
            $idsMatriculados = \App\Modules\Student\Domain\Models\Student::where('matriculado', true)->select('id');
            if ((string) $filtroMatriculado === '1') {
                $query->whereIn('inscricoes.student_id', $idsMatriculados);
            } else {
                $query->where(function ($q) use ($idsMatriculados) {
                    $q->whereNull('inscricoes.student_id')
                      ->orWhereNotIn('inscricoes.student_id', $idsMatriculados);
                });
            }
        }

        // Filtro: Inscrições sem Unidade, Curso e/ou Turno selecionados
        $vinculosPendentes = array_values(array_filter((array) ($this->filtrosAvancados['vinculos_pendentes'] ?? [])));
        if (!empty($vinculosPendentes)) {
            if (in_array('qualquer_vazio', $vinculosPendentes, true)) {
                $query->where(function ($q) {
                    $q->whereNull('inscricoes.unidade_id')
                      ->orWhereNull('inscricoes.curso_id')
                      ->orWhereNull('inscricoes.turno_id');
                });
            } else {
                foreach ($vinculosPendentes as $vp) {
                    if ($vp === 'sem_unidade') $query->whereNull('inscricoes.unidade_id');
                    if ($vp === 'sem_curso')   $query->whereNull('inscricoes.curso_id');
                    if ($vp === 'sem_turno')   $query->whereNull('inscricoes.turno_id');
                }
            }
        }

        // Filtro: Declaração PcD (cobre sim/s/1/true vs nao/n/0/false/null/vazio)
        $filtroPcd = $this->filtrosAvancados['possui_deficiencia'] ?? null;
        if ($filtroPcd !== null && $filtroPcd !== '') {
            if ((string) $filtroPcd === 'sim') {
                $query->whereRaw("LOWER(TRIM(COALESCE(inscricoes.possui_deficiencia::text, ''))) IN ('sim', 's', '1', 'true')");
            } else {
                $query->whereRaw("LOWER(TRIM(COALESCE(inscricoes.possui_deficiencia::text, ''))) NOT IN ('sim', 's', '1', 'true')");
            }
        }

        // Filtro: Envio de Laudo Médico PcD
        $filtroLaudoPcd = $this->filtrosAvancados['laudo_pcd_status'] ?? null;
        if ($filtroLaudoPcd !== null && $filtroLaudoPcd !== '') {
            if ((string) $filtroLaudoPcd === '1') {
                $query->whereRaw("COALESCE(NULLIF(inscricoes.dados_dinamicos->>'laudo_pcd', ''), '') <> ''");
            } else {
                $query->whereRaw("COALESCE(NULLIF(inscricoes.dados_dinamicos->>'laudo_pcd', ''), '') = ''");
            }
        }
    }

    protected function obterQueryFiltrada()
    {
        $query = Inscricao::query();

        if (!empty($this->filtroNome)) {
            $termo = trim((string) $this->filtroNome);
            $query->where(function ($q) use ($termo) {
                $q->where('inscricoes.nome', 'ilike', '%' . $termo . '%')
                  ->orWhere('inscricoes.cpf', 'like', '%' . $termo . '%')
                  ->orWhere('inscricoes.email', 'ilike', '%' . $termo . '%');
            });
        }
        if (!empty($this->filtroStatus))  $query->where('inscricoes.status_inscricao_id', $this->filtroStatus);
        if (!empty($this->filtroUnidade)) $query->where('inscricoes.unidade_id', $this->filtroUnidade);
        if (!empty($this->filtroTurno))   $query->where('inscricoes.turno_id', $this->filtroTurno);
        if (!empty($this->filtroCurso))   $query->where('inscricoes.curso_id', $this->filtroCurso);
        if (!empty($this->filtroCiclo))   $query->where('inscricoes.ciclo_id', $this->filtroCiclo);
        if (!empty($this->filtroEtapa)) {
            if ($this->filtroEtapa === 'Finalizado') {
                $query->where('inscricoes.etapa_atual', 99);
            } else {
                $query->where('inscricoes.etapa_atual', $this->filtroEtapa);
            }
        }

        $cicloIdRef = $this->filtroCiclo ? (int) $this->filtroCiclo : $this->obterCicloPadrao()?->id;
        $this->aplicarFiltrosVirtuais($query, $cicloIdRef);

        $filtrosOriginais = $this->filtrosAvancados;
        unset(
            $this->filtrosAvancados['intervalo_metrica'],
            $this->filtrosAvancados['matriculado'],
            $this->filtrosAvancados['vinculos_pendentes'],
            $this->filtrosAvancados['possui_deficiencia'],
            $this->filtrosAvancados['laudo_pcd_status']
        );

        try {
            $this->aplicarFiltrosAvancadosNaQuery($query, $this->esquemaFiltros, 'inscricoes', 'dados_dinamicos');
        } finally {
            $this->filtrosAvancados = $filtrosOriginais;
        }

        return $query;
    }

    #[Renderless]
    public function abrirRegras(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar critérios e acertos')) {
            return;
        }

        $inscricao = Inscricao::select(['id', 'ciclo_id', 'pontuacao_detalhes'])
            ->with('ciclo:id,regras_pontuacao')
            ->findOrFail($id);

        $regrasRaw = is_string($inscricao->ciclo?->regras_pontuacao)
            ? json_decode($inscricao->ciclo->regras_pontuacao, true)
            : ($inscricao->ciclo?->regras_pontuacao ?? []);

        $detalhes = is_string($inscricao->pontuacao_detalhes)
            ? json_decode($inscricao->pontuacao_detalhes, true)
            : ($inscricao->pontuacao_detalhes ?? []);

        $auditoria = $detalhes['auditoria_detalhada'] ?? [];

        $agrupadas = collect($regrasRaw)->groupBy(fn($r) => $r['campo'] ?? 'Regra Global');

        $html = '<div class="space-y-6">';
        foreach ($agrupadas as $campo => $regras) {
            $nomeCampoFormatado = e(str_replace('_', ' ', strtoupper((string) $campo)));
            $html .= "<div class='bg-gray-50 dark:bg-gray-800 rounded-xl p-4 border border-gray-200 dark:border-gray-700 shadow-sm'>";
            $html .= "<h4 class='text-xs font-bold text-gray-500 mb-3 tracking-wider flex items-center gap-2'><i class='ph-fill ph-check-square-offset text-purpura-500'></i> {$nomeCampoFormatado}</h4>";
            $html .= "<div class='space-y-2'>";

            foreach ($regras as $regra) {
                $tipo     = $regra['tipo_regra'] ?? 'padrao';
                $pontos   = $regra['pontos'] ?? 0;
                $operador = $regra['operador'] ?? '=';
                $valor    = $regra['valor'] ?? '';

                $valores     = array_map('trim', explode(',', (string) $valor));
                $condicaoStr = match ($operador) {
                    '='       => "Igual a '{$valor}'",
                    '!='      => "Diferente de '{$valor}'",
                    '>='      => "Maior ou igual a {$valor}",
                    '<='      => "Menor ou igual a {$valor}",
                    '>'       => "Maior que {$valor}",
                    '<'       => "Menor que {$valor}",
                    'between' => 'Entre ' . ($valores[0] ?? '') . ' e ' . ($valores[1] ?? ''),
                    'in'      => 'Dentre: ' . implode(' ou ', $valores),
                    default   => "{$operador} {$valor}",
                };

                $pontosStr = $tipo === 'multiplicador_percentual' ? "+{$pontos}%" : "+{$pontos} pts";

                $atendida = false;
                foreach ($auditoria as $aud) {
                    $campoAuditoria = strtolower(trim((string) ($aud['campo_avaliado'] ?? '')));
                    $campoAtual     = strtolower(trim((string) $campo));

                    if ($campoAuditoria === $campoAtual || str_contains($campoAuditoria, $campoAtual) || str_contains($campoAtual, $campoAuditoria)) {
                        if (($aud['pontos_ganhos'] ?? null) == $pontos) {
                            $condAudLimpa = str_replace('Exigência: ', '', (string) ($aud['condicao'] ?? ''));

                            if ($condAudLimpa === $condicaoStr || str_contains($condAudLimpa, $condicaoStr) || str_contains($condicaoStr, $condAudLimpa)) {
                                $atendida = true;
                                break;
                            }

                            if (in_array($operador, ['between', 'in'], true)) {
                                $allMatched = true;
                                foreach ($valores as $v) {
                                    if (!str_contains($condAudLimpa, trim($v))) {
                                        $allMatched = false;
                                        break;
                                    }
                                }
                                if ($allMatched) {
                                    $atendida = true;
                                    break;
                                }
                            }

                            if (!empty($valor) && str_contains($condAudLimpa, (string) $valor)) {
                                $atendida = true;
                                break;
                            }
                        }
                    }
                }

                $bgClass   = $atendida ? 'bg-green-50 border-green-200 dark:bg-green-900/30 dark:border-green-800' : 'bg-white border-gray-100 dark:bg-gray-700 dark:border-gray-600';
                $icon      = $atendida ? '<i class="ph-fill ph-check-circle text-green-500 text-lg"></i>' : '<i class="ph ph-circle text-gray-300 text-lg"></i>';
                $textColor = $atendida ? 'text-green-800 dark:text-green-400' : 'text-gray-700 dark:text-gray-300';
                $ptsColor  = $atendida ? 'text-green-700 bg-green-100 dark:bg-green-900/50 px-2 py-0.5 rounded' : 'text-gray-400';

                $html .= "<div class='flex items-center justify-between p-3 rounded-lg border {$bgClass}'>";
                $html .= "<div class='flex items-center gap-3'>{$icon}<span class='block text-sm font-bold {$textColor}'>" . e($condicaoStr) . '</span></div>';
                $html .= "<span class='font-black text-[10px] {$ptsColor}'>" . e($pontosStr) . '</span>';
                $html .= '</div>';
            }
            $html .= '</div></div>';
        }
        $html .= '</div>';

        if ($agrupadas->isEmpty()) {
            $html = '<div class="text-center py-8 text-gray-500"><i class="ph-fill ph-warning-circle text-4xl mb-2 text-gray-300"></i><p>Nenhuma regra configurada no ciclo.</p></div>';
        }

        $this->dispatch('load-quick-view', [
            'title'           => 'Critérios atingidos',
            'subtitle'        => 'Detalhamento da pontuação',
            'icon'            => 'ph-list-numbers',
            'maxWidth'        => 'xl',
            'allowFullscreen' => true,
            'data'            => [
                'Critérios e Acertos do Candidato' => $html,
            ],
        ]);
    }

    #[Renderless]
    public function showQuickView(int $id)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar ficha rápida da inscrição')) {
            return;
        }

        $inscricao = Inscricao::with([
            'curso:id,nome',
            'unidade:id,nome',
            'turno:id,nome',
            'statusInscricao:id,nome',
        ])->findOrFail($id);

        $u            = auth()->user();
        $isDev        = $u->hasRole('dev');
        $podeStatus   = feature('inscricao.inscritos.status') && ($isDev || $u->can('inscricao.inscritos.status'));
        $podeLaudo    = feature('inscricao.inscritos.visualizar_laudo') && ($isDev || $u->can('inscricao.inscritos.visualizar_laudo'));
        $podeDetalhar = feature('inscricao.inscritos.detalhar') && ($isDev || $u->can('inscricao.inscritos.detalhar'));

        if ($inscricao->legado) {
            $botoesAcao = '<div class="mt-2 p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold flex items-center gap-2">'
                . '<i class="ph-fill ph-lock-key text-base text-amber-600"></i>'
                . '<span>REGISTRO LEGADO (' . e(mb_strtoupper($inscricao->statusInscricao->nome ?? 'Fixo', 'UTF-8')) . ') — Somente Visualização</span>'
                . '</div>';
        } elseif (!$podeStatus) {
            $botoesAcao = '<span class="inline-block mt-1 px-2.5 py-1 text-xs font-bold uppercase rounded border bg-gray-100 text-gray-700 border-gray-200">'
                . e($inscricao->statusInscricao->nome ?? 'Pendente') . '</span>';
        } else {
            $statusDisponiveis = Cache::remember('period_status_disponiveis', 300, fn() =>
                StatusInscricao::orderBy('nome')->get(['id', 'nome'])
            );

            $botoesAcao = '<div class="mt-2 relative">';
            $botoesAcao .= '<select x-on:change="$dispatch(\'quick-change-status\', { id: ' . $id . ', statusId: $event.target.value })" class="w-full text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-lg shadow-sm py-2.5 px-3 focus:outline-none focus:ring-2 focus:ring-purpura-500 focus:border-purpura-500 appearance-none cursor-pointer hover:bg-gray-50 dark:bg-gray-800 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700 transition-colors">';

            foreach ($statusDisponiveis as $st) {
                $selected = $st->id == $inscricao->status_inscricao_id ? 'selected' : '';
                $prefix   = $selected ? 'ATUAL: ' : '';
                $botoesAcao .= '<option value="' . $st->id . '" ' . $selected . '>' . $prefix . e(mb_strtoupper($st->nome, 'UTF-8')) . '</option>';
            }

            $botoesAcao .= '</select>';
            $botoesAcao .= '<div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-gray-500"><i class="ph-bold ph-caret-down"></i></div>';
            $botoesAcao .= '</div>';
        }

        $detalhesDinamicos   = '';
        $dadosDinamicosArray = is_string($inscricao->dados_dinamicos)
            ? (json_decode($inscricao->dados_dinamicos, true) ?: [])
            : ($inscricao->dados_dinamicos ?? []);

        if (!empty($dadosDinamicosArray) && is_array($dadosDinamicosArray)) {
            $detalhesDinamicos .= '<div class="mt-2 grid grid-cols-1 gap-2">';

            $renderValor = null;
            $renderValor = function ($v) use (&$renderValor): string {
                if ($v === null || $v === '') {
                    return '-';
                }
                if (is_bool($v)) {
                    return $v ? 'Sim' : 'Não';
                }
                if (is_array($v)) {
                    $partes = [];
                    foreach ($v as $subKey => $subVal) {
                        if ($subVal === null || $subVal === '' || $subVal === []) continue;
                        $subRenderizado = $renderValor($subVal);
                        if (is_string($subKey) && !is_numeric($subKey)) {
                            $rotuloSub = e(ucfirst(str_replace('_', ' ', $subKey)));
                            $partes[]  = "<div><span class='text-xs text-gray-500 font-semibold'>{$rotuloSub}:</span> {$subRenderizado}</div>";
                        } else {
                            $partes[] = "<div>{$subRenderizado}</div>";
                        }
                    }
                    return !empty($partes) ? '<div class="flex flex-col gap-1">' . implode('', $partes) . '</div>' : '-';
                }
                if (is_object($v)) {
                    return htmlspecialchars(json_encode($v, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                }

                $strVal = (string) $v;

                if (str_starts_with($strVal, 'data:image/')) {
                    return '<img src="' . $strVal . '" class="max-h-16 rounded border border-gray-200 bg-white p-1 mt-1">';
                }

                if (str_starts_with($strVal, 'inscricoes/') || str_starts_with($strVal, 'formularios/') || str_starts_with($strVal, 'pre_inscricoes/') || preg_match('/\.(pdf|jpg|jpeg|png|webp|mp4|mov|docx?|xlsx?)$/i', $strVal)) {
                    $url         = asset('storage/' . $strVal);
                    $nomeArquivo = e(basename($strVal));
                    $isImagem    = preg_match('/\.(jpg|jpeg|png|webp|gif)$/i', $strVal);

                    if ($isImagem) {
                        return '<div class="flex items-center gap-2 mt-1"><img src="' . $url . '" class="w-10 h-10 rounded object-cover border border-gray-200 shrink-0"><a href="' . $url . '" target="_blank" class="text-purpura-600 hover:underline font-bold text-xs truncate max-w-[180px]">' . $nomeArquivo . ' ↗</a></div>';
                    }
                    return '<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1.5 text-purpura-600 hover:underline font-bold text-xs mt-1"><i class="ph ph-file-text text-base"></i> ' . $nomeArquivo . ' ↗</a>';
                }
                return htmlspecialchars($strVal, ENT_QUOTES, 'UTF-8');
            };

            foreach ($dadosDinamicosArray as $chave => $valor) {
                $chaveStr = (string) $chave;
                if (
                    $chaveStr === 'laudo_pcd' ||
                    str_starts_with($chaveStr, '_') ||
                    str_starts_with(strtolower($chaveStr), 'ui_') ||
                    str_contains(strtolower($chaveStr), 'form_config') ||
                    in_array(strtolower(trim($chaveStr)), ['submission started', 'last updated'], true)
                ) {
                    continue;
                }

                $htmlConteudo = $renderValor($valor);

                $detalhesDinamicos .= '<div class="bg-gray-50 dark:bg-gray-800 p-2.5 rounded border border-gray-100 dark:border-gray-700">'
                    . '<span class="block text-[10px] uppercase text-gray-500 font-bold mb-0.5">' . htmlspecialchars(str_replace('_', ' ', $chaveStr), ENT_QUOTES, 'UTF-8') . '</span>'
                    . '<span class="text-sm font-medium text-gray-900 dark:text-gray-200">' . ($htmlConteudo ?: '-') . '</span>'
                    . '</div>';
            }
            $detalhesDinamicos .= '</div>';
        } else {
            $detalhesDinamicos = '<span class="text-gray-500 text-sm italic">Nenhum dado complementar registado.</span>';
        }

        $isCandidatoPcd  = in_array(strtolower((string) ($inscricao->possui_deficiencia ?? 'nao')), ['sim', '1', 'true', 's'], true);
        $caminhoLaudoPcd = $dadosDinamicosArray['laudo_pcd'] ?? null;

        $blocoPcdHtml = '<span class="text-gray-500 text-xs">Não declarou deficiência (PcD).</span>';
        if ($isCandidatoPcd) {
            $natLabel     = ucfirst((string) ($inscricao->natureza_deficiencia ?: 'Não especificada'));
            $blocoPcdHtml = '<div class="space-y-2 text-xs">'
                . '<div><span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">Sim — Natureza: ' . e($natLabel) . '</span></div>';

            if (!empty($caminhoLaudoPcd)) {
                if ($podeLaudo) {
                    $urlLaudo      = asset('storage/' . $caminhoLaudoPcd);
                    $nomeLaudo     = basename((string) $caminhoLaudoPcd);
                    $blocoPcdHtml .= '<div class="p-2.5 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 flex items-center justify-between gap-2">'
                        . '<span class="font-medium text-gray-700 dark:text-gray-200 truncate">' . e($nomeLaudo) . '</span>'
                        . '<div class="flex items-center gap-1.5 shrink-0">'
                        . '<a href="' . $urlLaudo . '" target="_blank" class="px-2.5 py-1 rounded bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 font-bold text-purpura-600 hover:bg-purpura-50">Visualizar ↗</a>'
                        . '<a href="' . $urlLaudo . '" download="' . e($nomeLaudo) . '" class="px-2.5 py-1 rounded bg-purpura-600 text-white font-bold hover:bg-purpura-700">Baixar</a>'
                        . '</div></div>';
                } else {
                    $blocoPcdHtml .= '<div class="text-gray-500 text-xs">Laudo anexado (sem permissão para visualizar).</div>';
                }
            } else {
                $blocoPcdHtml .= '<div class="text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2">'
                    . 'Laudo não enviado na inscrição (será exigido na matrícula).'
                    . '</div>';
            }
            $blocoPcdHtml .= '</div>';
        }

        $quickViewData = [
            'Acessibilidade / PcD e Laudo' => $blocoPcdHtml,
            'Status do Candidato'          => $botoesAcao,
            'Interesse Acadêmico'          => '<div class="text-sm"><b>Unidade:</b> ' . e($inscricao->unidade->nome ?? '-') . '<br><b>Curso:</b> ' . e($inscricao->curso->nome ?? '-') . '<br><b>Turno:</b> ' . e($inscricao->turno->nome ?? '-') . '</div>',
            'Informações do Formulário'    => $detalhesDinamicos,
            'Pontuação'                    => '<span class="font-bold text-purpura-600 text-2xl">' . ($inscricao->pontuacao_total ?? 0) . ' pts</span>',
        ];

        if ($podeDetalhar) {
            $quickViewData['Ações Extras'] = '<a href="' . route('inscricoes.show', $inscricao->id) . '" class="font-bold text-purpura-600 hover:underline">Ver Auditoria Completa</a>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => $inscricao->nome,
            'subtitle' => 'CPF: ' . $inscricao->cpf . ' • ' . $inscricao->email,
            'icon'     => 'ph-user-focus',
            'data'     => $quickViewData,
        ]);
    }

    private function validarVagasDisponiveisParaAprovacao($inscricoes, $statusId)
    {
        $config = $this->getVagasConfig();

        if (!in_array((string) $statusId, $config['status_ids']) && !in_array((int) $statusId, $config['status_ids'])) {
            return $inscricoes;
        }

        $agrupadas = $inscricoes->groupBy(fn($insc) => "{$insc->unidade_id}-{$insc->curso_id}-{$insc->turno_id}");

        $inscricoesAprovadas = collect();

        foreach ($agrupadas as $chave => $grupoInscricoes) {
            $partes = explode('-', $chave);
            if (count($partes) !== 3 || empty($partes[0]) || empty($partes[1]) || empty($partes[2])) {
                $this->dispatch('erro', msg: 'Algumas inscrições sem vínculos acadêmicos foram ignoradas na aprovação.');
                continue;
            }

            [$unidade_id, $curso_id, $turno_id] = $partes;
            $cicloAlvo = $this->filtroCiclo ?: $grupoInscricoes->first()->ciclo_id;

            $oferta = OfertaVaga::where('ciclo_id', $cicloAlvo)
                ->where('unidade_id', $unidade_id)
                ->where('curso_id', $curso_id)
                ->where('turno_id', $turno_id)
                ->first();

            if (!$oferta) {
                $this->dispatch('erro', msg: 'Não há oferta de vagas configurada para uma das combinações selecionadas. Ignorado.');
                continue;
            }

            $queryOcupadas = Inscricao::where('ciclo_id', $cicloAlvo)
                ->where('unidade_id', $unidade_id)
                ->where('curso_id', $curso_id)
                ->where('turno_id', $turno_id)
                ->whereNotIn('id', $grupoInscricoes->pluck('id')->all());

            if ($config['regra'] === 'por_matricula') {
                $queryOcupadas->where(function ($q) use ($config) {
                    $q->whereIn('student_id', \App\Modules\Student\Domain\Models\Student::where('matriculado', true)->select('id'))
                      ->orWhereIn('status_inscricao_id', $config['status_ids']);
                });
            } else {
                $queryOcupadas->whereIn('status_inscricao_id', $config['status_ids']);
            }

            $ocupadas        = $queryOcupadas->count();
            $vagasRestantes  = $oferta->vagas - $ocupadas;
            $tentandoAprovar = $grupoInscricoes->count();

            if ($vagasRestantes <= 0) {
                $cursoNome = $grupoInscricoes->first()->curso->nome ?? 'Curso';
                $this->dispatch('erro', msg: "Vagas esgotadas para {$cursoNome}. Nenhuma nova inscrição foi aprovada nesta turma.");
                continue;
            }

            if ($tentandoAprovar > $vagasRestantes) {
                $cursoNome = $grupoInscricoes->first()->curso->nome ?? 'Curso';
                $this->dispatch('erro', msg: "Atenção: Restavam apenas {$vagasRestantes} vagas para {$cursoNome}. Aprovamos apenas essa quantidade respeitando a ordem do ranking!");
                $inscricoesAprovadas = $inscricoesAprovadas->merge($grupoInscricoes->take($vagasRestantes));
            } else {
                $inscricoesAprovadas = $inscricoesAprovadas->merge($grupoInscricoes);
            }
        }

        return $inscricoesAprovadas;
    }

    #[On('quick-change-status')]
    public function alterarStatusQuickView($id, $statusId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status da inscrição')) {
            return;
        }

        $inscricao = Inscricao::with(['curso:id,nome', 'ciclo:id,bloqueado'])->find($id);
        if (!$inscricao) {
            return;
        }

        if ($inscricao->legado) {
            $this->dispatch('erro', msg: 'Esta inscrição é um registro Legado e permite apenas visualização.');
            return;
        }

        if ($inscricao->ciclo && $inscricao->ciclo->bloqueado) {
            $this->dispatch('erro', msg: 'O ciclo desta inscrição está bloqueado para edições diretas.');
            return;
        }

        if ((int) $inscricao->status_inscricao_id === (int) $statusId) {
            $this->dispatch('erro', msg: 'O candidato já está neste status!');
            return;
        }

        $inscricoesProcessar = $this->validarVagasDisponiveisParaAprovacao(collect([$inscricao]), $statusId);
        if ($inscricoesProcessar->isEmpty()) return;

        $this->verificarAntiSpam($inscricoesProcessar, $statusId, false);
    }

    public function abrirModalSolicitacao()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'solicitar alteração de status')) {
            return;
        }

        if (count($this->selecionadas) === 0) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição para solicitar alteração.');
            return;
        }

        $this->inscricoesParaSolicitar       = $this->selecionadas;
        $this->justificativaSolicitacao      = '';
        $this->statusDesejadoSolicitacao     = '';
        $this->modalSolicitarAlteracaoAberto = true;
    }

    #[Computed]
    public function inscricoesSolicitacaoModal()
    {
        if (!$this->modalSolicitarAlteracaoAberto || empty($this->inscricoesParaSolicitar)) {
            return collect();
        }

        return Inscricao::select(['id', 'nome', 'cpf', 'curso_id', 'unidade_id'])
            ->with(['curso:id,nome', 'unidade:id,nome'])
            ->whereIn('id', $this->inscricoesParaSolicitar)
            ->get();
    }

    public function removerDaSolicitacao($id)
    {
        $this->inscricoesParaSolicitar = array_values(array_diff($this->inscricoesParaSolicitar, [(string) $id, (int) $id]));
        unset($this->inscricoesSolicitacaoModal);
        if (count($this->inscricoesParaSolicitar) === 0) {
            $this->modalSolicitarAlteracaoAberto = false;
        }
    }

    public function enviarSolicitacaoAlteracao()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'enviar solicitação de alteração de status')) {
            return;
        }

        $this->validate([
            'justificativaSolicitacao'  => 'required|string|min:10',
            'statusDesejadoSolicitacao' => 'required|exists:status_inscricoes,id',
            'inscricoesParaSolicitar'   => 'required|array|min:1',
        ], [
            'justificativaSolicitacao.required'  => 'A justificativa é obrigatória.',
            'justificativaSolicitacao.min'       => 'A justificativa deve conter pelo menos 10 caracteres.',
            'statusDesejadoSolicitacao.required' => 'Selecione o status desejado para as inscrições.',
        ]);

        $statusNovo = StatusInscricao::find($this->statusDesejadoSolicitacao);
        $qtd        = count($this->inscricoesParaSolicitar);

        Solicitacao::create([
            'tema'             => 'alteracao_status_ciclo_bloqueado',
            'solicitante_type' => User::class,
            'solicitante_id'   => auth()->id(),
            'justificativa'    => $this->justificativaSolicitacao,
            'status'           => 'pendente',
            'payload'          => [
                'inscricoes_ids'   => $this->inscricoesParaSolicitar,
                'novo_status_id'   => (int) $this->statusDesejadoSolicitacao,
                'novo_status_nome' => $statusNovo?->nome,
                'ciclo_id'         => $this->filtroCiclo,
                'quantidade'       => $qtd,
            ],
        ]);

        $emailSistema = ConfiguracaoGeral::where('chave', 'email_sistema')->value('valor') ?? 'admin@percorre.com';
        AutomacaoService::disparar('inscricao.solicitacao_alteracao', $emailSistema, [
            'nome_solicitante' => auth()->user()->name,
            'quantidade'       => $qtd,
            'status_desejado'  => $statusNovo?->nome,
            'justificativa'    => $this->justificativaSolicitacao,
        ]);

        $this->modalSolicitarAlteracaoAberto = false;
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: "Solicitação de alteração para {$qtd} inscrições enviada para aprovação!");
    }

    public function selecionarQuantidade($quantidade)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.selecionar', 'selecionar inscrições em lote')) {
            return;
        }

        $this->desmarcarTodas();
        $query        = $this->obterQueryFiltrada()->apenasVinculosPermitidos();
        $temRanking   = (clone $query)->whereNotNull('posicao_ranking_geral')->exists();
        $temPontuacao = (clone $query)->where('pontuacao_total', '>', 0)->exists();

        if ($temRanking) {
            $this->ordenacaoCampo   = 'posicao_ranking_geral';
            $this->ordenacaoDirecao = 'asc';
            $query->whereNotNull('posicao_ranking_geral')->orderByRaw('posicao_ranking_geral ASC NULLS LAST');
        } elseif ($temPontuacao) {
            $this->ordenacaoCampo   = 'pontuacao_total';
            $this->ordenacaoDirecao = 'desc';
            $query->where('pontuacao_total', '>', 0)->orderBy('pontuacao_total', 'desc')->orderBy('created_at', 'asc');
        } else {
            $this->ordenacaoCampo   = 'id';
            $this->ordenacaoDirecao = 'asc';
            $query->orderBy('id', 'asc');
        }

        $this->resetPage();
        $this->selecionadas = $query->where('legado', false)
            ->take((int) $quantidade)
            ->pluck('inscricoes.id')
            ->map(fn($id) => (string) $id)
            ->all();

        $this->dispatch('sucesso', msg: count($this->selecionadas) . ' inscrições selecionadas e a tabela foi reordenada.');
    }

    public function abrirModalSelecaoAvancada()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.selecionar', 'usar seleção avançada')) {
            return;
        }

        $this->modalSelecaoAvancadaAberto = true;
    }

    public function executarSelecaoAvancada()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.selecionar', 'executar seleção avançada')) {
            return;
        }

        $this->validate(['selecaoQtd' => 'required|integer|min:1']);

        $cicloIdReferencia = $this->filtroCiclo ?: $this->obterCicloPadrao()?->id;

        if (empty($cicloIdReferencia)) {
            $this->dispatch('erro', msg: 'Por favor, selecione um Ciclo no filtro superior antes de utilizar a seleção avançada.');
            return;
        }

        $idsSelecionados = [];

        if ($this->selecaoPreencherVagas) {
            $queryOfertas = OfertaVaga::query()->where('ciclo_id', $cicloIdReferencia);
            $config       = $this->getVagasConfig();

            foreach ($queryOfertas->get() as $oferta) {
                if ($oferta->vagas <= 0) continue;

                $queryOcupadas = Inscricao::where('ciclo_id', $oferta->ciclo_id)
                    ->where('unidade_id', $oferta->unidade_id)
                    ->where('curso_id', $oferta->curso_id)
                    ->where('turno_id', $oferta->turno_id);

                if ($config['regra'] === 'por_matricula') {
                    $queryOcupadas->where(function ($q) use ($config) {
                        $q->whereIn('student_id', \App\Modules\Student\Domain\Models\Student::where('matriculado', true)->select('id'))
                          ->orWhereIn('status_inscricao_id', $config['status_ids']);
                    });
                } else {
                    $queryOcupadas->whereIn('status_inscricao_id', $config['status_ids']);
                }

                $vagasOcupadas  = $queryOcupadas->count();
                $vagasRestantes = $oferta->vagas - $vagasOcupadas;
                if ($vagasRestantes <= 0) continue;

                $queryInsc = $this->obterQueryFiltrada()
                    ->apenasVinculosPermitidos()
                    ->where('inscricoes.legado', false)
                    ->where('inscricoes.ciclo_id', $oferta->ciclo_id)
                    ->where('inscricoes.unidade_id', $oferta->unidade_id)
                    ->where('inscricoes.curso_id', $oferta->curso_id)
                    ->where('inscricoes.turno_id', $oferta->turno_id)
                    ->whereNotIn('inscricoes.id', $idsSelecionados);

                if ((clone $queryInsc)->whereNotNull('posicao_ranking')->exists()) {
                    $queryInsc->orderByRaw('posicao_ranking ASC NULLS LAST');
                } elseif ((clone $queryInsc)->where('pontuacao_total', '>', 0)->exists()) {
                    $queryInsc->orderBy('pontuacao_total', 'desc')->orderBy('created_at', 'asc');
                } else {
                    $queryInsc->orderBy('id', 'asc');
                }

                $ids             = $queryInsc->limit($vagasRestantes)->pluck('inscricoes.id')->all();
                $idsSelecionados = array_merge($idsSelecionados, $ids);
            }
        } else {
            if ($this->selecaoModo === 'global') {
                $query = $this->obterQueryFiltrada()
                    ->apenasVinculosPermitidos()
                    ->where('inscricoes.legado', false);

                if ($this->selecaoBase === 'ranking_geral')      $query->orderByRaw('posicao_ranking_geral ASC NULLS LAST');
                elseif ($this->selecaoBase === 'ranking_turma')  $query->orderByRaw('posicao_ranking ASC NULLS LAST');
                else                                             $query->orderBy('pontuacao_total', 'desc')->orderBy('created_at', 'asc');

                $idsSelecionados = $query->limit($this->selecaoQtd)->pluck('inscricoes.id')->all();
            } else {
                $agrupadas = $this->obterQueryFiltrada()
                    ->apenasVinculosPermitidos()
                    ->where('inscricoes.legado', false)
                    ->select([
                        'inscricoes.id',
                        'inscricoes.unidade_id',
                        'inscricoes.curso_id',
                        'inscricoes.turno_id',
                        'inscricoes.posicao_ranking_geral',
                        'inscricoes.posicao_ranking',
                        'inscricoes.pontuacao_total',
                    ])
                    ->get()
                    ->groupBy(fn($item) => "{$item->unidade_id}-{$item->curso_id}-{$item->turno_id}");

                foreach ($agrupadas as $grupo) {
                    if ($this->selecaoBase === 'ranking_geral')     $grupo = $grupo->sortBy('posicao_ranking_geral');
                    elseif ($this->selecaoBase === 'ranking_turma') $grupo = $grupo->sortBy('posicao_ranking');
                    else                                            $grupo = $grupo->sortByDesc('pontuacao_total');

                    $ids             = $grupo->take($this->selecaoQtd)->pluck('id')->all();
                    $idsSelecionados = array_merge($idsSelecionados, $ids);
                }
            }
        }

        $this->selecionadas               = array_values(array_unique(array_map('strval', $idsSelecionados)));
        $this->modalSelecaoAvancadaAberto = false;
        $this->dispatch('sucesso', msg: count($this->selecionadas) . ' inscrições capturadas com as regras avançadas.');
    }

    public function updatedSelecionarTudo($value): void
    {
        if ($value && !$this->autorizarAcao('inscricao.inscritos.selecionar', 'selecionar página de inscrições')) {
            $this->selecionarTudo = false;
            return;
        }

        if ($value) {
            $page    = max(1, (int) $this->getPage());
            $perPage = max(1, (int) ($this->porPagina ?? 15));

            $query = $this->obterQueryFiltrada()
                ->apenasVinculosPermitidos()
                ->select('inscricoes.id');

            if ($this->ordenacaoCampo) {
                if (in_array($this->ordenacaoCampo, ['posicao_ranking_geral', 'posicao_ranking_unidade', 'posicao_ranking_curso', 'posicao_ranking'], true)) {
                    $query->orderByRaw("inscricoes.{$this->ordenacaoCampo} {$this->ordenacaoDirecao} NULLS LAST");
                } else {
                    $query->orderBy("inscricoes.{$this->ordenacaoCampo}", $this->ordenacaoDirecao);
                }
            } else {
                $query->orderBy('inscricoes.id', 'desc');
            }

            $idsPagina = $query->forPage($page, $perPage)
                ->pluck('inscricoes.id')
                ->map(fn($id) => (string) $id)
                ->all();

            $this->selecionadas = array_values(array_unique(array_merge($this->selecionadas, $idsPagina)));
        } else {
            $this->selecionadas = [];
        }
    }

    public function desmarcarTodas()
    {
        $this->selecionadas   = [];
        $this->selecionarTudo = false;
    }

    #[Renderless]
    public function solicitarExportacao($formato = 'csv')
    {
        if (!$this->autorizarAcao('inscricao.inscritos.exportar', 'exportar inscrições')) {
            return;
        }

        if (!is_string($formato)) {
            $formato = 'csv';
        }

        $query = $this->obterQueryFiltrada()->apenasVinculosPermitidos();

        if (!empty($this->selecionadas)) {
            $query->whereIn('inscricoes.id', $this->selecionadas);
        }

        $queryCount = $query->count();

        if ($queryCount === 0) {
            $this->dispatch('erro', msg: 'Não há inscrições para exportar com base nesta seleção ou filtro.');
            return;
        }

        $filtrosAtuais = [
            'nome'             => $this->filtroNome,
            'status'           => $this->filtroStatus,
            'ciclo'            => $this->filtroCiclo,
            'unidade'          => $this->filtroUnidade,
            'turno'            => $this->filtroTurno,
            'curso'            => $this->filtroCurso,
            'etapa'            => $this->filtroEtapa,
            'ids'              => $this->selecionadas,
            'filtrosAvancados' => $this->filtrosAvancados,
        ];

        $sufixoTipo = !empty($this->selecionadas) ? count($this->selecionadas) . ' Selecionadas' : 'Filtro';

        $tracking = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'exportacao',
            'formato'            => strtolower($formato),
            'arquivo_nome'       => "Exportação de Inscrições - {$sufixoTipo} (" . strtoupper($formato) . ')',
            'status'             => 'na_fila',
            'total_linhas'       => $queryCount,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\ExportarInscricoesFiltradasJob($tracking->id, $filtrosAtuais))->afterResponse();
        $this->dispatch('tarefa-iniciada');

        $this->dispatch('sucesso', msg: 'Exportação enviada para o plano de fundo! Acompanhe a geração do arquivo no Gerenciador (I/O).');
    }

    public function abrirModalLote()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status em lote')) {
            return;
        }

        if (count($this->selecionadas) === 0) return;
        $this->novoStatusId    = '';
        $this->modalLoteAberto = true;
    }

    public function getInscricoesModal()
    {
        if (!$this->modalLoteAberto || empty($this->selecionadas)) return collect();

        return Inscricao::select(['id', 'nome', 'cpf', 'curso_id', 'unidade_id', 'status_inscricao_id', 'pontuacao_total'])
            ->with(['curso:id,nome', 'unidade:id,nome', 'statusInscricao:id,nome,cor'])
            ->whereIn('id', $this->selecionadas)
            ->get();
    }

    public function desmarcarIndividual($id)
    {
        if (($key = array_search((string) $id, $this->selecionadas, true)) !== false || ($key = array_search((int) $id, $this->selecionadas, true)) !== false) {
            unset($this->selecionadas[$key]);
            $this->selecionadas = array_values($this->selecionadas);
        }
        if (count($this->selecionadas) === 0) $this->modalLoteAberto = false;
    }

    public function alterarStatusLoteRapido($statusId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status em lote')) {
            return;
        }

        $cicloRef = !empty($this->filtroCiclo) ? Ciclo::select(['id', 'bloqueado'])->find($this->filtroCiclo) : null;

        if ($cicloRef && $cicloRef->bloqueado) {
            $this->dispatch('erro', msg: 'Este ciclo está bloqueado. As alterações diretas estão suspensas; utilize a opção "Solicitar Alteração".');
            return;
        }

        if (count($this->selecionadas) === 0) return;

        $inscricoesValidas = Inscricao::with(['curso:id,nome', 'ciclo:id', 'ciclo.statusPipeline:id'])
            ->whereIn('id', $this->selecionadas)
            ->where('legado', false)
            ->where('status_inscricao_id', '!=', $statusId)
            ->get();

        if ($inscricoesValidas->isEmpty()) {
            $this->dispatch('erro', msg: 'Todas as inscrições selecionadas já estão neste status!');
            return;
        }

        foreach ($inscricoesValidas as $insc) {
            $statusPermitidos = $insc->ciclo ? $insc->ciclo->statusPipeline->pluck('id')->all() : [];
            if (!empty($statusPermitidos) && !in_array((int) $statusId, array_map('intval', $statusPermitidos), true)) {
                $this->dispatch('erro', msg: "Ação cancelada: O status escolhido não está no funil da inscrição #{$insc->id}.");
                return;
            }
        }

        $inscricoesValidas = $inscricoesValidas->sortBy(
            fn($model) => array_search((string) $model->id, $this->selecionadas, true)
        )->values();

        $inscricoesProcessar = $this->validarVagasDisponiveisParaAprovacao($inscricoesValidas, $statusId);
        if ($inscricoesProcessar->isEmpty()) return;

        $this->verificarAntiSpam($inscricoesProcessar, $statusId, true);
    }

    public function removerConflitoAntiSpam($idConflito)
    {
        $this->conflitosAntiSpam = array_values(array_filter($this->conflitosAntiSpam, fn($c) => $c['id'] != $idConflito));
        $this->acaoPendenteIds   = array_values(array_diff($this->acaoPendenteIds, [$idConflito]));

        if (empty($this->conflitosAntiSpam)) {
            if (empty($this->acaoPendenteIds)) {
                $this->cancelarAntiSpam();
                $this->dispatch('erro', msg: 'Nenhuma inscrição restou para ser processada.');
                return;
            }
            $this->prosseguirComReenvioAntiSpam();
        }
    }

    public function cancelarAntiSpam()
    {
        $this->modalAntiSpamAberto    = false;
        $this->conflitosAntiSpam      = [];
        $this->acaoPendenteStatusId   = null;
        $this->acaoPendenteIds        = [];
        $this->acaoPendenteNomeStatus = '';
    }

    public function salvarStatusEmLote()
    {
        $this->validate(['novoStatusId' => 'required', 'selecionadas' => 'required|array|min:1']);
        $this->alterarStatusLoteRapido($this->novoStatusId);
    }

    #[Renderless]
    public function recalcularScoresGlobais()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'recalcular pontuação do ciclo')) {
            return;
        }

        $cicloIdReferencia = $this->filtroCiclo ?: $this->obterCicloPadrao()?->id;

        if (empty($cicloIdReferencia)) {
            $this->dispatch('erro', msg: 'Por favor, selecione um Ciclo específico no filtro superior para recalcular a pontuação.');
            return;
        }

        $nomeCiclo = Ciclo::where('id', $cicloIdReferencia)->value('nome') ?: 'Ciclo Filtrado';

        $trackingScore = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'recalculo',
            'formato'            => 'system',
            'arquivo_nome'       => '1/2: Recálculo de Pontuação (' . $nomeCiclo . ')',
            'status'             => 'na_fila',
            'total_linhas'       => 0,
            'linhas_processadas' => 0,
        ]);

        $trackingRank = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'ranking',
            'formato'            => 'system',
            'arquivo_nome'       => '2/2: Geração de Ranking (' . $nomeCiclo . ')',
            'status'             => 'na_fila',
            'total_linhas'       => 0,
            'linhas_processadas' => 0,
        ]);

        Bus::chain([
            new \App\Jobs\RecalcularPontuacoesGlobaisJob($trackingScore->id, $cicloIdReferencia),
            new \App\Jobs\GerarRankingGlobalJob($trackingRank->id, $cicloIdReferencia),
        ])->dispatch();

        $this->dispatch('tarefa-iniciada');
        $this->dispatch('sucesso', msg: 'Processamento iniciado para o ciclo selecionado! Acompanhe no Gerenciador de Integrações.');
    }

    #[Renderless]
    public function gerarRankingGlobal()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'gerar ranking do ciclo')) {
            return;
        }

        $cicloIdReferencia = $this->filtroCiclo ?: $this->obterCicloPadrao()?->id;

        if (empty($cicloIdReferencia)) {
            $this->dispatch('erro', msg: 'Por favor, selecione um Ciclo específico no filtro superior para gerar o ranking.');
            return;
        }

        $nomeCiclo = Ciclo::where('id', $cicloIdReferencia)->value('nome') ?: 'Ciclo Filtrado';

        $tracking = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'ranking',
            'formato'            => 'system',
            'arquivo_nome'       => 'Geração de Ranking: ' . $nomeCiclo,
            'status'             => 'na_fila',
            'total_linhas'       => 0,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\GerarRankingGlobalJob($tracking->id, $cicloIdReferencia))->afterResponse();
        $this->dispatch('tarefa-iniciada');

        $this->dispatch('sucesso', msg: 'O motor de Ranking foi iniciado para o ciclo selecionado. Acompanhe no Gerenciador de Integrações.');
    }

    public function excluirSelecionadasDev(): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasRole('dev')) {
            $this->dispatch('erro', msg: 'Ação restrita exclusivamente a usuários do grupo dev.');
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selecionadas))));
        if (empty($ids)) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição para excluir.');
            return;
        }

        $qtd = DB::transaction(fn() => Inscricao::whereIn('id', $ids)->delete());

        $this->invalidarCacheListagem();
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: "{$qtd} inscrição(ões) excluída(s) permanentemente!");
    }

    public function abrirModalDisparoAutomacao(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.comunicar', 'disparar comunicação de automação')) {
            return;
        }

        if (empty($this->selecionadas)) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição na tabela antes de disparar uma automação.');
            return;
        }

        $this->resetErrorBag('automacaoLoteId');
        $this->automacaoLoteId             = '';
        $this->automacaoLoteForcarReenvio  = true;
        $this->modalDisparoAutomacaoAberto = true;
    }

    public function fecharModalDisparoAutomacao(): void
    {
        $this->modalDisparoAutomacaoAberto = false;
        $this->automacaoLoteId             = '';
        $this->resetErrorBag('automacaoLoteId');
    }

    #[Computed]
    public function automacoesDisponiveisLote()
    {
        if (!$this->modalDisparoAutomacaoAberto) {
            return collect();
        }

        return \App\Modules\Comunicacao\Domain\Models\Automacao::with('template:id,nome,assunto,canal,suri_template_id')
            ->orderByDesc('status')
            ->orderBy('evento_gatilho')
            ->get();
    }

    #[Computed]
    public function automacaoLoteSelecionada()
    {
        if (!$this->modalDisparoAutomacaoAberto || empty($this->automacaoLoteId)) {
            return null;
        }

        return \App\Modules\Comunicacao\Domain\Models\Automacao::with('template')->find((int) $this->automacaoLoteId);
    }

    public function dispararAutomacaoEmLote(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.comunicar', 'disparar automação em lote')) {
            return;
        }

        $this->validate([
            'automacaoLoteId' => 'required|integer',
            'selecionadas'    => 'required|array|min:1',
        ], [
            'automacaoLoteId.required' => 'Selecione qual automação deseja disparar.',
            'selecionadas.min'         => 'Selecione pelo menos uma inscrição.',
        ]);

        $automacao = \App\Modules\Comunicacao\Domain\Models\Automacao::with('template')->find((int) $this->automacaoLoteId);
        if (!$automacao || !$automacao->template) {
            $this->addError('automacaoLoteId', 'A automação selecionada não foi encontrada ou não possui template vinculado.');
            return;
        }

        $template = $automacao->template;
        $canal    = $automacao->canal_disparo ?: ($template->canal ?: 'email');

        if (in_array($canal, ['whatsapp', 'ambos'], true) && empty($template->suri_template_id)) {
            $this->addError('automacaoLoteId', 'O template vinculado a esta automação não possui ID sincronizado na Suri.');
            return;
        }

        $ids        = array_values(array_unique(array_filter(array_map('intval', $this->selecionadas))));
        $inscricoes = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo'])
            ->whereIn('id', $ids)
            ->get();

        if ($inscricoes->isEmpty()) {
            $this->dispatch('erro', msg: 'Nenhuma inscrição selecionada foi localizada.');
            return;
        }

        $gatilho       = $automacao->evento_gatilho ?: 'manual.automacao_lote';
        $operadorNome  = auth()->user()->name ?? 'Equipe';
        $forcarReenvio = (bool) $this->automacaoLoteForcarReenvio;
        $enviados      = 0;

        foreach ($inscricoes as $inscricao) {
            $tokenRetomada = \Illuminate\Support\Facades\Crypt::encrypt($inscricao->id);
            $dadosExtras   = [
                'disparado_por_nome' => $operadorNome,
                'link_retomada_url'  => route('inscricao.retomar', ['token' => $tokenRetomada]),
            ];

            \App\Modules\Comunicacao\Jobs\DispararAutomacaoJob::dispatch(
                $template,
                (string) ($inscricao->email ?? ''),
                $inscricao,
                $dadosExtras,
                $gatilho,
                $canal,
                $forcarReenvio
            );
            $enviados++;
        }

        $this->fecharModalDisparoAutomacao();
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: "Automação enviada para a fila de disparo ({$enviados} inscrição(ões) via " . strtoupper($canal) . ')!');
    }

    public function getFabActionsProperty()
    {
        $u     = auth()->user();
        $isDev = $u?->hasRole('dev') ?? false;
        $acoes = [];

        if (feature('inscricao.inscritos.comunicar') && ($isDev || ($u && $u->can('inscricao.inscritos.comunicar')))) {
            $acoes[] = [
                'label'             => 'Disparar Automação',
                'icon'              => 'ph ph-paper-plane-tilt',
                'wire_click'        => 'abrirModalDisparoAutomacao',
                'always_show_label' => true,
                'bg_color'          => 'bg-emerald-600 hover:bg-emerald-700',
                'icon_color'        => 'text-white',
            ];
        }

        if (feature('inscricao.ciclo.regras') && ($isDev || ($u && $u->can('inscricao.ciclo.regras')))) {
            $acoes[] = [
                'label'             => 'Gerar Rankings',
                'icon'              => 'ph ph-medal',
                'wire_click'        => 'gerarRankingGlobal',
                'always_show_label' => true,
                'bg_color'          => 'bg-indigo-500 hover:bg-indigo-600',
                'icon_color'        => 'text-white',
                'confirm'           => 'Gerar a posição de ranking cruzado para as inscrições do Ciclo selecionado no filtro? O motor processará em segundo plano.',
            ];
            $acoes[] = [
                'label'             => 'Recalcular Pontuação',
                'icon'              => 'ph ph-calculator',
                'wire_click'        => 'recalcularScoresGlobais',
                'always_show_label' => true,
                'bg_color'          => 'bg-orange-500 hover:bg-orange-600',
                'icon_color'        => 'text-white',
                'confirm'           => 'Processar as pontuações e regras Multiplicadoras das inscrições do Ciclo selecionado? Essa ação rodará na nuvem.',
            ];
        }

        return $acoes;
    }

    public function limparFiltros()
    {
        $this->reset(['filtroNome', 'filtroStatus', 'filtroUnidade', 'filtroTurno', 'filtroCurso', 'filtroEtapa', 'filtrosAvancados']);

        $cicloPadrao       = $this->obterCicloPadrao();
        $this->filtroCiclo = $cicloPadrao ? $cicloPadrao->id : '';

        $this->resetPage();
    }

    private function verificarAntiSpam($inscricoesValidas, $statusId, $isLote)
    {
        $statusNovo = StatusInscricao::find($statusId);
        if (!$statusNovo) {
            return;
        }

        $eventoGatilho = 'inscricao.status.' . Str::slug($statusNovo->nome, '_');

        $conflitos = \App\Modules\Comunicacao\Services\AntiSpamComunicacaoService::verificarConflitosPorGatilho(
            $inscricoesValidas,
            $eventoGatilho
        );

        $idsValidos = $inscricoesValidas->pluck('id')->all();

        if (count($conflitos) > 0) {
            $this->conflitosAntiSpam      = $conflitos;
            $this->acaoPendenteStatusId   = $statusId;
            $this->acaoPendenteIds        = $idsValidos;
            $this->acaoPendenteNomeStatus = $statusNovo->nome;

            $this->modalAntiSpamAberto = true;
            $this->modalLoteAberto     = false;
            return;
        }

        $this->executarMudancaStatusFinal($idsValidos, (int) $statusId, false);
    }

    public function prosseguirComReenvioAntiSpam()
    {
        $this->executarMudancaStatusFinal($this->acaoPendenteIds, (int) $this->acaoPendenteStatusId, true);
        $this->cancelarAntiSpam();
    }

    private function executarMudancaStatusFinal(array $ids, int $statusId, bool $forcarReenvio = false): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status em lote')) {
            return;
        }

        $statusNovo = StatusInscricao::find($statusId);
        if (!$statusNovo) {
            $this->dispatch('erro', msg: 'Status de destino não encontrado.');
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $qtd = count($ids);

        if ($qtd === 0) {
            return;
        }

        if ($qtd <= 10) {
            $eventoGatilho = 'inscricao.status.' . Str::slug($statusNovo->nome, '_');

            $inscricoes = Inscricao::whereIn('id', $ids)
                ->where('legado', false)
                ->get();

            DB::transaction(function () use ($inscricoes, $statusId) {
                foreach ($inscricoes as $insc) {
                    $insc->status_inscricao_id = $statusId;
                    $insc->save();
                }
            });

            foreach ($inscricoes as $insc) {
                AutomacaoService::disparar($eventoGatilho, $insc, [], $forcarReenvio);
            }

            $this->invalidarCacheListagem();
            $this->modalLoteAberto = false;
            $this->novoStatusId    = '';
            $this->desmarcarTodas();
            $this->dispatch('sucesso', msg: 'Status atualizado com sucesso!');
            return;
        }

        $tracking = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'atualizacao_lote',
            'formato'            => 'system',
            'arquivo_nome'       => "Alteração de Status em Lote: {$qtd} registros para '{$statusNovo->nome}'",
            'status'             => 'na_fila',
            'total_linhas'       => $qtd,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\ProcessarStatusEmLoteJob($tracking->id, $ids, $statusId))->afterResponse();
        $this->invalidarCacheListagem();
        $this->dispatch('tarefa-iniciada');

        $this->modalLoteAberto = false;
        $this->novoStatusId    = '';
        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: "Ação autorizada! {$qtd} registros enviados para processamento.");
    }

    public function getHeadersProperty()
    {
        return [
            ['key' => 'checkbox', 'label' => '', 'sortable' => false, 'class' => 'w-10 text-center'],
            ['key' => 'nome', 'label' => 'Candidato', 'sortable' => true],
            ['key' => 'legado', 'label' => 'Legado', 'sortable' => true, 'class' => 'text-center w-24'],
            ['key' => 'possui_deficiencia', 'label' => 'PcD', 'sortable' => true, 'class' => 'text-center w-20'],
            ['key' => 'contatos', 'label' => 'Contatos', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'disparo_finalizada', 'label' => 'Aviso Finalização', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'origem', 'label' => 'Origem', 'sortable' => true],
            ['key' => 'curso_id', 'label' => 'Curso', 'sortable' => false],
            ['key' => 'etapa_atual', 'label' => 'Etapa', 'sortable' => true],
            ['key' => 'pontuacao_total', 'label' => 'Pontuação', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'posicao_ranking_geral', 'label' => 'R. Geral', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => false],
            ['key' => 'matriculado', 'label' => 'Matrícula', 'sortable' => false, 'class' => 'text-center w-28'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right'],
        ];
    }

    public function abrirModalContato(int $inscricaoId, string $canal)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.registrar_contato', 'registrar contato com candidato')) {
            return;
        }

        $inscricao                  = Inscricao::select(['id', 'nome'])->with('contatos')->findOrFail($inscricaoId);
        $this->contatoInscricaoId   = $inscricao->id;
        $this->contatoInscricaoNome = $inscricao->nome;
        $this->contatoCanal         = $canal;

        $ultimo = $inscricao->contatos->where('canal', $canal)->first();

        if ($ultimo) {
            $this->contatoRegistroId    = $ultimo->id;
            $this->contatoData          = $ultimo->data_contato ? $ultimo->data_contato->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i');
            $this->contatoConteudo      = $ultimo->conteudo ?? '';
            $this->contatoHouveResposta = (bool) $ultimo->houve_resposta;
        } else {
            $this->novoRegistroContatoNoModal();
        }

        $this->carregarHistoricoContatosCanal();
        $this->modalContatoAberto = true;
    }

    public function novoRegistroContatoNoModal()
    {
        $this->contatoRegistroId    = null;
        $this->contatoData          = now()->format('Y-m-d\TH:i');
        $this->contatoConteudo      = '';
        $this->contatoHouveResposta = false;
    }

    public function editarRegistroContato(int $registroId)
    {
        $reg                        = \App\Models\InscricaoContato::where('inscricao_id', $this->contatoInscricaoId)->findOrFail($registroId);
        $this->contatoRegistroId    = $reg->id;
        $this->contatoCanal         = $reg->canal;
        $this->contatoData          = $reg->data_contato ? $reg->data_contato->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i');
        $this->contatoConteudo      = $reg->conteudo ?? '';
        $this->contatoHouveResposta = (bool) $reg->houve_resposta;
    }

    public function salvarContato()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.registrar_contato', 'salvar registro de contato')) {
            return;
        }

        if (!$this->contatoInscricaoId) return;

        $dados = [
            'inscricao_id'   => $this->contatoInscricaoId,
            'canal'          => $this->contatoCanal,
            'data_contato'   => !empty($this->contatoData) ? $this->contatoData : now(),
            'conteudo'       => trim($this->contatoConteudo) ?: null,
            'houve_resposta' => (bool) $this->contatoHouveResposta,
            'user_id'        => auth()->id(),
            'user_nome'      => auth()->user()->name ?? 'Sistema',
        ];

        if (!empty($this->contatoRegistroId)) {
            $registro = \App\Models\InscricaoContato::where('inscricao_id', $this->contatoInscricaoId)
                ->find($this->contatoRegistroId);

            if ($registro) {
                $registro->update($dados);
            } else {
                $novo                    = \App\Models\InscricaoContato::create($dados);
                $this->contatoRegistroId = $novo->id;
            }
        } else {
            $novo                    = \App\Models\InscricaoContato::create($dados);
            $this->contatoRegistroId = $novo->id;
        }

        $this->carregarHistoricoContatosCanal();
        $this->dispatch('sucesso', msg: 'Tentativa de contato via ' . strtoupper($this->contatoCanal) . ' registrada!');
        $this->modalContatoAberto = false;
    }

    public function excluirRegistroContato(int $registroId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.registrar_contato', 'excluir registro de contato')) {
            return;
        }

        \App\Models\InscricaoContato::where('inscricao_id', $this->contatoInscricaoId)->where('id', $registroId)->delete();
        $this->novoRegistroContatoNoModal();
        $this->carregarHistoricoContatosCanal();
        $this->dispatch('sucesso', msg: 'Registro de contato removido.');
    }

    private function carregarHistoricoContatosCanal()
    {
        $this->historicoContatosCanal = \App\Models\InscricaoContato::where('inscricao_id', $this->contatoInscricaoId)
            ->where('canal', $this->contatoCanal)
            ->orderBy('data_contato', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->toArray();
    }

    public function selecionarTop($quantidade)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.selecionar', 'selecionar top inscrições')) {
            return;
        }

        $ids = $this->obterQueryFiltrada()
            ->apenasVinculosPermitidos()
            ->where('inscricoes.legado', false)
            ->orderByRaw('posicao_ranking_geral ASC NULLS LAST')
            ->orderBy('pontuacao_total', 'desc')
            ->limit((int) $quantidade)
            ->pluck('inscricoes.id')
            ->all();

        $this->selecionadas = array_map('strval', $ids);
    }

    public function avancarEtapaIndividual(int $id): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.avancar', 'avançar etapa da inscrição')) {
            return;
        }

        $inscricao = Inscricao::with(['curso:id,nome', 'statusInscricao:id,nome', 'ciclo:id,bloqueado', 'ciclo.statusPipeline:id'])
            ->findOrFail($id);

        if ($inscricao->legado) {
            $this->dispatch('erro', msg: 'Inscrições marcadas como Legado são somente leitura e não podem avançar.');
            return;
        }

        if ($inscricao->ciclo && $inscricao->ciclo->bloqueado) {
            $this->dispatch('erro', msg: 'O ciclo desta inscrição está bloqueado. Utilize a opção de Solicitar Alteração.');
            return;
        }

        $pipeline = ($inscricao->ciclo && $inscricao->ciclo->statusPipeline->isNotEmpty())
            ? $inscricao->ciclo->statusPipeline->values()
            : StatusInscricao::orderBy('id')->get(['id'])->values();

        if ($pipeline->isEmpty()) {
            $this->dispatch('erro', msg: 'Nenhuma etapa configurada no funil deste ciclo.');
            return;
        }

        $indiceAtual = $pipeline->search(fn($st) => (int) $st->id === (int) $inscricao->status_inscricao_id);

        if ($indiceAtual === false) {
            $proximoStatus = $pipeline->first();
        } elseif (isset($pipeline[$indiceAtual + 1])) {
            $proximoStatus = $pipeline[$indiceAtual + 1];
        } else {
            $this->dispatch('erro', msg: 'O candidato já se encontra na última etapa do funil (' . ($inscricao->statusInscricao->nome ?? 'Final') . ').');
            return;
        }

        $this->alterarStatusQuickView($inscricao->id, $proximoStatus->id);
    }

    public function avancarSelecionadas()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.avancar', 'avançar inscrições selecionadas')) {
            return;
        }

        $idsNaoLegados = Inscricao::whereIn('id', $this->selecionadas)
            ->where('legado', false)
            ->pluck('id')
            ->map(fn($i) => (string) $i)
            ->all();

        if (empty($idsNaoLegados)) {
            $this->dispatch('erro', msg: 'As inscrições selecionadas são registros Legados e não podem ser avançadas.');
            return;
        }

        $this->selecionadas = $idsNaoLegados;

        $cicloRef = !empty($this->filtroCiclo) ? Ciclo::select(['id', 'bloqueado'])->find($this->filtroCiclo) : null;
        if ($cicloRef && $cicloRef->bloqueado) {
            $this->dispatch('erro', msg: 'Este ciclo está bloqueado. Solicite a alteração com justificativa.');
            return;
        }

        $qtd = count($this->selecionadas);
        if ($qtd === 0) {
            $this->dispatch('erro', msg: 'Selecione pelo menos uma inscrição para avançar.');
            return;
        }

        $tracking = SystemTask::create([
            'user_id'            => auth()->id(),
            'tipo'               => 'inscricoes',
            'operacao'           => 'atualizacao_lote',
            'formato'            => 'system',
            'arquivo_nome'       => "Avanço de Funil em Lote: {$qtd} registros",
            'status'             => 'na_fila',
            'total_linhas'       => $qtd,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\AvancarStatusNoFunilJob($tracking->id, $this->selecionadas))->afterResponse();
        $this->invalidarCacheListagem();
        $this->dispatch('tarefa-iniciada');

        $this->desmarcarTodas();
        $this->dispatch('sucesso', msg: 'Avanço iniciado em background!');
    }

    public function render()
    {
        $catalogos         = $this->obterCatalogosListagem();
        $cicloPadrao       = $this->filtroCiclo ? null : $this->obterCicloPadrao();
        $cicloIdReferencia = $this->filtroCiclo ? (int) $this->filtroCiclo : ($cicloPadrao ? (int) $cicloPadrao->id : null);
        $cicloAtualModel   = $this->obterCicloComPipeline($cicloIdReferencia);
        $cicloBloqueado    = $cicloAtualModel ? (bool) $cicloAtualModel->bloqueado : false;

        $queryBase = $this->obterQueryFiltrada()->apenasVinculosPermitidos();

        // 1. Contagem por status + Total Geral + Total de Vagas em cache (elimina o COUNT(*) duplicado do paginate)
        $resumoCache = Cache::flexible($this->obterChaveCacheResumo($cicloIdReferencia), [60, 300], function () use ($queryBase, $cicloIdReferencia) {
            $statusRows = (clone $queryBase)
                ->toBase()
                ->selectRaw('inscricoes.status_inscricao_id, COUNT(*) AS total')
                ->groupBy('inscricoes.status_inscricao_id')
                ->get();

            $countsById = [];
            $totalGeral = 0;

            foreach ($statusRows as $row) {
                $qtd = (int) $row->total;
                $totalGeral += $qtd;
                if ($row->status_inscricao_id !== null) {
                    $countsById[(int) $row->status_inscricao_id] = $qtd;
                }
            }

            $totalVagasQuery = OfertaVaga::query();
            if (!empty($cicloIdReferencia)) {
                $totalVagasQuery->where('ciclo_id', $cicloIdReferencia);
            }

            $unidadesFiltro = !empty($this->filtroUnidade)
                ? [(int) $this->filtroUnidade]
                : array_values(array_filter((array) ($this->filtrosAvancados['unidade_id'] ?? [])));
            if (!empty($unidadesFiltro)) {
                $totalVagasQuery->whereIn('unidade_id', $unidadesFiltro);
            }

            $cursosFiltro = !empty($this->filtroCurso)
                ? [(int) $this->filtroCurso]
                : array_values(array_filter((array) ($this->filtrosAvancados['curso_id'] ?? [])));
            if (!empty($cursosFiltro)) {
                $totalVagasQuery->whereIn('curso_id', $cursosFiltro);
            }

            $turnosFiltro = !empty($this->filtroTurno)
                ? [(int) $this->filtroTurno]
                : array_values(array_filter((array) ($this->filtrosAvancados['turno_id'] ?? [])));
            if (!empty($turnosFiltro)) {
                $totalVagasQuery->whereIn('turno_id', $turnosFiltro);
            }

            return [
                'status_counts' => $countsById,
                'total_geral'   => $totalGeral,
                'total_vagas'   => (int) ($totalVagasQuery->sum('vagas') ?? 0),
            ];
        });

        $statusCountsById = $resumoCache['status_counts'];
        $totalGeral       = (int) $resumoCache['total_geral'];
        $totalVagas       = (int) $resumoCache['total_vagas'];

        // 2. Paginação manual leve (sem COUNT(*) extra, sem eager loads redundantes e sem de-TOAST de dados_dinamicos para não-PcD)
        $page    = max(1, (int) $this->getPage());
        $perPage = max(1, (int) ($this->porPagina ?? 15));

        $queryPagina = (clone $queryBase)
            ->select([
                'inscricoes.id',
                'inscricoes.ciclo_id',
                'inscricoes.student_id',
                'inscricoes.curso_id',
                'inscricoes.unidade_id',
                'inscricoes.status_inscricao_id',
                'inscricoes.nome',
                'inscricoes.email',
                'inscricoes.cpf',
                'inscricoes.legado',
                'inscricoes.possui_deficiencia',
                'inscricoes.natureza_deficiencia',
                'inscricoes.origem',
                'inscricoes.etapa_atual',
                'inscricoes.pontuacao_total',
                'inscricoes.posicao_ranking_geral',
            ])
            ->selectRaw("
                CASE
                    WHEN LOWER(TRIM(COALESCE(inscricoes.possui_deficiencia::text, ''))) IN ('sim', 's', '1', 'true')
                    THEN (COALESCE(NULLIF(inscricoes.dados_dinamicos->>'laudo_pcd', ''), '') <> '')
                    ELSE false
                END AS tem_laudo_pcd
            ");

        if ($this->ordenacaoCampo) {
            if (in_array($this->ordenacaoCampo, ['posicao_ranking_geral', 'posicao_ranking_unidade', 'posicao_ranking_curso', 'posicao_ranking'], true)) {
                $queryPagina->orderByRaw("inscricoes.{$this->ordenacaoCampo} {$this->ordenacaoDirecao} NULLS LAST");
            } else {
                $queryPagina->orderBy("inscricoes.{$this->ordenacaoCampo}", $this->ordenacaoDirecao);
            }
        } else {
            $queryPagina->orderBy('inscricoes.id', 'desc');
        }

        $itensPagina = $queryPagina->forPage($page, $perPage)->get();

        // Garante consistência caso entrem inscrições públicas entre o cache do total e a leitura da página
        $minimoReal = (($page - 1) * $perPage) + $itensPagina->count();
        if ($itensPagina->isNotEmpty() && $totalGeral < $minimoReal) {
            $totalGeral = $minimoReal;
        }

        $inscricoes = new LengthAwarePaginator(
            $itensPagina,
            $totalGeral,
            $perPage,
            $page,
            [
                'path'     => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        // 3. Montagem das métricas do cabeçalho usando pipeline em cache
        $statusesLista = ($cicloAtualModel && $cicloAtualModel->statusPipeline->isNotEmpty())
            ? $cicloAtualModel->statusPipeline->map(fn($st) => [
                'id'   => $st->id,
                'nome' => $st->nome,
                'cor'  => $st->cor ?? '#9CA3AF',
            ])->all()
            : array_values($catalogos['status_map']);

        $statusesArray = [];
        foreach ($statusesLista as $st) {
            $total   = (int) ($statusCountsById[$st['id']] ?? 0);
            $percent = $totalVagas > 0 ? round(($total / $totalVagas) * 100, 1) : 0;
            $statusesArray[] = [
                'id'      => $st['id'],
                'nome'    => $st['nome'],
                'cor'     => $st['cor'],
                'total'   => $total,
                'percent' => $percent,
            ];
        }

        $metricas = [
            'is_progress_view'    => true,
            'total_inscritos'     => $totalGeral,
            'total_vagas'         => $totalVagas,
            'candidatos_por_vaga' => $totalVagas > 0 ? round($totalGeral / $totalVagas, 1) : 0,
            'statuses'            => $statusesArray,
        ];

        $statusDbView = ($cicloAtualModel && $cicloAtualModel->statusPipeline->isNotEmpty())
            ? $cicloAtualModel->statusPipeline->pluck('nome', 'id')->toArray()
            : $catalogos['status'];

        // 4. Carregamento em lote e agregado no PostgreSQL apenas para os IDs da página atual
        $idsPagina        = $itensPagina->pluck('id')->all();
        $idsPaginaStrings = array_map('strval', $idsPagina);

        $studentIdsPagina = $itensPagina->pluck('student_id')->filter()->unique()->values()->all();
        $matriculadosMap  = !empty($studentIdsPagina)
            ? DB::table((new \App\Modules\Student\Domain\Models\Student())->getTable())
                ->whereIn('id', $studentIdsPagina)
                ->pluck('matriculado', 'id')
                ->map(fn($v) => (bool) $v)
                ->toArray()
            : [];

        $contatosResumoMap = [];
        if (!empty($idsPagina)) {
            $contatosRows = DB::table('inscricao_contatos')
                ->whereIn('inscricao_id', $idsPagina)
                ->selectRaw('inscricao_id, canal, COUNT(*) AS total, BOOL_OR(COALESCE(houve_resposta, false)) AS teve_resposta')
                ->groupBy('inscricao_id', 'canal')
                ->get();

            foreach ($contatosRows as $cRow) {
                $contatosResumoMap[$cRow->inscricao_id][$cRow->canal] = [
                    'total'         => (int) $cRow->total,
                    'teve_resposta' => (bool) $cRow->teve_resposta,
                ];
            }
        }

        $statusFinalizacaoMap = [];
        if (!empty($idsPagina)) {
            $temColunaCanal = Cache::remember('schema_com_logs_has_canal', 3600, fn() => Schema::hasColumn('comunicacao_logs', 'canal'));
            $exprIsWpp      = $temColunaCanal
                ? "(LOWER(COALESCE(canal, '')) = 'whatsapp' OR LOWER(COALESCE(template_nome, '')) LIKE '%whatsapp%' OR LOWER(COALESCE(assunto, '')) LIKE 'whatsapp:%')"
                : "(LOWER(COALESCE(template_nome, '')) LIKE '%whatsapp%' OR LOWER(COALESCE(assunto, '')) LIKE 'whatsapp:%')";

            $logsFin = DB::table('comunicacao_logs')
                ->whereIn('inscricao_id', $idsPagina)
                ->where('gatilho', 'inscricao.finalizada')
                ->where('status', '!=', 'erro')
                ->selectRaw("
                    inscricao_id,
                    BOOL_OR({$exprIsWpp}) AS tem_wpp,
                    BOOL_OR(NOT {$exprIsWpp}) AS tem_email,
                    MAX(COALESCE(data_envio, created_at)) AS ultima_data
                ")
                ->groupBy('inscricao_id')
                ->get();

            foreach ($logsFin as $lf) {
                $temE = (bool) $lf->tem_email;
                $temW = (bool) $lf->tem_wpp;
                $statusFinalizacaoMap[$lf->inscricao_id] = [
                    'tipo' => ($temE && $temW) ? 'ambos' : ($temW ? 'whatsapp' : ($temE ? 'email' : null)),
                    'data' => $lf->ultima_data
                        ? \Carbon\Carbon::parse($lf->ultima_data)->format('d/m/Y H:i')
                        : '-',
                ];
            }
        }

        return view('livewire.registration.registration-manager', [
            'registros'            => $inscricoes,
            'idsPaginaStrings'     => $idsPaginaStrings,
            'cicloAtualModel'      => $cicloAtualModel,
            'matriculadosMap'      => $matriculadosMap,
            'contatosResumoMap'    => $contatosResumoMap,
            'statusFinalizacaoMap' => $statusFinalizacaoMap,
            'statusMap'            => $catalogos['status_map'],
            'cursosTodosMap'       => $catalogos['cursos_todos'],
            'unidadesTodasMap'     => $catalogos['unidades_todas'],
            'ciclosDocMap'         => $catalogos['ciclos_doc_map'],
            'metricas'             => $metricas,
            'cicloBloqueado'       => $cicloBloqueado,
            'statusInscricoesDb'   => $statusDbView,
            'ciclosDb'             => $catalogos['ciclos'],
            'unidadesDb'           => $catalogos['unidades'],
            'turnosDb'             => $catalogos['turnos'],
            'cursosDb'             => $catalogos['cursos'],
        ]);
    }
}