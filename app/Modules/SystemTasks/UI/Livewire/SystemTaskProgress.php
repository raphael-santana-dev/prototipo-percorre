<?php

namespace App\Modules\SystemTasks\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;
use App\Models\SystemTask;

class SystemTaskProgress extends Component
{
    public bool $temAtivas = false;

    /**
     * Disparado pelas telas que criam uma tarefa em segundo plano.
     * Não precisa fazer nada além de provocar o render(), que
     * consulta o banco e liga o polling.
     */
    #[On('tarefa-iniciada')]
    public function tarefaIniciada(): void
    {
        //
    }

    public function render()
    {
        if (!feature('tarefas.acessar') || (!auth()->user()->hasRole('dev') && !auth()->user()->can('tarefas.acessar'))) {
            return view('livewire.system-tasks.system-task-progress', [
                'ativas' => collect(),
                'totalAtivas' => 0,
            ]);
        }

        $ativas = SystemTask::where('user_id', auth()->id())
            ->whereIn('status', ['mapeamento', 'na_fila', 'processando'])
            ->orderBy('id', 'desc')
            ->get();

        // O polling só existe enquanto houver tarefa ativa
        $this->temAtivas = $ativas->isNotEmpty();

        return view('livewire.system-tasks.system-task-progress', [
            'ativas' => $ativas,
            'totalAtivas' => $ativas->count(),
        ]);
    }
}