<?php

namespace App\Modules\Comunicacao\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ComunicacaoSchemaService
{
    /** @var array<string, bool> */
    private static array $memoTabelas = [];

    /** @var array<string, bool> */
    private static array $memoColunas = [];

    public static function temTabela(string $tabela): bool
    {
        if (array_key_exists($tabela, self::$memoTabelas)) {
            return self::$memoTabelas[$tabela];
        }

        return self::$memoTabelas[$tabela] = (bool) Cache::remember(
            "com_schema_tbl_{$tabela}_v1",
            3600,
            fn() => Schema::hasTable($tabela)
        );
    }

    public static function temColuna(string $tabela, string $coluna): bool
    {
        $key = "{$tabela}.{$coluna}";
        if (array_key_exists($key, self::$memoColunas)) {
            return self::$memoColunas[$key];
        }

        if (!self::temTabela($tabela)) {
            return self::$memoColunas[$key] = false;
        }

        return self::$memoColunas[$key] = (bool) Cache::remember(
            "com_schema_col_{$tabela}_{$coluna}_v1",
            3600,
            fn() => Schema::hasColumn($tabela, $coluna)
        );
    }

    public static function colunaTelefone(string $tabela): ?string
    {
        foreach (['celular', 'telefone', 'whatsapp'] as $col) {
            if (self::temColuna($tabela, $col)) {
                return $col;
            }
        }

        return null;
    }

    public static function limparMemo(): void
    {
        self::$memoTabelas = [];
        self::$memoColunas = [];
    }
}