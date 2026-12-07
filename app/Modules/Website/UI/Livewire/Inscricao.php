<?php

namespace App\Modules\Website\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;
use Carbon\Carbon;
use App\Models\Ciclo;
use App\Models\Inscricao as InscricaoModel;
use App\Models\Curso;

#[Layout('components.layouts.public')]
#[Title('Inscrição - Instituto Percorre')]
class Inscricao extends Component
{
    use \App\Traits\WithCepConsulta;
    use WithFileUploads;
    use \App\Traits\WithFichaPdfDownload;
    use \App\Traits\AvaliaCondicoesVisibilidade;

    public bool $isPreview = false;
    public bool $isTeste = false; 

    public int $etapaAtual = 1;
    public int $totalEtapas = 1;
    public $inscricaoId = null;
    public $cicloAtivoId = null;
    public bool $inscricoesAbertas = false;
    public string $ultimoHashSuriSincronizado = '';

    public $nome, $nome_social, $cpf, $email, $celular, $data_nascimento, $cep, $logradouro, $bairro, $cidade, $estado, $regiao, $numero, $complemento, $unidade, $turno, $curso, $natureza_deficiencia;
    public $possui_deficiencia = 'nao';
    public $possui_nome_social = 'nao';
    public bool $autorizacao_uso_infos = false;

    public $emailOriginal, $celularOriginal;
    public bool $editarEmail = false;
    public bool $editarCelular = false;

    public bool $temVagasDisponiveis = true;
    public Collection|array $camposDinamicos = [];
    public array $respostas = [];
    public array $uploads = [];

    public array $unidadesDisponiveis = [];
    public array $turnosDisponiveis = [];
    public array $cursosDisponiveis = [];
    public array $arvoreOfertas = [];

    private ?array $estadoFasesMemo = null;
    
    public array $formSettings = [];
    public bool $use_vacancy_limit = false; 

    public bool $deseja_informar = false;
    public $unidade_interesse = null;
    public $curso_interesse = null;
    public $turno_interesse = null;

    public array $cursosBarradosPorIdade = [];
    public array $sugestoesCursosIdade = [];
    public ?string $slugProjeto = null;

    public bool $exibirDadosPessoaisFixos = true;
    public bool $exibirEnderecoFixo = true;
    public bool $exibirSelecaoCursoFixo = true;

    public bool $isEmbed = false;
    public bool $isAssistido = false;

    public string $abandono_opcao = 'preencher_depois'; // 'preencher_depois' ou 'desisti'
    public string $abandono_observacao = '';
    public bool $abandonoRegistradoSucesso = false;

    public function registrarMotivoAbandono(): void
    {
        if ($this->isPreview || in_array((int) $this->etapaAtual, [99, 100], true)) {
            return;
        }

        $this->validate([
            'abandono_opcao'      => 'required|in:desisti,preencher_depois',
            'abandono_observacao' => 'nullable|string|max:1000',
        ], [
            'abandono_opcao.required' => 'Selecione uma das opções para continuar.',
        ]);

        $rotuloOpcao = $this->abandono_opcao === 'desisti'
            ? 'Desisti de preencher'
            : 'Irei preencher depois';

        $registroAtual = [
            'opcao'       => $this->abandono_opcao,
            'opcao_label' => $rotuloOpcao,
            'observacao'  => trim($this->abandono_observacao) ?: null,
            'etapa_atual' => $this->etapaAtual,
            'data_hora'   => now()->format('d/m/Y H:i:s'),
        ];

        $historico = is_array($this->respostas['_historico_abandono'] ?? null)
            ? $this->respostas['_historico_abandono']
            : [];
        $historico[] = $registroAtual;

        $this->respostas['_registro_abandono']  = $registroAtual;
        $this->respostas['_historico_abandono'] = array_slice($historico, -10);

        $this->salvarRascunhoSilencioso();

        if (!$this->isTeste && class_exists(\App\Models\AuditoriaLog::class)) {
            \App\Models\AuditoriaLog::create([
                'tabela_alterada'     => 'inscricoes',
                'registro_id'         => $this->inscricaoId,
                'acao'                => 'abandono_formulario',
                'informacao_anterior' => null,
                'nova_informacao'     => array_merge($registroAtual, [
                    'candidato_nome'  => $this->nome ?: 'Não informado',
                    'candidato_email' => $this->emailOriginal ?: ($this->email ?: null),
                    'candidato_cpf'   => $this->cpf ?: null,
                    'ciclo_id'        => $this->cicloAtivoId,
                ]),
                'usuario_id'          => auth()->id(),
                'usuario_nome'        => $this->nome ?: 'Candidato (Formulário Público)',
                'usuario_role'        => 'candidato',
                'usuario_login'       => $this->emailOriginal ?: ($this->email ?: null),
                'ip'                  => request()->ip(),
                'navegador'           => request()->userAgent(),
            ]);
        }

        $this->abandonoRegistradoSucesso = true;
    }

    public int $etapaCamposFixos = 1;
    public $laudo_pcd_upload = null;

    public string $resumeToken = '';
    public bool $veioPorLinkRetomada = false;
    public bool $faseAtualConcluidaAguardando = false;


    protected function gerarResumeTokenSeguro(?int $id = null): string
    {
        $alvoId = $id ?: $this->inscricaoId;
        if (!$alvoId || !$this->cicloAtivoId) {
            return '';
        }
        return \Illuminate\Support\Facades\Crypt::encryptString($alvoId . '|' . $this->cicloAtivoId);
    }

    protected function extrairIdDeResumeToken(?string $token): ?int
    {
        if (empty($token)) {
            return null;
        }
        try {
            $decriptado = \Illuminate\Support\Facades\Crypt::decryptString($token);
            $partes = explode('|', $decriptado);
            if (count($partes) === 2 && (int) $partes[1] === (int) $this->cicloAtivoId) {
                return (int) $partes[0];
            }
        } catch (\Throwable $e) {}

        return null;
    }

    public function hydrate(): void
    {
        if ($this->camposDinamicos instanceof Collection) {
            $this->camposDinamicos = $this->camposDinamicos
                ->sortBy([
                    ['etapa', 'asc'],
                    ['ordem', 'asc'],
                    ['id', 'asc'],
                ])
                ->values();
        }
    }

