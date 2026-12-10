<?php

namespace App\Traits;

use App\Models\AuditoriaLog;
use Illuminate\Support\Facades\Auth;
use WeakMap;

/**
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait RegistraAuditoria
{
    /**
     * Campos sensíveis que nunca devem ser serializados na tabela auditoria_logs.
     */
    private const CAMPOS_SENSIVEIS_AUDITORIA = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Permite pausar temporariamente a auditoria em rotinas massivas (ex.: seeders/imports controlados).
     */
    public static bool $auditoriaPausada = false;

    /**
     * Memoização do nome da primeira role do usuário autenticado por instância (seguro em workers/Octane).
     */
    private static ?WeakMap $roleAuditoriaMemo = null;

    public static function bootRegistraAuditoria(): void
    {
        static::created(function ($model): void {
            self::salvarLogAuditoria($model, 'criacao');
        });

        static::updated(function ($model): void {
            self::salvarLogAuditoria($model, 'atualizacao');
        });

        static::deleted(function ($model): void {
            self::salvarLogAuditoria($model, 'exclusao');
        });
    }

    protected static function salvarLogAuditoria($model, string $acao): void
    {
        if (self::$auditoriaPausada) {
            return;
        }

        $antigo = null;
        $novo   = null;

        if ($acao === 'criacao') {
            $novo = self::filtrarCamposSensiveisAuditoria($model->getAttributes());
        } elseif ($acao === 'atualizacao') {
            $changes = self::filtrarCamposSensiveisAuditoria($model->getChanges());

            // Ignora updates vazios ou que tocaram apenas o timestamp updated_at
            $chavesRelevantes = array_diff(array_keys($changes), ['updated_at']);
            if (empty($chavesRelevantes)) {
                return;
            }

            $novo   = $changes;
            $antigo = self::filtrarCamposSensiveisAuditoria(
                array_intersect_key($model->getOriginal(), $changes)
            );
        } elseif ($acao === 'exclusao') {
            $antigo = self::filtrarCamposSensiveisAuditoria($model->getOriginal());
        }

        $usuario   = Auth::user();
        $emConsole = app()->runningInConsole();

        AuditoriaLog::create([
            'tabela_alterada'     => $model->getTable(),
            'registro_id'         => $model->getKey(),
            'acao'                => $acao,
            'informacao_anterior' => $antigo,
            'nova_informacao'     => $novo,
            'usuario_id'          => $usuario?->id,
            'usuario_nome'        => $usuario?->name ?? 'Ação de Sistema',
            'usuario_role'        => self::resolverRoleAuditoria($usuario),
            'usuario_login'       => $usuario?->email,
            'ip'                  => $emConsole ? 'console' : request()->ip(),
            'navegador'           => $emConsole ? 'CLI/Queue' : substr((string) request()->userAgent(), 0, 500),
        ]);
    }

    private static function filtrarCamposSensiveisAuditoria(array $dados): array
    {
        foreach (self::CAMPOS_SENSIVEIS_AUDITORIA as $campo) {
            unset($dados[$campo]);
        }

        return $dados;
    }

    private static function resolverRoleAuditoria(?object $usuario): string
    {
        if (!$usuario) {
            return 'N/A';
        }

        self::$roleAuditoriaMemo ??= new WeakMap();

        if (isset(self::$roleAuditoriaMemo[$usuario])) {
            return self::$roleAuditoriaMemo[$usuario];
        }

        $role = 'N/A';

        if (method_exists($usuario, 'relationLoaded') && $usuario->relationLoaded('roles')) {
            $role = (string) ($usuario->roles->first()?->name ?? 'N/A');
        } elseif (method_exists($usuario, 'getRoleNames')) {
            $role = (string) ($usuario->getRoleNames()->first() ?? 'N/A');
        }

        return self::$roleAuditoriaMemo[$usuario] = $role;
    }
}