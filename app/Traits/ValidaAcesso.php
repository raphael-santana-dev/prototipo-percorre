<?php

namespace App\Traits;

use App\Models\AuditoriaLog;
use Illuminate\Support\Facades\Auth;
use WeakMap;

trait ValidaAcesso
{
    /**
     * Cache em memória por instância do usuário autenticado (evita checagens repetidas de role/ACL na mesma requisição).
     */
    private static ?WeakMap $acessoMemo = null;

    /**
     * Verifica se o usuário autenticado possui a permissão informada (ou perfil 'dev'),
     * memorizando o resultado durante a vida útil do objeto User na requisição.
     */
    protected function usuarioTemPermissao(string $chave, ?object $user = null): bool
    {
        $user ??= Auth::user();
        if (!$user) {
            return false;
        }

        self::$acessoMemo ??= new WeakMap();
        $entrada = self::$acessoMemo[$user] ?? [
            'is_dev' => null,
            'role'   => null,
            'perms'  => [],
        ];

        if ($entrada['is_dev'] === null) {
            $entrada['is_dev'] = method_exists($user, 'hasRole') && $user->hasRole('dev');
        }

        if ($entrada['is_dev']) {
            self::$acessoMemo[$user] = $entrada;
            return true;
        }

        if (!array_key_exists($chave, $entrada['perms'])) {
            $entrada['perms'][$chave] = method_exists($user, 'can') && $user->can($chave);
        }

        self::$acessoMemo[$user] = $entrada;

        return $entrada['perms'][$chave];
    }

    /**
     * Uso no mount(): bloqueia a abertura da página e renderiza errors/403.blade.php,
     * diferenciando Feature Toggle desativada de Permissão ACL ausente.
     */
    protected function autorizarTela(string $chave, ?string $nomeModuloAmigavel = null): void
    {
        $rotulo = $nomeModuloAmigavel ? "O módulo de {$nomeModuloAmigavel}" : 'Esta funcionalidade';

        if (!feature($chave)) {
            $this->registrarLogAcessoNegado($chave, 'Feature Desativada', "Tentativa de abrir a tela: {$nomeModuloAmigavel}");
            abort(403, "{$rotulo} está temporariamente desativado no sistema.");
        }

        if (!$this->usuarioTemPermissao($chave)) {
            $this->registrarLogAcessoNegado($chave, 'Falta de Permissão ACL', "Tentativa de abrir a tela: {$nomeModuloAmigavel}");
            abort(403, 'Acesso restrito ao seu perfil de usuário.');
        }
    }

    /**
     * Uso em métodos de clique do Livewire (salvar, excluir, abrirModal, etc.):
     * exibe um alerta Toast amigável sem quebrar a requisição AJAX do Livewire.
     */
    protected function autorizarAcao(string $chave, ?string $acaoAmigavel = null): bool
    {
        if (!feature($chave)) {
            $msg = $acaoAmigavel
                ? "A funcionalidade para {$acaoAmigavel} está temporariamente desativada no sistema."
                : 'Esta funcionalidade está temporariamente desativada no sistema.';

            $this->registrarLogAcessoNegado($chave, 'Feature Desativada', "Tentativa de executar ação: {$acaoAmigavel}");
            $this->dispatch('erro', msg: $msg);
            return false;
        }

        if (!$this->usuarioTemPermissao($chave)) {
            $msg = $acaoAmigavel
                ? "O seu perfil não possui permissão para {$acaoAmigavel}."
                : 'Você não possui permissão para realizar esta operação.';

            $this->registrarLogAcessoNegado($chave, 'Falta de Permissão ACL', "Tentativa de executar ação: {$acaoAmigavel}");
            $this->dispatch('erro', msg: $msg);
            return false;
        }

        return true;
    }

    /**
     * Registra o bloqueio de segurança no log de auditoria global do sistema.
     */
    private function registrarLogAcessoNegado(string $permissao, string $motivo, string $contexto): void
    {
        $user      = Auth::user();
        $emConsole = app()->runningInConsole();

        AuditoriaLog::create([
            'tabela_alterada'     => 'sistema_seguranca',
            'registro_id'         => null,
            'acao'                => 'acesso_negado',
            'informacao_anterior' => null,
            'nova_informacao'     => [
                'permissao_exigida' => $permissao,
                'motivo_bloqueio'   => $motivo,
                'contexto'          => $contexto,
                'url_acessada'      => $emConsole ? 'console' : request()->fullUrl(),
            ],
            'usuario_id'          => $user?->id,
            'usuario_nome'        => $user?->name ?? 'Usuário Não Autenticado',
            'usuario_role'        => $this->resolverRoleParaLogAcesso($user),
            'usuario_login'       => $user?->email,
            'ip'                  => $emConsole ? 'console' : request()->ip(),
            'navegador'           => $emConsole ? 'CLI/Queue' : substr((string) request()->userAgent(), 0, 500),
        ]);
    }

    private function resolverRoleParaLogAcesso(?object $user): string
    {
        if (!$user) {
            return 'N/A';
        }

        self::$acessoMemo ??= new WeakMap();
        $entrada = self::$acessoMemo[$user] ?? [
            'is_dev' => null,
            'role'   => null,
            'perms'  => [],
        ];

        if ($entrada['role'] === null) {
            if (method_exists($user, 'relationLoaded') && $user->relationLoaded('roles')) {
                $entrada['role'] = (string) ($user->roles->first()?->name ?? 'N/A');
            } elseif (method_exists($user, 'getRoleNames')) {
                $entrada['role'] = (string) ($user->getRoleNames()->first() ?? 'N/A');
            } else {
                $entrada['role'] = 'N/A';
            }

            self::$acessoMemo[$user] = $entrada;
        }

        return $entrada['role'];
    }
}