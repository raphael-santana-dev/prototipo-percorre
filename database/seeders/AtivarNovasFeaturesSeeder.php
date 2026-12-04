<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use App\Modules\FeatureToggle\Domain\Models\Feature;

class AtivarNovasFeaturesSeeder extends Seeder
{
    public function run(): void
    {
        $prefixosNovos = [
            'principal.',
            'financeiro.orcamento.',
            'financeiro.centro_custo.',
            'financeiro.natureza.',
            'inscricao.ciclo.',
            'inscricao.inscritos.',
            'secretaria.',
            'instituicao.',
            'comunicacao.',
            'educacional.',
            'administracao.',
        ];

        $chavesExatas = [
            'ia.configuracao',
        ];

        $features = Feature::query()
            ->where(function ($query) use ($prefixosNovos, $chavesExatas) {
                $query->whereIn('name', $chavesExatas);

                foreach ($prefixosNovos as $prefixo) {
                    $query->orWhere('name', 'like', $prefixo . '%');
                }
            })
            ->get();

        if ($features->isEmpty()) {
            $this->command?->warn('Nenhuma das novas features foi encontrada. Execute o PermissoesFeaturesSeeder antes.');
            return;
        }

        $ativadas = 0;

        foreach ($features as $feature) {
            if (!$feature->is_active) {
                $feature->update(['is_active' => true]);
                $ativadas++;
            }

            Cache::forget("feature_status_{$feature->name}");
        }

        $this->command?->info("Concluído: {$features->count()} feature(s) verificada(s), {$ativadas} ativada(s) e cache limpo.");
    }
}