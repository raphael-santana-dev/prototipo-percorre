<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Inscricao;
use App\Models\RespostaFormulario;
use App\Models\CampoFormulario;
use App\Models\User;
use App\Modules\Student\Domain\Models\Student;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraEtapa;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLogEvento;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;
use App\Models\SuriMensagem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class EsteiraComunicacaoService
{
    /**
     * Normaliza e valida um endereço de e-mail.
     */
    private static function normalizarEmail(?string $email): string
    {
        $limpo = strtolower(trim((string) $email));
        return filter_var($limpo, FILTER_VALIDATE_EMAIL) ? $limpo : '';
    }

    /**
     * Extrai apenas dígitos de um número de telefone/celular.
     */
    private static function normalizarTelefone(?string $telefone): string
    {
        return preg_replace('/\D/', '', (string) $telefone) ?: '';
    }

    /**
     * Identifica quais canais (email e/ou whatsapp) a esteira utiliza em suas etapas.
     */
    private static function obterCanaisDaEsteira(EsteiraComunicacao $esteira): array
    {
        $etapas = $esteira->relationLoaded('etapas')
            ? $esteira->etapas
            : ($esteira->exists ? $esteira->etapas()->with('template')->get() : collect());

        if ($etapas->isEmpty()) {
            return ['email' => true, 'whatsapp' => false];
        }

        $suportaEmail    = false;
        $suportaWhatsapp = false;

        foreach ($etapas as $etapa) {
            $canal = $etapa->canal_disparo ?: ($etapa->template->canal ?? 'email');
            if (in_array($canal, ['email', 'ambos'], true)) {
                $suportaEmail = true;
            }
            if (in_array($canal, ['whatsapp', 'ambos'], true)) {
                $suportaWhatsapp = true;
            }
        }

        return [
            'email'    => $suportaEmail,
            'whatsapp' => $suportaWhatsapp,
        ];
    }

    /**
     * Verifica se o destinatário possui meio de contato compatível com o canal da etapa.
     */
    private static function contatoCompativelComCanalEtapa(array $item, string $canalEtapa): bool
    {
        $emailValido    = self::normalizarEmail($item['email'] ?? null) !== '';
        $telefoneLimpo  = self::normalizarTelefone($item['telefone'] ?? ($item['inscricao']?->celular ?? null));
        $telefoneValido = strlen($telefoneLimpo) >= 10;

        return match ($canalEtapa) {
            'whatsapp' => $telefoneValido,
            'ambos'    => $emailValido || $telefoneValido,
            default    => $emailValido,
        };
    }

    /**
     * Extrai a chave única do destinatário (e-mail válido quando houver, ou telefone normalizado).
     */
    private static function resolverChaveDestinatario(array $item): string
    {
        $emailValido = self::normalizarEmail($item['email'] ?? null);
        if ($emailValido !== '') {
            return $emailValido;
        }

        $telefoneLimpo = self::normalizarTelefone($item['telefone'] ?? ($item['inscricao']?->celular ?? null));
        return strlen($telefoneLimpo) >= 10 ? $telefoneLimpo : '';
    }

    /**
     * Tenta extrair um número de telefone válido dos dados dinâmicos de um formulário.
     */
    private static function extrairTelefoneDeRespostas(array $dadosResp, array $camposTelefone = []): string
    {
        $chavesPadrao = ['_telefone_coletado', 'celular', 'whatsapp', 'telefone', 'fone', 'phone'];

        foreach (array_unique(array_merge($chavesPadrao, $camposTelefone)) as $chave) {
            if (!empty($dadosResp[$chave]) && !is_array($dadosResp[$chave])) {
                $digitos = self::normalizarTelefone((string) $dadosResp[$chave]);
                if (strlen($digitos) >= 10) {
                    return $digitos;
                }
            }
        }

        foreach ($dadosResp as $k => $v) {
            if (is_scalar($v) && preg_match('/(cel|tel|whats|fone|phone)/i', (string) $k)) {
                $digitos = self::normalizarTelefone((string) $v);
                if (strlen($digitos) >= 10) {
                    return $digitos;
                }
            }
        }

        return '';
    }

    /**
     * Processa todas as esteiras ativas e suas respectivas etapas em ordem.
     */
    public static function processarEsteirasAtivas(): int
    {
        $totalEnviados = 0;

        $esteiras = EsteiraComunicacao::with(['etapas.template', 'ciclo', 'formulario'])
            ->where('status', true)
            ->get();

        foreach ($esteiras as $esteira) {
            $totalEnviados += self::processarEsteira($esteira);
        }

        return $totalEnviados;
    }

    /**
     * Processa uma esteira específica em ordem de etapas.
     * Permite ignorar o gatilho/prazo da 1ª etapa, a trava anti-spam e o horário comercial
     * quando acionado manualmente pelo reinício da esteira.
     */
    public static function processarEsteira(
        EsteiraComunicacao $esteira,
        bool $ignorarGatilhoPrimeiraEtapa = false,
        bool $ignorarAntiSpam = false,
        bool $ignorarHorarioComercial = false
    ): int {
        $agora         = now();
        $totalEnviados = 0;

        if (!$ignorarHorarioComercial && $esteira->apenas_horario_comercial && ($agora->hour < 8 || $agora->hour >= 20)) {
            return 0;
        }

        $etapas = $esteira->etapas->sortBy('ordem')->values();
        if ($etapas->isEmpty()) {
            return 0;
        }

        $universo = self::obterUniversoBase($esteira);
        if ($universo->isEmpty()) {
            return 0;
        }

        $condEsteira          = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $forcarReenvioEfetivo = $ignorarAntiSpam || (bool) ($condEsteira['ignorar_antispam'] ?? false);
        $etapaAnterior        = null;

        foreach ($etapas as $idx => $etapa) {
            $ehPrimeiraEtapa   = ($idx === 0);
            $pularGatilhoEtapa = $ehPrimeiraEtapa && $ignorarGatilhoPrimeiraEtapa;

            if (!$etapa->template) {
                $etapaAnterior = $etapa;
                continue;
            }

            if (!$pularGatilhoEtapa && $etapa->tipo_agendamento === 'data_fixa' && (!$etapa->data_disparo || $agora->lt($etapa->data_disparo))) {
                $etapaAnterior = $etapa;
                continue;
            }

            $canalEtapa = $etapa->canal_disparo ?: ($etapa->template->canal ?? 'email');

            foreach ($universo as $item) {
                if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
                    continue;
                }

                if (!self::contatoCompativelComCanalEtapa($item, $canalEtapa)) {
                    continue;
                }

                $chaveDestinatario = self::resolverChaveDestinatario($item);
                if ($chaveDestinatario === '') {
                    continue;
                }

                $entidadeId = $item['entidade_id'] ?? 0;

                // 1. Verifica se esta etapa já foi processada para este destinatário
                $jaProcessado = EsteiraDisparo::where('esteira_id', $esteira->id)
                    ->where('etapa_id', $etapa->id)
                    ->where('destinatario_email', $chaveDestinatario)
                    ->where('entidade_id', $entidadeId)
                    ->exists();

                if ($jaProcessado) {
                    continue;
                }

                // 1.1. Avalia regras de agendamento (pode ser ignorado na 1ª etapa ao reiniciar)
                if ($pularGatilhoEtapa) {
                    if ($etapa->tipo_agendamento === 'inscricao_incompleta' && (int) ($item['etapa_atual'] ?? 1) >= 99) {
                        continue;
                    }
                } elseif (!self::avaliarAgendamentoEtapa($esteira, $etapa, $item, $agora)) {
                    continue;
                }

                // 2. Se for Etapa > 1, verifica dependência de tempo e engajamento da Etapa Anterior
                if (!$ehPrimeiraEtapa && $etapaAnterior) {
                    $disparoAnterior = EsteiraDisparo::where('esteira_id', $esteira->id)
                        ->where('etapa_id', $etapaAnterior->id)
                        ->where('destinatario_email', $chaveDestinatario)
                        ->where('entidade_id', $entidadeId)
                        ->where('status', 'enviado')
                        ->first();

                    if (!$disparoAnterior || !$disparoAnterior->enviado_em) {
                        continue;
                    }

                    if ($etapa->tipo_agendamento === 'apos_etapa_anterior') {
                        $atraso       = max(1, (int) $etapa->atraso_valor);
                        $dataPrevista = ($etapa->atraso_unidade === 'horas')
                            ? $disparoAnterior->enviado_em->copy()->addHours($atraso)
                            : $disparoAnterior->enviado_em->copy()->addDays($atraso);

                        if ($agora->lt($dataPrevista)) {
                            continue;
                        }
                    }

                    $avaliacaoEng = self::avaliarEngajamentoAnterior($etapa, $etapaAnterior, $disparoAnterior);
                    if (!$avaliacaoEng['atende']) {
                        EsteiraDisparo::create([
                            'esteira_id'         => $esteira->id,
                            'etapa_id'           => $etapa->id,
                            'destinatario_email' => $chaveDestinatario,
                            'destinatario_nome'  => $item['nome'] ?? null,
                            'entidade_tipo'      => $item['entidade_tipo'],
                            'entidade_id'        => $entidadeId,
                            'status'             => 'ignorado_engajamento',
                            'motivo_status'      => $avaliacaoEng['motivo'],
                            'enviado_em'         => $agora,
                        ]);
                        continue;
                    }
                }

                // 3. Verifica Condição de Saída (Conversão alcançada)
                if (self::atingiuCondicaoSaida($esteira, $item)) {
                    EsteiraDisparo::create([
                        'esteira_id'         => $esteira->id,
                        'etapa_id'           => $etapa->id,
                        'destinatario_email' => $chaveDestinatario,
                        'destinatario_nome'  => $item['nome'] ?? null,
                        'entidade_tipo'      => $item['entidade_tipo'],
                        'entidade_id'        => $entidadeId,
                        'status'             => 'ignorado_saida',
                        'motivo_status'      => 'Destinatário atingiu a meta/condição de saída da esteira.',
                        'enviado_em'         => $agora,
                    ]);
                    continue;
                }

                // 4. Verifica se atende às condições da Esteira e da Etapa atual
                if ($ehPrimeiraEtapa || $esteira->revalidar_condicoes_no_envio) {
                    if (!self::atendeCondicoes($esteira, $etapa, $item)) {
                        if (!$ehPrimeiraEtapa) {
                            EsteiraDisparo::create([
                                'esteira_id'         => $esteira->id,
                                'etapa_id'           => $etapa->id,
                                'destinatario_email' => $chaveDestinatario,
                                'destinatario_nome'  => $item['nome'] ?? null,
                                'entidade_tipo'      => $item['entidade_tipo'],
                                'entidade_id'        => $entidadeId,
                                'status'             => 'ignorado_condicao',
                                'motivo_status'      => 'Destinatário não se encontra mais nas condições exigidas pela etapa.',
                                'enviado_em'         => $agora,
                            ]);
                        }
                        continue;
                    }
                }

                // 5. Executa o Disparo da Etapa
                self::executarDisparoEtapa($esteira, $etapa, $item, $chaveDestinatario, $entidadeId, $forcarReenvioEfetivo);
                $totalEnviados++;
            }

            $etapaAnterior = $etapa;
        }

        return $totalEnviados;
    }

    /**
     * Reinicia uma esteira para a 1ª etapa: limpa jobs pendentes dessa esteira na fila,
     * remove o histórico em esteira_disparos, aplica as opções de anti-spam/retroatividade
     * e opcionalmente já dispara a 1ª etapa imediatamente.
     */
    public static function reiniciarEsteira(
        int $esteiraId,
        bool $ignorarAntiSpam = true,
        bool $ignorarGatilhoPrimeiraEtapa = false,
        bool $incluirRetroativos = false,
        bool $dispararAgora = true
    ): array {
        $esteira = EsteiraComunicacao::with(['etapas.template', 'ciclo', 'formulario'])->findOrFail($esteiraId);

        $jobsRemovidos     = 0;
        $disparosRemovidos = 0;

        DB::transaction(function () use (
            $esteira,
            $ignorarAntiSpam,
            $ignorarGatilhoPrimeiraEtapa,
            $incluirRetroativos,
            $dispararAgora,
            &$jobsRemovidos,
            &$disparosRemovidos
        ) {
            if (Schema::hasTable('jobs')) {
                $jobsRemovidos = DB::table('jobs')
                    ->where('payload', 'like', "%esteira.{$esteira->id}.etapa.%")
                    ->delete();
            }

            $disparosRemovidos = EsteiraDisparo::where('esteira_id', $esteira->id)->delete();

            $condicoes                        = is_array($esteira->condicoes) ? $esteira->condicoes : [];
            $condicoes['ignorar_antispam']    = $ignorarAntiSpam;
            $condicoes['incluir_retroativos'] = $ignorarGatilhoPrimeiraEtapa ? true : $incluirRetroativos;
            $condicoes['reiniciada_em']       = now()->toDateTimeString();
            $condicoes['reiniciada_por']      = auth()->user()?->name ?? 'Sistema';

            $esteira->condicoes = $condicoes;
            $esteira->status    = $dispararAgora;
            $esteira->save();
        });

        $novosDisparos = 0;
        if ($dispararAgora) {
            $esteira->refresh()->load(['etapas.template', 'ciclo', 'formulario']);
            $novosDisparos = self::processarEsteira(
                $esteira,
                ignorarGatilhoPrimeiraEtapa: $ignorarGatilhoPrimeiraEtapa,
                ignorarAntiSpam: $ignorarAntiSpam,
                ignorarHorarioComercial: true
            );
        }

        return [
            'disparos_removidos' => $disparosRemovidos,
            'jobs_removidos'     => $jobsRemovidos,
            'novos_disparos'     => $novosDisparos,
            'esteira_ativa'      => (bool) $esteira->status,
        ];
    }

    /**
     * Calcula quantos destinatários são elegíveis neste momento (usado no Preview da UI).
     */
    public static function contarPublicoElegivel(EsteiraComunicacao $esteira): int
    {
        $universo = self::obterUniversoBase($esteira);
        return $universo->filter(function ($item) use ($esteira) {
            return !self::atingiuCondicaoSaida($esteira, $item)
                && self::atendeCondicoes($esteira, null, $item);
        })->count();
    }

    /**
     * Simula o público elegível da 1ª etapa separando quem recebe agora,
     * quem fica aguardando o prazo e quem foi poupado por retroatividade.
     */
    public static function simularElegibilidadePrimeiraEtapa(EsteiraComunicacao $esteira): array
    {
        $agora = now();
        $foraHorarioComercial = (bool) $esteira->apenas_horario_comercial && ($agora->hour < 8 || $agora->hour >= 20);

        $etapas = $esteira->relationLoaded('etapas')
            ? $esteira->etapas->sortBy('ordem')->values()
            : ($esteira->exists ? $esteira->etapas()->with('template')->orderBy('ordem')->get() : collect());

        $primeiraEtapa = $etapas->first();
        $universo      = self::obterUniversoBase($esteira);

        $jaProcessadosMap = [];
        if ($esteira->exists && $primeiraEtapa && !empty($primeiraEtapa->id)) {
            $registros = EsteiraDisparo::where('esteira_id', $esteira->id)
                ->where('etapa_id', $primeiraEtapa->id)
                ->get(['destinatario_email', 'entidade_id']);

            foreach ($registros as $reg) {
                $jaProcessadosMap[strtolower(trim((string) $reg->destinatario_email)) . '|' . (int) $reg->entidade_id] = true;
            }
        }

        $resumo = [
            'total_elegiveis'        => 0,
            'recebem_agora'          => 0,
            'aguardando_prazo'       => 0,
            'fora_prazo_retroativo'  => 0,
            'ja_processados'         => 0,
            'fora_horario_comercial' => $foraHorarioComercial,
        ];

        $canalPrimeiraEtapa = $primeiraEtapa
            ? ($primeiraEtapa->canal_disparo ?: ($primeiraEtapa->template->canal ?? 'email'))
            : 'email';

        foreach ($universo as $item) {
            if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
                continue;
            }

            if (self::atingiuCondicaoSaida($esteira, $item) || !self::atendeCondicoes($esteira, $primeiraEtapa, $item)) {
                continue;
            }

            $resumo['total_elegiveis']++;

            if (!$primeiraEtapa) {
                continue;
            }

            if (!self::contatoCompativelComCanalEtapa($item, $canalPrimeiraEtapa)) {
                continue;
            }

            $chaveDest  = self::resolverChaveDestinatario($item);
            $entidadeId = (int) ($item['entidade_id'] ?? 0);

            if ($chaveDest === '') {
                continue;
            }

            if (isset($jaProcessadosMap[$chaveDest . '|' . $entidadeId])) {
                $resumo['ja_processados']++;
                continue;
            }

            $estado = self::classificarAgendamentoEtapa($esteira, $primeiraEtapa, $item, $agora);

            match ($estado) {
                'pronto'              => $resumo['recebem_agora']++,
                'aguardando'          => $resumo['aguardando_prazo']++,
                'expirado_retroativo' => $resumo['fora_prazo_retroativo']++,
                default               => null,
            };
        }

        return $resumo;
    }

    /**
     * Levanta a base de possíveis destinatários conforme o tipo de público e os canais configurados.
     */
    public static function obterUniversoBase(EsteiraComunicacao $esteira): Collection
    {
        $condicoes = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $canais    = self::obterCanaisDaEsteira($esteira);
        $usaEmail  = $canais['email'];
        $usaWpp    = $canais['whatsapp'];
        $resultado = collect();

        $temContatoElegivel = static function (string $emailLimpo, string $telefoneLimpo) use ($usaEmail, $usaWpp): bool {
            $okEmail = $emailLimpo !== '';
            $okWpp   = strlen($telefoneLimpo) >= 10;

            if ($usaEmail && $usaWpp) {
                return $okEmail || $okWpp;
            }
            if ($usaWpp && !$usaEmail) {
                return $okWpp;
            }
            return $okEmail;
        };

        if ($esteira->publico_alvo === 'inscricoes') {
            $query = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao']);

            if (Schema::hasColumn('inscricoes', 'legado')) {
                $query->where(function ($q) {
                    $q->where('legado', false)->orWhereNull('legado');
                });
            }

            if ($usaEmail && $usaWpp) {
                $query->where(function ($q) {
                    $q->where(function ($e) {
                        $e->whereNotNull('email')->where('email', '!=', '');
                    })->orWhere(function ($c) {
                        $c->whereNotNull('celular')->where('celular', '!=', '');
                    });
                });
            } elseif ($usaWpp && !$usaEmail) {
                $query->whereNotNull('celular')->where('celular', '!=', '');
            } else {
                $query->whereNotNull('email')->where('email', '!=', '');
            }

            if ($esteira->ciclo_id) {
                $query->where('ciclo_id', $esteira->ciclo_id);
            }

            if (!empty($condicoes['ids_especificos'])) {
                $query->whereIn('id', (array) $condicoes['ids_especificos']);
            }

            foreach ($query->get() as $insc) {
                $emailLimpo    = self::normalizarEmail($insc->email);
                $telefoneLimpo = self::normalizarTelefone($insc->celular);

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $resultado->push([
                    'entidade_tipo'         => 'inscricao',
                    'entidade_id'           => $insc->id,
                    'email'                 => $emailLimpo,
                    'telefone'              => $telefoneLimpo,
                    'nome'                  => $insc->nome,
                    'inscricao'             => $insc,
                    'data_referencia'       => $insc->data_inscricao ? Carbon::parse($insc->data_inscricao) : $insc->created_at,
                    'data_ultima_atividade' => $insc->updated_at ?? $insc->created_at,
                    'status_id'             => (string) $insc->status_inscricao_id,
                    'unidade_id'            => (string) $insc->unidade_id,
                    'curso_id'              => (string) $insc->curso_id,
                    'turno_id'              => (string) $insc->turno_id,
                    'etapa_atual'           => (int) $insc->etapa_atual,
                    'dados_dinamicos'       => is_array($insc->dados_dinamicos) ? $insc->dados_dinamicos : (json_decode($insc->dados_dinamicos ?? '{}', true) ?: []),
                ]);
            }
        } elseif ($esteira->publico_alvo === 'formulario_publico' && $esteira->formulario_id) {
            $formulario      = $esteira->formulario;
            $totalEtapasForm = max(1, CampoFormulario::where('formulario_id', $esteira->formulario_id)->where('tipo', '!=', 'config')->max('etapa') ?? 1);
            $camposEmail     = CampoFormulario::where('formulario_id', $esteira->formulario_id)->where('subtipo', 'email')->pluck('name')->toArray();
            $camposTelefone  = CampoFormulario::where('formulario_id', $esteira->formulario_id)
                ->where(function ($q) {
                    $q->whereIn('subtipo', ['telefone', 'celular', 'whatsapp', 'phone', 'tel'])
                      ->orWhere('tipo', 'tel');
                })
                ->pluck('name')
                ->toArray();

            $respostas = RespostaFormulario::where('formulario_id', $esteira->formulario_id)->get();

            foreach ($respostas as $resp) {
                $dadosResp = is_array($resp->respostas) ? $resp->respostas : (json_decode($resp->respostas ?? '{}', true) ?: []);
                $email     = self::normalizarEmail($dadosResp['_email_coletado'] ?? null);

                if ($email === '') {
                    foreach ($camposEmail as $cName) {
                        $candidatoEmail = self::normalizarEmail($dadosResp[$cName] ?? null);
                        if ($candidatoEmail !== '') {
                            $email = $candidatoEmail;
                            break;
                        }
                    }
                }
                if ($email === '' && $resp->user_id) {
                    $email = self::normalizarEmail(User::find($resp->user_id)?->email);
                }

                $telefoneLimpo = self::extrairTelefoneDeRespostas($dadosResp, $camposTelefone);

                if (!$temContatoElegivel($email, $telefoneLimpo)) {
                    continue;
                }

                $nomeResp  = $dadosResp['nome'] ?? $dadosResp['nome_completo'] ?? 'Participante';
                $concluido = ((int) $resp->etapa_parada >= $totalEtapasForm);

                $resultado->push([
                    'entidade_tipo'         => 'resposta_formulario',
                    'entidade_id'           => $resp->id,
                    'email'                 => $email,
                    'telefone'              => $telefoneLimpo,
                    'nome'                  => $nomeResp,
                    'inscricao'             => null,
                    'data_referencia'       => $resp->created_at,
                    'data_ultima_atividade' => $resp->updated_at ?? $resp->created_at,
                    'etapa_atual'           => $concluido ? 99 : (int) ($resp->etapa_parada ?: 1),
                    'dados_dinamicos'       => $dadosResp,
                    'titulo_formulario'     => $formulario->titulo ?? 'Formulário',
                    'url_formulario'        => $formulario ? url('/f/' . $formulario->slug) : url('/'),
                ]);
            }
        } elseif ($esteira->publico_alvo === 'estudantes') {
            $query = Student::where('is_active', true);
            if (!$usaWpp) {
                $query->whereNotNull('email')->where('email', '!=', '');
            }
            if (!empty($condicoes['unidades_ids'])) {
                $query->whereIn('unidade_id', (array) $condicoes['unidades_ids']);
            }
            if (!empty($condicoes['ids_especificos'])) {
                $query->whereIn('id', (array) $condicoes['ids_especificos']);
            }

            foreach ($query->get() as $st) {
                $inscVinculada = Inscricao::where('student_id', $st->id)->latest()->first();
                $emailLimpo    = self::normalizarEmail($st->email ?? $inscVinculada?->email);
                $telefoneLimpo = self::normalizarTelefone($st->celular ?? $st->telefone ?? $inscVinculada?->celular);

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $resultado->push([
                    'entidade_tipo'   => 'student',
                    'entidade_id'     => $st->id,
                    'email'           => $emailLimpo,
                    'telefone'        => $telefoneLimpo,
                    'nome'            => $st->name,
                    'inscricao'       => $inscVinculada,
                    'unidade_id'      => (string) $st->unidade_id,
                    'dados_dinamicos' => [],
                ]);
            }
        } elseif ($esteira->publico_alvo === 'usuarios') {
            $query = User::query();
            if (!$usaWpp) {
                $query->whereNotNull('email')->where('email', '!=', '');
            }
            if (!empty($condicoes['ids_especificos'])) {
                $query->whereIn('id', (array) $condicoes['ids_especificos']);
            }

            foreach ($query->get() as $u) {
                $emailLimpo    = self::normalizarEmail($u->email);
                $telefoneLimpo = self::normalizarTelefone($u->celular ?? $u->telefone ?? null);

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $resultado->push([
                    'entidade_tipo'   => 'user',
                    'entidade_id'     => $u->id,
                    'email'           => $emailLimpo,
                    'telefone'        => $telefoneLimpo,
                    'nome'            => $u->name,
                    'inscricao'       => null,
                    'dados_dinamicos' => [],
                ]);
            }
        } elseif ($esteira->publico_alvo === 'lista_manual') {
            $entradasManuais = $condicoes['emails_manuais'] ?? [];
            foreach ($entradasManuais as $idx => $entrada) {
                $entradaLimpa  = trim((string) $entrada);
                $emailLimpo    = self::normalizarEmail($entradaLimpa);
                $telefoneLimpo = $emailLimpo === '' ? self::normalizarTelefone($entradaLimpa) : '';

                $inscLocalizada = null;
                if ($emailLimpo !== '') {
                    $inscLocalizada = Inscricao::whereRaw('LOWER(email) = ?', [$emailLimpo])->latest()->first();
                    if ($inscLocalizada && $telefoneLimpo === '') {
                        $telefoneLimpo = self::normalizarTelefone($inscLocalizada->celular);
                    }
                } elseif (strlen($telefoneLimpo) >= 10) {
                    $digSemDdi = (str_starts_with($telefoneLimpo, '55') && strlen($telefoneLimpo) >= 12)
                        ? substr($telefoneLimpo, 2)
                        : $telefoneLimpo;
                    $ddd    = substr($digSemDdi, 0, 2);
                    $final8 = substr($digSemDdi, -8);

                    $inscLocalizada = Inscricao::whereNotNull('celular')
                        ->whereRaw("REGEXP_REPLACE(celular, '[^0-9]', '', 'g') LIKE ?", ["%{$ddd}%{$final8}"])
                        ->latest()
                        ->first();
                }

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $nomeManual = $inscLocalizada?->nome
                    ?: ($emailLimpo !== '' ? explode('@', $emailLimpo)[0] : $telefoneLimpo);

                $resultado->push([
                    'entidade_tipo'   => 'manual',
                    'entidade_id'     => $idx + 1,
                    'email'           => $emailLimpo,
                    'telefone'        => $telefoneLimpo,
                    'nome'            => $nomeManual,
                    'inscricao'       => $inscLocalizada,
                    'dados_dinamicos' => [],
                ]);
            }
        }

        return $resultado;
    }

    /**
     * Resolve o Ciclo de referência para cálculos de data (inscrição -> esteira -> ciclo ativo).
     */
    private static function resolverCicloReferencia(EsteiraComunicacao $esteira, array $item): ?\App\Models\Ciclo
    {
        $insc = $item['inscricao'] ?? null;
        if ($insc && $insc->ciclo) {
            return $insc->ciclo;
        }

        if ($esteira->ciclo) {
            return $esteira->ciclo;
        }

        return \App\Models\Ciclo::where('status', true)->latest('id')->first();
    }

    /**
     * Resolve a data de início/liberação de uma Fase (FormularioFase) ou Etapa de Data do Ciclo (datas_metricas).
     */
    private static function resolverDataInicioFaseOuEtapa(
        EsteiraComunicacao $esteira,
        array $item,
        string $ref,
        Carbon $agora,
        bool $exigirJaLiberada = false
    ): ?Carbon {
        // 1. Referência explícita a uma FormularioFase ("fase:{id}")
        if (str_starts_with($ref, 'fase:')) {
            $faseId = (int) substr($ref, 5);
            $fase   = $faseId > 0 ? \App\Models\FormularioFase::find($faseId) : null;
            return ($fase && $fase->data_liberacao) ? Carbon::parse($fase->data_liberacao) : null;
        }

        // 2. Referência explícita a um intervalo cadastrado em ciclos.datas_metricas ("metrica:{cicloId}:{metricaId}")
        if (str_starts_with($ref, 'metrica:')) {
            $partes    = explode(':', $ref, 3);
            $cicloId   = (int) ($partes[1] ?? 0);
            $metricaId = (string) ($partes[2] ?? '');

            $ciclo = $cicloId > 0
                ? \App\Models\Ciclo::find($cicloId)
                : self::resolverCicloReferencia($esteira, $item);

            if (!$ciclo) {
                return null;
            }

            $datasMetricas = is_string($ciclo->datas_metricas)
                ? (json_decode($ciclo->datas_metricas, true) ?: [])
                : (is_array($ciclo->datas_metricas) ? $ciclo->datas_metricas : []);

            foreach ($datasMetricas as $idx => $dm) {
                $idAtual = (string) ($dm['id'] ?? $idx);
                if ($idAtual === $metricaId && !empty($dm['data_inicio'])) {
                    return Carbon::parse($dm['data_inicio']);
                }
            }

            return null;
        }

        // 3. Sem referência específica ("Qualquer fase liberada"): busca a fase mais recente já liberada do contexto
        if ($exigirJaLiberada) {
            $query = \App\Models\FormularioFase::where('data_liberacao', '<=', $agora);

            if ($esteira->publico_alvo === 'formulario_publico' && $esteira->formulario_id) {
                $query->where('formulario_id', $esteira->formulario_id);
            } else {
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo) {
                    return null;
                }
                $query->where('ciclo_id', $ciclo->id);
            }

            $ultimaFaseLiberada = $query->orderByDesc('data_liberacao')->first();
            return ($ultimaFaseLiberada && $ultimaFaseLiberada->data_liberacao)
                ? Carbon::parse($ultimaFaseLiberada->data_liberacao)
                : null;
        }

        return null;
    }

    /**
     * Avalia se o agendamento configurado na etapa já atingiu o momento de disparo para o destinatário.
     */
    /**
     * Avalia se o agendamento configurado na etapa já atingiu o momento de disparo para o destinatário.
     * Por padrão, ignora prazos cujo marco de disparo já havia vencido antes da criação da etapa,
     * a menos que a opção 'incluir_retroativos' esteja ativada nas condições da esteira.
     */
    /**
     * Classifica o estado de agendamento da etapa para um destinatário:
     * 'pronto', 'aguardando', 'expirado_retroativo' ou 'nao_aplicavel'.
     */
    private static function classificarAgendamentoEtapa(
        EsteiraComunicacao $esteira,
        EsteiraEtapa $etapa,
        array $item,
        Carbon $agora
    ): string {
        $tipo            = (string) ($etapa->tipo_agendamento ?: 'data_fixa');
        $condEsteira     = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $condEtapa       = is_array($etapa->condicoes_etapa) ? $etapa->condicoes_etapa : [];
        $unidade         = $etapa->atraso_unidade === 'horas' ? 'horas' : 'dias';
        $incluirRetro    = (bool) ($condEsteira['incluir_retroativos'] ?? false);
        $criadoEm        = $etapa->created_at ?? $esteira->created_at;
        $corteRetroativo = $criadoEm ? Carbon::parse($criadoEm)->subMinutes(5) : null;

        $venceuAntesDaCriacao = static function (Carbon $alvo) use ($incluirRetro, $corteRetroativo): bool {
            return !$incluirRetro && $corteRetroativo !== null && $alvo->lt($corteRetroativo);
        };

        switch ($tipo) {
            case 'imediato':
            case 'apos_etapa_anterior':
                return 'pronto';

            case 'data_fixa':
                if (empty($etapa->data_disparo)) {
                    return 'aguardando';
                }
                $dtFixa = $etapa->data_disparo instanceof Carbon
                    ? $etapa->data_disparo
                    : Carbon::parse($etapa->data_disparo);
                return $agora->lt($dtFixa) ? 'aguardando' : 'pronto';

            case 'apos_inscricao':
                $dataRef = $item['data_referencia'] ?? null;
                if (!$dataRef) {
                    return 'nao_aplicavel';
                }
                $base   = $dataRef instanceof Carbon ? $dataRef->copy() : Carbon::parse($dataRef);
                $atraso = max(1, (int) $etapa->atraso_valor);
                $alvo   = $unidade === 'horas' ? $base->addHours($atraso) : $base->addDays($atraso);

                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            case 'inscricao_incompleta':
                if ((int) ($item['etapa_atual'] ?? 1) >= 99) {
                    return 'nao_aplicavel';
                }
                $atraso = max(0, (int) ($etapa->atraso_valor ?? 0));
                if ($atraso === 0) {
                    return 'pronto';
                }
                $dataRef = $item['data_ultima_atividade'] ?? $item['data_referencia'] ?? null;
                if (!$dataRef) {
                    return 'nao_aplicavel';
                }
                $base = $dataRef instanceof Carbon ? $dataRef->copy() : Carbon::parse($dataRef);
                $alvo = $unidade === 'horas' ? $base->addHours($atraso) : $base->addDays($atraso);

                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            case 'apos_liberacao_fase':
                $refFase  = (string) ($condEtapa['fase_referencia'] ?? '');
                $dataBase = self::resolverDataInicioFaseOuEtapa($esteira, $item, $refFase, $agora, true);
                if (!$dataBase) {
                    return 'aguardando';
                }
                $atraso = max(0, (int) ($etapa->atraso_valor ?? 0));
                $alvo   = $atraso > 0
                    ? ($unidade === 'horas' ? $dataBase->copy()->addHours($atraso) : $dataBase->copy()->addDays($atraso))
                    : $dataBase->copy();

                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            case 'inicio_periodo_matricula':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_inicio_matricula)) {
                    return 'nao_aplicavel';
                }
                $inicio = Carbon::parse($ciclo->data_inicio_matricula);
                if (!empty($ciclo->data_fim_matricula) && $agora->gt(Carbon::parse($ciclo->data_fim_matricula))) {
                    return 'expirado_retroativo';
                }
                if ($venceuAntesDaCriacao($inicio)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($inicio) ? 'pronto' : 'aguardando';

            case 'fim_periodo_matricula':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_fim_matricula)) {
                    return 'nao_aplicavel';
                }
                $fim = Carbon::parse($ciclo->data_fim_matricula);
                if ($venceuAntesDaCriacao($fim)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($fim) ? 'pronto' : 'aguardando';

            case 'antes_inicio_ciclo':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_inicio)) {
                    return 'nao_aplicavel';
                }
                $valor = max(1, (int) $etapa->atraso_valor);
                $base  = Carbon::parse($ciclo->data_inicio);
                if ($agora->gte($base)) {
                    return 'expirado_retroativo';
                }
                $alvo = $unidade === 'horas' ? $base->copy()->subHours($valor) : $base->copy()->subDays($valor);
                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            case 'apos_fim_ciclo':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_fim)) {
                    return 'nao_aplicavel';
                }
                $valor = max(1, (int) $etapa->atraso_valor);
                $base  = Carbon::parse($ciclo->data_fim);
                $alvo  = $unidade === 'horas' ? $base->copy()->addHours($valor) : $base->copy()->addDays($valor);
                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            case 'apos_fim_matricula':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_fim_matricula)) {
                    return 'nao_aplicavel';
                }
                $valor = max(1, (int) $etapa->atraso_valor);
                $base  = Carbon::parse($ciclo->data_fim_matricula);
                $alvo  = $unidade === 'horas' ? $base->copy()->addHours($valor) : $base->copy()->addDays($valor);
                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            case 'antes_inicio_fase':
                $refFase  = (string) ($condEtapa['fase_referencia'] ?? '');
                $dataBase = self::resolverDataInicioFaseOuEtapa($esteira, $item, $refFase, $agora, false);
                if (!$dataBase) {
                    return 'nao_aplicavel';
                }
                if ($agora->gte($dataBase)) {
                    return 'expirado_retroativo';
                }
                $valor = max(1, (int) $etapa->atraso_valor);
                $alvo  = $unidade === 'horas' ? $dataBase->copy()->subHours($valor) : $dataBase->copy()->subDays($valor);
                if ($venceuAntesDaCriacao($alvo)) {
                    return 'expirado_retroativo';
                }
                return $agora->gte($alvo) ? 'pronto' : 'aguardando';

            default:
                return 'pronto';
        }
    }

    /**
     * Avalia se o agendamento configurado na etapa já atingiu o momento de disparo para o destinatário.
     */
    private static function avaliarAgendamentoEtapa(
        EsteiraComunicacao $esteira,
        EsteiraEtapa $etapa,
        array $item,
        Carbon $agora
    ): bool {
        return self::classificarAgendamentoEtapa($esteira, $etapa, $item, $agora) === 'pronto';
    }

    /**
     * Formata um rótulo curto do tipo de agendamento para exibição nas telas de listagem e detalhes.
     */
    public static function formatarResumoAgendamento(EsteiraEtapa $etapa): string
    {
        $val = (int) ($etapa->atraso_valor ?? 0);
        $uni = $etapa->atraso_unidade === 'horas' ? 'h' : 'd';

        return match ($etapa->tipo_agendamento) {
            'data_fixa'                => $etapa->data_disparo ? $etapa->data_disparo->format('d/m H:i') : 'Data fixa',
            'apos_inscricao'           => "+{$val}{$uni} inscrição",
            'apos_etapa_anterior'      => "+{$val}{$uni} etapa ant.",
            'inscricao_incompleta'     => $val > 0 ? "Incompleta (+{$val}{$uni})" : 'Inscrição incompleta',
            'apos_liberacao_fase'      => $val > 0 ? "+{$val}{$uni} lib. fase" : 'Na liberação da fase',
            'inicio_periodo_matricula' => 'Início matrícula',
            'fim_periodo_matricula'    => 'Fim matrícula',
            'antes_inicio_ciclo'       => "-{$val}{$uni} início ciclo",
            'apos_fim_ciclo'           => "+{$val}{$uni} fim ciclo",
            'apos_fim_matricula'       => "+{$val}{$uni} fim matrícula",
            'antes_inicio_fase'        => "-{$val}{$uni} início etapa",
            default                    => 'Imediato',
        };
    }

    /**
     * Avalia se o destinatário já cumpriu o objetivo e deve sair da esteira.
     */
    public static function atingiuCondicaoSaida(EsteiraComunicacao $esteira, array $item): bool
    {
        $saida = is_array($esteira->condicao_saida) ? $esteira->condicao_saida : [];

        if (!empty($saida['sair_ao_concluir_formulario']) && ($item['etapa_atual'] ?? 1) == 99) {
            return true;
        }

        if (!empty($saida['status_saida_ids']) && $item['entidade_tipo'] === 'inscricao') {
            $statusSaida = array_map('strval', (array) $saida['status_saida_ids']);
            if (in_array((string) ($item['status_id'] ?? ''), $statusSaida, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calcula em qual etapa a esteira se encontra no momento ou se já foi finalizada,
     * retornando os dados prontos para o Badge na listagem de Esteiras (EsteiraManager).
     */
    public static function obterResumoProgressoEsteira(EsteiraComunicacao $esteira): array
    {
        $etapas = $esteira->etapas->sortBy('ordem')->values();
        $totalEtapas = $etapas->count();

        if ($totalEtapas === 0) {
            return [
                'estado'  => 'sem_etapas',
                'label'   => 'Sem Etapas',
                'detalhe' => 'Nenhuma etapa configurada',
                'cor'     => 'bg-gray-100 text-gray-600 border-gray-200',
                'icone'   => 'ph-minus-circle',
            ];
        }

        $disparosPorEtapa = EsteiraDisparo::where('esteira_id', $esteira->id)
            ->selectRaw('etapa_id, count(*) as total, sum(case when status = \'enviado\' then 1 else 0 end) as enviados')
            ->groupBy('etapa_id')
            ->get()
            ->keyBy('etapa_id');

        $totalProcessadosGeral  = $disparosPorEtapa->sum('total');
        $ultimaEtapa            = $etapas->last();
        $processadosUltimaEtapa = (int) ($disparosPorEtapa[$ultimaEtapa->id]->total ?? 0);

        $elegiveisAtuais = self::contarPublicoElegivel($esteira);

        $ultimaDataFixaPassou = $ultimaEtapa->tipo_agendamento === 'data_fixa'
            && $ultimaEtapa->data_disparo
            && now()->gt($ultimaEtapa->data_disparo);

        if ($processadosUltimaEtapa > 0 && ($processadosUltimaEtapa >= $elegiveisAtuais || $ultimaDataFixaPassou)) {
            return [
                'estado'  => 'finalizada',
                'label'   => 'Esteira Finalizada',
                'detalhe' => "Todas as {$totalEtapas} etapa(s) concluídas",
                'cor'     => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800',
                'icone'   => 'ph-check-circle',
            ];
        }

        $etapaAtualObj = $etapas->first();
        foreach ($etapas as $et) {
            $procEtapa = (int) ($disparosPorEtapa[$et->id]->total ?? 0);
            if ($procEtapa === 0 || ($elegiveisAtuais > 0 && $procEtapa < $elegiveisAtuais)) {
                $etapaAtualObj = $et;
                break;
            }
            $etapaAtualObj = $et;
        }

        if ($totalProcessadosGeral === 0) {
            return [
                'estado'  => 'aguardando',
                'label'   => "Na 1ª Etapa (1/{$totalEtapas})",
                'detalhe' => 'Aguardando 1º disparo: ' . $etapaAtualObj->nome,
                'cor'     => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800',
                'icone'   => 'ph-clock-countdown',
            ];
        }

        return [
            'estado'  => 'em_andamento',
            'label'   => "Etapa {$etapaAtualObj->ordem} de {$totalEtapas}",
            'detalhe' => $etapaAtualObj->nome,
            'cor'     => 'bg-purpura-50 text-purpura-700 border-purpura-200 dark:bg-purpura-900/30 dark:text-purpura-300 dark:border-purpura-800',
            'icone'   => 'ph-spinner',
        ];
    }

    /**
     * Avalia se o engajamento do destinatário na etapa anterior (abertura, leitura WhatsApp ou clique geral/em link específico)
     * satisfaz o filtro configurado na etapa atual.
     */
    private static function avaliarEngajamentoAnterior(
        EsteiraEtapa $etapaAtual,
        EsteiraEtapa $etapaAnterior,
        EsteiraDisparo $disparoAnterior
    ): array {
        $filtro = $etapaAtual->filtro_engajamento_anterior ?: 'todos';
        if ($filtro === 'todos') {
            return ['atende' => true, 'motivo' => ''];
        }

        $condEtapa        = is_array($etapaAtual->condicoes_etapa) ? $etapaAtual->condicoes_etapa : [];
        $filtroLinkAlvo   = trim((string) ($condEtapa['filtro_link_alvo'] ?? ''));
        $filtroLinkTexto  = trim((string) ($condEtapa['filtro_link_texto'] ?? ''));
        $filtroLinkCustom = trim((string) ($condEtapa['filtro_link_custom'] ?? ''));
        $alvoLink         = $filtroLinkAlvo === '__custom__' ? $filtroLinkCustom : $filtroLinkAlvo;

        // 1. Localiza o Comunicado e os ComunicacaoLogs exatos da etapa anterior
        $comunicado   = null;
        $logs         = collect();
        $janelaInicio = $disparoAnterior->enviado_em
            ? $disparoAnterior->enviado_em->copy()->subMinutes(5)
            : null;

        if ($disparoAnterior->comunicado_id) {
            $comunicado = Comunicado::find($disparoAnterior->comunicado_id);
            $logs       = ComunicacaoLog::where('comunicado_id', $disparoAnterior->comunicado_id)->get();
        } else {
            // Fallback seguro para disparos sem comunicado_id (suporta e-mail, inscricao_id e telefone)
            $chaveLower = strtolower(trim((string) $disparoAnterior->destinatario_email));
            $gatilhoAnt = "esteira.{$disparoAnterior->esteira_id}.etapa.{$etapaAnterior->ordem}";
            $digitosChave = self::normalizarTelefone($chaveLower);

            $dddChave    = '';
            $final8Chave = '';
            if (strlen($digitosChave) >= 10 && !filter_var($chaveLower, FILTER_VALIDATE_EMAIL)) {
                $semDdi = (str_starts_with($digitosChave, '55') && strlen($digitosChave) >= 12)
                    ? substr($digitosChave, 2)
                    : $digitosChave;
                $dddChave    = substr($semDdi, 0, 2);
                $final8Chave = substr($semDdi, -8);
            }

            $logEncontrado = ComunicacaoLog::query()
                ->where(function ($q) use ($chaveLower, $disparoAnterior, $dddChave, $final8Chave) {
                    $q->whereRaw('LOWER(destinatario) = ?', [$chaveLower]);
                    if ($disparoAnterior->entidade_tipo === 'inscricao' && $disparoAnterior->entidade_id) {
                        $q->orWhere('inscricao_id', $disparoAnterior->entidade_id);
                    }
                    if ($dddChave !== '' && $final8Chave !== '') {
                        $q->orWhereRaw("REGEXP_REPLACE(destinatario, '[^0-9]', '', 'g') LIKE ?", ["%{$dddChave}%{$final8Chave}"]);
                    }
                })
                ->where(function ($q) use ($gatilhoAnt, $etapaAnterior) {
                    $q->where('gatilho', $gatilhoAnt)
                      ->orWhere('template_id', $etapaAnterior->template_id);
                })
                ->when($janelaInicio, fn($q) => $q->where('created_at', '>=', $janelaInicio))
                ->latest('id')
                ->first();

            if ($logEncontrado) {
                $logs = collect([$logEncontrado]);
                if ($logEncontrado->comunicado_id) {
                    $comunicado = Comunicado::find($logEncontrado->comunicado_id);
                    $logs       = ComunicacaoLog::where('comunicado_id', $logEncontrado->comunicado_id)->get();
                    $disparoAnterior->update(['comunicado_id' => $logEncontrado->comunicado_id]);
                }
            } else {
                $comunicado = Comunicado::where('template_id', $etapaAnterior->template_id)
                    ->where(function ($q) use ($chaveLower, $disparoAnterior, $final8Chave) {
                        $q->where('destinatarios', 'ilike', '%' . $chaveLower . '%');
                        if ($disparoAnterior->entidade_tipo === 'inscricao' && $disparoAnterior->entidade_id) {
                            $q->orWhere('inscricao_id', $disparoAnterior->entidade_id);
                        }
                        if ($final8Chave !== '') {
                            $q->orWhere('destinatarios', 'ilike', '%' . $final8Chave . '%');
                        }
                    })
                    ->when($janelaInicio, fn($q) => $q->where('created_at', '>=', $janelaInicio))
                    ->latest('id')
                    ->first();

                if ($comunicado) {
                    $logs = ComunicacaoLog::where('comunicado_id', $comunicado->id)->get();
                    $disparoAnterior->update(['comunicado_id' => $comunicado->id]);
                }
            }
        }

        // Sem registro de envio/rastreamento localizado: assume que não abriu e não clicou
        if (!$comunicado && $logs->isEmpty()) {
            $atende = in_array($filtro, ['nao_abriu', 'nao_clicou'], true);
            return [
                'atende' => $atende,
                'motivo' => $atende ? '' : "Sem abertura/clique registrado na Etapa #{$etapaAnterior->ordem} para o filtro '{$filtro}'.",
            ];
        }

        // 2. Carrega eventos individuais de abertura e clique (comunicacao_log_eventos)
        $logIds  = $logs->pluck('id')->filter()->values()->toArray();
        $eventos = collect();

        if (Schema::hasTable('comunicacao_log_eventos') && ($comunicado || !empty($logIds))) {
            $eventos = ComunicacaoLogEvento::query()
                ->where(function ($q) use ($comunicado, $logIds) {
                    if ($comunicado) {
                        $q->where('comunicado_id', $comunicado->id);
                    }
                    if (!empty($logIds)) {
                        $comunicado
                            ? $q->orWhereIn('comunicacao_log_id', $logIds)
                            : $q->whereIn('comunicacao_log_id', $logIds);
                    }
                })
                ->get();
        }

        // 3. Avalia abertura (E-mail + status/abertura sincronizados do WhatsApp Suri)
        $abriuEmailOuLog = ($comunicado && ((int) $comunicado->aberturas_count > 0 || $comunicado->aberto_em !== null))
            || $logs->contains(fn($l) => $l->status === 'lido' || (int) $l->aberturas_count > 0 || $l->aberto_em !== null)
            || $eventos->contains(fn($ev) => in_array($ev->tipo, ['abertura', 'clique'], true));

        $leuWhatsapp = false;
        if (!$abriuEmailOuLog && Schema::hasTable('suri_mensagens')) {
            $suriIds = Schema::hasColumn('comunicacao_logs', 'suri_message_id')
                ? $logs->pluck('suri_message_id')->filter()->values()->toArray()
                : [];

            if (!empty($suriIds)) {
                $leuWhatsapp = SuriMensagem::whereIn('external_id', $suriIds)
                    ->where(function ($q) {
                        $q->where('status', 'read')->orWhereNotNull('read_at');
                    })
                    ->exists();
            }

            if (!$leuWhatsapp && $disparoAnterior->entidade_tipo === 'inscricao' && $disparoAnterior->entidade_id) {
                $leuWhatsapp = SuriMensagem::where('inscricao_id', $disparoAnterior->entidade_id)
                    ->where('direcao', 'out')
                    ->when($janelaInicio, fn($q) => $q->where('created_at', '>=', $janelaInicio))
                    ->where(function ($q) {
                        $q->where('status', 'read')->orWhereNotNull('read_at');
                    })
                    ->exists();
            }
        }

        $abriu = $abriuEmailOuLog || $leuWhatsapp;

        // 4. Avalia clique (geral ou em link específico)
        $eventosClique = $eventos->where('tipo', 'clique');

        if ($alvoLink !== '') {
            $clicou = $eventosClique->contains(function ($ev) use ($alvoLink, $filtroLinkTexto) {
                return EmailTrackingService::eventoCorrespondeAoLink(
                    $alvoLink,
                    $ev->url_destino,
                    $ev->texto_link,
                    $filtroLinkTexto
                );
            });
        } else {
            $clicou = ($comunicado && ((int) $comunicado->cliques_count > 0 || $comunicado->clicado_em !== null))
                || $logs->contains(fn($l) => (int) $l->cliques_count > 0 || $l->clicado_em !== null)
                || $eventosClique->isNotEmpty();
        }

        $atende = match ($filtro) {
            'nao_abriu'  => !$abriu,
            'abriu'      => $abriu,
            'nao_clicou' => !$clicou,
            'clicou'     => $clicou,
            default      => true,
        };

        $detalheAlvo = ($alvoLink !== '' && in_array($filtro, ['clicou', 'nao_clicou'], true))
            ? " no link '{$alvoLink}'"
            : '';

        $motivo = match ($filtro) {
            'nao_abriu'  => "Ignorado: destinatário já abriu a Etapa #{$etapaAnterior->ordem}.",
            'abriu'      => "Ignorado: destinatário ainda não abriu a Etapa #{$etapaAnterior->ordem}.",
            'nao_clicou' => "Ignorado: destinatário já clicou{$detalheAlvo} na Etapa #{$etapaAnterior->ordem}.",
            'clicou'     => "Ignorado: destinatário não clicou{$detalheAlvo} na Etapa #{$etapaAnterior->ordem}.",
            default      => "Filtro de engajamento '{$filtro}' não atendido.",
        };

        return [
            'atende' => $atende,
            'motivo' => $atende ? '' : $motivo,
        ];
    }

    /**
     * Realiza o disparo da etapa e registra na tabela de auditoria da esteira.
     */
    private static function executarDisparoEtapa(
        EsteiraComunicacao $esteira,
        EsteiraEtapa $etapa,
        array $item,
        string $chaveDestinatario,
        int $entidadeId,
        bool $forcarReenvio = false
    ): void {
        $inscricao         = $item['inscricao'] ?? null;
        $emailValido       = self::normalizarEmail($item['email'] ?? null);
        $telefoneLimpo     = self::normalizarTelefone($item['telefone'] ?? ($inscricao?->celular ?? null));
        $condEsteira       = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $deveForcarReenvio = $forcarReenvio || (bool) ($condEsteira['ignorar_antispam'] ?? false);

        // Mescla as respostas do formulário/inscrição com as variáveis de contexto da Esteira
        $contextoEnvio = array_merge($item['dados_dinamicos'] ?? [], [
            'nome'               => $item['nome'] ?? 'Candidato',
            'primeiro_nome'      => explode(' ', trim((string) ($item['nome'] ?? 'Candidato')))[0],
            'nome_esteira'       => $esteira->nome,
            'nome_etapa'         => $etapa->nome,
            'titulo_formulario'  => $item['titulo_formulario'] ?? ($esteira->formulario->titulo ?? ''),
            'url_formulario'     => $item['url_formulario'] ?? '',
            'variaveis_mapeadas' => $etapa->condicoes_etapa['variaveis_map'] ?? [],
        ]);

        if ($deveForcarReenvio) {
            $contextoEnvio['forcar_reenvio'] = true;
        }

        if ($telefoneLimpo !== '') {
            $contextoEnvio['celular']  = $telefoneLimpo;
            $contextoEnvio['telefone'] = $telefoneLimpo;
        }

        // Se a ação configurada nesta etapa exigir a criação do acesso ao Portal do Aluno
        if ($etapa->tipo_acao === 'criar_aluno_enviar_email' && $inscricao && !empty($inscricao->email)) {
            if (!$inscricao->student_id) {
                $senhaPlana = Str::random(8);
                $estudante  = Student::firstOrCreate(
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
        }

        // Registra o disparo antes do dispatch para que o Job grave o comunicado_id de volta neste registro
        $disparo = EsteiraDisparo::create([
            'esteira_id'         => $esteira->id,
            'etapa_id'           => $etapa->id,
            'destinatario_email' => $chaveDestinatario,
            'destinatario_nome'  => $item['nome'] ?? null,
            'entidade_tipo'      => $item['entidade_tipo'],
            'entidade_id'        => $entidadeId,
            'status'             => 'enviado',
            'motivo_status'      => "Etapa #{$etapa->ordem} ({$etapa->nome}) enviada com sucesso.",
            'enviado_em'         => now(),
        ]);

        $contextoEnvio['esteira_disparo_id'] = $disparo->id;

        $eventoGatilho = "esteira.{$esteira->id}.etapa.{$etapa->ordem}";
        $canalEtapa    = $etapa->canal_disparo ?? ($etapa->template->canal ?? 'email');

        DispararAutomacaoJob::dispatch(
            $etapa->template,
            $emailValido,
            $inscricao,
            $contextoEnvio,
            $eventoGatilho,
            $canalEtapa,
            $deveForcarReenvio
        );
    }

    /**
     * Avalia se o destinatário cumpre todas as condições da Esteira + Condições da Etapa,
     * respeitando o relacionamento exato Unidade -> Curso -> Turno (chaves compostas).
     */
    public static function atendeCondicoes(EsteiraComunicacao $esteira, ?EsteiraEtapa $etapa, array $item): bool
    {
        if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
            return false;
        }

        $condicoes = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $condEtapa = ($etapa && is_array($etapa->condicoes_etapa)) ? $etapa->condicoes_etapa : [];

        // 1. Filtro de Status de Inscrição (1 ou mais status)
        $statusPermitidos = !empty($condEtapa['status_ids'])
            ? array_map('strval', $condEtapa['status_ids'])
            : (!empty($condicoes['status_ids']) ? array_map('strval', $condicoes['status_ids']) : []);

        if (!empty($statusPermitidos) && ($item['entidade_tipo'] ?? '') === 'inscricao') {
            if (!in_array((string) ($item['status_id'] ?? ''), $statusPermitidos, true)) {
                return false;
            }
        }

        // 2. Filtro Hierárquico Unidade -> Curso -> Turno (Chaves Compostas iguais ao Form Builder)
        $unidadesPermitidas = array_values(array_filter(array_map('strval', $condicoes['unidades_ids'] ?? [])));
        $cursosPermitidos   = array_values(array_filter(array_map('strval', $condicoes['cursos_ids'] ?? [])));
        $turnosPermitidos   = array_values(array_filter(array_map('strval', $condicoes['turnos_ids'] ?? [])));

        $uItem = (string) ($item['unidade_id'] ?? '');
        $cItem = (string) ($item['curso_id'] ?? '');
        $tItem = (string) ($item['turno_id'] ?? '');

        if (!empty($unidadesPermitidas)) {
            if ($uItem === '' || !in_array($uItem, $unidadesPermitidas, true)) {
                return false;
            }
        }

        if (!empty($cursosPermitidos)) {
            if ($cItem === '') {
                return false;
            }
            $chaveCompostaCurso = "{$uItem}-{$cItem}";
            $cursoValido = in_array($chaveCompostaCurso, $cursosPermitidos, true)
                || in_array($cItem, $cursosPermitidos, true);

            if (!$cursoValido) {
                return false;
            }
        }

        if (!empty($turnosPermitidos)) {
            if ($tItem === '') {
                return false;
            }
            $chaveCompostaTurno = "{$uItem}-{$cItem}-{$tItem}";
            $chaveParcialTurno  = "{$cItem}-{$tItem}";

            $turnoValido = in_array($chaveCompostaTurno, $turnosPermitidos, true)
                || in_array($chaveParcialTurno, $turnosPermitidos, true)
                || in_array($tItem, $turnosPermitidos, true);

            if (!$turnoValido) {
                return false;
            }
        }

        // 3. Filtro de Progresso do Preenchimento
        $progressoFiltro = $condicoes['progresso_preenchimento'] ?? 'todos';
        if ($progressoFiltro === 'incompleto' && ($item['etapa_atual'] ?? 1) >= 99) {
            return false;
        }
        if ($progressoFiltro === 'finalizado' && ($item['etapa_atual'] ?? 1) != 99) {
            return false;
        }

        // 4. Regras sobre Campos Dinâmicos do Formulário (JSON)
        $regrasDinamicas = $condicoes['regras_dinamicas'] ?? [];
        if (!empty($regrasDinamicas) && is_array($regrasDinamicas)) {
            $respostas = $item['dados_dinamicos'] ?? [];
            foreach ($regrasDinamicas as $regra) {
                $campo = trim((string) ($regra['campo'] ?? ''));
                if ($campo === '') continue;

                $operador      = $regra['operador'] ?? '=';
                $valorEsperado = mb_strtolower(trim((string) ($regra['valor'] ?? '')), 'UTF-8');
                $valorAtualRaw = $respostas[$campo] ?? '';
                $valorAtual    = is_array($valorAtualRaw)
                    ? mb_strtolower(implode(',', $valorAtualRaw), 'UTF-8')
                    : mb_strtolower(trim((string) $valorAtualRaw), 'UTF-8');

                $passou = match ($operador) {
                    '='          => $valorAtual === $valorEsperado,
                    '!='         => $valorAtual !== $valorEsperado,
                    'contem'     => str_contains($valorAtual, $valorEsperado),
                    'preenchido' => $valorAtual !== '',
                    'vazio'      => $valorAtual === '',
                    default      => true,
                };

                if (!$passou) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Reenvia ou força o disparo imediato de um registro específico da esteira.
     */
    public static function reenviarDisparoIndividual(int $disparoId): bool
    {
        $disparo = EsteiraDisparo::with(['esteira.formulario', 'etapa.template'])->findOrFail($disparoId);
        $esteira = $disparo->esteira;
        $etapa   = $disparo->etapa;

        if (!$esteira || !$etapa || !$etapa->template) {
            return false;
        }

        $inscricao      = null;
        $dadosDinamicos = [];

        if ($disparo->entidade_tipo === 'inscricao' && $disparo->entidade_id) {
            $inscricao = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo'])->find($disparo->entidade_id);
            if ($inscricao && (bool) ($inscricao->legado ?? false)) {
                return false;
            }
            if ($inscricao) {
                $dadosDinamicos = is_array($inscricao->dados_dinamicos)
                    ? $inscricao->dados_dinamicos
                    : (json_decode($inscricao->dados_dinamicos ?? '{}', true) ?: []);
            }
        } elseif ($disparo->entidade_tipo === 'resposta_formulario' && $disparo->entidade_id) {
            $resp = RespostaFormulario::find($disparo->entidade_id);
            if ($resp) {
                $dadosDinamicos = is_array($resp->respostas)
                    ? $resp->respostas
                    : (json_decode($resp->respostas ?? '{}', true) ?: []);
            }
        } elseif ($disparo->entidade_tipo === 'student' && $disparo->entidade_id) {
            $inscricao = Inscricao::where('student_id', $disparo->entidade_id)->latest()->first();
        }

        $destSalvo     = trim((string) $disparo->destinatario_email);
        $emailValido   = self::normalizarEmail($destSalvo);
        $telefoneLimpo = self::normalizarTelefone($inscricao?->celular ?? null);

        if ($telefoneLimpo === '' && !empty($dadosDinamicos)) {
            $telefoneLimpo = self::extrairTelefoneDeRespostas($dadosDinamicos);
        }
        if ($telefoneLimpo === '' && $emailValido === '') {
            $digitosDest = self::normalizarTelefone($destSalvo);
            if (strlen($digitosDest) >= 10) {
                $telefoneLimpo = $digitosDest;
            }
        }

        $nome          = $disparo->destinatario_nome ?: ($inscricao->nome ?? 'Candidato');
        $contextoEnvio = array_merge($dadosDinamicos, [
            'nome'              => $nome,
            'primeiro_nome'     => explode(' ', trim((string) $nome))[0],
            'nome_esteira'      => $esteira->nome,
            'nome_etapa'        => $etapa->nome,
            'titulo_formulario' => $esteira->formulario->titulo ?? '',
            'url_formulario'    => $esteira->formulario ? url('/f/' . $esteira->formulario->slug) : url('/'),
        ]);

        if ($telefoneLimpo !== '') {
            $contextoEnvio['celular']  = $telefoneLimpo;
            $contextoEnvio['telefone'] = $telefoneLimpo;
        }

        if ($etapa->tipo_acao === 'criar_aluno_enviar_email' && $inscricao && !empty($inscricao->email)) {
            if (!$inscricao->student_id) {
                $senhaPlana = Str::random(8);
                $estudante  = Student::firstOrCreate(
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
        }

        $contextoEnvio['esteira_disparo_id'] = $disparo->id;
        $contextoEnvio['variaveis_mapeadas'] = $etapa->condicoes_etapa['variaveis_map'] ?? [];

        $disparo->update([
            'status'        => 'enviado',
            'motivo_status' => 'Reenviado / disparado manualmente por ' . (auth()->user()->name ?? 'Administrador') . ' em ' . now()->format('d/m/Y H:i'),
            'enviado_em'    => now(),
        ]);

        $eventoGatilho = "esteira.{$esteira->id}.etapa.{$etapa->ordem}.reenvio";
        $canalEtapa    = $etapa->canal_disparo ?? ($etapa->template->canal ?? 'email');

        DispararAutomacaoJob::dispatch(
            $etapa->template,
            $emailValido,
            $inscricao,
            $contextoEnvio,
            $eventoGatilho,
            $canalEtapa,
            true
        );

        return true;
    }

    /**
     * Cancela todas as próximas etapas pendentes na esteira para um destinatário específico.
     */
    public static function cancelarProximasEtapasDestinatario(int $esteiraId, string $email, ?int $entidadeId = null, ?string $nome = null, ?string $entidadeTipo = null): int
    {
        $esteira    = EsteiraComunicacao::with('etapas')->findOrFail($esteiraId);
        $chaveLimpa = strtolower(trim($email));
        $bloqueados = 0;

        foreach ($esteira->etapas as $etapa) {
            $query = EsteiraDisparo::where('esteira_id', $esteira->id)
                ->where('etapa_id', $etapa->id)
                ->where('destinatario_email', $chaveLimpa);

            if ($entidadeId !== null) {
                $query->where('entidade_id', $entidadeId);
            }

            $existente = $query->first();

            if (!$existente) {
                EsteiraDisparo::create([
                    'esteira_id'         => $esteira->id,
                    'etapa_id'           => $etapa->id,
                    'destinatario_email' => $chaveLimpa,
                    'destinatario_nome'  => $nome,
                    'entidade_tipo'      => $entidadeTipo ?? 'manual',
                    'entidade_id'        => $entidadeId ?? 0,
                    'status'             => 'cancelado_manual',
                    'motivo_status'      => 'Etapa cancelada manualmente por ' . (auth()->user()->name ?? 'Administrador'),
                    'enviado_em'         => now(),
                ]);
                $bloqueados++;
            } elseif ($existente->status !== 'enviado' && $existente->status !== 'cancelado_manual') {
                $existente->update([
                    'status'        => 'cancelado_manual',
                    'motivo_status' => 'Etapa cancelada manualmente por ' . (auth()->user()->name ?? 'Administrador'),
                ]);
                $bloqueados++;
            }
        }

        return $bloqueados;
    }

    /**
     * Reativa as etapas que haviam sido canceladas manualmente para este destinatário.
     */
    public static function reativarDestinatarioNaEsteira(int $esteiraId, string $email, ?int $entidadeId = null): int
    {
        $query = EsteiraDisparo::where('esteira_id', $esteiraId)
            ->where('destinatario_email', strtolower(trim($email)))
            ->where('status', 'cancelado_manual');

        if ($entidadeId !== null) {
            $query->where('entidade_id', $entidadeId);
        }

        return $query->delete();
    }
}