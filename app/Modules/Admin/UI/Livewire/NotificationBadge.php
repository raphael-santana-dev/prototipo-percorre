<?php

namespace App\Modules\Admin\UI\Livewire;

use App\Models\Solicitacao;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class NotificationBadge extends Component
{
    public int $count = 0;

    #[Locked]
    public bool $exibirSino = false;

    #[Locked]
    public bool $escopoProfessor = false;

    public const CACHE_GLOBAL_KEY = 'notif_badge_solicitacoes_global_v1';

    public function mount(): void
    {
        $user = auth()->user();
        if (!$user) {
            return;
        }

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames() : collect();
        if ($roles->isEmpty()) {
            return;
        }

        $this->exibirSino      = true;
        $this->escopoProfessor = $roles->contains('professor')
            && !$roles->contains('dev')
            && !$roles->contains('admin');

        $this->count = $this->obterContagemPendentes();
    }

    /**
     * Chamado pelo wire:poll.60s.visible.
     * Pula o re-render completo quando o total exibido no sino não mudou.
     */
    public function atualizarContador(): void
    {
        if (!$this->exibirSino || !auth()->check()) {
            $this->skipRender();
            return;
        }

        $novoTotal = $this->obterContagemPendentes();

        if ($novoTotal === $this->count) {
            $this->skipRender();
            return;
        }

        $this->count = $novoTotal;
    }

    /**
     * Atualização imediata quando alguma tela cria, aprova ou recusa uma solicitação.
     */
    #[On('solicitacao-atualizada')]
    public function recarregarContador(): void
    {
        if (!$this->exibirSino || !auth()->check()) {
            $this->skipRender();
            return;
        }

        self::limparCache($this->escopoProfessor ? (int) auth()->id() : null);

        $novoTotal = $this->obterContagemPendentes();

        if ($novoTotal === $this->count) {
            $this->skipRender();
            return;
        }

        $this->count = $novoTotal;
    }

    /**
     * Helper estático para invalidar o cache do sino a partir de qualquer módulo.
     */
    public static function limparCache(?int $professorId = null): void
    {
        Cache::forget(self::CACHE_GLOBAL_KEY);

        if ($professorId !== null) {
            Cache::forget("notif_badge_solicitacoes_prof_{$professorId}_v1");
        }
    }

    private function obterContagemPendentes(): int
    {
        if ($this->escopoProfessor) {
            $userId = (int) auth()->id();

            return (int) Cache::remember("notif_badge_solicitacoes_prof_{$userId}_v1", 60, function () use ($userId): int {
                return Solicitacao::where('status', 'pendente')
                    ->where(function ($q) use ($userId) {
                        $q->where('responsavel_id', $userId)
                          ->orWhereNull('responsavel_id');
                    })
                    ->count();
            });
        }

        return (int) Cache::remember(self::CACHE_GLOBAL_KEY, 60, function (): int {
            return Solicitacao::where('status', 'pendente')->count();
        });
    }

    public function render()
    {
        if (!$this->exibirSino) {
            return <<<'HTML'
            <div></div>
            HTML;
        }

        return view('livewire.admin.notification-badge');
    }
}