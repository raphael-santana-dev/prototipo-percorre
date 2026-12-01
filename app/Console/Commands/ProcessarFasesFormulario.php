<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\FormularioFase;
use App\Models\Inscricao;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;

class ProcessarFasesFormulario extends Command
{
    protected $signature = 'fases:processar';
    protected $description = 'Verifica as fases que atingiram a data de liberação e notifica os candidatos retidos (E-mail e/ou WhatsApp Suri).';

    public function handle(): void
    {
        $fasesParaLiberar = FormularioFase::with('templateEmail')
            ->where('data_liberacao', '<=', Carbon::now())
            ->where('notificacao_enviada', false)
            ->get();

        if ($fasesParaLiberar->isEmpty()) {
            $this->info('Nenhuma nova fase para liberar no momento.');
            return;
        }

        foreach ($fasesParaLiberar as $fase) {
            $paginas  = is_array($fase->paginas) ? $fase->paginas : [];
            $template = $fase->templateEmail;

            if ($template && ($template->status ?? true) && !empty($paginas)) {
                sort($paginas);
                $primeiraPaginaDaFase = (int) $paginas[0];
                $paginaAnterior       = $primeiraPaginaDaFase - 1;
                $canalConfigurado     = $fase->canal_disparo ?: ($template->canal ?: 'email');

                if ($fase->ciclo_id) {
                    $inscricoesRetidas = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo'])
                        ->where('ciclo_id', $fase->ciclo_id)
                        ->where('etapa_atual', $paginaAnterior)
                        ->where(function ($q) {
                            $q->where(function ($sub) {
                                $sub->whereNotNull('email')->where('email', '!=', '');
                            })->orWhere(function ($sub) {
                                $sub->whereNotNull('celular')->where('celular', '!=', '');
                            });
                        })
                        ->get();

                    $notificados = 0;

                    foreach ($inscricoesRetidas as $inscricao) {
                        $emailValido  = !empty($inscricao->email) && filter_var($inscricao->email, FILTER_VALIDATE_EMAIL);
                        $podeWhatsapp = strlen((string) preg_replace('/\D/', '', (string) $inscricao->celular)) >= 10
                            && !empty($template->suri_template_id);

                        $canalEfetivo = match ($canalConfigurado) {
                            'whatsapp' => $podeWhatsapp ? 'whatsapp' : null,
                            'ambos'    => ($emailValido && $podeWhatsapp) ? 'ambos' : ($podeWhatsapp ? 'whatsapp' : ($emailValido ? 'email' : null)),
                            default    => $emailValido ? 'email' : null,
                        };

                        if ($canalEfetivo === null) {
                            continue;
                        }

                        $urlRetomada = route('inscricao.retomar', ['token' => Crypt::encrypt($inscricao->id)]);

                        DispararAutomacaoJob::dispatch(
                            $template,
                            $emailValido ? (string) $inscricao->email : '',
                            $inscricao,
                            [
                                'nome'                   => $inscricao->nome,
                                'nome_candidato'         => $inscricao->nome,
                                'celular'                => $inscricao->celular,
                                'telefone'               => $inscricao->celular,
                                'nome_fase'              => $fase->nome,
                                'link_retomada'          => $urlRetomada,
                                'link_retomada_url'      => $urlRetomada,
                                'variaveis_map_override' => is_array($fase->variaveis_map) ? $fase->variaveis_map : [],
                            ],
                            "liberacao.fase.{$fase->id}",
                            $canalEfetivo,
                            false
                        );

                        $notificados++;
                    }

                    $this->info("Foram notificados {$notificados} candidatos ({$canalConfigurado}) para a fase '{$fase->nome}'.");
                }
            }

            $fase->update(['notificacao_enviada' => true]);
            $this->info("Fase '{$fase->nome}' (ID: {$fase->id}) liberada com sucesso.");
        }
    }
}