<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

trait ComFiltroAvancado
{
    /**
     * Estrutura unificada de filtros:
     * Ex: [
     *   'curso_id' => ['1', '3'],
     *   'status_inscricao_id' => ['2'],
     *   'data_inscricao' => ['inicio' => '2026-01-01', 'fim' => '2026-10-19'],
     *   'dyn_renda_familiar' => ['Até 1 salário', 'De 1 a 2 salários']
     * ]
     */
    public array $filtrosAvancados = [];

    /**
     * Controla a abertura do painel/drawer de filtros.
     */
    public bool $painelFiltrosAberto = false;
    public bool $drawerFiltrosAberto = false;

    public function updatedFiltrosAvancados(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
        if (method_exists($this, 'desmarcarTodas')) {
            $this->desmarcarTodas();
        }
    }

    /**
     * Alterna um valor dentro de um filtro multi-seleção.
     */
    public function toggleFiltroValor(string $chave, string $valor): void
    {
        $atuais = $this->filtrosAvancados[$chave] ?? [];
        if (!is_array($atuais)) {
            $atuais = ($atuais !== '' && $atuais !== null) ? [$atuais] : [];
        }
        $atuais = array_map('strval', $atuais);

        if (in_array($valor, $atuais, true)) {
            $atuais = array_values(array_diff($atuais, [$valor]));
        } else {
            $atuais[] = $valor;
        }

        if (empty($atuais)) {
            unset($this->filtrosAvancados[$chave]);
        } else {
            $this->filtrosAvancados[$chave] = $atuais;
        }

        $this->updatedFiltrosAvancados();
    }

    /**
     * Adiciona uma tag/termo extra em filtros de texto múltiplo.
     */
    public function adicionarTermoFiltro(string $chave, string $termo): void
    {
        $termo = trim($termo);
        if ($termo === '') {
            return;
        }

        $atuais = $this->filtrosAvancados[$chave] ?? [];
        if (!is_array($atuais)) {
            $atuais = ($atuais !== '' && $atuais !== null) ? [(string) $atuais] : [];
        }

        if (!in_array($termo, $atuais, true)) {
            $atuais[] = $termo;
        }

        $this->filtrosAvancados[$chave] = array_values($atuais);
        $this->updatedFiltrosAvancados();
    }

    /**
     * Remove um valor específico de um filtro (acionado pelo botão 'X' do Chip).
     */
    public function removerFiltroItem(string $chave, ?string $valorEspecifico = null): void
    {
        if (!isset($this->filtrosAvancados[$chave])) {
            return;
        }

        if ($valorEspecifico === null) {
            unset($this->filtrosAvancados[$chave]);
        } elseif (is_array($this->filtrosAvancados[$chave])) {
            if (array_key_exists('inicio', $this->filtrosAvancados[$chave]) || array_key_exists('fim', $this->filtrosAvancados[$chave])) {
                unset($this->filtrosAvancados[$chave]);
            } else {
                $this->filtrosAvancados[$chave] = array_values(array_filter(
                    $this->filtrosAvancados[$chave],
                    fn($v) => (string) $v !== $valorEspecifico
                ));

                if (empty($this->filtrosAvancados[$chave])) {
                    unset($this->filtrosAvancados[$chave]);
                }
            }
        } else {
            unset($this->filtrosAvancados[$chave]);
        }

        $this->updatedFiltrosAvancados();
    }

    public function limparTodosFiltrosAvancados(): void
    {
        $this->filtrosAvancados = [];
        if (property_exists($this, 'filtroNome')) $this->filtroNome = '';
        if (property_exists($this, 'filtroBusca')) $this->filtroBusca = '';
        if (property_exists($this, 'search')) $this->search = '';

        $this->updatedFiltrosAvancados();
    }

    /**
     * Indexa o array de esquema por 'key' sem alocar Collection.
     *
     * @return array<string, array<string, mixed>>
     */
    private function indexarEsquemaFiltros(array $esquemaFiltros): array
    {
        $mapa = [];
        foreach ($esquemaFiltros as $item) {
            if (isset($item['key'])) {
                $mapa[(string) $item['key']] = $item;
            }
        }

        return $mapa;
    }

