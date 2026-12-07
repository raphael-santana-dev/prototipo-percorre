<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\FormularioFase;
use App\Models\Inscricao;
use App\Models\RespostaFormulario;
use App\Models\CampoFormulario;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;
use App\Modules\Comunicacao\Services\AutomacaoService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProcessarLiberacaoFasesCommand extends Command
{
    protected $signature = 'formularios:processar-fases-liberadas';
    protected $description = 'Verifica fases de formulários/ciclos recém-liberadas e dispara comunicações (E-mail e/ou WhatsApp Suri) para quem iniciou o preenchimento.';

    public function handle(): int
    {
        $agora = now();

        $fasesPendentes = FormularioFase::with(['ciclo', 'formulario'])
            ->whereNull('notificacao_enviada_em')
            ->where('data_liberacao', '<=', $agora)
            ->where(function ($q) use ($agora) {
                $q->whereNull('data_encerramento')
                  ->orWhere('data_encerramento', '>=', $agora);
            })
            ->get();

        if ($fasesPendentes->isEmpty()) {
            return self::SUCCESS;
        }

        foreach ($fasesPendentes as $fase) {
            try {
                // Marca imediatamente para evitar concorrência entre workers
                $fase->update(['notificacao_enviada_em' => now()]);

                if ($fase->ciclo_id && $fase->ciclo) {
                    $this->processarDisparoCiclo($fase);
                } elseif ($fase->formulario_id && $fase->formulario) {
                    $this->processarDisparoFormularioPublico($fase);
                }
            } catch (\Throwable $e) {
                Log::error("Erro ao processar disparo de liberação da Fase #{$fase->id}: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }

    private function processarDisparoCiclo(FormularioFase $fase): void
    {
        $paginasFase     = is_array($fase->paginas) ? array_map('intval', $fase->paginas) : [];
        $maiorPaginaFase = !empty($paginasFase) ? max($paginasFase) : 99;

        $templateDireto = $fase->email_template_id ? EmailTemplate::find($fase->email_template_id) : null;
        $canalDisparo   = $fase->canal_disparo ?: ($templateDireto?->canal ?: 'email');

        // Busca candidatos com e-mail OU celular (excluindo registros legados)
        $queryInscricoes = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo'])
            ->where('ciclo_id', $fase->ciclo_id)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('email')->where('email', '!=', '');
                })->orWhere(function ($sub) {
                    $sub->whereNotNull('celular')->where('celular', '!=', '');
                });
            })
            ->whereNotIn('etapa_atual', [99, 100])
            ->where('etapa_atual', '<=', $maiorPaginaFase);

        if (Schema::hasColumn('inscricoes', 'legado')) {
            $queryInscricoes->where(function ($q) {
                $q->where('legado', false)->orWhereNull('legado');
            });
        }

        $inscricoes = $queryInscricoes->get();

        if ($inscricoes->isEmpty()) {
            return;
        }

        $gatilhos = $fase->obterGatilhosDisparo();

        foreach ($inscricoes as $inscricao) {
            if ((bool) ($inscricao->legado ?? false)) {
                continue;
            }

            $emailValido = !empty($inscricao->email) && filter_var($inscricao->email, FILTER_VALIDATE_EMAIL);
            $temCelular  = strlen((string) preg_replace('/\D/', '', (string) $inscricao->celular)) >= 10;

            if (!$emailValido && !$temCelular) {
                continue;
            }

            $token       = Crypt::encrypt($inscricao->id);
            $urlRetomada = route('inscricao.retomar', ['token' => $token]);

            $dadosExtras = [
                'nome'               => $inscricao->nome,
                'nome_candidato'     => $inscricao->nome,
                'email'              => $emailValido ? $inscricao->email : '',
                'celular'            => $inscricao->celular,
                'telefone'           => $inscricao->celular,
                'nome_fase'          => $fase->nome,
                'nome_ciclo'         => $fase->ciclo->nome ?? '',
                'paginas_fase'       => implode(', ', $paginasFase),
                'data_liberacao'     => $fase->data_liberacao ? $fase->data_liberacao->format('d/m/Y H:i') : '',
                'data_encerramento'  => $fase->data_encerramento ? $fase->data_encerramento->format('d/m/Y H:i') : 'Sem data limite',
                'link_retomada'      => $urlRetomada,
                'link_retomada_url'  => $urlRetomada,
                'url_formulario'     => $urlRetomada,
                'email_template_id'  => $fase->email_template_id,
                'canal_disparo'      => $canalDisparo,
                'variaveis_mapeadas' => is_array($fase->variaveis_map) ? $fase->variaveis_map : [],
            ];

            // 1. Dispara automações cadastradas para os gatilhos desta fase
            foreach ($gatilhos as $eventoGatilho) {
                AutomacaoService::disparar($eventoGatilho, $inscricao, $dadosExtras);
            }

            // 2. Dispara o template configurado diretamente no modal de fases respeitando o canal (E-mail / WhatsApp Suri / Ambos)
            if ($templateDireto) {
                $this->dispararTemplateDiretoDaFase(
                    fase: $fase,
                    template: $templateDireto,
                    canalConfigurado: $canalDisparo,
                    emailDestinatario: $emailValido ? (string) $inscricao->email : '',
                    temTelefone: $temCelular,
                    inscricao: $inscricao,
                    dadosExtras: $dadosExtras,
                    prefixoGatilho: 'inscricao.fase.'
                );
            }
        }
    }

    private function processarDisparoFormularioPublico(FormularioFase $fase): void
    {
        $formulario      = $fase->formulario;
        $paginasFase     = is_array($fase->paginas) ? array_map('intval', $fase->paginas) : [];
        $maiorPaginaFase = !empty($paginasFase) ? max($paginasFase) : 99;

        $templateDireto = $fase->email_template_id ? EmailTemplate::find($fase->email_template_id) : null;
        $canalDisparo   = $fase->canal_disparo ?: ($templateDireto?->canal ?: 'email');

        $camposForm = CampoFormulario::where('formulario_id', $formulario->id)
            ->get(['name', 'subtipo', 'label']);

        $camposEmailNames = $camposForm
            ->filter(fn($c) => $c->subtipo === 'email' || str_contains(strtolower((string) $c->name), 'email'))
            ->pluck('name')
            ->toArray();

        $camposTelNames = $camposForm
            ->filter(fn($c) => $c->subtipo === 'tel'
                || str_contains(strtolower((string) $c->name), 'celular')
                || str_contains(strtolower((string) $c->name), 'telefone')
                || str_contains(strtolower((string) $c->name), 'whatsapp'))
            ->pluck('name')
            ->toArray();

        $camposNomeNames = $camposForm
            ->filter(fn($c) => str_contains(strtolower((string) $c->name), 'nome'))
            ->pluck('name')
            ->toArray();

        $respostasIniciadas = RespostaFormulario::where('formulario_id', $formulario->id)
            ->where(function ($q) use ($maiorPaginaFase) {
                $q->whereNull('etapa_parada')
                  ->orWhere('etapa_parada', '<=', $maiorPaginaFase);
            })
            ->get();

        if ($respostasIniciadas->isEmpty()) {
            return;
        }

        $gatilhos = $fase->obterGatilhosDisparo();

        foreach ($respostasIniciadas as $reg) {
            $respostasArr = is_string($reg->respostas) ? json_decode($reg->respostas, true) : ($reg->respostas ?? []);
            if (!is_array($respostasArr)) {
                $respostasArr = [];
            }

            $user = $reg->user_id ? \App\Models\User::find($reg->user_id) : null;

            // Localiza e-mail
            $emailDestinatario = $respostasArr['_email_coletado'] ?? null;
            if (empty($emailDestinatario)) {
                foreach ($camposEmailNames as $cName) {
                    if (!empty($respostasArr[$cName]) && filter_var($respostasArr[$cName], FILTER_VALIDATE_EMAIL)) {
                        $emailDestinatario = $respostasArr[$cName];
                        break;
                    }
                }
            }
            if (empty($emailDestinatario) && $user) {
                $emailDestinatario = $user->email;
            }

            // Localiza telefone/WhatsApp para disparo via Suri
            $telefoneDestinatario = null;
            foreach ($camposTelNames as $tName) {
                $digitos = preg_replace('/\D/', '', (string) ($respostasArr[$tName] ?? ''));
                if (strlen($digitos) >= 10) {
                    $telefoneDestinatario = (string) $respostasArr[$tName];
                    break;
                }
            }

            // Localiza nome do respondente
            $nomeDestinatario = $user?->name ?: 'Participante';
            foreach ($camposNomeNames as $nName) {
                if (!empty(trim((string) ($respostasArr[$nName] ?? '')))) {
                    $nomeDestinatario = trim((string) ($respostasArr[$nName]));
                    break;
                }
            }

            $emailValido = !empty($emailDestinatario) && filter_var($emailDestinatario, FILTER_VALIDATE_EMAIL);
            $temTelefone = !empty($telefoneDestinatario);

            if (!$emailValido && !$temTelefone) {
                continue;
            }

            $tokenForm             = Crypt::encryptString($reg->id . '|' . $formulario->id);
            $urlRetomadaIndividual = url('/f/' . $formulario->slug) . '?retomar_token=' . urlencode($tokenForm);

            $dadosExtras = [
                'nome'               => $nomeDestinatario,
                'nome_candidato'     => $nomeDestinatario,
                'email'              => $emailValido ? $emailDestinatario : '',
                'celular'            => $telefoneDestinatario,
                'telefone'           => $telefoneDestinatario,
                'nome_fase'          => $fase->nome,
                'titulo_formulario'  => $formulario->titulo,
                'paginas_fase'       => implode(', ', $paginasFase),
                'data_liberacao'     => $fase->data_liberacao ? $fase->data_liberacao->format('d/m/Y H:i') : '',
                'data_encerramento'  => $fase->data_encerramento ? $fase->data_encerramento->format('d/m/Y H:i') : 'Sem data limite',
                'url_formulario'     => $urlRetomadaIndividual,
                'link_retomada'      => $urlRetomadaIndividual,
                'link_retomada_url'  => $urlRetomadaIndividual,
                'email_template_id'  => $fase->email_template_id,
                'canal_disparo'      => $canalDisparo,
                'variaveis_mapeadas' => is_array($fase->variaveis_map) ? $fase->variaveis_map : [],
            ];

            foreach ($gatilhos as $eventoGatilho) {
                AutomacaoService::disparar($eventoGatilho, $emailValido ? $emailDestinatario : '', $dadosExtras);
            }

            if ($templateDireto) {
                $this->dispararTemplateDiretoDaFase(
                    fase: $fase,
                    template: $templateDireto,
                    canalConfigurado: $canalDisparo,
                    emailDestinatario: $emailValido ? (string) $emailDestinatario : '',
                    temTelefone: $temTelefone,
                    inscricao: null,
                    dadosExtras: $dadosExtras,
                    prefixoGatilho: 'formulario.fase.'
                );
            }
        }
    }

    private function dispararTemplateDiretoDaFase(
        FormularioFase $fase,
        EmailTemplate $template,
        string $canalConfigurado,
        string $emailDestinatario,
        bool $temTelefone,
        ?Inscricao $inscricao,
        array $dadosExtras,
        string $prefixoGatilho
    ): void {
        if (!($template->status ?? true)) {
            return;
        }

        if ($inscricao && (bool) ($inscricao->legado ?? false)) {
            return;
        }

        $podeEmail    = $emailDestinatario !== '';
        $podeWhatsapp = $temTelefone && !empty($template->suri_template_id);

        $canalEfetivo = match ($canalConfigurado) {
            'whatsapp' => $podeWhatsapp ? 'whatsapp' : null,
            'ambos'    => ($podeEmail && $podeWhatsapp) ? 'ambos' : ($podeWhatsapp ? 'whatsapp' : ($podeEmail ? 'email' : null)),
            default    => $podeEmail ? 'email' : null,
        };

        if ($canalEfetivo === null) {
            return;
        }

        $gatilhoDireto = $prefixoGatilho . Str::slug($fase->nome, '_');

        DispararAutomacaoJob::dispatch(
            $template,
            $emailDestinatario,
            $inscricao,
            $dadosExtras,
            $gatilhoDireto,
            $canalEfetivo,
            false
        );
    }
}