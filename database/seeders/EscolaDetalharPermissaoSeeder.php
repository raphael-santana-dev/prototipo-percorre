<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class EscolaDetalharPermissaoSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $chave = 'instituicao.escolas.detalhar';
        $permCols = Schema::getColumnListing('permissions');

        $dadosPerm = [];
        foreach (['module' => 'instituicao', 'modulo' => 'instituicao', 'submodule' => 'escolas', 'submodulo' => 'escolas', 'action' => 'detalhar', 'acao' => 'detalhar', 'description' => 'Visualizar detalhes completos da escola', 'descricao' => 'Visualizar detalhes completos da escola'] as $col => $val) {
            if (in_array($col, $permCols, true)) {
                $dadosPerm[$col] = $val;
            }
        }

        Permission::updateOrCreate(
            ['name' => $chave, 'guard_name' => 'web'],
            $dadosPerm
        );

        if (Schema::hasTable('features')) {
            $featCols = Schema::getColumnListing('features');
            $colChave = collect(['key', 'chave', 'name', 'slug'])->first(fn ($c) => in_array($c, $featCols, true));

            if ($colChave && ! DB::table('features')->where($colChave, $chave)->exists()) {
                $dadosFeat = [$colChave => $chave];
                foreach (['module' => 'instituicao', 'modulo' => 'instituicao', 'submodule' => 'escolas', 'submodulo' => 'escolas', 'description' => 'Visualizar detalhes completos da escola', 'descricao' => 'Visualizar detalhes completos da escola', 'is_active' => true, 'enabled' => true, 'ativo' => true, 'ativa' => true, 'created_at' => now(), 'updated_at' => now()] as $col => $val) {
                    if (in_array($col, $featCols, true)) {
                        $dadosFeat[$col] = $val;
                    }
                }
                DB::table('features')->insert($dadosFeat);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('system_features');
        Cache::forget('features');
    }
}