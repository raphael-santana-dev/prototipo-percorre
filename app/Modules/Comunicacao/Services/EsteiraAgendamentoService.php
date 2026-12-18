<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\Ciclo;
use App\Models\FormularioFase;
use App\Models\SuriMensagem;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\ComunicacaoLogEvento;
use App\Modules\Comunicacao\Domain\Models\Comunicado;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Domain\Models\EsteiraEtapa;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class EsteiraAgendamentoService
{
    public static function resolverCicloReferencia(EsteiraComunicacao $esteira, array $item): ?Ciclo
    {
        $insc = $item['inscricao'] ?? null;
        if ($insc && $insc->ciclo) {
            return $insc->ciclo;
        }

        if ($esteira->ciclo) {
            return $esteira->ciclo;
        }

        return Cache::remember('com_esteira_ciclo_ativo_ref_v1', 120, fn() =>
            Ciclo::where('status', true)->latest('id')->first()
        );
    }

    public static function resolverDataInicioFaseOuEtapa(
        EsteiraComunicacao $esteira,
        array $item,
        string $ref,
        Carbon $agora,
        bool $exigirJaLiberada = false
    ): ?Carbon {
        if (str_starts_with($ref, 'fase:')) {
            $faseId = (int) substr($ref, 5);
            if ($faseId <= 0) {
                return null;
            }
            $fase = Cache::remember("com_fase_meta_{$faseId}_v1", 120, fn() =>
                FormularioFase::select(['id', 'data_liberacao'])->find($faseId)
            );

            return ($fase && $fase->data_liberacao) ? Carbon::parse($fase->data_liberacao) : null;
        }

        if (str_starts_with($ref, 'metrica:')) {
            $partes    = explode(':', $ref, 3);
            $cicloId   = (int) ($partes[1] ?? 0);
            $metricaId = (string) ($partes[2] ?? '');

            $ciclo = $cicloId > 0
                ? Cache::remember("com_ciclo_dm_{$cicloId}_v1", 120, fn() => Ciclo::select(['id', 'datas_metricas'])->find($cicloId))
                : self::resolverCicloReferencia($esteira, $item);

            if (!$ciclo) {
                return null;
            }

            $datasMetricas = is_string($ciclo->datas_metricas)
                ? (json_decode($ciclo->datas_metricas, true) ?: [])
                : (is_array($ciclo->datas_metricas) ? $ciclo->datas_metricas : []);

            foreach ($datasMetricas as $idx => $dm) {
                if ((string) ($dm['id'] ?? $idx) === $metricaId && !empty($dm['data_inicio'])) {
                    return Carbon::parse($dm['data_inicio']);
                }
            }

            return null;
        }

        if ($exigirJaLiberada) {
            $query = FormularioFase::where('data_liberacao', '<=', $agora);

            if ($esteira->publico_alvo === 'formulario_publico' && $esteira->formulario_id) {
                $query->where('formulario_id', $esteira->formulario_id);
            } else {
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo) {
                    return null;
                }
                $query->where('ciclo_id', $ciclo->id);
            }

            $ultimaFaseLiberada = $query->orderByDesc('data_liberacao')->first(['id', 'data_liberacao']);

            return ($ultimaFaseLiberada && $ultimaFaseLiberada->data_liberacao)
                ? Carbon::parse($ultimaFaseLiberada->data_liberacao)
                : null;
        }

        return null;
    }

    /**
     * Classifica o agendamento da etapa: 'pronto', 'aguardando', 'expirado_retroativo' ou 'nao_aplicavel'.
     */
    public static function classificarAgendamentoEtapa(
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
            case 'por_evento':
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

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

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

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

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

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

            case 'inicio_periodo_matricula':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_inicio_matricula)) {
                    return 'nao_aplicavel';
                }
                $inicio = Carbon::parse($ciclo->data_inicio_matricula);
                if (!empty($ciclo->data_fim_matricula) && $agora->gt(Carbon::parse($ciclo->data_fim_matricula))) {
                    return 'expirado_retroativo';
                }

                return $venceuAntesDaCriacao($inicio)
                    ? 'expirado_retroativo'
                    : ($agora->gte($inicio) ? 'pronto' : 'aguardando');

            case 'fim_periodo_matricula':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_fim_matricula)) {
                    return 'nao_aplicavel';
                }
                $fim = Carbon::parse($ciclo->data_fim_matricula);

                return $venceuAntesDaCriacao($fim)
                    ? 'expirado_retroativo'
                    : ($agora->gte($fim) ? 'pronto' : 'aguardando');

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

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

            case 'apos_fim_ciclo':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_fim)) {
                    return 'nao_aplicavel';
                }
                $valor = max(1, (int) $etapa->atraso_valor);
                $base  = Carbon::parse($ciclo->data_fim);
                $alvo  = $unidade === 'horas' ? $base->copy()->addHours($valor) : $base->copy()->addDays($valor);

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

            case 'apos_fim_matricula':
                $ciclo = self::resolverCicloReferencia($esteira, $item);
                if (!$ciclo || empty($ciclo->data_fim_matricula)) {
                    return 'nao_aplicavel';
                }
                $valor = max(1, (int) $etapa->atraso_valor);
                $base  = Carbon::parse($ciclo->data_fim_matricula);
                $alvo  = $unidade === 'horas' ? $base->copy()->addHours($valor) : $base->copy()->addDays($valor);

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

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

                return $venceuAntesDaCriacao($alvo)
                    ? 'expirado_retroativo'
                    : ($agora->gte($alvo) ? 'pronto' : 'aguardando');

            default:
                return 'pronto';
        }
    }

    public static function avaliarAgendamentoEtapa(
        EsteiraComunicacao $esteira,
        EsteiraEtapa $etapa,
        array $item,
        Carbon $agora
    ): bool {
        return self::classificarAgendamentoEtapa($esteira, $etapa, $item, $agora) === 'pronto';
    }

    public static function formatarResumoAgendamento(EsteiraEtapa $etapa): string
    {
        $val = (int) ($etapa->atraso_valor ?? 0);
        $uni = $etapa->atraso_unidade === 'horas' ? 'h' : 'd';

        return match ($etapa->tipo_agendamento) {
            'por_evento'               => 'No gatilho do evento',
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
     * Avalia se o engajamento na etapa anterior satisfaz o filtro da etapa atual.
     */
    public static function avaliarEngajamentoAnterior(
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

        $comunicado   = null;
        $logs         = collect();
        $janelaInicio = $disparoAnterior->enviado_em
            ? $disparoAnterior->enviado_em->copy()->subMinutes(5)
            : null;

        if ($disparoAnterior->comunicado_id) {
            $comunicado = Comunicado::find($disparoAnterior->comunicado_id);
            $logs       = ComunicacaoLog::where('comunicado_id', $disparoAnterior->comunicado_id)->get();
        } else {
            $chaveLower   = strtolower(trim((string) $disparoAnterior->destinatario_email));
            $gatilhoAnt   = "esteira.{$disparoAnterior->esteira_id}.etapa.{$etapaAnterior->ordem}";
            $digitosChave = EsteiraAudienciaService::normalizarTelefoneDigitos($chaveLower);

            $dddChave    = '';
            $final8Chave = '';
            if (strlen($digitosChave) >= 10 && !filter_var($chaveLower, FILTER_VALIDATE_EMAIL)) {
                $semDdi      = (str_starts_with($digitosChave, '55') && strlen($digitosChave) >= 12) ? substr($digitosChave, 2) : $digitosChave;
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

        if (!$comunicado && $logs->isEmpty()) {
            $atende = in_array($filtro, ['nao_abriu', 'nao_clicou'], true);

            return [
                'atende' => $atende,
                'motivo' => $atende ? '' : "Sem abertura/clique registrado na Etapa #{$etapaAnterior->ordem} para o filtro '{$filtro}'.",
            ];
        }

        $logIds  = $logs->pluck('id')->filter()->values()->all();
        $eventos = collect();

        if (ComunicacaoSchemaService::temTabela('comunicacao_log_eventos') && ($comunicado || !empty($logIds))) {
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

        $abriuEmailOuLog = ($comunicado && ((int) $comunicado->aberturas_count > 0 || $comunicado->aberto_em !== null))
            || $logs->contains(fn($l) => $l->status === 'lido' || (int) $l->aberturas_count > 0 || $l->aberto_em !== null)
            || $eventos->contains(fn($ev) => in_array($ev->tipo, ['abertura', 'clique'], true));

        $leuWhatsapp = false;
        if (!$abriuEmailOuLog && ComunicacaoSchemaService::temTabela('suri_mensagens')) {
            $suriIds = ComunicacaoSchemaService::temColuna('comunicacao_logs', 'suri_message_id')
                ? $logs->pluck('suri_message_id')->filter()->values()->all()
                : [];

            if (!empty($suriIds)) {
                $leuWhatsapp = SuriMensagem::whereIn('external_id', $suriIds)
                    ->where(fn($q) => $q->where('status', 'read')->orWhereNotNull('read_at'))
                    ->exists();
            }

            if (!$leuWhatsapp && $disparoAnterior->entidade_tipo === 'inscricao' && $disparoAnterior->entidade_id) {
                $leuWhatsapp = SuriMensagem::where('inscricao_id', $disparoAnterior->entidade_id)
                    ->where('direcao', 'out')
                    ->when($janelaInicio, fn($q) => $q->where('created_at', '>=', $janelaInicio))
                    ->where(fn($q) => $q->where('status', 'read')->orWhereNotNull('read_at'))
                    ->exists();
            }
        }

        $abriu         = $abriuEmailOuLog || $leuWhatsapp;
        $eventosClique = $eventos->where('tipo', 'clique');

        if ($alvoLink !== '') {
            $clicou = $eventosClique->contains(fn($ev) => EmailTrackingService::eventoCorrespondeAoLink(
                $alvoLink,
                $ev->url_destino,
                $ev->texto_link,
                $filtroLinkTexto
            ));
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
}