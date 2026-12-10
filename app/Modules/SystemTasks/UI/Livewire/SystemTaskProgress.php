<?php

namespace App\Modules\SystemTasks\UI\Livewire;

use App\Models\SystemTask;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class SystemTaskProgress extends Component
{
    public bool $temAtivas = false;

    #[Locked]
    public bool $podeVisualizar = false;

    #[Locked]
    public string $ultimoHashEstado = '';

    private ?Collection $ativasMemo = null;

    public function mount(): void
    {
        $user = auth()->user();

        $this->podeVisualizar = $user !== null
            && feature('tarefas.acessar')
            && ($user->hasRole('dev') || $user->can('tarefas.acessar'));
    }

    /**
     * Disparado pelas telas que enfileiram um job em segundo plano.
     * Limpa a flag de cache ocioso para ligar o polling imediatamente.
     */
    #[On('tarefa-iniciada')]
    public function tarefaIniciada(): void
    {
        if (!$this->podeVisualizar) {
            $this->skipRender();
            return;
        }

        $userId = auth()->id();
        if ($userId) {
            Cache::forget($this->chaveCacheOcioso((int) $userId));
        }

        $this->ativasMemo       = null;
        $this->ultimoHashEstado = '';
    }

    /**
     * Chamado pelo wire:poll.5s.visible apenas enquanto houver tarefas em andamento.
     * Pula o re-render completo quando o progresso/status das tarefas não mudou.
     */
    public function monitorarProgresso(): void
    {
        if (!$this->podeVisualizar) {
            $this->skipRender();
            return;
        }

        $ativas   = $this->carregarTarefasAtivas(forcarBanco: true);
        $novoHash = $this->gerarHashEstado($ativas);
        $novoTem  = $ativas->isNotEmpty();

        if ($novoHash === $this->ultimoHashEstado && $novoTem === $this->temAtivas) {
            $this->skipRender();
            return;
        }

        $this->temAtivas        = $novoTem;
        $this->ultimoHashEstado = $novoHash;
    }

    private function chaveCacheOcioso(int $userId): string
    {
        return "system_tasks_sem_ativas_u_{$userId}";
    }

    private function carregarTarefasAtivas(bool $forcarBanco = false): Collection
    {
        if ($this->ativasMemo !== null) {
            return $this->ativasMemo;
        }

        $userId = auth()->id();
        if (!$userId) {
            return $this->ativasMemo = collect();
        }

        $chaveOcioso = $this->chaveCacheOcioso((int) $userId);

        // Em navegação normal sem tarefas ativas, evita consultar o banco repetidamente
        if (!$forcarBanco && Cache::has($chaveOcioso)) {
            return $this->ativasMemo = collect();
        }

        $ativas = SystemTask::query()
            ->select(['id', 'arquivo_nome', 'status', 'total_linhas', 'linhas_processadas'])
            ->where('user_id', $userId)
            ->whereIn('status', ['mapeamento', 'na_fila', 'processando'])
            ->orderByDesc('id')
            ->get();

        if ($ativas->isEmpty()) {
            Cache::put($chaveOcioso, true, 30);
        } else {
            Cache::forget($chaveOcioso);
        }

        return $this->ativasMemo = $ativas;
    }

    private function gerarHashEstado(Collection $ativas): string
    {
        if ($ativas->isEmpty()) {
            return '';
        }

        return md5(
            $ativas->map(fn($t) => "{$t->id}:{$t->status}:{$t->linhas_processadas}:{$t->total_linhas}")
                ->implode('|')
        );
    }

    public function render()
    {
        if (!$this->podeVisualizar) {
            return view('livewire.system-tasks.system-task-progress', [
                'ativas'      => collect(),
                'totalAtivas' => 0,
            ]);
        }

        $ativas                 = $this->carregarTarefasAtivas();
        $this->temAtivas        = $ativas->isNotEmpty();
        $this->ultimoHashEstado = $this->gerarHashEstado($ativas);

        return view('livewire.system-tasks.system-task-progress', [
            'ativas'      => $ativas,
            'totalAtivas' => $ativas->count(),
        ]);
    }
}