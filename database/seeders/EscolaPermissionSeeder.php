<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class EscolaPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $module = 'cadastros';
        $submodule = 'escolas';

        $actions = [
            'visualizar' => 'Visualizar listagem e detalhes de escolas',
            'criar' => 'Cadastrar novas escolas',
            'editar' => 'Editar dados de escolas',
            'excluir' => 'Excluir escolas (soft delete)',
        ];

        $hasModule = Schema::hasColumn('permissions', 'module');
        $hasSubmodule = Schema::hasColumn('permissions', 'submodule');
        $hasAction = Schema::hasColumn('permissions', 'action');
        $hasDescription = Schema::hasColumn('permissions', 'description');

        foreach ($actions as $action => $description) {
            $attributes = [
                'name' => "{$module}.{$submodule}.{$action}",
                'guard_name' => 'web',
            ];

            $values = [];
            if ($hasModule) {
                $values['module'] = $module;
            }
            if ($hasSubmodule) {
                $values['submodule'] = $submodule;
            }
            if ($hasAction) {
                $values['action'] = $action;
            }
            if ($hasDescription) {
                $values['description'] = $description;
            }

            Permission::updateOrCreate($attributes, $values);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}