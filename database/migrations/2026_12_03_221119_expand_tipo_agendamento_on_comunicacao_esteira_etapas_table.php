<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE comunicacao_esteira_etapas DROP CONSTRAINT IF EXISTS comunicacao_esteira_etapas_tipo_agendamento_check');
        }

        Schema::table('comunicacao_esteira_etapas', function (Blueprint $table) {
            $table->string('tipo_agendamento', 60)->default('data_fixa')->change();
        });
    }

    public function down(): void
    {
        // Mantém varchar(60) para não truncar registros existentes
    }
};