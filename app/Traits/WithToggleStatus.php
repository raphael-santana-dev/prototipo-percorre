<?php

namespace App\Traits;

use App\Models\Ciclo;
use App\Models\Formulario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait WithToggleStatus
{
    public function toggleStatus(int|string $id): void
    {
        if (!property_exists($this, 'modelClass')) {
            throw new \RuntimeException('Você precisa definir a propriedade $modelClass no seu componente Livewire.');
        }

        $registro   = $this->modelClass::findOrFail($id);
        $coluna     = property_exists($this, 'statusColumn') ? (string) $this->statusColumn : 'status';
        $unicoAtivo = property_exists($this, 'unicoAtivo') ? (bool) $this->unicoAtivo : false;
        $novoStatus = !((bool) $registro->{$coluna});

        // REGRA 1 e 2: Ciclos de Inscrição (apenas 1 'regular' ativo; N 'customizado' ativos)
        if ($registro instanceof Ciclo || $this->modelClass === Ciclo::class) {
            $tipoCiclo = $registro->tipo_ciclo ?? 'regular';

            DB::transaction(function () use ($registro, $coluna, $novoStatus, $tipoCiclo): void {
                if ($novoStatus && $tipoCiclo === 'regular') {
                    Ciclo::where('tipo_ciclo', 'regular')
                        ->where('id', '!=', $registro->id)
                        ->where($coluna, true)
                        ->update([$coluna => false]);
                }

                $registro->update([$coluna => $novoStatus]);
            });

            Cache::forget('filtros_registration_arr');
            Cache::forget('comunicado_ciclos_lista_v1');
            Cache::forget('report_dashboard_catalogos_v1');

            $this->notificarPosToggleStatus($registro, $novoStatus);
            $this->dispatch('sucesso', msg: 'Status do ciclo atualizado com sucesso!');
            return;
        }

        // REGRA 3: Formulários (podem existir N ativos simultaneamente; ao ativar sai de rascunho)
        if ($registro instanceof Formulario || $this->modelClass === Formulario::class) {
            $dadosUpdate = [$coluna => $novoStatus];

            $temColunaRascunho = (bool) Cache::remember(
                'schema_formularios_has_is_rascunho_v1',
                3600,
                fn() => Schema::hasColumn('formularios', 'is_rascunho')
            );

            if ($novoStatus && $temColunaRascunho) {
                $dadosUpdate['is_rascunho'] = false;
            }

            $registro->update($dadosUpdate);
            $this->notificarPosToggleStatus($registro, $novoStatus);
            $this->dispatch('sucesso', msg: 'Status do formulário atualizado com sucesso!');
            return;
        }

        // Comportamento padrão para outras models do sistema
        if ($novoStatus && $unicoAtivo) {
            DB::transaction(function () use ($registro, $id, $coluna, $novoStatus): void {
                $this->modelClass::where('id', '!=', $id)
                    ->where($coluna, true)
                    ->update([$coluna => false]);

                $registro->update([$coluna => $novoStatus]);
            });
        } else {
            $registro->update([$coluna => $novoStatus]);
        }

        $this->notificarPosToggleStatus($registro, $novoStatus);
        $this->dispatch('sucesso', msg: 'Status atualizado com sucesso!');
    }

    /**
     * Hook opcional para componentes que precisem invalidar caches próprios após o toggle.
     */
    private function notificarPosToggleStatus(object $registro, bool $novoStatus): void
    {
        if (method_exists($this, 'aposAlternarStatus')) {
            $this->aposAlternarStatus($registro, $novoStatus);
        }
    }
}