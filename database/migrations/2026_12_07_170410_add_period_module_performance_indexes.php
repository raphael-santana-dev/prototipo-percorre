<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ofertas_vagas')) {
            Schema::table('ofertas_vagas', function (Blueprint $table) {
                $table->index(['ciclo_id', 'unidade_id', 'curso_id', 'turno_id'], 'idx_ofertas_ciclo_comb');
            });
        }

        if (Schema::hasTable('campo_formularios')) {
            Schema::table('campo_formularios', function (Blueprint $table) {
                $table->index(['ciclo_id', 'etapa', 'ordem'], 'idx_campos_ciclo_etapa_ordem');
            });
        }

        if (Schema::hasTable('formulario_fases')) {
            Schema::table('formulario_fases', function (Blueprint $table) {
                $table->index(['ciclo_id', 'data_liberacao'], 'idx_fases_ciclo_liberacao');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ofertas_vagas')) {
            Schema::table('ofertas_vagas', function (Blueprint $table) {
                $table->dropIndex('idx_ofertas_ciclo_comb');
            });
        }

        if (Schema::hasTable('campo_formularios')) {
            Schema::table('campo_formularios', function (Blueprint $table) {
                $table->dropIndex('idx_campos_ciclo_etapa_ordem');
            });
        }

        if (Schema::hasTable('formulario_fases')) {
            Schema::table('formulario_fases', function (Blueprint $table) {
                $table->dropIndex('idx_fases_ciclo_liberacao');
            });
        }
    }
};