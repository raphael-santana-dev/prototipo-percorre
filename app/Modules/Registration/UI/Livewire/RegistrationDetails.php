<?php

namespace App\Modules\Registration\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Inscricao;
use App\Models\InscricaoContato;
use App\Models\OfertaVaga;
use App\Models\Solicitacao;
use App\Models\StatusInscricao;
use App\Models\SuriMensagem;
use App\Models\Curso;
use App\Models\Formulario;
use App\Models\CampoFormulario;
use App\Models\AuditoriaLog;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Services\AutomacaoService;
use App\Modules\Student\Domain\Models\Student;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use App\Modules\Matricula\Domain\Models\DocumentoExigido;
use App\Modules\Matricula\Domain\Models\DocumentoMatricula;
use App\Modules\Matricula\Services\AiValidationService;
use App\Traits\ComPadraoListagem;
use App\Traits\WithEditingLock;
use App\Traits\ValidaAcesso;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

#[Layout('components.layouts.app')]
#[Title('Detalhes da Inscrição')]
class RegistrationDetails extends Component
{
    use WithFileUploads;
    use WithPagination;
    use ComPadraoListagem;
    use WithEditingLock;
    use ValidaAcesso;
    use \App\Traits\WithFichaPdfDownload {
        baixarFichaInscricaoPdf as traitBaixarFichaInscricaoPdf;
    }

    public function baixarFichaInscricaoPdf(int $inscricaoId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.baixar_fichar', 'baixar ficha de inscrição em PDF')) {
            return null;
        }

