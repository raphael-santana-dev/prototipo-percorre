<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Inscricao;
use App\Models\SuriContato;
use App\Modules\Comunicacao\Domain\Models\Automacao;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AutomacaoService
{
    public static function disparar(string $eventoGatilho, $destinatario, array $dadosExtras = [], bool $forcarReenvio = false): int
    {
        $automacoes = Automacao::with('template')
            ->where('evento_gatilho', $eventoGatilho)
            ->where('status', true)
            ->get();

        if ($automacoes->isEmpty()) {
            return 0;
        }

        $inscricao = null;
        if ($destinatario instanceof Inscricao) {
            $inscricao = $destinatario;
        } elseif (isset($dadosExtras['inscricao']) && $dadosExtras['inscricao'] instanceof Inscricao) {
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

            if (Schema::hasColumn('inscricoes', 'legado')) {
                $inscricao = (clone $queryInsc)
                    ->where(function ($q) {
                        $q->where('legado', false)->orWhereNull('legado');
                    })
                    ->latest('id')
                    ->first();

                // Se for gatilho de inscrição e só existir registro legado para este e-mail, cancela o disparo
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

        foreach ($automacoes as $automacao) {
            if (!$automacao->template) {
                continue;
            }

            $contextoEnvio = $dadosExtras;

            if ($automacao->tipo_acao === 'criar_aluno_enviar_email' && $inscricao && !empty($inscricao->email)) {
                if (!$inscricao->student_id) {
                    $senhaPlana = Str::random(8);

                    $estudante = \App\Modules\Student\Domain\Models\Student::firstOrCreate(
                        ['email' => $inscricao->email],
                        [
                            'name'                 => $inscricao->nome,
                            'password'             => Hash::make($senhaPlana),
                            'is_active'            => true,
                            'must_change_password' => true,
                            'unidade_id'           => $inscricao->unidade_id,
                        ]
                    );

                    $inscricao->update(['student_id' => $estudante->id]);

                    $contextoEnvio['senha_provisoria'] = $senhaPlana;
                    $contextoEnvio['link_login']       = url('/login');
                } else {
                    $contextoEnvio['senha_provisoria'] = '******** (Você já possui cadastro no sistema)';
                    $contextoEnvio['link_login']       = url('/login');
                }

                if ($inscricao->student_id) {
                    SuriContato::where('inscricao_id', $inscricao->id)
                        ->update(['student_id' => $inscricao->student_id]);
                }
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

        return $disparosEnfileirados;
    }
}