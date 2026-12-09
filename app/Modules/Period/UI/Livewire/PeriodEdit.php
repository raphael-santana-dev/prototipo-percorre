<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use App\Models\Ciclo;
use App\Models\Curso;
use App\Models\Inscricao;
use App\Models\StatusInscricao;
use App\Models\OfertaVaga;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use App\Modules\Matricula\Domain\Models\DocumentoExigido;
use App\Modules\Matricula\Domain\Models\DocumentoMatricula;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use App\Traits\WithEditingLock;
use App\Traits\ValidaAcesso;

#[Layout('components.layouts.app')]
#[Title('Editar Ciclo - Administrativo')]
class PeriodEdit extends Component
{
    use WithEditingLock, ValidaAcesso;

    public $cicloId, $nome, $ano, $semestre, $data_inicio, $data_fim, $status;
    public bool $encerrado = false;
    public bool $liberar_acesso_estudante = false;
    public $status_acesso_estudante_id = '';
    public $status_documentacao_id = '';
    public $data_inicio_matricula = '';
    public $data_fim_matricula = '';
    public array $datasMetricas = [];

    public string $tipo_ciclo = 'regular';
    public ?string $slug_projeto = null;

    // Chaves independentes:
    // $unidadesSelecionadas = ['1', '2']
    // $cursosSelecionados   = ['1-3', '2-5'] ("{unidadeId}-{cursoId}")
    // $turnosSelecionados   = ['1-3-1', '1-3-2'] ("{unidadeId}-{cursoId}-{turnoId}")
    public array $unidadesSelecionadas = [];
    public array $cursosSelecionados = [];
    public array $turnosSelecionados = [];

    public array $statusSelecionados = [];
    public $novoStatusSelecionado = '';

    public array $ofertasVagas = [];
    public array $documentosExigidos = [];

    public $activeUnidadeId = null;
    public $activeCursoId = null;

    #[Computed]
    public function catalogosAcademicos(): array
    {
        return Cache::remember('period_edit_catalogos_v1', 300, function () {
            $unidades = Unidade::whereIn('status', ['Ativa', '1', true])
                ->orderBy('nome')
                ->get(['id', 'nome']);

            $cursos = Curso::with(['unidades:id', 'turnosVinculados:id,nome'])
                ->whereIn('status', ['Ativo', '1', true])
                ->orderBy('nome')
                ->get(['id', 'nome']);

            $turnos = Turno::where('status', true)
                ->orderBy('horario_inicio')
                ->orderBy('nome')
                ->get(['id', 'nome']);

            $statuses = StatusInscricao::orderBy('nome')->get(['id', 'nome']);

            $turnosAtivosMap = $turnos->keyBy('id');

            $cursosPorUnidade = [];
            foreach ($cursos as $c) {
                foreach ($c->unidades as $uRel) {
                    $cursosPorUnidade[(string) $uRel->id][] = [
                        'id'   => $c->id,
                        'nome' => $c->nome,
                    ];
                }
            }

            $turnosPorUC = [];
            if (Schema::hasTable('unidade_curso_turno')) {
                foreach (DB::table('unidade_curso_turno')->get(['unidade_id', 'curso_id', 'turno_id']) as $row) {
                    if ($turnosAtivosMap->has($row->turno_id)) {
                        $t = $turnosAtivosMap->get($row->turno_id);
                        $turnosPorUC["{$row->unidade_id}-{$row->curso_id}"][$t->id] = [
                            'id'   => $t->id,
                            'nome' => $t->nome,
                        ];
                    }
                }
            }

            foreach ($cursos as $c) {
                $fallbackTurnos = $c->turnosVinculados
                    ->map(fn($t) => ['id' => $t->id, 'nome' => $t->nome])
                    ->values()
                    ->all();

                foreach ($c->unidades as $uRel) {
                    $chave = "{$uRel->id}-{$c->id}";
                    $turnosPorUC[$chave] = empty($turnosPorUC[$chave])
                        ? $fallbackTurnos
                        : array_values($turnosPorUC[$chave]);
                }
            }

            return [
                'unidades'         => $unidades,
                'cursos'           => $cursos,
                'statuses'         => $statuses,
                'unidadesMap'      => $unidades->pluck('nome', 'id')->all(),
                'cursosMap'        => $cursos->pluck('nome', 'id')->all(),
                'turnosMap'        => $turnos->pluck('nome', 'id')->all(),
                'cursosPorUnidade' => $cursosPorUnidade,
                'turnosPorUC'      => $turnosPorUC,
            ];
        });
    }