        return $this->traitBaixarFichaInscricaoPdf($inscricaoId);
    }

    public Inscricao $inscricao;
    public $status_selecionado;
    public bool $modalAntiSpamAberto = false;

    public string $abaAtiva = 'geral';
    public bool $modalEmailAberto = false;
    public $emailVisualizacao = null;

    // =========================================================================
    // EDIÇÃO ASSISTIDA POR PARTICIPANTE (FUNCIONÁRIO)
    // =========================================================================
    public bool $modoEdicaoAssistida = false;
    public array $formFixo = [];
    public array $formDinamico = [];

    // =========================================================================
    // ENVIO DE DOCUMENTAÇÃO PELO PARTICIPANTE (COM OU SEM IA)
    // =========================================================================
    public bool $validarComIa = true;
    public array $uploads = [];
    public array $arquivosEnviados = [];

    // =========================================================================
    // PREENCHIMENTO DE FORMULÁRIOS VIA EMBED (NOVA TABELA)
    // =========================================================================
    public string $searchFormulario = '';
    public string $tipoFormularioEmbed = '';
    public $formularioEmbedId = '';
    public ?string $urlEmbedAtiva = null;
    public string $tituloEmbedAtivo = '';

    public bool $modalHistoricoFormularioAberto = false;
    public array $historicoFormularioSelecionado = [];
    public string $tituloHistoricoFormulario = '';

    public $laudoPcdAssistidoUpload = null;

    public bool $modalTrocaVinculoAberto = false;
    public $trocaUnidadeId = '';
    public $trocaCursoId = '';
    public $trocaTurnoId = '';
    public bool $trocaIgnorarOfertasCiclo = false;
    public string $trocaMotivo = '';

    private ?array $dadosDinamicosMemo = null;

    private function obterDadosDinamicosArray(): array
    {
        if ($this->dadosDinamicosMemo !== null) {
            return $this->dadosDinamicosMemo;
        }

        $raw = $this->inscricao->dados_dinamicos;
        $arr = is_string($raw) ? json_decode($raw, true) : $raw;

        return $this->dadosDinamicosMemo = is_array($arr) ? $arr : [];
    }

    private function obterMapaNomesStatus(): array
    {
        return Cache::remember('status_inscricao_nomes_by_id_v1', 600, fn() =>
            StatusInscricao::pluck('nome', 'id')->all()
        );
    }

    private function recarregarInscricao(): void
    {
        $this->inscricao->refresh();
        $this->inscricao->loadMissing([
            'unidade:id,nome,estado',
            'curso:id,nome',
            'turno:id,nome',
            'statusInscricao:id,nome,cor',
            'ciclo:id,nome,tipo_ciclo,slug_projeto,status_documentacao_id,regras_pontuacao',
        ]);
        $this->dadosDinamicosMemo = null;
    }

    public function mount($id)
    {
        $this->autorizarTela('inscricao.inscritos.detalhar', 'detalhes da inscrição');

        $this->inscricao = Inscricao::with([
            'unidade:id,nome,estado',
            'curso:id,nome',
            'turno:id,nome',
            'statusInscricao:id,nome,cor',
            'ciclo:id,nome,tipo_ciclo,slug_projeto,status_documentacao_id,regras_pontuacao',
        ])->findOrFail($id);

        $this->status_selecionado = $this->inscricao->status_inscricao_id;

        $this->carregarDadosEdicao();
        $this->carregarStatusArquivos();
        $this->verificarLockInscricao(false);

        $this->ordenacaoCampo   = 'total_preenchimentos';
        $this->ordenacaoDirecao = 'desc';
        $this->porPagina        = 10;
        $this->permiteGrid      = false;
        $this->modoExibicao     = 'lista';
    }

    /**
     * Verifica em tempo real se outro usuário está atualizando esta inscrição.
     * Pula o re-render completo quando o estado de bloqueio não mudou.
     */
    public function verificarLockInscricao(bool $pularRenderSeInalterado = true): void
    {
        $estadoAnterior = [
            $this->isLockedByOther,
            $this->lockOwnerName,
            $this->lockOwnerId,
            $this->modoEdicaoAssistida,
            $this->modalTrocaVinculoAberto,
            $this->hasTransferRequest ?? false,
            $this->transferRejected ?? false,
        ];

        $lockKey     = $this->getLockKey('inscricao', (int) $this->inscricao->id);
        $currentLock = Cache::get($lockKey);
        $meuId       = (int) auth()->id();

        $estouEditandoAgora = $this->modoEdicaoAssistida || !empty($this->urlEmbedAtiva) || $this->modalTrocaVinculoAberto;

        if ($currentLock && (int) ($currentLock['user_id'] ?? 0) !== $meuId && ($currentLock['expires_at'] ?? 0) > now()->timestamp) {
            $this->isLockedByOther = true;
            $this->lockOwnerName   = (string) ($currentLock['user_name'] ?? 'Outro usuário');
            $this->lockOwnerId     = (int) ($currentLock['user_id'] ?? 0);

            if ($this->modoEdicaoAssistida) {
                $this->modoEdicaoAssistida = false;
            }
            if ($this->modalTrocaVinculoAberto) {
                $this->modalTrocaVinculoAberto = false;
            }
        } else {
            $this->isLockedByOther = false;
            $this->lockOwnerName   = '';
            $this->lockOwnerId     = null;

            if ($estouEditandoAgora) {
                $this->iniciarLockEdicao('inscricao', (int) $this->inscricao->id, 'Dados da Inscrição', 'inscricoes.index');
            } elseif ($currentLock && (int) ($currentLock['user_id'] ?? 0) === $meuId) {
                Cache::forget($lockKey);
                Cache::forget($this->getTransferKey('inscricao', (int) $this->inscricao->id));
            }
        }

        if ($pularRenderSeInalterado) {
            $estadoAtual = [
                $this->isLockedByOther,
                $this->lockOwnerName,
                $this->lockOwnerId,
                $this->modoEdicaoAssistida,
                $this->modalTrocaVinculoAberto,
                $this->hasTransferRequest ?? false,
                $this->transferRejected ?? false,
            ];

            if ($estadoAtual === $estadoAnterior) {
                $this->skipRender();
            }
        }
    }

    protected function bloquearSeEmEdicaoPorOutro(): bool
    {
        $this->verificarLockInscricao(false);

        if ($this->isLockedByOther) {
            $this->dispatch('erro', msg: "Esta inscrição está em edição por {$this->lockOwnerName}. Apenas visualização está permitida no momento.");
            return true;
        }

        return false;
    }

    public function updatingSearchFormulario()
    {
        $this->resetPage('formsPage');
    }

    public function setAba(string $aba): void
    {
        $this->abaAtiva = $aba;
        if ($aba === 'documentacao') {
            $this->carregarStatusArquivos();
        }
    }

    public function usuarioPodeEditarAssistido(): bool
    {
        $user = auth()->user();
        if (!$user || $this->inscricao->legado) {
            return false;
        }

        return feature('inscricao.inscritos.editar')
            && ($user->hasRole('dev') || $user->can('inscricao.inscritos.editar'));
    }

    public function usuarioPodeAlterarVinculoAcademico(): bool
    {
        return $this->usuarioPodeEditarAssistido();
    }

    public function abrirModalTrocaVinculo(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'alterar vínculo acadêmico da inscrição') || $this->inscricao->legado) {
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            return;
        }

        $temOfertasCiclo = $this->inscricao->ciclo_id
            && OfertaVaga::where('ciclo_id', $this->inscricao->ciclo_id)->exists();

        $this->trocaIgnorarOfertasCiclo = !$temOfertasCiclo;
        $this->trocaUnidadeId           = $this->inscricao->unidade_id ? (string) $this->inscricao->unidade_id : '';
        $this->trocaCursoId             = $this->inscricao->curso_id ? (string) $this->inscricao->curso_id : '';
        $this->trocaTurnoId             = $this->inscricao->turno_id ? (string) $this->inscricao->turno_id : '';
        $this->trocaMotivo              = '';
        $this->resetValidation(['trocaUnidadeId', 'trocaCursoId', 'trocaTurnoId', 'trocaMotivo']);

        $this->modalTrocaVinculoAberto = true;
        $this->iniciarLockEdicao('inscricao', (int) $this->inscricao->id, 'Troca de Unidade/Curso/Turno', 'inscricoes.index');
    }

    public function fecharModalTrocaVinculo(): void
    {
        $this->modalTrocaVinculoAberto = false;
        $this->resetValidation(['trocaUnidadeId', 'trocaCursoId', 'trocaTurnoId', 'trocaMotivo']);
        $this->liberarLockEdicao();
    }

    public function updatedTrocaIgnorarOfertasCiclo(): void
    {
        $this->trocaUnidadeId = '';
        $this->trocaCursoId   = '';
        $this->trocaTurnoId   = '';
    }

    public function updatedTrocaUnidadeId(): void
    {
        $this->trocaCursoId = '';
        $this->trocaTurnoId = '';
    }

    public function updatedTrocaCursoId(): void
    {
        $this->trocaTurnoId = '';
    }

    #[Computed]
    public function unidadesDisponiveisTrocaDireta()
    {
        if (!$this->modalTrocaVinculoAberto) {
            return collect();
        }

        if (!$this->trocaIgnorarOfertasCiclo && $this->inscricao->ciclo_id) {
            $ids = OfertaVaga::where('ciclo_id', $this->inscricao->ciclo_id)
                ->distinct()
                ->pluck('unidade_id')
                ->all();

            return empty($ids)
                ? collect()
                : Unidade::whereIn('id', $ids)->orderBy('nome')->get(['id', 'nome', 'estado']);
        }

        return Cache::remember('reg_details_unidades_ativas_v1', 300, fn() =>
            Unidade::whereIn('status', ['Ativa', 'ativa', '1', true])->orderBy('nome')->get(['id', 'nome', 'estado'])
        );
    }

    #[Computed]
    public function cursosDisponiveisTrocaDireta()
    {
        if (!$this->modalTrocaVinculoAberto || empty($this->trocaUnidadeId)) {
            return collect();
        }

        if (!$this->trocaIgnorarOfertasCiclo && $this->inscricao->ciclo_id) {
            $ids = OfertaVaga::where('ciclo_id', $this->inscricao->ciclo_id)
                ->where('unidade_id', (int) $this->trocaUnidadeId)
                ->distinct()
                ->pluck('curso_id')
                ->all();

            return empty($ids)
                ? collect()
                : Curso::whereIn('id', $ids)->orderBy('nome')->get(['id', 'nome']);
        }

        return Curso::whereIn('status', ['Ativo', 'ativo', '1', true])
            ->whereHas('unidades', fn($q) => $q->where('unidades.id', (int) $this->trocaUnidadeId))
            ->orderBy('nome')
            ->get(['id', 'nome']);
    }

    #[Computed]
    public function turnosDisponiveisTrocaDireta()
    {
        if (!$this->modalTrocaVinculoAberto || empty($this->trocaUnidadeId) || empty($this->trocaCursoId)) {
            return collect();
        }

        if (!$this->trocaIgnorarOfertasCiclo && $this->inscricao->ciclo_id) {
            $ids = OfertaVaga::where('ciclo_id', $this->inscricao->ciclo_id)
                ->where('unidade_id', (int) $this->trocaUnidadeId)
                ->where('curso_id', (int) $this->trocaCursoId)
                ->distinct()
                ->pluck('turno_id')
                ->all();

            return empty($ids)
                ? collect()
                : Turno::whereIn('id', $ids)->orderBy('nome')->get(['id', 'nome']);
        }

        $curso = Curso::find((int) $this->trocaCursoId);
        if ($curso && method_exists($curso, 'turnosNaUnidade')) {
            return $curso->turnosNaUnidade((int) $this->trocaUnidadeId);
        }

        return Cache::remember('reg_details_turnos_v1', 300, fn() => Turno::orderBy('nome')->get(['id', 'nome']));
    }

    #[Computed]
    public function resumoCompatibilidadeTrocaDireta(): array
    {
        $info = [
            'alerta_uf'    => false,
            'uf_candidato' => strtoupper(trim((string) ($this->inscricao->estado ?? ''))),
            'uf_unidade'   => '',
            'vagas_texto'  => null,
            'sem_vagas'    => false,
        ];

        if (!$this->modalTrocaVinculoAberto) {
            return $info;
        }

        if (!empty($this->trocaUnidadeId)) {
            $uni = $this->unidadesDisponiveisTrocaDireta->firstWhere('id', (int) $this->trocaUnidadeId)
                ?? Unidade::select(['id', 'nome', 'estado'])->find((int) $this->trocaUnidadeId);

            if ($uni) {
                $ufUni = strtoupper(trim((string) ($uni->estado ?: explode('-', $uni->nome)[0])));
                $info['uf_unidade'] = $ufUni;
                if ($info['uf_candidato'] !== '' && $ufUni !== '' && $info['uf_candidato'] !== $ufUni) {
                    $info['alerta_uf'] = true;
                }
            }
        }

        if ($this->inscricao->ciclo_id && !empty($this->trocaUnidadeId) && !empty($this->trocaCursoId) && !empty($this->trocaTurnoId)) {
            $oferta = OfertaVaga::select(['id', 'vagas'])
                ->where('ciclo_id', $this->inscricao->ciclo_id)
                ->where('unidade_id', (int) $this->trocaUnidadeId)
                ->where('curso_id', (int) $this->trocaCursoId)
                ->where('turno_id', (int) $this->trocaTurnoId)
                ->first();

            if ($oferta) {
                $idsOcupacao = Cache::remember('status_ids_ocupacao_vagas_v1', 600, function () {
                    return StatusInscricao::all(['id', 'nome'])
                        ->filter(fn($s) => in_array(mb_strtolower(trim((string) $s->nome), 'UTF-8'), ['aprovado', 'selecionado', 'matriculado'], true))
                        ->pluck('id')
                        ->map(fn($id) => (int) $id)
                        ->values()
                        ->all();
                });

                $ocupadas = !empty($idsOcupacao)
                    ? Inscricao::where('ciclo_id', $this->inscricao->ciclo_id)
                        ->where('unidade_id', (int) $this->trocaUnidadeId)
                        ->where('curso_id', (int) $this->trocaCursoId)
                        ->where('turno_id', (int) $this->trocaTurnoId)
                        ->where('id', '!=', $this->inscricao->id)
                        ->whereIn('status_inscricao_id', $idsOcupacao)
                        ->count()
                    : 0;

                $restantes           = $oferta->vagas - $ocupadas;
                $info['sem_vagas']   = $restantes <= 0;
                $info['vagas_texto'] = $restantes <= 0
                    ? "Sem vagas livres nesta oferta (0 de {$oferta->vagas})."
                    : "{$restantes} vaga(s) livre(s) de {$oferta->vagas}.";
            } else {
                $info['sem_vagas']   = true;
                $info['vagas_texto'] = 'Combinação sem oferta cadastrada neste ciclo.';
            }
        }

        return $info;
    }

    public function salvarTrocaVinculoDireta(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'salvar alteração de vínculo acadêmico') || $this->inscricao->legado) {
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            return;
        }

        $this->validate([
            'trocaUnidadeId' => 'required|exists:unidades,id',
            'trocaCursoId'   => 'required|exists:cursos,id',
            'trocaTurnoId'   => 'required|exists:turnos,id',
            'trocaMotivo'    => 'required|string|min:5|max:500',
        ], [
            'trocaUnidadeId.required' => 'Selecione a nova unidade.',
            'trocaCursoId.required'   => 'Selecione o novo curso.',
            'trocaTurnoId.required'   => 'Selecione o novo turno.',
            'trocaMotivo.required'    => 'Informe o motivo da alteração.',
            'trocaMotivo.min'         => 'Descreva o motivo com pelo menos 5 caracteres.',
        ]);

        $novaUnidadeId = (int) $this->trocaUnidadeId;
        $novoCursoId   = (int) $this->trocaCursoId;
        $novoTurnoId   = (int) $this->trocaTurnoId;

        if (
            (int) $this->inscricao->unidade_id === $novaUnidadeId &&
            (int) $this->inscricao->curso_id === $novoCursoId &&
            (int) $this->inscricao->turno_id === $novoTurnoId
        ) {
            $this->dispatch('erro', msg: 'A inscrição já está vinculada a esta combinação de Unidade, Curso e Turno.');
            return;
        }

        $this->inscricao->loadMissing(['unidade:id,nome', 'curso:id,nome', 'turno:id,nome']);

        $operador = auth()->user();
        $agoraStr = now()->format('d/m/Y H:i');

        $anterior = [
            'unidade_id'   => $this->inscricao->unidade_id,
            'unidade_nome' => $this->inscricao->unidade->nome ?? 'Não informada',
            'curso_id'     => $this->inscricao->curso_id,
            'curso_nome'   => $this->inscricao->curso->nome ?? 'Não informado',
            'turno_id'     => $this->inscricao->turno_id,
            'turno_nome'   => $this->inscricao->turno->nome ?? 'Não informado',
        ];

        $novaUnidadeNome = Unidade::where('id', $novaUnidadeId)->value('nome') ?? '-';
        $novoCursoNome   = Curso::where('id', $novoCursoId)->value('nome') ?? '-';
        $novoTurnoNome   = Turno::where('id', $novoTurnoId)->value('nome') ?? '-';

        $novo = [
            'unidade_id'   => $novaUnidadeId,
            'unidade_nome' => $novaUnidadeNome,
            'curso_id'     => $novoCursoId,
            'curso_nome'   => $novoCursoNome,
            'turno_id'     => $novoTurnoId,
            'turno_nome'   => $novoTurnoNome,
            'motivo'       => trim($this->trocaMotivo),
        ];

        $dinamicos = $this->obterDadosDinamicosArray();
        $mapa      = $dinamicos['_preenchido_por_participante'] ?? [];

        foreach (['fixo_unidade_id', 'fixo_curso_id', 'fixo_turno_id'] as $kPart) {
            $mapa[$kPart] = [
                'user_id'   => $operador->id,
                'user_nome' => $operador->name,
                'data'      => $agoraStr,
            ];
        }
        $mapa['_ultimo_atendimento'] = [
            'user_id'   => $operador->id,
            'user_nome' => $operador->name,
            'data'      => $agoraStr,
            'campos'    => ['unidade_id', 'curso_id', 'turno_id'],
        ];
        $dinamicos['_preenchido_por_participante'] = $mapa;

        DB::transaction(function () use ($novaUnidadeId, $novoCursoId, $novoTurnoId, $dinamicos, $anterior, $novo, $operador) {
            $this->inscricao->update([
                'unidade_id'      => $novaUnidadeId,
                'curso_id'        => $novoCursoId,
                'turno_id'        => $novoTurnoId,
                'deseja_informar' => false,
                'dados_dinamicos' => $dinamicos,
            ]);

            if ($this->inscricao->student_id) {
                Student::where('id', $this->inscricao->student_id)
                    ->update(['unidade_id' => $novaUnidadeId]);

                try {
                    Solicitacao::create([
                        'tema'             => 'alteracao_academica',
                        'solicitante_type' => Student::class,
                        'solicitante_id'   => $this->inscricao->student_id,
                        'justificativa'    => 'Alteração direta pela equipe: ' . trim($this->trocaMotivo),
                        'status'           => 'auto_aprovada',
                        'resposta_admin'   => "Vínculo alterado diretamente por {$operador->name}.",
                        'responsavel_id'   => $operador->id,
                        'payload'          => [
                            'inscricao_id'          => $this->inscricao->id,
                            'unidade_anterior_id'   => $anterior['unidade_id'],
                            'unidade_anterior_nome' => $anterior['unidade_nome'],
                            'curso_anterior_id'     => $anterior['curso_id'],
                            'curso_anterior_nome'   => $anterior['curso_nome'],
                            'turno_anterior_id'     => $anterior['turno_id'],
                            'turno_anterior_nome'   => $anterior['turno_nome'],
                            'nova_unidade_id'       => $novaUnidadeId,
                            'nova_unidade_nome'     => $novo['unidade_nome'],
                            'novo_curso_id'         => $novoCursoId,
                            'novo_curso_nome'       => $novo['curso_nome'],
                            'novo_turno_id'         => $novoTurnoId,
                            'novo_turno_nome'       => $novo['turno_nome'],
                        ],
                    ]);
                } catch (\Throwable $e) {
                }
            }

            AuditoriaLog::create([
                'tabela_alterada'     => 'inscricoes',
                'registro_id'         => $this->inscricao->id,
                'acao'                => 'alteracao_vinculo_academico_direta',
                'informacao_anterior' => $anterior,
                'nova_informacao'     => $novo,
                'usuario_id'          => $operador->id,
                'usuario_nome'        => $operador->name,
                'usuario_role'        => method_exists($operador, 'getRoleNames') ? $operador->getRoleNames()->first() : 'admin',
                'usuario_login'       => $operador->email,
                'ip'                  => request()->ip(),
                'navegador'           => request()->userAgent(),
            ]);
        });

        $this->recarregarInscricao();
        $this->carregarDadosEdicao();
        $this->modalTrocaVinculoAberto = false;
        $this->liberarLockEdicao();
        unset($this->logsMovimentacao);

        $this->dispatch('sucesso', msg: 'Unidade, curso e turno da inscrição alterados com sucesso!');
    }

    // =========================================================================
    // 1. EDIÇÃO DE DADOS DA INSCRIÇÃO PELO PARTICIPANTE
    // =========================================================================

    public function carregarDadosEdicao(): void
    {
        $this->formFixo = [
            'nome'                 => $this->inscricao->nome,
            'possui_nome_social'   => $this->inscricao->possui_nome_social ?? 'nao',
            'nome_social'          => $this->inscricao->nome_social,
            'cpf'                  => $this->inscricao->cpf,
            'data_nascimento'      => $this->inscricao->data_nascimento ? Carbon::parse($this->inscricao->data_nascimento)->format('Y-m-d') : '',
            'celular'              => $this->inscricao->celular,
            'email'                => $this->inscricao->email,
            'possui_deficiencia'   => $this->inscricao->possui_deficiencia ?? 'nao',
            'natureza_deficiencia' => $this->inscricao->natureza_deficiencia,
            'cep'                  => $this->inscricao->cep,
            'logradouro'           => $this->inscricao->logradouro,
            'numero'               => $this->inscricao->numero,
            'complemento'          => $this->inscricao->complemento,
            'bairro'               => $this->inscricao->bairro,
            'cidade'               => $this->inscricao->cidade,
            'estado'               => $this->inscricao->estado,
            'regiao'               => $this->inscricao->regiao,
            'unidade_id'           => $this->inscricao->unidade_id,
            'curso_id'             => $this->inscricao->curso_id,
            'turno_id'             => $this->inscricao->turno_id,
        ];

        $this->formDinamico = $this->obterDadosDinamicosArray();
    }

    public function iniciarEdicaoAssistida(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'iniciar edição assistida da inscrição') || $this->inscricao->legado) {
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            return;
        }

        $this->carregarDadosEdicao();
        $this->modoEdicaoAssistida = true;
        $this->iniciarLockEdicao('inscricao', (int) $this->inscricao->id, 'Dados da Inscrição', 'inscricoes.index');
    }

    public function cancelarEdicaoAssistida(): void
    {
        $this->modoEdicaoAssistida = false;
        $this->liberarLockEdicao();
        $this->carregarDadosEdicao();
    }

    #[Computed]
    public function camposDinamicosCiclo()
    {
        if (!$this->inscricao->ciclo_id) {
            return collect();
        }

        return Cache::remember("reg_details_campos_ciclo_{$this->inscricao->ciclo_id}", 300, function () {
            return CampoFormulario::where('ciclo_id', $this->inscricao->ciclo_id)
                ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get();
        });
    }

    public function salvarEdicaoAssistida(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'salvar edição assistida da inscrição') || $this->inscricao->legado) {
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            return;
        }

        $this->validate([
            'formFixo.nome'  => 'required|string|min:3',
            'formFixo.cpf'   => 'required|string|min:11',
            'formFixo.email' => 'required|email',
        ], [
            'formFixo.nome.required'  => 'O nome do candidato é obrigatório.',
            'formFixo.cpf.required'   => 'O CPF é obrigatório.',
            'formFixo.email.required' => 'O e-mail é obrigatório.',
        ]);

        if ($this->laudoPcdAssistidoUpload) {
            $this->validate([
                'laudoPcdAssistidoUpload' => 'file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            ]);
            $this->formDinamico['laudo_pcd'] = $this->laudoPcdAssistidoUpload->store('inscricoes/laudos_pcd', 'public');
            $this->laudoPcdAssistidoUpload   = null;
        }

        $participante     = auth()->user();
        $agoraStr         = now()->format('d/m/Y H:i');
        $dinamicosAntigos = $this->obterDadosDinamicosArray();

        $mapaParticipante   = $dinamicosAntigos['_preenchido_por_participante'] ?? [];
        $camposAlteradosLog = [];

        foreach ($this->formFixo as $campoKey => $novoVal) {
            $valAntigo = $campoKey === 'data_nascimento'
                ? ($this->inscricao->data_nascimento ? Carbon::parse($this->inscricao->data_nascimento)->format('Y-m-d') : '')
                : $this->inscricao->{$campoKey};

            if ((string) $novoVal !== (string) $valAntigo) {
                $mapaParticipante['fixo_' . $campoKey] = [
                    'user_id'   => $participante->id,
                    'user_nome' => $participante->name,
                    'data'      => $agoraStr,
                ];
                $camposAlteradosLog[] = $campoKey;
            }
        }

        foreach ($this->formDinamico as $chaveDin => $novoValorDin) {
            if (str_starts_with((string) $chaveDin, '_')) continue;

            $antigoValorDin = $dinamicosAntigos[$chaveDin] ?? null;
            if (json_encode($novoValorDin) !== json_encode($antigoValorDin)) {
                $mapaParticipante['din_' . $chaveDin] = [
                    'user_id'   => $participante->id,
                    'user_nome' => $participante->name,
                    'data'      => $agoraStr,
                ];
                $camposAlteradosLog[] = $chaveDin;
            }
        }

        if (!empty($camposAlteradosLog)) {
            $mapaParticipante['_ultimo_atendimento'] = [
                'user_id'   => $participante->id,
                'user_nome' => $participante->name,
                'data'      => $agoraStr,
                'campos'    => $camposAlteradosLog,
            ];
        }

        $novosDinamicos                                = $this->formDinamico;
        $novosDinamicos['_preenchido_por_participante'] = $mapaParticipante;
        $podeAlterarVinculo                            = $this->usuarioPodeAlterarVinculoAcademico();

        DB::transaction(function () use ($novosDinamicos, $podeAlterarVinculo, $camposAlteradosLog, $participante) {
            $this->inscricao->update([
                'nome'                 => $this->formFixo['nome'],
                'possui_nome_social'   => $this->formFixo['possui_nome_social'] ?: 'nao',
                'nome_social'          => $this->formFixo['nome_social'] ?: null,
                'cpf'                  => $this->formFixo['cpf'],
                'data_nascimento'      => !empty($this->formFixo['data_nascimento']) ? $this->formFixo['data_nascimento'] : null,
                'celular'              => $this->formFixo['celular'] ?: null,
                'email'                => $this->formFixo['email'],
                'possui_deficiencia'   => $this->formFixo['possui_deficiencia'] ?: 'nao',
                'natureza_deficiencia' => $this->formFixo['natureza_deficiencia'] ?: null,
                'cep'                  => $this->formFixo['cep'] ?: null,
                'logradouro'           => $this->formFixo['logradouro'] ?: null,
                'numero'               => $this->formFixo['numero'] ?: null,
                'complemento'          => $this->formFixo['complemento'] ?: null,
                'bairro'               => $this->formFixo['bairro'] ?: null,
                'cidade'               => $this->formFixo['cidade'] ?: null,
                'estado'               => $this->formFixo['estado'] ?: null,
                'regiao'               => $this->formFixo['regiao'] ?: null,
                'unidade_id'           => $podeAlterarVinculo ? (!empty($this->formFixo['unidade_id']) ? (int) $this->formFixo['unidade_id'] : null) : $this->inscricao->unidade_id,
                'curso_id'             => $podeAlterarVinculo ? (!empty($this->formFixo['curso_id']) ? (int) $this->formFixo['curso_id'] : null) : $this->inscricao->curso_id,
                'turno_id'             => $podeAlterarVinculo ? (!empty($this->formFixo['turno_id']) ? (int) $this->formFixo['turno_id'] : null) : $this->inscricao->turno_id,
                'dados_dinamicos'      => $novosDinamicos,
            ]);

            if (!empty($camposAlteradosLog)) {
                AuditoriaLog::create([
                    'tabela_alterada'     => 'inscricoes',
                    'registro_id'         => $this->inscricao->id,
                    'acao'                => 'edicao_assistida_participante',
                    'informacao_anterior' => ['campos_alterados' => $camposAlteradosLog],
                    'nova_informacao'     => [
                        'preenchido_por_participante' => true,
                        'participante_id'             => $participante->id,
                        'participante_nome'           => $participante->name,
                        'campos'                      => $camposAlteradosLog,
                    ],
                    'usuario_id'          => $participante->id,
                    'usuario_nome'        => $participante->name,
                    'usuario_role'        => method_exists($participante, 'getRoleNames') ? $participante->getRoleNames()->first() : 'participante',
                    'usuario_login'       => $participante->email,
                    'ip'                  => request()->ip(),
                    'navegador'           => request()->userAgent(),
                ]);
            }
        });

        $this->recarregarInscricao();
        $this->modoEdicaoAssistida = false;
        $this->liberarLockEdicao();
        unset($this->logsMovimentacao);

        $this->dispatch('sucesso', msg: 'Dados da inscrição atualizados com sucesso pelo Participante!');
    }

    // =========================================================================
    // 2. ENVIO DE DOCUMENTOS PELO PARTICIPANTE (COM OU SEM VALIDAÇÃO POR IA)
    // =========================================================================

    #[Computed]
    public function documentosExigidos()
    {
        if (!$this->inscricao->ciclo_id) {
            return collect();
        }

        return DocumentoExigido::where('ciclo_id', $this->inscricao->ciclo_id)
            ->orderBy('id')
            ->get(['id', 'ciclo_id', 'nome', 'descricao', 'is_obrigatorio']);
    }

    #[Computed]
    public function uploadDocumentacaoHabilitado(): bool
    {
        $this->inscricao->loadMissing('ciclo:id,status_documentacao_id');
        $ciclo = $this->inscricao->ciclo;
        if (!$ciclo) {
            return false;
        }

        $statusExigidoId = $ciclo->status_documentacao_id ?? null;
        if (empty($statusExigidoId)) {
            return true;
        }

        return (int) $this->inscricao->status_inscricao_id === (int) $statusExigidoId;
    }

    #[Computed]
    public function nomeStatusDocumentacaoExigido(): ?string
    {
        $this->inscricao->loadMissing('ciclo:id,status_documentacao_id');
        $statusExigidoId = $this->inscricao->ciclo?->status_documentacao_id;
        if (empty($statusExigidoId)) {
            return null;
        }

        return $this->obterMapaNomesStatus()[(int) $statusExigidoId] ?? null;
    }

    public function carregarStatusArquivos(): void
    {
        $documentosSalvos = DocumentoMatricula::where('inscricao_id', $this->inscricao->id)
            ->get(['id', 'documento_exigido_id', 'status_analise', 'arquivo_caminho', 'tentativas_ia', 'log_ia'])
            ->keyBy('documento_exigido_id');

        $this->arquivosEnviados = [];

        foreach ($this->documentosExigidos as $doc) {
            if ($documentosSalvos->has($doc->id)) {
                $salvo = $documentosSalvos->get($doc->id);
                $logIa = is_array($salvo->log_ia) ? $salvo->log_ia : (json_decode($salvo->log_ia ?? '{}', true) ?: []);

                $this->arquivosEnviados[$doc->id] = [
                    'id'                       => $salvo->id,
                    'status'                   => $salvo->status_analise,
                    'arquivo_caminho'          => $salvo->arquivo_caminho,
                    'tentativas'               => $salvo->tentativas_ia,
                    'motivo_rejeicao'          => $logIa['motivo_rejeicao'] ?? '',
                    'motivo_rejeicao_humana'   => $logIa['motivo_rejeicao_humana'] ?? '',
                    'enviado_por_participante' => !empty($logIa['enviado_por_participante']),
                    'participante_nome'        => $logIa['participante_nome'] ?? null,
                    'data_envio_participante'  => $logIa['data_envio_participante'] ?? null,
                    'validacao_ia_ativa'       => $logIa['validacao_ia_ativa'] ?? true,
                ];
            } else {
                $this->arquivosEnviados[$doc->id] = [
                    'id'                       => null,
                    'status'                   => 'pendente',
                    'arquivo_caminho'          => null,
                    'tentativas'               => 0,
                    'motivo_rejeicao'          => '',
                    'motivo_rejeicao_humana'   => '',
                    'enviado_por_participante' => false,
                    'participante_nome'        => null,
                    'data_envio_participante'  => null,
                    'validacao_ia_ativa'       => true,
                ];
            }
        }
    }

    public function updatedUploads($value, $documentoExigidoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.enviar_docs', 'enviar documentação da inscrição') || $this->inscricao->legado) {
            unset($this->uploads[$documentoExigidoId]);
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            unset($this->uploads[$documentoExigidoId]);
            return;
        }

        if (!$this->uploadDocumentacaoHabilitado) {
            unset($this->uploads[$documentoExigidoId]);
            $nomeSt = $this->nomeStatusDocumentacaoExigido ?: 'configurado no ciclo';
            $this->dispatch('erro', msg: "O envio de documentos só é habilitado quando a inscrição está no status '{$nomeSt}'.");
            return;
        }

        $this->validate([
            "uploads.{$documentoExigidoId}" => 'required|file|mimes:jpeg,png,jpg,webp,pdf|max:10240',
        ], [
            "uploads.{$documentoExigidoId}.mimes" => 'Formatos aceitos: JPEG, PNG, WebP ou PDF.',
            "uploads.{$documentoExigidoId}.max"   => 'O tamanho máximo do documento é de 10MB.',
        ]);

        $file           = $this->uploads[$documentoExigidoId];
        $documentoModel = DocumentoExigido::findOrFail($documentoExigidoId);
        $participante   = auth()->user();

        $docMatricula = DocumentoMatricula::firstOrNew([
            'inscricao_id'         => $this->inscricao->id,
            'documento_exigido_id' => $documentoExigidoId,
        ]);

        if ($docMatricula->arquivo_caminho && Storage::disk('local')->exists($docMatricula->arquivo_caminho)) {
            Storage::disk('local')->delete($docMatricula->arquivo_caminho);
        }

        $caminho = $file->store("matriculas/{$this->inscricao->id}");
        try {
            Storage::disk('public')->put($caminho, file_get_contents($file->getRealPath()));
        } catch (\Throwable $e) {
        }

        $docMatricula->arquivo_caminho  = $caminho;
        $docMatricula->arquivo_extensao = $file->getClientOriginalExtension();

        $metaParticipante = [
            'enviado_por_participante' => true,
            'participante_id'          => $participante->id,
            'participante_nome'        => $participante->name,
            'data_envio_participante'  => now()->format('d/m/Y H:i'),
            'validacao_ia_ativa'       => $this->validarComIa,
        ];

        if ($this->validarComIa) {
            $docMatricula->tentativas_ia = ((int) $docMatricula->tentativas_ia) + 1;
            $docMatricula->save();

            $resultadoIa = AiValidationService::validarDocumento($this->inscricao, $documentoModel, $caminho);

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
                'observacao' => 'Documento enviado por Participante com validação por IA desativada.',
            ], $metaParticipante);
        }

        DB::transaction(function () use ($docMatricula, $documentoModel, $participante) {
            $docMatricula->save();

            AuditoriaLog::create([
                'tabela_alterada' => 'inscricoes',
                'registro_id'     => $this->inscricao->id,
                'acao'            => 'documento_enviado_participante',
                'nova_informacao' => [
                    'documento'          => $documentoModel->nome,
                    'status_analise'     => $docMatricula->status_analise,
                    'validacao_ia_ativa' => $this->validarComIa,
                    'participante_nome'  => $participante->name,
                ],
                'usuario_id'      => $participante->id,
                'usuario_nome'    => $participante->name,
                'usuario_role'    => method_exists($participante, 'getRoleNames') ? $participante->getRoleNames()->first() : 'participante',
                'usuario_login'   => $participante->email,
                'ip'              => request()->ip(),
                'navegador'       => request()->userAgent(),
            ]);
        });

        unset($this->uploads[$documentoExigidoId]);
        unset($this->logsMovimentacao);
        $this->carregarStatusArquivos();

        $this->dispatch('sucesso', msg: $this->validarComIa
            ? "Documento '{$documentoModel->nome}' enviado pelo Participante e analisado pela IA!"
            : "Documento '{$documentoModel->nome}' enviado e validado diretamente pelo Participante (IA desativada)!");
    }

    public function aprovarDocumentoManualmente(int $documentoExigidoId): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.validar_docs', 'aprovar documento manualmente')) {
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            return;
        }

        $docMatricula = DocumentoMatricula::where('inscricao_id', $this->inscricao->id)
            ->where('documento_exigido_id', $documentoExigidoId)
            ->firstOrFail();

        $logAtual                              = is_array($docMatricula->log_ia) ? $docMatricula->log_ia : [];
        $logAtual['aprovado_por_participante'] = auth()->user()->name;
        $logAtual['data_aprovacao_manual']     = now()->format('d/m/Y H:i');

        $docMatricula->update([
            'status_analise' => 'aprovado_manual',
            'log_ia'         => $logAtual,
        ]);

        $this->carregarStatusArquivos();
        $this->dispatch('sucesso', msg: 'Documento aprovado manualmente pela equipe!');
    }

    // =========================================================================
    // 3. PREENCHIMENTO DE FORMULÁRIOS VIA EMBED E LISTAGEM
    // =========================================================================

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'titulo', 'label' => 'Formulário / Nome', 'sortable' => true],
            ['key' => 'total_preenchimentos', 'label' => 'Preenchimentos', 'sortable' => true, 'class' => 'text-center w-32'],
            ['key' => 'ultima_edicao', 'label' => 'Última Edição', 'sortable' => true, 'class' => 'w-48'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'w-44 text-right'],
        ];
    }

    #[Computed]
    public function formulariosPaginados()
    {
        $formulariosDb = Formulario::where('status', true)
            ->when($this->searchFormulario, fn($q) => $q->where('titulo', 'ilike', '%' . $this->searchFormulario . '%'))
            ->get(['id', 'titulo', 'tipo']);

        $itens = collect();

        if (empty($this->searchFormulario) || stripos('Formulário da Própria Inscrição (Retomada)', $this->searchFormulario) !== false) {
            $itens->push([
                'id'     => null,
                'ref'    => 'inscricao',
                'titulo' => 'Formulário da Própria Inscrição (Retomada)',
                'tipo'   => 'Inscrição',
            ]);
        }

        foreach ($formulariosDb as $f) {
            $itens->push([
                'id'     => $f->id,
                'ref'    => 'formulario_sistema',
                'titulo' => $f->titulo,
                'tipo'   => strtoupper((string) $f->tipo),
            ]);
        }

        $dinamicos = $this->obterDadosDinamicosArray();
        $historico = $dinamicos['_formularios_assistidos'] ?? [];

        $historicoPorChave = [];
        foreach ($historico as $h) {
            $chave = (($h['tipo'] ?? '') === 'inscricao')
                ? 'inscricao'
                : 'form_' . (string) ($h['formulario_id'] ?? '');
            $historicoPorChave[$chave][] = $h;
        }

        $itens = $itens->map(function ($item) use ($historicoPorChave) {
            $chave          = $item['ref'] === 'inscricao' ? 'inscricao' : 'form_' . (string) $item['id'];
            $preenchimentos = $historicoPorChave[$chave] ?? [];

            $item['total_preenchimentos'] = count($preenchimentos);
            $item['ultimo_preenchimento'] = !empty($preenchimentos) ? end($preenchimentos) : null;
            $item['historico']            = $preenchimentos;

            return $item;
        });

        $campoOrd = $this->ordenacaoCampo ?: 'total_preenchimentos';
        $dirOrd   = $this->ordenacaoDirecao ?: 'desc';

        if ($campoOrd === 'ultima_edicao') {
            $itens = $itens->sortBy(function ($item) {
                if (empty($item['ultimo_preenchimento']['data'])) return 0;
                try {
                    return Carbon::createFromFormat('d/m/Y H:i', $item['ultimo_preenchimento']['data'])->timestamp;
                } catch (\Throwable $e) {
                    return 0;
                }
            }, SORT_REGULAR, $dirOrd === 'desc')->values();
        } else {
            $itens = $itens->sortBy($campoOrd, SORT_REGULAR, $dirOrd === 'desc')->values();
        }

        $page    = $this->getPage('formsPage');
        $perPage = $this->porPagina ?? 10;

        return new LengthAwarePaginator(
            $itens->forPage($page, $perPage),
            $itens->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'pageName' => 'formsPage']
        );
    }

    public function abrirFormularioEmbedTable(string $ref, $id = null): void
    {
        $this->tipoFormularioEmbed = $ref;
        $this->formularioEmbedId   = $id;
        $this->abrirFormularioEmbed();
    }

    public function verHistoricoFormulario(string $ref, $id = null): void
    {
        $this->historicoFormularioSelecionado = [];
        $this->tituloHistoricoFormulario      = '';

        $dinamicos = $this->obterDadosDinamicosArray();
        $historico = $dinamicos['_formularios_assistidos'] ?? [];

        $preenchimentos = collect($historico)->filter(function ($h) use ($ref, $id) {
            if ($ref === 'inscricao') return ($h['tipo'] ?? '') === 'inscricao';
            return ($h['tipo'] ?? '') === 'formulario_sistema' && ($h['formulario_id'] ?? null) == $id;
        });

        $this->historicoFormularioSelecionado = $preenchimentos->reverse()->values()->all();

        if ($ref === 'inscricao') {
            $this->tituloHistoricoFormulario = 'Formulário da Própria Inscrição';
        } else {
            $this->tituloHistoricoFormulario = Formulario::where('id', $id)->value('titulo') ?: 'Formulário do Sistema';
        }

        $this->modalHistoricoFormularioAberto = true;
    }

    public function abrirFormularioEmbed(): void
    {
        if (!$this->autorizarAcao('inscricao.inscritos.editar', 'preencher formulário em nome do candidato') || $this->inscricao->legado) {
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            return;
        }

        $participante = auth()->user();

        if ($this->tipoFormularioEmbed === 'inscricao') {
            $this->inscricao->loadMissing('ciclo:id,nome,tipo_ciclo,slug_projeto');
            $token    = Crypt::encrypt($this->inscricao->id);
            $ciclo    = $this->inscricao->ciclo;
            $rotaBase = ($ciclo && ($ciclo->tipo_ciclo ?? 'regular') === 'customizado' && !empty($ciclo->slug_projeto))
                ? url('/inscricao/' . $ciclo->slug_projeto)
                : url('/inscricao');

            $this->urlEmbedAtiva = $rotaBase . '?' . http_build_query([
                'retomar_token'     => $token,
                'ciclo_id'          => $this->inscricao->ciclo_id,
                'embed'             => 'true',
                'assistido'         => '1',
                'participante_id'   => $participante->id,
                'participante_nome' => $participante->name,
            ]);
            $this->tituloEmbedAtivo = 'Formulário de Inscrição do Candidato (' . ($ciclo->nome ?? 'Ciclo Atual') . ')';
        } else {
            if (empty($this->formularioEmbedId)) {
                $this->dispatch('erro', msg: 'Selecione qual formulário deseja abrir para preenchimento.');
                return;
            }
            $form = Formulario::select(['id', 'titulo', 'tipo', 'slug'])->findOrFail($this->formularioEmbedId);
            $this->urlEmbedAtiva = url('/f/' . $form->slug) . '?' . http_build_query([
                'embed'             => 'true',
                'assistido'         => '1',
                'inscricao_id'      => $this->inscricao->id,
                'participante_id'   => $participante->id,
                'participante_nome' => $participante->name,
            ]);
            $this->tituloEmbedAtivo = $form->titulo . ' (' . strtoupper((string) $form->tipo) . ')';
        }

        $dinamicos             = $this->obterDadosDinamicosArray();
        $formulariosAssistidos = $dinamicos['_formularios_assistidos'] ?? [];
        $agoraStr              = now()->format('d/m/Y H:i');

        $formulariosAssistidos[] = [
            'titulo'            => $this->tituloEmbedAtivo,
            'tipo'              => $this->tipoFormularioEmbed,
            'formulario_id'     => $this->tipoFormularioEmbed === 'formulario_sistema' ? (int) $this->formularioEmbedId : null,
            'participante_id'   => $participante->id,
            'participante_nome' => $participante->name,
            'data'              => $agoraStr,
        ];
        $dinamicos['_formularios_assistidos'] = $formulariosAssistidos;

        $mapaParticipante                        = $dinamicos['_preenchido_por_participante'] ?? [];
        $mapaParticipante['_ultimo_atendimento'] = [
            'user_id'   => $participante->id,
            'user_nome' => $participante->name,
            'data'      => $agoraStr,
        ];
        $dinamicos['_preenchido_por_participante'] = $mapaParticipante;

        DB::transaction(function () use ($dinamicos, $participante) {
            $this->inscricao->update(['dados_dinamicos' => $dinamicos]);

            AuditoriaLog::create([
                'tabela_alterada' => 'inscricoes',
                'registro_id'     => $this->inscricao->id,
                'acao'            => 'formulario_assistido_participante',
                'nova_informacao' => [
                    'formulario'        => $this->tituloEmbedAtivo,
                    'participante_id'   => $participante->id,
                    'participante_nome' => $participante->name,
                ],
                'usuario_id'      => $participante->id,
                'usuario_nome'    => $participante->name,
                'usuario_role'    => method_exists($participante, 'getRoleNames') ? $participante->getRoleNames()->first() : 'participante',
                'usuario_login'   => $participante->email,
                'ip'              => request()->ip(),
                'navegador'       => request()->userAgent(),
            ]);
        });

        $this->dadosDinamicosMemo = $dinamicos;
        $this->iniciarLockEdicao('inscricao', (int) $this->inscricao->id, 'Formulário Assistido', 'inscricoes.index');
        unset($this->logsMovimentacao, $this->formulariosPaginados);
    }

    public function fecharFormularioEmbed(): void
    {
        $this->urlEmbedAtiva    = null;
        $this->tituloEmbedAtivo = '';
        $this->liberarLockEdicao();
        $this->recarregarInscricao();
        $this->carregarDadosEdicao();
    }

    // =========================================================================
    // CONTATOS, LOGS E STATUS
    // =========================================================================

    #[Computed]
    public function contatosRegistrados()
    {
        return InscricaoContato::where('inscricao_id', $this->inscricao->id)
            ->orderBy('data_contato', 'desc')
            ->orderBy('id', 'desc')
            ->get();
    }

    public function verConteudoEmail($logId)
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar_comunicados', 'visualizar conteúdo do comunicado')) {
            return;
        }

        $this->emailVisualizacao = ComunicacaoLog::find($logId);
        $this->modalEmailAberto  = true;
    }

    public function fecharModalEmail()
    {
        $this->modalEmailAberto  = false;
        $this->emailVisualizacao = null;
    }

    #[Computed]
    public function logsMovimentacao()
    {
        $logsRaw = AuditoriaLog::where('tabela_alterada', 'inscricoes')
            ->where('registro_id', $this->inscricao->id)
            ->orderBy('created_at', 'desc')
            ->get(['id', 'acao', 'informacao_anterior', 'nova_informacao', 'usuario_id', 'usuario_nome', 'created_at']);

        $statusNomesMap = $this->obterMapaNomesStatus();
        $movimentacoes  = [];

        foreach ($logsRaw as $log) {
            $antigo = is_string($log->informacao_anterior) ? json_decode($log->informacao_anterior, true) : $log->informacao_anterior;
            $novo   = is_string($log->nova_informacao) ? json_decode($log->nova_informacao, true) : $log->nova_informacao;

            if ($log->acao === 'criacao') {
                $movimentacoes[] = [
                    'tipo'            => 'criacao',
                    'is_participante' => ($this->inscricao->origem === 'manual'),
                    'data'            => clone $log->created_at,
                    'usuario'         => $log->usuario_nome ?? 'Candidato / Sistema',
                    'mensagem'        => 'Inscrição iniciada/registrada no sistema.',
                ];
            } elseif ($log->acao === 'edicao_assistida_participante') {
                $camposList      = implode(', ', $novo['campos'] ?? []);
                $movimentacoes[] = [
                    'tipo'            => 'participante',
                    'is_participante' => true,
                    'data'            => clone $log->created_at,
                    'usuario'         => $log->usuario_nome ?? 'Participante',
                    'mensagem'        => "preencheu/atualizou dados em nome do candidato (Campos: <b>{$camposList}</b>).",
                ];
            } elseif ($log->acao === 'documento_enviado_participante') {
                $docNome         = $novo['documento'] ?? 'Documento';
                $modoIa          = !empty($novo['validacao_ia_ativa']) ? 'Com Validação por IA' : 'Validação IA Desativada (Aprovação Direta)';
                $movimentacoes[] = [
                    'tipo'            => 'participante',
                    'is_participante' => true,
                    'data'            => clone $log->created_at,
                    'usuario'         => $log->usuario_nome ?? 'Participante',
                    'mensagem'        => "enviou o documento <b>{$docNome}</b> em nome do candidato (<i>{$modoIa}</i>).",
                ];
            } elseif ($log->acao === 'alteracao_vinculo_academico_direta') {
                $deStr           = ($antigo['unidade_nome'] ?? '-') . ' • ' . ($antigo['curso_nome'] ?? '-') . ' (' . ($antigo['turno_nome'] ?? '-') . ')';
                $paraStr         = ($novo['unidade_nome'] ?? '-') . ' • ' . ($novo['curso_nome'] ?? '-') . ' (' . ($novo['turno_nome'] ?? '-') . ')';
                $motivoStr       = !empty($novo['motivo']) ? '<br><span class="text-xs text-gray-500">Motivo: ' . e($novo['motivo']) . '</span>' : '';
                $movimentacoes[] = [
                    'tipo'            => 'participante',
                    'is_participante' => true,
                    'data'            => clone $log->created_at,
                    'usuario'         => $log->usuario_nome ?? 'Equipe',
                    'mensagem'        => "alterou o vínculo acadêmico diretamente de <b>{$deStr}</b> para <b>{$paraStr}</b>.{$motivoStr}",
                ];
            } elseif ($log->acao === 'formulario_assistido_participante') {
                $formTitulo      = $novo['formulario'] ?? 'Formulário';
                $movimentacoes[] = [
                    'tipo'            => 'participante',
                    'is_participante' => true,
                    'data'            => clone $log->created_at,
                    'usuario'         => $log->usuario_nome ?? 'Participante',
                    'mensagem'        => "iniciou/preencheu o formulário incorporado <b>{$formTitulo}</b> em atendimento assistido ao candidato.",
                ];
            } elseif ($log->acao === 'atualizacao') {
                if (isset($novo['status_inscricao_id'])) {
                    $statusAntigoId   = $antigo['status_inscricao_id'] ?? null;
                    $statusNovoId     = (int) $novo['status_inscricao_id'];
                    $statusAntigoNome = $statusAntigoId ? ($statusNomesMap[(int) $statusAntigoId] ?? 'Pendente') : 'Pendente';
                    $statusNovoNome   = $statusNomesMap[$statusNovoId] ?? 'Desconhecido';

                    $movimentacoes[] = [
                        'tipo'            => 'status',
                        'is_participante' => !empty($log->usuario_id),
                        'data'            => clone $log->created_at,
                        'usuario'         => $log->usuario_nome ?? 'Sistema',
                        'mensagem'        => "alterou o status de <b>{$statusAntigoNome}</b> para <b>{$statusNovoNome}</b>",
                    ];
                }
            }
        }

        return $movimentacoes;
    }

    #[Computed]
    public function mensagensWhatsappSuri()
    {
        $temTabelaSuri = Cache::remember('schema_has_suri_mensagens', 3600, fn() => Schema::hasTable('suri_mensagens'));
        if (!$temTabelaSuri) {
            return collect();
        }

        return SuriMensagem::where('inscricao_id', $this->inscricao->id)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    #[Computed]
    public function logsComunicacao()
    {
        $temColunaInscricao = Cache::remember('schema_com_logs_has_inscricao_id', 3600, fn() => Schema::hasColumn('comunicacao_logs', 'inscricao_id'));
        $emailCandidato     = trim((string) $this->inscricao->email);

        if (!$temColunaInscricao && $emailCandidato === '') {
            return collect();
        }

        return ComunicacaoLog::query()
            ->where(function ($q) use ($temColunaInscricao, $emailCandidato) {
                if ($temColunaInscricao) {
                    $q->where('inscricao_id', $this->inscricao->id);
                    if ($emailCandidato !== '') {
                        $q->orWhereRaw('LOWER(destinatario) = ?', [strtolower($emailCandidato)]);
                    }
                } else {
                    $q->whereRaw('LOWER(destinatario) = ?', [strtolower($emailCandidato)]);
                }
            })
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function getDataInscricao()
    {
        $dinamicos = $this->obterDadosDinamicosArray();
        $dataRaw   = $dinamicos['Submission started'] ?? $dinamicos['submission started'] ?? $dinamicos['Submission Started'] ?? $this->inscricao->data_inscricao ?? $this->inscricao->created_at;

        try {
            return Carbon::parse($dataRaw);
        } catch (\Throwable $e) {
            return clone $this->inscricao->created_at;
        }
    }

    public function getDataAtualizacao()
    {
        $dinamicos = $this->obterDadosDinamicosArray();
        $dataRaw   = $dinamicos['Last updated'] ?? $dinamicos['last updated'] ?? $dinamicos['Last Updated'] ?? $this->inscricao->updated_at;

        try {
            return Carbon::parse($dataRaw);
        } catch (\Throwable $e) {
            return clone $this->inscricao->updated_at;
        }
    }

    public function atualizarStatus()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'alterar status da inscrição')) {
            $this->status_selecionado = $this->inscricao->status_inscricao_id;
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            $this->status_selecionado = $this->inscricao->status_inscricao_id;
            return;
        }

        if ((int) $this->inscricao->status_inscricao_id === (int) $this->status_selecionado) {
            $this->dispatch('erro', msg: 'O candidato já se encontra neste status!');
            return;
        }

        if ($this->inscricao->legado) {
            $this->dispatch('erro', msg: 'Inscrições legadas são somente leitura e não podem ser movidas de status.');
            return;
        }

        $this->inscricao->loadMissing('ciclo.statusPipeline:id');
        $statusPermitidos = $this->inscricao->ciclo
            ? $this->inscricao->ciclo->statusPipeline->pluck('id')->map(fn($id) => (int) $id)->all()
            : [];

        if (!empty($statusPermitidos) && !in_array((int) $this->status_selecionado, $statusPermitidos, true)) {
            $this->dispatch('erro', msg: 'Este status não pertence ao funil deste ciclo!');
            return;
        }

        $statusNovoNome = $this->obterMapaNomesStatus()[(int) $this->status_selecionado]
            ?? StatusInscricao::where('id', $this->status_selecionado)->value('nome');

        if (!$statusNovoNome) {
            return;
        }

        $eventoGatilho = 'inscricao.status.' . Str::slug($statusNovoNome, '_');
        $automacao     = Automacao::select(['id', 'template_id'])
            ->where('evento_gatilho', $eventoGatilho)
            ->where('status', true)
            ->first();

        if ($automacao) {
            $jaRecebeu = Comunicado::where('template_id', $automacao->template_id)
                ->where('inscricao_id', $this->inscricao->id)
                ->exists();

            if ($jaRecebeu) {
                $this->modalAntiSpamAberto = true;
                return;
            }
        }

        $this->executarMudancaStatusFinal();
    }

    public function cancelarAntiSpam()
    {
        $this->modalAntiSpamAberto = false;
        $this->status_selecionado  = $this->inscricao->status_inscricao_id;
    }

    public function executarMudancaStatusFinal()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.status', 'confirmar alteração de status da inscrição')) {
            $this->modalAntiSpamAberto = false;
            $this->status_selecionado  = $this->inscricao->status_inscricao_id;
            return;
        }

        if ($this->bloquearSeEmEdicaoPorOutro()) {
            $this->modalAntiSpamAberto = false;
            $this->status_selecionado  = $this->inscricao->status_inscricao_id;
            return;
        }

        $statusNovo = StatusInscricao::select(['id', 'nome'])->find($this->status_selecionado);
        if (!$statusNovo) {
            $this->modalAntiSpamAberto = false;
            return;
        }

        $this->inscricao->status_inscricao_id = $statusNovo->id;
        $this->inscricao->save();

        $eventoGatilho = 'inscricao.status.' . Str::slug($statusNovo->nome, '_');
        AutomacaoService::disparar($eventoGatilho, $this->inscricao);

        $this->recarregarInscricao();
        unset($this->logsComunicacao, $this->logsMovimentacao, $this->uploadDocumentacaoHabilitado);
        $this->modalAntiSpamAberto = false;
        $this->dispatch('sucesso', msg: 'Status atualizado com sucesso!');
    }

    #[Renderless]
    public function abrirRegras()
    {
        if (!$this->autorizarAcao('inscricao.inscritos.visualizar', 'visualizar mapa de regras da inscrição')) {
            return;
        }

        $this->inscricao->loadMissing('ciclo:id,regras_pontuacao');

        $regrasRaw = is_string($this->inscricao->ciclo?->regras_pontuacao)
            ? json_decode($this->inscricao->ciclo->regras_pontuacao, true)
            : ($this->inscricao->ciclo?->regras_pontuacao ?? []);

        $detalhes = is_string($this->inscricao->pontuacao_detalhes)
            ? json_decode($this->inscricao->pontuacao_detalhes, true)
            : ($this->inscricao->pontuacao_detalhes ?? []);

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

                $valores = array_map('trim', explode(',', (string) $valor));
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

        $this->dispatch('load-quick-view', [
            'title'           => 'Mapa de Regras do Ciclo',
            'subtitle'        => 'Critérios avaliados para a pontuação',
            'icon'            => 'ph-list-numbers',
            'maxWidth'        => 'xl',
            'allowFullscreen' => true,
            'data'            => [
                'Critérios e Acertos do Candidato' => $html,
            ],
        ]);
    }

    public function render()
    {
        $this->inscricao->loadMissing([
            'unidade:id,nome,estado',
            'curso:id,nome',
            'turno:id,nome',
            'statusInscricao:id,nome,cor',
            'ciclo:id,nome,tipo_ciclo,slug_projeto,status_documentacao_id,regras_pontuacao',
        ]);

        $todosStatus = $this->inscricao->ciclo_id
            ? Cache::remember("ciclo_status_pipeline_{$this->inscricao->ciclo_id}", 300, function () {
                $pipeline = $this->inscricao->ciclo
                    ? $this->inscricao->ciclo->statusPipeline()->get(['status_inscricoes.id', 'status_inscricoes.nome', 'status_inscricoes.cor'])
                    : collect();

                return $pipeline->isNotEmpty()
                    ? $pipeline
                    : StatusInscricao::orderBy('nome')->get(['id', 'nome', 'cor']);
            })
            : Cache::remember('period_status_disponiveis_cor', 300, fn() => StatusInscricao::orderBy('nome')->get(['id', 'nome', 'cor']));

        $carregarCatalogosEdicao = $this->modoEdicaoAssistida;

        return view('livewire.registration.registration-details', [
            'todosStatus' => $todosStatus,
            'unidadesDb'  => $carregarCatalogosEdicao
                ? Cache::remember('reg_details_unidades_ativas_v1', 300, fn() => Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->get(['id', 'nome', 'estado']))
                : collect(),
            'cursosDb'    => $carregarCatalogosEdicao
                ? Cache::remember('reg_details_cursos_ativos_v1', 300, fn() => Curso::whereIn('status', ['Ativo', '1', true])->orderBy('nome')->get(['id', 'nome']))
                : collect(),
            'turnosDb'    => $carregarCatalogosEdicao
                ? Cache::remember('reg_details_turnos_v1', 300, fn() => Turno::orderBy('nome')->get(['id', 'nome']))
                : collect(),
        ]);
    }
}