    /**
     * Gera a lista de Chips ativos prontos para exibição no topo da tela.
     */
    public function obterChipsAtivos(array $esquemaFiltros): array
    {
        if (empty($this->filtrosAvancados)) {
            return [];
        }

        $chips       = [];
        $mapaEsquema = $this->indexarEsquemaFiltros($esquemaFiltros);

        foreach ($this->filtrosAvancados as $chave => $valor) {
            if ($valor === '' || $valor === null || $valor === []) {
                continue;
            }

            $config = $mapaEsquema[(string) $chave] ?? null;
            if (!$config) {
                continue;
            }

            $labelGrupo = (string) ($config['label'] ?? $chave);
            $opcoes     = $config['options'] ?? [];
            $tipo       = $config['type'] ?? 'multiselect';

            if ($tipo === 'date_range' && is_array($valor)) {
                $ini = !empty($valor['inicio']) ? date('d/m/Y', strtotime((string) $valor['inicio'])) : null;
                $fim = !empty($valor['fim']) ? date('d/m/Y', strtotime((string) $valor['fim'])) : null;

                if ($ini || $fim) {
                    $chips[] = [
                        'key'   => (string) $chave,
                        'value' => null,
                        'group' => $labelGrupo,
                        'label' => ($ini && $fim) ? "{$ini} até {$fim}" : ($ini ? "A partir de {$ini}" : "Até {$fim}"),
                    ];
                }
                continue;
            }

            $valoresArray = is_array($valor) ? $valor : [$valor];
            foreach ($valoresArray as $v) {
                if ($v === '' || $v === null) {
                    continue;
                }

                $nomeValor = $opcoes[$v] ?? $opcoes[(string) $v] ?? $v;
                $chips[]   = [
                    'key'   => (string) $chave,
                    'value' => (string) $v,
                    'group' => $labelGrupo,
                    'label' => (string) $nomeValor,
                ];
            }
        }

        return $chips;
    }

    /**
     * Aplica todos os filtros ativos (fixos e dinâmicos JSON) na Query Eloquent,
     * utilizando intervalos SARGables em datas para aproveitar índices no PostgreSQL.
     */
    public function aplicarFiltrosAvancadosNaQuery(
        Builder $query,
        array $esquemaFiltros,
        string $tabelaPrincipal = 'inscricoes',
        string $colunaJsonDinamico = 'dados_dinamicos'
    ): Builder {
        if (empty($this->filtrosAvancados)) {
            return $query;
        }

        $mapaEsquema = $this->indexarEsquemaFiltros($esquemaFiltros);

        foreach ($this->filtrosAvancados as $chave => $valor) {
            if ($valor === '' || $valor === null || $valor === []) {
                continue;
            }

            $config = $mapaEsquema[(string) $chave] ?? null;
            if (!$config) {
                continue;
            }

            $tipo        = $config['type'] ?? 'multiselect';
            $isDinamico  = !empty($config['is_dynamic']);
            $colunaBanco = (string) ($config['column'] ?? $chave);

            // 1. FILTROS EM CAMPOS DINÂMICOS (JSON / JSONB no PostgreSQL)
            if ($isDinamico) {
                $nomeCampoJson = (string) ($config['dynamic_field'] ?? str_replace('dyn_', '', (string) $chave));

                if ($tipo === 'date_range' && is_array($valor)) {
                    $temInicio = !empty($valor['inicio']);
                    $temFim    = !empty($valor['fim']);

                    if ($temInicio || $temFim) {
                        $query->where(function ($sub) use ($tabelaPrincipal, $colunaJsonDinamico, $nomeCampoJson, $valor, $temInicio, $temFim) {
                            // Garante formato YYYY-MM-DD válido antes do cast ::date no PostgreSQL
                            $sub->whereRaw(
                                "COALESCE(TRIM({$tabelaPrincipal}.{$colunaJsonDinamico}->>?), '') ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}'",
                                [$nomeCampoJson]
                            );

                            if ($temInicio) {
                                $sub->whereRaw(
                                    "LEFT(TRIM({$tabelaPrincipal}.{$colunaJsonDinamico}->>?), 10)::date >= ?",
                                    [$nomeCampoJson, $valor['inicio']]
                                );
                            }

                            if ($temFim) {
                                $sub->whereRaw(
                                    "LEFT(TRIM({$tabelaPrincipal}.{$colunaJsonDinamico}->>?), 10)::date <= ?",
                                    [$nomeCampoJson, $valor['fim']]
                                );
                            }
                        });
                    }
                } else {
                    $valores = array_values(array_filter(
                        is_array($valor) ? $valor : [$valor],
                        fn($v) => $v !== '' && $v !== null
                    ));

                    if (!empty($valores)) {
                        $query->where(function ($sub) use ($tabelaPrincipal, $colunaJsonDinamico, $nomeCampoJson, $valores) {
                            foreach ($valores as $val) {
                                $sub->orWhereRaw(
                                    "{$tabelaPrincipal}.{$colunaJsonDinamico}->>? ILIKE ?",
                                    [$nomeCampoJson, '%' . $val . '%']
                                );
                            }
                        });
                    }
                }
                continue;
            }

            // 2. FILTROS FIXOS DA TABELA (intervalo SARGable para uso de índices)
            if ($tipo === 'date_range' && is_array($valor)) {
                if (!empty($valor['inicio'])) {
                    try {
                        $inicioIso = Carbon::parse((string) $valor['inicio'])->startOfDay()->format('Y-m-d H:i:s');
                        $query->where("{$tabelaPrincipal}.{$colunaBanco}", '>=', $inicioIso);
                    } catch (\Throwable $e) {
                        // Ignora data malformada sem derrubar a listagem
                    }
                }

                if (!empty($valor['fim'])) {
                    try {
                        $diaSeguinteIso = Carbon::parse((string) $valor['fim'])->addDay()->startOfDay()->format('Y-m-d H:i:s');
                        $query->where("{$tabelaPrincipal}.{$colunaBanco}", '<', $diaSeguinteIso);
                    } catch (\Throwable $e) {
                        // Ignora data malformada sem derrubar a listagem
                    }
                }
            } elseif ($tipo === 'text_multi') {
                $valores = array_values(array_filter(
                    is_array($valor) ? $valor : [$valor],
                    fn($v) => $v !== '' && $v !== null
                ));

                if (!empty($valores)) {
                    $query->where(function ($sub) use ($tabelaPrincipal, $colunaBanco, $valores) {
                        foreach ($valores as $val) {
                            $sub->orWhere("{$tabelaPrincipal}.{$colunaBanco}", 'ilike', '%' . $val . '%');
                        }
                    });
                }
            } else {
                $valores = array_values(array_filter(
                    is_array($valor) ? $valor : [$valor],
                    fn($v) => $v !== '' && $v !== null
                ));

                if (!empty($valores)) {
                    if ($colunaBanco === 'etapa_atual') {
                        $valoresNormalizados = array_map(fn($v) => $v === 'Finalizado' ? 99 : $v, $valores);
                        $query->whereIn("{$tabelaPrincipal}.{$colunaBanco}", $valoresNormalizados);
                    } else {
                        $query->whereIn("{$tabelaPrincipal}.{$colunaBanco}", $valores);
                    }
                }
            }
        }

        return $query;
    }

