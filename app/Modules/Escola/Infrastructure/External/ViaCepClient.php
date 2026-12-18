<?php

namespace App\Modules\Escola\Infrastructure\External;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ViaCepClient
{
    public function consultar(?string $cep): ?array
    {
        $digits = preg_replace('/\D+/', '', (string) $cep);

        if (strlen($digits) !== 8) {
            return null;
        }

        $cacheKey = "viacep:v1:{$digits}";

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(2)
                ->timeout(4)
                ->retry(2, 150, throw: false)
                ->get("https://viacep.com.br/ws/{$digits}/json/");

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();

            if (! is_array($data) || ($data['erro'] ?? false)) {
                Cache::put($cacheKey, null, now()->addMinutes(10));

                return null;
            }

            $resultado = [
                'cep'         => $digits,
                'logradouro'  => $this->limpar($data['logradouro'] ?? null),
                'complemento' => $this->limpar($data['complemento'] ?? null),
                'unidade'     => $this->limpar($data['unidade'] ?? null),
                'bairro'      => $this->limpar($data['bairro'] ?? null),
                'municipio'   => $this->limpar($data['localidade'] ?? null),
                'uf'          => $this->limpar($data['uf'] ?? null),
                'estado'      => $this->limpar($data['estado'] ?? null),
                'regiao'      => $this->limpar($data['regiao'] ?? null),
                'ibge'        => $this->limpar($data['ibge'] ?? null),
                'gia'         => $this->limpar($data['gia'] ?? null),
                'ddd'         => $this->limpar($data['ddd'] ?? null),
                'siafi'       => $this->limpar($data['siafi'] ?? null),
            ];

            Cache::put($cacheKey, $resultado, now()->addDays(30));

            return $resultado;
        } catch (\Throwable $e) {
            Log::warning('Falha ao consultar ViaCEP', [
                'cep'   => $digits,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function limpar(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }
}