<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formulario_fases', function (Blueprint $table) {
            if (!Schema::hasColumn('formulario_fases', 'canal_disparo')) {
                $table->string('canal_disparo', 20)->default('email')->after('email_template_id');
            }
            if (!Schema::hasColumn('formulario_fases', 'variaveis_map')) {
                $table->json('variaveis_map')->nullable()->after('canal_disparo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('formulario_fases', function (Blueprint $table) {
            if (Schema::hasColumn('formulario_fases', 'variaveis_map')) {
                $table->dropColumn('variaveis_map');
            }
            if (Schema::hasColumn('formulario_fases', 'canal_disparo')) {
                $table->dropColumn('canal_disparo');
            }
        });
    }
};