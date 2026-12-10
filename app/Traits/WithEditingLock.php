<?php

namespace App\Traits;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

trait WithEditingLock
{
    #[Locked]
    public bool $isLockedByOther = false;

    #[Locked]
    public string $lockOwnerName = '';

    #[Locked]
    public ?int $lockOwnerId = null;

    #[Locked]
    public string $lockContextLabel = '';

    #[Locked]
    public bool $hasTransferRequest = false;

    #[Locked]
    public string $requesterName = '';

    #[Locked]
    public ?int $requesterId = null;

    #[Locked]
    public bool $transferRejected = false;

    #[Locked]
    public bool $transferAccepted = false;

    #[Locked]
    public string $resourceLockType = 'recurso';

    #[Locked]
    public int $resourceLockId = 0;

    #[Locked]
    public string $lockReturnRoute = 'dashboard';

    /**
     * Tempo de vida do lock em segundos (renovado continuamente pelo wire:poll).
     */
    protected int $lockTtlSeconds = 45;

    protected function getLockKey(?string $type = null, ?int $id = null): string
    {
        $t = $type ?? $this->resourceLockType;
        $i = $id ?? $this->resourceLockId;

        return "edit_lock_{$t}_{$i}";
    }

    protected function getTransferKey(?string $type = null, ?int $id = null): string
    {
        $t = $type ?? $this->resourceLockType;
        $i = $id ?? $this->resourceLockId;

        return "edit_transfer_{$t}_{$i}";
    }

    public function iniciarLockEdicao(
        string $tipo,
        int $id,
        string $labelContexto = 'Cadastro',
        string $rotaRetorno = 'dashboard'
    ): void {
        $this->resourceLockType = $tipo;
        $this->resourceLockId   = $id;
        $this->lockContextLabel = $labelContexto;
        $this->lockReturnRoute  = $rotaRetorno;
        $this->transferRejected = false;
        $this->transferAccepted = false;

        $this->checkAndAcquireLock();
    }

    public function liberarLockEdicao(): void
    {
        if ($this->resourceLockId > 0 && !$this->isLockedByOther) {
            $lockKey     = $this->getLockKey();
            $currentLock = Cache::get($lockKey);

            if (is_array($currentLock) && (int) ($currentLock['user_id'] ?? 0) === (int) auth()->id()) {
                Cache::forget($lockKey);
                Cache::forget($this->getTransferKey());
            }
        }

        $this->isLockedByOther    = false;
        $this->hasTransferRequest = false;
        $this->resourceLockId     = 0;
    }

    /**
     * Tenta adquirir ou renovar o lock.
     * Aceita valores pré-carregados via Cache::many() para evitar leituras duplicadas no pingLock().
     */
    public function checkAndAcquireLock(?array $cachePreCarregado = null): void
    {
        if ($this->resourceLockId <= 0) {
            return;
        }

        $lockKey     = $this->getLockKey();
        $transferKey = $this->getTransferKey();
        $ttl         = now()->addSeconds($this->lockTtlSeconds);
        $meuId       = (int) auth()->id();

        $payload = [
            'user_id'       => $meuId,
            'user_name'     => auth()->user()->name ?? 'Utilizador',
            'resource_type' => $this->resourceLockType,
            'resource_id'   => $this->resourceLockId,
            'context_label' => $this->lockContextLabel ?: $this->resolverLabelPadrao($this->resourceLockType),
            'updated_at'    => now()->format('H:i:s'),
            'expires_at'    => $ttl->timestamp,
        ];

        $atual = $cachePreCarregado !== null
            ? ($cachePreCarregado[$lockKey] ?? null)
            : Cache::get($lockKey);

        // 1. Lock inexistente: tenta aquisição atômica (evita corrida entre 2 usuários simultâneos)
        if (!is_array($atual)) {
            if (Cache::add($lockKey, $payload, $ttl)) {
                $this->isLockedByOther = false;
                return;
            }

            // Outro usuário adquiriu nesse milissegundo: recarrega o dono real
            $atual = Cache::get($lockKey) ?? [];
        }

        // 2. Lock já pertence ao usuário atual: apenas renova TTL e timestamp
        if ((int) ($atual['user_id'] ?? 0) === $meuId) {
            Cache::put($lockKey, array_merge($atual, $payload), $ttl);
            $this->isLockedByOther = false;
            return;
        }

        // 3. Lock pertence a outro usuário
        $this->isLockedByOther  = true;
        $this->lockOwnerName    = (string) ($atual['user_name'] ?? 'Outro utilizador');
        $this->lockOwnerId      = (int) ($atual['user_id'] ?? 0);
        $this->lockContextLabel = (string) ($atual['context_label'] ?? $this->lockContextLabel ?: 'Em Edição');

        $transferData = $cachePreCarregado !== null
            ? ($cachePreCarregado[$transferKey] ?? null)
            : Cache::get($transferKey);

        if (is_array($transferData) && (int) ($transferData['requester_id'] ?? 0) === $meuId) {
            if (($transferData['status'] ?? '') === 'rejected') {
                $this->transferRejected = true;
            } elseif (($transferData['status'] ?? '') === 'accepted') {
                $this->takeOverLock();
            }
        }
    }