    public function mount($id)
    {
        $this->autorizarTela('inscricao.ciclo.editar', 'edição do ciclo');

        $ciclo = Ciclo::with(['unidades:id', 'statusPipeline:id'])->findOrFail($id);

        $this->cicloId                    = $ciclo->id;
        $this->nome                       = $ciclo->nome;
        $this->tipo_ciclo                 = $ciclo->tipo_ciclo ?? 'regular';
        $this->slug_projeto               = $ciclo->slug_projeto;
        $this->ano                        = $ciclo->ano;
        $this->semestre                   = $ciclo->semestre;
        $this->data_inicio                = $ciclo->data_inicio ? $ciclo->data_inicio->format('Y-m-d\TH:i') : '';
        $this->data_fim                   = $ciclo->data_fim ? $ciclo->data_fim->format('Y-m-d\TH:i') : '';
        $this->status                     = (bool) $ciclo->status;
        $this->encerrado                  = (bool) ($ciclo->encerrado ?? false);
        $this->liberar_acesso_estudante   = (bool) ($ciclo->liberar_acesso_estudante ?? false);
        $this->status_acesso_estudante_id = $ciclo->status_acesso_estudante_id ? (string) $ciclo->status_acesso_estudante_id : '';
        $this->status_documentacao_id     = $ciclo->status_documentacao_id ? (string) $ciclo->status_documentacao_id : '';
        $this->data_inicio_matricula      = $ciclo->data_inicio_matricula ? Carbon::parse($ciclo->data_inicio_matricula)->format('Y-m-d\TH:i') : '';
        $this->data_fim_matricula         = $ciclo->data_fim_matricula ? Carbon::parse($ciclo->data_fim_matricula)->format('Y-m-d\TH:i') : '';

        $datasMetricasRaw = is_string($ciclo->datas_metricas)
            ? (json_decode($ciclo->datas_metricas, true) ?: [])
            : (is_array($ciclo->datas_metricas) ? $ciclo->datas_metricas : []);

        foreach ($datasMetricasRaw as $dm) {
            $this->datasMetricas[] = [
                'id'          => $dm['id'] ?? (string) Str::uuid(),
                'nome'        => (string) ($dm['nome'] ?? ''),
                'data_inicio' => !empty($dm['data_inicio']) ? Carbon::parse($dm['data_inicio'])->format('Y-m-d\TH:i') : '',
                'data_fim'    => !empty($dm['data_fim']) ? Carbon::parse($dm['data_fim'])->format('Y-m-d\TH:i') : '',
            ];
        }

        $this->unidadesSelecionadas = $ciclo->unidades->pluck('id')->map(fn($v) => (string) $v)->all();

        $statusOrdenados = $ciclo->statusPipeline->sortBy(fn($s) => $s->pivot->ordem ?? 999);
        $this->statusSelecionados = $statusOrdenados->pluck('id')->map(fn($v) => (string) $v)->all();

        $cat         = $this->catalogosAcademicos;
        $unidadesMap = $cat['unidadesMap'];
        $cursosMap   = $cat['cursosMap'];
        $turnosMap   = $cat['turnosMap'];

        $cursosComp = [];
        $turnosComp = [];

        $ofertas = OfertaVaga::where('ciclo_id', $id)
            ->orderBy('id', 'asc')
            ->get(['unidade_id', 'curso_id', 'turno_id', 'vagas', 'meta', 'idade_min', 'idade_max']);

        foreach ($ofertas as $oferta) {
            $uId = (string) $oferta->unidade_id;
            $cId = (string) $oferta->curso_id;
            $tId = (string) $oferta->turno_id;

            if ($uId !== '' && !in_array($uId, $this->unidadesSelecionadas, true)) {
                $this->unidadesSelecionadas[] = $uId;
            }
            if ($uId !== '' && $cId !== '') {
                $cursosComp[] = "{$uId}-{$cId}";
            }
            if ($uId !== '' && $cId !== '' && $tId !== '') {
                $turnosComp[] = "{$uId}-{$cId}-{$tId}";
            }

            $this->ofertasVagas[] = [
                'unidade_id'   => $uId,
                'unidade_nome' => $unidadesMap[$oferta->unidade_id] ?? 'Unidade',
                'curso_id'     => $cId,
                'curso_nome'   => $cursosMap[$oferta->curso_id] ?? 'Curso',
                'turno_id'     => $tId,
                'turno_nome'   => $turnosMap[$oferta->turno_id] ?? 'Turno',
                'vagas'        => $oferta->vagas,
                'meta'         => $oferta->meta,
                'idade_min'    => $oferta->idade_min,
                'idade_max'    => $oferta->idade_max,
            ];
        }

        $this->cursosSelecionados = array_values(array_unique($cursosComp));
        $this->turnosSelecionados = array_values(array_unique($turnosComp));

        if (!empty($this->unidadesSelecionadas)) {
            $this->activeUnidadeId = (int) $this->unidadesSelecionadas[0];
            $primeiroCursoDaUnidade = collect($this->cursosSelecionados)
                ->first(fn($c) => str_starts_with($c, "{$this->activeUnidadeId}-"));
            if ($primeiroCursoDaUnidade) {
                [, $cAtivo] = explode('-', $primeiroCursoDaUnidade, 2);
                $this->activeCursoId = (int) $cAtivo;
            }
        }

        $docs = DocumentoExigido::where('ciclo_id', $id)
            ->orderBy('id', 'asc')
            ->get(['id', 'nome', 'descricao', 'is_obrigatorio']);

        foreach ($docs as $doc) {
            $this->documentosExigidos[] = [
                'id'             => $doc->id,
                'nome'           => $doc->nome,
                'descricao'      => $doc->descricao,
                'is_obrigatorio' => (bool) $doc->is_obrigatorio,
            ];
        }

        $this->iniciarLockEdicao('ciclo_dados', (int) $this->cicloId, 'Dados do Ciclo', 'ciclos.index');
    }

