<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ciclos', function (Blueprint $table) {
            if (!Schema::hasColumn('ciclos', 'datas_metricas')) {
                $table->json('datas_metricas')->nullable()->after('data_fim_matricula');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ciclos', function (Blueprint $table) {
            if (Schema::hasColumn('ciclos', 'datas_metricas')) {
                $table->dropColumn('datas_metricas');
            }
        });
    }
};