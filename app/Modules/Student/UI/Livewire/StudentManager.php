<?php

namespace App\Modules\Student\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use App\Modules\Student\Domain\Models\Student;
use App\Modules\Unidade\Domain\Models\Unidade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use Livewire\WithPagination;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Estudantes - Administrativo')]
class StudentManager extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    public bool $showModal = false;
    public bool $isEditMode = false;
    public ?int $studentId = null;

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public bool $is_active = true;
    public ?int $unidade_id = null;

    public $is_aprendiz = false;
    public $empresa_id = null;

    public string $statusColumn = 'is_active';
    public $modelClass = Student::class;

    public array $breadcrumbs = [];

    public $filtro_busca = '';
    public $filtro_status = '';
    public $filtro_unidade = '';

    public function mount()
    {
        $this->autorizarTela('secretaria.alunos.visualizar', 'base de alunos');

        $this->breadcrumbs = BreadcrumbHelper::generate();
        $this->permiteGrid = true;
    }

    public function openModal()
    {
        if (!$this->autorizarAcao('secretaria.alunos.criar_acesso', 'cadastrar novo aluno')) {
            return;
        }

        $this->resetInputFields();
        $this->showModal = true;
    }

    public function updating($nomePropriedade)
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_unidade', 'filtro_status'])) {
            $this->resetPage();
        }
    }

    public function limparFiltros()
    {
        $this->reset(['filtro_busca', 'filtro_status', 'filtro_unidade']);
        $this->resetPage();
    }

    public function edit(int $id)
    {
        if (!$this->autorizarAcao('secretaria.alunos.editar', 'editar dados do aluno')) {
            return;
        }

        $this->resetInputFields();
        
        $student = Student::findOrFail($id);
        $this->studentId = $student->id;
        $this->name = $student->name;
        $this->email = $student->email;
        $this->is_active = $student->is_active;
        $this->unidade_id = $student->unidade_id;

        $this->is_aprendiz = $student->is_aprendiz;
        $this->empresa_id = $student->empresa_id;
        
        $this->isEditMode = true;
        $this->showModal = true;
    }

    public function save()
    {
        $chave = $this->isEditMode ? 'secretaria.alunos.editar' : 'secretaria.alunos.criar_acesso';
        if (!$this->autorizarAcao($chave, $this->isEditMode ? 'atualizar dados do aluno' : 'cadastrar novo aluno')) {
            return;
        }

        $u = auth()->user();
        $isDev = $u->hasRole('dev');
        $podeStatus = feature('secretaria.alunos.status') && ($isDev || $u->can('secretaria.alunos.status'));
        $podeAprendizagem = feature('secretaria.alunos.aprendizagem') && ($isDev || $u->can('secretaria.alunos.aprendizagem'));

        $studentAtual = $this->isEditMode ? Student::findOrFail($this->studentId) : null;

        $isActiveFinal = ($this->isEditMode && !$podeStatus)
            ? (bool) $studentAtual->is_active
            : (bool) $this->is_active;

        $isAprendizFinal = $podeAprendizagem
            ? (bool) $this->is_aprendiz
            : ($studentAtual ? (bool) $studentAtual->is_aprendiz : false);

        $empresaIdFinal = $podeAprendizagem
            ? ($isAprendizFinal ? $this->empresa_id : null)
            : ($studentAtual ? $studentAtual->empresa_id : null);

        $rules = [
            'name'       => 'required|string|min:3|max:255',
            'email'      => 'required|email|unique:students,email' . ($this->studentId ? ',' . $this->studentId : ''),
            'unidade_id' => 'required|exists:unidades,id',
        ];

        if ($podeAprendizagem) {
            $rules['empresa_id'] = 'required_if:is_aprendiz,true';
        }

        if (!$this->isEditMode) {
            $rules['password'] = 'required|string|min:6';
        } elseif (!empty($this->password)) {
            $rules['password'] = 'string|min:6';
        }

        $this->validate($rules, [
            'empresa_id.required_if' => 'Selecione uma empresa para vincular o aprendiz.',
        ]);

        $data = [
            'name'        => $this->name,
            'email'       => strtolower($this->email),
            'is_active'   => $isActiveFinal,
            'unidade_id'  => $this->unidade_id,
            'slug'        => Str::slug($this->name),
            'is_aprendiz' => $isAprendizFinal,
            'empresa_id'  => $empresaIdFinal,
        ];

        if (!empty($this->password)) {
            $data['password'] = Hash::make($this->password);
        }

        if ($this->isEditMode) {
            $studentAtual->update($data);
        } else {
            Student::create($data);
        }

        $this->showModal = false;
        $this->resetInputFields();
        $this->dispatch('sucesso', msg: 'Estudante salvo com sucesso!');
    }

    public function delete(int $id)
    {
        if (!$this->autorizarAcao('secretaria.alunos.excluir', 'excluir aluno')) {
            return;
        }

        Student::findOrFail($id)->delete();
        $this->dispatch('sucesso', msg: 'Estudante excluído com sucesso!');
    }

    public function getHeadersProperty()
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'sortable' => true],
            ['key' => 'name', 'label' => 'Aluno', 'sortable' => true],
            ['key' => 'unidade_nome', 'label' => 'Unidade', 'sortable' => true],
            ['key' => 'is_active', 'label' => 'Acesso', 'sortable' => true],
            ['key' => 'matriculado', 'label' => 'Matrícula', 'sortable' => true],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right'],
        ];
    }

    public function toggleMatriculado($id)
    {
        if (!$this->autorizarAcao('secretaria.alunos.matricular', 'alterar status de matrícula do aluno')) {
            return;
        }

        $student = Student::findOrFail($id);
        $student->matriculado = !$student->matriculado;
        $student->save();
        $this->dispatch('sucesso', msg: 'Status de matrícula do aluno alterado com sucesso!');
    }

    public function toggleStatus($id)
    {
        if (!$this->autorizarAcao('secretaria.alunos.status', 'alterar status de acesso do aluno')) {
            return;
        }

        $this->traitToggleStatus($id);
    }

    public function showQuickDetails(int $id)
    {
        if (!$this->autorizarAcao('secretaria.alunos.visualizar', 'visualizar ficha rápida do aluno')) {
            return;
        }

        $student = Student::with(['unidade', 'empresa'])->findOrFail($id);
        
        $statusHtml = $student->is_active 
            ? '<span class="text-green-600 font-bold">Matrícula Ativa</span>' 
            : '<span class="text-red-600 font-bold">Matrícula Inativa</span>';

        $detalhes = [
            'Nome do Aluno' => $student->name,
            'E-mail de Acesso' => $student->email,
            'Unidade Sede' => $student->unidade?->nome ?? 'Não alocado',
            'Programa Aprendiz' => $student->is_aprendiz ? '<span class="text-indigo-600 font-bold">' . ($student->empresa?->nome_fantasia ?? 'Sem Empresa') . '</span>' : 'Não',
            'Status' => $statusHtml,
            'Data da Matrícula' => $student->created_at->format('d/m/Y H:i'),
        ];

        $this->dispatch('load-quick-view', [
            'title' => 'Ficha Rápida do Aluno', 
            'icon' => 'ph-graduation-cap', 
            'data' => $detalhes,
            'subtitle' => 'Resumo cadastral'
        ]);
    }

    private function resetInputFields()
    {
        $this->studentId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->is_active = true;
        $this->unidade_id = auth()->user()->unidades->first()->id ?? null;
        
        $this->is_aprendiz = false;
        $this->empresa_id = null;

        $this->isEditMode = false;
        $this->resetErrorBag();
    }

    public function render()
    {
        $user = auth()->user();
        $query = Student::query()->with(['unidade', 'empresa']);

        if (!$user->temVisaoGlobal('estudantes')) {
            $query->whereHas('inscricoes', function($q) {
                $q->apenasVinculosPermitidos();
            });
        }

        $query->when($this->filtro_busca, function($q) {
            $q->where(function($sub) {
                $sub->where('name', 'ilike', '%' . $this->filtro_busca . '%')
                    ->orWhere('email', 'ilike', '%' . $this->filtro_busca . '%');
            });
        })
        ->when($this->filtro_unidade, fn($q) => $q->where('unidade_id', $this->filtro_unidade))
        ->when($this->filtro_status !== '', fn($q) => $q->where('is_active', $this->filtro_status));

        if ($this->ordenacaoCampo) {
            if ($this->ordenacaoCampo === 'unidade_nome') {
                $query->orderBy(
                    \App\Modules\Unidade\Domain\Models\Unidade::select('nome')
                        ->whereColumn('unidades.id', 'students.unidade_id'),
                    $this->ordenacaoDirecao
                );
            } else {
                $query->orderBy($this->ordenacaoCampo, $this->ordenacaoDirecao);
            }
        } else {
            $query->orderBy('id', 'desc');
        }

        $estudantes = $query->paginate($this->porPagina);

        $empresas = \App\Modules\Company\Domain\Models\Empresa::where('is_active', true)
                  ->orderBy('nome_fantasia')
                  ->get();

        return view('livewire.student.student-manager', [
            'registros' => $estudantes,
            'unidades' => Unidade::orderBy('nome')->get(),
            'empresas' => $empresas,
        ]);
    }
}