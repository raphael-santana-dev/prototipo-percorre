<?php

namespace App\Modules\Curso\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use App\Modules\Curso\Application\Services\CursoService;
use Livewire\WithPagination;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;
use App\Models\Curso;
use App\Models\User;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Cursos - Administrativo')]
class CursoManager extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    public bool $showModal = false;
    public bool $isEditMode = false;

    public ?int $cursoId = null;
    public string $nome = '';
    public string $resumo = '';
    public string $aplicacao = '';
    public string $dica_curso = '';
    public string $status = 'Ativo';
    public bool $permite_estado_diferente = false;

    public string $filtroBusca = '';
    public string $buscaProfessorModal = '';

    /**
     * Exemplos do formato salvo nos arrays abaixo:
     * - $unidadesSelecionadas:    ['1', '2']
     * - $turnosSelecionados:      ['1-3', '1-4']      ("{unidadeId}-{turnoId}")
     * - $professoresSelecionados: ['1-3-10', '1-3-12'] ("{unidadeId}-{turnoId}-{userId}")
     */
    public array $unidadesSelecionadas = [];
    public array $turnosSelecionados = [];
    public array $professoresSelecionados = [];
    public $activeUnidadeId = null;
    public $activeTurnoId = null;

    public $modelClass = Curso::class;
    public array $breadcrumbs = [];

    public function mount()
    {
        $this->autorizarTela('instituicao.cursos.listar', 'gerenciamento de cursos');
        $this->breadcrumbs = BreadcrumbHelper::generate();$this->permiteGrid = true;
    }

    public function toggleStatus($id): void
    {
        if (!$this->autorizarAcao('instituicao.cursos.status', 'alterar status do curso')) {
            return;
        }

        $this->traitToggleStatus($id);
    }

    public function updatingFiltroBusca()
    {
        $this->resetPage();
    }

    public function setActiveUnidade(int $id): void
    {
        $this->activeUnidadeId =$id;
        $this->activeTurnoId   = null;
        $this->buscaProfessorModal = '';
    }

    public function setActiveTurno(int $id): void
    {
        $this->activeTurnoId =$id;
    }

    /**
     * Ao desmarcar uma Unidade na Coluna 1, limpa apenas os turnos e professores daquela Unidade.
     */
    public function updatedUnidadesSelecionadas(): void
    {
        $this->unidadesSelecionadas = array_values(array_unique(array_map('strval',$this->unidadesSelecionadas)));

        $this->turnosSelecionados = array_values(array_filter($this->turnosSelecionados, function ($combo) {
            [$uId] = explode('-', (string)$combo, 2);
            return in_array((string) $uId,$this->unidadesSelecionadas, true);
        }));

        $this->professoresSelecionados = array_values(array_filter($this->professoresSelecionados, function ($combo) {
            [$uId] = explode('-', (string)$combo, 2);
            return in_array((string) $uId,$this->unidadesSelecionadas, true);
        }));

        if (!empty($this->unidadesSelecionadas) && !$this->activeUnidadeId) {
            $this->activeUnidadeId = (int)$this->unidadesSelecionadas[0];
        }
    }

    /**
     * Ao marcar/desmarcar um Turno ("{unidadeId}-{turnoId}") na Coluna 2,
     * garante a Unidade marcada e remove professores de turnos desmarcados.
     */
    public function updatedTurnosSelecionados(): void
    {
        $this->turnosSelecionados = array_values(array_unique(array_map('strval',$this->turnosSelecionados)));

        foreach ($this->turnosSelecionados as$combo) {
            if (str_contains($combo, '-')) {
                [$uId] = explode('-',$combo, 2);
                if (!in_array((string) $uId,$this->unidadesSelecionadas, true)) {
                    $this->unidadesSelecionadas[] = (string)$uId;
                }
            }
        }

        $this->unidadesSelecionadas = array_values(array_unique($this->unidadesSelecionadas));

        $this->professoresSelecionados = array_values(array_filter($this->professoresSelecionados, function ($combo) {
            $p = explode('-', (string)$combo);
            return count($p) === 3 && in_array("{$p[0]}-{$p[1]}", $this->turnosSelecionados, true);
        }));
    }

    /**
     * Ao marcar um Professor ("{unidadeId}-{turnoId}-{userId}") na Coluna 3,
     * garante que a Unidade e o Turno correspondentes também fiquem marcados.
     */
    public function updatedProfessoresSelecionados(): void
    {
        $this->professoresSelecionados = array_values(array_unique(array_map('strval',$this->professoresSelecionados)));

        foreach ($this->professoresSelecionados as$combo) {
            $p = explode('-', (string)$combo);
            if (count($p) === 3) { [$uId, $tId] =$p;
                $chaveTurno = "{$uId}-{$tId}";

                if (!in_array((string) $uId,$this->unidadesSelecionadas, true)) {
                    $this->unidadesSelecionadas[] = (string)$uId;
                }
                if (!in_array($chaveTurno,$this->turnosSelecionados, true)) {
                    $this->turnosSelecionados[] =$chaveTurno;
                }
            }
        }

        $this->unidadesSelecionadas = array_values(array_unique($this->unidadesSelecionadas));
        $this->turnosSelecionados   = array_values(array_unique($this->turnosSelecionados));
    }

    public function contarProfessoresNoTurno(int $unidadeId, int$turnoId): int
    {
        $prefixo = "{$unidadeId}-{$turnoId}-";
        return count(array_filter($this->professoresSelecionados, fn($v) => str_starts_with((string) $v,$prefixo)));
    }

    /**
     * Atalho UX: Replica os turnos da Unidade ativa atual para todas as outras Unidades marcadas.
     */
    public function replicarTurnosParaUnidadesMarcadas(): void
    {
        if (!$this->activeUnidadeId || empty($this->unidadesSelecionadas)) return;

        $uAtiva = (string)$this->activeUnidadeId;
        $turnosDaAtiva = [];

        foreach ($this->turnosSelecionados as$combo) {
            if (str_starts_with((string) $combo, "{$uAtiva}-")) {
                [, $tId] = explode('-', (string)$combo, 2);
                $turnosDaAtiva[] =$tId;
            }
        }

        if (empty($turnosDaAtiva)) {$this->dispatch('erro', msg: 'Marque pelo menos um turno nesta unidade antes de replicar.');
            return;
        }

        foreach ($this->unidadesSelecionadas as$uId) {
            foreach ($turnosDaAtiva as $tId) {$this->turnosSelecionados[] = "{$uId}-{$tId}";
            }
        }

        $this->turnosSelecionados = array_values(array_unique($this->turnosSelecionados));$this->dispatch('sucesso', msg: 'Turnos replicados para todas as unidades selecionadas!');
    }

    public function contarTurnosNaUnidade(int $unidadeId): int
    {
        $prefixo = "{$unidadeId}-";
        return count(array_filter($this->turnosSelecionados, fn($v) => str_starts_with((string) $v,$prefixo)));
    }

    public function openModal(): void
    {
        if (!$this->autorizarAcao('instituicao.cursos.criar', 'cadastrar novo curso')) {
            return;
        }

        $this->resetInputFields();$primeiraUnidade = Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->first();
        if ($primeiraUnidade) {
            $this->activeUnidadeId =$primeiraUnidade->id;
        }
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetInputFields();
    }

    public function save(CursoService $service)
    {
        $chave =$this->isEditMode ? 'instituicao.cursos.editar' : 'instituicao.cursos.criar';
        if (!$this->autorizarAcao($chave,$this->isEditMode ? 'atualizar curso' : 'cadastrar curso')) {
            return;
        }

        $this->validate([
            'nome'                     => 'required|string|max:255',
            'resumo'                   => 'nullable|string|max:5000',
            'aplicacao'                => 'nullable|string|max:5000',
            'dica_curso'               => 'nullable|string|max:5000',
            'status'                   => 'required',
            'permite_estado_diferente' => 'boolean',
        ]);

        $statusFinal =$this->status;
        if ($this->isEditMode) {$podeStatus = feature('instituicao.cursos.status')
                && (auth()->user()->hasRole('dev') || auth()->user()->can('instituicao.cursos.status'));
            if (!$podeStatus) {$statusFinal = $service->buscarPorId($this->cursoId)->status;
            }
        }

        $dados = [
            'nome'                     => $this->nome,
            'slug'                     => Str::slug($this->nome),
            'status'                   => $statusFinal,
            'permite_estado_diferente' => $this->permite_estado_diferente,
        ];

        if (Schema::hasColumn('cursos', 'resumo')) {
            $dados['resumo'] = trim($this->resumo) !== '' ? trim($this->resumo) : null;
        }
        if (Schema::hasColumn('cursos', 'aplicacao')) {
            $dados['aplicacao'] = trim($this->aplicacao) !== '' ? trim($this->aplicacao) : null;
        }
        if (Schema::hasColumn('cursos', 'dica_curso')) {
            $dados['dica_curso'] = trim($this->dica_curso) !== '' ? trim($this->dica_curso) : null;
        }

        DB::transaction(function () use ($service,$dados) {
            if ($this->isEditMode) {$service->atualizarCurso($this->cursoId,$dados);
                $cursoId =$this->cursoId;
            } else {
                $cursoCriado = $service->criarCurso($dados);
                $cursoId =$cursoCriado->id;
            }

            $unidadesIdsLimpos   = array_values(array_unique(array_map('intval',$this->unidadesSelecionadas)));
            $turnosUnicosDoCurso = [];$agora               = now();

            if (Schema::hasTable('unidade_curso_turno')) {
                DB::table('unidade_curso_turno')->where('curso_id', $cursoId)->delete();

                $inserts = [];
                foreach ($this->turnosSelecionados as$combo) {
                    $partes = explode('-', (string)$combo);
                    if (count($partes) === 2) {
                        $uId = (int)$partes[0];
                        $tId = (int)$partes[1];
                        if (in_array($uId, $unidadesIdsLimpos, true)) {$inserts[] = [
                                'unidade_id' => $uId,
                                'curso_id'   => $cursoId,
                                'turno_id'   => $tId,
                                'created_at' => $agora,
                                'updated_at' => $agora,
                            ];
                            $turnosUnicosDoCurso[] =$tId;
                        }
                    }
                }

                if (!empty($inserts)) {
                    DB::table('unidade_curso_turno')->insertOrIgnore($inserts);
                }
            }

            if (Schema::hasTable('curso_unidade_turno_professor')) {
                $combosAntigos = DB::table('curso_unidade_turno_professor')
                    ->where('curso_id', $cursoId)
                    ->get()
                    ->map(fn($r) => "{$r->unidade_id}-{$r->turno_id}-{$r->user_id}")
                    ->unique()
                    ->values()
                    ->toArray();

                DB::table('curso_unidade_turno_professor')->where('curso_id', $cursoId)->delete();

                $insertsProf = [];$combosNovos = [];
                foreach (array_unique($this->professoresSelecionados) as$comboProf) {
                    $p = explode('-', (string)$comboProf);
                    if (count($p) === 3) {
                        $uId    = (int)$p[0];
                        $tId    = (int)$p[1];
                        $userId = (int)$p[2];

                        if (in_array($uId, $unidadesIdsLimpos, true) && in_array("{$uId}-{$tId}", $this->turnosSelecionados, true)) {
                            $chaveLimpa = "{$uId}-{$tId}-{$userId}";
                            $combosNovos[] =$chaveLimpa;
                            $insertsProf[] = [
                                'curso_id'   => $cursoId,
                                'unidade_id' => $uId,
                                'turno_id'   => $tId,
                                'user_id'    => $userId,
                                'created_at' => $agora,
                                'updated_at' => $agora,
                            ];
                        }
                    }
                }

                if (!empty($insertsProf)) {
                    DB::table('curso_unidade_turno_professor')->insertOrIgnore($insertsProf);
                }

                $this->sincronizarEscopoProfessoresUsuario($cursoId,$combosAntigos, array_values(array_unique($combosNovos)),$agora);
            }

            $service->sincronizarRelacionamentos(
                $cursoId,$unidadesIdsLimpos,
                array_values(array_unique($turnosUnicosDoCurso))
            );
        });

        $this->showModal = false;
        $this->resetInputFields();
        $this->dispatch('sucesso', msg:$this->isEditMode ? 'Curso atualizado com sucesso!' : 'Curso cadastrado com sucesso!');
    }

    /**
     * Sincroniza os professores vinculados ao curso com o escopo de acesso do usuário
     * (user_vinculos_academicos + pivôs unidade_user, curso_user e turno_user),
     * sem afetar vínculos de outros usuários ou datas de expiração existentes.
     */
    private function sincronizarEscopoProfessoresUsuario(int $cursoId, array $combosAntigos, array $combosNovos, $agora): void
    {
        $temVinculosTable    = Schema::hasTable('user_vinculos_academicos');
        $temVinculosTs       = $temVinculosTable && Schema::hasColumn('user_vinculos_academicos', 'created_at');
        $temVinculosExpires  = $temVinculosTable && Schema::hasColumn('user_vinculos_academicos', 'expires_at');
        $temUnidadeUser      = Schema::hasTable('unidade_user');
        $temCursoUser        = Schema::hasTable('curso_user');
        $temTurnoUser        = Schema::hasTable('turno_user');

        // 1. Garante no escopo do usuário todos os vínculos ativos de professor para este curso
        foreach ($combosNovos as $combo) {
            [$uId, $tId, $userId] = array_map('intval', explode('-', $combo));

            if ($temVinculosTable) {
                $existe = DB::table('user_vinculos_academicos')
                    ->where('user_id', $userId)
                    ->where('unidade_id', $uId)
                    ->where('curso_id', $cursoId)
                    ->where('turno_id', $tId)
                    ->exists();

                if (!$existe) {
                    $row = [
                        'user_id'    => $userId,
                        'unidade_id' => $uId,
                        'curso_id'   => $cursoId,
                        'turno_id'   => $tId,
                    ];
                    if ($temVinculosExpires) {
                        $row['expires_at'] = null;
                    }
                    if ($temVinculosTs) {
                        $row['created_at'] = $agora;
                        $row['updated_at'] = $agora;
                    }
                    DB::table('user_vinculos_academicos')->insert($row);
                }
            }

            if ($temUnidadeUser && !DB::table('unidade_user')->where('user_id', $userId)->where('unidade_id', $uId)->exists()) {
                DB::table('unidade_user')->insert(['user_id' => $userId, 'unidade_id' => $uId]);
            }
            if ($temCursoUser && !DB::table('curso_user')->where('user_id', $userId)->where('curso_id', $cursoId)->exists()) {
                DB::table('curso_user')->insert(['user_id' => $userId, 'curso_id' => $cursoId]);
            }
            if ($temTurnoUser && !DB::table('turno_user')->where('user_id', $userId)->where('turno_id', $tId)->exists()) {
                DB::table('turno_user')->insert(['user_id' => $userId, 'turno_id' => $tId]);
            }
        }

        // 2. Remove do escopo apenas as combinações que pertenciam a professores desvinculados deste curso
        $removidos = array_values(array_diff($combosAntigos, $combosNovos));
        foreach ($removidos as $comboRem) {
            [$uId, $tId, $userId] = array_map('intval', explode('-', $comboRem));

            if ($temVinculosTable) {
                DB::table('user_vinculos_academicos')
                    ->where('user_id', $userId)
                    ->where('unidade_id', $uId)
                    ->where('curso_id', $cursoId)
                    ->where('turno_id', $tId)
                    ->delete();

                if ($temCursoUser && !DB::table('user_vinculos_academicos')->where('user_id', $userId)->where('curso_id', $cursoId)->exists()) {
                    DB::table('curso_user')->where('user_id', $userId)->where('curso_id', $cursoId)->delete();
                }
                if ($temUnidadeUser && !DB::table('user_vinculos_academicos')->where('user_id', $userId)->where('unidade_id', $uId)->exists()) {
                    DB::table('unidade_user')->where('user_id', $userId)->where('unidade_id', $uId)->delete();
                }
                if ($temTurnoUser && !DB::table('user_vinculos_academicos')->where('user_id', $userId)->where('turno_id', $tId)->exists()) {
                    DB::table('turno_user')->where('user_id', $userId)->where('turno_id', $tId)->delete();
                }
            }
        }
    }

    public function edit(CursoService $service, int $id)
    {
        if (!$this->autorizarAcao('instituicao.cursos.editar', 'editar curso')) {
            return;
        }

        $this->resetInputFields();
        $curso = $service->buscarPorId($id);
        $curso->load(['unidades', 'turnosVinculados']);

        $this->cursoId                  = $curso->id;
        $this->nome                     = $curso->nome;
        $this->resumo                   = (string) ($curso->resumo ?? '');
        $this->aplicacao                = (string) ($curso->aplicacao ?? '');
        $this->dica_curso               = (string) ($curso->dica_curso ?? '');
        $this->status                   = in_array($curso->status, ['1', 1, true, 'Ativo', 'ativo'], true) ? 'Ativo' : 'Inativo';
        $this->permite_estado_diferente = (bool) $curso->permite_estado_diferente;
        $this->unidadesSelecionadas     = $curso->unidades->pluck('id')->map(fn($v) => (string) $v)->toArray();

        $combosTurnos = [];
        if (Schema::hasTable('unidade_curso_turno')) {
            $registrosTernarios = DB::table('unidade_curso_turno')
                ->where('curso_id', $curso->id)
                ->get();

            foreach ($registrosTernarios as $reg) {
                $combosTurnos[] = "{$reg->unidade_id}-{$reg->turno_id}";
            }
        }

        // Fallback caso existam dados legados ainda não migrados
        if (empty($combosTurnos) && !empty($this->unidadesSelecionadas)) {
            foreach ($this->unidadesSelecionadas as $uId) {
                foreach ($curso->turnosVinculados as $t) {
                    $combosTurnos[] = "{$uId}-{$t->id}";
                }
            }
        }

        $this->turnosSelecionados = array_values(array_unique($combosTurnos));

        $this->professoresSelecionados = Schema::hasTable('curso_unidade_turno_professor')
            ? DB::table('curso_unidade_turno_professor')
                ->where('curso_id', $curso->id)
                ->get()
                ->map(fn($r) => "{$r->unidade_id}-{$r->turno_id}-{$r->user_id}")
                ->unique()
                ->values()
                ->toArray()
            : [];

        $this->activeUnidadeId = !empty($this->unidadesSelecionadas)
            ? (int) $this->unidadesSelecionadas[0]
            : Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->value('id');

        if ($this->activeUnidadeId) {
            $primeiroTurnoUni = collect($this->turnosSelecionados)
                ->first(fn($v) => str_starts_with((string) $v, "{$this->activeUnidadeId}-"));
            if ($primeiroTurnoUni) {
                [, $tAtivo] = explode('-', (string) $primeiroTurnoUni, 2);
                $this->activeTurnoId = (int) $tAtivo;
            }
        }

        $this->isEditMode = true;
        $this->showModal = true;
    }

    public function delete(CursoService $service, int $id)
    {
        if (!$this->autorizarAcao('instituicao.cursos.excluir', 'excluir curso')) {
            return;
        }

        DB::transaction(function () use ($service, $id) {
            if (Schema::hasTable('curso_unidade_turno_professor')) {
                $combosAntigos = DB::table('curso_unidade_turno_professor')
                    ->where('curso_id', $id)
                    ->get()
                    ->map(fn($r) => "{$r->unidade_id}-{$r->turno_id}-{$r->user_id}")
                    ->unique()
                    ->values()
                    ->toArray();

                DB::table('curso_unidade_turno_professor')->where('curso_id', $id)->delete();
                $this->sincronizarEscopoProfessoresUsuario($id, $combosAntigos, [], now());
            }

            if (Schema::hasTable('unidade_curso_turno')) {
                DB::table('unidade_curso_turno')->where('curso_id', $id)->delete();
            }

            $service->deletarCurso($id);
        });

        $this->dispatch('sucesso', msg: 'Curso removido com sucesso.');
    }

    private function resetInputFields()
    {
        $this->reset([
            'cursoId', 'nome', 'resumo', 'aplicacao', 'dica_curso', 'isEditMode',
            'unidadesSelecionadas', 'turnosSelecionados', 'professoresSelecionados',
            'activeUnidadeId', 'activeTurnoId', 'buscaProfessorModal',
        ]);
        $this->status = 'Ativo';
        $this->permite_estado_diferente = false;
        $this->resetErrorBag();
    }

    public function showQuickView(CursoService $service, int $id)
    {
        if (!$this->autorizarAcao('instituicao.cursos.visualizar', 'visualizar detalhes rápidos do curso')) {
            return;
        }

        $curso = $service->buscarPorId($id);
        $curso->load(['unidades', 'turnosVinculados']);

        $turnosPorUnidade = Schema::hasTable('unidade_curso_turno')
            ? DB::table('unidade_curso_turno')
                ->join('turnos', 'turnos.id', '=', 'unidade_curso_turno.turno_id')
                ->where('unidade_curso_turno.curso_id', $curso->id)
                ->select('unidade_curso_turno.unidade_id', 'turnos.id as turno_id', 'turnos.nome')
                ->get()
                ->groupBy('unidade_id')
            : collect();

        $profsPorCombo = Schema::hasTable('curso_unidade_turno_professor')
            ? DB::table('curso_unidade_turno_professor as cutp')
                ->join('users as u', 'u.id', '=', 'cutp.user_id')
                ->where('cutp.curso_id', $curso->id)
                ->select('cutp.unidade_id', 'cutp.turno_id', 'u.name')
                ->orderBy('u.name')
                ->get()
                ->groupBy(fn($r) => "{$r->unidade_id}-{$r->turno_id}")
            : collect();

        $htmlOferta = '<div class="space-y-2">';
        foreach ($curso->unidades as $u) {
            $turnosUni = $turnosPorUnidade[$u->id] ?? collect();
            $linhasTurnos = '';

            if ($turnosUni->isNotEmpty()) {
                foreach ($turnosUni as $t) {
                    $chaveCombo = "{$u->id}-{$t->turno_id}";
                    $profsTxt = isset($profsPorCombo[$chaveCombo])
                        ? ' — Prof.: ' . $profsPorCombo[$chaveCombo]->pluck('name')->implode(', ')
                        : '';
                    $linhasTurnos .= '<div class="text-[11px] text-gray-600 dark:text-gray-300 mt-1">'
                        . '<span class="px-1.5 py-0.5 rounded bg-purpura-50 text-purpura-700 font-semibold">' . e($t->nome) . '</span>'
                        . '<span class="text-gray-500">' . e($profsTxt) . '</span>'
                        . '</div>';
                }
            } else {
                $linhasTurnos = '<span class="text-[11px] text-gray-400 italic block mt-1">Sem turnos definidos</span>';
            }

            $htmlOferta .= '<div class="p-2.5 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-xs">'
                . '<span class="font-bold text-gray-800 dark:text-gray-200 block">' . e($u->nome) . '</span>'
                . $linhasTurnos
                . '</div>';
        }
        if ($curso->unidades->isEmpty()) {
            $htmlOferta .= '<span class="text-xs text-gray-400 italic">Nenhuma unidade vinculada.</span>';
        }
        $htmlOferta .= '</div>';

        $this->dispatch('load-quick-view', [
            'title'    => $curso->nome,
            'subtitle' => 'Status: ' . $curso->status,
            'icon'     => 'ph-graduation-cap',
            'data'     => [
                'Resumo do Curso'                => !empty(trim((string) $curso->resumo)) ? '<p class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-line">' . e($curso->resumo) . '</p>' : '<span class="text-xs text-gray-400 italic">Não informado</span>',
                'Aplicação do Curso'             => !empty(trim((string) $curso->aplicacao)) ? '<p class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-line">' . e($curso->aplicacao) . '</p>' : '<span class="text-xs text-gray-400 italic">Não informada</span>',
                'Dica do Curso'                  => !empty(trim((string) $curso->dica_curso)) ? '<p class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-line">' . e($curso->dica_curso) . '</p>' : '<span class="text-xs text-gray-400 italic">Não informada</span>',
                'Restrição Geográfica'           => $curso->permite_estado_diferente ? 'Aceita alunos de outros Estados' : 'Apenas residentes do Estado local',
                'Unidades, Turnos e Professores' => $htmlOferta,
            ],
        ]);
    }

    public function getHeadersProperty()
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'nome', 'label' => 'Nome do Curso', 'sortable' => true],
            ['key' => 'oferta', 'label' => 'Disponibilidade', 'sortable' => false],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'w-28'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-28'],
        ];
    }

    public function render()
    {
        $query = Curso::withCount(['unidades', 'turnosVinculados']);

        if (!empty($this->filtroBusca)) {
            $query->where('nome', 'ilike', '%' . $this->filtroBusca . '%');
        }

        if ($this->ordenacaoCampo) {
            $query->orderBy($this->ordenacaoCampo, $this->ordenacaoDirecao);
        } else {
            $query->orderBy('nome', 'asc');
        }

        $professoresQuery = User::with('roles')->orderBy('name');
        if (!empty(trim($this->buscaProfessorModal))) {
            $termoProf = '%' . trim($this->buscaProfessorModal) . '%';
            $professoresQuery->where(function ($q) use ($termoProf) {
                $q->where('name', 'ilike', $termoProf)
                  ->orWhere('email', 'ilike', $termoProf);
            });
        }

        return view('livewire.curso.curso-manager', [
            'registros'              => $query->paginate($this->porPagina),
            'unidadesDisponiveis'    => Unidade::whereIn('status', ['Ativa', '1', true])->orderBy('nome')->get(),
            'turnosDisponiveis'      => Turno::where('status', true)->orderBy('horario_inicio')->orderBy('nome')->get(),
            'professoresDisponiveis' => $professoresQuery->get(),
        ]);
    }
}