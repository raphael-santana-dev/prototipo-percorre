<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Desativa a transação automática para permitir CREATE/DROP INDEX CONCURRENTLY
     * no PostgreSQL sem travar escritas nas tabelas em produção.
     */
    public $withinTransaction = false;

    /**
     * Resolve o nome real da tabela a partir da Model (com fallback seguro).
     */
    private function tabelaModel(string $modelClass, string $fallback): string
    {
        if (class_exists($modelClass)) {
            return (new $modelClass())->getTable();
        }

        return $fallback;
    }

    /**
     * Retorna a definição completa dos índices compostos, funcionais e parciais.
     *
     * @return array<int, array{
     *     index: string,
     *     table: string,
     *     required_columns: array<int, string>,
     *     expression: string,
     *     where?: string
     * }>
     */
    private function definicoesIndices(): array
    {
        $tblInscricoes       = $this->tabelaModel(\App\Models\Inscricao::class, 'inscricoes');
        $tblStudents         = $this->tabelaModel(\App\Modules\Student\Domain\Models\Student::class, 'students');
        $tblUsers            = $this->tabelaModel(\App\Models\User::class, 'users');
        $tblComunicacaoLogs  = $this->tabelaModel(\App\Modules\Comunicacao\Domain\Models\ComunicacaoLog::class, 'comunicacao_logs');
        $tblInscricaoContato = $this->tabelaModel(\App\Models\InscricaoContato::class, 'inscricao_contatos');
        $tblAuditoriaLogs    = $this->tabelaModel(\App\Models\AuditoriaLog::class, 'auditoria_logs');
        $tblSystemTasks      = $this->tabelaModel(\App\Models\SystemTask::class, 'system_tasks');
        $tblSolicitacoes     = $this->tabelaModel(\App\Models\Solicitacao::class, 'solicitacoes');
        $tblCampoFormularios = $this->tabelaModel(\App\Models\CampoFormulario::class, 'campo_formularios');
        $tblOfertaVagas      = $this->tabelaModel(\App\Models\OfertaVaga::class, 'ofertas_vagas');

        return [
            // =================================================================
            // 1. ÍNDICES COMPOSTOS (FILTROS, AGRUPAMENTOS, RANKING E SCOPES)
            // =================================================================

            // Contagem de métricas por status + filtros combinados por ciclo e status
            [
                'index'            => 'idx_inscricoes_ciclo_status',
                'table'            => $tblInscricoes,
                'required_columns' => ['ciclo_id', 'status_inscricao_id'],
                'expression'       => '"ciclo_id", "status_inscricao_id"',
            ],

            // Contagem de vagas por turma e filtros por ciclo + unidade/curso/turno
            [
                'index'            => 'idx_inscricoes_ciclo_turma',
                'table'            => $tblInscricoes,
                'required_columns' => ['ciclo_id', 'unidade_id', 'curso_id', 'turno_id'],
                'expression'       => '"ciclo_id", "unidade_id", "curso_id", "turno_id"',
            ],

            // Escopo de acesso por vínculo (FiltraPorVinculo) usando tuplas IN (unidade_id, curso_id, turno_id)
            [
                'index'            => 'idx_inscricoes_vinculo_trinca',
                'table'            => $tblInscricoes,
                'required_columns' => ['unidade_id', 'curso_id', 'turno_id'],
                'expression'       => '"unidade_id", "curso_id", "turno_id"',
            ],

            // Vínculo estudante <-> inscrições (filtro de matriculados e EXISTS do FiltraPorVinculo em students)
            [
                'index'            => 'idx_inscricoes_student_turma',
                'table'            => $tblInscricoes,
                'required_columns' => ['student_id', 'unidade_id', 'curso_id', 'turno_id'],
                'expression'       => '"student_id", "unidade_id", "curso_id", "turno_id"',
                'where'            => '"student_id" IS NOT NULL',
            ],

            // Ordenação por ranking geral / pontuação e ação "Selecionar Top X"
            [
                'index'            => 'idx_inscricoes_ciclo_ranking',
                'table'            => $tblInscricoes,
                'required_columns' => ['ciclo_id', 'posicao_ranking_geral', 'pontuacao_total'],
                'expression'       => '"ciclo_id", "posicao_ranking_geral" ASC NULLS LAST, "pontuacao_total" DESC',
            ],

            // Filtros SARGables por data de cadastro e gráficos diários no Dashboard
            [
                'index'            => 'idx_inscricoes_ciclo_created_at',
                'table'            => $tblInscricoes,
                'required_columns' => ['ciclo_id', 'created_at'],
                'expression'       => '"ciclo_id", "created_at"',
            ],

            // Filtros por data de submissão / intervalos de métricas
            [
                'index'            => 'idx_inscricoes_ciclo_data_inscricao',
                'table'            => $tblInscricoes,
                'required_columns' => ['ciclo_id', 'data_inscricao'],
                'expression'       => '"ciclo_id", "data_inscricao"',
            ],

            // Oferta de vagas por ciclo e turma
            [
                'index'            => 'idx_ofertas_vagas_ciclo_turma',
                'table'            => $tblOfertaVagas,
                'required_columns' => ['ciclo_id', 'unidade_id', 'curso_id', 'turno_id'],
                'expression'       => '"ciclo_id", "unidade_id", "curso_id", "turno_id"',
            ],

            // Logs de comunicação: coluna "Aviso Finalização" na listagem + Anti-Spam por gatilho
            [
                'index'            => 'idx_comunicacao_logs_insc_gatilho_status',
                'table'            => $tblComunicacaoLogs,
                'required_columns' => ['inscricao_id', 'gatilho', 'status'],
                'expression'       => '"inscricao_id", "gatilho", "status"',
            ],

            // Logs de comunicação: drawer de histórico ordenado por data decrescente
            [
                'index'            => 'idx_comunicacao_logs_insc_created_desc',
                'table'            => $tblComunicacaoLogs,
                'required_columns' => ['inscricao_id', 'created_at'],
                'expression'       => '"inscricao_id", "created_at" DESC',
            ],

            // Logs de comunicação: fila de disparo em lote (ProcessarComunicadoJob::chunkById)
            [
                'index'            => 'idx_comunicacao_logs_comunicado_status_id',
                'table'            => $tblComunicacaoLogs,
                'required_columns' => ['comunicado_id', 'status', 'id'],
                'expression'       => '"comunicado_id", "status", "id"',
            ],

            // Flags de contato na listagem de inscrições + histórico por canal no modal
            [
                'index'            => 'idx_inscricao_contatos_insc_canal_data',
                'table'            => $tblInscricaoContato,
                'required_columns' => ['inscricao_id', 'canal', 'data_contato'],
                'expression'       => '"inscricao_id", "canal", "data_contato" DESC',
            ],

            // Linha do tempo de auditoria nas telas de detalhes
            [
                'index'            => 'idx_auditoria_logs_tabela_reg_created',
                'table'            => $tblAuditoriaLogs,
                'required_columns' => ['tabela_alterada', 'registro_id', 'created_at'],
                'expression'       => '"tabela_alterada", "registro_id", "created_at" DESC',
            ],

            // Badge global de tarefas em andamento no header (SystemTaskProgress)
            [
                'index'            => 'idx_system_tasks_user_status_id',
                'table'            => $tblSystemTasks,
                'required_columns' => ['user_id', 'status', 'id'],
                'expression'       => '"user_id", "status", "id" DESC',
            ],

            // Badge global de solicitações pendentes no header (NotificationBadge)
            [
                'index'            => 'idx_solicitacoes_status_responsavel',
                'table'            => $tblSolicitacoes,
                'required_columns' => ['status', 'responsavel_id'],
                'expression'       => '"status", "responsavel_id"',
            ],

            // Construtor de formulários e formulários públicos (ciclos)
            [
                'index'            => 'idx_campo_formularios_ciclo_etapa_ordem',
                'table'            => $tblCampoFormularios,
                'required_columns' => ['ciclo_id', 'etapa', 'ordem'],
                'expression'       => '"ciclo_id", "etapa", "ordem"',
                'where'            => '"ciclo_id" IS NOT NULL',
            ],

            // Construtor de formulários e formulários públicos (formulários avulsos/aprendizagem)
            [
                'index'            => 'idx_campo_formularios_form_etapa_ordem',
                'table'            => $tblCampoFormularios,
                'required_columns' => ['formulario_id', 'etapa', 'ordem'],
                'expression'       => '"formulario_id", "etapa", "ordem"',
                'where'            => '"formulario_id" IS NOT NULL',
            ],

            // =================================================================
            // 2. ÍNDICES FUNCIONAIS (BUSCAS CASE-INSENSITIVE POR E-MAIL)
            // =================================================================

            [
                'index'            => 'idx_inscricoes_lower_email',
                'table'            => $tblInscricoes,
                'required_columns' => ['email'],
                'expression'       => 'LOWER("email")',
                'where'            => '"email" IS NOT NULL',
            ],
            [
                'index'            => 'idx_students_lower_email',
                'table'            => $tblStudents,
                'required_columns' => ['email'],
                'expression'       => 'LOWER("email")',
                'where'            => '"email" IS NOT NULL',
            ],
            [
                'index'            => 'idx_users_lower_email',
                'table'            => $tblUsers,
                'required_columns' => ['email'],
                'expression'       => 'LOWER("email")',
                'where'            => '"email" IS NOT NULL',
            ],
            [
                'index'            => 'idx_comunicacao_logs_lower_destinatario',
                'table'            => $tblComunicacaoLogs,
                'required_columns' => ['destinatario'],
                'expression'       => 'LOWER("destinatario")',
                'where'            => '"destinatario" IS NOT NULL',
            ],

            // =================================================================
            // 3. ÍNDICES PARCIAIS ESPECÍFICOS (ULTRA-COMPACTOS)
            // =================================================================

            // Filtro de quem enviou Laudo Médico PcD no JSON dados_dinamicos
            [
                'index'            => 'idx_inscricoes_com_laudo_pcd',
                'table'            => $tblInscricoes,
                'required_columns' => ['ciclo_id', 'dados_dinamicos'],
                'expression'       => '"ciclo_id", "id"',
                'where'            => "COALESCE(NULLIF((\"dados_dinamicos\"->>'laudo_pcd'), ''), '') <> ''",
            ],

            // Subquery de estudantes matriculados (filtro de matrícula e ocupação de vagas por matrícula)
            [
                'index'            => 'idx_students_matriculado_true',
                'table'            => $tblStudents,
                'required_columns' => ['id', 'matriculado'],
                'expression'       => '"id"',
                'where'            => '"matriculado" = true',
            ],

            // Checagem diária de permissões temporárias expiradas (AppServiceProvider)
            [
                'index'            => 'idx_model_has_permissions_expires_at',
                'table'            => 'model_has_permissions',
                'required_columns' => ['model_id', 'model_type', 'expires_at'],
                'expression'       => '"model_id", "model_type", "expires_at"',
                'where'            => '"expires_at" IS NOT NULL',
            ],
        ];
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $tabelasAtualizadas = [];

        foreach ($this->definicoesIndices() as $def) {
            $table = $def['table'];

            if (!Schema::hasTable($table)) {
                continue;
            }

            $todasColunasExistem = true;
            foreach ($def['required_columns'] as $col) {
                if (!Schema::hasColumn($table, $col)) {
                    $todasColunasExistem = false;
                    break;
                }
            }

            if (!$todasColunasExistem) {
                continue;
            }

            $whereSql = !empty($def['where']) ? " WHERE {$def['where']}" : '';

            DB::statement(
                "CREATE INDEX CONCURRENTLY IF NOT EXISTS \"{$def['index']}\" ON \"{$table}\" ({$def['expression']}){$whereSql}"
            );

            $tabelasAtualizadas[$table] = true;
        }

        // Atualiza as estatísticas do planejador do PostgreSQL para usar os novos índices imediatamente
        foreach (array_keys($tabelasAtualizadas) as $table) {
            DB::statement("ANALYZE \"{$table}\"");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->definicoesIndices() as $def) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS \"{$def['index']}\"");
        }
    }
};