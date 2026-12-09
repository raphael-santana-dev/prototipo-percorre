<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use App\Models\Ciclo;
use App\Models\Curso;
use App\Models\Inscricao;
use App\Models\OfertaVaga;
use App\Models\StatusInscricao;
use App\Modules\Matricula\Domain\Models\DocumentoExigido;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Layout('components.layouts.app')]
#[Title('Novo Ciclo - Administrativo')]
class PeriodCreate extends Component
{
    use ValidaAcesso;

    public int $passoAtual = 1;
    public ?int $cicloIdEmEdicao = null;
    public ?int $cicloCriadoId = null;

    public $nome = '';
    public $ano;
    public $semestre;
    public $data_inicio = '';
    public $data_fim = '';
    public $data_inicio_matricula = '';
    public $data_fim_matricula = '';
    public bool $status = false;
    public array $datasMetricas = [];

    public string $tipo_ciclo = 'regular';
    public ?string $slug_projeto = null;

    public array $unidadesSelecionadas = [];
    public array $cursosSelecionados = [];
    public array $turnosSelecionados = [];

    public array $ofertasVagas = [];

    public array $statusSelecionados = [];
    public $novoStatusSelecionado = '';
    public $status_documentacao_id = '';
    public bool $liberar_acesso_estudante = false;
    public $status_acesso_estudante_id = '';

    public array $documentosExigidos = [];

    public array $breadcrumbs = [];

    private ?array $turnosPorUCMemo = null;

    public function mount(): void
    {
        $this->autorizarTela('inscricao.ciclo.criar', 'cadastro de novo ciclo');

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Ciclos de Inscrições', 'url' => route('ciclos.index')],
            ['label' => 'Novo Ciclo', 'url' => null],
        ];

        $this->inicializarEstado();
    }

    public function reiniciarWizard(): void
    {
        $this->resetValidation();
        $this->reset([
            'nome', 'data_inicio', 'data_fim', 'status', 'status_documentacao_id',
            'liberar_acesso_estudante', 'status_acesso_estudante_id',
            'data_inicio_matricula', 'data_fim_matricula', 'datasMetricas', 'tipo_ciclo', 'slug_projeto',
            'unidadesSelecionadas', 'cursosSelecionados', 'turnosSelecionados',
            'ofertasVagas', 'statusSelecionados', 'novoStatusSelecionado', 'documentosExigidos',
            'cicloCriadoId', 'cicloIdEmEdicao',
        ]);

        $this->inicializarEstado();
    }

    private function inicializarEstado(): void
    {
        $this->tipo_ciclo = 'regular';
        $this->ano        = date('Y');
        $this->semestre   = date('n') <= 6 ? 1 : 2;
        $this->passoAtual = 1;

        $this->statusSelecionados = Cache::remember('period_status_iniciais_3', 600, fn() =>
            StatusInscricao::orderBy('id')->take(3)->pluck('id')->map(fn($v) => (string) $v)->all()
        );
    }

    private function limparCachesCiclos(): void
    {
        Cache::forget('ciclos_anos_disponiveis');
        Cache::forget('filtros_registration_arr');
        Cache::forget('kanban_ciclos_lista');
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

    public function proximoPasso(): void
    {
        if (!$this->autorizarAcao('inscricao.ciclo.criar', 'configurar e salvar novo ciclo')) {
            return;
        }

        if ($this->passoAtual === 1) {
            if ($this->tipo_ciclo === 'customizado') {
                $this->slug_projeto = Str::slug((string) ($this->slug_projeto ?: $this->nome));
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

    public function passoAnterior(): void
    {
        if ($this->passoAtual > 1) {
            $this->passoAtual--;
        }
    }

    public function irParaPasso(int $passo): void
    {
        if ($passo < $this->passoAtual || $this->cicloIdEmEdicao) {
            if ($passo === 3 && empty($this->ofertasVagas) && !empty($this->turnosSelecionados)) {
                $this->sincronizarCombinacoesVagas();
            }
            $this->passoAtual = $passo;
        }
    }

    private function salvarPasso1Parcial(): void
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
                ->all();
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
                $dados['slug']         = Str::slug($nomeFinal) . '-' . time();
                $ciclo                 = Ciclo::create($dados);
                $this->cicloIdEmEdicao = $ciclo->id;
                $this->cicloCriadoId   = $ciclo->id;
            }
        });

        $this->limparCachesCiclos();
    }

    private function salvarPasso2Parcial(): void
    {
        if (!$this->cicloIdEmEdicao) return;

        $ciclo = Ciclo::select(['id'])->findOrFail($this->cicloIdEmEdicao);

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

    private function sincronizarCombinacoesVagas(): void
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

        $unidadesSet  = array_flip(array_map('strval', $this->unidadesSelecionadas));
        $cursosSet    = array_flip(array_map('strval', $this->cursosSelecionados));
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

    private function salvarPasso3Parcial(): void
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
                    'meta'       => ($oferta['meta'] !== '' && $oferta['meta'] !== null) ? (int) $oferta['meta'] : null,
                    'idade_min'  => ($oferta['idade_min'] !== '' && $oferta['idade_min'] !== null) ? (int) $oferta['idade_min'] : null,
                    'idade_max'  => ($oferta['idade_max'] !== '' && $oferta['idade_max'] !== null) ? (int) $oferta['idade_max'] : null,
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

    private function salvarPasso4Parcial(): void
    {
        if (!$this->cicloIdEmEdicao) return;

        $ciclo      = Ciclo::select(['id'])->findOrFail($this->cicloIdEmEdicao);
        $syncStatus = [];
        foreach ($this->statusSelecionados as $index => $statusId) {
            $syncStatus[$statusId] = ['ordem' => $index + 1];
        }
        $ciclo->statusPipeline()->sync($syncStatus);
    }

    private function salvarPasso5Final(): void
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

    public function adicionarStatusPipeline(): void
    {
        if (!empty($this->novoStatusSelecionado) && !in_array((string) $this->novoStatusSelecionado, array_map('strval', $this->statusSelecionados), true)) {
            $this->statusSelecionados[] = (string) $this->novoStatusSelecionado;
        }
        $this->novoStatusSelecionado = '';
    }

    public function atualizarOrdemStatus($ordemIds): void
    {
        $this->statusSelecionados = array_values(array_map('strval', (array) $ordemIds));

        if ($this->cicloIdEmEdicao && $this->passoAtual === 4) {
            $this->salvarPasso4Parcial();
        }
    }

    public function removerStatusPipeline($id): void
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

        $this->statusSelecionados = array_values(array_filter(
            array_map('strval', $this->statusSelecionados),
            fn($st) => $st !== (string) $id
        ));

        if ($this->cicloIdEmEdicao && $this->passoAtual === 4) {
            $this->salvarPasso4Parcial();
        }
    }

    public function addDocumento(): void
    {
        $this->documentosExigidos[] = ['id' => null, 'nome' => '', 'descricao' => '', 'is_obrigatorio' => true];
    }

    public function removeDocumento($index): void
    {
        unset($this->documentosExigidos[$index]);
        $this->documentosExigidos = array_values($this->documentosExigidos);
    }

    public function render()
    {
        $precisaEstrutura = $this->passoAtual === 2;
        $precisaStatus    = in_array($this->passoAtual, [4, 5], true);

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

        return view('livewire.period.period-create', [
            'unidadesDb'               => $unidadesDb,
            'cursosDb'                 => $cursosDb,
            'turnosPorUnidadeCursoMap' => $turnosPorUnidadeCursoMap,
            'statusDisponiveis'        => $statusDisponiveis,
        ]);
    }
}