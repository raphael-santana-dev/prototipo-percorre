<?php

namespace App\Modules\FeatureToggle\Application\Services;

use App\Modules\FeatureToggle\Domain\Models\Feature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use WeakMap;

class FeatureService
{
    public const CACHE_MAP_KEY = 'features_status_map_v1';
    public const CACHE_MODULES_KEY = 'features_modulos_disponiveis_v1';

    /**
     * Memoização em memória vinculada ao ciclo de vida do Request atual.
     * Evita múltiplas idas ao Cache (DB/Redis) na mesma página sem vazar estado em workers de fila.
     */
    private static ?WeakMap $requestMemo = null;

    /**
     * Retorna o mapa completo ['nome_da_feature' => bool] com 1 única leitura por requisição.
     */
    public function getStatusMap(): array
    {
        $podeUsarMemoRequest = !app()->runningInConsole() && app()->bound('request');

        if ($podeUsarMemoRequest) {
            self::$requestMemo ??= new WeakMap();
            $req = request();

            if (isset(self::$requestMemo[$req])) {
                return self::$requestMemo[$req];
            }
        }

        $mapa = Cache::rememberForever(self::CACHE_MAP_KEY, function (): array {
            return Feature::query()
                ->pluck('is_active', 'name')
                ->mapWithKeys(fn($active, $name) => [
                    strtolower(trim((string) $name)) => (bool) $active,
                ])
                ->all();
        });

        if ($podeUsarMemoRequest) {
            self::$requestMemo[request()] = $mapa;
        }

        return $mapa;
    }

    /**
     * Verifica se uma feature está ativa utilizando o mapa unificado.
     */
    public function isActive(string $name): bool
    {
        $chave = strtolower(trim($name));
        if ($chave === '') {
            return false;
        }

        return $this->getStatusMap()[$chave] ?? false;
    }

    /**
     * Limpa o cache persistente (DB/Redis) e a memoização em RAM da requisição atual.
     */
    public function clearCache(): void
    {
        Cache::forget(self::CACHE_MAP_KEY);
        Cache::forget(self::CACHE_MODULES_KEY);

        if (self::$requestMemo !== null && !app()->runningInConsole() && app()->bound('request')) {
            unset(self::$requestMemo[request()]);
        }
    }

    /**
     * Ativa ou desativa uma feature e limpa o cache unificado.
     */
    public function toggle(string $name, bool $status): void
    {
        $nomeNormalizado = strtolower(trim($name));

        Feature::updateOrCreate(
            ['name' => $nomeNormalizado],
            ['is_active' => $status]
        );

        $this->clearCache();
    }

    /**
     * Cria uma nova feature (se não existir) e limpa o cache unificado.
     */
    public function create(string $module, string $name, ?string $description = null): Feature
    {
        $nomeNormalizado   = strtolower(trim($name));
        $moduloNormalizado = strtolower(trim($module));

        $feature = Feature::firstOrCreate(
            ['name' => $nomeNormalizado],
            [
                'module'      => $moduloNormalizado,
                'description' => $description !== null ? trim($description) : '',
                'is_active'   => false,
                'slug'        => Str::slug($nomeNormalizado),
            ]
        );

        $this->clearCache();

        return $feature;
    }
}