<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cursos', function (Blueprint $table) {
            if (!Schema::hasColumn('cursos', 'resumo')) {
                $table->text('resumo')->nullable()->after('slug');
            }
            if (!Schema::hasColumn('cursos', 'aplicacao')) {
                $table->text('aplicacao')->nullable()->after('resumo');
            }
        });

        if (!Schema::hasTable('curso_unidade_turno_professor')) {
            Schema::create('curso_unidade_turno_professor', function (Blueprint $table) {
                $table->id();
                $table->foreignId('curso_id')->constrained('cursos')->cascadeOnDelete();
                $table->foreignId('unidade_id')->constrained('unidades')->cascadeOnDelete();
                $table->foreignId('turno_id')->constrained('turnos')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(
                    ['curso_id', 'unidade_id', 'turno_id', 'user_id'],
                    'cutp_curso_unidade_turno_user_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('curso_unidade_turno_professor');

        Schema::table('cursos', function (Blueprint $table) {
            $cols = array_filter(['resumo', 'aplicacao'], fn($c) => Schema::hasColumn('cursos', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};