    protected function resolverLabelPadrao(string $type): string
    {
        return match ($type) {
            'ciclo_dados'          => 'Dados do Ciclo',
            'ciclo'                => 'Formulário',
            'ciclo_regras'         => 'Regras de Pontuação',
            'formulario'           => 'Formulário',
            'template_comunicacao' => 'Template',
            'usuario'              => 'Usuário',
            'role'                 => 'Perfil de Acesso',
            'permissao'            => 'Permissão',
            'curso'                => 'Curso',
            'unidade'              => 'Unidade',
            'inscricao'            => 'Inscrição',
            default                => 'Em Edição',
        };
    }

    /**
     * Renovação periódica via wire:poll.
     * Lê lock + pedido de transferência em 1 única chamada Cache::many() e pula o re-render
     * do componente inteiro quando nenhum estado visual do lock mudou.
     */
    public function pingLock(): void
    {
        if ($this->resourceLockId <= 0) {
            if (method_exists($this, 'skipRender')) {
                $this->skipRender();
            }
            return;
        }

        $estadoAntes = [
            $this->isLockedByOther,
            $this->lockOwnerId,
            $this->lockOwnerName,
            $this->lockContextLabel,
            $this->hasTransferRequest,
            $this->requesterId,
            $this->requesterName,
            $this->transferRejected,
            $this->transferAccepted,
        ];

        $lockKey     = $this->getLockKey();
        $transferKey = $this->getTransferKey();
        $valores     = Cache::many([$lockKey, $transferKey]);

        $this->checkAndAcquireLock($valores);

        if (!$this->isLockedByOther) {
            $transferData = $valores[$transferKey] ?? null;

            if (is_array($transferData) && ($transferData['status'] ?? 'pending') === 'pending') {
                $this->hasTransferRequest = true;
                $this->requesterName      = (string) ($transferData['requester_name'] ?? 'Utilizador');
                $this->requesterId        = (int) ($transferData['requester_id'] ?? 0);
            } else {
                $this->hasTransferRequest = false;
                $this->requesterName      = '';
                $this->requesterId        = null;
            }
        }

        $estadoDepois = [
            $this->isLockedByOther,
            $this->lockOwnerId,
            $this->lockOwnerName,
            $this->lockContextLabel,
            $this->hasTransferRequest,
            $this->requesterId,
            $this->requesterName,
            $this->transferRejected,
            $this->transferAccepted,
        ];

        if (!$this->isLockedByOther && $estadoAntes === $estadoDepois && method_exists($this, 'skipRender')) {
            $this->skipRender();
        }
    }

    public function requestControl(): void
    {
        if ($this->resourceLockId <= 0) {
            return;
        }

        Cache::put($this->getTransferKey(), [
            'requester_id'   => auth()->id(),
            'requester_name' => auth()->user()->name ?? 'Utilizador',
            'status'         => 'pending',
        ], now()->addMinutes(5));

        $this->transferRejected = false;

        if (method_exists($this, 'dispatch')) {
            $this->dispatch('sucesso', msg: 'Solicitação enviada! Aguarde a resposta do utilizador.');
        }
    }

    public function cancelTransferRequest(): void
    {
        Cache::forget($this->getTransferKey());
        $this->transferRejected = false;
    }

    public function acceptTransfer()
    {
        $transferData = Cache::get($this->getTransferKey());
        if (is_array($transferData)) {
            $transferData['status'] = 'accepted';
            Cache::put($this->getTransferKey(), $transferData, now()->addMinutes(2));

            Cache::forget($this->getLockKey());
            $this->isLockedByOther    = true;
            $this->hasTransferRequest = false;

            $rota = Route::has($this->lockReturnRoute)
                ? route($this->lockReturnRoute)
                : route('dashboard');

            return redirect()->to($rota);
        }

        return null;
    }

