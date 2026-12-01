<?php

namespace App\Modules\Student\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use App\Modules\Student\Domain\Models\Student;
use App\Traits\ValidaAcesso;

#[Layout('components.layouts.app')]
#[Title('Perfil do Estudante - Administrativo')]
class StudentDetails extends Component
{
    use ValidaAcesso;

    public Student $student;

    public function mount(int $id)
    {
        $this->autorizarTela('secretaria.alunos.detalhar', 'ficha detalhada do aluno');
        
        $this->student = Student::with('unidade')->apenasVinculosPermitidos()->findOrFail($id);
    }

    public function render()
    {
        return view('livewire.student.student-details');
    }
}