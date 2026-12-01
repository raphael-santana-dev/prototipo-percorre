<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use App\Modules\ACL\Domain\Models\Permission;
use App\Modules\FeatureToggle\Domain\Models\Feature;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class MenuPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissoes = [
            ['module' => 'principal',     'submodule' => 'dashboard',        'action' => 'visualizar',   'description' => 'Acessar o painel principal'],
            ['module' => 'inscricao',     'submodule' => 'ciclo',            'action' => 'listar',       'description' => 'Listar e gerenciar ciclos de inscrição'],
            ['module' => 'inscricao',     'submodule' => 'inscritos',        'action' => 'listar',       'description' => 'Listar inscrições e acessar o quadro Kanban (CRM)'],
            ['module' => 'inscricao',     'submodule' => 'inscritos',        'action' => 'validar_docs', 'description' => 'Acompanhar validações de documentos (Portal IA)'],
            ['module' => 'ia',            'submodule' => 'configuracao',     'action' => null,           'description' => 'Configurar regras de IA para validação de matrículas'],
            ['module' => 'secretaria',    'submodule' => 'solicitacoes',     'action' => 'listar',       'description' => 'Listar e gerenciar solicitações'],
            ['module' => 'comunicacao',   'submodule' => 'dashboard',        'action' => 'visualizar',   'description' => 'Acessar o dashboard de comunicação e automação'],
            ['module' => 'comunicacao',   'submodule' => 'esteira_disparo',  'action' => 'listar',       'description' => 'Listar e gerenciar esteiras de disparo'],
            ['module' => 'comunicacao',   'submodule' => 'webhook_suri',     'action' => 'acessar',      'description' => 'Acessar o monitor de webhooks da Suri'],
            ['module' => 'comunicacao',   'submodule' => 'laboratorio_suri', 'action' => 'acessar',      'description' => 'Acessar o laboratório de testes da Suri'],
            ['module' => 'educacional',   'submodule' => 'avaliacoes',       'action' => 'acessar',      'description' => 'Acessar avaliações educacionais'],
            ['module' => 'administracao', 'submodule' => 'central_erros',    'action' => 'acessar',      'description' => 'Visualizar a central de erros do sistema'],
            ['module' => 'administracao', 'submodule' => 'teste_crm',        'action' => 'acessar',      'description' => 'Acessar a tela de testes do RD CRM'],
            ['module' => 'administracao', 'submodule' => 'design_systema',   'action' => 'acessar',      'description' => 'Acessar o visualizador do Design System'],
            ['module' => 'instituicao',   'submodule' => 'escolas',          'action' => 'listar',       'description' => 'Listar escolas cadastradas'],
            ['module' => 'instituicao',   'submodule' => 'escolas',          'action' => 'cadastrar',    'description' => 'Cadastrar novas escolas'],
            ['module' => 'instituicao',   'submodule' => 'escolas',          'action' => 'editar',       'description' => 'Editar escolas cadastradas'],
            ['module' => 'instituicao',   'submodule' => 'escolas',          'action' => 'excluir',      'description' => 'Excluir escolas cadastradas'],
            ['module' => 'instituicao',   'submodule' => 'escolas',          'action' => 'status',       'description' => 'Alterar status de escolas cadastradas'],
        ];

        $permTemSubmodule    = Schema::hasColumn('permissions', 'submodule');
        $featureTemSubmodule = Schema::hasColumn('features', 'submodule');
        $nomesCriados        = [];

        foreach ($permissoes as $item) {
            $modulo    = strtolower(trim($item['module']));
            $submodulo = $item['submodule'] ? strtolower(trim($item['submodule'])) : null;
            $acao      = !empty($item['action']) ? strtolower(trim($item['action'])) : null;

            $fullName     = implode('.', array_filter([$modulo, $submodulo, $acao]));
            $moduleColumn = $acao ? implode('.', array_filter([$modulo, $submodulo])) : $modulo;

            $dadosPerm = [
                'module'      => $moduleColumn,
                'description' => $item['description'],
            ];
            if ($permTemSubmodule) {
                $dadosPerm['submodule'] = $acao ? $submodulo : null;
            }

            Permission::updateOrCreate(
                ['name' => $fullName, 'guard_name' => 'web'],
                $dadosPerm
            );

            $dadosFeature = [
                'module'      => $moduleColumn,
                'is_active'   => true,
                'description' => $item['description'],
            ];
            if ($featureTemSubmodule) {
                $dadosFeature['submodule'] = $acao ? $submodulo : null;
            }

            Feature::updateOrCreate(
                ['name' => $fullName],
                $dadosFeature
            );

            Cache::forget("feature_status_{$fullName}");
            $nomesCriados[] = $fullName;
        }

        $roleDev = Role::where('name', 'dev')->where('guard_name', 'web')->first();
        if ($roleDev) {
            $roleDev->givePermissionTo($nomesCriados);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}