<?php

namespace App\Modules\Website\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\WithFileUploads;
use Illuminate\Validation\Rule;
use App\Models\Formulario;
use App\Models\FormularioFase;
use App\Models\RespostaFormulario;
use App\Models\Curso;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use Carbon\Carbon;

#[Layout('components.layouts.public')]
class FormularioPublico extends Component
{
    use WithFileUploads;
    use \App\Traits\WithFichaPdfDownload;
    use \App\Traits\AvaliaCondicoesVisibilidade;

    public Formulario $formulario;
    public $respostaId = null;
    public $camposDinamicos = [];
    public $respostas = [];
    public array $uploads = [];

    public array $unidadesDisponiveis = [];
    public array $cursosDisponiveis = [];
    public array $turnosDisponiveis = [];

    public int $etapaAtual = 1;
    public int $totalEtapas = 1;
    public bool $finalizado = false;

    public bool $bloqueado = false;
    public string $mensagemBloqueio = '';
    public string $iconeBloqueio = 'ph-lock-key';
    public bool $exibirBotaoLogin = false;

    // Controle de Fases Temporais (formulario_fases)
    public bool $possuiFasesConfiguradas = false;
    public array $paginasLiberadas = [];
    public bool $aguardandoProximaFase = false;
    public string $mensagemEsperaFase = '';
    public ?string $proximaFaseNome = null;
    public ?string $proximaFaseData = null;

    public bool $isPreview = false;
    public bool $isTeste = false;
    public bool $isEmbed = false;
    public bool $isAssistido = false;

    public array $formSettings = [];
    public string $resumeToken = '';
    public bool $veioPorLinkRetomada = false;

    protected function gerarResumeTokenSeguro(?int $id = null): string
    {
        $alvoId = $id ?: $this->respostaId;
        if (!$alvoId || !isset($this->formulario->id)) {
            return '';
        }
        return \Illuminate\Support\Facades\Crypt::encryptString($alvoId . '|' . $this->formulario->id);
    }

    protected function extrairIdDeResumeToken(?string $token): ?int
    {
        if (empty($token)) return null;
        try {
            $decriptado = \Illuminate\Support\Facades\Crypt::decryptString($token);
            $partes = explode('|', $decriptado);
            if (count($partes) === 2 && (int) $partes[1] === (int) $this->formulario->id) {
                return (int) $partes[0];
            }
        } catch (\Throwable $e) {}
        return null;
    }

    protected function deveAplicarRestricaoFases(): bool
    {
        return $this->possuiFasesConfiguradas
            && !$this->isPreview
            && !$this->isTeste
            && !$this->isAssistido;
    }

    /**
     * Carrega as fases configuradas para este formulário e calcula exatamente
     * quais páginas estão liberadas no instante atual (whitelist).
     */
    protected function carregarEstadoFases(): array
    {
        $fases = FormularioFase::where('formulario_id', $this->formulario->id)
            ->orderBy('data_liberacao', 'asc')
            ->get();

        if ($fases->isEmpty()) {
            $this->possuiFasesConfiguradas = false;
            $this->paginasLiberadas        = [];
            $this->proximaFaseNome         = null;
            $this->proximaFaseData         = null;

            return [
                'fases'             => $fases,
                'fases_ativas'      => collect(),
                'fases_futuras'     => collect(),
                'paginas_liberadas' => [],
            ];
        }

        $agora = now();
        $this->possuiFasesConfiguradas = true;

        $fasesAtivas  = collect();
        $fasesFuturas = collect();
        $paginas      = [];

        foreach ($fases as $fase) {
            $inicio = $fase->data_liberacao ? Carbon::parse($fase->data_liberacao) : null;
            $fim    = $fase->data_encerramento ? Carbon::parse($fase->data_encerramento) : null;

            if ($inicio && $agora->lt($inicio)) {
                $fasesFuturas->push($fase);
                continue;
            }

            if ($fim && $agora->gt($fim)) {
                continue;
            }

            $fasesAtivas->push($fase);

            $pagsFase = is_string($fase->paginas) ? json_decode($fase->paginas, true) : ($fase->paginas ?? []);
            if (is_array($pagsFase)) {
                foreach ($pagsFase as $p) {
                    $pInt = (int) $p;
                    if ($pInt >= 1 && $pInt <= $this->totalEtapas) {
                        $paginas[] = $pInt;
                    }
                }
            }
        }

        $paginas = array_values(array_unique($paginas));
        sort($paginas);

        $this->paginasLiberadas = $paginas;

        $proximaFutura = $fasesFuturas->first();
        $this->proximaFaseNome = $proximaFutura?->nome;
        $this->proximaFaseData = $proximaFutura && $proximaFutura->data_liberacao
            ? Carbon::parse($proximaFutura->data_liberacao)->format('d/m/Y \à\s H:i')
            : null;

        return [
            'fases'             => $fases,
            'fases_ativas'      => $fasesAtivas,
            'fases_futuras'     => $fasesFuturas,
            'paginas_liberadas' => $paginas,
        ];
    }