    public function setActiveUnidade($id): void
    {
        $this->activeUnidadeId = $id;
        $this->activeCursoId   = null;
    }

    public function setActiveCurso($id): void
    {
        $this->activeCursoId = $id;
    }

    public function updatedUnidadesSelecionadas(): void
    {
        $ativas    = array_values(array_unique(array_map('strval', $this->unidadesSelecionadas)));
        $ativasSet = array_flip($ativas);

        $this->unidadesSelecionadas = $ativas;

        $this->cursosSelecionados = array_values(array_filter($this->cursosSelecionados, function ($v) use ($ativasSet) {
            [$uId] = explode('-', (string) $v, 2);
            return isset($ativasSet[$uId]);
        }));

        $this->turnosSelecionados = array_values(array_filter($this->turnosSelecionados, function ($v) use ($ativasSet) {
            [$uId] = explode('-', (string) $v, 3);
            return isset($ativasSet[$uId]);
        }));

        $this->sincronizarCombinacoesVagas();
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

    public function updatedCursosSelecionados(): void
    {
        $cursosAtivos    = array_values(array_unique(array_map('strval', $this->cursosSelecionados)));
        $cursosAtivosSet = array_flip($cursosAtivos);

        $this->cursosSelecionados = $cursosAtivos;

        foreach ($cursosAtivos as $cKey) {
            if (str_contains($cKey, '-')) {
                [$uId] = explode('-', $cKey, 2);
                if (!in_array($uId, $this->unidadesSelecionadas, true)) {
                    $this->unidadesSelecionadas[] = $uId;
                }
            }
        }

        $this->turnosSelecionados = array_values(array_filter($this->turnosSelecionados, function ($v) use ($cursosAtivosSet) {
            $p = explode('-', (string) $v);
            return count($p) === 3 && isset($cursosAtivosSet["{$p[0]}-{$p[1]}"]);
        }));

        $this->sincronizarCombinacoesVagas();
    }

    public function updatedTurnosSelecionados(): void
    {
        $this->turnosSelecionados = array_values(array_unique(array_map('strval', $this->turnosSelecionados)));

        foreach ($this->turnosSelecionados as $tKey) {
            $p = explode('-', (string) $tKey);
            if (count($p) === 3) {
                [$uId, $cId] = $p;
                $chaveCurso  = "{$uId}-{$cId}";
                if (!in_array($uId, $this->unidadesSelecionadas, true)) {
                    $this->unidadesSelecionadas[] = $uId;
                }
                if (!in_array($chaveCurso, $this->cursosSelecionados, true)) {
                    $this->cursosSelecionados[] = $chaveCurso;
                }
            }
        }

        $this->sincronizarCombinacoesVagas();
    }

    public function sincronizarCombinacoesVagas(): void
    {
        $cat         = $this->catalogosAcademicos;
        $unidadesMap = $cat['unidadesMap'];
        $cursosMap   = $cat['cursosMap'];
        $turnosMap   = $cat['turnosMap'];

        $ofertasExistentes = [];
        foreach ($this->ofertasVagas as $oferta) {
            if (!empty($oferta['unidade_id']) && !empty($oferta['curso_id']) && !empty($oferta['turno_id'])) {
                $key = "{$oferta['unidade_id']}-{$oferta['curso_id']}-{$oferta['turno_id']}";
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

            if (!isset($unidadesSet[$uId]) || !isset($cursosSet["{$uId}-{$cId}"])) continue;

            if (isset($ofertasExistentes[$combo])) {
                $novasOfertas[] = array_merge($ofertasExistentes[$combo], [
                    'unidade_nome' => $unidadesMap[$uId] ?? 'Unidade',
                    'curso_nome'   => $cursosMap[$cId] ?? 'Curso',
                    'turno_nome'   => $turnosMap[$tId] ?? 'Turno',
                ]);
            } else {
                $novasOfertas[] = [
                    'unidade_id'   => (string) $uId,
                    'unidade_nome' => $unidadesMap[$uId] ?? 'Unidade',
                    'curso_id'     => (string) $cId,
                    'curso_nome'   => $cursosMap[$cId] ?? 'Curso',
                    'turno_id'     => (string) $tId,
                    'turno_nome'   => $turnosMap[$tId] ?? 'Turno',
                    'vagas'        => 0,
                    'meta'         => null,
                    'idade_min'    => null,
                    'idade_max'    => null,
                ];
            }
        }

        $this->ofertasVagas = $novasOfertas;
    }

    public function contarTurnosDoCursoNaUnidade(int $unidadeId, int $cursoId): int
    {
        $prefixo = "{$unidadeId}-{$cursoId}-";
        $total   = 0;

        foreach ($this->turnosSelecionados as $v) {
            if (str_starts_with((string) $v, $prefixo)) {
                $total++;
            }
        }

        return $total;
    }

    public function updatedOfertasVagas($value, $name)
    {
        $parts = explode('.', $name);
        if (count($parts) === 2) {
            [$index, $campo] = $parts;

            if ($campo === 'unidade_id') {
                $this->ofertasVagas[$index]['curso_id'] = '';
                $this->ofertasVagas[$index]['turno_id'] = '';
            } elseif ($campo === 'curso_id') {
                $this->ofertasVagas[$index]['turno_id'] = '';
            } elseif ($campo === 'vagas' && is_numeric($value)) {
                $this->ofertasVagas[$index]['meta'] = (int) $value * 3;
            }
        }
    }

    public function adicionarStatusPipeline()
    {
        if (!empty($this->novoStatusSelecionado) && !in_array((string) $this->novoStatusSelecionado, array_map('strval', $this->statusSelecionados), true)) {
            $this->statusSelecionados[] = (string) $this->novoStatusSelecionado;
        }
        $this->novoStatusSelecionado = '';
    }

    public function atualizarOrdemStatus($ordemIds)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.editar', 'reordenar etapas do ciclo')) {
            return;
        }

        $this->statusSelecionados = array_values(array_map('strval', (array) $ordemIds));

        $syncStatus = [];
        foreach ($this->statusSelecionados as $index => $statusId) {
            $syncStatus[$statusId] = ['ordem' => $index + 1];
        }

        Ciclo::select(['id'])->findOrFail($this->cicloId)->statusPipeline()->sync($syncStatus);
    }

