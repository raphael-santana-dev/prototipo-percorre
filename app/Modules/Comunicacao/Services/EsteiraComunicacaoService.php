<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Inscricao;
use App\Models\RespostaFormulario;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Domain\Models\EsteiraEtapa;
use App\Modules\Comunicacao\Jobs\DispararAutomacaoJob;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EsteiraComunicacaoService
{
    /**
     * Dispara a 1ª etapa de todas as esteiras ativas vinculadas a um gatilho de evento do sistema.
     * As etapas seguintes (2..N) passam a ser acompanhadas automaticamente pelo agendador.
     */
    public static function dispararPorEvento(
        string $eventoGatilho,
        $destinatario,
        array $dadosExtras = [],
        bool $forcarReenvio = false
    ): int {
        if (!ComunicacaoSchemaService::temColuna('comunicacao_esteiras', 'evento_gatilho')) {
            return 0;
        }

        $esteiras = EsteiraComunicacao::with(['etapas.template', 'ciclo', 'formulario'])
            ->where('status', true)
            ->where('evento_gatilho', $eventoGatilho)
            ->get();

        if ($esteiras->isEmpty()) {
            return 0;
        }

        $item = EsteiraAudienciaService::montarItemParaEvento($destinatario, $dadosExtras);
        if (!$item) {
            return 0;
        }

        if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
            return 0;
        }

        $totalEnviados = 0;
        foreach ($esteiras as $esteira) {
            $totalEnviados += self::dispararEsteiraPorEvento(
                esteira: $esteira,
                destinatario: $destinatario,
                dadosExtras: $dadosExtras,
                forcarReenvio: $forcarReenvio,
                itemPreMontado: $item
            );
        }

        return $totalEnviados;
    }

    /**
     * Dispara a 1ª etapa de uma esteira específica vinculada a um evento (evita reconsultar
     * todas as esteiras em loops de gatilhos temporais com diferentes parametro_dias).
     */
    public static function dispararEsteiraPorEvento(
        EsteiraComunicacao $esteira,
        $destinatario,
        array $dadosExtras = [],
        bool $forcarReenvio = false,
        ?array $itemPreMontado = null,
        ?array $jaProcessadosSet = null
    ): int {
        $item = $itemPreMontado ?? EsteiraAudienciaService::montarItemParaEvento($destinatario, $dadosExtras);
        if (!$item) {
            return 0;
        }

        if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
            return 0;
        }

        $primeiraEtapa = $esteira->etapas->sortBy('ordem')->first();
        if (!$primeiraEtapa || !$primeiraEtapa->template) {
            return 0;
        }

        // Respeita escopo de ciclo / formulário quando configurado na esteira
        if ($esteira->ciclo_id && !empty($item['ciclo_id']) && (int) $item['ciclo_id'] !== (int) $esteira->ciclo_id) {
            return 0;
        }
        if ($esteira->formulario_id && !empty($item['formulario_id']) && (int) $item['formulario_id'] !== (int) $esteira->formulario_id) {
            return 0;
        }

        $canalEtapa = $primeiraEtapa->canal_disparo ?: ($primeiraEtapa->template->canal ?? 'email');
        if (!EsteiraAudienciaService::contatoCompativelComCanalEtapa($item, $canalEtapa)) {
            return 0;
        }

        $chaveDestinatario = EsteiraAudienciaService::resolverChaveDestinatario($item);
        if ($chaveDestinatario === '') {
            return 0;
        }

        $entidadeId  = (int) ($item['entidade_id'] ?? 0);
        $condEsteira = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $ignorarSpam = $forcarReenvio || (bool) ($condEsteira['ignorar_antispam'] ?? false);

        if (!$ignorarSpam) {
            $chaveLookup = $chaveDestinatario . '|' . $entidadeId;
            if ($jaProcessadosSet !== null) {
                if (isset($jaProcessadosSet[$chaveLookup])) {
                    return 0;
                }
            } else {
                $jaProcessado = EsteiraDisparo::where('esteira_id', $esteira->id)
                    ->where('etapa_id', $primeiraEtapa->id)
                    ->where('destinatario_email', $chaveDestinatario)
                    ->where('entidade_id', $entidadeId)
                    ->exists();

                if ($jaProcessado) {
                    return 0;
                }
            }
        }

        if (EsteiraAudienciaService::atingiuCondicaoSaida($esteira, $item)) {
            return 0;
        }

        if (!EsteiraAudienciaService::atendeCondicoes($esteira, $primeiraEtapa, $item)) {
            return 0;
        }

        $agora    = now();
        $delayAte = null;
        if ($esteira->apenas_horario_comercial && ($agora->hour < 8 || $agora->hour >= 20)) {
            $delayAte = $agora->hour >= 20
                ? $agora->copy()->addDay()->setTime(8, 0)
                : $agora->copy()->setTime(8, 0);
        }

        self::executarDisparoEtapa(
            esteira: $esteira,
            etapa: $primeiraEtapa,
            item: $item,
            chaveDestinatario: $chaveDestinatario,
            entidadeId: $entidadeId,
            forcarReenvio: $ignorarSpam,
            extrasAdicionais: $dadosExtras,
            delayAte: $delayAte
        );

        return 1;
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
     * Processa uma esteira específica em ordem de etapas com pré-carregamento em lote dos disparos (zero N+1).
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

        $porEvento = $esteira->isPorEvento() && !$ignorarGatilhoPrimeiraEtapa;

        // Esteira disparada por evento com apenas 1 etapa não precisa de varredura no cron
        if ($porEvento && $etapas->count() <= 1) {
            return 0;
        }

        $universo = $porEvento
            ? EsteiraAudienciaService::obterUniversoParticipantesAtivos($esteira)
            : EsteiraAudienciaService::obterUniversoBase($esteira);

        if ($universo->isEmpty()) {
            return 0;
        }

        // Pré-carrega TODOS os disparos existentes desta esteira em 1 única query
        $disparosExistentesMap = [];
        foreach (
            EsteiraDisparo::where('esteira_id', $esteira->id)
                ->get(['id', 'esteira_id', 'etapa_id', 'destinatario_email', 'entidade_tipo', 'entidade_id', 'comunicado_id', 'status', 'enviado_em']) as $disp
        ) {
            $kDest = strtolower(trim((string) $disp->destinatario_email)) . '|' . (int) $disp->entidade_id;
            $disparosExistentesMap[(int) $disp->etapa_id][$kDest] = $disp;
        }

        $condEsteira          = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $forcarReenvioEfetivo = $ignorarAntiSpam || (bool) ($condEsteira['ignorar_antispam'] ?? false);
        $etapaAnterior        = null;

        foreach ($etapas as $idx => $etapa) {
            $ehPrimeiraEtapa   = ($idx === 0);
            $pularGatilhoEtapa = $ehPrimeiraEtapa && $ignorarGatilhoPrimeiraEtapa;

            // Em esteiras por evento no cron normal, a 1ª etapa só dispara pelo evento em tempo real
            if ($porEvento && $ehPrimeiraEtapa) {
                $etapaAnterior = $etapa;
                continue;
            }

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

                if (!EsteiraAudienciaService::contatoCompativelComCanalEtapa($item, $canalEtapa)) {
                    continue;
                }

                $chaveDestinatario = EsteiraAudienciaService::resolverChaveDestinatario($item);
                if ($chaveDestinatario === '') {
                    continue;
                }

                $entidadeId = (int) ($item['entidade_id'] ?? 0);
                $kDest      = $chaveDestinatario . '|' . $entidadeId;

                // 1. Já processado nesta etapa (lookup O(1) em memória)
                if (isset($disparosExistentesMap[(int) $etapa->id][$kDest])) {
                    continue;
                }

                // 1.1. Agendamento da etapa
                if ($pularGatilhoEtapa) {
                    if ($etapa->tipo_agendamento === 'inscricao_incompleta' && (int) ($item['etapa_atual'] ?? 1) >= 99) {
                        continue;
                    }
                } elseif (!EsteiraAgendamentoService::avaliarAgendamentoEtapa($esteira, $etapa, $item, $agora)) {
                    continue;
                }

                // 2. Dependência da etapa anterior (lookup O(1) em memória)
                if (!$ehPrimeiraEtapa && $etapaAnterior) {
                    $disparoAnterior = $disparosExistentesMap[(int) $etapaAnterior->id][$kDest] ?? null;

                    if (!$disparoAnterior || $disparoAnterior->status !== 'enviado' || !$disparoAnterior->enviado_em) {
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

                    $avaliacaoEng = EsteiraAgendamentoService::avaliarEngajamentoAnterior($etapa, $etapaAnterior, $disparoAnterior);
                    if (!$avaliacaoEng['atende']) {
                        $novoDisp = EsteiraDisparo::create([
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
                        $disparosExistentesMap[(int) $etapa->id][$kDest] = $novoDisp;
                        continue;
                    }
                }

                // 3. Condição de saída
                if (EsteiraAudienciaService::atingiuCondicaoSaida($esteira, $item)) {
                    $novoDisp = EsteiraDisparo::create([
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
                    $disparosExistentesMap[(int) $etapa->id][$kDest] = $novoDisp;
                    continue;
                }

                // 4. Condições da Esteira e Etapa
                if ($ehPrimeiraEtapa || $esteira->revalidar_condicoes_no_envio) {
                    if (!EsteiraAudienciaService::atendeCondicoes($esteira, $etapa, $item)) {
                        if (!$ehPrimeiraEtapa) {
                            $novoDisp = EsteiraDisparo::create([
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
                            $disparosExistentesMap[(int) $etapa->id][$kDest] = $novoDisp;
                        }
                        continue;
                    }
                }

                // 5. Executa o disparo e atualiza o mapa em memória
                $dispCriado = self::executarDisparoEtapa(
                    $esteira,
                    $etapa,
                    $item,
                    $chaveDestinatario,
                    $entidadeId,
                    $forcarReenvioEfetivo
                );
                $disparosExistentesMap[(int) $etapa->id][$kDest] = $dispCriado;
                $totalEnviados++;
            }

            $etapaAnterior = $etapa;
        }

        return $totalEnviados;
    }

    /**
     * Reinicia uma esteira para a 1ª etapa: cancela jobs pendentes dessa esteira, limpa esteira_disparos,
     * grava as preferências de anti-spam/retroatividade e opcionalmente já dispara a 1ª etapa.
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
            if (ComunicacaoSchemaService::temTabela('jobs')) {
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

    public static function contarPublicoElegivel(EsteiraComunicacao $esteira): int
    {
        return EsteiraAudienciaService::contarPublicoElegivel($esteira);
    }

    public static function obterUniversoBase(EsteiraComunicacao $esteira): Collection
    {
        return EsteiraAudienciaService::obterUniversoBase($esteira);
    }

    public static function formatarResumoAgendamento(EsteiraEtapa $etapa): string
    {
        return EsteiraAgendamentoService::formatarResumoAgendamento($etapa);
    }

    public static function atingiuCondicaoSaida(EsteiraComunicacao $esteira, array $item): bool
    {
        return EsteiraAudienciaService::atingiuCondicaoSaida($esteira, $item);
    }

    public static function atendeCondicoes(EsteiraComunicacao $esteira, ?EsteiraEtapa $etapa, array $item): bool
    {
        return EsteiraAudienciaService::atendeCondicoes($esteira, $etapa, $item);
    }

    /**
     * Simula a elegibilidade da 1ª etapa para o painel de preview no EsteiraForm.
     */
    public static function simularElegibilidadePrimeiraEtapa(EsteiraComunicacao $esteira): array
    {
        $agora                = now();
        $foraHorarioComercial = (bool) $esteira->apenas_horario_comercial && ($agora->hour < 8 || $agora->hour >= 20);

        $etapas = $esteira->relationLoaded('etapas')
            ? $esteira->etapas->sortBy('ordem')->values()
            : ($esteira->exists ? $esteira->etapas()->with('template')->orderBy('ordem')->get() : collect());

        $primeiraEtapa = $etapas->first();

        $resumo = [
            'total_elegiveis'        => 0,
            'recebem_agora'          => 0,
            'aguardando_prazo'       => 0,
            'fora_prazo_retroativo'  => 0,
            'ja_processados'         => 0,
            'fora_horario_comercial' => $foraHorarioComercial,
        ];

        // Se for esteira disparada por evento, exibe elegíveis atuais sem simular disparo retroativo na 1ª etapa
        if ($esteira->isPorEvento()) {
            $resumo['total_elegiveis']  = self::contarPublicoElegivel($esteira);
            $resumo['aguardando_prazo'] = $resumo['total_elegiveis'];

            return $resumo;
        }

        $universo         = EsteiraAudienciaService::obterUniversoBase($esteira);
        $jaProcessadosMap = [];

        if ($esteira->exists && $primeiraEtapa && !empty($primeiraEtapa->id)) {
            $registros = EsteiraDisparo::where('esteira_id', $esteira->id)
                ->where('etapa_id', $primeiraEtapa->id)
                ->get(['destinatario_email', 'entidade_id']);

            foreach ($registros as $reg) {
                $jaProcessadosMap[strtolower(trim((string) $reg->destinatario_email)) . '|' . (int) $reg->entidade_id] = true;
            }
        }

        $canalPrimeiraEtapa = $primeiraEtapa
            ? ($primeiraEtapa->canal_disparo ?: ($primeiraEtapa->template->canal ?? 'email'))
            : 'email';

        foreach ($universo as $item) {
            if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
                continue;
            }

            if (EsteiraAudienciaService::atingiuCondicaoSaida($esteira, $item) || !EsteiraAudienciaService::atendeCondicoes($esteira, $primeiraEtapa, $item)) {
                continue;
            }

            $resumo['total_elegiveis']++;

            if (!$primeiraEtapa || !EsteiraAudienciaService::contatoCompativelComCanalEtapa($item, $canalPrimeiraEtapa)) {
                continue;
            }

            $chaveDest  = EsteiraAudienciaService::resolverChaveDestinatario($item);
            $entidadeId = (int) ($item['entidade_id'] ?? 0);

            if ($chaveDest === '') {
                continue;
            }

            if (isset($jaProcessadosMap[$chaveDest . '|' . $entidadeId])) {
                $resumo['ja_processados']++;
                continue;
            }

            $estado = EsteiraAgendamentoService::classificarAgendamentoEtapa($esteira, $primeiraEtapa, $item, $agora);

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
     * Calcula o progresso de várias esteiras em LOTE (1 query SQL em comunicacao_esteira_disparos)
     * para uso no EsteiraManager e ComunicacaoDashboard sem N+1.
     *
     * @return array<int, array>
     */
    public static function obterResumoProgressoEmLote(Collection $esteiras): array
    {
        if ($esteiras->isEmpty()) {
            return [];
        }

        $ids = $esteiras->pluck('id')->map(fn($v) => (int) $v)->all();

        $rows = DB::table('comunicacao_esteira_disparos')
            ->whereIn('esteira_id', $ids)
            ->selectRaw("esteira_id, etapa_id, COUNT(*) AS total, COUNT(*) FILTER (WHERE status = 'enviado') AS enviados")
            ->groupBy('esteira_id', 'etapa_id')
            ->get();

        $mapaPorEsteira = [];
        foreach ($rows as $row) {
            $mapaPorEsteira[(int) $row->esteira_id][(int) $row->etapa_id] = [
                'total'    => (int) $row->total,
                'enviados' => (int) $row->enviados,
            ];
        }

        $resultado = [];
        foreach ($esteiras as $esteira) {
            $resultado[(int) $esteira->id] = self::montarResumoProgresso(
                $esteira,
                $mapaPorEsteira[(int) $esteira->id] ?? [],
                calcularElegiveis: false
            );
        }

        return $resultado;
    }

    public static function obterResumoProgressoEsteira(EsteiraComunicacao $esteira): array
    {
        $rows = DB::table('comunicacao_esteira_disparos')
            ->where('esteira_id', $esteira->id)
            ->selectRaw("etapa_id, COUNT(*) AS total, COUNT(*) FILTER (WHERE status = 'enviado') AS enviados")
            ->groupBy('etapa_id')
            ->get();

        $porEtapa = [];
        foreach ($rows as $row) {
            $porEtapa[(int) $row->etapa_id] = [
                'total'    => (int) $row->total,
                'enviados' => (int) $row->enviados,
            ];
        }

        return self::montarResumoProgresso($esteira, $porEtapa, calcularElegiveis: true);
    }

    private static function montarResumoProgresso(EsteiraComunicacao $esteira, array $porEtapa, bool $calcularElegiveis): array
    {
        $etapas      = $esteira->etapas->sortBy('ordem')->values();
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

        $totalProcessadosGeral = array_sum(array_column($porEtapa, 'total'));

        if ($esteira->isPorEvento()) {
            $rotuloGatilho = CatalogoGatilhosService::obterLabel($esteira->evento_gatilho);

            return [
                'estado'  => 'por_evento',
                'label'   => "Gatilho ({$totalEtapas} " . ($totalEtapas === 1 ? 'etapa' : 'etapas') . ')',
                'detalhe' => $rotuloGatilho,
                'cor'     => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800',
                'icone'   => 'ph-lightning',
            ];
        }

        $ultimaEtapa            = $etapas->last();
        $processadosUltimaEtapa = (int) ($porEtapa[(int) $ultimaEtapa->id]['total'] ?? 0);
        $ultimaDataFixaPassou   = $ultimaEtapa->tipo_agendamento === 'data_fixa'
            && $ultimaEtapa->data_disparo
            && now()->gt($ultimaEtapa->data_disparo);

        $elegiveisAtuais = $calcularElegiveis ? self::contarPublicoElegivel($esteira) : null;

        if ($processadosUltimaEtapa > 0 && ($ultimaDataFixaPassou || ($elegiveisAtuais !== null && $processadosUltimaEtapa >= $elegiveisAtuais))) {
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
            $procEtapa = (int) ($porEtapa[(int) $et->id]['total'] ?? 0);
            if ($procEtapa === 0 || ($elegiveisAtuais !== null && $elegiveisAtuais > 0 && $procEtapa < $elegiveisAtuais)) {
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

    private static function executarDisparoEtapa(
        EsteiraComunicacao $esteira,
        EsteiraEtapa $etapa,
        array $item,
        string $chaveDestinatario,
        int $entidadeId,
        bool $forcarReenvio = false,
        array $extrasAdicionais = [],
        ?Carbon $delayAte = null
    ): EsteiraDisparo {
        $inscricao         = $item['inscricao'] ?? null;
        $emailValido       = EsteiraAudienciaService::normalizarEmail($item['email'] ?? null);
        $telefoneLimpo     = EsteiraAudienciaService::normalizarTelefoneDigitos($item['telefone'] ?? ($inscricao?->celular ?? null));
        $condEsteira       = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $deveForcarReenvio = $forcarReenvio || (bool) ($condEsteira['ignorar_antispam'] ?? false);

        $contextoEnvio = array_merge($item['dados_dinamicos'] ?? [], $extrasAdicionais, [
            'nome'               => $extrasAdicionais['nome'] ?? ($item['nome'] ?? 'Candidato'),
            'primeiro_nome'      => explode(' ', trim((string) ($extrasAdicionais['nome'] ?? ($item['nome'] ?? 'Candidato'))))[0],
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

        if ($etapa->tipo_acao === 'criar_aluno_enviar_email' && $inscricao) {
            $credenciais   = CanalDisparoService::garantirAcessoEstudante($inscricao);
            $contextoEnvio = array_merge($contextoEnvio, $credenciais);
        }

        $disparo = EsteiraDisparo::create([
            'esteira_id'         => $esteira->id,
            'etapa_id'           => $etapa->id,
            'destinatario_email' => $chaveDestinatario,
            'destinatario_nome'  => $item['nome'] ?? null,
            'entidade_tipo'      => $item['entidade_tipo'],
            'entidade_id'        => $entidadeId,
            'status'             => 'enviado',
            'motivo_status'      => "Etapa #{$etapa->ordem} ({$etapa->nome}) enviada com sucesso.",
            'enviado_em'         => $delayAte ?: now(),
        ]);

        $contextoEnvio['esteira_disparo_id'] = $disparo->id;

        $eventoGatilho = "esteira.{$esteira->id}.etapa.{$etapa->ordem}";
        $canalEtapa    = $etapa->canal_disparo ?? ($etapa->template->canal ?? 'email');

        $pendingDispatch = DispararAutomacaoJob::dispatch(
            $etapa->template,
            $emailValido,
            $inscricao,
            $contextoEnvio,
            $eventoGatilho,
            $canalEtapa,
            $deveForcarReenvio
        );

        if ($delayAte) {
            $pendingDispatch->delay($delayAte);
        }

        return $disparo;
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
                    : (json_decode((string) ($inscricao->dados_dinamicos ?? '{}'), true) ?: []);
            }
        } elseif ($disparo->entidade_tipo === 'resposta_formulario' && $disparo->entidade_id) {
            $resp = RespostaFormulario::find($disparo->entidade_id);
            if ($resp) {
                $dadosDinamicos = is_array($resp->respostas)
                    ? $resp->respostas
                    : (json_decode((string) ($resp->respostas ?? '{}'), true) ?: []);
            }
        } elseif ($disparo->entidade_tipo === 'student' && $disparo->entidade_id) {
            $inscricao = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo'])
                ->where('student_id', $disparo->entidade_id)
                ->latest('id')
                ->first();
        }

        $destSalvo     = trim((string) $disparo->destinatario_email);
        $emailValido   = EsteiraAudienciaService::normalizarEmail($destSalvo);
        $telefoneLimpo = EsteiraAudienciaService::normalizarTelefoneDigitos($inscricao?->celular ?? null);

        if ($telefoneLimpo === '' && !empty($dadosDinamicos)) {
            $telefoneLimpo = EsteiraAudienciaService::extrairTelefoneDeRespostas($dadosDinamicos);
        }
        if ($telefoneLimpo === '' && $emailValido === '') {
            $digitosDest = EsteiraAudienciaService::normalizarTelefoneDigitos($destSalvo);
            if (strlen($digitosDest) >= 10) {
                $telefoneLimpo = $digitosDest;
            }
        }

        $nome          = $disparo->destinatario_nome ?: ($inscricao->nome ?? 'Candidato');
        $contextoEnvio = array_merge($dadosDinamicos, [
            'nome'               => $nome,
            'primeiro_nome'      => explode(' ', trim((string) $nome))[0],
            'nome_esteira'       => $esteira->nome,
            'nome_etapa'         => $etapa->nome,
            'titulo_formulario'  => $esteira->formulario->titulo ?? '',
            'url_formulario'     => $esteira->formulario ? url('/f/' . $esteira->formulario->slug) : url('/'),
            'esteira_disparo_id' => $disparo->id,
            'variaveis_mapeadas' => $etapa->condicoes_etapa['variaveis_map'] ?? [],
        ]);

        if ($telefoneLimpo !== '') {
            $contextoEnvio['celular']  = $telefoneLimpo;
            $contextoEnvio['telefone'] = $telefoneLimpo;
        }

        if ($etapa->tipo_acao === 'criar_aluno_enviar_email' && $inscricao) {
            $contextoEnvio = array_merge($contextoEnvio, CanalDisparoService::garantirAcessoEstudante($inscricao));
        }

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