    /**
     * Retorna o número da próxima página liberada após $etapaReferencia (ou null se bloqueada/inexistente).
     */
    public function obterProximaPaginaLiberada(?int $etapaReferencia = null): ?int
    {
        $ref = $etapaReferencia ?? $this->etapaAtual;

        if ($ref >= $this->totalEtapas) {
            return null;
        }

        if (!$this->deveAplicarRestricaoFases()) {
            return $ref + 1;
        }

        foreach ($this->paginasLiberadas as $p) {
            if ($p > $ref) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Retorna o número da página anterior liberada antes de $etapaReferencia (ou null se não puder voltar).
     */
    public function obterPaginaAnteriorLiberada(?int $etapaReferencia = null): ?int
    {
        $ref = $etapaReferencia ?? $this->etapaAtual;

        if ($ref <= 1) {
            return null;
        }

        if (!$this->deveAplicarRestricaoFases()) {
            return $ref - 1;
        }

        $anteriores = array_values(array_filter($this->paginasLiberadas, fn($p) => $p < $ref));
        return !empty($anteriores) ? end($anteriores) : null;
    }

    /**
     * Monta a mensagem amigável de retenção quando a página seguinte ainda não está liberada.
     */
    protected function montarMensagemEsperaProximaFase(int $etapaConcluida, array $estadoFases): string
    {
        $fasesFuturas = $estadoFases['fases_futuras'] ?? collect();
        $proximaFaseAlvo = null;

        foreach ($fasesFuturas as $ff) {
            $pags = is_string($ff->paginas) ? json_decode($ff->paginas, true) : ($ff->paginas ?? []);
            $pagsInt = is_array($pags) ? array_map('intval', $pags) : [];
            if (!empty(array_filter($pagsInt, fn($p) => $p > $etapaConcluida))) {
                $proximaFaseAlvo = $ff;
                break;
            }
        }

        if (!$proximaFaseAlvo) {
            $proximaFaseAlvo = $fasesFuturas->first();
        }

        if ($proximaFaseAlvo && $proximaFaseAlvo->data_liberacao) {
            $dataFmt = Carbon::parse($proximaFaseAlvo->data_liberacao)->format('d/m/Y \à\s H:i');
            return "As suas respostas desta fase foram salvas com sucesso! A próxima fase (\"{$proximaFaseAlvo->nome}\") será liberada em {$dataFmt}.";
        }

        return 'As suas respostas desta fase foram salvas com sucesso! As próximas páginas do formulário ainda não foram liberadas.';
    }

    public function mount($slug)
    {
        $querPreview = filter_var(request()->query('preview', false), FILTER_VALIDATE_BOOLEAN);
        $querTeste   = request()->query('modo') === 'teste';

        $this->isEmbed     = filter_var(request()->query('embed', false), FILTER_VALIDATE_BOOLEAN);
        $this->isAssistido = filter_var(request()->query('assistido', false), FILTER_VALIDATE_BOOLEAN);

        $temPermissaoTeste = auth('web')->check() && (
            auth('web')->user()->hasAnyRole(['dev', 'admin']) ||
            auth('web')->user()->can('formulario.testar') ||
            auth('web')->user()->can('formulario.criar') ||
            auth('web')->user()->can('inscricao.criar')
        );

        if (($querPreview || $querTeste) && !$temPermissaoTeste) {
            abort(403, 'Acesso restrito: Você não possui permissão para testar formulários em modo Sandbox.');
        }

        $query = Formulario::with(['campos' => function ($query) {
            $query->orderBy('etapa', 'asc')->orderBy('ordem', 'asc');
        }])->where('slug', $slug);

        if (!$querPreview && !$querTeste && !$this->isAssistido) {
            $query->where('status', true);
        }

        $this->formulario = $query->firstOrFail();

        $isRascunhoReal = (bool) ($this->formulario->is_rascunho ?? false) && !$this->formulario->status;

        if ($isRascunhoReal) {
            abort_unless($temPermissaoTeste, 403, 'Este formulário encontra-se em Rascunho e está restrito à equipe autorizada.');
            if (!$querPreview) {
                $querTeste = true;
            }
        }

        $this->isPreview = $querPreview;
        $this->isTeste   = $querTeste;

        $this->camposDinamicos = $this->formulario->campos;

        $cfg = $this->camposDinamicos->firstWhere('name', '_form_config');
        if ($cfg && $cfg->configuracoes) {
            $this->formSettings = is_string($cfg->configuracoes) ? json_decode($cfg->configuracoes, true) : $cfg->configuracoes;
        }

        if (!$this->isPreview && !$this->isTeste && !$this->isAssistido) {
            $agora = now();

            if ($this->formulario->data_inicio && $agora->lt($this->formulario->data_inicio)) {
                $this->bloquearAcesso('Este formulário estará disponível a partir de ' . $this->formulario->data_inicio->format('d/m/Y \à\s H:i') . '.', 'ph-calendar-plus');
                return;
            }
            if ($this->formulario->data_fim && $agora->gt($this->formulario->data_fim)) {
                $this->bloquearAcesso('O período para responder a este formulário já foi encerrado.', 'ph-clock-countdown');
                return;
            }
        }

        if (!$this->formulario->acesso_livre && !$this->isPreview && !$this->isTeste && !$this->isAssistido) {
            $liberado = false;

            if (!auth('web')->check() && !auth('student')->check()) {
                $this->bloquearAcesso('Formulário restrito. Inicie sessão na sua conta para acessar.', 'ph-lock-key', true);
                return;
            }

            if (auth('web')->check()) {
                $user = auth('web')->user();
                if ($user->hasRole('dev')) {
                    $liberado = true;
                } else {
                    $roles = is_array($this->formulario->roles_permitidas) ? $this->formulario->roles_permitidas : [];
                    $users = is_array($this->formulario->users_permitidos) ? $this->formulario->users_permitidos : [];

                    if (!empty($roles) && $user->hasAnyRole($roles)) $liberado = true;
                    if (!empty($users) && in_array((string) $user->id, $users)) $liberado = true;

                    if (empty($roles) && empty($users) && !$this->formulario->apenas_estudantes) {
                        $liberado = true;
                    }
                }
            }

            if (auth('student')->check()) {
                if ($this->formulario->apenas_estudantes) {
                    $student = auth('student')->user();
                    $student->load('matriculas');
                    $matriculas = $student->matriculas;

                    $unidades = is_array($this->formulario->unidades_permitidas) ? $this->formulario->unidades_permitidas : [];
                    $cursos   = is_array($this->formulario->cursos_permitidos) ? $this->formulario->cursos_permitidos : [];
                    $turnos   = $this->formulario->turnos_permitidas ? $this->formulario->turnos_permitidas : [];

                    if (empty($unidades) && empty($cursos) && empty($turnos)) {
                        $liberado = true;
                    } else {
                        $unidadesAluno = $matriculas->pluck('unidade_id')->map(fn($v) => (string) $v)->toArray();
                        $cursosAluno   = $matriculas->pluck('curso_id')->map(fn($v) => (string) $v)->toArray();
                        $turnosAluno   = $matriculas->pluck('turno_id')->map(fn($v) => (string) $v)->toArray();

                        $passouUnidade = empty($unidades) || !empty(array_intersect($unidades, $unidadesAluno));
                        $passouCurso   = empty($cursos) || !empty(array_intersect($cursos, $cursosAluno));
                        $passouTurno   = empty($turnos) || !empty(array_intersect($turnos, $turnosAluno));

                        if ($passouUnidade && $passouCurso && $passouTurno) {
                            $liberado = true;
                        }
                    }
                }
            }

            if (!$liberado) {
                $this->bloquearAcesso('O seu nível de acesso ou vínculo académico não permite visualizar este formulário.', 'ph-hand-waving');
                return;
            }
        }

        $this->totalEtapas = max(1, $this->camposDinamicos->where('tipo', '!=', 'config')->max('etapa') ?? 1);

        // Avalia fases temporais configuradas para este formulário
        $estadoFases = $this->carregarEstadoFases();
        if ($this->deveAplicarRestricaoFases()) {
            if (empty($this->paginasLiberadas)) {
                $proxFutura = $estadoFases['fases_futuras']->first();
                if ($proxFutura && $proxFutura->data_liberacao) {
                    $this->bloquearAcesso(
                        'A fase "' . $proxFutura->nome . '" estará disponível a partir de ' . Carbon::parse($proxFutura->data_liberacao)->format('d/m/Y \à\s H:i') . '.',
                        'ph-calendar-plus'
                    );
                } else {
                    $this->bloquearAcesso('Todas as fases configuradas para este formulário já foram encerradas.', 'ph-clock-countdown');
                }
                return;
            }

            $this->etapaAtual = $this->paginasLiberadas[0];
        }

        $this->carregarOpcoesSistemaInicial();

        if ($this->formulario->exigir_email) {
            $emailAutofill = '';
            if (auth('web')->check()) $emailAutofill = auth('web')->user()->email;
            elseif (auth('student')->check()) $emailAutofill = auth('student')->user()->email;

            $this->respostas['_email_coletado'] = $emailAutofill;
        }

        foreach ($this->camposDinamicos->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link']) as $campo) {
            if (!isset($this->respostas[$campo->name])) {
                $cfgCampo = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
                if (in_array($campo->tipo, ['check', 'matriz', 'social']) || ($campo->tipo === 'file' && !empty($cfgCampo['aceita_multiplos']))) {
                    $this->respostas[$campo->name] = [];
                } else {
                    $this->respostas[$campo->name] = '';
                }
            }
        }

        if (!$this->isTeste && request()->filled('retomar_token')) {
            $idRetomado = $this->extrairIdDeResumeToken(request()->query('retomar_token'));
            if ($idRetomado) {
                $respBanco = RespostaFormulario::where('id', $idRetomado)
                    ->where('formulario_id', $this->formulario->id)
                    ->first();
                if ($respBanco) {
                    $this->veioPorLinkRetomada = true;
                    $this->respostaId          = $respBanco->id;
                    $this->resumeToken         = $this->gerarResumeTokenSeguro($respBanco->id);

                    $salvas = is_string($respBanco->respostas) ? json_decode($respBanco->respostas, true) : ($respBanco->respostas ?? []);
                    if (is_array($salvas)) {
                        foreach ($salvas as $k => $v) {
                            if ($v !== '' && $v !== null) $this->respostas[$k] = $v;
                        }
                    }

                    $etapaSalva = min($this->totalEtapas, max(1, (int) ($respBanco->etapa_parada ?? 1)));

                    if ($this->deveAplicarRestricaoFases()) {
                        $estavaRetido = !empty($salvas['_aguardando_proxima_fase']);
                        $proximaLiberada = $this->obterProximaPaginaLiberada($etapaSalva);

                        if ($estavaRetido && $proximaLiberada !== null) {
                            // A próxima fase já foi liberada: avança automaticamente para ela
                            $this->etapaAtual = $proximaLiberada;
                            unset($this->respostas['_aguardando_proxima_fase']);
                        } elseif (in_array($etapaSalva, $this->paginasLiberadas, true)) {
                            $this->etapaAtual = $etapaSalva;
                            if ($estavaRetido) {
                                $this->aguardandoProximaFase = true;
                                $this->mensagemEsperaFase    = $this->montarMensagemEsperaProximaFase($etapaSalva, $estadoFases);
                            }
                        } else {
                            // Etapa salva pertence a uma fase encerrada: avança para a primeira página liberada posterior
                            $proximaAberta = collect($this->paginasLiberadas)->first(fn($p) => $p > $etapaSalva);
                            if ($proximaAberta) {
                                $this->etapaAtual = (int) $proximaAberta;
                                unset($this->respostas['_aguardando_proxima_fase']);
                            } else {
                                $this->etapaAtual            = $this->paginasLiberadas[0];
                                $this->aguardandoProximaFase = true;
                                $this->mensagemEsperaFase    = $this->montarMensagemEsperaProximaFase($etapaSalva, $estadoFases);
                            }
                        }
                    } else {
                        $this->etapaAtual = $etapaSalva;
                    }
                }
            }
        }
    }

    public function updatedEtapaAtual($valor): void
    {
        if (!$this->deveAplicarRestricaoFases()) {
            return;
        }

        $this->carregarEstadoFases();
        if (!in_array((int) $valor, $this->paginasLiberadas, true)) {
            $this->etapaAtual = $this->paginasLiberadas[0] ?? 1;
        }
    }

    public function voltarEtapa(): void
    {
        $anterior = $this->obterPaginaAnteriorLiberada();
        if ($anterior !== null) {
            $this->aguardandoProximaFase = false;
            $this->etapaAtual            = $anterior;
        }
    }

    public function revisarFaseAtual(): void
    {
        $this->carregarEstadoFases();
        if (!$this->deveAplicarRestricaoFases() || in_array($this->etapaAtual, $this->paginasLiberadas, true)) {
            $this->aguardandoProximaFase = false;
            unset($this->respostas['_aguardando_proxima_fase']);
        }
    }

    public function restaurarRascunhoLocal(array $dados)
    {
        if (request()->query('preview') || $this->bloqueado || $this->finalizado || $this->aguardandoProximaFase) {
            return;
        }

        if ($this->veioPorLinkRetomada && $this->respostaId) {
            return;
        }

        $idValidado = $this->extrairIdDeResumeToken($dados['resumeToken'] ?? null);
        if ($idValidado) {
            $respBanco = RespostaFormulario::where('id', $idValidado)
                ->where('formulario_id', $this->formulario->id)
                ->first();

            if ($respBanco) {
                $this->respostaId  = $respBanco->id;
                $this->resumeToken = $this->gerarResumeTokenSeguro($respBanco->id);
            }
        }

        if (!empty($dados['respostas']) && is_array($dados['respostas'])) {
            foreach ($dados['respostas'] as $k => $v) {
                if ($v !== '' && $v !== null) {
                    $this->respostas[$k] = $v;
                }
            }
        }

        if (!empty($dados['etapaAtual']) && is_numeric($dados['etapaAtual']) && $dados['etapaAtual'] <= $this->totalEtapas) {
            $etapaLocal = (int) $dados['etapaAtual'];

            if ($this->deveAplicarRestricaoFases()) {
                $this->carregarEstadoFases();
                if (in_array($etapaLocal, $this->paginasLiberadas, true)) {
                    $this->etapaAtual = $etapaLocal;
                } else {
                    $proxima = collect($this->paginasLiberadas)->first(fn($p) => $p >= $etapaLocal);
                    $this->etapaAtual = $proxima ? (int) $proxima : ($this->paginasLiberadas[0] ?? 1);
                }
            } else {
                $this->etapaAtual = $etapaLocal;
            }
        }

        $unidadeSelecionadaForm = null;
        foreach ($this->camposDinamicos->where('tipo', 'system') as $campoSys) {
            $cfg = is_string($campoSys->configuracoes) ? json_decode($campoSys->configuracoes, true) : ($campoSys->configuracoes ?? []);
            if (filter_var($cfg['aplicar_regras'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $valId = $this->respostas[$campoSys->name] ?? null;
                if ($campoSys->subtipo === 'unidade' && $valId) {
                    $unidadeSelecionadaForm = (int) $valId;
                    $this->cursosDisponiveis = Curso::whereIn('status', ['Ativo', 'ativo', '1', true])
                        ->whereHas('unidades', fn($q) => $q->where('unidades.id', $valId))
                        ->pluck('nome', 'id')->toArray();
                } elseif ($campoSys->subtipo === 'curso' && $valId) {
                    $curso = Curso::find($valId);
                    if ($curso) {
                        $this->turnosDisponiveis = $curso->turnosNaUnidade($unidadeSelecionadaForm)->pluck('nome', 'id')->toArray();
                    }
                }
            }
        }

        $this->salvarRascunhoSilencioso();
    }

    public function salvarRascunhoSilencioso()
    {
        if ($this->isPreview || $this->isTeste || $this->bloqueado || $this->finalizado || $this->aguardandoProximaFase) {
            return;
        }

        $temPreenchimento = !empty(array_filter($this->respostas, function ($v) {
            return is_array($v) ? !empty(array_filter($v)) : ($v !== '' && $v !== null);
        }));

        if (!$temPreenchimento) {
            return;
        }

        $registro = RespostaFormulario::updateOrCreate(
            ['id' => $this->respostaId],
            [
                'formulario_id' => $this->formulario->id,
                'user_id'       => auth('web')->id() ?? auth('student')->id() ?? null,
                'respostas'     => $this->respostas,
                'etapa_parada'  => $this->etapaAtual,
            ]
        );

        $this->respostaId  = $registro->id;
        $this->resumeToken = $this->gerarResumeTokenSeguro($registro->id);
    }

    private function bloquearAcesso(string $mensagem, string $icone, bool $exibeBotaoLogin = false)
    {
        $this->bloqueado        = true;
        $this->mensagemBloqueio = $mensagem;
        $this->iconeBloqueio    = $icone;
        $this->exibirBotaoLogin = $exibeBotaoLogin;
    }

    public function carregarOpcoesSistemaInicial()
    {
        foreach ($this->camposDinamicos->where('tipo', 'system') as $campo) {
            $cfg = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
            $aplicarRegras = filter_var($cfg['aplicar_regras'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($campo->subtipo === 'unidade') {
                $this->unidadesDisponiveis = Unidade::whereIn('status', ['Ativa', 'ativa', '1', true])->orderBy('nome')->pluck('nome', 'id')->toArray();
            } elseif ($campo->subtipo === 'curso') {
                if (!$aplicarRegras) {
                    $this->cursosDisponiveis = Curso::whereIn('status', ['Ativo', 'ativo', '1', true])->orderBy('nome')->pluck('nome', 'id')->toArray();
                }
            } elseif ($campo->subtipo === 'turno') {
                if (!$aplicarRegras) {
                    if (class_exists(Turno::class)) {
                        $this->turnosDisponiveis = Turno::whereIn('status', ['Ativo', 'ativo', '1', true])->orderBy('nome')->pluck('nome', 'id')->toArray();
                    }
                }
            }
        }
    }

    public function rules() { return []; }

    protected function regrasPorEtapa($etapa)
    {
        $regras = [];

        if ($this->formulario->exigir_email && (int) $etapa === 1) {
            $regras['respostas._email_coletado'] = 'required|email';
        }

        foreach ($this->camposDinamicos->where('etapa', $etapa)->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link']) as $campo) {
            if (!$this->campoEstaVisivel($campo)) {
                continue;
            }

            if ($campo->tipo === 'signature') {
                $regras['respostas.' . $campo->name] = $campo->obrigatorio
                    ? 'required|string|starts_with:data:image/'
                    : 'nullable|string';
                continue;
            }

            if ($campo->tipo === 'matriz') {
                $cfg       = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
                $linhas    = $cfg['linhas'] ?? [];
                $qtdLinhas = count($linhas);

                if ($campo->obrigatorio && $qtdLinhas > 0) {
                    $regras['respostas.' . $campo->name] = [
                        'required',
                        'array',
                        function ($attribute, $value, $fail) use ($linhas, $campo) {
                            if (!is_array($value)) {
                                return $fail('Responda a todos os itens de "' . strip_tags($campo->label) . '".');
                            }
                            foreach ($linhas as $idx => $textoLinha) {
                                if (!isset($value[$idx]) || trim((string) $value[$idx]) === '') {
                                    return $fail("Por favor, selecione uma opção para todas as linhas (item pendente: \"{$textoLinha}\").");
                                }
                            }
                        }
                    ];
                } else {
                    $regras['respostas.' . $campo->name] = ['nullable', 'array'];
                }
                continue;
            }

            if ($campo->tipo === 'file') {
                $cfg             = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
                $aceitaMultiplos = !empty($cfg['aceita_multiplos']);
                $maxKb           = ((int) ($cfg['max_size_mb'] ?? 10)) * 1024;
                $exts            = !empty($cfg['extensoes_permitidas']) ? str_replace(' ', '', $cfg['extensoes_permitidas']) : null;

                $baseRule = ['file', "max:{$maxKb}"];
                if ($exts) {
                    $baseRule[] = "mimes:{$exts}";
                }

                $jaPossuiArquivo = !empty($this->respostas[$campo->name]);

                if ($aceitaMultiplos) {
                    if ($campo->obrigatorio && !$jaPossuiArquivo && empty($this->uploads[$campo->name])) {
                        $regras['uploads.' . $campo->name] = 'required|array|min:1';
                    } else {
                        $regras['uploads.' . $campo->name] = 'nullable|array';
                    }
                    $regras['uploads.' . $campo->name . '.*'] = $baseRule;
                } else {
                    if ($campo->obrigatorio && !$jaPossuiArquivo && empty($this->uploads[$campo->name])) {
                        $baseRule[] = 'required';
                    } else {
                        $baseRule[] = 'nullable';
                    }
                    $regras['uploads.' . $campo->name] = $baseRule;
                }
                continue;
            }

            if ($campo->tipo === 'social') {
                $cfgSocial = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
                $redes     = $cfgSocial['redes_permitidas'] ?? [];
                if ($campo->obrigatorio && !empty($redes)) {
                    $regras['respostas.' . $campo->name] = [
                        'required',
                        'array',
                        function ($attribute, $value, $fail) {
                            $preenchidas = is_array($value) ? array_filter(array_map('trim', $value)) : [];
                            if (empty($preenchidas)) {
                                $fail('Preencha pelo menos uma rede social.');
                            }
                        }
                    ];
                } else {
                    $regras['respostas.' . $campo->name] = ['nullable', 'array'];
                }
                continue;
            }

            $ruleStr = [];
            if ($campo->obrigatorio) {
                $ruleStr[] = 'required';
                if ($campo->tipo === 'check') {
                    $ruleStr[] = 'array';
                    $ruleStr[] = 'min:1';
                }
            } else {
                $ruleStr[] = 'nullable';
            }

            $cfgVal = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);

            if ($campo->subtipo === 'email') {
                $ruleStr[] = 'email';
                if (!$this->isTeste && filter_var($cfgVal['unico'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $ruleStr[] = Rule::unique('resposta_formularios', 'respostas->' . $campo->name)
                        ->where('formulario_id', $this->formulario->id)
                        ->ignore($this->respostaId);
                }
            }

            if ($campo->subtipo === 'cpf') {
                if (filter_var($cfgVal['validar_cpf'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                    $ruleStr[] = function ($attribute, $value, $fail) {
                        if (empty($value)) return;
                        $c = preg_replace('/\D/', '', $value);
                        if (strlen($c) != 11 || preg_match("/^{$c[0]}{11}$/", $c)) return $fail('O CPF informado é inválido.');
                        for ($s = 10, $n = 0, $i = 0; $s >= 2; $n += $c[$i++] * $s--);
                        if ($c[9] != ((($n %= 11) < 2) ? 0 : 11 - $n)) return $fail('O CPF informado é inválido.');
                        for ($s = 11, $n = 0, $i = 0; $s >= 2; $n += $c[$i++] * $s--);
                        if ($c[10] != ((($n %= 11) < 2) ? 0 : 11 - $n)) return $fail('O CPF informado é inválido.');
                    };
                }
                if (!$this->isTeste && filter_var($cfgVal['unico'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $ruleStr[] = Rule::unique('resposta_formularios', 'respostas->' . $campo->name)
                        ->where('formulario_id', $this->formulario->id)
                        ->ignore($this->respostaId);
                }
            }

            if ($campo->subtipo === 'tel') {
                $ruleStr[] = function ($attribute, $value, $fail) {
                    if (empty($value)) return;
                    $digitos = preg_replace('/\D/', '', (string) $value);
                    if (strlen($digitos) < 10) {
                        $fail('Informe um telefone válido com DDD.');
                    }
                };
            }

            if ($campo->subtipo === 'number') $ruleStr[] = 'numeric';
            if ($campo->subtipo === 'date') $ruleStr[] = 'date';
            if ($campo->tamanho_min !== null) $ruleStr[] = 'min:' . $campo->tamanho_min;
            if ($campo->tamanho_max !== null) $ruleStr[] = 'max:' . $campo->tamanho_max;

            if (!empty($campo->regras_validacao)) {
                $regrasPersonalizadas = explode('|', $campo->regras_validacao);
                $ruleStr = array_merge($ruleStr, $regrasPersonalizadas);
            }

            if (!empty($ruleStr)) {
                $regras['respostas.' . $campo->name] = $ruleStr;
            }
        }

        return $regras;
    }

    public function updated($propertyName)
    {
        if (str_starts_with($propertyName, 'uploads.')) {
            $regras = $this->regrasPorEtapa($this->etapaAtual);
            if (array_key_exists($propertyName, $regras) || array_key_exists($propertyName . '.*', $regras)) {
                $this->validateOnly($propertyName, $regras, [
                    'uploads.*.required' => 'O envio de arquivo é obrigatório.',
                    'uploads.*.max'      => 'O arquivo excede o tamanho máximo permitido.',
                    'uploads.*.mimes'    => 'Formato de arquivo não suportado.',
                    'uploads.*.*.max'    => 'Um dos arquivos excede o tamanho máximo.',
                    'uploads.*.*.mimes'  => 'Um dos arquivos possui formato não suportado.',
                ]);
            }
            return;
        }

        if (str_starts_with($propertyName, 'respostas.')) {
            $changedKey = str_replace('respostas.', '', $propertyName);
            foreach ($this->camposDinamicos->where('tipo', 'system') as $cSys) {
                $cfgSys = is_string($cSys->configuracoes) ? json_decode($cSys->configuracoes, true) : ($cSys->configuracoes ?? []);
                if (($cfgSys['combo_parent_unidade'] ?? null) === $changedKey) {
                    $this->respostas[$cSys->name] = '';
                }
                if (($cfgSys['combo_parent_curso'] ?? null) === $changedKey && $cSys->subtipo === 'turno') {
                    $this->respostas[$cSys->name] = '';
                }
            }

            $this->limparRespostasCondicionaisInativas();
            $this->salvarRascunhoSilencioso();

            $regras = $this->regrasPorEtapa($this->etapaAtual);
            if (array_key_exists($propertyName, $regras)) {
                $this->validateOnly($propertyName, $regras, [
                    'respostas.*.required' => 'Este campo é obrigatório.',
                    'respostas.*.email'    => 'Informe um e-mail válido.'
                ]);
            }

            $campoAlterado = $this->camposDinamicos->firstWhere('name', $changedKey);

            if ($campoAlterado && $campoAlterado->tipo === 'system') {
                $cfg = is_string($campoAlterado->configuracoes) ? json_decode($campoAlterado->configuracoes, true) : ($campoAlterado->configuracoes ?? []);
                $aplicarRegras = filter_var($cfg['aplicar_regras'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($aplicarRegras) {
                    $valorId = $this->respostas[$changedKey];

                    if ($campoAlterado->subtipo === 'unidade') {
                        $this->cursosDisponiveis = [];
                        $this->turnosDisponiveis = [];
                        if ($valorId) {
                            $this->cursosDisponiveis = Curso::whereIn('status', ['Ativo', 'ativo', '1', true])
                                ->whereHas('unidades', function ($q) use ($valorId) {
                                    $q->where('unidades.id', $valorId);
                                })->pluck('nome', 'id')->toArray();
                        }
                        $cursoField = $this->camposDinamicos->where('tipo', 'system')->firstWhere('subtipo', 'curso');
                        if ($cursoField) $this->respostas[$cursoField->name] = '';
                        $turnoField = $this->camposDinamicos->where('tipo', 'system')->firstWhere('subtipo', 'turno');
                        if ($turnoField) $this->respostas[$turnoField->name] = '';
                    } elseif ($campoAlterado->subtipo === 'curso') {
                        $this->turnosDisponiveis = [];
                        if ($valorId) {
                            $parentUniKey  = $cfg['combo_parent_unidade'] ?? null;
                            $uniIdContexto = ($parentUniKey && !empty($this->respostas[$parentUniKey]))
                                ? (int) $this->respostas[$parentUniKey]
                                : null;

                            if (!$uniIdContexto) {
                                $campoUni = $this->camposDinamicos->where('tipo', 'system')->firstWhere('subtipo', 'unidade');
                                if ($campoUni && !empty($this->respostas[$campoUni->name])) {
                                    $uniIdContexto = (int) $this->respostas[$campoUni->name];
                                }
                            }

                            $curso = Curso::find($valorId);
                            if ($curso) {
                                $this->turnosDisponiveis = $curso->turnosNaUnidade($uniIdContexto)->pluck('nome', 'id')->toArray();
                            }
                        }
                        $turnoField = $this->camposDinamicos->where('tipo', 'system')->firstWhere('subtipo', 'turno');
                        if ($turnoField) $this->respostas[$turnoField->name] = '';
                    }
                }
            }
        }
    }

    public function removerArquivo(string $campoName, $index = null)
    {
        if (isset($this->respostas[$campoName])) {
            if ($index !== null && is_array($this->respostas[$campoName])) {
                unset($this->respostas[$campoName][$index]);
                $this->respostas[$campoName] = array_values($this->respostas[$campoName]);
            } else {
                $this->respostas[$campoName] = '';
            }
        }

        if (isset($this->uploads[$campoName])) {
            if ($index !== null && is_array($this->uploads[$campoName])) {
                unset($this->uploads[$campoName][$index]);
                $this->uploads[$campoName] = array_values($this->uploads[$campoName]);
            } else {
                unset($this->uploads[$campoName]);
            }
        }

        $this->salvarRascunhoSilencioso();
    }

    public function avancarEtapa()
    {
        if ($this->isPreview) {
            if ($this->etapaAtual < $this->totalEtapas) {
                $this->etapaAtual++;
            }
            return;
        }

        $regras = $this->regrasPorEtapa($this->etapaAtual);

        if (!empty($regras)) {
            $this->validate($regras, [
                'respostas.*.required' => 'Este campo é obrigatório.',
                'respostas.*.email'    => 'Informe um e-mail válido.',
                'respostas.*.numeric'  => 'Este campo aceita apenas números.',
                'uploads.*.required'   => 'O envio de arquivo é obrigatório.',
                'uploads.*.max'        => 'O arquivo excede o tamanho máximo.',
                'uploads.*.mimes'      => 'Formato de arquivo não suportado.',
                'uploads.*.*.max'      => 'Um dos arquivos excede o tamanho.',
                'uploads.*.*.mimes'    => 'Um formato de arquivo não é suportado.',
            ]);
        }

        if (!$this->isTeste) {
            foreach ($this->camposDinamicos->where('etapa', $this->etapaAtual)->where('tipo', 'file') as $campoFile) {
                if (isset($this->uploads[$campoFile->name]) && !empty($this->uploads[$campoFile->name])) {
                    $cfg = is_string($campoFile->configuracoes) ? json_decode($campoFile->configuracoes, true) : ($campoFile->configuracoes ?? []);
                    $aceitaMultiplos = !empty($cfg['aceita_multiplos']);

                    if ($aceitaMultiplos && is_array($this->uploads[$campoFile->name])) {
                        $caminhos = is_array($this->respostas[$campoFile->name] ?? null) ? $this->respostas[$campoFile->name] : [];
                        foreach ($this->uploads[$campoFile->name] as $arquivo) {
                            if ($arquivo) {
                                $caminhos[] = $arquivo->store('formularios/uploads', 'public');
                            }
                        }
                        $this->respostas[$campoFile->name] = $caminhos;
                    } else {
                        $this->respostas[$campoFile->name] = $this->uploads[$campoFile->name]->store('formularios/uploads', 'public');
                    }

                    unset($this->uploads[$campoFile->name]);
                }
            }
        }

        // Reavalia fases em tempo real antes de avançar
        $estadoFases = $this->carregarEstadoFases();

        if ($this->etapaAtual < $this->totalEtapas) {
            $proximaPagina = $this->obterProximaPaginaLiberada($this->etapaAtual);

            if ($this->deveAplicarRestricaoFases() && $proximaPagina === null) {
                // Próxima página ainda não foi liberada por nenhuma fase ativa: salva e retém o respondente
                $this->respostas['_aguardando_proxima_fase'] = true;

                if (!$this->isTeste) {
                    $registro = RespostaFormulario::updateOrCreate(
                        ['id' => $this->respostaId],
                        [
                            'formulario_id' => $this->formulario->id,
                            'user_id'       => auth('web')->id() ?? auth('student')->id() ?? null,
                            'respostas'     => $this->respostas,
                            'etapa_parada'  => $this->etapaAtual,
                        ]
                    );
                    $this->respostaId  = $registro->id;
                    $this->resumeToken = $this->gerarResumeTokenSeguro($registro->id);
                }

                $this->mensagemEsperaFase    = $this->montarMensagemEsperaProximaFase($this->etapaAtual, $estadoFases);
                $this->aguardandoProximaFase = true;
                return;
            }

            unset($this->respostas['_aguardando_proxima_fase']);
            $this->etapaAtual = $proximaPagina ?? ($this->etapaAtual + 1);
            $this->salvarRascunhoSilencioso();
        } else {
            unset($this->respostas['_aguardando_proxima_fase']);

            if (!$this->isTeste) {
                $registro = RespostaFormulario::updateOrCreate(
                    ['id' => $this->respostaId],
                    [
                        'formulario_id' => $this->formulario->id,
                        'user_id'       => auth('web')->id() ?? auth('student')->id() ?? null,
                        'respostas'     => $this->respostas,
                        'etapa_parada'  => $this->etapaAtual
                    ]
                );
                $this->respostaId  = $registro->id;
                $this->resumeToken = $this->gerarResumeTokenSeguro($registro->id);
            }
            $this->finalizado = true;
            $this->dispatch('limpar-storage-formulario');
        }
    }

    public function render()
    {
        return view('livewire.website.formulario-publico')->title($this->formulario->titulo);
    }
}