    public function removerStatusPipeline($id)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.editar', 'remover etapa do ciclo')) {
            return;
        }

        $emUso = Inscricao::where('ciclo_id', $this->cicloId)
            ->where('status_inscricao_id', $id)
            ->exists();

        if ($emUso) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Já existem inscrições neste ciclo vinculadas a este status.');
            return;
        }

        $this->statusSelecionados = array_values(array_filter(
            array_map('strval', $this->statusSelecionados),
            fn($st) => $st !== (string) $id
        ));

        $syncStatus = [];
        foreach ($this->statusSelecionados as $index => $statusId) {
            $syncStatus[$statusId] = ['ordem' => $index + 1];
        }

        Ciclo::select(['id'])->findOrFail($this->cicloId)->statusPipeline()->sync($syncStatus);
    }

    public function addOferta()
    {
        $this->ofertasVagas[] = [
            'unidade_id' => '',
            'curso_id'   => '',
            'turno_id'   => '',
            'vagas'      => 0,
            'meta'       => null,
            'idade_min'  => null,
            'idade_max'  => null,
        ];
    }

    public function removeOferta($index)
    {
        $removida = $this->ofertasVagas[$index] ?? null;
        if ($removida && !empty($removida['unidade_id']) && !empty($removida['curso_id']) && !empty($removida['turno_id'])) {
            $comboRemover = "{$removida['unidade_id']}-{$removida['curso_id']}-{$removida['turno_id']}";
            $this->turnosSelecionados = array_values(array_diff($this->turnosSelecionados, [$comboRemover]));
        }

        unset($this->ofertasVagas[$index]);
        $this->ofertasVagas = array_values($this->ofertasVagas);
    }

    public function addDocumento()
    {
        $this->documentosExigidos[] = ['id' => null, 'nome' => '', 'descricao' => '', 'is_obrigatorio' => true];
    }

    public function removeDocumento($index)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.editar', 'remover documento exigido do ciclo')) {
            return;
        }

        $docId = $this->documentosExigidos[$index]['id'] ?? null;
        if ($docId) {
            $emUso = DocumentoMatricula::where('documento_exigido_id', $docId)->exists();
            if ($emUso) {
                $this->dispatch('erro', msg: 'Ação Bloqueada: Candidatos já enviaram este documento. Excluí-lo corromperia o histórico da matrícula.');
                return;
            }
            DocumentoExigido::find($docId)?->delete();
        }

        unset($this->documentosExigidos[$index]);
        $this->documentosExigidos = array_values($this->documentosExigidos);
    }

    public function toggleEncerrado(): void
    {
        if (!$this->autorizarAcao('inscricao.ciclo.encerrar', 'encerrar ou reabrir edição do ciclo')) {
            return;
        }

        $ciclo = Ciclo::select(['id', 'encerrado'])->findOrFail($this->cicloId);
        $this->encerrado = !($ciclo->encerrado ?? false);
        $ciclo->update(['encerrado' => $this->encerrado]);

        $this->dispatch('sucesso', msg: $this->encerrado
            ? 'Ciclo marcado como Encerrado (modo somente visualização ativado).'
            : 'Ciclo reaberto para edições!');
    }

    private function limparCachesCiclo(int $cicloId): void
    {
        Cache::forget('ciclos_anos_disponiveis');
        Cache::forget('filtros_registration_arr');
        Cache::forget('kanban_ciclos_lista');
        Cache::forget("filtros_ciclo_meta_{$cicloId}");
        Cache::forget('home_inscricoes_abertas_v1');
    }

    public function salvar()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.editar', 'salvar alterações do ciclo')) {
            return;
        }

        if ($this->isLockedByOther) {
            $this->dispatch('erro', msg: "Este ciclo está sendo editado por {$this->lockOwnerName}.");
            return;
        }

        if ($this->encerrado) {
            $this->dispatch('erro', msg: 'Este ciclo está marcado como Encerrado e permite apenas visualização.');
            return;
        }

        if ($this->tipo_ciclo === 'customizado') {
            $this->slug_projeto = Str::slug((string) ($this->slug_projeto ?: $this->nome));
        } else {
            $this->slug_projeto = null;
        }

        $rules = [
            'nome'         => 'nullable|string|max:255',
            'ano'          => 'required|integer',
            'semestre'     => 'required|integer',
            'data_inicio'  => 'required|date',
            'data_fim'     => 'required|date|after:data_inicio',
            'tipo_ciclo'   => 'required|in:regular,customizado',
            'slug_projeto' => [
                'nullable',
                'required_if:tipo_ciclo,customizado',
                'regex:/^[a-z0-9\-]+$/',
                Rule::unique('ciclos', 'slug_projeto')->ignore($this->cicloId),
            ],
            'documentosExigidos.*.nome' => 'required|string|max:255',
        ];

        $messages = [
            'documentosExigidos.*.nome.required' => 'O nome do documento é obrigatório.',
            'slug_projeto.required_if'           => 'Para ciclos customizados, informe o slug da URL.',
            'slug_projeto.unique'                => 'Este slug de projeto já está em uso por outro ciclo.',
            'slug_projeto.regex'                 => 'O slug deve conter apenas letras minúsculas, números e hífens.',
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

        $cicloSalvo        = Ciclo::findOrFail($this->cicloId);
        $podeAlterarStatus = feature('inscricao.ciclo.status')
            && (auth()->user()->hasRole('dev') || auth()->user()->can('inscricao.ciclo.status'));
        $statusFinal = $podeAlterarStatus ? (bool) $this->status : (bool) $cicloSalvo->status;

        $nomeFinal = trim((string) $this->nome);
        $dadosUpdateCiclo = [
            'nome'                  => $nomeFinal === '' ? "{$this->ano} - {$this->semestre}º Semestre" : $nomeFinal,
            'tipo_ciclo'            => $this->tipo_ciclo,
            'slug_projeto'          => $this->tipo_ciclo === 'customizado' ? $this->slug_projeto : null,
            'ano'                   => $this->ano,
            'semestre'              => $this->semestre,
            'data_inicio'           => $this->data_inicio,
            'data_fim'              => $this->data_fim,
            'status'                => $statusFinal,
            'data_inicio_matricula' => !empty($this->data_inicio_matricula) ? $this->data_inicio_matricula : null,
            'data_fim_matricula'    => !empty($this->data_fim_matricula) ? $this->data_fim_matricula : null,
        ];

        $colunasExtras = Cache::remember('schema_ciclos_edit_cols_v1', 3600, fn() => [
            'status_documentacao_id'     => Schema::hasColumn('ciclos', 'status_documentacao_id'),
            'liberar_acesso_estudante'   => Schema::hasColumn('ciclos', 'liberar_acesso_estudante'),
            'status_acesso_estudante_id' => Schema::hasColumn('ciclos', 'status_acesso_estudante_id'),
            'datas_metricas'             => Schema::hasColumn('ciclos', 'datas_metricas'),
        ]);

        if ($colunasExtras['status_documentacao_id']) {
            $dadosUpdateCiclo['status_documentacao_id'] = !empty($this->status_documentacao_id) ? (int) $this->status_documentacao_id : null;
        }
        if ($colunasExtras['liberar_acesso_estudante']) {
            $dadosUpdateCiclo['liberar_acesso_estudante'] = (bool) $this->liberar_acesso_estudante;
        }
        if ($colunasExtras['status_acesso_estudante_id']) {
            $dadosUpdateCiclo['status_acesso_estudante_id'] = !empty($this->status_acesso_estudante_id) ? (int) $this->status_acesso_estudante_id : null;
        }
        if ($colunasExtras['datas_metricas']) {
            $dadosUpdateCiclo['datas_metricas'] = collect($this->datasMetricas)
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

        $unidadesUnicas = collect($this->unidadesSelecionadas)->map(fn($v) => (int) $v)->unique()->filter()->values()->all();
        $cursosUnicos   = collect($this->cursosSelecionados)->map(fn($v) => (int) (explode('-', (string) $v)[1] ?? $v))->unique()->filter()->values()->all();
        $turnosUnicos   = collect($this->turnosSelecionados)->map(fn($v) => (int) (explode('-', (string) $v)[2] ?? $v))->unique()->filter()->values()->all();

        $syncStatus = [];
        foreach ($this->statusSelecionados as $index => $statusId) {
            $syncStatus[$statusId] = ['ordem' => $index + 1];
        }

        $agora       = now();
        $loteOfertas = [];
        foreach ($this->ofertasVagas as $oferta) {
            if (!empty($oferta['curso_id']) && !empty($oferta['unidade_id']) && !empty($oferta['turno_id'])) {
                $loteOfertas[] = [
                    'ciclo_id'   => $cicloSalvo->id,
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

        DB::transaction(function () use (
            $cicloSalvo,
            $podeAlterarStatus,
            $statusFinal,
            $dadosUpdateCiclo,
            $unidadesUnicas,
            $cursosUnicos,
            $turnosUnicos,
            $syncStatus,
            $loteOfertas
        ) {
            if ($podeAlterarStatus && $statusFinal && $this->tipo_ciclo === 'regular') {
                Ciclo::where('tipo_ciclo', 'regular')
                    ->where('id', '!=', $cicloSalvo->id)
                    ->update(['status' => false]);
            }

            $cicloSalvo->update($dadosUpdateCiclo);
            $cicloSalvo->unidades()->sync($unidadesUnicas);
            $cicloSalvo->cursos()->sync($cursosUnicos);
            $cicloSalvo->turnos()->sync($turnosUnicos);
            $cicloSalvo->statusPipeline()->sync($syncStatus);

            OfertaVaga::where('ciclo_id', $cicloSalvo->id)->delete();
            if (!empty($loteOfertas)) {
                OfertaVaga::insert($loteOfertas);
            }

            foreach ($this->documentosExigidos as $docData) {
                if (!empty(trim((string) ($docData['nome'] ?? '')))) {
                    DocumentoExigido::updateOrCreate(
                        ['id' => $docData['id'] ?? null, 'ciclo_id' => $cicloSalvo->id],
                        [
                            'nome'           => trim((string) $docData['nome']),
                            'descricao'      => $docData['descricao'] ?? '',
                            'is_obrigatorio' => (bool) ($docData['is_obrigatorio'] ?? false),
                        ]
                    );
                }
            }
        });

        $this->limparCachesCiclo((int) $cicloSalvo->id);
        $this->liberarLockEdicao();

        session()->flash('sucesso', 'Ciclo, funil e documentos exigidos foram atualizados!');
        return redirect()->route('ciclos.index');
    }

    public function render()
    {
        $cat = $this->catalogosAcademicos;

        return view('livewire.period.period-edit', [
            'unidadesDb'          => $cat['unidades'],
            'cursosDb'            => $cat['cursos'],
            'cursosPorUnidadeMap' => $cat['cursosPorUnidade'],
            'turnosPorUCMap'      => $cat['turnosPorUC'],
            'statusDisponiveis'   => $cat['statuses'],
        ]);
    }
}