<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\CampoFormulario;
use App\Models\Inscricao;
use App\Models\RespostaFormulario;
use App\Models\User;
use App\Modules\Comunicacao\Domain\Models\EsteiraComunicacao;
use App\Modules\Comunicacao\Domain\Models\EsteiraDisparo;
use App\Modules\Comunicacao\Domain\Models\EsteiraEtapa;
use App\Modules\Student\Domain\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class EsteiraAudienciaService
{
    public static function normalizarEmail(?string $email): string
    {
        return CanalDisparoService::normalizarEmail($email);
    }

    public static function normalizarTelefoneDigitos(?string $telefone): string
    {
        return preg_replace('/\D/', '', (string) $telefone) ?: '';
    }

    public static function obterCanaisDaEsteira(EsteiraComunicacao $esteira): array
    {
        $etapas = $esteira->relationLoaded('etapas')
            ? $esteira->etapas
            : ($esteira->exists ? $esteira->etapas()->with('template:id,canal')->get() : collect());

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

    public static function contatoCompativelComCanalEtapa(array $item, string $canalEtapa): bool
    {
        $emailValido    = self::normalizarEmail($item['email'] ?? null) !== '';
        $telefoneLimpo  = self::normalizarTelefoneDigitos($item['telefone'] ?? ($item['inscricao']?->celular ?? null));
        $telefoneValido = strlen($telefoneLimpo) >= 10;

        return match ($canalEtapa) {
            'whatsapp' => $telefoneValido,
            'ambos'    => $emailValido || $telefoneValido,
            default    => $emailValido,
        };
    }

    public static function resolverChaveDestinatario(array $item): string
    {
        $emailValido = self::normalizarEmail($item['email'] ?? null);
        if ($emailValido !== '') {
            return $emailValido;
        }

        $telefoneLimpo = self::normalizarTelefoneDigitos($item['telefone'] ?? ($item['inscricao']?->celular ?? null));

        return strlen($telefoneLimpo) >= 10 ? $telefoneLimpo : '';
    }

    public static function extrairTelefoneDeRespostas(array $dadosResp, array $camposTelefone = []): string
    {
        $chavesPadrao = ['_telefone_coletado', 'celular', 'whatsapp', 'telefone', 'fone', 'phone'];

        foreach (array_unique(array_merge($chavesPadrao, $camposTelefone)) as $chave) {
            if (!empty($dadosResp[$chave]) && !is_array($dadosResp[$chave])) {
                $digitos = self::normalizarTelefoneDigitos((string) $dadosResp[$chave]);
                if (strlen($digitos) >= 10) {
                    return $digitos;
                }
            }
        }

        foreach ($dadosResp as $k => $v) {
            if (is_scalar($v) && preg_match('/(cel|tel|whats|fone|phone)/i', (string) $k)) {
                $digitos = self::normalizarTelefoneDigitos((string) $v);
                if (strlen($digitos) >= 10) {
                    return $digitos;
                }
            }
        }

        return '';
    }

    /**
     * Converte o destinatário de um evento em tempo real (AutomacaoService::disparar)
     * para o formato padronizado de item de esteira.
     */
    public static function montarItemParaEvento($destinatario, array $dadosExtras = []): ?array
    {
        $inscricao = null;
        if ($destinatario instanceof Inscricao) {
            $inscricao = $destinatario;
        } elseif (($dadosExtras['inscricao'] ?? null) instanceof Inscricao) {
            $inscricao = $dadosExtras['inscricao'];
        }

        if ($inscricao) {
            $inscricao->loadMissing(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao']);

            return self::formatarItemInscricao($inscricao);
        }

        if ($destinatario instanceof RespostaFormulario) {
            $dadosResp = is_array($destinatario->respostas)
                ? $destinatario->respostas
                : (json_decode((string) ($destinatario->respostas ?? '{}'), true) ?: []);

            $email    = self::normalizarEmail($dadosExtras['email'] ?? ($dadosResp['_email_coletado'] ?? null));
            $telefone = self::extrairTelefoneDeRespostas($dadosResp);
            if ($telefone === '' && !empty($dadosExtras['celular'] ?? $dadosExtras['telefone'] ?? null)) {
                $telefone = self::normalizarTelefoneDigitos((string) ($dadosExtras['celular'] ?? $dadosExtras['telefone']));
            }

            return [
                'entidade_tipo'         => 'resposta_formulario',
                'entidade_id'           => (int) $destinatario->id,
                'formulario_id'         => (int) ($destinatario->formulario_id ?? 0),
                'email'                 => $email,
                'telefone'              => $telefone,
                'nome'                  => $dadosExtras['nome'] ?? ($dadosResp['nome'] ?? $dadosResp['nome_completo'] ?? 'Participante'),
                'inscricao'             => null,
                'data_referencia'       => $destinatario->created_at ?? now(),
                'data_ultima_atividade' => $destinatario->updated_at ?? $destinatario->created_at ?? now(),
                'etapa_atual'           => (int) ($destinatario->etapa_parada ?: 1),
                'dados_dinamicos'       => $dadosResp,
                'titulo_formulario'     => $dadosExtras['titulo_formulario'] ?? ($destinatario->formulario?->titulo ?? 'Formulário'),
                'url_formulario'        => $dadosExtras['url_formulario'] ?? ($destinatario->formulario ? url('/f/' . $destinatario->formulario->slug) : url('/')),
            ];
        }

        if ($destinatario instanceof Student) {
            $inscVinculada = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                ->where('student_id', $destinatario->id)
                ->latest('id')
                ->first();

            return [
                'entidade_tipo'   => 'student',
                'entidade_id'     => (int) $destinatario->id,
                'email'           => self::normalizarEmail($destinatario->email ?? $inscVinculada?->email),
                'telefone'        => self::normalizarTelefoneDigitos($destinatario->celular ?? $destinatario->telefone ?? $inscVinculada?->celular),
                'nome'            => (string) ($destinatario->name ?? 'Estudante'),
                'inscricao'       => $inscVinculada,
                'unidade_id'      => (string) ($destinatario->unidade_id ?? ''),
                'dados_dinamicos' => [],
            ];
        }

        if ($destinatario instanceof User) {
            return [
                'entidade_tipo'   => 'user',
                'entidade_id'     => (int) $destinatario->id,
                'email'           => self::normalizarEmail($destinatario->email),
                'telefone'        => self::normalizarTelefoneDigitos($destinatario->celular ?? $destinatario->telefone ?? null),
                'nome'            => (string) ($destinatario->name ?? 'Usuário'),
                'inscricao'       => null,
                'dados_dinamicos' => [],
            ];
        }

        $emailRaw = is_string($destinatario)
            ? $destinatario
            : (string) ($destinatario->email ?? ($dadosExtras['email'] ?? ''));

        $emailLimpo = self::normalizarEmail($emailRaw);
        $telLimpo   = self::normalizarTelefoneDigitos((string) ($dadosExtras['celular'] ?? $dadosExtras['telefone'] ?? ($emailLimpo === '' ? $emailRaw : '')));

        if ($emailLimpo === '' && strlen($telLimpo) < 10) {
            return null;
        }

        return [
            'entidade_tipo'   => 'evento',
            'entidade_id'     => (int) ($dadosExtras['entidade_id'] ?? 0),
            'email'           => $emailLimpo,
            'telefone'        => $telLimpo,
            'nome'            => (string) ($dadosExtras['nome'] ?? ($emailLimpo !== '' ? explode('@', $emailLimpo)[0] : $telLimpo)),
            'inscricao'       => null,
            'dados_dinamicos' => [],
        ];
    }

    public static function formatarItemInscricao(Inscricao $insc): array
    {
        return [
            'entidade_tipo'         => 'inscricao',
            'entidade_id'           => (int) $insc->id,
            'ciclo_id'              => (int) ($insc->ciclo_id ?? 0),
            'email'                 => self::normalizarEmail($insc->email),
            'telefone'              => self::normalizarTelefoneDigitos($insc->celular),
            'nome'                  => $insc->nome,
            'inscricao'             => $insc,
            'data_referencia'       => $insc->data_inscricao ? Carbon::parse($insc->data_inscricao) : $insc->created_at,
            'data_ultima_atividade' => $insc->updated_at ?? $insc->created_at,
            'status_id'             => (string) $insc->status_inscricao_id,
            'unidade_id'            => (string) $insc->unidade_id,
            'curso_id'              => (string) $insc->curso_id,
            'turno_id'              => (string) $insc->turno_id,
            'etapa_atual'           => (int) $insc->etapa_atual,
            'dados_dinamicos'       => is_array($insc->dados_dinamicos)
                ? $insc->dados_dinamicos
                : (json_decode((string) ($insc->dados_dinamicos ?? '{}'), true) ?: []),
        ];
    }

    /**
     * Para esteiras disparadas por evento, reconstrói o universo apenas dos participantes
     * que já receberam a 1ª etapa (evita escanear a tabela inteira para avançar etapas 2..N).
     */
    public static function obterUniversoParticipantesAtivos(EsteiraComunicacao $esteira): Collection
    {
        $primeiraEtapa = $esteira->etapas->sortBy('ordem')->first();
        if (!$primeiraEtapa) {
            return collect();
        }

        $disparosIniciais = EsteiraDisparo::where('esteira_id', $esteira->id)
            ->where('etapa_id', $primeiraEtapa->id)
            ->where('status', 'enviado')
            ->get(['entidade_tipo', 'entidade_id', 'destinatario_email', 'destinatario_nome']);

        if ($disparosIniciais->isEmpty()) {
            return collect();
        }

        $inscIds = $disparosIniciais->where('entidade_tipo', 'inscricao')->pluck('entidade_id')->filter()->unique()->values()->all();
        $respIds = $disparosIniciais->where('entidade_tipo', 'resposta_formulario')->pluck('entidade_id')->filter()->unique()->values()->all();
        $stIds   = $disparosIniciais->where('entidade_tipo', 'student')->pluck('entidade_id')->filter()->unique()->values()->all();
        $userIds = $disparosIniciais->where('entidade_tipo', 'user')->pluck('entidade_id')->filter()->unique()->values()->all();

        $inscMap = !empty($inscIds)
            ? Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                ->whereIn('id', $inscIds)
                ->get()
                ->keyBy('id')
            : collect();

        $respMap = !empty($respIds)
            ? RespostaFormulario::with('formulario:id,titulo,slug')
                ->whereIn('id', $respIds)
                ->get()
                ->keyBy('id')
            : collect();

        $stMap = !empty($stIds)
            ? Student::whereIn('id', $stIds)->get()->keyBy('id')
            : collect();

        $stInscMap = !empty($stIds)
            ? Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                ->whereIn('student_id', $stIds)
                ->orderByDesc('id')
                ->get()
                ->unique('student_id')
                ->keyBy('student_id')
            : collect();

        $userMap = !empty($userIds)
            ? User::whereIn('id', $userIds)->get()->keyBy('id')
            : collect();

        $resultado = collect();
        $vistos    = [];

        foreach ($disparosIniciais as $disp) {
            $chaveUnica = "{$disp->entidade_tipo}|{$disp->entidade_id}|{$disp->destinatario_email}";
            if (isset($vistos[$chaveUnica])) {
                continue;
            }
            $vistos[$chaveUnica] = true;

            if ($disp->entidade_tipo === 'inscricao' && $inscMap->has($disp->entidade_id)) {
                $resultado->push(self::formatarItemInscricao($inscMap->get($disp->entidade_id)));
                continue;
            }

            if ($disp->entidade_tipo === 'resposta_formulario' && $respMap->has($disp->entidade_id)) {
                $item = self::montarItemParaEvento($respMap->get($disp->entidade_id));
                if ($item) {
                    $resultado->push($item);
                }
                continue;
            }

            if ($disp->entidade_tipo === 'student' && $stMap->has($disp->entidade_id)) {
                $st            = $stMap->get($disp->entidade_id);
                $inscVinculada = $stInscMap->get($st->id);
                $resultado->push([
                    'entidade_tipo'   => 'student',
                    'entidade_id'     => (int) $st->id,
                    'email'           => self::normalizarEmail($st->email ?? $inscVinculada?->email),
                    'telefone'        => self::normalizarTelefoneDigitos($st->celular ?? $st->telefone ?? $inscVinculada?->celular),
                    'nome'            => $st->name,
                    'inscricao'       => $inscVinculada,
                    'unidade_id'      => (string) $st->unidade_id,
                    'dados_dinamicos' => [],
                ]);
                continue;
            }

            if ($disp->entidade_tipo === 'user' && $userMap->has($disp->entidade_id)) {
                $u = $userMap->get($disp->entidade_id);
                $resultado->push([
                    'entidade_tipo'   => 'user',
                    'entidade_id'     => (int) $u->id,
                    'email'           => self::normalizarEmail($u->email),
                    'telefone'        => self::normalizarTelefoneDigitos($u->celular ?? $u->telefone ?? null),
                    'nome'            => $u->name,
                    'inscricao'       => null,
                    'dados_dinamicos' => [],
                ]);
                continue;
            }

            $emailLimpo = self::normalizarEmail($disp->destinatario_email);
            $telLimpo   = $emailLimpo === '' ? self::normalizarTelefoneDigitos($disp->destinatario_email) : '';
            $resultado->push([
                'entidade_tipo'   => $disp->entidade_tipo ?: 'manual',
                'entidade_id'     => (int) $disp->entidade_id,
                'email'           => $emailLimpo,
                'telefone'        => $telLimpo,
                'nome'            => $disp->destinatario_nome ?: ($emailLimpo ?: $telLimpo),
                'inscricao'       => null,
                'dados_dinamicos' => [],
            ]);
        }

        return $resultado;
    }

    /**
     * Levanta a base completa de possíveis destinatários (sem N+1).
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

            if (ComunicacaoSchemaService::temColuna('inscricoes', 'legado')) {
                $query->where(function ($q) {
                    $q->where('legado', false)->orWhereNull('legado');
                });
            }

            self::aplicarFiltroContatoSql($query, $usaEmail, $usaWpp, 'email', 'celular');

            if ($esteira->ciclo_id) {
                $query->where('ciclo_id', $esteira->ciclo_id);
            }
            if (!empty($condicoes['ids_especificos'])) {
                $query->whereIn('id', (array) $condicoes['ids_especificos']);
            }
            if (!empty($condicoes['status_ids'])) {
                $query->whereIn('status_inscricao_id', array_map('intval', (array) $condicoes['status_ids']));
            }
            if (!empty($condicoes['unidades_ids'])) {
                $query->whereIn('unidade_id', array_map('intval', (array) $condicoes['unidades_ids']));
            }

            $progresso = $condicoes['progresso_preenchimento'] ?? 'todos';
            if ($progresso === 'incompleto') {
                $query->where('etapa_atual', '<', 99);
            } elseif ($progresso === 'finalizado') {
                $query->where('etapa_atual', 99);
            }

            foreach ($query->get() as $insc) {
                $emailLimpo    = self::normalizarEmail($insc->email);
                $telefoneLimpo = self::normalizarTelefoneDigitos($insc->celular);

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $resultado->push(self::formatarItemInscricao($insc));
            }
        } elseif ($esteira->publico_alvo === 'formulario_publico' && $esteira->formulario_id) {
            $formulario      = $esteira->formulario;
            $totalEtapasForm = max(1, (int) (CampoFormulario::where('formulario_id', $esteira->formulario_id)->where('tipo', '!=', 'config')->max('etapa') ?? 1));
            $camposEmail     = CampoFormulario::where('formulario_id', $esteira->formulario_id)->where('subtipo', 'email')->pluck('name')->all();
            $camposTelefone  = CampoFormulario::where('formulario_id', $esteira->formulario_id)
                ->where(function ($q) {
                    $q->whereIn('subtipo', ['telefone', 'celular', 'whatsapp', 'phone', 'tel'])
                      ->orWhere('tipo', 'tel');
                })
                ->pluck('name')
                ->all();

            $respostas = RespostaFormulario::where('formulario_id', $esteira->formulario_id)->get();

            // Pré-carrega e-mails de usuários vinculados em 1 query (elimina User::find dentro do loop)
            $userIdsResp = $respostas->pluck('user_id')->filter()->unique()->values()->all();
            $usersEmailMap = !empty($userIdsResp)
                ? User::whereIn('id', $userIdsResp)->pluck('email', 'id')->all()
                : [];

            foreach ($respostas as $resp) {
                $dadosResp = is_array($resp->respostas) ? $resp->respostas : (json_decode((string) ($resp->respostas ?? '{}'), true) ?: []);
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
                if ($email === '' && $resp->user_id && isset($usersEmailMap[$resp->user_id])) {
                    $email = self::normalizarEmail($usersEmailMap[$resp->user_id]);
                }

                $telefoneLimpo = self::extrairTelefoneDeRespostas($dadosResp, $camposTelefone);
                if (!$temContatoElegivel($email, $telefoneLimpo)) {
                    continue;
                }

                $nomeResp  = $dadosResp['nome'] ?? $dadosResp['nome_completo'] ?? 'Participante';
                $concluido = ((int) $resp->etapa_parada >= $totalEtapasForm);

                $resultado->push([
                    'entidade_tipo'         => 'resposta_formulario',
                    'entidade_id'           => (int) $resp->id,
                    'formulario_id'         => (int) $esteira->formulario_id,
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

            $estudantes = $query->get();
            $stIds      = $estudantes->pluck('id')->all();

            // Pré-carrega a inscrição mais recente de cada estudante em 1 query (elimina N+1)
            $inscPorStudent = !empty($stIds)
                ? Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                    ->whereIn('student_id', $stIds)
                    ->orderByDesc('id')
                    ->get()
                    ->unique('student_id')
                    ->keyBy('student_id')
                : collect();

            foreach ($estudantes as $st) {
                $inscVinculada = $inscPorStudent->get($st->id);
                $emailLimpo    = self::normalizarEmail($st->email ?? $inscVinculada?->email);
                $telefoneLimpo = self::normalizarTelefoneDigitos($st->celular ?? $st->telefone ?? $inscVinculada?->celular);

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $resultado->push([
                    'entidade_tipo'   => 'student',
                    'entidade_id'     => (int) $st->id,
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
                $telefoneLimpo = self::normalizarTelefoneDigitos($u->celular ?? $u->telefone ?? null);

                if (!$temContatoElegivel($emailLimpo, $telefoneLimpo)) {
                    continue;
                }

                $resultado->push([
                    'entidade_tipo'   => 'user',
                    'entidade_id'     => (int) $u->id,
                    'email'           => $emailLimpo,
                    'telefone'        => $telefoneLimpo,
                    'nome'            => $u->name,
                    'inscricao'       => null,
                    'dados_dinamicos' => [],
                ]);
            }
        } elseif ($esteira->publico_alvo === 'lista_manual') {
            $entradasManuais = $condicoes['emails_manuais'] ?? [];
            $emailsParaBuscar = [];

            foreach ($entradasManuais as $entrada) {
                $em = self::normalizarEmail((string) $entrada);
                if ($em !== '') {
                    $emailsParaBuscar[] = $em;
                }
            }

            $inscPorEmail = [];
            if (!empty($emailsParaBuscar)) {
                $emailsUnicos = array_values(array_unique($emailsParaBuscar));
                $placeholders = implode(',', array_fill(0, count($emailsUnicos), '?'));
                foreach (
                    Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                        ->whereRaw("LOWER(email) IN ({$placeholders})", $emailsUnicos)
                        ->orderByDesc('id')
                        ->get() as $insc
                ) {
                    $k = self::normalizarEmail($insc->email);
                    if ($k !== '' && !isset($inscPorEmail[$k])) {
                        $inscPorEmail[$k] = $insc;
                    }
                }
            }

            foreach ($entradasManuais as $idx => $entrada) {
                $entradaLimpa   = trim((string) $entrada);
                $emailLimpo     = self::normalizarEmail($entradaLimpa);
                $telefoneLimpo  = $emailLimpo === '' ? self::normalizarTelefoneDigitos($entradaLimpa) : '';
                $inscLocalizada = null;

                if ($emailLimpo !== '') {
                    $inscLocalizada = $inscPorEmail[$emailLimpo] ?? null;
                    if ($inscLocalizada && $telefoneLimpo === '') {
                        $telefoneLimpo = self::normalizarTelefoneDigitos($inscLocalizada->celular);
                    }
                } elseif (strlen($telefoneLimpo) >= 10) {
                    $digSemDdi = (str_starts_with($telefoneLimpo, '55') && strlen($telefoneLimpo) >= 12)
                        ? substr($telefoneLimpo, 2)
                        : $telefoneLimpo;
                    $ddd    = substr($digSemDdi, 0, 2);
                    $final8 = substr($digSemDdi, -8);

                    $inscLocalizada = Inscricao::with(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao'])
                        ->whereNotNull('celular')
                        ->whereRaw("REGEXP_REPLACE(celular, '[^0-9]', '', 'g') LIKE ?", ["%{$ddd}%{$final8}"])
                        ->latest('id')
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
     * Avalia se o destinatário já cumpriu a meta de saída.
     */
    public static function atingiuCondicaoSaida(EsteiraComunicacao $esteira, array $item): bool
    {
        $saida = is_array($esteira->condicao_saida) ? $esteira->condicao_saida : [];

        if (!empty($saida['sair_ao_concluir_formulario']) && (int) ($item['etapa_atual'] ?? 1) === 99) {
            return true;
        }

        if (!empty($saida['status_saida_ids']) && ($item['entidade_tipo'] ?? '') === 'inscricao') {
            $statusSaida = array_map('strval', (array) $saida['status_saida_ids']);
            if (in_array((string) ($item['status_id'] ?? ''), $statusSaida, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Avalia todas as condições da Esteira + Etapa (usando AvaliadorRegrasService).
     */
    public static function atendeCondicoes(EsteiraComunicacao $esteira, ?EsteiraEtapa $etapa, array $item): bool
    {
        if (($item['entidade_tipo'] ?? '') === 'inscricao' && (bool) ($item['inscricao']?->legado ?? false)) {
            return false;
        }

        $condicoes = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $condEtapa = ($etapa && is_array($etapa->condicoes_etapa)) ? $etapa->condicoes_etapa : [];

        // 1. Filtro de Status de Inscrição
        $statusPermitidos = !empty($condEtapa['status_ids'])
            ? array_map('strval', $condEtapa['status_ids'])
            : (!empty($condicoes['status_ids']) ? array_map('strval', $condicoes['status_ids']) : []);

        if (!empty($statusPermitidos) && ($item['entidade_tipo'] ?? '') === 'inscricao') {
            if (!in_array((string) ($item['status_id'] ?? ''), $statusPermitidos, true)) {
                return false;
            }
        }

        // 2. Filtro Hierárquico Unidade -> Curso -> Turno
        $unidadesPermitidas = array_values(array_filter(array_map('strval', $condicoes['unidades_ids'] ?? [])));
        $cursosPermitidos   = array_values(array_filter(array_map('strval', $condicoes['cursos_ids'] ?? [])));
        $turnosPermitidos   = array_values(array_filter(array_map('strval', $condicoes['turnos_ids'] ?? [])));

        $uItem = (string) ($item['unidade_id'] ?? '');
        $cItem = (string) ($item['curso_id'] ?? '');
        $tItem = (string) ($item['turno_id'] ?? '');

        if (!empty($unidadesPermitidas) && ($uItem === '' || !in_array($uItem, $unidadesPermitidas, true))) {
            return false;
        }

        if (!empty($cursosPermitidos)) {
            if ($cItem === '') {
                return false;
            }
            $chaveCompostaCurso = "{$uItem}-{$cItem}";
            if (!in_array($chaveCompostaCurso, $cursosPermitidos, true) && !in_array($cItem, $cursosPermitidos, true)) {
                return false;
            }
        }

        if (!empty($turnosPermitidos)) {
            if ($tItem === '') {
                return false;
            }
            $chaveCompostaTurno = "{$uItem}-{$cItem}-{$tItem}";
            $chaveParcialTurno  = "{$cItem}-{$tItem}";
            if (
                !in_array($chaveCompostaTurno, $turnosPermitidos, true) &&
                !in_array($chaveParcialTurno, $turnosPermitidos, true) &&
                !in_array($tItem, $turnosPermitidos, true)
            ) {
                return false;
            }
        }

        // 3. Progresso do Preenchimento
        $progressoFiltro = $condicoes['progresso_preenchimento'] ?? 'todos';
        if ($progressoFiltro === 'incompleto' && (int) ($item['etapa_atual'] ?? 1) >= 99) {
            return false;
        }
        if ($progressoFiltro === 'finalizado' && (int) ($item['etapa_atual'] ?? 1) !== 99) {
            return false;
        }

        // 4. Regras Dinâmicas (AND / OR via AvaliadorRegrasService)
        $regrasDinamicas = $condicoes['regras_dinamicas'] ?? [];
        if (!empty($regrasDinamicas) && is_array($regrasDinamicas)) {
            $registroRef = $item['inscricao'] ?? null;
            $respostas   = is_array($item['dados_dinamicos'] ?? null) ? $item['dados_dinamicos'] : [];
            if (!AvaliadorRegrasService::avaliar($regrasDinamicas, $registroRef, $respostas)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Contagem rápida em SQL quando o público é de inscrições sem regras dinâmicas em JSON.
     */
    public static function contarPublicoElegivel(EsteiraComunicacao $esteira): int
    {
        $condicoes = is_array($esteira->condicoes) ? $esteira->condicoes : [];
        $saida     = is_array($esteira->condicao_saida) ? $esteira->condicao_saida : [];

        $temRegrasDinamicas = !empty(array_filter(
            (array) ($condicoes['regras_dinamicas'] ?? []),
            fn($r) => !empty($r['campo'])
        ));
        $temFiltroComposto = !empty($condicoes['cursos_ids']) || !empty($condicoes['turnos_ids']);

        // Caminho rápido 100% SQL para o caso mais comum (inscricoes sem regras JSON)
        if ($esteira->publico_alvo === 'inscricoes' && !$temRegrasDinamicas && !$temFiltroComposto) {
            $canais = self::obterCanaisDaEsteira($esteira);
            $query  = Inscricao::query();

            if (ComunicacaoSchemaService::temColuna('inscricoes', 'legado')) {
                $query->where(fn($q) => $q->where('legado', false)->orWhereNull('legado'));
            }

            self::aplicarFiltroContatoSql($query, $canais['email'], $canais['whatsapp'], 'email', 'celular');

            if ($esteira->ciclo_id) {
                $query->where('ciclo_id', $esteira->ciclo_id);
            }
            if (!empty($condicoes['ids_especificos'])) {
                $query->whereIn('id', (array) $condicoes['ids_especificos']);
            }
            if (!empty($condicoes['status_ids'])) {
                $query->whereIn('status_inscricao_id', array_map('intval', (array) $condicoes['status_ids']));
            }
            if (!empty($condicoes['unidades_ids'])) {
                $query->whereIn('unidade_id', array_map('intval', (array) $condicoes['unidades_ids']));
            }

            $progresso = $condicoes['progresso_preenchimento'] ?? 'todos';
            if ($progresso === 'incompleto') {
                $query->where('etapa_atual', '<', 99);
            } elseif ($progresso === 'finalizado') {
                $query->where('etapa_atual', 99);
            }

            if (!empty($saida['sair_ao_concluir_formulario'])) {
                $query->where('etapa_atual', '!=', 99);
            }
            if (!empty($saida['status_saida_ids'])) {
                $query->whereNotIn('status_inscricao_id', array_map('intval', (array) $saida['status_saida_ids']));
            }

            return (int) $query->count();
        }

        return self::obterUniversoBase($esteira)->filter(function ($item) use ($esteira) {
            return !self::atingiuCondicaoSaida($esteira, $item)
                && self::atendeCondicoes($esteira, null, $item);
        })->count();
    }

    private static function aplicarFiltroContatoSql($query, bool $usaEmail, bool $usaWpp, string $colEmail, string $colTel): void
    {
        if ($usaEmail && $usaWpp) {
            $query->where(function ($q) use ($colEmail, $colTel) {
                $q->where(fn($e) => $e->whereNotNull($colEmail)->where($colEmail, '!=', ''))
                  ->orWhere(fn($c) => $c->whereNotNull($colTel)->where($colTel, '!=', ''));
            });
        } elseif ($usaWpp && !$usaEmail) {
            $query->whereNotNull($colTel)->where($colTel, '!=', '');
        } else {
            $query->whereNotNull($colEmail)->where($colEmail, '!=', '');
        }
    }
}