    public function rejectTransfer(): void
    {
        $transferData = Cache::get($this->getTransferKey());
        if (is_array($transferData)) {
            $transferData['status'] = 'rejected';
            Cache::put($this->getTransferKey(), $transferData, now()->addMinutes(2));
            $this->hasTransferRequest = false;
        }
    }

    private function takeOverLock(): void
    {
        Cache::forget($this->getTransferKey());
        $this->isLockedByOther  = false;
        $this->transferAccepted = true;
        $this->checkAndAcquireLock();

        if (method_exists($this, 'dispatch')) {
            $this->dispatch('sucesso', msg: 'Controlo transferido com sucesso! Já pode editar.');
        }
    }

    /**
     * Remove em lote qualquer lock residual do usuário logado ao abrir uma listagem,
     * usando 1 única leitura Cache::many() em vez de N×M chamadas individuais.
     */
    public static function limparLocksResiduaisDoUsuarioLogado(array $ids, array $tipos): void
    {
        $meuId = (int) (auth()->id() ?? 0);
        if ($meuId <= 0 || empty($ids) || empty($tipos)) {
            return;
        }

        $mapaChaves = [];
        foreach ($ids as $id) {
            foreach ($tipos as $chave => $valor) {
                $tipoLock = is_int($chave) ? $valor : $chave;
                $lockKey  = "edit_lock_{$tipoLock}_{$id}";
                $mapaChaves[$lockKey] = "edit_transfer_{$tipoLock}_{$id}";
            }
        }

        if (empty($mapaChaves)) {
            return;
        }

        $encontrados = Cache::many(array_keys($mapaChaves));

        foreach ($encontrados as $lockKey => $dados) {
            if (is_array($dados) && (int) ($dados['user_id'] ?? 0) === $meuId) {
                Cache::forget($lockKey);
                Cache::forget($mapaChaves[$lockKey]);
            }
        }
    }

    /**
     * Consulta todos os tipos de lock de um registro em 1 única chamada Cache::many().
     */
    public static function obterLocksAtivos(int $id, array $tipos, bool $ignorarProprioUsuario = true): array
    {
        $resultado = self::obterLocksAtivosEmLote([$id], $tipos, $ignorarProprioUsuario);

        return $resultado[$id] ?? [];
    }

    /**
     * Consulta em lote os locks ativos de vários registros de uma listagem com 1 único Cache::many().
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function obterLocksAtivosEmLote(array $ids, array $tipos, bool $ignorarProprioUsuario = true): array
    {
        if (empty($ids) || empty($tipos)) {
            return [];
        }

        $agora = now()->timestamp;
        $meuId = auth()->id();

        $chavesMeta = [];
        foreach ($ids as $id) {
            $idInt = (int) $id;
            foreach ($tipos as $chave => $valor) {
                $tipoLock     = is_int($chave) ? $valor : $chave;
                $rotuloCustom = is_int($chave) ? null : $valor;
                $lockKey      = "edit_lock_{$tipoLock}_{$idInt}";

                $chavesMeta[$lockKey] = [
                    'id'     => $idInt,
                    'tipo'   => $tipoLock,
                    'rotulo' => $rotuloCustom,
                ];
            }
        }

        $encontrados = Cache::many(array_keys($chavesMeta));
        $ativosPorId = [];

        foreach ($encontrados as $lockKey => $dados) {
            if (!is_array($dados) || ($dados['expires_at'] ?? 0) <= $agora) {
                continue;
            }

            if ($ignorarProprioUsuario && $meuId && (int) ($dados['user_id'] ?? 0) === (int) $meuId) {
                continue;
            }

            $meta = $chavesMeta[$lockKey];

            $ativosPorId[$meta['id']][] = [
                'type'          => $meta['tipo'],
                'user_id'       => $dados['user_id'] ?? null,
                'user_name'     => $dados['user_name'] ?? 'Utilizador',
                'context_label' => $meta['rotulo'] ?: ($dados['context_label'] ?? 'Em Edição'),
                'is_me'         => ($dados['user_id'] ?? null) === $meuId,
            ];
        }

        return $ativosPorId;
    }
}