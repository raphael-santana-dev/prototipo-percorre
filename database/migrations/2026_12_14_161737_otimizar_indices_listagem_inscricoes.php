<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // 1. Paginação padrão (ORDER BY id DESC) sem sort em memória
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_id_desc
            ON inscricoes (ciclo_id, id DESC)
            WHERE deleted_at IS NULL
        ");

        // 2. Ordenação e seleção rápida por Ranking Geral (Top 10/50/100)
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_ranking_geral
            ON inscricoes (ciclo_id, posicao_ranking_geral ASC NULLS LAST)
            WHERE deleted_at IS NULL
        ");

        // 3. Ordenação e seleção inteligente por Pontuação
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_pontuacao
            ON inscricoes (ciclo_id, pontuacao_total DESC, created_at ASC)
            WHERE deleted_at IS NULL
        ");

        // 4. Index-Only Scan para a coluna de Contatos (E-mail, WhatsApp, Telefone)
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricao_contatos_resumo
            ON inscricao_contatos (inscricao_id, canal, houve_resposta)
        ");

        // 5. Índice parcial para a coluna 'Aviso Finalização' (comunicacao_logs)
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_comunicacao_logs_finalizada_inscricao
            ON comunicacao_logs (inscricao_id, id DESC)
            WHERE gatilho = 'inscricao.finalizada' AND status <> 'erro'
        ");

        // 6. Índice para acelerar a abertura do Drawer de Histórico de Comunicações
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_comunicacao_logs_inscricao_created
            ON comunicacao_logs (inscricao_id, created_at DESC)
        ");

        // 7. Acelera busca ILIKE '%termo%' (nome, email, cpf) se pg_trgm estiver disponível
        try {
            $ext = DB::selectOne("SELECT 1 FROM pg_extension WHERE extname = 'pg_trgm'");
            if (!$ext) {
                DB::statement("CREATE EXTENSION IF NOT EXISTS pg_trgm");
            }

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_nome_trgm
                ON inscricoes USING GIN (nome gin_trgm_ops)
                WHERE deleted_at IS NULL
            ");
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_email_trgm
                ON inscricoes USING GIN (email gin_trgm_ops)
                WHERE deleted_at IS NULL
            ");
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_cpf_trgm
                ON inscricoes USING GIN (cpf gin_trgm_ops)
                WHERE deleted_at IS NULL
            ");
        } catch (\Throwable $e) {
            // Caso o usuário do banco não tenha permissão de superuser para habilitar pg_trgm, segue sem falhar
        }
    }

    public function down(): void
    {
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_id_desc");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_ranking_geral");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_pontuacao");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricao_contatos_resumo");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_comunicacao_logs_finalizada_inscricao");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_comunicacao_logs_inscricao_created");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_nome_trgm");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_email_trgm");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_cpf_trgm");
    }
};