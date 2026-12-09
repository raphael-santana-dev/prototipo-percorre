<?php

namespace App\Modules\Website\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Cache;
use App\Models\Ciclo;

#[Layout('components.layouts.public')]
#[Title('Bem-vindo - Instituto Percorre')]
class Home extends Component
{
    #[Locked]
    public bool $inscricoesAbertas = false;

    public function mount(): void
    {
        $this->inscricoesAbertas = Cache::remember('home_inscricoes_abertas_v1', 120, function (): bool {
            $agora = now();

            return Ciclo::where('status', true)
                ->where('data_inicio', '<=', $agora)
                ->where('data_fim', '>=', $agora)
                ->exists();
        });
    }

    public function render()
    {
        return view('livewire.website.home');
    }
}