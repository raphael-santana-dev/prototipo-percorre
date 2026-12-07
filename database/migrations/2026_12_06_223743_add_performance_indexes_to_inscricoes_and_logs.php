<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inscricoes', function (Blueprint $table) {
            $table->index(['ciclo_id', 'status_inscricao_id', 'posicao_ranking_geral'], 'idx_insc_ciclo_status_rank');
            $table->index(['ciclo_id', 'pontuacao_total', 'created_at'], 'idx_insc_ciclo_pts_created');
            $table->index(['ciclo_id', 'unidade_id', 'curso_id', 'turno_id'], 'idx_insc_ciclo_academico');
        });

        if (Schema::hasTable('inscricao_contatos')) {
            Schema::table('inscricao_contatos', function (Blueprint $table) {
                $table->index(['inscricao_id', 'canal'], 'idx_insc_contatos_insc_canal');
            });
        }

        if (Schema::hasTable('comunicacao_logs')) {
            Schema::table('comunicacao_logs', function (Blueprint $table) {
                $table->index(['inscricao_id', 'gatilho', 'status'], 'idx_com_logs_insc_gatilho_status');
            });
        }
    }

    public function down(): void
    {
        Schema::table('inscricoes', function (Blueprint $table) {
            $table->dropIndex('idx_insc_ciclo_status_rank');
            $table->dropIndex('idx_insc_ciclo_pts_created');
            $table->dropIndex('idx_insc_ciclo_academico');
        });

        if (Schema::hasTable('inscricao_contatos')) {
            Schema::table('inscricao_contatos', function (Blueprint $table) {
                $table->dropIndex('idx_insc_contatos_insc_canal');
            });
        }

        if (Schema::hasTable('comunicacao_logs')) {
            Schema::table('comunicacao_logs', function (Blueprint $table) {
                $table->dropIndex('idx_com_logs_insc_gatilho_status');
            });
        }
    }
};