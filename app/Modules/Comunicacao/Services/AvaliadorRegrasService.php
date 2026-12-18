<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\CampoFormulario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AvaliadorRegrasService
{
    /**
     * Avalia um conjunto de regras dinâmicas (AND / OR) contra um registro (model ou stdClass)
     * e/ou um array de respostas dinâmicas.
     */
    public static function avaliar(array $regras, ?object $registro = null, array $dadosDinamicos = []): bool
    {
        $regrasValidas = array_values(array_filter(
            $regras,
            fn($r) => is_array($r) && trim((string) ($r['campo'] ?? '')) !== ''
        ));

        if (empty($regrasValidas)) {
            return true;
        }

        if (empty($dadosDinamicos) && $registro && isset($registro->dados_dinamicos)) {
            $dadosDinamicos = is_array($registro->dados_dinamicos)
                ? $registro->dados_dinamicos
                : (json_decode((string) ($registro->dados_dinamicos ?? '{}'), true) ?: []);
        }

        $resultadoFinal = null;

        foreach ($regrasValidas as $regra) {
            $passou   = self::avaliarRegraIndividual($regra, $registro, $dadosDinamicos);
            $conector = strtoupper((string) ($regra['conector'] ?? 'AND')) === 'OR' ? 'OR' : 'AND';

            $resultadoFinal = ($resultadoFinal === null)
                ? $passou
                : ($conector === 'OR' ? ($resultadoFinal || $passou) : ($resultadoFinal && $passou));
        }

        return $resultadoFinal ?? true;
    }

    public static function avaliarRegraIndividual(array $regra, ?object $registro, array $dadosDinamicos): bool
    {
        $campo = trim((string) ($regra['campo'] ?? ''));
        if ($campo === '') {
            return true;
        }

        $op   = self::normalizarOperador((string) ($regra['operador'] ?? '='));
        $alvo = mb_strtolower(trim((string) ($regra['valor'] ?? '')), 'UTF-8');

        if (str_starts_with($campo, 'fixo:')) {
            $col      = substr($campo, 5);
            $valBruto = $registro ? ($registro->{$col} ?? '') : '';
        } elseif (array_key_exists($campo, $dadosDinamicos)) {
            $valBruto = $dadosDinamicos[$campo];
        } else {
            $valBruto = $registro ? ($registro->{$campo} ?? '') : '';
        }

        $respostas = is_array($valBruto)
            ? array_map(fn($v) => mb_strtolower(trim((string) $v), 'UTF-8'), array_filter($valBruto, 'is_scalar'))
            : [mb_strtolower(trim((string) $valBruto), 'UTF-8')];

        $respostas  = array_values(array_filter($respostas, fn($v) => $v !== ''));
        $opcoesAlvo = array_values(array_filter(
            array_map(fn($v) => mb_strtolower(trim($v), 'UTF-8'), explode(',', $alvo)),
            fn($v) => $v !== ''
        ));

        return match ($op) {
            'empty'        => empty($respostas),
            'not_empty'    => !empty($respostas),
            '='            => in_array($alvo, $respostas, true) || implode(',', $respostas) === $alvo,
            '!='           => !in_array($alvo, $respostas, true) && implode(',', $respostas) !== $alvo,
            'in'           => !empty(array_intersect($respostas, $opcoesAlvo)),
            'not_in'       => empty(array_intersect($respostas, $opcoesAlvo)),
            'contains'     => $alvo !== '' && self::algumContem($respostas, $alvo),
            'not_contains' => $alvo === '' || !self::algumContem($respostas, $alvo),
            default        => true,
        };
    }

    private static function normalizarOperador(string $op): string
    {
        return match (strtolower(trim($op))) {
            'contem'     => 'contains',
            'preenchido' => 'not_empty',
            'vazio'      => 'empty',
            default      => strtolower(trim($op)),
        };
    }

    private static function algumContem(array $respostas, string $alvo): bool
    {
        foreach ($respostas as $r) {
            if (str_contains($r, $alvo)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lista campos fixos e dinâmicos disponíveis para filtros avançados (com cache por contexto).
     *
     * @return array<string, string>
     */
    public static function camposDisponiveisParaFiltro(?int $cicloId = null, ?int $formularioId = null, bool $incluirFixos = true): array
    {
        $cacheKey = sprintf(
            'com_campos_filtro_c%s_f%s_fx%d_v1',
            $cicloId ?: 'all',
            $formularioId ?: 'all',
            $incluirFixos ? 1 : 0
        );

        return Cache::remember($cacheKey, 300, function () use ($cicloId, $formularioId, $incluirFixos) {
            $campos = [];

            if ($incluirFixos) {
                $campos = [
                    'fixo:possui_deficiencia'   => '[Fixo] Pessoa com Deficiência (sim/nao)',
                    'fixo:natureza_deficiencia' => '[Fixo] Natureza da Deficiência',
                    'fixo:estado'               => '[Fixo] Estado (UF)',
                    'fixo:cidade'               => '[Fixo] Cidade',
                    'fixo:bairro'               => '[Fixo] Bairro',
                    'fixo:regiao'               => '[Fixo] Região (centro, norte, sul, leste, oeste)',
                    'fixo:etapa_atual'          => '[Fixo] Etapa / Passo Atual (99 = Finalizado)',
                    'fixo:unidade_id'           => '[Fixo] ID da Unidade',
                    'fixo:curso_id'             => '[Fixo] ID do Curso',
                    'fixo:turno_id'             => '[Fixo] ID do Turno',
                ];
            }

            if (class_exists(CampoFormulario::class) && ComunicacaoSchemaService::temTabela('campo_formularios')) {
                $queryDin = CampoFormulario::select(['id', 'etapa', 'name', 'label'])
                    ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                    ->orderBy('etapa')
                    ->orderBy('ordem');

                if ($formularioId) {
                    $queryDin->where('formulario_id', $formularioId);
                } elseif ($cicloId) {
                    $queryDin->where('ciclo_id', $cicloId);
                }

                foreach ($queryDin->limit(150)->get() as $c) {
                    $label = trim(strip_tags((string) $c->label)) ?: $c->name;
                    $campos[$c->name] = "Pág. #{$c->etapa} — " . Str::limit($label, 48) . " ({$c->name})";
                }
            }

            return $campos;
        });
    }
}