<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // 1. Permite que uma Esteira seja disparada diretamente por qualquer gatilho de evento do sistema
        if (Schema::hasTable('comunicacao_esteiras')) {
            Schema::table('comunicacao_esteiras', function (Blueprint $table) {
                if (!Schema::hasColumn('comunicacao_esteiras', 'evento_gatilho')) {
                    $table->string('evento_gatilho', 150)->nullable()->after('publico_alvo');
                }
                if (!Schema::hasColumn('comunicacao_esteiras', 'parametro_dias')) {
                    $table->unsignedInteger('parametro_dias')->nullable()->after('evento_gatilho');
                }
            });

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_esteiras_status_gatilho
                ON comunicacao_esteiras (status, evento_gatilho)
                WHERE evento_gatilho IS NOT NULL
            ");
        }

        // 2. Índices para comunicacao_esteira_disparos (elimina full scan no cron e nas telas de listagem/detalhes)
        if (Schema::hasTable('comunicacao_esteira_disparos')) {
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_esteira_disparos_lookup
                ON comunicacao_esteira_disparos (esteira_id, etapa_id, destinatario_email, entidade_id)
            ");

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_esteira_disparos_esteira_status
                ON comunicacao_esteira_disparos (esteira_id, status)
            ");

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_esteira_disparos_historico
                ON comunicacao_esteira_disparos (esteira_id, enviado_em DESC, id DESC)
            ");
        }

        // 3. Índices para comunicacao_logs (Monitor, Dashboard, Anti-Spam e Webhooks Suri)
        if (Schema::hasTable('comunicacao_logs')) {
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_comunicado_status
                ON comunicacao_logs (comunicado_id, status)
            ");

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_status_created
                ON comunicacao_logs (status, created_at DESC)
            ");

            if (Schema::hasColumn('comunicacao_logs', 'inscricao_id') && Schema::hasColumn('comunicacao_logs', 'gatilho')) {
                DB::statement("
                    CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_antispam_inscricao
                    ON comunicacao_logs (inscricao_id, gatilho, template_id, status)
                ");
            }

            if (Schema::hasColumn('comunicacao_logs', 'gatilho')) {
                DB::statement("
                    CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_gatilho_created
                    ON comunicacao_logs (gatilho, created_at DESC)
                ");
            }

            if (Schema::hasColumn('comunicacao_logs', 'tracking_token')) {
                DB::statement("
                    CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_tracking_token
                    ON comunicacao_logs (tracking_token)
                    WHERE tracking_token IS NOT NULL
                ");
            }

            if (Schema::hasColumn('comunicacao_logs', 'suri_message_id')) {
                DB::statement("
                    CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_suri_msg_id
                    ON comunicacao_logs (suri_message_id)
                    WHERE suri_message_id IS NOT NULL
                ");
            }

            if (Schema::hasColumn('comunicacao_logs', 'canal')) {
                DB::statement("
                    CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_logs_canal_created
                    ON comunicacao_logs (canal, created_at DESC)
                ");
            }
        }

        // 4. Índices para eventos de abertura e clique
        if (Schema::hasTable('comunicacao_log_eventos')) {
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_log_eventos_log_tipo
                ON comunicacao_log_eventos (comunicacao_log_id, tipo)
            ");

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_log_eventos_comunicado_tipo
                ON comunicacao_log_eventos (comunicado_id, tipo)
            ");

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_com_log_eventos_tipo_created
                ON comunicacao_log_eventos (tipo, created_at DESC)
            ");
        }

        // 5. Índices para comunicados e automacoes
        if (Schema::hasTable('comunicados')) {
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_comunicados_status_agendamento
                ON comunicados (status, data_agendamento)
            ");

            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_comunicados_template_created
                ON comunicados (template_id, created_at DESC)
            ");
        }

        if (Schema::hasTable('automacoes')) {
            DB::statement("
                CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_automacoes_gatilho_status
                ON automacoes (evento_gatilho, status)
            ");
        }
    }

    public function down(): void
    {
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_esteiras_status_gatilho");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_esteira_disparos_lookup");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_esteira_disparos_esteira_status");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_esteira_disparos_historico");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_comunicado_status");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_status_created");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_antispam_inscricao");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_gatilho_created");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_tracking_token");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_suri_msg_id");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_logs_canal_created");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_log_eventos_log_tipo");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_log_eventos_comunicado_tipo");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_com_log_eventos_tipo_created");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_comunicados_status_agendamento");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_comunicados_template_created");
        DB::statement("DROP INDEX CONCURRENTLY IF EXISTS idx_automacoes_gatilho_status");

        if (Schema::hasTable('comunicacao_esteiras')) {
            Schema::table('comunicacao_esteiras', function (Blueprint $table) {
                $drop = [];
                if (Schema::hasColumn('comunicacao_esteiras', 'evento_gatilho')) {
                    $drop[] = 'evento_gatilho';
                }
                if (Schema::hasColumn('comunicacao_esteiras', 'parametro_dias')) {
                    $drop[] = 'parametro_dias';
                }
                if (!empty($drop)) {
                    $table->dropColumn($drop);
                }
            });
        }
    }
};