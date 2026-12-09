<?php

namespace App\Modules\FormBuilder\Services;

use App\Models\Ciclo;
use App\Models\Etapa;
use App\Models\Formulario;
use App\Models\FormularioFase;
use App\Models\CampoFormulario;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class FormBuilderService
{
    public function resolverContextoInicial(string $tipo, int $id): array
    {
        if ($tipo === 'ciclo') {
            $model    = Ciclo::select(['id', 'nome', 'tipo_ciclo', 'slug', 'encerrado'])->findOrFail($id);
            $isCustom = ($model->tipo_ciclo ?? 'regular') === 'customizado';

            return [
                'nome'               => $model->nome,
                'isCicloCustomizado' => $isCustom,
                'badge'              => $isCustom ? 'Projeto Customizado' : 'Inscrição Oficial',
                'slug'               => $model->slug ?? '',
                'encerrado'          => (bool) ($model->encerrado ?? false),
                'tipoFormulario'     => null,
            ];
        }

        $model = Formulario::select(['id', 'titulo', 'tipo', 'slug', 'encerrado', 'fase_aprendizagem_id', 'unidade_id', 'curso_id'])
            ->with([
                'faseAprendizagem:id,ciclo_id,nome',
                'faseAprendizagem.ciclo:id,nome',
                'unidade:id,nome',
                'curso:id,nome',
            ])
            ->findOrFail($id);

        if ($model->tipo === 'aprendizagem') {
            $cicloNome = $model->faseAprendizagem->ciclo->nome ?? 'Ciclo Indefinido';
            $faseNome  = $model->faseAprendizagem->nome ?? 'Fase Indefinida';
            $nome      = "{$cicloNome} ({$faseNome})";
            $badge     = 'Avaliação de Aprendizagem';
        } elseif ($model->tipo === 'pre_inscricao') {
            $detalhes = array_filter([$model->unidade?->nome, $model->curso?->nome]);
            $sufixo   = count($detalhes) > 0 ? ' - ' . implode(' | ', $detalhes) : ' (Captação Geral)';
            $nome     = $model->titulo . $sufixo;
            $badge    = 'Pré-Inscrição (Lead)';
        } else {
            $nome  = $model->titulo;
            $badge = 'Formulário Avulso';
        }

        return [
            'nome'               => $nome,
            'isCicloCustomizado' => false,
            'badge'              => $badge,
            'slug'               => $model->slug ?? '',
            'encerrado'          => (bool) ($model->encerrado ?? false),
            'tipoFormulario'     => $model->tipo,
        ];
    }

    public function sincronizarEtapas(string $colunaFk, int $contextoId): Collection
    {
        $etapas = Etapa::where($colunaFk, $contextoId)
            ->orderBy('numero', 'asc')
            ->get(['id', 'ciclo_id', 'formulario_id', 'numero', 'nome']);

        $numerosExistentes = CampoFormulario::where($colunaFk, $contextoId)
            ->where('tipo', '!=', 'config')
            ->distinct()
            ->pluck('etapa')
            ->map(fn($v) => (int) $v)
            ->all();

        if (!in_array(1, $numerosExistentes, true)) {
            $numerosExistentes[] = 1;
        }

        $numerosAtuais = $etapas->pluck('numero')->map(fn($v) => (int) $v)->flip()->all();
        $faltantes     = [];

        foreach ($numerosExistentes as $num) {
            if ($num > 0 && !isset($numerosAtuais[$num])) {
                $faltantes[] = $num;
            }
        }

        if (!empty($faltantes)) {
            sort($faltantes);
            foreach ($faltantes as $num) {
                $etapas->push(Etapa::create([
                    $colunaFk => $contextoId,
                    'numero'  => $num,
                    'nome'    => $num . 'º Fase',
                ]));
            }
        }

        return $etapas->sortBy('numero')->values();
    }

    /**
     * Atualiza a ordem de vários campos em 1 única instrução SQL (CASE WHEN).
     */
    private function atualizarOrdensEmLote(array $mapaIdOrdem): void
    {
        if (empty($mapaIdOrdem)) {
            return;
        }

        $cases = [];
        $ids   = [];

        foreach ($mapaIdOrdem as $id => $ordem) {
            $idInt    = (int) $id;
            $ordemInt = (int) $ordem;
            $cases[]  = "WHEN {$idInt} THEN {$ordemInt}";
            $ids[]    = $idInt;
        }

        $idsSql   = implode(',', $ids);
        $casesSql = implode(' ', $cases);

        DB::statement("UPDATE campo_formularios SET ordem = CASE id {$casesSql} END, updated_at = NOW() WHERE id IN ({$idsSql})");
    }

    public function reindexarOrdensDaEtapa(string $colunaFk, int $contextoId, int $numeroEtapa): void
    {
        $campos = CampoFormulario::where($colunaFk, $contextoId)
            ->where('etapa', $numeroEtapa)
            ->where('tipo', '!=', 'config')
            ->orderBy('ordem')
            ->orderBy('id')
            ->get(['id', 'ordem']);

        $alteracoes = [];
        $ordem      = 1;

        foreach ($campos as $c) {
            if ((int) $c->ordem !== $ordem) {
                $alteracoes[$c->id] = $ordem;
            }
            $ordem++;
        }

        $this->atualizarOrdensEmLote($alteracoes);
    }

    public function moverCamposParaEtapa(string $colunaFk, int $contextoId, array $camposIds, int $destino): int
    {
        $idsInt = array_values(array_unique(array_filter(array_map('intval', $camposIds))));
        if (empty($idsInt)) {
            return 0;
        }

        $camposMover = CampoFormulario::where($colunaFk, $contextoId)
            ->whereIn('id', $idsInt)
            ->where('tipo', '!=', 'config')
            ->orderBy('etapa')
            ->orderBy('ordem')
            ->get(['id', 'etapa', 'ordem']);

        if ($camposMover->isEmpty()) {
            return 0;
        }

        $etapasAfetadas = $camposMover->pluck('etapa')->push($destino)->map(fn($v) => (int) $v)->unique()->values()->all();

        DB::transaction(function () use ($colunaFk, $contextoId, $destino, $camposMover, $etapasAfetadas) {
            $moverIds = $camposMover->pluck('id')->all();
            $maxOrdem = (int) (CampoFormulario::where($colunaFk, $contextoId)
                ->where('etapa', $destino)
                ->where('tipo', '!=', 'config')
                ->whereNotIn('id', $moverIds)
                ->max('ordem') ?? 0);

            CampoFormulario::where($colunaFk, $contextoId)
                ->whereIn('id', $moverIds)
                ->update(['etapa' => $destino]);

            $mapaOrdens = [];
            foreach ($camposMover as $campo) {
                $maxOrdem++;
                $mapaOrdens[$campo->id] = $maxOrdem;
            }
            $this->atualizarOrdensEmLote($mapaOrdens);

            foreach ($etapasAfetadas as $numEtapa) {
                $this->reindexarOrdensDaEtapa($colunaFk, $contextoId, $numEtapa);
            }
        });

        return $camposMover->count();
    }

    public function moverSelecionadosNaMesmaEtapa(string $colunaFk, int $contextoId, array $camposIds, string $posicao = 'topo'): void
    {
        $idsStr = array_values(array_unique(array_map('strval', $camposIds)));
        if (empty($idsStr)) {
            return;
        }

        $etapasDosSelecionados = CampoFormulario::where($colunaFk, $contextoId)
            ->whereIn('id', $idsStr)
            ->where('tipo', '!=', 'config')
            ->distinct()
            ->pluck('etapa')
            ->map(fn($v) => (int) $v)
            ->all();

        $idsSet = array_flip($idsStr);

        DB::transaction(function () use ($colunaFk, $contextoId, $idsSet, $etapasDosSelecionados, $posicao) {
            foreach ($etapasDosSelecionados as $numEtapa) {
                $todosDaEtapa = CampoFormulario::where($colunaFk, $contextoId)
                    ->where('etapa', $numEtapa)
                    ->where('tipo', '!=', 'config')
                    ->orderBy('ordem')
                    ->orderBy('id')
                    ->get(['id', 'ordem']);

                $selecionados    = $todosDaEtapa->filter(fn($c) => isset($idsSet[(string) $c->id]));
                $naoSelecionados = $todosDaEtapa->reject(fn($c) => isset($idsSet[(string) $c->id]));

                $novaLista = ($posicao === 'topo')
                    ? $selecionados->concat($naoSelecionados)
                    : $naoSelecionados->concat($selecionados);

                $alteracoes = [];
                $ordem      = 1;
                foreach ($novaLista as $item) {
                    if ((int) $item->ordem !== $ordem) {
                        $alteracoes[$item->id] = $ordem;
                    }
                    $ordem++;
                }

                $this->atualizarOrdensEmLote($alteracoes);
            }
        });
    }

    public function excluirCamposEmLote(string $colunaFk, int $contextoId, array $camposIds): void
    {
        $idsInt = array_values(array_unique(array_filter(array_map('intval', $camposIds))));
        if (empty($idsInt)) {
            return;
        }

        $etapasAfetadas = CampoFormulario::where($colunaFk, $contextoId)
            ->whereIn('id', $idsInt)
            ->where('tipo', '!=', 'config')
            ->distinct()
            ->pluck('etapa')
            ->map(fn($v) => (int) $v)
            ->all();

        DB::transaction(function () use ($colunaFk, $contextoId, $idsInt, $etapasAfetadas) {
            CampoFormulario::where($colunaFk, $contextoId)
                ->whereIn('id', $idsInt)
                ->where('tipo', '!=', 'config')
                ->delete();

            foreach ($etapasAfetadas as $numEtapa) {
                $this->reindexarOrdensDaEtapa($colunaFk, $contextoId, $numEtapa);
            }
        });
    }

    public function excluirEtapaERenumerar(Etapa $etapa, string $colunaFk, int $contextoId, int $numeroRemovido): void
    {
        DB::transaction(function () use ($etapa, $numeroRemovido, $colunaFk, $contextoId) {
            $etapa->delete();

            CampoFormulario::where($colunaFk, $contextoId)
                ->where('etapa', '>', $numeroRemovido)
                ->where('tipo', '!=', 'config')
                ->decrement('etapa');

            $etapasRestantes = Etapa::where($colunaFk, $contextoId)
                ->orderBy('numero', 'asc')
                ->get(['id', 'numero', 'nome']);

            foreach ($etapasRestantes as $idx => $etapaRestante) {
                $novoNumero = $idx + 1;
                if ((int) $etapaRestante->numero !== $novoNumero) {
                    $novoNome = preg_replace('/^(\d+)(º\s*Fase|ª\s*Fase|ª\s*Etapa|º\s*Passo)$/iu', $novoNumero . '$2', trim((string) $etapaRestante->nome));
                    $novoNome = preg_replace('/^(Página|Etapa|Fase|Passo)\s+\d+$/iu', '$1 ' . $novoNumero, $novoNome);

                    $etapaRestante->update([
                        'numero' => $novoNumero,
                        'nome'   => $novoNome,
                    ]);
                }
            }

            if (class_exists(FormularioFase::class)) {
                $fases = FormularioFase::where($colunaFk, $contextoId)->get(['id', 'paginas']);
                foreach ($fases as $fase) {
                    $pags = is_string($fase->paginas) ? json_decode($fase->paginas, true) : ($fase->paginas ?? []);
                    if (is_array($pags)) {
                        $novasPags = [];
                        foreach ($pags as $p) {
                            $pInt = (int) $p;
                            if ($pInt === $numeroRemovido) continue;
                            $novasPags[] = $pInt > $numeroRemovido ? ($pInt - 1) : $pInt;
                        }
                        $fase->update(['paginas' => array_values(array_unique($novasPags))]);
                    }
                }
            }
        });
    }

    public function carregarDadosModalFases(string $colunaFk, int $contextoId, Collection $etapasDisponiveis): array
    {
        $paginasEtapas = $etapasDisponiveis->pluck('numero')->all();
        $paginasCampos = CampoFormulario::where($colunaFk, $contextoId)
            ->where('tipo', '!=', 'config')
            ->distinct()
            ->pluck('etapa')
            ->all();

        $todasPaginas = array_unique(array_merge($paginasEtapas, $paginasCampos));
        sort($todasPaginas);

        $paginasDisponiveis = array_values(array_filter(array_map('intval', $todasPaginas), fn($p) => $p > 0));

        $fasesConfig = FormularioFase::where($colunaFk, $contextoId)
            ->orderBy('data_liberacao', 'asc')
            ->get()
            ->map(function ($f) {
                $pags = is_string($f->paginas) ? json_decode($f->paginas, true) : ($f->paginas ?? []);
                $varsMap = is_string($f->variaveis_map)
                    ? (json_decode($f->variaveis_map, true) ?: [])
                    : (is_array($f->variaveis_map) ? $f->variaveis_map : []);

                return [
                    'id'                => $f->id,
                    'nome'              => $f->nome,
                    'paginas'           => is_array($pags) ? array_values(array_map('strval', $pags)) : [],
                    'data_liberacao'    => $f->data_liberacao ? Carbon::parse($f->data_liberacao)->format('Y-m-d\TH:i') : '',
                    'data_encerramento' => $f->data_encerramento ? Carbon::parse($f->data_encerramento)->format('Y-m-d\TH:i') : '',
                    'canal_disparo'     => $f->canal_disparo ?: 'email',
                    'email_template_id' => $f->email_template_id ? (string) $f->email_template_id : '',
                    'variaveis_map'     => $varsMap,
                ];
            })
            ->all();

        $templatesDeEmail = class_exists(EmailTemplate::class)
            ? Cache::remember('fb_templates_ativos_fases_v1', 120, fn() =>
                EmailTemplate::ativos()
                    ->orderBy('nome')
                    ->get(['id', 'nome', 'assunto', 'canal', 'suri_template_id'])
                    ->map(fn($t) => [
                        'id'               => (string) $t->id,
                        'nome'             => $t->nome,
                        'assunto'          => $t->assunto,
                        'canal'            => $t->canal ?: 'email',
                        'suri_template_id' => $t->suri_template_id,
                    ])
                    ->values()
                    ->all()
            )
            : [];

        return [
            'paginasDisponiveis' => $paginasDisponiveis,
            'fasesConfig'        => $fasesConfig,
            'templatesDeEmail'   => $templatesDeEmail,
        ];
    }

    public function salvarFasesTemporais(string $contextoTipo, int $contextoId, array $fasesConfig): void
    {
        $colsSchema = Cache::remember('schema_form_fases_cols_v1', 3600, fn() => [
            'canal_disparo' => Schema::hasColumn('formulario_fases', 'canal_disparo'),
            'variaveis_map' => Schema::hasColumn('formulario_fases', 'variaveis_map'),
        ]);

        $idsExistentes = array_values(array_filter(array_column($fasesConfig, 'id')));
        $existentesMap = !empty($idsExistentes)
            ? FormularioFase::whereIn('id', $idsExistentes)->get()->keyBy('id')
            : collect();

        DB::transaction(function () use ($contextoTipo, $contextoId, $fasesConfig, $colsSchema, $existentesMap) {
            foreach ($fasesConfig as $cfg) {
                $dadosFase = [
                    'ciclo_id'          => $contextoTipo === 'ciclo' ? $contextoId : null,
                    'formulario_id'     => $contextoTipo === 'formulario' ? $contextoId : null,
                    'nome'              => trim((string) $cfg['nome']),
                    'paginas'           => array_values(array_map('intval', $cfg['paginas'] ?? [])),
                    'data_liberacao'    => $cfg['data_liberacao'],
                    'data_encerramento' => !empty($cfg['data_encerramento']) ? $cfg['data_encerramento'] : null,
                    'email_template_id' => !empty($cfg['email_template_id']) ? (int) $cfg['email_template_id'] : null,
                ];

                if ($colsSchema['canal_disparo']) {
                    $dadosFase['canal_disparo'] = !empty($cfg['canal_disparo']) ? $cfg['canal_disparo'] : 'email';
                }

                if ($colsSchema['variaveis_map']) {
                    $dadosFase['variaveis_map'] = !empty($cfg['variaveis_map']) && is_array($cfg['variaveis_map'])
                        ? $cfg['variaveis_map']
                        : null;
                }

                if (!empty($cfg['id']) && $existentesMap->has($cfg['id'])) {
                    $faseExistente = $existentesMap->get($cfg['id']);
                    $novaData      = Carbon::parse($cfg['data_liberacao']);
                    $dataAnterior  = $faseExistente->data_liberacao ? Carbon::parse($faseExistente->data_liberacao) : null;

                    if ((!$dataAnterior || !$dataAnterior->equalTo($novaData)) && $novaData->isFuture()) {
                        $dadosFase['notificacao_enviada_em'] = null;
                    }

                    $faseExistente->update($dadosFase);
                } else {
                    FormularioFase::create($dadosFase);
                }
            }
        });
    }

    public function limparHtmlQuill(?string $html): string
    {
        if ($html === null) return '';
        $limpo = trim($html);
        if (in_array($limpo, ['<p><br></p>', '<p></p>', '<br>'], true)) {
            return '';
        }
        if (substr_count($limpo, '<p>') === 1 && str_starts_with($limpo, '<p>') && str_ends_with($limpo, '</p>')) {
            $limpo = substr($limpo, 3, -4);
        }
        return trim($limpo);
    }

    public static function formatRichFormText(?string $text): string
    {
        if (empty($text)) {
            return '';
        }

        if ($text !== strip_tags($text)) {
            return strip_tags($text, '<strong><b><em><i><u><s><del><span><br><p><ul><ol><li><a>');
        }

        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $escaped = preg_replace('/\*(.*?)\*/s', '<strong>$1</strong>', $escaped);
        $escaped = preg_replace('/\_(.*?)\_/s', '<em>$1</em>', $escaped);
        $escaped = preg_replace('/\~(.*?)\~/s', '<del>$1</del>', $escaped);

        return nl2br($escaped);
    }

    public function reposicionarOrdemCampo(string $colunaFk, int $contextoId, ?int $campoId, int $etapaNova, int $ordemNova): void
    {
        if ($campoId) {
            $campo       = CampoFormulario::select(['id', 'etapa', 'ordem'])->findOrFail($campoId);
            $ordemAntiga = (int) $campo->ordem;
            $etapaAntiga = (int) $campo->etapa;

            if ($etapaAntiga === $etapaNova) {
                if ($ordemAntiga !== $ordemNova) {
                    if ($ordemNova < $ordemAntiga) {
                        CampoFormulario::where($colunaFk, $contextoId)
                            ->where('etapa', $etapaNova)
                            ->where('tipo', '!=', 'config')
                            ->whereBetween('ordem', [$ordemNova, $ordemAntiga - 1])
                            ->increment('ordem');
                    } else {
                        CampoFormulario::where($colunaFk, $contextoId)
                            ->where('etapa', $etapaNova)
                            ->where('tipo', '!=', 'config')
                            ->whereBetween('ordem', [$ordemAntiga + 1, $ordemNova])
                            ->decrement('ordem');
                    }
                }
            } else {
                CampoFormulario::where($colunaFk, $contextoId)
                    ->where('etapa', $etapaAntiga)
                    ->where('tipo', '!=', 'config')
                    ->where('ordem', '>', $ordemAntiga)
                    ->decrement('ordem');

                CampoFormulario::where($colunaFk, $contextoId)
                    ->where('etapa', $etapaNova)
                    ->where('tipo', '!=', 'config')
                    ->where('ordem', '>=', $ordemNova)
                    ->increment('ordem');
            }
        } else {
            CampoFormulario::where($colunaFk, $contextoId)
                ->where('etapa', $etapaNova)
                ->where('tipo', '!=', 'config')
                ->where('ordem', '>=', $ordemNova)
                ->increment('ordem');
        }
    }

    public function sincronizarIrmasComboAcademico(string $colunaFk, int $contextoId, int $campoId, array $configToSave): void
    {
        if (empty($configToSave['combo_group'])) return;

        $irmas = CampoFormulario::where($colunaFk, $contextoId)
            ->where('id', '!=', $campoId)
            ->where('tipo', 'system')
            ->get(['id', 'configuracoes']);

        foreach ($irmas as $irma) {
            $cfgIrma = is_string($irma->configuracoes) ? json_decode($irma->configuracoes, true) : ($irma->configuracoes ?? []);
            if (($cfgIrma['combo_group'] ?? '') === $configToSave['combo_group']) {
                $cfgIrma['unidades_permitidas']    = $configToSave['unidades_permitidas'] ?? [];
                $cfgIrma['cursos_permitidos']      = $configToSave['cursos_permitidos'] ?? [];
                $cfgIrma['turnos_permitidos']      = $configToSave['turnos_permitidos'] ?? [];
                $cfgIrma['filtrar_por_uf']         = $configToSave['filtrar_por_uf'] ?? false;
                $cfgIrma['vincular_curso_unidade'] = $configToSave['vincular_curso_unidade'] ?? true;
                $cfgIrma['vincular_turno_curso']   = $configToSave['vincular_turno_curso'] ?? true;
                $irma->update(['configuracoes' => $cfgIrma]);
            }
        }
    }

    public function gerarCamposEnderecoViaCep(string $contextoTipo, int $contextoId, int $etapa, int $ordemCep, string $cepFieldName, bool $obrigatorio, bool $exibirNoTopo): void
    {
        $colunaFk       = $contextoTipo === 'ciclo' ? 'ciclo_id' : 'formulario_id';
        $camposEndereco = [
            ['sufixo' => 'logradouro',  'label' => 'Endereço / Logradouro', 'largura' => 6, 'obrigatorio' => $obrigatorio],
            ['sufixo' => 'numero',      'label' => 'Número',                'largura' => 3, 'obrigatorio' => $obrigatorio],
            ['sufixo' => 'complemento', 'label' => 'Complemento',           'largura' => 4, 'obrigatorio' => false],
            ['sufixo' => 'bairro',      'label' => 'Bairro',                'largura' => 4, 'obrigatorio' => $obrigatorio],
            ['sufixo' => 'cidade',      'label' => 'Cidade',                'largura' => 3, 'obrigatorio' => $obrigatorio],
            ['sufixo' => 'uf',          'label' => 'Estado (UF)',           'largura' => 1, 'obrigatorio' => $obrigatorio],
        ];

        $nomesAlvo       = array_map(fn($item) => $cepFieldName . '_' . $item['sufixo'], $camposEndereco);
        $existentesSet   = array_flip(
            CampoFormulario::where($colunaFk, $contextoId)
                ->whereIn('name', $nomesAlvo)
                ->pluck('name')
                ->all()
        );

        $novos = array_values(array_filter(
            $camposEndereco,
            fn($item) => !isset($existentesSet[$cepFieldName . '_' . $item['sufixo']])
        ));

        if (empty($novos)) {
            return;
        }

        // Desloca os campos posteriores em 1 única query e insere todos em lote
        CampoFormulario::where($colunaFk, $contextoId)
            ->where('etapa', $etapa)
            ->where('tipo', '!=', 'config')
            ->where('ordem', '>', $ordemCep)
            ->increment('ordem', count($novos));

        $agora      = now();
        $ordemAtual = $ordemCep;
        $lote       = [];

        foreach ($novos as $item) {
            $ordemAtual++;
            $lote[] = [
                'ciclo_id'      => $contextoTipo === 'ciclo' ? $contextoId : null,
                'formulario_id' => $contextoTipo === 'formulario' ? $contextoId : null,
                'etapa'         => $etapa,
                'ordem'         => $ordemAtual,
                'label'         => $item['label'],
                'name'          => $cepFieldName . '_' . $item['sufixo'],
                'tipo'          => 'text',
                'subtipo'       => 'text',
                'largura'       => $item['largura'],
                'obrigatorio'   => $item['obrigatorio'],
                'configuracoes' => json_encode([
                    'viacep_parent'  => $cepFieldName,
                    'viacep_target'  => $item['sufixo'],
                    'exibir_no_topo' => $exibirNoTopo,
                ], JSON_UNESCAPED_UNICODE),
                'created_at'    => $agora,
                'updated_at'    => $agora,
            ];
        }

        CampoFormulario::insert($lote);
    }

    public function gerarCamposComboAcademico(string $contextoTipo, int $contextoId, int $etapa, int $ordemUnidade, string $baseFieldName, bool $obrigatorio, bool $exibirNoTopo, array $cfgBase): void
    {
        $colunaFk    = $contextoTipo === 'ciclo' ? 'ciclo_id' : 'formulario_id';
        $camposCombo = [
            ['sufixo' => 'curso', 'subtipo' => 'curso', 'label' => 'Curso', 'largura' => 4],
            ['sufixo' => 'turno', 'subtipo' => 'turno', 'label' => 'Turno', 'largura' => 4],
        ];

        $nomesAlvo     = array_map(fn($item) => $baseFieldName . '_' . $item['sufixo'], $camposCombo);
        $existentesSet = array_flip(
            CampoFormulario::where($colunaFk, $contextoId)
                ->whereIn('name', $nomesAlvo)
                ->pluck('name')
                ->all()
        );

        $novos = array_values(array_filter(
            $camposCombo,
            fn($item) => !isset($existentesSet[$baseFieldName . '_' . $item['sufixo']])
        ));

        if (empty($novos)) {
            return;
        }

        CampoFormulario::where($colunaFk, $contextoId)
            ->where('etapa', $etapa)
            ->where('tipo', '!=', 'config')
            ->where('ordem', '>', $ordemUnidade)
            ->increment('ordem', count($novos));

        $agora      = now();
        $ordemAtual = $ordemUnidade;
        $lote       = [];

        foreach ($novos as $item) {
            $ordemAtual++;
            $lote[] = [
                'ciclo_id'      => $contextoTipo === 'ciclo' ? $contextoId : null,
                'formulario_id' => $contextoTipo === 'formulario' ? $contextoId : null,
                'etapa'         => $etapa,
                'ordem'         => $ordemAtual,
                'label'         => $item['label'],
                'name'          => $baseFieldName . '_' . $item['sufixo'],
                'tipo'          => 'system',
                'subtipo'       => $item['subtipo'],
                'largura'       => $item['largura'],
                'obrigatorio'   => $obrigatorio,
                'configuracoes' => json_encode([
                    'combo_group'            => $baseFieldName,
                    'combo_role'             => $item['subtipo'],
                    'combo_parent_unidade'   => $baseFieldName,
                    'combo_parent_curso'     => $baseFieldName . '_curso',
                    'filtrar_por_uf'         => $cfgBase['filtrar_por_uf'] ?? false,
                    'vincular_curso_unidade' => $cfgBase['vincular_curso_unidade'] ?? true,
                    'vincular_turno_curso'   => $cfgBase['vincular_turno_curso'] ?? true,
                    'aplicar_regras'         => ($cfgBase['vincular_curso_unidade'] ?? true) || ($cfgBase['vincular_turno_curso'] ?? true),
                    'unidades_permitidas'    => $cfgBase['unidades_permitidas'] ?? [],
                    'cursos_permitidos'      => $cfgBase['cursos_permitidos'] ?? [],
                    'turnos_permitidos'      => $cfgBase['turnos_permitidos'] ?? [],
                    'exibir_no_topo'         => $exibirNoTopo,
                ], JSON_UNESCAPED_UNICODE),
                'created_at'    => $agora,
                'updated_at'    => $agora,
            ];
        }

        CampoFormulario::insert($lote);
    }

    public function getOperadoresCondicionais(): array
    {
        return [
            '='            => 'Igual a (=)',
            '!='           => 'Diferente de (!=)',
            'contains'     => 'Contém o texto',
            'not_contains' => 'Não contém o texto',
            'starts_with'  => 'Começa com',
            'ends_with'    => 'Termina com',
            'in'           => 'Está entre as opções (vírgula)',
            'not_in'       => 'Não está entre as opções (vírgula)',
            '>'            => 'Maior que (>)',
            '>='           => 'Maior ou igual a (>=)',
            '<'            => 'Menor que (<)',
            '<='           => 'Menor ou igual a (<=)',
            'between'      => 'Entre dois valores (Mín e Máx)',
            'not_empty'    => 'Está preenchido (Não vazio)',
            'empty'        => 'Está vazio (Em branco)',
        ];
    }

    public function getCamposDisponiveisParaCondicao(
        string $contextoTipo,
        int $contextoId,
        ?int $campoIdIgnorar = null,
        ?Collection $camposPreCarregados = null
    ): array {
        $lista = [];

        if ($contextoTipo === 'ciclo') {
            $lista = [
                'data_nascimento'      => '[Fixo] Data de Nascimento',
                'possui_nome_social'   => '[Fixo] Possui Nome Social? (sim/nao)',
                'possui_deficiencia'   => '[Fixo] Pessoa com Deficiência PcD? (sim/nao)',
                'natureza_deficiencia' => '[Fixo] Natureza da Deficiência',
                'estado'               => '[Fixo] Estado (UF)',
                'cidade'               => '[Fixo] Cidade',
                'regiao'               => '[Fixo] Região (centro, norte, sul, leste, oeste)',
                'unidade'              => '[Fixo] Unidade Selecionada (ID)',
                'curso'                => '[Fixo] Curso Selecionado (ID)',
                'turno'                => '[Fixo] Turno Selecionado (ID)',
            ];
        }

        if ($camposPreCarregados !== null) {
            $campos = $camposPreCarregados;
        } else {
            $colunaFk = $contextoTipo === 'ciclo' ? 'ciclo_id' : 'formulario_id';
            $campos   = CampoFormulario::where($colunaFk, $contextoId)
                ->where('tipo', '!=', 'config')
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get(['id', 'etapa', 'ordem', 'name', 'label', 'tipo']);
        }

        foreach ($campos as $c) {
            if ($campoIdIgnorar && (int) $c->id === (int) $campoIdIgnorar) continue;
            if (in_array($c->tipo, ['html', 'divider', 'media', 'spacer', 'link'], true)) continue;

            $limpo          = trim(strip_tags((string) $c->label)) ?: $c->name;
            $lista[$c->name] = "Pág. #{$c->etapa} — " . Str::limit($limpo, 40) . " ({$c->name})";
        }

        return $lista;
    }

    public function converterParaTimestampSeData($valor): ?int
    {
        $s = trim((string) $valor);
        if ($s === '') return null;

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T\s](\d{2}):(\d{2}))?/', $s, $m)) {
            return gmmktime((int) ($m[4] ?? 0), (int) ($m[5] ?? 0), 0, (int) $m[2], (int) $m[3], (int) $m[1]);
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}):(\d{2}))?/', $s, $m)) {
            return gmmktime((int) ($m[4] ?? 0), (int) ($m[5] ?? 0), 0, (int) $m[2], (int) $m[1], (int) $m[3]);
        }

        return null;
    }

    public function avaliarRegraIndividual(array $regra, array $valoresSimulacao = []): bool
    {
        $campo = trim((string) ($regra['campo'] ?? ''));
        $op    = (string) ($regra['operador'] ?? '=');
        $alvo  = (string) ($regra['valor'] ?? '');
        $max   = (string) ($regra['valor_max'] ?? '');

        if ($campo === '') return false;

        $valorSimulado = $valoresSimulacao[$campo] ?? '';

        $norm = function ($v): string {
            $s        = mb_strtolower(trim((string) $v), 'UTF-8');
            $unaccent = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            return $unaccent !== false ? $unaccent : $s;
        };

        $valNorm  = $norm($valorSimulado);
        $alvoNorm = $norm($alvo);
        $maxNorm  = $norm($max);

        if ($op === 'empty') return $valNorm === '';
        if ($op === 'not_empty') return $valNorm !== '';
        if ($valNorm === '') return false;

        $dtVal = $this->converterParaTimestampSeData($valNorm);
        $dtTgt = $this->converterParaTimestampSeData($alvoNorm);
        $dtMax = $this->converterParaTimestampSeData($maxNorm);

        if ($dtVal !== null && ($dtTgt !== null || in_array($op, ['in', 'not_in'], true))) {
            $alvosDatas = array_values(array_filter(
                array_map(fn($v) => $this->converterParaTimestampSeData($v), explode(',', $alvoNorm)),
                fn($v) => $v !== null
            ));

            return match ($op) {
                '='       => $dtTgt !== null && $dtVal === $dtTgt,
                '!='      => $dtTgt !== null && $dtVal !== $dtTgt,
                '>'       => $dtTgt !== null && $dtVal > $dtTgt,
                '>='      => $dtTgt !== null && $dtVal >= $dtTgt,
                '<'       => $dtTgt !== null && $dtVal < $dtTgt,
                '<='      => $dtTgt !== null && $dtVal <= $dtTgt,
                'between' => $dtTgt !== null && $dtMax !== null && $dtVal >= min($dtTgt, $dtMax) && $dtVal <= max($dtTgt, $dtMax),
                'in'      => in_array($dtVal, $alvosDatas, true),
                'not_in'  => !in_array($dtVal, $alvosDatas, true),
                default   => false,
            };
        }

        $listaValoresAtuais = array_values(array_filter(array_map($norm, explode(',', (string) $valorSimulado)), fn($i) => $i !== ''));
        $listaAlvos         = array_values(array_filter(array_map($norm, explode(',', $alvo)), fn($i) => $i !== ''));

        $numVal  = is_numeric(str_replace(',', '.', $valNorm)) ? (float) str_replace(',', '.', $valNorm) : null;
        $numAlvo = is_numeric(str_replace(',', '.', $alvoNorm)) ? (float) str_replace(',', '.', $alvoNorm) : null;
        $numMax  = is_numeric(str_replace(',', '.', $maxNorm)) ? (float) str_replace(',', '.', $maxNorm) : null;

        return match ($op) {
            '='            => $valNorm === $alvoNorm || in_array($alvoNorm, $listaValoresAtuais, true),
            '!='           => $valNorm !== $alvoNorm && !in_array($alvoNorm, $listaValoresAtuais, true),
            'contains'     => $alvoNorm !== '' && str_contains($valNorm, $alvoNorm),
            'not_contains' => $alvoNorm !== '' && !str_contains($valNorm, $alvoNorm),
            'starts_with'  => $alvoNorm !== '' && str_starts_with($valNorm, $alvoNorm),
            'ends_with'    => $alvoNorm !== '' && str_ends_with($valNorm, $alvoNorm),
            'in'           => !empty(array_intersect($listaValoresAtuais, $listaAlvos)) || in_array($valNorm, $listaAlvos, true),
            'not_in'       => empty(array_intersect($listaValoresAtuais, $listaAlvos)) && !in_array($valNorm, $listaAlvos, true),
            '>'            => $numVal !== null && $numAlvo !== null && $numVal > $numAlvo,
            '>='           => $numVal !== null && $numAlvo !== null && $numVal >= $numAlvo,
            '<'            => $numVal !== null && $numAlvo !== null && $numVal < $numAlvo,
            '<='           => $numVal !== null && $numAlvo !== null && $numVal <= $numAlvo,
            'between'      => $numVal !== null && $numAlvo !== null && $numMax !== null && $numVal >= min($numAlvo, $numMax) && $numVal <= max($numAlvo, $numMax),
            default        => false,
        };
    }

    public function diagnosticarSimulacao(
        string $modoCondicional,
        array $gruposCondicionais,
        ?string $dependeDe,
        ?string $dependeOperador,
        ?string $dependeValor,
        ?string $dependeValorMax,
        array $valoresSimulacao,
        array $camposDisponiveis
    ): array {
        $grupos = $modoCondicional === 'avancado'
            ? $gruposCondicionais
            : ($modoCondicional === 'simples' && !empty($dependeDe) ? [[
                'id'       => 'grp_simples',
                'conector' => 'AND',
                'regras'   => [[
                    'id'        => 'rule_simples',
                    'conector'  => 'AND',
                    'campo'     => $dependeDe,
                    'operador'  => $dependeOperador ?: '=',
                    'valor'     => $dependeValor,
                    'valor_max' => $dependeValorMax,
                ]],
            ]] : []);

        if (empty($grupos)) {
            return [
                'visivel'          => true,
                'expressao_humana' => 'Sempre visível (sem restrições condicionais).',
                'grupos_status'    => [],
                'regras_status'    => [],
                'campos_usados'    => [],
            ];
        }

        $gruposStatus          = [];
        $regrasStatus          = [];
        $camposUsados          = [];
        $partesExpressaoGrupos = [];
        $resultadoFinal        = null;
        $opLabels              = $this->getOperadoresCondicionais();

        foreach ($grupos as $gIdx => $grupo) {
            $regras            = $grupo['regras'] ?? [];
            $resultadoGrupo    = null;
            $partesRegrasTexto = [];

            foreach ($regras as $rIdx => $regra) {
                $campoNome = trim((string) ($regra['campo'] ?? ''));
                if ($campoNome !== '') {
                    $camposUsados[$campoNome] = $camposDisponiveis[$campoNome] ?? $campoNome;
                }

                $passou = $this->avaliarRegraIndividual($regra, $valoresSimulacao);
                $regrasStatus["{$gIdx}_{$rIdx}"] = $passou;

                $conectorRegra  = strtoupper((string) ($regra['conector'] ?? 'AND')) === 'OR' ? 'OR' : 'AND';
                $resultadoGrupo = ($resultadoGrupo === null)
                    ? $passou
                    : (($conectorRegra === 'OR') ? ($resultadoGrupo || $passou) : ($resultadoGrupo && $passou));

                $opSimbolo = $opLabels[$regra['operador'] ?? '='] ?? ($regra['operador'] ?? '=');
                $valTexto  = in_array($regra['operador'] ?? '=', ['empty', 'not_empty'], true)
                    ? ''
                    : (($regra['operador'] ?? '=') === 'between'
                        ? " [{$regra['valor']} até {$regra['valor_max']}]"
                        : " \"{$regra['valor']}\"");

                $prefixoRegra        = $rIdx > 0 ? ($conectorRegra === 'OR' ? ' OU ' : ' E ') : '';
                $partesRegrasTexto[] = $prefixoRegra . '[' . ($campoNome ?: '?') . ' ' . $opSimbolo . $valTexto . ']';
            }

            $resultadoGrupo      = $resultadoGrupo ?? false;
            $gruposStatus[$gIdx] = $resultadoGrupo;

            $conectorGrupo  = strtoupper((string) ($grupo['conector'] ?? 'AND')) === 'OR' ? 'OR' : 'AND';
            $resultadoFinal = ($resultadoFinal === null)
                ? $resultadoGrupo
                : (($conectorGrupo === 'OR') ? ($resultadoFinal || $resultadoGrupo) : ($resultadoFinal && $resultadoGrupo));

            $prefixoGrupo            = $gIdx > 0 ? ($conectorGrupo === 'OR' ? ' OU ' : ' E ') : '';
            $partesExpressaoGrupos[] = $prefixoGrupo . '(' . implode('', $partesRegrasTexto) . ')';
        }

        return [
            'visivel'          => $resultadoFinal ?? true,
            'expressao_humana' => implode('', $partesExpressaoGrupos),
            'grupos_status'    => $gruposStatus,
            'regras_status'    => $regrasStatus,
            'campos_usados'    => $camposUsados,
        ];
    }

    public static function getFontesOpcoesTabela(): array
    {
        return [
            'escolas' => [
                'label'        => 'Escolas Cadastradas',
                'model'        => \App\Modules\Escola\Domain\Models\Escola::class,
                'value_column' => 'nome',
                'order_by'     => 'nome',
                'status_col'   => 'status',
            ],
        ];
    }

    public static function resolverOpcoesTabela(string $fonte): array
    {
        $fontes = self::getFontesOpcoesTabela();
        $cfg    = $fontes[$fonte] ?? null;

        if (!$cfg || empty($cfg['model']) || !class_exists($cfg['model'])) {
            return [];
        }

        return Cache::remember("fb_opcoes_tabela_{$fonte}_v1", 300, function () use ($cfg) {
            $modelClass  = $cfg['model'];
            $valueColumn = $cfg['value_column'] ?? 'nome';
            $orderBy     = $cfg['order_by'] ?? $valueColumn;
            $statusCol   = $cfg['status_col'] ?? null;

            $query = $modelClass::query();
            if ($statusCol) {
                $query->where($statusCol, true);
            }

            return $query->orderBy($orderBy)
                ->pluck($valueColumn)
                ->map(fn($v) => trim((string) $v))
                ->filter(fn($v) => $v !== '')
                ->unique()
                ->values()
                ->all();
        });
    }

    public static function resolverOpcoesCampo($campo): array
    {
        $config = is_string($campo->configuracoes)
            ? (json_decode($campo->configuracoes, true) ?: [])
            : (is_array($campo->configuracoes) ? $campo->configuracoes : []);

        $opcoesRaw = is_string($campo->opcoes)
            ? json_decode($campo->opcoes, true)
            : $campo->opcoes;

        $usarFonteTabela = !empty($config['usar_fonte_tabela']) || (is_array($opcoesRaw) && !empty($opcoesRaw['origem_bd']));
        $fonteTabela     = $config['fonte_tabela'] ?? (is_array($opcoesRaw) ? ($opcoesRaw['origem_bd'] ?? '') : '');

        if ($usarFonteTabela && $fonteTabela !== '') {
            $lista = self::resolverOpcoesTabela((string) $fonteTabela);
        } else {
            if (is_array($opcoesRaw)) {
                $lista = array_values(array_filter(array_map(fn($v) => trim((string) $v), $opcoesRaw), fn($v) => $v !== ''));
            } elseif (is_string($campo->opcoes) && trim($campo->opcoes) !== '') {
                $lista = array_values(array_filter(array_map('trim', explode(',', $campo->opcoes)), fn($v) => $v !== ''));
            } else {
                $lista = [];
            }
        }

        if (!empty($config['habilitar_outro'])) {
            $jaPossuiOutro = collect($lista)->contains(fn($item) => mb_strtolower(trim($item), 'UTF-8') === 'outro');
            if (!$jaPossuiOutro) {
                $lista[] = 'Outro';
            }
        }

        return $lista;
    }
}