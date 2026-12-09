<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use App\Models\Ciclo;
use App\Models\Curso;
use App\Models\StatusInscricao;
use App\Models\Inscricao;
use App\Models\OfertaVaga;
use App\Models\CampoFormulario;
use App\Modules\Matricula\Domain\Models\DocumentoExigido;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Ciclos - Administrativo')]
class PeriodManager extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    public $modalAberto = false;
    public int $passoAtual = 1;
    public ?int $cicloIdEmEdicao = null;
    public $data_inicio_matricula = '';
    public $data_fim_matricula = '';
    public $nome, $ano, $semestre, $data_inicio, $data_fim, $status = false;
    public array $datasMetricas = [];

    public string $tipo_ciclo = 'regular';
    public ?string $slug_projeto = null;

    public array $unidadesSelecionadas = [];
    public array $cursosSelecionados = [];
    public array $turnosSelecionados = [];
    public $activeUnidadeId = null;
    public $activeCursoId = null;

    public array $ofertasVagas = [];

    public array $statusSelecionados = [];
    public $novoStatusSelecionado = '';
    public $status_documentacao_id = '';
    public bool $liberar_acesso_estudante = false;
    public $status_acesso_estudante_id = '';

    public array $documentosExigidos = [];

    public ?int $cicloCriadoId = null;

    public $modelClass = Ciclo::class;
    public array $breadcrumbs = [];

    public $filtroNome = '';
    public $filtro_ano = '';
    public $filtro_semestre = '';
    public $filtro_status = '';
    public $ordenacao = 'recentes';

    public array $selecionadas = [];
    public bool $unicoAtivo = true;

    private ?array $turnosPorUCMemo = null;

    public function mount()
    {
        $this->autorizarTela('inscricao.ciclo.listar', 'ciclos de inscrição');
        $this->breadcrumbs = BreadcrumbHelper::generate();
        $this->permiteGrid = true;
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtroNome', 'filtro_ano', 'filtro_semestre', 'filtro_status', 'ordenacao'], true)) {
            $this->resetPage();
            $this->desmarcarTodas();
        }
    }

    public function updatedUnidadesSelecionadas(): void
    {
        $ativas = array_values(array_unique(array_map('strval', $this->unidadesSelecionadas)));
        $this->unidadesSelecionadas = $ativas;

        $this->cursosSelecionados = array_values(array_filter($this->cursosSelecionados, function ($v) use ($ativas) {
            [$uId] = explode('-', (string) $v, 2);
            return in_array($uId, $ativas, true);
        }));

        $this->turnosSelecionados = array_values(array_filter($this->turnosSelecionados, function ($v) use ($ativas) {
            [$uId] = explode('-', (string) $v, 3);
            return in_array($uId, $ativas, true);
        }));
    }

    public function updatedCursosSelecionados(): void
    {
        $cursosAtivos = array_values(array_unique(array_map('strval', $this->cursosSelecionados)));
        $this->cursosSelecionados = $cursosAtivos;

        foreach ($cursosAtivos as $cKey) {
            if (str_contains($cKey, '-')) {
                [$uId] = explode('-', $cKey, 2);
                if (!in_array($uId, $this->unidadesSelecionadas, true)) {
                    $this->unidadesSelecionadas[] = $uId;
                }
            }
        }

        $this->turnosSelecionados = array_values(array_filter($this->turnosSelecionados, function ($v) use ($cursosAtivos) {
            $p = explode('-', (string) $v);
            return count($p) === 3 && in_array("{$p[0]}-{$p[1]}", $cursosAtivos, true);
        }));
    }

    public function updatedTurnosSelecionados(): void
    {
        $this->turnosSelecionados = array_values(array_unique(array_map('strval', $this->turnosSelecionados)));

        foreach ($this->turnosSelecionados as $tKey) {
            $p = explode('-', (string) $tKey);
            if (count($p) === 3) {
                [$uId, $cId] = $p;
                $chaveCurso = "{$uId}-{$cId}";
                if (!in_array($uId, $this->unidadesSelecionadas, true)) {
                    $this->unidadesSelecionadas[] = $uId;
                }
                if (!in_array($chaveCurso, $this->cursosSelecionados, true)) {
                    $this->cursosSelecionados[] = $chaveCurso;
                }
            }
        }
    }

    private function obterMapaTurnosPorUnidadeCurso(): array
    {
        if ($this->turnosPorUCMemo !== null) {
            return $this->turnosPorUCMemo;
        }

        return $this->turnosPorUCMemo = Cache::remember('period_turnos_por_unidade_curso_v1', 300, function () {
            $turnosAtivos = Turno::where('status', true)
                ->orderBy('horario_inicio')
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->keyBy('id');

            $mapa = [];
            if (Schema::hasTable('unidade_curso_turno')) {
                $linhas = DB::table('unidade_curso_turno')->get(['unidade_id', 'curso_id', 'turno_id']);

                foreach ($linhas as $row) {
                    if ($turnosAtivos->has($row->turno_id)) {
                        $t = $turnosAtivos->get($row->turno_id);
                        $mapa["{$row->unidade_id}-{$row->curso_id}"][$t->id] = [
                            'id'   => $t->id,
                            'nome' => $t->nome,
                        ];
                    }
                }
            }

            foreach ($mapa as $k => $lista) {
                $mapa[$k] = array_values($lista);
            }

            return $mapa;
        });
    }

    /**
     * Retorna os turnos habilitados para o par (Unidade, Curso) usando o mapa cacheado (sem N+1).
     */
    public function obterTurnosDoCursoNaUnidade(int $unidadeId, int $cursoId): Collection
    {
        $mapa  = $this->obterMapaTurnosPorUnidadeCurso();
        $chave = "{$unidadeId}-{$cursoId}";

        if (!empty($mapa[$chave])) {
            return collect($mapa[$chave])->map(fn($t) => (object) $t);
        }

        $cursos = Cache::remember('period_cursos_ativos_rel', 300, fn() =>
            Curso::with(['unidades:id', 'turnosVinculados:id,nome'])
                ->whereIn('status', ['Ativo', '1', true])
                ->orderBy('nome')
                ->get(['id', 'nome'])
        );

        $curso = $cursos->firstWhere('id', $cursoId);
        return $curso ? $curso->turnosVinculados : collect();
    }

    private function limparCachesCiclos(): void
    {
        Cache::forget('ciclos_anos_disponiveis');
        Cache::forget('filtros_registration_arr');
        Cache::forget('kanban_ciclos_lista');
    }

    public function limparFiltros()
    {
        $this->reset(['filtroNome', 'filtro_ano', 'filtro_semestre', 'filtro_status', 'ordenacao']);
        $this->resetPage();
        $this->desmarcarTodas();
    }

    public function desmarcarTodas()
    {
        $this->selecionadas = [];
    }

    public function toggleStatus($id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.status', 'alterar status do ciclo')) {
            return;
        }

        $ciclo      = Ciclo::findOrFail($id);
        $novoStatus = !$ciclo->status;

        DB::transaction(function () use ($ciclo, $novoStatus) {
            if ($novoStatus && ($ciclo->tipo_ciclo ?? 'regular') === 'regular') {
                Ciclo::where('tipo_ciclo', 'regular')
                    ->where('id', '!=', $ciclo->id)
                    ->update(['status' => false]);
            }

            $ciclo->update(['status' => $novoStatus]);
        });

        $this->limparCachesCiclos();
        $this->dispatch('sucesso', msg: 'Status do ciclo atualizado com sucesso!');
    }

    public function abrirModal()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.criar', 'criar novo ciclo')) {
            return;
        }

        $this->resetValidation();
        $this->reset([
            'nome', 'ano', 'semestre', 'data_inicio', 'data_fim', 'status', 'status_documentacao_id',
            'liberar_acesso_estudante', 'status_acesso_estudante_id',
            'data_inicio_matricula', 'data_fim_matricula', 'datasMetricas', 'tipo_ciclo', 'slug_projeto',
            'unidadesSelecionadas', 'cursosSelecionados', 'turnosSelecionados',
            'ofertasVagas', 'statusSelecionados', 'documentosExigidos',
            'activeUnidadeId', 'activeCursoId', 'cicloCriadoId', 'cicloIdEmEdicao',
        ]);

        $this->tipo_ciclo = 'regular';
        $this->ano        = date('Y');
        $this->semestre   = date('n') <= 6 ? 1 : 2;
        $this->passoAtual = 1;

        $this->statusSelecionados = Cache::remember('period_status_iniciais_3', 600, fn() =>
            StatusInscricao::orderBy('id')->take(3)->pluck('id')->map(fn($v) => (string) $v)->all()
        );

        $this->modalAberto = true;
    }

    public function proximoPasso()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.criar', 'configurar e salvar novo ciclo')) {
            return;
        }

        if ($this->passoAtual === 1) {
            if ($this->tipo_ciclo === 'customizado') {
                $this->slug_projeto = Str::slug($this->slug_projeto ?: $this->nome);
            } else {
                $this->slug_projeto = null;
            }

            $rules = [
                'ano'          => 'required|integer|min:2020',
                'semestre'     => 'required|integer|in:1,2',
                'data_inicio'  => 'required|date',
                'data_fim'     => 'required|date|after:data_inicio',
                'tipo_ciclo'   => 'required|in:regular,customizado',
                'slug_projeto' => [
                    'nullable',
                    'required_if:tipo_ciclo,customizado',
                    'regex:/^[a-z0-9\-]+$/',
                    Rule::unique('ciclos', 'slug_projeto')->ignore($this->cicloIdEmEdicao),
                ],
            ];

            $messages = [
                'slug_projeto.required_if' => 'Para ciclos customizados, informe o slug (identificador da URL).',
                'slug_projeto.unique'      => 'Este endereço de projeto já está em uso por outro ciclo.',
                'slug_projeto.regex'       => 'O slug deve conter apenas letras minúsculas, números e hífens.',
            ];

            foreach ($this->datasMetricas as $idx => $dm) {
                $rules["datasMetricas.{$idx}.nome"]        = 'required|string|max:150';
                $rules["datasMetricas.{$idx}.data_inicio"] = 'required|date|after_or_equal:data_inicio';
                $rules["datasMetricas.{$idx}.data_fim"]    = "nullable|date|after_or_equal:datasMetricas.{$idx}.data_inicio";

                $messages["datasMetricas.{$idx}.nome.required"]              = 'Informe a descrição deste intervalo.';
                $messages["datasMetricas.{$idx}.data_inicio.required"]       = 'A data inicial (De) é obrigatória.';
                $messages["datasMetricas.{$idx}.data_inicio.after_or_equal"] = 'A data inicial (De) não pode ser anterior à abertura do ciclo.';
                $messages["datasMetricas.{$idx}.data_fim.after_or_equal"]    = 'A data final (Até) deve ser igual ou posterior à data inicial (De).';
            }

            $this->validate($rules, $messages);
            $this->salvarPasso1Parcial();
        } elseif ($this->passoAtual === 2) {
            $this->salvarPasso2Parcial();
            $this->sincronizarCombinacoesVagas();
        } elseif ($this->passoAtual === 3) {
            $this->salvarPasso3Parcial();
        } elseif ($this->passoAtual === 4) {
            $this->salvarPasso4Parcial();
        } elseif ($this->passoAtual === 5) {
            $this->salvarPasso5Final();
        }

        if ($this->passoAtual < 6) {
            $this->passoAtual++;
        }
    }

    public function passoAnterior()
    {
        if ($this->passoAtual > 1) {
            $this->passoAtual--;
        }
    }

    public function irParaPasso(int $passo)
    {
        if ($passo < $this->passoAtual || $this->cicloIdEmEdicao) {
            $this->passoAtual = $passo;
        }
    }

    private function salvarPasso1Parcial()
    {
        $nomeFinal = trim((string) $this->nome);
        if ($nomeFinal === '') {
            $nomeFinal = "{$this->ano} - {$this->semestre}º Semestre";
        }

        $dados = [
            'nome'                     => $nomeFinal,
            'tipo_ciclo'               => $this->tipo_ciclo,
            'slug_projeto'             => $this->tipo_ciclo === 'customizado' ? $this->slug_projeto : null,
            'ano'                      => $this->ano,
            'semestre'                 => $this->semestre,
            'data_inicio'              => $this->data_inicio,
            'data_fim'                 => $this->data_fim,
            'status'                   => (bool) $this->status,
            'data_inicio_matricula'    => !empty($this->data_inicio_matricula) ? $this->data_inicio_matricula : null,
            'data_fim_matricula'       => !empty($this->data_fim_matricula) ? $this->data_fim_matricula : null,
            'liberar_acesso_estudante' => (bool) $this->liberar_acesso_estudante,
        ];

        $temDatasMetricas = Cache::remember('schema_ciclos_has_datas_metricas', 3600, fn() => Schema::hasColumn('ciclos', 'datas_metricas'));
        if ($temDatasMetricas) {
            $dados['datas_metricas'] = collect($this->datasMetricas)
                ->map(fn($item) => [
                    'id'          => $item['id'] ?? (string) Str::uuid(),
                    'nome'        => trim((string) ($item['nome'] ?? '')),
                    'data_inicio' => $item['data_inicio'] ?: null,
                    'data_fim'    => !empty($item['data_fim']) ? $item['data_fim'] : null,
                ])
                ->filter(fn($item) => $item['nome'] !== '' && !empty($item['data_inicio']))
                ->values()
                ->toArray();
        }

        DB::transaction(function () use ($dados, $nomeFinal) {
            if ($this->status && $this->tipo_ciclo === 'regular') {
                Ciclo::where('tipo_ciclo', 'regular')
                    ->when($this->cicloIdEmEdicao, fn($q) => $q->where('id', '!=', $this->cicloIdEmEdicao))
                    ->update(['status' => false]);
            }

            if ($this->cicloIdEmEdicao) {
                Ciclo::where('id', $this->cicloIdEmEdicao)->update($dados);
            } else {
                $dados['slug'] = Str::slug($nomeFinal) . '-' . time();
                $ciclo = Ciclo::create($dados);
                $this->cicloIdEmEdicao = $ciclo->id;
                $this->cicloCriadoId   = $ciclo->id;
            }
        });

        $this->limparCachesCiclos();
    }

    private function salvarPasso2Parcial()
    {
        if (!$this->cicloIdEmEdicao) return;

        $ciclo = Ciclo::findOrFail($this->cicloIdEmEdicao);

        $unidadesUnicas = collect($this->unidadesSelecionadas)->map(fn($v) => (int) $v)->unique()->filter()->values()->all();
        $cursosUnicos   = collect($this->cursosSelecionados)->map(fn($v) => (int) (explode('-', (string) $v)[1] ?? $v))->unique()->filter()->values()->all();
        $turnosUnicos   = collect($this->turnosSelecionados)->map(fn($v) => (int) (explode('-', (string) $v)[2] ?? $v))->unique()->filter()->values()->all();

        DB::transaction(function () use ($ciclo, $unidadesUnicas, $cursosUnicos, $turnosUnicos) {
            $ciclo->unidades()->sync($unidadesUnicas);
            $ciclo->cursos()->sync($cursosUnicos);
            $ciclo->turnos()->sync($turnosUnicos);
        });
    }

    public function adicionarDataMetrica(): void
    {
        $this->datasMetricas[] = [
            'id'          => (string) Str::uuid(),
            'nome'        => '',
            'data_inicio' => '',
            'data_fim'    => '',
        ];
    }

    public function removerDataMetrica(int $index): void
    {
        unset($this->datasMetricas[$index]);
        $this->datasMetricas = array_values($this->datasMetricas);
    }

    private function sincronizarCombinacoesVagas()
    {
        $unidadesMap = Cache::remember('period_unidades_map_v1', 300, fn() => Unidade::pluck('nome', 'id')->all());
        $cursosMap   = Cache::remember('period_cursos_map_v1', 300, fn() => Curso::pluck('nome', 'id')->all());
        $turnosMap   = Cache::remember('period_turnos_map_v1', 300, fn() => Turno::pluck('nome', 'id')->all());

        $ofertasExistentes = [];
        foreach ($this->ofertasVagas as $oferta) {
            if (!empty($oferta['unidade_id']) && !empty($oferta['curso_id']) && !empty($oferta['turno_id'])) {
                $key = $oferta['unidade_id'] . '-' . $oferta['curso_id'] . '-' . $oferta['turno_id'];
                $ofertasExistentes[$key] = $oferta;
            }
        }

        $unidadesSet = array_flip(array_map('strval', $this->unidadesSelecionadas));
        $cursosSet   = array_flip(array_map('strval', $this->cursosSelecionados));
        $novasOfertas = [];

        foreach ($this->turnosSelecionados as $combo) {
            $parts = explode('-', (string) $combo);
            if (count($parts) !== 3) continue;

            [$uId, $cId, $tId] = $parts;

            if (!isset($unidadesSet[(string) $uId]) || !isset($cursosSet["{$uId}-{$cId}"])) continue;

            $nomeCurso = $cursosMap[$cId] ?? null;
            $nomeTurno = $turnosMap[$tId] ?? null;
            if (!$nomeCurso || !$nomeTurno) continue;

            if (isset($ofertasExistentes[$combo])) {
                $novasOfertas[] = array_merge($ofertasExistentes[$combo], [
                    'unidade_nome' => $unidadesMap[$uId] ?? 'Unidade',
                    'curso_nome'   => $nomeCurso,
                    'turno_nome'   => $nomeTurno,
                ]);
            } else {
                $novasOfertas[] = [
                    'unidade_id'   => (string) $uId,
                    'unidade_nome' => $unidadesMap[$uId] ?? 'Unidade',
                    'curso_id'     => (string) $cId,
                    'curso_nome'   => $nomeCurso,
                    'turno_id'     => (string) $tId,
                    'turno_nome'   => $nomeTurno,
                    'vagas'        => '',
                    'meta'         => '',
                    'idade_min'    => '',
                    'idade_max'    => '',
                ];
            }
        }

        $this->ofertasVagas = $novasOfertas;
    }

    private function salvarPasso3Parcial()
    {
        if (!$this->cicloIdEmEdicao) return;

        $agora = now();
        $lote  = [];

        foreach ($this->ofertasVagas as $oferta) {
            if (!empty($oferta['curso_id']) && !empty($oferta['unidade_id']) && !empty($oferta['turno_id'])) {
                $lote[] = [
                    'ciclo_id'   => $this->cicloIdEmEdicao,
                    'unidade_id' => (int) $oferta['unidade_id'],
                    'curso_id'   => (int) $oferta['curso_id'],
                    'turno_id'   => (int) $oferta['turno_id'],
                    'vagas'      => (int) ($oferta['vagas'] ?? 0),
                    'meta'       => !empty($oferta['meta']) ? (int) $oferta['meta'] : null,
                    'idade_min'  => !empty($oferta['idade_min']) ? (int) $oferta['idade_min'] : null,
                    'idade_max'  => !empty($oferta['idade_max']) ? (int) $oferta['idade_max'] : null,
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ];
            }
        }

        DB::transaction(function () use ($lote) {
            OfertaVaga::where('ciclo_id', $this->cicloIdEmEdicao)->delete();
            if (!empty($lote)) {
                OfertaVaga::insert($lote);
            }
        });
    }

    private function salvarPasso4Parcial()
    {
        if (!$this->cicloIdEmEdicao) return;

        $ciclo = Ciclo::findOrFail($this->cicloIdEmEdicao);
        $syncStatus = [];
        foreach ($this->statusSelecionados as $index => $statusId) {
            $syncStatus[$statusId] = ['ordem' => $index + 1];
        }
        $ciclo->statusPipeline()->sync($syncStatus);
    }

    private function salvarPasso5Final()
    {
        if (!$this->cicloIdEmEdicao) return;

        $colunasStatus = Cache::remember('schema_ciclos_status_cols', 3600, fn() => [
            'doc'    => Schema::hasColumn('ciclos', 'status_documentacao_id'),
            'acesso' => Schema::hasColumn('ciclos', 'status_acesso_estudante_id'),
        ]);

        $updatesStatusCiclo = [];
        if ($colunasStatus['doc']) {
            $updatesStatusCiclo['status_documentacao_id'] = !empty($this->status_documentacao_id) ? (int) $this->status_documentacao_id : null;
        }
        if ($colunasStatus['acesso']) {
            $updatesStatusCiclo['status_acesso_estudante_id'] = !empty($this->status_acesso_estudante_id) ? (int) $this->status_acesso_estudante_id : null;
        }

        DB::transaction(function () use ($updatesStatusCiclo) {
            if (!empty($updatesStatusCiclo)) {
                Ciclo::where('id', $this->cicloIdEmEdicao)->update($updatesStatusCiclo);
            }

            foreach ($this->documentosExigidos as $docData) {
                if (!empty(trim((string) ($docData['nome'] ?? '')))) {
                    DocumentoExigido::updateOrCreate(
                        ['id' => $docData['id'] ?? null, 'ciclo_id' => $this->cicloIdEmEdicao],
                        [
                            'nome'           => trim((string) $docData['nome']),
                            'descricao'      => $docData['descricao'] ?? '',
                            'is_obrigatorio' => (bool) ($docData['is_obrigatorio'] ?? false),
                        ]
                    );
                }
            }
        });

        $this->cicloCriadoId = $this->cicloIdEmEdicao;
        $this->limparCachesCiclos();
        $this->dispatch('sucesso', msg: 'Ciclo configurado com sucesso!');
    }

    public function setActiveUnidade($id)
    {
        $this->activeUnidadeId = $id;
        $this->activeCursoId   = null;
    }

    public function setActiveCurso($id)
    {
        $this->activeCursoId = $id;
    }

    public function adicionarStatusPipeline()
    {
        if (!empty($this->novoStatusSelecionado) && !in_array($this->novoStatusSelecionado, $this->statusSelecionados)) {
            $this->statusSelecionados[] = $this->novoStatusSelecionado;
        }
        $this->novoStatusSelecionado = '';
    }

    public function atualizarOrdemStatus($ordemIds)
    {
        $this->statusSelecionados = $ordemIds;

        if ($this->cicloIdEmEdicao && $this->passoAtual === 4) {
            $this->salvarPasso4Parcial();
        }
    }

    public function removerStatusPipeline($id)
    {
        if ($this->cicloIdEmEdicao) {
            $emUso = Inscricao::where('ciclo_id', $this->cicloIdEmEdicao)
                ->where('status_inscricao_id', $id)
                ->exists();

            if ($emUso) {
                $this->dispatch('erro', msg: 'Ação Bloqueada: Já existem candidatos inscritos neste ciclo ocupando este status.');
                return;
            }
        }

        $this->statusSelecionados = array_values(array_diff($this->statusSelecionados, [$id]));

        if ($this->cicloIdEmEdicao && $this->passoAtual === 4) {
            $this->salvarPasso4Parcial();
        }
    }

    public function addDocumento()
    {
        $this->documentosExigidos[] = ['id' => null, 'nome' => '', 'descricao' => '', 'is_obrigatorio' => true];
    }

    public function removeDocumento($index)
    {
        unset($this->documentosExigidos[$index]);
        $this->documentosExigidos = array_values($this->documentosExigidos);
    }

    public function delete(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.excluir', 'excluir ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        if ($ciclo->encerrado) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Este ciclo está marcado como Encerrado e permite apenas visualização.');
            return;
        }

        $emUso = Inscricao::withTrashed()->where('ciclo_id', $id)->exists();
        if ($emUso) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Este ciclo possui inscrições vinculadas a ele e não pode ser excluído.');
            return;
        }

        $ciclo->delete();
        $this->limparCachesCiclos();

        if (($key = array_search((string) $id, $this->selecionadas, true)) !== false || ($key = array_search((int) $id, $this->selecionadas, true)) !== false) {
            unset($this->selecionadas[$key]);
            $this->selecionadas = array_values($this->selecionadas);
        }

        $this->dispatch('sucesso', msg: 'Ciclo eliminado com sucesso!');
    }

    public function toggleBloqueio(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.bloquear', 'bloquear ou desbloquear inscrições do ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        $ciclo->bloqueado = !$ciclo->bloqueado;
        $ciclo->save();

        $msg = $ciclo->bloqueado ? 'Ciclo bloqueado! Inscrições congeladas para alteração direta.' : 'Ciclo desbloqueado com sucesso!';
        $this->dispatch('sucesso', msg: $msg);
    }

    public function toggleEncerrado(int $id): void
    {
        if (!$this->autorizarAcao('inscricao.ciclo.encerrar', 'encerrar ou reabrir edição do ciclo')) {
            return;
        }

        $ciclo = Ciclo::findOrFail($id);
        $ciclo->encerrado = !$ciclo->encerrado;
        $ciclo->save();

        $msg = $ciclo->encerrado
            ? 'Ciclo encerrado! A edição das configurações do ciclo e do formulário foi bloqueada (inscrições permanecem editáveis).'
            : 'Ciclo reaberto para edições de configuração!';
        $this->dispatch('sucesso', msg: $msg);
    }

    public function duplicar(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.duplicar', 'duplicar ciclo')) {
            return;
        }

        DB::transaction(function () use ($id) {
            $cicloOriginal = Ciclo::with(['cursos:id', 'statusPipeline:id', 'unidades:id', 'turnos:id'])->findOrFail($id);
            $novoCiclo = $cicloOriginal->replicate();
            $novoCiclo->nome = $cicloOriginal->nome . ' (Cópia)';
            $novoCiclo->slug = Str::slug($novoCiclo->nome) . '-' . time();
            if ($novoCiclo->slug_projeto) {
                $novoCiclo->slug_projeto = $novoCiclo->slug_projeto . '-copia-' . rand(10, 99);
            }
            $novoCiclo->status = false;
            $novoCiclo->save();

            $novoCiclo->cursos()->sync($cicloOriginal->cursos->pluck('id')->all());
            $novoCiclo->unidades()->sync($cicloOriginal->unidades->pluck('id')->all());
            $novoCiclo->turnos()->sync($cicloOriginal->turnos->pluck('id')->all());

            if ($cicloOriginal->statusPipeline->isNotEmpty()) {
                $syncStatus = [];
                foreach ($cicloOriginal->statusPipeline as $status) {
                    $syncStatus[$status->id] = ['ordem' => $status->pivot->ordem ?? 1];
                }
                $novoCiclo->statusPipeline()->sync($syncStatus);
            }

            foreach (CampoFormulario::where('ciclo_id', $id)->get() as $campo) {
                $nc = $campo->replicate();
                $nc->ciclo_id = $novoCiclo->id;
                $nc->save();
            }

            foreach (OfertaVaga::where('ciclo_id', $id)->get() as $oferta) {
                $no = $oferta->replicate();
                $no->ciclo_id = $novoCiclo->id;
                $no->save();
            }

            foreach (DocumentoExigido::where('ciclo_id', $id)->get() as $doc) {
                $nd = $doc->replicate();
                $nd->ciclo_id = $novoCiclo->id;
                $nd->save();
            }
        });

        $this->limparCachesCiclos();
        $this->dispatch('sucesso', msg: 'Ciclo duplicado com sucesso!');
    }

    #[Renderless]
    public function showQuickView(int $id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.visualizar', 'visualizar informações rápidas do ciclo')) {
            return;
        }

        $ciclo = Ciclo::select(['id', 'nome', 'ano', 'semestre', 'data_inicio', 'data_fim', 'status', 'tipo_ciclo', 'slug_projeto'])
            ->withCount('inscricoes')
            ->with('fases')
            ->findOrFail($id);

        $urlPublica = ($ciclo->tipo_ciclo === 'customizado' && $ciclo->slug_projeto)
            ? url('/inscricao/' . $ciclo->slug_projeto)
            : url('/inscricao');

        $dadosQuickView = [
            'Status do Ciclo'       => $ciclo->status
                ? '<span class="px-2 py-1 bg-green-50 text-green-700 text-[10px] font-bold rounded border border-green-200">ATIVO</span>'
                : '<span class="px-2 py-1 bg-gray-50 text-gray-500 text-[10px] font-bold rounded border">INATIVO</span>',
            'Modalidade e Link'     => '<span class="text-xs font-bold uppercase">' . ($ciclo->tipo_ciclo === 'customizado' ? 'Projeto Customizado' : 'Processo Regular') . '</span><br><a href="' . e($urlPublica) . '" target="_blank" class="text-xs font-mono text-purpura-600 hover:underline">' . e($urlPublica) . ' ↗</a>',
            'Fase Atual Liberada'   => '<span class="px-2.5 py-1 bg-purpura-50 text-purpura-700 text-xs font-bold rounded border border-purpura-200">' . e($ciclo->fase_atual_nome) . '</span>',
            'Inscrições Realizadas' => '<span class="font-black text-xl text-purpura-600">' . $ciclo->inscricoes_count . '</span>',
        ];

        if (feature('inscricao.ciclo.detalhar') && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.ciclo.detalhar'))) {
            $dadosQuickView['Ações Extras'] = '<a href="' . route('ciclos.show', $ciclo->id) . '" class="font-bold text-purpura-600 hover:underline text-sm">Acessar Detalhes</a>';
        }

        $this->dispatch('load-quick-view', [
            'title'    => $ciclo->nome,
            'subtitle' => "Semestre {$ciclo->ano}.{$ciclo->semestre} • De " . $ciclo->data_inicio->format('d/m/Y') . ' até ' . $ciclo->data_fim->format('d/m/Y'),
            'icon'     => 'ph-calendar-check',
            'data'     => $dadosQuickView,
        ]);
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'checkbox', 'label' => '', 'sortable' => false, 'class' => 'w-10 text-center'],
            ['key' => 'id', 'label' => 'ID', 'sortable' => true],
            ['key' => 'nome', 'label' => 'Nome / Período / Fase', 'sortable' => true],
            ['key' => 'em_edicao', 'label' => 'Em Edição', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'data_inicio', 'label' => 'Abertura', 'sortable' => true],
            ['key' => 'data_fim', 'label' => 'Encerramento', 'sortable' => true],
            ['key' => 'meta', 'label' => 'Captação (Meta)', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'ocupacao', 'label' => 'Ocupação (Vagas)', 'sortable' => false, 'class' => 'text-center'],
            ['key' => 'bloqueado', 'label' => 'Bloqueio', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right'],
        ];
    }

    public function updatedOfertasVagas($value, $name)
    {
        $parts = explode('.', $name);
        if (count($parts) === 2 && $parts[1] === 'vagas' && is_numeric($value)) {
            $this->ofertasVagas[$parts[0]]['meta'] = $value * 3;
        }
    }

    private function obterIdsStatusAprovados(): array
    {
        return Cache::remember('status_ids_aprovados_selecionados', 600, function () {
            return StatusInscricao::whereIn('nome', ['Aprovado', 'Selecionado'])
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();
        });
    }

    protected function obterQueryBaseFiltrada()
    {
        $query = Ciclo::query()
            ->select([
                'ciclos.id',
                'ciclos.nome',
                'ciclos.slug',
                'ciclos.tipo_ciclo',
                'ciclos.slug_projeto',
                'ciclos.ano',
                'ciclos.semestre',
                'ciclos.data_inicio',
                'ciclos.data_fim',
                'ciclos.bloqueado',
                'ciclos.encerrado',
                'ciclos.status',
            ])
            ->with('fases');

        if (!empty($this->filtroNome)) {
            $query->where('ciclos.nome', 'ilike', '%' . $this->filtroNome . '%');
        }

        $query->when($this->filtro_ano, fn($q) => $q->where('ciclos.ano', $this->filtro_ano))
              ->when($this->filtro_semestre, fn($q) => $q->where('ciclos.semestre', $this->filtro_semestre))
              ->when($this->filtro_status !== '', fn($q) => $q->where('ciclos.status', $this->filtro_status));

        return $query;
    }

    public function render()
    {
        $idsAprovados    = $this->obterIdsStatusAprovados();
        $idsAprovadosSql = $idsAprovados ? implode(',', $idsAprovados) : '0';
        $ordenaPorInsc   = in_array($this->ordenacao, ['mais_inscritos', 'menos_inscritos'], true);

        $query = $this->obterQueryBaseFiltrada();

        if ($ordenaPorInsc) {
            $inscricoesAgg = Inscricao::query()
                ->select(
                    'ciclo_id',
                    DB::raw('COUNT(*) AS total_inscricoes'),
                    DB::raw("SUM(CASE WHEN status_inscricao_id IN ({$idsAprovadosSql}) THEN 1 ELSE 0 END) AS total_preenchidas")
                )
                ->groupBy('ciclo_id');

            $ofertasAgg = OfertaVaga::query()
                ->select(
                    'ciclo_id',
                    DB::raw('SUM(vagas) AS total_vagas'),
                    DB::raw('SUM(meta) AS total_meta')
                )
                ->groupBy('ciclo_id');

            $query->leftJoinSub($inscricoesAgg, 'i', 'i.ciclo_id', '=', 'ciclos.id')
                ->leftJoinSub($ofertasAgg, 'o', 'o.ciclo_id', '=', 'ciclos.id')
                ->addSelect([
                    DB::raw('COALESCE(i.total_inscricoes, 0) AS inscricoes_count'),
                    DB::raw('COALESCE(i.total_preenchidas, 0) AS vagas_preenchidas'),
                    DB::raw('COALESCE(o.total_vagas, 0) AS total_vagas'),
                    DB::raw('COALESCE(o.total_meta, 0) AS total_meta'),
                ])
                ->orderBy('inscricoes_count', $this->ordenacao === 'mais_inscritos' ? 'desc' : 'asc')
                ->orderBy('ciclos.id', 'desc');

            $registros = $query->paginate($this->porPagina);
        } else {
            if ($this->ordenacao === 'recentes') {
                $query->orderBy('ciclos.id', 'desc');
            } elseif ($this->ordenacao === 'nome_asc') {
                $query->orderBy('ciclos.nome', 'asc');
            } elseif ($this->ordenacao === 'nome_desc') {
                $query->orderBy('ciclos.nome', 'desc');
            } elseif ($this->ordenacaoCampo && $this->ordenacaoCampo !== 'ocupacao') {
                $query->orderBy("ciclos.{$this->ordenacaoCampo}", $this->ordenacaoDirecao);
            } else {
                $query->orderBy('ciclos.id', 'desc');
            }

            $registros = $query->paginate($this->porPagina);

            $idsPagina = $registros->getCollection()->pluck('id')->all();
            if (!empty($idsPagina)) {
                $inscStats = Inscricao::query()
                    ->whereIn('ciclo_id', $idsPagina)
                    ->select(
                        'ciclo_id',
                        DB::raw('COUNT(*) AS total_inscricoes'),
                        DB::raw("SUM(CASE WHEN status_inscricao_id IN ({$idsAprovadosSql}) THEN 1 ELSE 0 END) AS total_preenchidas")
                    )
                    ->groupBy('ciclo_id')
                    ->get()
                    ->keyBy('ciclo_id');

                $ofertaStats = OfertaVaga::query()
                    ->whereIn('ciclo_id', $idsPagina)
                    ->select(
                        'ciclo_id',
                        DB::raw('SUM(vagas) AS total_vagas'),
                        DB::raw('SUM(meta) AS total_meta')
                    )
                    ->groupBy('ciclo_id')
                    ->get()
                    ->keyBy('ciclo_id');

                foreach ($registros->getCollection() as $c) {
                    $c->inscricoes_count  = (int) ($inscStats[$c->id]->total_inscricoes ?? 0);
                    $c->vagas_preenchidas = (int) ($inscStats[$c->id]->total_preenchidas ?? 0);
                    $c->total_vagas       = (int) ($ofertaStats[$c->id]->total_vagas ?? 0);
                    $c->total_meta        = (int) ($ofertaStats[$c->id]->total_meta ?? 0);
                }
            }
        }

        $anosDisponiveis = Cache::remember('ciclos_anos_disponiveis', 300, fn() =>
            Ciclo::select('ano')->distinct()->orderBy('ano', 'desc')->pluck('ano')
        );

        $precisaEstrutura = $this->modalAberto && $this->passoAtual === 2;
        $precisaStatus    = $this->modalAberto && in_array($this->passoAtual, [4, 5], true);

        $unidadesDb = $precisaEstrutura
            ? Cache::remember('period_unidades_ativas', 300, fn() =>
                Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->get(['id', 'nome'])
            )
            : collect();

        $cursosDb = $precisaEstrutura
            ? Cache::remember('period_cursos_ativos_rel', 300, fn() =>
                Curso::with(['unidades:id', 'turnosVinculados:id,nome'])
                    ->whereIn('status', ['Ativo', '1', true])
                    ->orderBy('nome')
                    ->get(['id', 'nome'])
            )
            : collect();

        $turnosPorUnidadeCursoMap = $precisaEstrutura ? $this->obterMapaTurnosPorUnidadeCurso() : [];

        $statusDisponiveis = $precisaStatus
            ? Cache::remember('period_status_disponiveis', 300, fn() => StatusInscricao::orderBy('nome')->get(['id', 'nome']))
            : collect();

        return view('livewire.period.period-manager', [
            'registros'                => $registros,
            'anosDisponiveis'          => $anosDisponiveis,
            'unidadesDb'               => $unidadesDb,
            'cursosDb'                 => $cursosDb,
            'turnosPorUnidadeCursoMap' => $turnosPorUnidadeCursoMap,
            'statusDisponiveis'        => $statusDisponiveis,
        ]);
    }
}