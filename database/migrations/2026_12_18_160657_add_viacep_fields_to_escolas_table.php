<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('escolas', function (Blueprint $table) {
            // Garante que apenas `nome` seja obrigatório no banco
            if (Schema::hasColumn('escolas', 'tipo')) {
                $table->string('tipo', 30)->nullable()->change();
            }

            if (Schema::hasColumn('escolas', 'regiao')) {
                $table->string('regiao', 120)->nullable()->change();
            } else {
                $table->string('regiao', 120)->nullable();
            }

            // Campos ViaCEP + endereço (todos opcionais)
            if (! Schema::hasColumn('escolas', 'cep')) {
                $table->char('cep', 8)->nullable()->after('nome');
            }
            if (! Schema::hasColumn('escolas', 'logradouro')) {
                $table->string('logradouro', 255)->nullable()->after('cep');
            }
            if (! Schema::hasColumn('escolas', 'numero')) {
                $table->string('numero', 20)->nullable()->after('logradouro');
            }
            if (! Schema::hasColumn('escolas', 'complemento')) {
                $table->string('complemento', 150)->nullable()->after('numero');
            }
            if (! Schema::hasColumn('escolas', 'unidade')) {
                $table->string('unidade', 100)->nullable()->after('complemento');
            }
            if (! Schema::hasColumn('escolas', 'bairro')) {
                $table->string('bairro', 120)->nullable()->after('unidade');
            }
            if (! Schema::hasColumn('escolas', 'municipio')) {
                $table->string('municipio', 120)->nullable()->after('bairro'); // `localidade` do ViaCEP
            }
            if (! Schema::hasColumn('escolas', 'uf')) {
                $table->char('uf', 2)->nullable()->after('municipio');
            }
            if (! Schema::hasColumn('escolas', 'estado')) {
                $table->string('estado', 60)->nullable()->after('uf');
            }
            if (! Schema::hasColumn('escolas', 'ibge')) {
                $table->char('ibge', 7)->nullable()->after('regiao');
            }
            if (! Schema::hasColumn('escolas', 'gia')) {
                $table->string('gia', 10)->nullable()->after('ibge');
            }
            if (! Schema::hasColumn('escolas', 'ddd')) {
                $table->char('ddd', 2)->nullable()->after('gia');
            }
            if (! Schema::hasColumn('escolas', 'siafi')) {
                $table->string('siafi', 10)->nullable()->after('ddd');
            }
        });

        // Índices parciais para PostgreSQL (ignoram registros com SoftDeletes)
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS escolas_ativos_nome_idx ON escolas (nome) WHERE deleted_at IS NULL');
            DB::statement('CREATE INDEX IF NOT EXISTS escolas_ativos_filtros_idx ON escolas (status, regiao, uf) WHERE deleted_at IS NULL');
            DB::statement('CREATE INDEX IF NOT EXISTS escolas_ativos_municipio_idx ON escolas (municipio) WHERE deleted_at IS NULL AND municipio IS NOT NULL');
            DB::statement('CREATE INDEX IF NOT EXISTS escolas_ativos_cep_idx ON escolas (cep) WHERE deleted_at IS NULL AND cep IS NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS escolas_ativos_nome_idx');
            DB::statement('DROP INDEX IF EXISTS escolas_ativos_filtros_idx');
            DB::statement('DROP INDEX IF EXISTS escolas_ativos_municipio_idx');
            DB::statement('DROP INDEX IF EXISTS escolas_ativos_cep_idx');
        }

        Schema::table('escolas', function (Blueprint $table) {
            $colunas = [
                'cep', 'logradouro', 'numero', 'complemento', 'unidade',
                'bairro', 'municipio', 'uf', 'estado', 'ibge', 'gia', 'ddd', 'siafi',
            ];

            $existentes = array_values(array_filter($colunas, fn ($col) => Schema::hasColumn('escolas', $col)));
            if (! empty($existentes)) {
                $table->dropColumn($existentes);
            }
        });
    }
};