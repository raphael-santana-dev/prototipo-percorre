<?php

namespace App\Traits;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WeakMap;

trait FiltraPorVinculo
{
    public function scopeApenasVinculosPermitidos($query)
    {
        $user   = auth()->user();
        $tabela = $this->getTable();
        $modulo = property_exists($this, 'moduloPermissao') ? (string) $this->moduloPermissao : $tabela;

        if (!$user || $this->usuarioTemVisaoGlobalMemo($user, $modulo)) {
            return $query;
        }

        $combinacoes = $this->combinacoesVinculoDoUsuario($user);

        // Possui combinações exatas cadastradas em user_vinculos_academicos
        if (!empty($combinacoes)) {
            $temUnidade = self::tabelaTemColuna($tabela, 'unidade_id');
            $temCurso   = self::tabelaTemColuna($tabela, 'curso_id');
            $temTurno   = self::tabelaTemColuna($tabela, 'turno_id');

            // Caso 1: Tabelas com a trinca completa (ex: inscricoes, ofertas_vagas)
            if ($temUnidade && $temCurso && $temTurno) {
                return $this->aplicarFiltroTrincas($query, $tabela, $combinacoes);
            }

            // Caso 2: Tabela de Estudantes (students) — filtra pelas inscrições do estudante que batem com as combinações
            if ($tabela === 'students') {
                return $query->whereExists(function ($sub) use ($combinacoes) {
                    $sub->select(DB::raw(1))
                        ->from('inscricoes')
                        ->whereColumn('inscricoes.student_id', 'students.id')
                        ->whereNull('inscricoes.deleted_at');

                    $this->aplicarFiltroTrincas($sub, 'inscricoes', $combinacoes);
                });
            }

            // Caso 3: Outras tabelas parciais (possuem apenas 1 ou 2 das 3 chaves)
            if ($temUnidade) {
                $unidadesIds = array_values(array_unique(array_filter(array_column($combinacoes, 'unidade_id'))));
                if (!empty($unidadesIds)) {
                    $query->whereIn("{$tabela}.unidade_id", $unidadesIds);
                }
            }
            if ($temCurso) {
                $cursosIds = array_values(array_unique(array_filter(array_column($combinacoes, 'curso_id'))));
                if (!empty($cursosIds)) {
                    $query->whereIn("{$tabela}.curso_id", $cursosIds);
                }
            }
            if ($temTurno) {
                $turnosIds = array_values(array_unique(array_filter(array_column($combinacoes, 'turno_id'))));
                if (!empty($turnosIds)) {
                    $query->whereIn("{$tabela}.turno_id", $turnosIds);
                }
            }

            return $query;
        }

        // Usuário marcado com "Travar por vínculo" sem combinações ativas: bloqueia listagem
        if (method_exists($user, 'possuiTravaPorVinculoAtiva') && $user->possuiTravaPorVinculoAtiva()) {
            return $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * Aplica filtro de trincas (unidade_id, curso_id, turno_id) usando sintaxe de tupla IN
     * no PostgreSQL para melhor uso de índices compostos.
     */
    private function aplicarFiltroTrincas($query, string $tabela, array $combinacoes)
    {
        $trincasCompletas = [];
        $parciais         = [];

        foreach ($combinacoes as $comb) {
            if (isset($comb['unidade_id'], $comb['curso_id'], $comb['turno_id'])) {
                $uId = (int) $comb['unidade_id'];
                $cId = (int) $comb['curso_id'];
                $tId = (int) $comb['turno_id'];
                $trincasCompletas["{$uId}:{$cId}:{$tId}"] = [$uId, $cId, $tId];
            } else {
                $parciais[] = $comb;
            }
        }

        $trincas = array_values($trincasCompletas);

        // Caminho rápido: todas as combinações possuem os 3 IDs preenchidos
        if (!empty($trincas) && empty($parciais)) {
            if (count($trincas) === 1) {
                [$uId, $cId, $tId] = $trincas[0];

                return $query
                    ->where("{$tabela}.unidade_id", $uId)
                    ->where("{$tabela}.curso_id", $cId)
                    ->where("{$tabela}.turno_id", $tId);
            }

            $placeholders = [];
            $bindings     = [];

            foreach ($trincas as [$uId, $cId, $tId]) {
                $placeholders[] = '(?, ?, ?)';
                $bindings[]     = $uId;
                $bindings[]     = $cId;
                $bindings[]     = $tId;
            }

            $inSql = implode(', ', $placeholders);

            return $query->whereRaw(
                "({$tabela}.unidade_id, {$tabela}.curso_id, {$tabela}.turno_id) IN ({$inSql})",
                $bindings
            );
        }

        // Fallback seguro caso exista alguma combinação parcial/nula
        return $query->where(function ($subQuery) use ($tabela, $combinacoes) {
            foreach ($combinacoes as $comb) {
                $subQuery->orWhere(function ($qPar) use ($tabela, $comb) {
                    $qPar->where("{$tabela}.unidade_id", $comb['unidade_id'] ?? null)
                         ->where("{$tabela}.curso_id", $comb['curso_id'] ?? null)
                         ->where("{$tabela}.turno_id", $comb['turno_id'] ?? null);
                });
            }
        });
    }

    /**
     * Memoriza temVisaoGlobal() por instância de usuário e módulo durante a requisição.
     */
    protected function usuarioTemVisaoGlobalMemo(object $user, string $modulo): bool
    {
        if (!method_exists($user, 'temVisaoGlobal')) {
            return true;
        }

        static $visaoMemo = null;
        $visaoMemo ??= new WeakMap();

        $mapa = $visaoMemo[$user] ?? [];
        if (!array_key_exists($modulo, $mapa)) {
            $mapa[$modulo]    = (bool) $user->temVisaoGlobal($modulo);
            $visaoMemo[$user] = $mapa;
        }

        return $mapa[$modulo];
    }

    /**
     * Memoriza as combinações do usuário por instância de usuário (WeakMap).
     * Seguro em requisições HTTP e em workers de longa duração.
     */
    protected function combinacoesVinculoDoUsuario(object $user): array
    {
        static $memo = null;
        $memo ??= new WeakMap();

        if (!isset($memo[$user])) {
            $memo[$user] = method_exists($user, 'obterCombinacoesVinculoAtivas')
                ? (array) $user->obterCombinacoesVinculoAtivas()
                : [];
        }

        return $memo[$user];
    }

    /**
     * Cache em dois níveis (RAM da requisição + Cache persistente por 1h)
     * para zerar consultas repetidas ao information_schema.columns.
     */
    protected static function tabelaTemColuna(string $tabela, string $coluna): bool
    {
        static $ramCache = [];
        $chave = "{$tabela}.{$coluna}";

        if (array_key_exists($chave, $ramCache)) {
            return $ramCache[$chave];
        }

        return $ramCache[$chave] = (bool) Cache::remember(
            "schema_col_{$tabela}_{$coluna}_v1",
            3600,
            fn() => Schema::hasColumn($tabela, $coluna)
        );
    }
}