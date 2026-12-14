<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // 1. Converte dados_dinamicos de json para jsonb (idempotente)
        $colType = DB::selectOne("
            SELECT data_type
            FROM information_schema.columns
            WHERE table_schema = current_schema()
              AND table_name = 'inscricoes'
              AND column_name = 'dados_dinamicos'
        ");

        if ($colType && strtolower((string) $colType->data_type) === 'json') {
            DB::statement("
                ALTER TABLE inscricoes
                ALTER COLUMN dados_dinamicos TYPE jsonb
                USING dados_dinamicos::jsonb
            ");
        }

        // 2. Índice GIN para filtros e consultas em campos dinâmicos (jsonb)
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_dados_dinamicos_gin
            ON inscricoes USING GIN (dados_dinamicos jsonb_path_ops)
            WHERE deleted_at IS NULL
        ");

        // 3. Índice funcional para evolução diária, intervalos de datas e 'Últimos 7 Dias'
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_data_efetiva
            ON inscricoes (ciclo_id, (COALESCE(data_inscricao, created_at)))
            WHERE deleted_at IS NULL
        ");

        // 4. Índice composto para filtros combinados e GROUPING SETS (status/unidade/curso/turno)
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_oferta_status
            ON inscricoes (ciclo_id, status_inscricao_id, unidade_id, curso_id, turno_id)
            WHERE deleted_at IS NULL
        ");

        // 5. Índice para 'Concluídos Fase X' e filtro por etapa
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_etapa
            ON inscricoes (ciclo_id, etapa_atual)
            WHERE deleted_at IS NULL
        ");

        // 6. Índices parciais para acelerar o EXISTS de Matriculados
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_inscricoes_ciclo_student
            ON inscricoes (ciclo_id, student_id)
            WHERE deleted_at IS NULL AND student_id IS NOT NULL
        ");

        $filtroSoftDeleteStudents = Schema::hasColumn('students', 'deleted_at')
            ? 'AND deleted_at IS NULL'
            : '';

        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_students_matriculados
            ON students (id)
            WHERE matriculado = true {$filtroSoftDeleteStudents}
        ");

        // 7. Índices auxiliares para cálculo de vagas e fases do ciclo
        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_ofertas_vagas_ciclo_filtros
            ON ofertas_vagas (ciclo_id, unidade_id, curso_id, turno_id)
        ");

        DB::statement("
            CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_formulario_fases_ciclo_lib
            ON formulario_fases (ciclo_id, data_liberacao)
        ");
    }

    public function down(): void
    {
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_dados_dinamicos_gin");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_data_efetiva");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_oferta_status");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_etapa");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_inscricoes_ciclo_student");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_students_matriculados");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_ofertas_vagas_ciclo_filtros");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_formulario_fases_ciclo_lib");
    }
};