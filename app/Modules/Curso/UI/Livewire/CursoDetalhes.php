<?php

namespace App\Modules\Curso\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use App\Models\Curso;
use App\Models\User;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Layout('components.layouts.app')]
#[Title('Detalhes do Curso - Administrativo')]
class CursoDetalhes extends Component
{
    use ValidaAcesso;

    public int $cursoId;

    public function mount(int $id)
    {
        $this->autorizarTela('instituicao.cursos.detalhar', 'detalhes do curso');
        $this->cursoId = $id;
    }

    #[Computed]
    public function curso()
    {
        $user = auth()->user();
        
        return Curso::with([
            'unidades' => function($q) use ($user) {
                if (!$user->temVisaoGlobal('cursos')) {
                    $idsUnidades = $user->unidades->pluck('id')->toArray();
                    $q->whereIn('unidades.id', count($idsUnidades) > 0 ? $idsUnidades : [0]);
                }
            },
            'turnosVinculados' => function($q) use ($user) {
                if (!$user->temVisaoGlobal('cursos')) {
                    $idsTurnos = $user->turnos->pluck('id')->toArray();
                    $q->whereIn('turnos.id', count($idsTurnos) > 0 ? $idsTurnos : [0]);
                }
            }
        ])->findOrFail($this->cursoId);
    }
    
    #[Computed]
    public function matrizProfessores(): array
    {
        if (!Schema::hasTable('curso_unidade_turno_professor')) {
            return [];
        }

        $user = auth()->user();

        $query = DB::table('curso_unidade_turno_professor as cutp')
            ->join('unidades as u', 'u.id', '=', 'cutp.unidade_id')
            ->join('turnos as t', 't.id', '=', 'cutp.turno_id')
            ->join('users as usr', 'usr.id', '=', 'cutp.user_id')
            ->where('cutp.curso_id', $this->cursoId);

        if (!$user->temVisaoGlobal('cursos')) {
            $idsUnidades = $user->unidades->pluck('id')->toArray();
            $idsTurnos   = $user->turnos->pluck('id')->toArray();

            $query->whereIn('u.id', count($idsUnidades) > 0 ? $idsUnidades : [0])
                  ->whereIn('t.id', count($idsTurnos) > 0 ? $idsTurnos : [0]);
        }

        $rows = $query->select(
                'u.id as unidade_id',
                'u.nome as unidade_nome',
                't.id as turno_id',
                't.nome as turno_nome',
                'usr.id as user_id',
                'usr.name as user_name',
                'usr.email as user_email'
            )
            ->orderBy('u.nome')
            ->orderBy('t.nome')
            ->orderBy('usr.name')
            ->get();

        $agrupado = [];
        foreach ($rows as $r) {
            $uKey = (int) $r->unidade_id;
            $tKey = (int) $r->turno_id;

            if (!isset($agrupado[$uKey])) {
                $agrupado[$uKey] = [
                    'unidade_nome' => $r->unidade_nome,
                    'turnos'       => [],
                ];
            }

            if (!isset($agrupado[$uKey]['turnos'][$tKey])) {
                $agrupado[$uKey]['turnos'][$tKey] = [
                    'turno_nome'  => $r->turno_nome,
                    'professores' => [],
                ];
            }

            $agrupado[$uKey]['turnos'][$tKey]['professores'][] = [
                'id'    => $r->user_id,
                'name'  => $r->user_name,
                'email' => $r->user_email,
            ];
        }

        return array_values($agrupado);
    }

    #[Computed]
    public function professoresVinculados()
    {
        return User::role('professor')
            ->whereHas('cursos', function($q) {
                $q->where('cursos.id', $this->cursoId);
            })->get();
    }

    #[Computed]
    public function inscricoesRecentes()
    {
        return \App\Models\Inscricao::where('curso_id', $this->cursoId)
            ->apenasVinculosPermitidos()
            ->latest()
            ->take(10)
            ->get();
    }

    public function render()
    {
        return view('livewire.curso.curso-detalhes');
    }
}