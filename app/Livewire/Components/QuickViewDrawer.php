<?php

namespace App\Livewire\Components;

use Livewire\Component;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class QuickViewDrawer extends Component
{
    #[Locked]
    public string $title = 'Detalhes';

    #[Locked]
    public string $icon = 'ph-info';

    #[Locked]
    public string $subtitle = '';

    #[Locked]
    public array $data = [];

    #[Locked]
    public string $maxWidth = 'md';

    #[On('load-quick-view')]
    public function loadData(array $payload): void
    {
        $largurasPermitidas = ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl'];
        $larguraInformada   = is_string($payload['maxWidth'] ?? null) ? $payload['maxWidth'] : 'md';

        $this->title    = is_string($payload['title'] ?? null) ? $payload['title'] : 'Detalhes';
        $this->icon     = is_string($payload['icon'] ?? null) ? $payload['icon'] : 'ph-info';
        $this->data     = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $this->subtitle = is_string($payload['subtitle'] ?? null) ? $payload['subtitle'] : '';
        $this->maxWidth = in_array($larguraInformada, $largurasPermitidas, true) ? $larguraInformada : 'md';

        $this->dispatch('show-quick-view-drawer');
    }

    public function render()
    {
        return view('livewire.components.quick-view-drawer');
    }
}