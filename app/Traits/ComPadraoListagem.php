<?php

namespace App\Traits;

trait ComPadraoListagem
{
    public int $porPagina = 10;
    public ?string $ordenacaoCampo = null;
    public string $ordenacaoDirecao = 'asc';

    public function ordenarPor(string $campo): void
    {
        if ($this->ordenacaoCampo === $campo) {
            $this->ordenacaoDirecao = $this->ordenacaoDirecao === 'asc' ? 'desc' : 'asc';
        } else {
            $this->ordenacaoCampo   = $campo;
            $this->ordenacaoDirecao = 'asc';
        }

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function updatingPorPagina(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function updatedPorPagina($valor): void
    {
        $limite = (int) $valor;
        $this->porPagina = max(5, min(100, $limite));
    }
}