    /**
     * Converte uma coleção de CampoFormulario em definições de filtro para o componente.
     */
    public function mapearCamposDinamicosParaFiltro(Collection $campos): array
    {
        $esquemaDinamico      = [];
        $temFormBuilderSrv    = class_exists(\App\Modules\FormBuilder\Services\FormBuilderService::class);
        $tiposIgnorados       = ['config', 'html', 'divider', 'media', 'spacer', 'link', 'signature', 'file'];

        foreach ($campos as $campo) {
            if (in_array($campo->tipo, $tiposIgnorados, true)) {
                continue;
            }

            $labelLimpo = trim(strip_tags((string) $campo->label)) ?: (string) $campo->name;
            $key        = 'dyn_' . $campo->name;

            if (in_array($campo->tipo, ['select', 'radio', 'check'], true)) {
                $opcoesLista = $temFormBuilderSrv
                    ? \App\Modules\FormBuilder\Services\FormBuilderService::resolverOpcoesCampo($campo)
                    : [];

                if (empty($opcoesLista)) {
                    $opcoesCruas = is_string($campo->opcoes) ? json_decode($campo->opcoes, true) : $campo->opcoes;
                    if (!is_array($opcoesCruas)) {
                        $opcoesCruas = array_filter(array_map('trim', explode("\n", (string) $campo->opcoes)));
                    }
                    $opcoesLista = array_values(array_filter(
                        $opcoesCruas,
                        fn($op, $k) => is_string($op) && trim($op) !== '' && $k !== 'origem_bd',
                        ARRAY_FILTER_USE_BOTH
                    ));
                }

                $opcoesFormatadas = [];
                foreach ($opcoesLista as $op) {
                    $limpa = trim((string) $op);
                    if ($limpa !== '') {
                        $opcoesFormatadas[$limpa] = $limpa;
                    }
                }

                $esquemaDinamico[] = [
                    'key'           => $key,
                    'label'         => $labelLimpo,
                    'icon'          => 'ph-list-checks',
                    'type'          => 'multiselect',
                    'options'       => $opcoesFormatadas,
                    'is_dynamic'    => true,
                    'dynamic_field' => $campo->name,
                    'section'       => 'Campos do Formulário',
                ];
            } elseif (in_array($campo->subtipo, ['date', 'datetime-local'], true)) {
                $esquemaDinamico[] = [
                    'key'           => $key,
                    'label'         => $labelLimpo,
                    'icon'          => 'ph-calendar',
                    'type'          => 'date_range',
                    'is_dynamic'    => true,
                    'dynamic_field' => $campo->name,
                    'section'       => 'Campos do Formulário',
                ];
            } else {
                $esquemaDinamico[] = [
                    'key'           => $key,
                    'label'         => $labelLimpo,
                    'icon'          => 'ph-text-t',
                    'type'          => 'text_multi',
                    'is_dynamic'    => true,
                    'dynamic_field' => $campo->name,
                    'section'       => 'Campos do Formulário',
                ];
            }
        }

        return $esquemaDinamico;
    }
}