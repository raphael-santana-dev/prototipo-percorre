<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Modules\ACL\Domain\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class VincularPermissoesDevSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $emailDev = 'dev@percorre.com';

        // 1. Busca todas as permissões do guard web cadastradas no banco
        $permissoes = Permission::where('guard_name', 'web')->get();

        if ($permissoes->isEmpty()) {
            $this->command?->warn('Nenhuma permissão encontrada. Execute o PermissoesFeaturesSeeder antes deste seeder.');
            return;
        }

        // 2. Localiza a role dev (case-insensitive) ou cria caso não exista
        $roleDev = Role::where('guard_name', 'web')
            ->whereRaw('LOWER(name) = ?', ['dev'])
            ->first();

        if (!$roleDev) {
            $roleDev = Role::create([
                'name'       => 'dev',
                'guard_name' => 'web',
            ]);
        }

        // Vincula todas as permissões à role dev
        $roleDev->syncPermissions($permissoes);
        $this->command?->info("Role '{$roleDev->name}' vinculada com {$permissoes->count()} permissão(ões).");

        // 3. Localiza o usuário dev@percorre.com
        $userDev = User::whereRaw('LOWER(email) = ?', [strtolower($emailDev)])->first();

        if (!$userDev) {
            $this->command?->warn("Usuário '{$emailDev}' não encontrado na tabela users.");
        } else {
            // Garante que o usuário possua a role dev
            if (!$userDev->hasRole($roleDev->name)) {
                $userDev->assignRole($roleDev);
            }

            // Vincula todas as permissões diretamente ao usuário (sem expiração)
            $syncDireto = $permissoes->pluck('id')
                ->mapWithKeys(fn($id) => [$id => ['expires_at' => null]])
                ->toArray();

            $userDev->permissions()->sync($syncDireto);

            $this->command?->info("Usuário '{$userDev->email}' vinculado à role '{$roleDev->name}' e com {$permissoes->count()} permissão(ões) direta(s).");
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}