<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Desativa o bloco transacional automático do Laravel nesta migration
     * para permitir CREATE/DROP INDEX CONCURRENTLY no PostgreSQL
     * (evita lock de escrita nas tabelas durante a criação dos índices).
     */
    public $withinTransaction = false;

    /**
     * Colunas textuais de tabelas com alto volume frequentemente pesquisadas
     * com ILIKE '%termo%' ou LIKE '%termo%'.
     *
     * @var array<int, array{table: string, column: string, index: string}>
     */
    private array $indicesTrgm = [
        // Inscrições (busca por nome, e-mail e CPF)
        ['table' => 'inscricoes', 'column' => 'nome', 'index' => 'idx_inscricoes_nome_trgm'],
        ['table' => 'inscricoes', 'column' => 'email', 'index' => 'idx_inscricoes_email_trgm'],
        ['table' => 'inscricoes', 'column' => 'cpf', 'index' => 'idx_inscricoes_cpf_trgm'],

        // Base de Estudantes
        ['table' => 'students', 'column' => 'name', 'index' => 'idx_students_name_trgm'],
        ['table' => 'students', 'column' => 'email', 'index' => 'idx_students_email_trgm'],
        ['table' => 'students', 'column' => 'cpf', 'index' => 'idx_students_cpf_trgm'],

        // Usuários Administrativos
        ['table' => 'users', 'column' => 'name', 'index' => 'idx_users_name_trgm'],
        ['table' => 'users', 'column' => 'email', 'index' => 'idx_users_email_trgm'],

        // Logs de Comunicação (E-mail e WhatsApp Suri)
        ['table' => 'comunicacao_logs', 'column' => 'destinatario', 'index' => 'idx_comunicacao_logs_destinatario_trgm'],
        ['table' => 'comunicacao_logs', 'column' => 'assunto', 'index' => 'idx_comunicacao_logs_assunto_trgm'],

        // Logs de Auditoria
        ['table' => 'auditoria_logs', 'column' => 'usuario_nome', 'index' => 'idx_auditoria_logs_usuario_nome_trgm'],
        ['table' => 'auditoria_logs', 'column' => 'usuario_login', 'index' => 'idx_auditoria_logs_usuario_login_trgm'],

        // Formulários Gerais
        ['table' => 'formularios', 'column' => 'titulo', 'index' => 'idx_formularios_titulo_trgm'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // 1. Habilita a extensão pg_trgm apenas se ainda não estiver ativa
        $jaInstalada = DB::table('pg_extension')
            ->where('extname', 'pg_trgm')
            ->exists();

        if (!$jaInstalada) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        }

        // 2. Cria os índices GIN sem bloquear escritas
        foreach ($this->indicesTrgm as $item) {
            $table  = $item['table'];
            $column = $item['column'];
            $index  = $item['index'];

            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::statement(
                "CREATE INDEX CONCURRENTLY IF NOT EXISTS \"{$index}\" ON \"{$table}\" USING gin (\"{$column}\" gin_trgm_ops)"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->indicesTrgm as $item) {
            $index = $item['index'];
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS \"{$index}\"");
        }
    }
};