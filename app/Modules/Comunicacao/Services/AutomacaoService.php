<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Inscricao;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;

class AutomacaoService
{
    public static function disparar(string $eventoGatilho, $destinatario, array $dadosExtras = [], bool $forcarReenvio = false): int
    {
        $inscricao = null;
        if ($destinatario instanceof Inscricao) {
            $inscricao = $destinatario;
        } elseif (($dadosExtras['inscricao'] ?? null) instanceof Inscricao) {
            $inscricao = $dadosExtras['inscricao'];
            unset($dadosExtras['inscricao']);
        }

        // Nunca dispara automações para inscrições marcadas como legado
        if ($inscricao && (bool) ($inscricao->legado ?? false)) {
            return 0;
        }

        $email = is_string($destinatario)
            ? trim($destinatario)
            : trim((string) ($destinatario->email ?? $inscricao?->email ?? ($dadosExtras['email'] ?? '')));

        if (!$inscricao && $email !== '') {
            $queryInsc = Inscricao::whereRaw('LOWER(email) = ?', [mb_strtolower($email, 'UTF-8')]);

            if (ComunicacaoSchemaService::temColuna('inscricoes', 'legado')) {
                $inscricao = (clone $queryInsc)
                    ->where(fn($q) => $q->where('legado', false)->orWhereNull('legado'))
                    ->latest('id')
                    ->first();

                if (!$inscricao && str_starts_with($eventoGatilho, 'inscricao.')) {
                    if ((clone $queryInsc)->where('legado', true)->exists()) {
                        return 0;
                    }
                }
            } else {
                $inscricao = $queryInsc->latest('id')->first();
            }
        }

        if ($inscricao && (bool) ($inscricao->legado ?? false)) {
            return 0;
        }

        $disparosEnfileirados = 0;

        // 1. Dispara regras simples cadastradas em `automacoes`
        $automacoes = Automacao::with('template')
            ->where('evento_gatilho', $eventoGatilho)
            ->where('status', true)
            ->get();

        foreach ($automacoes as $automacao) {
            if (!$automacao->template) {
                continue;
            }

            $contextoEnvio = $dadosExtras;

            if ($automacao->tipo_acao === 'criar_aluno_enviar_email' && $inscricao) {
                $contextoEnvio = array_merge($contextoEnvio, CanalDisparoService::garantirAcessoEstudante($inscricao));
            }

            $canalDisparo = $automacao->canal_disparo ?? ($automacao->template->canal ?? 'email');

            DispararAutomacaoJob::dispatch(
                $automacao->template,
                (string) $email,
                $inscricao,
                $contextoEnvio,
                $automacao->evento_gatilho,
                $canalDisparo,
                $forcarReenvio
            );

            $disparosEnfileirados++;
        }

        // 2. Dispara automaticamente a 1ª etapa de qualquer Esteira vinculada a este mesmo gatilho
        $disparosEnfileirados += EsteiraComunicacaoService::dispararPorEvento(
            eventoGatilho: $eventoGatilho,
            destinatario: $inscricao ?: $destinatario,
            dadosExtras: $dadosExtras,
            forcarReenvio: $forcarReenvio
        );

        return $disparosEnfileirados;
    }
}