    public function mount(?string $slug_projeto = null)
    {
        $this->slugProjeto = $slug_projeto;

        $querPreview = filter_var(request()->query('preview', false), FILTER_VALIDATE_BOOLEAN);
        $querTeste   = request()->query('modo') === 'teste';

        if ($querPreview || $querTeste) {
            $temPermissao = auth()->check() && (
                auth()->user()->hasAnyRole(['dev', 'admin']) || 
                auth()->user()->can('formulario.testar') || 
                auth()->user()->can('inscricao.criar')
            );

            abort_unless($temPermissao, 403, 'Acesso restrito: Você não possui permissão para utilizar o modo de teste/simulação.');
        }

        $this->isPreview = $querPreview;
        $this->isTeste   = $querTeste;

        $this->isEmbed     = filter_var(request()->query('embed', false), FILTER_VALIDATE_BOOLEAN);
        $this->isAssistido = filter_var(request()->query('assistido', false), FILTER_VALIDATE_BOOLEAN);

        if (request()->filled('retomar_token')) {
            try {
                $idDecriptado = \Illuminate\Support\Facades\Crypt::decrypt(request()->query('retomar_token'));
                session(['inscricao_retomada_id' => $idDecriptado]);
            } catch (\Throwable $e) {}
        }

        $queryCiclo = Ciclo::with(['campos' => function($query) {
            $query->orderBy('etapa', 'asc')->orderBy('ordem', 'asc')->orderBy('id', 'asc');
        }]);

        $ciclo = null;
        if ($this->isPreview || $this->isTeste || $this->isAssistido) {
            $cicloPreviewId = request()->query('ciclo_id');
            if ($cicloPreviewId) {
                $ciclo = $queryCiclo->find($cicloPreviewId);
            } elseif ($this->slugProjeto) {
                $ciclo = $queryCiclo->where('slug_projeto', $this->slugProjeto)->first();
            } else {
                $ciclo = $queryCiclo->where('tipo_ciclo', 'regular')->where('status', true)->latest('id')->first() 
                         ?? Ciclo::latest('id')->first();
            }
        } else {
            $queryVigente = $queryCiclo->where('status', true)
                ->where('data_inicio', '<=', now())
                ->where('data_fim', '>=', now());

            if ($this->slugProjeto) {
                $ciclo = $queryVigente->where('tipo_ciclo', 'customizado')
                    ->where('slug_projeto', $this->slugProjeto)
                    ->first();
            } else {
                $ciclo = $queryVigente->where('tipo_ciclo', 'regular')->first();
            }
        }

        // Garante que seja sempre uma Collection para evitar erros de método em array vazio
        $this->camposDinamicos = collect();

        if ($ciclo) {
            $this->cicloAtivoId = $ciclo->id;
            $this->inscricoesAbertas = true;
            $this->camposDinamicos = $ciclo->campos
                ->sortBy([
                    ['etapa', 'asc'],
                    ['ordem', 'asc'],
                    ['id', 'asc'],
                ])
                ->values();

            $cfg = $this->camposDinamicos->firstWhere('name', '_form_config');
            if ($cfg && $cfg->configuracoes) {
                $this->formSettings = is_string($cfg->configuracoes) ? json_decode($cfg->configuracoes, true) : $cfg->configuracoes;

                if (($ciclo->tipo_ciclo ?? 'regular') === 'customizado') {
                    $this->exibirDadosPessoaisFixos = filter_var($this->formSettings['enable_fixed_personal'] ?? true, FILTER_VALIDATE_BOOLEAN);
                    $this->exibirEnderecoFixo       = filter_var($this->formSettings['enable_fixed_address'] ?? true, FILTER_VALIDATE_BOOLEAN);
                    $this->exibirSelecaoCursoFixo   = filter_var($this->formSettings['enable_fixed_course'] ?? true, FILTER_VALIDATE_BOOLEAN);
                } else {
                    $this->exibirDadosPessoaisFixos = true;
                    $this->exibirEnderecoFixo       = true;
                    $this->exibirSelecaoCursoFixo   = true;
                }
                if (isset($this->formSettings['use_vacancy_limit'])) {
                    $this->use_vacancy_limit = filter_var($this->formSettings['use_vacancy_limit'], FILTER_VALIDATE_BOOLEAN);
                }
                if (isset($this->formSettings['fixed_fields_etapa'])) {
                    $this->etapaCamposFixos = max(1, (int) $this->formSettings['fixed_fields_etapa']);
                }
            }
            
            $maxEtapaDinamica = $this->camposDinamicos->where('tipo', '!=', 'config')->max('etapa') ?? 1;
            $maxEtapaTab = \App\Models\Etapa::where('ciclo_id', $ciclo->id)->max('numero') ?? 1;
            $this->totalEtapas = max(1, (int) $maxEtapaDinamica, (int) $maxEtapaTab, $this->etapaCamposFixos);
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

        if (!$this->isTeste && session()->has('inscricao_retomada_id')) {
            $inscricaoRetomada = InscricaoModel::find(session('inscricao_retomada_id'));
            if ($inscricaoRetomada && $inscricaoRetomada->ciclo_id == $this->cicloAtivoId) {
                $this->veioPorLinkRetomada = true;
                $this->carregarModeloInscricao($inscricaoRetomada);
            }
            session()->forget('inscricao_retomada_id');
        }
    }

    public function updatedPossuiDeficiencia($valor): void
    {
        if ($valor !== 'sim') {
            $this->natureza_deficiencia = null;
            $this->laudo_pcd_upload = null;
            unset($this->respostas['laudo_pcd']);
        }
        $this->salvarRascunhoSilencioso();
    }

    public function updatedLaudoPcdUpload(): void
    {
        $this->validate([
            'laudo_pcd_upload' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
        ], [
            'laudo_pcd_upload.mimes' => 'O laudo deve estar em formato PDF ou Imagem (JPG, PNG, WEBP).',
            'laudo_pcd_upload.max'   => 'O arquivo do laudo não pode ultrapassar 10MB.',
        ]);

        if ($this->laudo_pcd_upload && !$this->isPreview) {
            $path = $this->laudo_pcd_upload->store('inscricoes/laudos_pcd', 'public');
            $this->respostas['laudo_pcd'] = $path;
            $this->laudo_pcd_upload = null;
            $this->salvarRascunhoSilencioso();
        }
    }

    public function removerLaudoPcd(): void
    {
        $this->laudo_pcd_upload = null;
        unset($this->respostas['laudo_pcd']);
        $this->salvarRascunhoSilencioso();
    }

    private function sincronizarContatoSuriEmBackground(): void
    {
        if ($this->isPreview || $this->isTeste || !$this->inscricaoId) {
            return;
        }

        $nomeLimpo = trim((string) $this->nome);
        $celularReal = (!$this->editarCelular && $this->celularOriginal && str_contains((string) $this->celular, '*'))
            ? $this->celularOriginal
            : (string) $this->celular;

        $digitosFone = preg_replace('/\D/', '', $celularReal);

        if (strlen($nomeLimpo) >= 3 && $nomeLimpo !== 'Candidato em Preenchimento' && strlen($digitosFone) >= 10) {
            $hashAtual = md5($this->inscricaoId . '|' . $nomeLimpo . '|' . $digitosFone);
            if ($this->ultimoHashSuriSincronizado === $hashAtual) {
                return;
            }

            $this->ultimoHashSuriSincronizado = $hashAtual;

            \App\Jobs\SincronizarContatoSuriJob::dispatch(
                inscricaoId: (int) $this->inscricaoId,
                studentId: null,
                nomeManual: $nomeLimpo,
                telefoneManual: $digitosFone,
                emailManual: $this->emailOriginal ?: $this->email,
                cpfManual: $this->cpf
            )->afterResponse();
        }
    }

    protected function estadoFasesCiclo(): array
    {
        if ($this->estadoFasesMemo !== null) {
            return $this->estadoFasesMemo;
        }

        if (!$this->cicloAtivoId) {
            return $this->estadoFasesMemo = [
                'possui_fases'      => false,
                'paginas_liberadas' => range(1, max(1, $this->totalEtapas)),
                'fases_ativas'      => collect(),
                'fases_futuras'     => collect(),
                'fases_encerradas'  => collect(),
            ];
        }

        $fases = \App\Models\FormularioFase::where('ciclo_id', $this->cicloAtivoId)
            ->orderBy('data_liberacao', 'asc')
            ->get();

        if ($fases->isEmpty()) {
            return $this->estadoFasesMemo = [
                'possui_fases'      => false,
                'paginas_liberadas' => range(1, max(1, $this->totalEtapas)),
                'fases_ativas'      => collect(),
                'fases_futuras'     => collect(),
                'fases_encerradas'  => collect(),
            ];
        }

        $agora            = now();
        $fasesAtivas      = collect();
        $fasesFuturas     = collect();
        $fasesEncerradas  = collect();
        $paginasLiberadas = [];

        foreach ($fases as $fase) {
            $inicio = $fase->data_liberacao ? Carbon::parse($fase->data_liberacao) : null;
            $fim    = $fase->data_encerramento ? Carbon::parse($fase->data_encerramento) : null;

            if ($inicio && $agora->lt($inicio)) {
                $fasesFuturas->push($fase);
                continue;
            }

            if ($fim && $agora->gt($fim)) {
                $fasesEncerradas->push($fase);
                continue;
            }

            $fasesAtivas->push($fase);

            $pags = is_string($fase->paginas) ? json_decode($fase->paginas, true) : ($fase->paginas ?? []);
            if (is_array($pags)) {
                foreach ($pags as $p) {
                    $pInt = (int) $p;
                    if ($pInt >= 1 && $pInt <= $this->totalEtapas) {
                        $paginasLiberadas[] = $pInt;
                    }
                }
            }
        }

        $paginasLiberadas = array_values(array_unique($paginasLiberadas));
        sort($paginasLiberadas);

        return $this->estadoFasesMemo = [
            'possui_fases'      => true,
            'paginas_liberadas' => $paginasLiberadas,
            'fases_ativas'      => $fasesAtivas,
            'fases_futuras'     => $fasesFuturas,
            'fases_encerradas'  => $fasesEncerradas,
        ];
    }

    protected function obterMotivoBloqueioEtapa(int $numeroEtapa): ?array
    {
        if ($this->isPreview || $this->isAssistido || !$this->cicloAtivoId) {
            return null;
        }

        $estado = $this->estadoFasesCiclo();
        if (!$estado['possui_fases']) {
            return null;
        }

        if (in_array($numeroEtapa, $estado['paginas_liberadas'], true)) {
            return null;
        }

        foreach ($estado['fases_futuras'] as $fase) {
            $pags = is_string($fase->paginas) ? json_decode($fase->paginas, true) : ($fase->paginas ?? []);
            if (is_array($pags) && in_array($numeroEtapa, array_map('intval', $pags), true)) {
                return [
                    'tipo'           => 'futura',
                    'nome'           => $fase->nome,
                    'data_liberacao' => $fase->data_liberacao ? Carbon::parse($fase->data_liberacao)->format('d/m/Y \à\s H:i') : null,
                ];
            }
        }

        foreach ($estado['fases_encerradas'] as $fase) {
            $pags = is_string($fase->paginas) ? json_decode($fase->paginas, true) : ($fase->paginas ?? []);
            if (is_array($pags) && in_array($numeroEtapa, array_map('intval', $pags), true)) {
                return [
                    'tipo'              => 'encerrada',
                    'nome'              => $fase->nome,
                    'data_encerramento' => $fase->data_encerramento ? Carbon::parse($fase->data_encerramento)->format('d/m/Y \à\s H:i') : null,
                ];
            }
        }

        return [
            'tipo'           => 'nao_liberada',
            'nome'           => 'Próxima Fase',
            'data_liberacao' => null,
        ];
    }

    #[Computed]
    public function bloqueioFaseAtual(): ?array
    {
        return $this->obterMotivoBloqueioEtapa($this->etapaAtual);
    }

    #[Computed]
    public function bloqueioFaseSeguinte(): ?array
    {
        if ($this->etapaAtual >= $this->totalEtapas) {
            return null;
        }

        return $this->obterMotivoBloqueioEtapa($this->etapaAtual + 1);
    }

    #[Computed]
    public function totalEtapasVisiveis(): int
    {
        if (!$this->temVagasDisponiveis && !empty($this->data_nascimento) && !empty($this->estado)) {
            return 1;
        }

        if ($this->isPreview || $this->isAssistido || !$this->cicloAtivoId) {
            return max(1, $this->totalEtapas);
        }

        $estado = $this->estadoFasesCiclo();
        if (!$estado['possui_fases']) {
            return max(1, $this->totalEtapas);
        }

        $maxLiberada = !empty($estado['paginas_liberadas']) ? max($estado['paginas_liberadas']) : 1;

        return max(1, max($this->etapaAtual, $maxLiberada));
    }

    public function updatedEtapaAtual($valor): void
    {
        $etapaInt = (int) $valor;
        if ($this->isPreview || $this->isAssistido || in_array($etapaInt, [99, 100], true)) {
            return;
        }

        if ($this->etapaEstaBloqueadaPorFase($etapaInt)) {
            $estado = $this->estadoFasesCiclo();
            $this->etapaAtual = $estado['paginas_liberadas'][0] ?? 1;
        }
    }

    public function restaurarRascunhoLocal(array $dados)
    {
        if ($this->isPreview || !$this->inscricoesAbertas || in_array($this->etapaAtual, [99, 100])) {
            return;
        }

        // Se o candidato acabou de abrir via Link de Retomada oficial (E-mail/WhatsApp),
        // os dados do banco têm prioridade absoluta e não podem ser sobrescritos pelo localStorage antigo.
        if ($this->veioPorLinkRetomada && $this->inscricaoId) {
            return;
        }

        // Validação criptográfica contra adulteração de ID no localStorage (Anti-IDOR)
        $idValidadoToken = $this->extrairIdDeResumeToken($dados['resumeToken'] ?? null);

        if (!$this->isTeste && $idValidadoToken) {
            $inscBanco = InscricaoModel::where('id', $idValidadoToken)
                ->where('ciclo_id', $this->cicloAtivoId)
                ->first();

            if ($inscBanco && in_array((int) $inscBanco->etapa_atual, [99, 100])) {
                $this->dispatch('limpar-storage-inscricao');
                return;
            }
            if ($inscBanco) {
                // Carrega primeiro a base oficial do banco e mescla o progresso local
                $this->carregarModeloInscricao($inscBanco);
            }
        }

        $camposFixos = [
            'nome', 'possui_nome_social', 'nome_social', 'cpf', 'email', 'celular',
            'data_nascimento', 'possui_deficiencia', 'natureza_deficiencia',
            'cep', 'logradouro', 'numero', 'bairro', 'cidade', 'estado', 'complemento', 'regiao',
            'deseja_informar', 'unidade_interesse', 'curso_interesse', 'turno_interesse',
            'autorizacao_uso_infos'
        ];

        foreach ($camposFixos as $campo) {
            if (isset($dados[$campo]) && $dados[$campo] !== '' && $dados[$campo] !== null) {
                if ($campo === 'email' && !empty($this->emailOriginal) && str_contains((string) $dados[$campo], '*')) continue;
                if ($campo === 'celular' && !empty($this->celularOriginal) && str_contains((string) $dados[$campo], '*')) continue;
                $this->{$campo} = $dados[$campo];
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
            $etapaAlvo = max((int) $this->etapaAtual, (int) $dados['etapaAtual']);
            if (!$this->etapaEstaBloqueadaPorFase($etapaAlvo)) {
                $this->etapaAtual = $etapaAlvo;
            }
        }

        if ($this->estado && $this->data_nascimento) {
            $unidadeSalva = $dados['unidade'] ?? $this->unidade;
            $cursoSalvo   = $dados['curso'] ?? $this->curso;
            $turnoSalvo   = $dados['turno'] ?? $this->turno;

            $this->atualizarDisponibilidade();

            if ($unidadeSalva && isset($this->unidadesDisponiveis[$unidadeSalva])) {
                $this->unidade = $unidadeSalva;
                $this->updatedUnidade($unidadeSalva);
            }
            if ($cursoSalvo && isset($this->cursosDisponiveis[$cursoSalvo])) {
                $this->curso = $cursoSalvo;
                $this->updatedCurso($cursoSalvo);
            }
            if ($turnoSalvo && isset($this->turnosDisponiveis[$turnoSalvo])) {
                $this->turno = $turnoSalvo;
            }
        }

        $this->salvarRascunhoSilencioso();
    }

    protected function etapaEstaBloqueadaPorFase(int $numeroEtapa): bool
    {
        return $this->obterMotivoBloqueioEtapa($numeroEtapa) !== null;
    }

    public function salvarRascunhoSilencioso()
    {
        if ($this->isPreview || $this->isTeste || !$this->cicloAtivoId || in_array($this->etapaAtual, [99, 100])) {
            return;
        }

        $temRespostas = !empty(array_filter($this->respostas, fn($v) => !empty($v)));
        if (empty($this->nome) && empty($this->cpf) && empty($this->email) && !$temRespostas) {
            return;
        }

        // Proteção extra: impede criar um rascunho duplicado se o CPF já pertence a outra inscrição no ciclo
        $cpfLimpo = preg_replace('/[^0-9]/', '', (string) $this->cpf);
        if (!$this->inscricaoId && strlen($cpfLimpo) === 11) {
            $existentePorCpf = InscricaoModel::where('ciclo_id', $this->cicloAtivoId)
                ->where(fn($q) => $q->where('cpf', $this->cpf)->orWhere('cpf', $cpfLimpo))
                ->first();

            if ($existentePorCpf) {
                if (!empty($this->data_nascimento) && $existentePorCpf->data_nascimento && $existentePorCpf->data_nascimento->format('Y-m-d') === $this->data_nascimento) {
                    $this->carregarModeloInscricao($existentePorCpf);
                } else {
                    return; // Aguarda a confirmação da data de nascimento para não sobrescrever outro candidato
                }
            }
        }

        $emailParaSalvar = (!$this->editarEmail && $this->emailOriginal && str_contains((string) $this->email, '*')) ? $this->emailOriginal : $this->email;
        $celularParaSalvar = (!$this->editarCelular && $this->celularOriginal && str_contains((string) $this->celular, '*')) ? $this->celularOriginal : $this->celular;

        $statusIncompletoId = Cache::remember('status_inscricao_incompleta_id', 3600, function () {
            return \App\Models\StatusInscricao::where('nome', 'Inscrição Incompleta')->value('id') ?? 1;
        });

        $dados = [
            'ciclo_id' => $this->cicloAtivoId,
            'etapa_atual' => $this->etapaAtual,
            'nome' => $this->nome ?: 'Candidato em Preenchimento',
            'possui_nome_social' => $this->possui_nome_social ?? 'nao',
            'nome_social' => ($this->possui_nome_social ?? 'nao') === 'sim' ? ($this->nome_social ?: null) : null,
            'cpf' => $this->cpf,
            'email' => $this->emailOriginal ? $emailParaSalvar : $this->email,
            'celular' => $this->celularOriginal ? $celularParaSalvar : $this->celular,
            'data_nascimento' => $this->data_nascimento ?: null,
            'cep' => $this->cep,
            'logradouro' => $this->logradouro,
            'numero' => $this->numero,
            'complemento' => $this->complemento,
            'bairro' => $this->bairro,
            'cidade' => $this->cidade,
            'estado' => $this->estado,
            'regiao' => $this->regiao,
            'unidade_id' => $this->unidade ?: null,
            'turno_id' => $this->turno ?: null,
            'curso_id' => $this->curso ?: null,
            'possui_deficiencia' => $this->possui_deficiencia ?? 'nao',
            'natureza_deficiencia' => ($this->possui_deficiencia ?? 'nao') === 'sim' ? ($this->natureza_deficiencia ?: null) : null,
            'autorizacao_uso_infos' => $this->autorizacao_uso_infos ? 1 : 0,
            'dados_dinamicos' => $this->respostas,
            'slug' => Str::slug($this->nome ?: 'rascunho-' . uniqid()),
            'deseja_informar' => $this->deseja_informar ? 1 : 0,
            'unidade_interesse_id' => $this->unidade_interesse ?: null,
            'curso_interesse_id' => $this->curso_interesse ?: null,
            'turno_interesse_id' => $this->turno_interesse ?: null,
        ];

        if (!$this->inscricaoId) {
            $dados['status_inscricao_id'] = $statusIncompletoId;
            $dados['data_inscricao'] = now();
        }

        $inscricao = InscricaoModel::updateOrCreate(['id' => $this->inscricaoId], $dados);
        $this->inscricaoId = $inscricao->id;
        $this->resumeToken = $this->gerarResumeTokenSeguro($inscricao->id);
        $this->sincronizarContatoSuriEmBackground();
    }

    public function tentarRecuperarRascunho()
    {
        if ($this->isTeste || empty($this->cpf) || empty($this->data_nascimento)) {
            return;
        }

        $cpfLimpo = preg_replace('/[^0-9]/', '', (string) $this->cpf);
        
        if (strlen($cpfLimpo) === 11) {
            $inscricaoRetomada = InscricaoModel::with('statusInscricao')
                ->where(function($q) use ($cpfLimpo) {
                    $q->where('cpf', $this->cpf)->orWhere('cpf', $cpfLimpo);
                })
                ->whereDate('data_nascimento', $this->data_nascimento)
                ->where('ciclo_id', $this->cicloAtivoId)
                ->first();

            if ($inscricaoRetomada) {
                if (in_array((int) $inscricaoRetomada->etapa_atual, [99, 100])) {
                    $this->addError('cpf', 'Esta inscrição já está finalizada ou em lista de espera.');
                    return;
                }
                
                $this->carregarModeloInscricao($inscricaoRetomada);
                $this->dispatch('sucesso', msg: 'Inscrição recuperada com sucesso! Você foi direcionado para onde parou.');
            }
        }
    }

    private function carregarModeloInscricao(InscricaoModel $inscricaoRetomada)
    {
        $this->inscricaoId = $inscricaoRetomada->id;
        $this->resumeToken = $this->gerarResumeTokenSeguro($inscricaoRetomada->id);

        $etapaBanco = (int) ($inscricaoRetomada->etapa_atual ?? 1);
        if (!in_array($etapaBanco, [99, 100], true)) {
            if ($this->etapaEstaBloqueadaPorFase($etapaBanco)) {
                $this->faseAtualConcluidaAguardando = true;
            }
            while ($etapaBanco > 1 && $this->etapaEstaBloqueadaPorFase($etapaBanco)) {
                $etapaBanco--;
            }
        }
        $this->etapaAtual = max(1, $etapaBanco);
        
        if (in_array((int)$inscricaoRetomada->etapa_atual, [99, 100])) {
            $this->etapaAtual = $inscricaoRetomada->etapa_atual; 
            return;
        }
        if ($this->isAssistido && in_array((int)$inscricaoRetomada->etapa_atual, [99, 100])) {
            $this->etapaAtual = 1;
        }

        $this->nome = $inscricaoRetomada->nome !== 'Candidato em Preenchimento' ? $inscricaoRetomada->nome : $this->nome;
        $this->cpf = $inscricaoRetomada->cpf ?: $this->cpf;
        
        $this->emailOriginal = $inscricaoRetomada->email;
        $this->celularOriginal = $inscricaoRetomada->celular;
        $this->email = $this->ofuscarEmail($inscricaoRetomada->email);
        $this->celular = $this->ofuscarTelefone($inscricaoRetomada->celular);
        $this->editarEmail = false;
        $this->editarCelular = false;

        $this->data_nascimento = $inscricaoRetomada->data_nascimento ? $inscricaoRetomada->data_nascimento->format('Y-m-d') : $this->data_nascimento;
        $this->cep = $inscricaoRetomada->cep ?: $this->cep;
        $this->logradouro = $inscricaoRetomada->logradouro ?: $this->logradouro;
        $this->bairro = $inscricaoRetomada->bairro ?: $this->bairro;
        $this->cidade = $inscricaoRetomada->cidade ?: $this->cidade;
        $this->estado = $inscricaoRetomada->estado ?: $this->estado;
        $this->regiao = $inscricaoRetomada->regiao ?: $this->regiao;
        $this->numero = $inscricaoRetomada->numero ?: $this->numero;
        $this->complemento = $inscricaoRetomada->complemento ?: $this->complemento;
        
        $this->possui_nome_social = $inscricaoRetomada->possui_nome_social ?? 'nao';
        $this->nome_social = $inscricaoRetomada->nome_social;
        $this->possui_deficiencia = $inscricaoRetomada->possui_deficiencia ?? 'nao';
        $this->natureza_deficiencia = $inscricaoRetomada->natureza_deficiencia;
        $this->autorizacao_uso_infos = (bool) $inscricaoRetomada->autorizacao_uso_infos;

        $this->unidade = $inscricaoRetomada->unidade_id;
        $this->curso = $inscricaoRetomada->curso_id;
        $this->turno = $inscricaoRetomada->turno_id;

        $this->deseja_informar = (bool) $inscricaoRetomada->deseja_informar;
        $this->unidade_interesse = $inscricaoRetomada->unidade_interesse_id ?: null;
        $this->curso_interesse = $inscricaoRetomada->curso_interesse_id;
        $this->turno_interesse = $inscricaoRetomada->turno_interesse_id;

        $dadosAntigos = is_string($inscricaoRetomada->dados_dinamicos) ? json_decode($inscricaoRetomada->dados_dinamicos, true) : $inscricaoRetomada->dados_dinamicos;
        if (is_array($dadosAntigos)) {
            foreach ($dadosAntigos as $chave => $valor) {
                if ($valor !== '' && $valor !== null) {
                    $this->respostas[$chave] = $valor;
                }
            }
        }

        $this->restaurarDeDadosSalvos();
    }

    private function getOfertasValidas(): ?array
    {
        if (!$this->use_vacancy_limit) return null;

        $ofertas = \App\Models\OfertaVaga::where('ciclo_id', $this->cicloAtivoId)->get();

        $ocupadas = InscricaoModel::selectRaw('curso_id, unidade_id, turno_id, count(*) as total')
            ->where('ciclo_id', $this->cicloAtivoId)
            ->whereHas('statusInscricao', function($q) {
                $q->whereIn('nome', ['Aprovado', 'aprovado', 'Selecionado', 'selecionado', 'Matriculado']);
            })
            ->groupBy('curso_id', 'unidade_id', 'turno_id')
            ->get()
            ->keyBy(function($item) {
                return "{$item->unidade_id}-{$item->curso_id}-{$item->turno_id}";
            });

        $validas = [];
        foreach ($ofertas as $oferta) {
            $key = "{$oferta->unidade_id}-{$oferta->curso_id}-{$oferta->turno_id}";
            $qtdOcupada = isset($ocupadas[$key]) ? $ocupadas[$key]->total : 0;
            
            if ($oferta->vagas > $qtdOcupada) {
                $validas[$key] = true;
            }
        }
        return $validas;
    }

    private function ofuscarEmail(?string $email): string
    {
        if (!$email) return '';
        $parts = explode('@', $email);
        if (count($parts) !== 2) return $email;
        $name = $parts[0];
        $domain = $parts[1];
        if (strlen($name) <= 2) return $name . '@' . $domain;
        return substr($name, 0, 2) . str_repeat('*', max(strlen($name) - 2, 2)) . '@' . $domain;
    }

    private function ofuscarTelefone(?string $telefone): string
    {
        if (!$telefone) return '';
        if (strlen($telefone) >= 14) {
            return substr($telefone, 0, 7) . '****-' . substr($telefone, -4);
        }
        return $telefone;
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

    protected function mensagensValidacao(): array
    {
        return [
            'nome.required'                    => 'O nome completo é obrigatório.',
            'nome.min'                         => 'Informe o seu nome completo.',
            'nome_social.required_if'          => 'Informe o seu nome social.',
            'cpf.required'                     => 'O CPF é obrigatório.',
            'cpf.unique'                       => 'Já existe uma inscrição com este CPF neste processo seletivo.',
            'data_nascimento.required'         => 'A data de nascimento é obrigatória.',
            'data_nascimento.date'             => 'Informe uma data de nascimento válida.',
            'celular.required'                 => 'O número de celular / telefone é obrigatório.',
            'celular.min'                      => 'Informe um número de telefone válido com DDD.',
            'email.required'                   => 'O campo e-mail é obrigatório.',
            'email.email'                      => 'Informe um endereço de e-mail válido.',
            'possui_deficiencia.required'      => 'Informe se possui deficiência.',
            'natureza_deficiencia.required_if' => 'Selecione a natureza da deficiência.',
            'cep.required'                     => 'O CEP é obrigatório.',
            'cep.min'                          => 'Informe um CEP válido com 8 dígitos.',
            'unidade.required'                 => 'Selecione a unidade.',
            'curso.required'                   => 'Selecione o curso.',
            'turno.required'                   => 'Selecione o turno.',
            'curso_interesse.required'         => 'Selecione o curso de interesse.',
            'turno_interesse.required'         => 'Selecione o turno de interesse.',
            'autorizacao_uso_infos.accepted'   => 'Você precisa aceitar os termos para finalizar.',
            'respostas.*.required'             => 'Este campo é obrigatório.',
            'respostas.*.email'                => 'Informe um e-mail válido.',
            'respostas.*.numeric'              => 'Este campo aceita apenas números.',
            'uploads.*.required'               => 'O envio de arquivo é obrigatório.',
            'uploads.*.max'                    => 'O arquivo excede o tamanho máximo permitido.',
            'uploads.*.mimes'                  => 'Formato de arquivo não suportado.',
            'uploads.*.*.max'                  => 'Um dos arquivos excede o tamanho máximo permitido.',
            'uploads.*.*.mimes'                => 'Um dos arquivos possui formato não suportado.',
        ];
    }

    protected function regrasPorEtapa($etapa)
    {
        $regras = [];
        if ((int) $etapa === (int) $this->etapaCamposFixos && $this->exibirSelecaoCursoFixo) {
            if ($this->temVagasDisponiveis && $this->estado && ($this->data_nascimento < date('Y-m-d'))) {
                $regras['unidade'] = 'required';
                $regras['turno'] = 'required';
                $regras['curso'] = 'required';
            } elseif ($this->deseja_informar && !$this->temVagasDisponiveis) {
                $regras['curso_interesse'] = 'required';
                $regras['turno_interesse'] = 'required';
            }
        }

        if ((int) $etapa === (int) $this->totalEtapas) {
            $regras['autorizacao_uso_infos'] = 'accepted';
        }

        if ($this->camposDinamicos) {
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
                    $cfg = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
                    $linhas = $cfg['linhas'] ?? [];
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
                    $cfg = is_string($campo->configuracoes) ? json_decode($campo->configuracoes, true) : ($campo->configuracoes ?? []);
                    $aceitaMultiplos = !empty($cfg['aceita_multiplos']);
                    $maxKb = ((int)($cfg['max_size_mb'] ?? 10)) * 1024;
                    $exts = !empty($cfg['extensoes_permitidas']) ? str_replace(' ', '', $cfg['extensoes_permitidas']) : null;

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
                    $redes = $cfgSocial['redes_permitidas'] ?? [];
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
                        $ruleStr[] = Rule::unique('inscricoes', 'dados_dinamicos->' . $campo->name)
                            ->where('ciclo_id', $this->cicloAtivoId)
                            ->ignore($this->inscricaoId);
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
                        $ruleStr[] = Rule::unique('inscricoes', 'dados_dinamicos->' . $campo->name)
                            ->where('ciclo_id', $this->cicloAtivoId)
                            ->ignore($this->inscricaoId);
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
                if ($campo->tamanho_min !== null) $ruleStr[] = 'min:'.$campo->tamanho_min;
                if ($campo->tamanho_max !== null) $ruleStr[] = 'max:'.$campo->tamanho_max;

                if (!empty($campo->regras_validacao)) {
                    $ruleStr = array_merge($ruleStr, explode('|', $campo->regras_validacao));
                }
                
                if (!empty($ruleStr)) {
                    $regras['respostas.' . $campo->name] = $ruleStr;
                }
            }
        }
        return $regras;
    }

    public function updated($propertyName)
    {
        if (in_array($propertyName, ['cpf', 'data_nascimento'])) {
            $this->tentarRecuperarRascunho();
        }

        if (str_starts_with($propertyName, 'uploads.')) {
            $regras = $this->regrasPorEtapa($this->etapaAtual);
            if (array_key_exists($propertyName, $regras) || array_key_exists($propertyName . '.*', $regras)) {
                $this->validateOnly($propertyName, $regras, $this->mensagensValidacao());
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

            }

        if (in_array($propertyName, ['abandono_opcao', 'abandono_observacao'], true)) {
            return;
        }

        $this->limparRespostasCondicionaisInativas();
        $this->salvarRascunhoSilencioso();

        $regrasFinais = array_merge($this->rules(), $this->regrasPorEtapa($this->etapaAtual));
        if (array_key_exists($propertyName, $regrasFinais)) {
            $this->validateOnly($propertyName, $regrasFinais, $this->mensagensValidacao());
        }
    }

    public function avancarEtapa()
    {
        if ($this->isPreview) {
            if ($this->etapaAtual < $this->totalEtapas) {
                $this->etapaAtual++;
            }
            return;
        }

        if ($this->bloqueioFaseAtual) {
            $this->dispatch('erro', msg: 'Esta fase encontra-se indisponível para preenchimento no momento.');
            return;
        }

        if ($this->bloqueioFaseSeguinte) {
            $this->salvarRascunhoSilencioso();
            $bloqueio = $this->bloqueioFaseSeguinte;

            $msgBloqueio = match ($bloqueio['tipo'] ?? 'nao_liberada') {
                'futura'    => "A próxima fase ({$bloqueio['nome']}) só será liberada em {$bloqueio['data_liberacao']}. O seu progresso até aqui está guardado!",
                'encerrada' => "O prazo da fase seguinte ({$bloqueio['nome']}) já foi encerrado. O seu progresso até aqui está guardado.",
                default     => 'As próximas etapas deste formulário ainda não foram liberadas. O seu progresso até aqui está guardado!',
            };

            $this->dispatch('erro', msg: $msgBloqueio);
            return;
        }

        $this->limparRespostasCondicionaisInativas();
        $regrasFinais = array_merge($this->rules(), $this->regrasPorEtapa($this->etapaAtual));
        
        $this->validate($regrasFinais, $this->mensagensValidacao());

        foreach ($this->camposDinamicos->where('etapa', $this->etapaAtual)->where('tipo', 'file') as $campoFile) {
            if (isset($this->uploads[$campoFile->name]) && !empty($this->uploads[$campoFile->name])) {
                $cfg = is_string($campoFile->configuracoes) ? json_decode($campoFile->configuracoes, true) : ($campoFile->configuracoes ?? []);
                $aceitaMultiplos = !empty($cfg['aceita_multiplos']);

                if ($aceitaMultiplos && is_array($this->uploads[$campoFile->name])) {
                    $caminhos = is_array($this->respostas[$campoFile->name] ?? null) ? $this->respostas[$campoFile->name] : [];
                    foreach ($this->uploads[$campoFile->name] as $arquivo) {
                        if ($arquivo) {
                            $caminhos[] = $arquivo->store('inscricoes/documentos', 'public');
                        }
                    }
                    $this->respostas[$campoFile->name] = $caminhos;
                } else {
                    $this->respostas[$campoFile->name] = $this->uploads[$campoFile->name]->store('inscricoes/documentos', 'public');
                }

                unset($this->uploads[$campoFile->name]);
            }
        }

        if ($this->laudo_pcd_upload && !$this->isPreview) {
            $this->respostas['laudo_pcd'] = $this->laudo_pcd_upload->store('inscricoes/laudos_pcd', 'public');
            $this->laudo_pcd_upload = null;
        }

        if ((int) $this->etapaAtual === (int) $this->etapaCamposFixos && $this->exibirSelecaoCursoFixo && $this->temVagasDisponiveis && $this->use_vacancy_limit) {            
            $ofertasValidas = $this->getOfertasValidas();
            if ($ofertasValidas !== null && $this->unidade && $this->curso && $this->turno) {
                $key = "{$this->unidade}-{$this->curso}-{$this->turno}";
                if (!isset($ofertasValidas[$key])) {
                    $this->addError('curso', 'As vagas para esta opção acabaram de se esgotar! Por favor, escolha outro curso, turno ou unidade.');
                    $this->addError('turno', 'Vagas esgotadas.');
                    $this->atualizarDisponibilidade(); 
                    return; 
                }
            }
        }

        if ((int) $this->etapaAtual === (int) $this->etapaCamposFixos && $this->exibirSelecaoCursoFixo) {
            if (!$this->temVagasDisponiveis && ($this->data_nascimento < date('Y-m-d')) && $this->estado) {
                $this->salvarProgresso('Lead'); 
                $this->etapaAtual = 100; 

                if (!$this->isTeste) {
                    $inscricaoDB = InscricaoModel::find($this->inscricaoId);
                    if ($inscricaoDB) {
                        $inscricaoDB->update([
                            'etapa_atual' => 100,
                            'data_inscricao' => now()
                        ]);
                    }
                }

                $this->dispatch('limpar-storage-inscricao');
                $this->dispatch('inscricao-concluida'); 
                return;
            }
        }

        $this->faseAtualConcluidaAguardando = false;
        $this->salvarProgresso();

        if ($this->etapaAtual < $this->totalEtapas) {
            $this->etapaAtual++;
            if (!$this->isTeste && $this->inscricaoId) {
                InscricaoModel::where('id', $this->inscricaoId)->update(['etapa_atual' => $this->etapaAtual]);
            }
        } else {
            if (!$this->isTeste) {
                $inscricaoDB = InscricaoModel::with('ciclo')->find($this->inscricaoId);
                if ($inscricaoDB) {
                    $dadosExtrasFinalizacao = [];
                    $deveLiberarAcesso = (bool) ($inscricaoDB->ciclo?->liberar_acesso_estudante ?? false);

                    if ($deveLiberarAcesso) {
                        $resAcesso = \App\Modules\Student\Services\StudentAccessService::garantirAcesso(
                            $inscricaoDB,
                            marcarMatriculado: false,
                            dispararNotificacao: true
                        );

                        if ($resAcesso['ok']) {
                            $dadosExtrasFinalizacao['senha_provisoria'] = $resAcesso['senha_provisoria'] ?? '';
                            $dadosExtrasFinalizacao['link_login']       = route('login');
                        }
                    }

                    $inscricaoDB->etapa_atual = 99;
                    $inscricaoDB->save();

                    \App\Modules\Comunicacao\Services\AutomacaoService::disparar('inscricao.finalizada', $inscricaoDB, $dadosExtrasFinalizacao);
                }
            }

            $this->etapaAtual = 99; 
            $this->atualizarRankingInstantaneo();
            $this->dispatch('limpar-storage-inscricao');
            $this->dispatch('inscricao-concluida');
        }
    }

    public function concluirFaseAtualEAguardar(): void
    {
        if ($this->isPreview) return;

        if ($this->bloqueioFaseAtual) {
            $this->dispatch('erro', msg: 'Esta fase encontra-se indisponível para preenchimento no momento.');
            return;
        }

        $this->limparRespostasCondicionaisInativas();
        $regrasFinais = array_merge($this->rules(), $this->regrasPorEtapa($this->etapaAtual));
        $this->validate($regrasFinais, $this->mensagensValidacao());

        foreach ($this->camposDinamicos->where('etapa', $this->etapaAtual)->where('tipo', 'file') as $campoFile) {
            if (isset($this->uploads[$campoFile->name]) && !empty($this->uploads[$campoFile->name])) {
                $cfg = is_string($campoFile->configuracoes) ? json_decode($campoFile->configuracoes, true) : ($campoFile->configuracoes ?? []);
                $aceitaMultiplos = !empty($cfg['aceita_multiplos']);

                if ($aceitaMultiplos && is_array($this->uploads[$campoFile->name])) {
                    $caminhos = is_array($this->respostas[$campoFile->name] ?? null) ? $this->respostas[$campoFile->name] : [];
                    foreach ($this->uploads[$campoFile->name] as $arquivo) {
                        if ($arquivo) {
                            $caminhos[] = $arquivo->store('inscricoes/documentos', 'public');
                        }
                    }
                    $this->respostas[$campoFile->name] = $caminhos;
                } else {
                    $this->respostas[$campoFile->name] = $this->uploads[$campoFile->name]->store('inscricoes/documentos', 'public');
                }
                unset($this->uploads[$campoFile->name]);
            }
        }

        if ($this->laudo_pcd_upload && !$this->isPreview) {
            $this->respostas['laudo_pcd'] = $this->laudo_pcd_upload->store('inscricoes/laudos_pcd', 'public');
            $this->laudo_pcd_upload = null;
        }

        $this->salvarProgresso();

        // Grava no banco que o candidato já está pronto para a próxima etapa assim que a fase abrir
        if (!$this->isTeste && $this->inscricaoId) {
            $proximaEtapa = min($this->totalEtapas, $this->etapaAtual + 1);
            InscricaoModel::where('id', $this->inscricaoId)->update(['etapa_atual' => $proximaEtapa]);
            $this->resumeToken = $this->gerarResumeTokenSeguro($this->inscricaoId);

            $inscricaoFase = InscricaoModel::with('ciclo')->find($this->inscricaoId);
            if ($inscricaoFase) {
                $dadosExtrasFase = [
                    'link_retomada_url' => route('inscricao.retomar', ['token' => \Illuminate\Support\Facades\Crypt::encrypt($inscricaoFase->id)]),
                ];

                if ((bool) ($inscricaoFase->ciclo?->liberar_acesso_estudante ?? false)) {
                    $resAcesso = \App\Modules\Student\Services\StudentAccessService::garantirAcesso(
                        $inscricaoFase,
                        marcarMatriculado: false,
                        dispararNotificacao: true
                    );

                    if ($resAcesso['ok']) {
                        $dadosExtrasFase['senha_provisoria'] = $resAcesso['senha_provisoria'] ?? '';
                        $dadosExtrasFase['link_login']       = route('login');
                    }
                }

                \App\Modules\Comunicacao\Services\AutomacaoService::disparar(
                    'inscricao.finalizada',
                    $inscricaoFase,
                    $dadosExtrasFase
                );
            }
        }

        $this->faseAtualConcluidaAguardando = true;
        $this->dispatch('fase-concluida');
        $this->dispatch('sucesso', msg: 'Dados registrados com sucesso! Avisaremos assim que a próxima fase for liberada.');
    }

    public function revisarFaseAtual(): void
    {
        $this->faseAtualConcluidaAguardando = false;
    }

    protected function rules()
    {
        $regras = [];

        // 1. Nome Completo, CPF e Data de Nascimento são SEMPRE fixos e validados na Página 1
        if ((int) $this->etapaAtual === 1 && $this->exibirDadosPessoaisFixos) {
            $regrasCpf = [
                'required',
                function ($attribute, $value, $fail) {
                    $c = preg_replace('/\D/', '', (string) $value);
                    if (strlen($c) != 11 || preg_match("/^{$c[0]}{11}$/", $c)) return $fail('O CPF informado é inválido.');
                    for ($s = 10, $n = 0, $i = 0; $s >= 2; $n += $c[$i++] * $s--);
                    if ($c[9] != ((($n %= 11) < 2) ? 0 : 11 - $n)) return $fail('O CPF informado é inválido.');
                    for ($s = 11, $n = 0, $i = 0; $s >= 2; $n += $c[$i++] * $s--);
                    if ($c[10] != ((($n %= 11) < 2) ? 0 : 11 - $n)) return $fail('O CPF informado é inválido.');
                },
            ];

            if (!$this->isTeste) {
                $regrasCpf[] = Rule::unique('inscricoes', 'cpf')
                    ->where('ciclo_id', $this->cicloAtivoId)
                    ->ignore($this->inscricaoId);
            }

            $regras['nome'] = 'required|min:3';
            $regras['cpf'] = $regrasCpf;
            $regras['data_nascimento'] = 'required|date';
        }

        // 2. Os demais conjuntos de campos fixos são validados na página configurada em $this->etapaCamposFixos
        if ((int) $this->etapaAtual === (int) $this->etapaCamposFixos) {
            if ($this->exibirDadosPessoaisFixos) {
                $regras['possui_nome_social'] = 'required|in:sim,nao';
                $regras['nome_social'] = 'required_if:possui_nome_social,sim';

                $regras['celular'] = [
                    'required',
                    function ($attribute, $value, $fail) {
                        if (!$this->editarCelular && !empty($this->celularOriginal) && str_contains((string) $value, '*')) {
                            return;
                        }
                        $digitos = preg_replace('/\D/', '', (string) $value);
                        if (strlen($digitos) < 10) {
                            $fail('Informe um número de telefone válido com DDD.');
                        }
                    },
                ];

                $regras['email'] = [
                    'required',
                    function ($attribute, $value, $fail) {
                        if (!$this->editarEmail && !empty($this->emailOriginal) && str_contains((string) $value, '*')) {
                            return;
                        }
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $fail('Informe um endereço de e-mail válido.');
                        }
                    },
                ];

                $regras['possui_deficiencia'] = 'required|in:sim,nao';
                $regras['natureza_deficiencia'] = 'required_if:possui_deficiencia,sim';
                $regras['laudo_pcd_upload'] = 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240';
            }

            if ($this->exibirEnderecoFixo) {
                $regras['cep'] = 'required|min:8';
            }
        }

        return $regras;
    }

    private function atualizarRankingInstantaneo()
    {
        if (!$this->cicloAtivoId || $this->isTeste) return;

        \Illuminate\Support\Facades\DB::table('inscricoes')
            ->where('ciclo_id', $this->cicloAtivoId)
            ->where('etapa_atual', '!=', 99)
            ->whereNotNull('posicao_ranking_geral')
            ->update([
                'posicao_ranking' => null, 
                'posicao_ranking_geral' => null,
                'posicao_ranking_unidade' => null,
                'posicao_ranking_curso' => null,
            ]);

        $query = "
            WITH RankedData AS (
                SELECT id,
                    RANK() OVER (ORDER BY pontuacao_total DESC, created_at ASC) as rank_geral,
                    RANK() OVER (PARTITION BY unidade_id ORDER BY pontuacao_total DESC, created_at ASC) as rank_unidade,
                    RANK() OVER (PARTITION BY unidade_id, curso_id ORDER BY pontuacao_total DESC, created_at ASC) as rank_curso,
                    RANK() OVER (PARTITION BY unidade_id, curso_id, turno_id ORDER BY pontuacao_total DESC, created_at ASC) as rank_turma
                FROM inscricoes
                WHERE ciclo_id = :ciclo_id
                  AND deleted_at IS NULL
                  AND etapa_atual = 99
            )
            UPDATE inscricoes i
            SET posicao_ranking_geral = r.rank_geral,
                posicao_ranking_unidade = r.rank_unidade,
                posicao_ranking_curso = r.rank_curso,
                posicao_ranking = r.rank_turma
            FROM RankedData r
            WHERE i.id = r.id;
        ";

        \Illuminate\Support\Facades\DB::statement($query, ['ciclo_id' => $this->cicloAtivoId]);
    }

    private function salvarProgresso($statusForcado = null)
    {
        if ($this->isTeste) return;

        $dados = [
            'ciclo_id' => $this->cicloAtivoId,
            'etapa_atual' => $this->etapaAtual,
            'nome' => $this->nome,
            'possui_nome_social' => $this->possui_nome_social,
            'nome_social' => $this->nome_social,
            'cpf' => $this->cpf,
            'email' => $this->emailOriginal && !$this->editarEmail && str_contains($this->email, '*') ? $this->emailOriginal : $this->email,
            'celular' => $this->celularOriginal && !$this->editarCelular && str_contains($this->celular, '*') ? $this->celularOriginal : $this->celular,
            'data_nascimento' => $this->data_nascimento,
            'cep' => $this->cep,
            'logradouro' => $this->logradouro,
            'numero' => $this->numero,
            'complemento' => $this->complemento,
            'bairro' => $this->bairro,
            'cidade' => $this->cidade,
            'estado' => $this->estado,
            'regiao' => $this->regiao,
            'unidade_id' => $this->unidade ?: null,
            'turno_id' => $this->turno ?: null,
            'curso_id' => $this->curso ?: null,
            'possui_deficiencia' => $this->possui_deficiencia,
            'natureza_deficiencia' => $this->possui_deficiencia === 'sim' ? ($this->natureza_deficiencia ?: null) : null,
            'autorizacao_uso_infos' => $this->autorizacao_uso_infos ? 1 : 0,
            'dados_dinamicos' => $this->respostas, 
            'slug' => Str::slug($this->nome),
            'data_inscricao' => now(),
            'deseja_informar' => $this->deseja_informar ? 1 : 0,
            'unidade_interesse_id' => $this->unidade_interesse ?: null,
            'curso_interesse_id' => $this->curso_interesse ?: null,
            'turno_interesse_id' => $this->turno_interesse ?: null,
        ];

        if ($statusForcado) {
            $statusDb = \App\Models\StatusInscricao::where('nome', ucfirst($statusForcado))->first();
            $dados['status_inscricao_id'] = $statusDb ? $statusDb->id : 1;
        } elseif ($this->etapaAtual === $this->totalEtapas) {
            $ciclo = Ciclo::find($this->cicloAtivoId);
            $dados['status_inscricao_id'] = $ciclo ? $ciclo->getStatusInicialId() : 1;
        } else {
            $statusIncompletoId = Cache::remember('status_inscricao_incompleta_id', 3600, function () {
                return \App\Models\StatusInscricao::where('nome', 'Inscrição Incompleta')->value('id') ?? 1;
            });
            $dados['status_inscricao_id'] = $statusIncompletoId;
        }

        if ($this->etapaAtual === $this->totalEtapas || $statusForcado === 'Lead') {
            $pontuacao = $this->calcularPontuacaoAutomatica();
            $dados['pontuacao_total'] = $pontuacao['total'];
            $dados['pontuacao_detalhes'] = $pontuacao['detalhes']; 
        }

        $inscricao = InscricaoModel::updateOrCreate(['id' => $this->inscricaoId], $dados);
        
        if (!$this->inscricaoId) {
            $this->inscricaoId = $inscricao->id;
        }

        $this->sincronizarContatoSuriEmBackground();
    }

    public function restaurarDeDadosSalvos()
    {
        if ($this->estado && $this->data_nascimento) {
            $u = $this->unidade;
            $c = $this->curso;
            $t = $this->turno;
            $this->atualizarDisponibilidade();
            if ($u) {
                $this->unidade = $u;
                $this->updatedUnidade($u);
            }
            if ($c) {
                $this->curso = $c;
                $this->updatedCurso($c);
            }
            if ($t) {
                $this->turno = $t;
            }
        }
    }

    public function voltarEtapa()
    {
        if ($this->etapaAtual > 1) {
            $this->etapaAtual--;
        }
    }

    public function updatedDataNascimento()
    { 
        if (!$this->exibirSelecaoCursoFixo) {
            $this->temVagasDisponiveis = true;
            return;
        }

        if ($this->data_nascimento < date('Y-m-d')) {
            $this->atualizarDisponibilidade(); 
        } else {
            $this->dispatch('erro', msg: 'A data de nascimento precisa ser menor do que a data atual.');
        }
    }

    private function obterIdadesParaValidacao(): array
    {
        $nascimento = Carbon::parse($this->data_nascimento)->startOfDay();
        $idadeHoje = $nascimento->age;

        $ciclo = Ciclo::find($this->cicloAtivoId);
        $dataLimite = now();

        if ($ciclo) {
            $datasConsideradas = array_filter([
                $ciclo->data_fim,
                $ciclo->data_inicio_matricula,
                $ciclo->data_fim_matricula,
            ]);

            foreach ($datasConsideradas as $dt) {
                $carbonDt = Carbon::parse($dt);
                if ($carbonDt->gt($dataLimite)) {
                    $dataLimite = $carbonDt;
                }
            }
        }

        $idadeNoFimMatricula = $nascimento->diffInYears($dataLimite->endOfDay());

        return [
            'idade_hoje'        => (int) $idadeHoje,
            'idade_fim_periodo' => (int) max($idadeHoje, $idadeNoFimMatricula),
            'data_limite_fmt'   => $dataLimite->format('d/m/Y'),
        ];
    }

    private function ofertaCompativelComIdade($oferta, int $idadeHoje, int $idadeFimPeriodo, ?string &$motivoBloqueio = null): bool
    {
        $motivoBloqueio = null;

        if ($oferta->idade_min !== null && $idadeHoje < (int) $oferta->idade_min) {
            $motivoBloqueio = "Idade mínima exigida: {$oferta->idade_min} anos.";
            return false;
        }

        if ($oferta->idade_max !== null) {
            if ($idadeHoje > (int) $oferta->idade_max) {
                $motivoBloqueio = "Idade máxima permitida: {$oferta->idade_max} anos.";
                return false;
            }
            if ($idadeFimPeriodo > (int) $oferta->idade_max) {
                $motivoBloqueio = "O curso permite até {$oferta->idade_max} anos, mas você completará {$idadeFimPeriodo} anos durante o período de inscrição/matrícula.";
                return false;
            }
        }

        return true;
    }

    public function atualizarDisponibilidade()
    {
        if (!$this->exibirSelecaoCursoFixo) {
            $this->temVagasDisponiveis = true;
            return;
        }

        $this->unidadesDisponiveis    = [];
        $this->cursosDisponiveis      = [];
        $this->turnosDisponiveis      = [];
        $this->arvoreOfertas          = [];
        $this->cursosBarradosPorIdade = [];
        $this->sugestoesCursosIdade   = [];
        $this->unidade = null;
        $this->curso   = null;
        $this->turno   = null;
        $this->temVagasDisponiveis = false;

        if (!$this->estado || !$this->data_nascimento) {
            return;
        }

        $idades         = $this->obterIdadesParaValidacao();
        $idadeHoje      = $idades['idade_hoje'];
        $idadeFim       = $idades['idade_fim_periodo'];
        $ofertasValidas = $this->getOfertasValidas();

        $todasOfertasCiclo = \App\Models\OfertaVaga::with([
            'curso:id,nome,status,permite_estado_diferente',
            'unidade:id,nome,status,estado',
            'turno:id,nome',
        ])
            ->where('ciclo_id', $this->cicloAtivoId)
            ->get(['id', 'ciclo_id', 'unidade_id', 'curso_id', 'turno_id', 'vagas', 'idade_min', 'idade_max']);

        $unidadesDisponiveisList = [];
        $arvore                  = [];
        $sugestoes               = [];
        $barrados                = [];

        foreach ($todasOfertasCiclo as $oferta) {
            if (!$oferta->curso || !$oferta->unidade) continue;
            if (!in_array($oferta->curso->status, ['Ativo', 'ativo', '1', 1, true], true)) continue;
            if (!in_array($oferta->unidade->status, ['Ativa', 'ativa', '1', 1, true], true)) continue;

            $estadoUnidade = $oferta->unidade->estado ?: trim(explode('-', $oferta->unidade->nome)[0]);
            if (strtoupper($estadoUnidade) !== strtoupper($this->estado) && !$oferta->curso->permite_estado_diferente) {
                continue;
            }

            if ($this->use_vacancy_limit && $ofertasValidas !== null) {
                $key = "{$oferta->unidade_id}-{$oferta->curso_id}-{$oferta->turno_id}";
                if (!isset($ofertasValidas[$key])) continue;
            }

            $motivo = null;
            if ($this->ofertaCompativelComIdade($oferta, $idadeHoje, $idadeFim, $motivo)) {
                $uId = (string) $oferta->unidade_id;
                $cId = (string) $oferta->curso_id;
                $tId = (string) $oferta->turno_id;

                $unidadesDisponiveisList[$uId] = $oferta->unidade->nome;

                if (!isset($arvore[$uId])) {
                    $arvore[$uId] = [
                        'nome'   => $oferta->unidade->nome,
                        'cursos' => [],
                    ];
                }
                if (!isset($arvore[$uId]['cursos'][$cId])) {
                    $arvore[$uId]['cursos'][$cId] = [
                        'nome'   => $oferta->curso->nome,
                        'turnos' => [],
                    ];
                }
                if ($oferta->turno) {
                    $arvore[$uId]['cursos'][$cId]['turnos'][$tId] = $oferta->turno->nome;
                }

                $sugestoes["{$uId}-{$cId}"] = [
                    'unidade_id'   => $oferta->unidade_id,
                    'unidade_nome' => $oferta->unidade->nome,
                    'curso_id'     => $oferta->curso_id,
                    'curso_nome'   => $oferta->curso->nome,
                    'faixa'        => ($oferta->idade_min ?? 0) . ' a ' . ($oferta->idade_max ?? '99') . ' anos',
                ];
            } else {
                if ($idadeHoje <= ($oferta->idade_max ?? 999) && $idadeFim > ($oferta->idade_max ?? 999)) {
                    $barrados["{$oferta->unidade_id}-{$oferta->curso_id}"] = [
                        'unidade_nome' => $oferta->unidade->nome,
                        'curso_nome'   => $oferta->curso->nome,
                        'idade_max'    => $oferta->idade_max,
                        'idade_futura' => $idadeFim,
                        'data_limite'  => $idades['data_limite_fmt'],
                    ];
                }
            }
        }

        $this->cursosBarradosPorIdade = array_values($barrados);
        $this->sugestoesCursosIdade   = array_values($sugestoes);
        $this->arvoreOfertas          = $arvore;

        if (!empty($unidadesDisponiveisList)) {
            $this->temVagasDisponiveis = true;
            asort($unidadesDisponiveisList);
            $this->unidadesDisponiveis = $unidadesDisponiveisList;

            if (count($this->unidadesDisponiveis) === 1) {
                $this->unidade = (string) array_key_first($this->unidadesDisponiveis);
                $this->updatedUnidade($this->unidade);
            }
        } else {
            $this->temVagasDisponiveis = false;
        }
    }

    public function selecionarSugestaoCurso(int $unidadeId, int $cursoId)
    {
        $uKey = (string) $unidadeId;
        $cKey = (string) $cursoId;

        if (isset($this->arvoreOfertas[$uKey])) {
            $this->unidade = $uKey;
            $this->updatedUnidade($uKey);
            if (isset($this->cursosDisponiveis[$cKey])) {
                $this->curso = $cKey;
                $this->updatedCurso($cKey);
            }
        }
    }

    public function updatedUnidade($unidadeId)
    {
        $this->cursosDisponiveis = [];
        $this->turnosDisponiveis = [];

        $uKey = (string) $unidadeId;
        if ($uKey === '' || empty($this->arvoreOfertas[$uKey]['cursos'])) {
            $this->curso = null;
            $this->turno = null;
            return;
        }

        $turnosPossiveisNaUnidade = [];
        foreach ($this->arvoreOfertas[$uKey]['cursos'] as $cId => $cDados) {
            $this->cursosDisponiveis[(string) $cId] = $cDados['nome'];
            foreach (($cDados['turnos'] ?? []) as $tId => $tNome) {
                $turnosPossiveisNaUnidade[(string) $tId] = true;
            }
        }
        asort($this->cursosDisponiveis);

        $cursoAtual = (string) ($this->curso ?? '');
        if ($cursoAtual !== '' && isset($this->cursosDisponiveis[$cursoAtual])) {
            $this->updatedCurso($cursoAtual);
            return;
        }

        $this->curso = null;

        $turnoAtual = (string) ($this->turno ?? '');
        if ($turnoAtual !== '' && !isset($turnosPossiveisNaUnidade[$turnoAtual])) {
            $this->turno = null;
        }

        if (count($this->cursosDisponiveis) === 1) {
            $this->curso = (string) array_key_first($this->cursosDisponiveis);
            $this->updatedCurso($this->curso);
        }
    }

    public function updatedCurso($cursoId)
    {
        $this->turnosDisponiveis = [];

        $uKey = (string) ($this->unidade ?? '');
        $cKey = (string) $cursoId;
        if ($uKey === '' || $cKey === '' || empty($this->arvoreOfertas[$uKey]['cursos'][$cKey]['turnos'])) {
            if ($cKey === '') {
                $this->turno = null;
            }
            return;
        }

        $this->turnosDisponiveis = $this->arvoreOfertas[$uKey]['cursos'][$cKey]['turnos'];
        asort($this->turnosDisponiveis);

        $turnoAtual = (string) ($this->turno ?? '');
        if ($turnoAtual !== '' && isset($this->turnosDisponiveis[$turnoAtual])) {
            return;
        }

        $this->turno = null;

        if (count($this->turnosDisponiveis) === 1) {
            $this->turno = (string) array_key_first($this->turnosDisponiveis);
        }
    }

    private function calcularPontuacaoAutomatica(): array 
    {
        $scoreBase = 0;
        $scoreBonus = 0;
        $acertosPadrao = 0;
        $detalhes = ['auditoria_detalhada' => []];
        
        $ciclo = Ciclo::find($this->cicloAtivoId);
        $regras = $ciclo ? $ciclo->regras_pontuacao : [];

        if (is_string($regras)) $regras = json_decode($regras, true) ?? [];
        if (empty($regras) || !is_array($regras)) return ['total' => 0, 'detalhes' => null];

        $formatarCondicao = function($operador, $valor) {
            $valores = array_map('trim', explode(',', (string)$valor));
            switch ($operador) {
                case '=': return "Igual a '{$valor}'";
                case '!=': return "Diferente de '{$valor}'";
                case '>=': return "Maior ou igual a {$valor}";
                case '<=': return "Menor ou igual a {$valor}";
                case '>': return "Maior que {$valor}";
                case '<': return "Menor que {$valor}";
                case 'between': 
                    $v1 = $valores[0] ?? '';
                    $v2 = $valores[1] ?? '';
                    return "Entre {$v1} e {$v2}";
                case 'in': 
                    return "Dentre as opções (" . implode(' ou ', $valores) . ")";
                default: return "{$operador} {$valor}";
            }
        };

        $obterResposta = function($campo) {
            if ($campo === 'idade' && !empty($this->data_nascimento)) return Carbon::parse($this->data_nascimento)->age . ' anos';
            if ($campo === 'curso_id') return $this->cursosDisponiveis[$this->curso] ?? Curso::find($this->curso)?->nome ?? 'Curso não informado';
            if ($campo === 'turno_id') return $this->turnosDisponiveis[$this->turno] ?? \App\Modules\Turno\Domain\Models\Turno::find($this->turno)?->nome ?? 'Turno não informado';
            if ($campo === 'unidade_id') return $this->unidadesDisponiveis[$this->unidade] ?? \App\Modules\Unidade\Domain\Models\Unidade::find($this->unidade)?->nome ?? 'Unidade não informada';
            if ($campo === 'estado') return $this->estado ?? 'Estado não informado';
            if ($campo === 'cidade') return $this->cidade ?? 'Cidade não informada';
            if ($campo === 'possui_deficiencia') return ucfirst($this->possui_deficiencia) ?? 'Não informada';
            
            if (isset($this->respostas[$campo])) {
                return is_array($this->respostas[$campo]) ? implode(', ', $this->respostas[$campo]) : $this->respostas[$campo];
            }
            return '';
        };

        $avaliarCondicao = function($regra) {
            if (($regra['escopo'] ?? 'especifico') === 'todos' && ($regra['tipo_regra'] ?? 'padrao') !== 'padrao') return true; 

            $campo = trim($regra['campo'] ?? '');
            $operador = trim($regra['operador'] ?? '=');
            $valorResposta = null;

            if ($campo === 'idade' && !empty($this->data_nascimento)) {
                $valorResposta = Carbon::parse($this->data_nascimento)->age;
            } elseif ($campo === 'curso_id') {
                $valorResposta = $this->curso;
            } elseif ($campo === 'turno_id') {
                $valorResposta = $this->turno;
            } elseif ($campo === 'unidade_id') {
                $valorResposta = $this->unidade;
            } elseif (property_exists($this, $campo)) {
                $valorResposta = $this->$campo;
            } elseif (isset($this->respostas[$campo])) {
                $valorResposta = $this->respostas[$campo];
            }

            if ($valorResposta === null || $valorResposta === '') return false;

            $valorAlvoStr = trim((string)($regra['valor'] ?? ''));
            $valoresEsperados = in_array($operador, ['between', 'in']) ? array_map('trim', explode(',', $valorAlvoStr)) : [$valorAlvoStr];
            $valorAlvo = $valoresEsperados[0] ?? null;

            switch ($operador) {
                case '=': return ($this->normalizarTextoComparacao($valorResposta) === $this->normalizarTextoComparacao($valorAlvo));
                case '!=': return ($this->normalizarTextoComparacao($valorResposta) !== $this->normalizarTextoComparacao($valorAlvo));
                case '>=': return ((float)$valorResposta >= (float)$valorAlvo);
                case '<=': return ((float)$valorResposta <= (float)$valorAlvo);
                case '>': return ((float)$valorResposta > (float)$valorAlvo);
                case '<': return ((float)$valorResposta < (float)$valorAlvo);
                case 'between':
                    $min = (float)($valoresEsperados[0] ?? 0);
                    $max = (float)($valoresEsperados[1] ?? $min);
                    return ((float)$valorResposta >= $min && (float)$valorResposta <= $max);
                case 'in':
                    $respostasValidas = array_map(fn($v) => $this->normalizarTextoComparacao($v), $valoresEsperados);
                    return in_array($this->normalizarTextoComparacao($valorResposta), $respostasValidas, true);
            }
            return false;
        };

        foreach ($regras as $regra) {
            $tipo = $regra['tipo_regra'] ?? 'padrao';
            if ($tipo === 'padrao' && $avaliarCondicao($regra)) {
                $pontos = (float) ($regra['pontos'] ?? 0);
                $scoreBase += $pontos;
                $acertosPadrao++;
                
                $valorEncontrado = $obterResposta($regra['campo'] ?? '');
                $respostaDada = (!empty($valorEncontrado) || $valorEncontrado === '0' || $valorEncontrado === 0) ? $valorEncontrado : 'Não informada / Em branco';

                $detalhes['auditoria_detalhada'][] = [
                    'tipo_regra' => 'padrao', 
                    'campo_avaliado' => $regra['campo'], 
                    'resposta_dada' => $respostaDada, 
                    'pontos_ganhos' => $pontos, 
                    'condicao' => $formatarCondicao($regra['operador'] ?? '=', $regra['valor'] ?? '')
                ];
            }
        }

        foreach ($regras as $regra) {
            $tipo = $regra['tipo_regra'] ?? 'padrao';
            $escopo = $regra['escopo'] ?? 'especifico';
            if ($tipo !== 'padrao' && $avaliarCondicao($regra)) {
                $multiplicador = (float) ($regra['pontos'] ?? 0);
                $pontosGanhos = 0;

                if ($tipo === 'bonus_por_acerto') {
                    $pontosGanhos = $multiplicador * $acertosPadrao; 
                    $motivo = "Bônus (+{$multiplicador} pts) multiplicado por {$acertosPadrao} acertos base.";
                } elseif ($tipo === 'multiplicador_percentual') {
                    $pontosGanhos = $scoreBase * ($multiplicador / 100); 
                    $motivo = "Multiplicador de {$multiplicador}% aplicado sobre a Pontuação Base ({$scoreBase} pts).";
                }

                if ($pontosGanhos > 0) {
                    $scoreBonus += $pontosGanhos;
                    $campoAvaliado = $escopo === 'todos' ? 'Regra Global' : ($regra['campo'] ?? 'Regra Específica');
                    
                    $valorEncontradoEspecial = $obterResposta($regra['campo'] ?? '');
                    $respostaDadaEspecial = $escopo === 'todos' ? 'Benefício aplicado a todos' : (!empty($valorEncontradoEspecial) ? $valorEncontradoEspecial : 'Ativada');

                    $detalhes['auditoria_detalhada'][] = [
                        'tipo_regra' => 'especial', 
                        'campo_avaliado' => $campoAvaliado, 
                        'resposta_dada' => $respostaDadaEspecial, 
                        'pontos_ganhos' => $pontosGanhos, 
                        'condicao' => $motivo ?? ''
                    ];
                }
            }
        }

        $totalFinal = $scoreBase + $scoreBonus;
        if ($totalFinal > 0) {
            $detalhes['motivo_auditoria'] = "Avaliação de requisitos concluída com sucesso. A resposta do candidato correspondeu a {$acertosPadrao} regra(s) base. Pontos conquistados diretamente: {$scoreBase}. Acréscimos por bônus: {$scoreBonus}. Total = {$totalFinal} pontos.";
        } else {
            $detalhes = null; 
        }

        return ['total' => $totalFinal, 'detalhes' => $detalhes];
    }

    public function render()
    {
        $unidadesInteresseDb = collect();
        $cursosInteresseDb   = collect();
        $turnosInteresseDb   = collect();

        if (!$this->temVagasDisponiveis && $this->deseja_informar) {
            $listasInteresse = Cache::remember('inscricao_listas_interesse_v1', 600, function () {
                return [
                    'unidades' => \App\Modules\Unidade\Domain\Models\Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->get(['id', 'nome']),
                    'cursos'   => Curso::whereIn('status', ['Ativo', 'ativo', '1', 1, true])->orderBy('nome')->get(['id', 'nome']),
                    'turnos'   => \App\Modules\Turno\Domain\Models\Turno::orderBy('nome')->get(['id', 'nome']),
                ];
            });

            $unidadesInteresseDb = $listasInteresse['unidades'];
            $cursosInteresseDb   = $listasInteresse['cursos'];
            $turnosInteresseDb   = $listasInteresse['turnos'];
        }

        return view('livewire.website.inscricao', [
            'unidadesInteresseDb' => $unidadesInteresseDb,
            'cursosInteresseDb'   => $cursosInteresseDb,
            'turnosInteresseDb'   => $turnosInteresseDb,
        ]);
    }
}