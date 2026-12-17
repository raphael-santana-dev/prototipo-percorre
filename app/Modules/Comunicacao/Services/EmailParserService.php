<?php

namespace App\Modules\Comunicacao\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class EmailParserService
{
    public const CACHE_VARIAVEIS_GLOBAIS = 'com_parser_variaveis_globais_v1';
    public const CACHE_DICIONARIO        = 'com_parser_dicionario_v1';
    public const CACHE_COLUNAS_BANCO     = 'com_parser_colunas_banco_v1';

    public static function limparCache(): void
    {
        Cache::forget(self::CACHE_VARIAVEIS_GLOBAIS);
        Cache::forget(self::CACHE_DICIONARIO);
        Cache::forget(self::CACHE_COLUNAS_BANCO);
        Cache::forget('com_parser_ciclo_ativo_v1');
    }

    /**
     * Retorna as variáveis globais personalizadas cadastradas pelo usuário.
     */
    public static function obterVariaveisGlobais(): array
    {
        if (!class_exists(\App\Models\ConfiguracaoGeral::class)) {
            return [];
        }

        return Cache::remember(self::CACHE_VARIAVEIS_GLOBAIS, 120, function () {
            try {
                $raw = \App\Models\ConfiguracaoGeral::where('chave', 'comunicacao_variaveis_globais')->value('valor');
                if (empty($raw)) {
                    return [];
                }

                $decodificado = is_array($raw) ? $raw : json_decode((string) $raw, true);

                return is_array($decodificado) ? $decodificado : [];
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    private static function obterCicloAtivoParaDisparo($inscricao = null): ?\App\Models\Ciclo
    {
        if (!class_exists(\App\Models\Ciclo::class)) {
            return null;
        }

        if ($inscricao && $inscricao->ciclo && (bool) $inscricao->ciclo->status === true) {
            return $inscricao->ciclo;
        }

        return Cache::remember('com_parser_ciclo_ativo_v1', 120, function () {
            $agora = now();

            $cicloVigente = \App\Models\Ciclo::with(['fases' => fn($q) => $q->orderBy('data_liberacao', 'asc')])
                ->where('status', true)
                ->where('data_inicio', '<=', $agora)
                ->where('data_fim', '>=', $agora)
                ->latest('id')
                ->first();

            if ($cicloVigente) {
                return $cicloVigente;
            }

            return \App\Models\Ciclo::with(['fases' => fn($q) => $q->orderBy('data_liberacao', 'asc')])
                ->where('status', true)
                ->latest('id')
                ->first();
        });
    }

    private static function obterFasesCicloCache(int $cicloId)
    {
        return Cache::remember("com_parser_fases_ciclo_{$cicloId}_v1", 180, fn() =>
            \App\Models\FormularioFase::where('ciclo_id', $cicloId)
                ->orderBy('data_liberacao', 'asc')
                ->get(['id', 'ciclo_id', 'nome', 'data_liberacao', 'data_encerramento'])
        );
    }

    private static function obterDocsExigidosCicloCache(int $cicloId): string
    {
        if (!class_exists(\App\Modules\Matricula\Domain\Models\DocumentoExigido::class)) {
            return '';
        }

        return Cache::remember("com_parser_docs_ciclo_{$cicloId}_v1", 300, function () use ($cicloId) {
            $nomes = \App\Modules\Matricula\Domain\Models\DocumentoExigido::where('ciclo_id', $cicloId)
                ->pluck('nome')
                ->all();

            return implode(', ', $nomes);
        });
    }

    private static function obterOfertaVagaCache(int $cicloId, int $unidadeId, int $cursoId, int $turnoId): ?array
    {
        if (!class_exists(\App\Models\OfertaVaga::class)) {
            return null;
        }

        $mapa = Cache::remember("com_parser_ofertas_ciclo_{$cicloId}_v1", 300, function () use ($cicloId) {
            $itens = [];
            foreach (\App\Models\OfertaVaga::where('ciclo_id', $cicloId)->get(['unidade_id', 'curso_id', 'turno_id', 'vagas', 'idade_min', 'idade_max']) as $o) {
                $itens["{$o->unidade_id}-{$o->curso_id}-{$o->turno_id}"] = [
                    'vagas'     => $o->vagas,
                    'idade_min' => $o->idade_min,
                    'idade_max' => $o->idade_max,
                ];
            }

            return $itens;
        });

        return $mapa["{$unidadeId}-{$cursoId}-{$turnoId}"] ?? null;
    }

    private static function formatarDataHora($valor, string $formato = 'd/m/Y H:i'): string
    {
        if (empty($valor)) {
            return '';
        }

        try {
            return ($valor instanceof Carbon ? $valor : Carbon::parse($valor))->format($formato);
        } catch (\Throwable $e) {
            return (string) $valor;
        }
    }

    public static function getDicionarioDisponivel(): array
    {
        return Cache::remember(self::CACHE_DICIONARIO, 300, function () {
            $dicionario = [];

            $globais = self::obterVariaveisGlobais();
            if (!empty($globais)) {
                foreach ($globais as $chave => $info) {
                    $valResumo  = Str::limit((string) ($info['valor'] ?? ''), 45);
                    $descCustom = trim((string) ($info['descricao'] ?? ''));
                    $dicionario['Variáveis Globais (Personalizadas)']['{{' . $chave . '}}'] = $descCustom !== ''
                        ? "{$descCustom} (Valor: {$valResumo})"
                        : "Valor definido: {$valResumo}";
                }
            }

            $dicionario['Inscrição — Dados Pessoais e Endereço'] = [
                '{{inscricao_id}}'         => 'Protocolo / ID numérico da inscrição',
                '{{nome}}'                 => 'Nome completo do candidato',
                '{{primeiro_nome}}'        => 'Primeiro nome do candidato (Ex: João)',
                '{{possui_nome_social}}'   => 'Indica se possui nome social (Sim/Não)',
                '{{nome_social}}'          => 'Nome social do candidato',
                '{{nome_exibicao}}'        => 'Nome social (se informado) ou nome civil',
                '{{cpf}}'                  => 'CPF do candidato',
                '{{email}}'                => 'E-mail cadastrado na inscrição',
                '{{celular}}'              => 'Celular / WhatsApp do candidato',
                '{{data_nascimento}}'      => 'Data de nascimento (dd/mm/aaaa)',
                '{{idade}}'                => 'Idade atual calculada pela data de nascimento',
                '{{cep}}'                  => 'CEP do candidato',
                '{{logradouro}}'           => 'Logradouro / Rua do candidato',
                '{{numero}}'               => 'Número do endereço do candidato',
                '{{complemento}}'          => 'Complemento do endereço do candidato',
                '{{bairro}}'               => 'Bairro do candidato',
                '{{cidade}}'               => 'Cidade do candidato',
                '{{estado}}'               => 'Estado (UF) do candidato',
                '{{regiao}}'               => 'Região geográfica (Norte, Sul, Leste, Oeste, Centro)',
                '{{endereco_candidato}}'   => 'Endereço completo formatado do candidato',
                '{{possui_deficiencia}}'   => 'Pessoa com Deficiência - PcD (Sim/Não)',
                '{{natureza_deficiencia}}' => 'Natureza da deficiência declarada',
                '{{nome_responsavel}}'     => 'Nome do responsável legal',
                '{{telefone_responsavel}}' => 'Telefone do responsável legal',
            ];

            $dicionario['Inscrição — Status, Pontuação e Ranking'] = [
                '{{status_inscricao}}'        => 'Status atual da inscrição no funil',
                '{{etapa_atual}}'             => 'Passo / Etapa atual do preenchimento',
                '{{origem_inscricao}}'        => 'Origem do cadastro (Formulário, Manual, Importação)',
                '{{data_inscricao}}'          => 'Data e hora da realização da inscrição',
                '{{pontuacao_total}}'         => 'Pontuação total calculada',
                '{{posicao_ranking_geral}}'   => 'Posição no ranking geral do ciclo',
                '{{posicao_ranking_turma}}'   => 'Posição no ranking da turma (Unidade/Curso/Turno)',
                '{{posicao_ranking_unidade}}' => 'Posição no ranking da unidade',
                '{{posicao_ranking_curso}}'   => 'Posição no ranking do curso',
            ];

            $dicionario['Curso e Turno'] = [
                '{{curso}}'           => 'Nome do curso escolhido',
                '{{curso_id}}'        => 'ID numérico do curso',
                '{{curso_slug}}'      => 'Identificador (slug) do curso',
                '{{curso_resumo}}'    => 'Resumo descritivo do curso',
                '{{curso_aplicacao}}' => 'Aplicação / área de atuação do curso',
                '{{curso_status}}'    => 'Status do curso (Ativo/Inativo)',
                '{{dica_curso}}'      => 'Dica do curso (campo adicional)',
                '{{modelo}}'          => 'Modelo de ensino (Presencial/EAD)',
                '{{turno}}'           => 'Nome do turno (Manhã, Tarde, Noite)',
                '{{turno_inicio}}'    => 'Horário de início das aulas do turno',
                '{{turno_fim}}'       => 'Horário de término das aulas do turno',
                '{{turno_horario}}'   => 'Intervalo completo de horário do turno',
                '{{turma_vagas}}'     => 'Quantidade de vagas ofertadas na turma',
                '{{turma_idade_min}}' => 'Idade mínima exigida para a turma',
                '{{turma_idade_max}}' => 'Idade máxima exigida para a turma',
            ];

            $dicionario['Unidade / Polo'] = [
                '{{unidade}}'             => 'Nome da unidade / polo presencial',
                '{{unidade_id}}'          => 'ID numérico da unidade',
                '{{endereco}}'            => 'Endereço completo da unidade',
                '{{unidade_logradouro}}'  => 'Rua / Logradouro da unidade',
                '{{unidade_numero}}'      => 'Número do endereço da unidade',
                '{{unidade_complemento}}' => 'Complemento da unidade',
                '{{unidade_bairro}}'      => 'Bairro da unidade',
                '{{unidade_cidade}}'      => 'Cidade da unidade',
                '{{unidade_estado}}'      => 'Estado (UF) da unidade',
                '{{unidade_cep}}'         => 'CEP da unidade',
                '{{unidade_email}}'       => 'E-mail corporativo da unidade',
                '{{unidade_telefone}}'    => 'Telefone / WhatsApp da unidade',
            ];

            $varsCiclo = [
                '{{ciclo}}'                    => 'Nome do ciclo / processo seletivo',
                '{{ciclo_ano}}'                => 'Ano do ciclo',
                '{{ciclo_semestre}}'           => 'Semestre do ciclo (1º ou 2º)',
                '{{prazo_inscricao}}'          => 'Prazo completo de inscrição (Abertura até Encerramento)',
                '{{prazo_inscricao_inicio}}'   => 'Data e hora de abertura das inscrições',
                '{{prazo_inscricao_fim}}'      => 'Data e hora de encerramento das inscrições',
                '{{periodo_matricula}}'        => 'Período completo de matrículas (Início até Fim)',
                '{{periodo_matricula_inicio}}' => 'Data e hora de início do período de matrícula',
                '{{periodo_matricula_fim}}'    => 'Data e hora de fim do período de matrícula',
                '{{fase_atual_nome}}'          => 'Nome da fase atual liberada no ciclo ativo',
                '{{fase_1_liberacao}}'         => 'Data/hora de liberação da 1ª fase (Ciclo Ativo)',
                '{{fase_2_liberacao}}'         => 'Data/hora de liberação da 2ª fase (Ciclo Ativo)',
                '{{fase_3_liberacao}}'         => 'Data/hora de liberação da 3ª fase (Ciclo Ativo)',
            ];

            $ciclosAtivos = class_exists(\App\Models\Ciclo::class)
                ? \App\Models\Ciclo::with(['fases' => fn($q) => $q->orderBy('data_liberacao')])
                    ->where('status', true)
                    ->orderByDesc('id')
                    ->get(['id', 'nome', 'tipo_ciclo', 'slug_projeto', 'slug', 'datas_metricas'])
                : collect();

            foreach ($ciclosAtivos as $cAtivo) {
                foreach ($cAtivo->fases as $fase) {
                    $slugFase = Str::slug($fase->nome, '_');
                    if ($slugFase !== '') {
                        $varsCiclo["{{fase_{$slugFase}_liberacao}}"]    = "Liberação da fase '{$fase->nome}' (Ciclo Ativo)";
                        $varsCiclo["{{fase_{$slugFase}_encerramento}}"] = "Encerramento da fase '{$fase->nome}' (Ciclo Ativo)";
                    }
                }

                $datasMetricas = is_string($cAtivo->datas_metricas)
                    ? (json_decode($cAtivo->datas_metricas, true) ?: [])
                    : (is_array($cAtivo->datas_metricas) ? $cAtivo->datas_metricas : []);

                foreach ($datasMetricas as $dm) {
                    $nomeDm = trim((string) ($dm['nome'] ?? ''));
                    if ($nomeDm === '') {
                        continue;
                    }
                    $slugDm = Str::slug($nomeDm, '_');
                    $varsCiclo["{{data_metrica_{$slugDm}}}"]        = "Intervalo '{$nomeDm}' (De ... até ...)";
                    $varsCiclo["{{data_metrica_{$slugDm}_inicio}}"] = "Data inicial (De) de '{$nomeDm}'";
                    $varsCiclo["{{data_metrica_{$slugDm}_fim}}"]    = "Data final (Até) de '{$nomeDm}'";
                }
            }

            $dicionario['Ciclo, Prazos e Fases (Ciclo Ativo)'] = $varsCiclo;

            $dicionario['Estudante e Programa Aprendiz'] = [
                '{{estudante_id}}'          => 'ID / Registro do estudante no portal',
                '{{estudante_nome}}'        => 'Nome do estudante cadastrado no portal',
                '{{estudante_email}}'       => 'E-mail de acesso do estudante',
                '{{estudante_status}}'      => 'Status da conta do estudante (Ativo/Inativo)',
                '{{estudante_matriculado}}' => 'Status da matrícula (Matriculado/Pendente)',
                '{{aprendiz_empresa}}'      => 'Nome fantasia da empresa parceira (Aprendiz)',
                '{{aprendiz_razao_social}}' => 'Razão social da empresa parceira',
                '{{aprendiz_cnpj}}'         => 'CNPJ da empresa parceira',
            ];

            $dicionario['Links, Matrícula e Acessos'] = [
                '{{link_matricula}}'            => 'Botão/Link seguro para o Portal de Matrícula',
                '{{link_matricula_url}}'        => 'URL pura do Portal de Matrícula (sem botão HTML)',
                '{{link_retomada}}'             => 'Botão/Link para o candidato concluir a Inscrição',
                '{{link_retomada_url}}'         => 'URL pura de retomada da inscrição (sem botão HTML)',
                '{{link_assinatura}}'           => 'Botão/Link direto para a assinatura do contrato',
                '{{link_login}}'                => 'Botão/Link para a tela de login do Sistema / Portal do Aluno',
                '{{senha_provisoria}}'          => 'Senha provisória gerada automaticamente',
                '{{email_acesso}}'              => 'E-mail de login do usuário ou estudante cadastrado',
                '{{grupo}}'                     => 'Perfil / Grupo de acesso (Role) vinculado ao usuário',
                '{{documentos_exigidos_lista}}' => 'Lista dos documentos exigidos para matrícula no ciclo',
            ];

            $varsFormularios = [];
            if (class_exists(\App\Models\Formulario::class)) {
                $formularios = \App\Models\Formulario::where('status', true)
                    ->whereNotNull('slug')
                    ->orderBy('titulo')
                    ->get(['id', 'titulo', 'slug']);

                foreach ($formularios as $form) {
                    $varsFormularios['{{link_formulario_' . $form->id . '}}'] = "Link Formulário: {$form->titulo} (/f/{$form->slug})";
                }
            }

            foreach ($ciclosAtivos as $ciclo) {
                $isCustom  = ($ciclo->tipo_ciclo ?? 'regular') === 'customizado';
                $slugCiclo = $ciclo->slug_projeto ?: $ciclo->slug;
                $caminho   = ($isCustom && !empty($slugCiclo)) ? "/inscricao/{$slugCiclo}" : '/inscricao';
                $varsFormularios['{{link_ciclo_' . $ciclo->id . '}}'] = "Link Ciclo: {$ciclo->nome} ({$caminho})";
            }

            if (!empty($varsFormularios)) {
                $dicionario['Formulários e Ciclos (Links Públicos)'] = $varsFormularios;
            }

            if (class_exists(\App\Models\CampoFormulario::class)) {
                $camposDin = \App\Models\CampoFormulario::whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                    ->select('name', 'label')
                    ->distinct()
                    ->orderBy('name')
                    ->limit(120)
                    ->get();

                if ($camposDin->isNotEmpty()) {
                    $varsDin = [];
                    foreach ($camposDin as $c) {
                        $labelLimpo = trim(strip_tags((string) $c->label)) ?: $c->name;
                        $varsDin['{{' . $c->name . '}}'] = "Resposta do campo: {$labelLimpo}";
                    }
                    $dicionario['Perguntas Dinâmicas (Formulários / Ciclo)'] = $varsDin;
                }
            }

            $dicionario['Central de Solicitações'] = [
                '{{nome_solicitante}}' => 'Nome do usuário que solicitou a ação',
                '{{justificativa}}'    => 'Texto de justificativa inserido pelo usuário',
                '{{link_painel}}'      => 'Botão/Link de acesso ao painel administrativo',
            ];

            return $dicionario;
        });
    }

    public static function getColunasBancoDisponiveis(): array
    {
        return Cache::remember(self::CACHE_COLUNAS_BANCO, 300, function () {
            $colunas = [];

            $globais = self::obterVariaveisGlobais();
            if (!empty($globais)) {
                foreach ($globais as $chave => $info) {
                    $valResumo = Str::limit((string) ($info['valor'] ?? ''), 40);
                    $colunas['Variáveis Globais (Personalizadas)']['global:' . $chave] = "{{{$chave}}} — {$valResumo}";
                }
            }

            $colunas['Inscrições — Dados Pessoais e Endereço'] = [
                'inscricao_id'         => 'inscricoes.id (Protocolo / ID)',
                'nome'                 => 'inscricoes.nome (Nome Completo)',
                'primeiro_nome'        => 'inscricoes.nome (Apenas 1º Nome)',
                'possui_nome_social'   => 'inscricoes.possui_nome_social (Possui Nome Social?)',
                'nome_social'          => 'inscricoes.nome_social (Nome Social)',
                'nome_exibicao'        => 'Nome Social (se houver) ou Nome Civil',
                'cpf'                  => 'inscricoes.cpf (CPF)',
                'email'                => 'inscricoes.email (E-mail)',
                'celular'              => 'inscricoes.celular (Celular / WhatsApp)',
                'data_nascimento'      => 'inscricoes.data_nascimento (Data de Nascimento)',
                'idade'                => 'Idade Calculada (anos)',
                'cep'                  => 'inscricoes.cep (CEP)',
                'logradouro'           => 'inscricoes.logradouro (Endereço / Rua)',
                'numero'               => 'inscricoes.numero (Número)',
                'complemento'          => 'inscricoes.complemento (Complemento)',
                'bairro'               => 'inscricoes.bairro (Bairro)',
                'cidade'               => 'inscricoes.cidade (Cidade)',
                'estado'               => 'inscricoes.estado (UF / Estado)',
                'regiao'               => 'inscricoes.regiao (Região)',
                'endereco_candidato'   => 'Endereço Completo Formatado do Candidato',
                'possui_deficiencia'   => 'inscricoes.possui_deficiencia (PcD)',
                'natureza_deficiencia' => 'inscricoes.natureza_deficiencia (Natureza da Deficiência)',
                'nome_responsavel'     => 'inscricoes.nome_responsavel (Nome do Responsável)',
                'telefone_responsavel' => 'inscricoes.telefone_responsavel (Telefone do Responsável)',
            ];

            $colunas['Inscrições — Status, Pontuação e Ranking'] = [
                'status_inscricao'        => 'status_inscricoes.nome (Status da Inscrição)',
                'etapa_atual'             => 'inscricoes.etapa_atual (Etapa Atual)',
                'origem_inscricao'        => 'inscricoes.origem (Origem da Inscrição)',
                'data_inscricao'          => 'inscricoes.data_inscricao (Data da Inscrição)',
                'pontuacao_total'         => 'inscricoes.pontuacao_total (Pontuação Total)',
                'posicao_ranking_geral'   => 'inscricoes.posicao_ranking_geral (Ranking Geral)',
                'posicao_ranking_turma'   => 'inscricoes.posicao_ranking (Ranking da Turma)',
                'posicao_ranking_unidade' => 'inscricoes.posicao_ranking_unidade (Ranking da Unidade)',
                'posicao_ranking_curso'   => 'inscricoes.posicao_ranking_curso (Ranking do Curso)',
            ];

            $colunas['Curso e Turno'] = [
                'curso'           => 'cursos.nome (Nome do Curso)',
                'curso_id'        => 'cursos.id (ID do Curso)',
                'curso_slug'      => 'cursos.slug (Slug do Curso)',
                'curso_resumo'    => 'cursos.resumo (Resumo do Curso)',
                'curso_aplicacao' => 'cursos.aplicacao (Aplicação do Curso)',
                'curso_status'    => 'cursos.status (Status do Curso)',
                'modelo'          => 'dados_dinamicos.modelo (Modelo Presencial/EAD)',
                'turno'           => 'turnos.nome (Nome do Turno)',
                'turno_inicio'    => 'turnos.horario_inicio (Início do Turno)',
                'turno_fim'       => 'turnos.horario_fim (Fim do Turno)',
                'turno_horario'   => 'Horário Completo do Turno',
                'turma_vagas'     => 'ofertas_vagas.vagas (Vagas da Turma)',
                'turma_idade_min' => 'ofertas_vagas.idade_min (Idade Mínima)',
                'turma_idade_max' => 'ofertas_vagas.idade_max (Idade Máxima)',
                'dica_curso'      => 'cursos.dica_curso (Dica do Curso)',
            ];

            $colunas['Unidade / Polo'] = [
                'unidade'             => 'unidades.nome (Nome da Unidade)',
                'unidade_id'          => 'unidades.id (ID da Unidade)',
                'endereco'            => 'unidades.endereco (Endereço Completo da Unidade)',
                'unidade_logradouro'  => 'unidades.logradouro (Rua da Unidade)',
                'unidade_numero'      => 'unidades.numero (Número da Unidade)',
                'unidade_complemento' => 'unidades.complemento (Complemento da Unidade)',
                'unidade_bairro'      => 'unidades.bairro (Bairro da Unidade)',
                'unidade_cidade'      => 'unidades.cidade (Cidade da Unidade)',
                'unidade_estado'      => 'unidades.estado (UF da Unidade)',
                'unidade_cep'         => 'unidades.cep (CEP da Unidade)',
                'unidade_email'       => 'unidades.email (E-mail da Unidade)',
                'unidade_telefone'    => 'unidades.telefone (Telefone da Unidade)',
            ];

            $colunasCiclo = [
                'ciclo'                    => 'ciclos.nome (Nome do Ciclo)',
                'ciclo_ano'                => 'ciclos.ano (Ano do Ciclo)',
                'ciclo_semestre'           => 'ciclos.semestre (Semestre do Ciclo)',
                'prazo_inscricao'          => 'Prazo de Inscrição (Abertura até Encerramento)',
                'prazo_inscricao_inicio'   => 'ciclos.data_inicio (Abertura das Inscrições)',
                'prazo_inscricao_fim'      => 'ciclos.data_fim (Encerramento das Inscrições)',
                'periodo_matricula'        => 'Período de Matrículas (Início até Fim)',
                'periodo_matricula_inicio' => 'ciclos.data_inicio_matricula (Início Matrículas)',
                'periodo_matricula_fim'    => 'ciclos.data_fim_matricula (Fim Matrículas)',
                'fase_atual_nome'          => 'Fase Atual Liberada (Ciclo Ativo)',
                'fase_1_liberacao'         => '1ª Fase — Data de Liberação (Ciclo Ativo)',
                'fase_2_liberacao'         => '2ª Fase — Data de Liberação (Ciclo Ativo)',
                'fase_3_liberacao'         => '3ª Fase — Data de Liberação (Ciclo Ativo)',
            ];

            $ciclosAtivos = class_exists(\App\Models\Ciclo::class)
                ? \App\Models\Ciclo::with(['fases' => fn($q) => $q->orderBy('data_liberacao')])
                    ->where('status', true)
                    ->orderByDesc('id')
                    ->get(['id', 'nome', 'tipo_ciclo', 'slug_projeto', 'slug', 'datas_metricas'])
                : collect();

            foreach ($ciclosAtivos as $cAtivo) {
                foreach ($cAtivo->fases as $fase) {
                    $slugFase = Str::slug($fase->nome, '_');
                    if ($slugFase !== '') {
                        $colunasCiclo["fase_{$slugFase}_liberacao"]    = "Fase '{$fase->nome}' — Liberação (Ciclo Ativo)";
                        $colunasCiclo["fase_{$slugFase}_encerramento"] = "Fase '{$fase->nome}' — Encerramento (Ciclo Ativo)";
                    }
                }

                $datasMetricas = is_string($cAtivo->datas_metricas)
                    ? (json_decode($cAtivo->datas_metricas, true) ?: [])
                    : (is_array($cAtivo->datas_metricas) ? $cAtivo->datas_metricas : []);

                foreach ($datasMetricas as $dm) {
                    $nomeDm = trim((string) ($dm['nome'] ?? ''));
                    if ($nomeDm === '') {
                        continue;
                    }
                    $slugDm = Str::slug($nomeDm, '_');
                    $colunasCiclo["data_metrica_{$slugDm}"]        = "Data Métrica '{$nomeDm}' (Intervalo Completo)";
                    $colunasCiclo["data_metrica_{$slugDm}_inicio"] = "Data Métrica '{$nomeDm}' (De)";
                    $colunasCiclo["data_metrica_{$slugDm}_fim"]    = "Data Métrica '{$nomeDm}' (Até)";
                }
            }

            $colunas['Ciclo, Prazos e Fases (Ciclo Ativo)'] = $colunasCiclo;

            $colunas['Estudante e Programa Aprendiz'] = [
                'estudante_id'          => 'students.id (ID do Estudante)',
                'estudante_nome'        => 'students.name (Nome do Estudante)',
                'estudante_email'       => 'students.email (E-mail do Estudante)',
                'estudante_status'      => 'students.is_active (Status do Estudante)',
                'estudante_matriculado' => 'students.matriculado (Situação de Matrícula)',
                'aprendiz_empresa'      => 'empresas.nome_fantasia (Empresa Aprendiz)',
                'aprendiz_razao_social' => 'empresas.razao_social (Razão Social Empresa)',
                'aprendiz_cnpj'         => 'empresas.cnpj (CNPJ Empresa Aprendiz)',
            ];

            $colunas['Links e Acessos do Sistema'] = [
                'link_matricula_url'        => 'URL Direta do Portal de Matrícula (Texto p/ WhatsApp)',
                'link_retomada_url'         => 'URL Direta de Retomada da Inscrição (Texto p/ WhatsApp)',
                'link_assinatura'           => 'URL Direta de Assinatura de Contrato',
                'link_login'                => 'URL de Login do Sistema / Portal do Aluno',
                'link_painel'               => 'URL da Central de Solicitações (/solicitacoes)',
                'email_acesso'              => 'E-mail de Acesso (Usuário / Estudante)',
                'grupo'                     => 'Grupo / Perfil de Acesso (Role do Usuário)',
                'senha_provisoria'          => 'Senha Provisória Gerada (Usuário / Estudante)',
                'documentos_exigidos_lista' => 'Lista de Documentos Exigidos do Ciclo',
            ];

            if (class_exists(\App\Models\Formulario::class)) {
                $formularios = \App\Models\Formulario::where('status', true)
                    ->whereNotNull('slug')
                    ->orderBy('titulo')
                    ->get(['id', 'titulo', 'slug', 'tipo']);

                foreach ($formularios as $form) {
                    $tipoFmt = strtoupper((string) ($form->tipo ?: 'GERAL'));
                    $colunas['Links de Formulários Cadastrados']['formulario_url:' . $form->id] = "[{$tipoFmt}] {$form->titulo} (/f/{$form->slug})";
                }
            }

            foreach ($ciclosAtivos as $ciclo) {
                $isCustom       = ($ciclo->tipo_ciclo ?? 'regular') === 'customizado';
                $slugCiclo      = $ciclo->slug_projeto ?: $ciclo->slug;
                $caminhoPreview = ($isCustom && !empty($slugCiclo)) ? "/inscricao/{$slugCiclo}" : '/inscricao';
                $colunas['Links de Formulários Cadastrados']['ciclo_url:' . $ciclo->id] = "[INSCRIÇÃO] {$ciclo->nome} ({$caminhoPreview})";
            }

            if (class_exists(\App\Models\CampoFormulario::class)) {
                $camposDin = \App\Models\CampoFormulario::whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'spacer', 'link'])
                    ->select('name', 'label')
                    ->distinct()
                    ->orderBy('name')
                    ->limit(120)
                    ->get();

                if ($camposDin->isNotEmpty()) {
                    foreach ($camposDin as $c) {
                        $labelLimpo = trim(strip_tags((string) $c->label)) ?: $c->name;
                        $colunas['Campos Dinâmicos do Formulário (dados_dinamicos)']['dinamico:' . $c->name] = "dados_dinamicos.{$c->name} ({$labelLimpo})";
                    }
                }
            }

            return $colunas;
        });
    }

    public static function extrairVariaveisDoCorpo(?string $corpo): array
    {
        if (empty($corpo)) {
            return [];
        }

        $textoLimpo = str_replace("\xE2\x80\x8B", '', $corpo);
        $clean      = strip_tags(html_entity_decode($textoLimpo, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('/(?:\{\{|\[)\s*([a-zA-Z0-9_]+)\s*(?:\}\}|\])/u', $clean, $matches);

        $variaveis = [];
        foreach ($matches[1] ?? [] as $v) {
            if (!in_array($v, $variaveis, true)) {
                $variaveis[] = $v;
            }
        }

        return $variaveis;
    }

    private static function construirMapaValores($inscricao = null, array $dadosExtras = [], bool $autoLink = true): array
    {
        $tags = [];

        foreach (self::obterVariaveisGlobais() as $gKey => $gInfo) {
            $gVal = (string) ($gInfo['valor'] ?? '');
            if ($autoLink && preg_match('/^https?:\/\/[^\s<>"\']+$/i', trim($gVal))) {
                $urlTrim = trim($gVal);
                $tags[strtolower((string) $gKey)] = '<a href="' . $urlTrim . '" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:bold;text-decoration:underline;word-break:break-all;">' . $urlTrim . '</a>';
            } else {
                $tags[strtolower((string) $gKey)] = $gVal;
            }
        }

        if ($inscricao && method_exists($inscricao, 'loadMissing')) {
            $inscricao->loadMissing(['curso', 'unidade', 'turno', 'ciclo', 'statusInscricao']);
        }

        $botaoMatricula  = '';
        $urlMatricula    = url('/matricula');
        $botaoRetomada   = '';
        $urlRetomada     = url('/inscricao');
        $urlAssinatura   = url('/matricula#assinatura');
        $botaoAssinatura = '';

        if ($inscricao) {
            if (empty($inscricao->token_matricula)) {
                $inscricao->token_matricula = Str::random(60);
                $inscricao->save();
            }

            $urlMatricula    = route('matricula.portal', ['token' => $inscricao->token_matricula]);
            $urlAssinatura   = $urlMatricula . '#assinatura';
            $botaoMatricula  = '<a href="' . $urlMatricula . '" target="_blank" rel="noopener noreferrer" style="display:inline-block;background:#8b5cf6;color:#ffffff;font-family:sans-serif;font-size:14px;font-weight:bold;padding:10px 25px;border-radius:6px;text-decoration:none;">Acessar Portal de Matrícula</a>';
            $botaoAssinatura = '<a href="' . $urlAssinatura . '" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:bold;text-decoration:underline;word-break:break-all;">' . $urlAssinatura . '</a>';

            $urlRetomada   = route('inscricao.retomar', Crypt::encrypt($inscricao->id));
            $botaoRetomada = '<a href="' . $urlRetomada . '" target="_blank" rel="noopener noreferrer" style="display:inline-block;background:#8b5cf6;color:#ffffff;font-family:sans-serif;font-size:14px;font-weight:bold;padding:10px 25px;border-radius:6px;text-decoration:none;">Continuar Minha Inscrição</a>';
        }

        $urlPainel  = $dadosExtras['link_painel'] ?? url('/solicitacoes');
        $linkPainel = '<a href="' . $urlPainel . '" target="_blank" rel="noopener noreferrer" style="display:inline-block;background:#374151;color:#ffffff;font-family:sans-serif;font-size:14px;font-weight:bold;padding:10px 25px;border-radius:6px;text-decoration:none;">Acessar Painel Central</a>';

        $urlLogin  = $dadosExtras['link_login'] ?? url('/login');
        $linkLogin = '<a href="' . $urlLogin . '" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:bold;text-decoration:underline;word-break:break-all;">' . $urlLogin . '</a>';

        $dinamicos = $inscricao
            ? (is_array($inscricao->dados_dinamicos) ? $inscricao->dados_dinamicos : (json_decode($inscricao->dados_dinamicos ?? '{}', true) ?: []))
            : [];

        $nomeCompleto = $inscricao ? trim((string) $inscricao->nome) : ($dadosExtras['nome'] ?? 'Candidato');
        $partesNome   = explode(' ', $nomeCompleto);
        $primeiroNome = $partesNome[0] ?? 'Candidato';
        $nomeSocial   = $inscricao ? trim((string) ($inscricao->nome_social ?? '')) : '';
        $nomeExibicao = $nomeSocial !== '' ? $nomeSocial : $nomeCompleto;

        $emailFallback = $dadosExtras['email_acesso']
            ?? $dadosExtras['email']
            ?? ($inscricao->email ?? '');

        $idadeCalculada = '';
        if ($inscricao && !empty($inscricao->data_nascimento)) {
            try {
                $idadeCalculada = (string) Carbon::parse($inscricao->data_nascimento)->age;
            } catch (\Throwable $e) {
                $idadeCalculada = '';
            }
        }

        $enderecoCandidato = '';
        if ($inscricao) {
            $partesEnd = array_filter([
                $inscricao->logradouro,
                $inscricao->numero,
                $inscricao->complemento,
                $inscricao->bairro,
                $inscricao->cidade,
                $inscricao->estado,
                $inscricao->cep,
            ]);
            $enderecoCandidato = implode(', ', $partesEnd);
        }

        $origemLabel = match ($inscricao->origem ?? '') {
            'importacao' => 'Importação',
            'manual'     => 'Cadastro Manual',
            'formulario' => 'Formulário Web',
            default      => (string) ($inscricao->origem ?? ''),
        };

        $unidadeObj      = $inscricao?->unidade;
        $enderecoUnidade = 'Endereço não cadastrado';
        if ($unidadeObj) {
            if (!empty($unidadeObj->endereco)) {
                $enderecoUnidade = $unidadeObj->endereco;
            } else {
                $rua = $unidadeObj->logradouro ?? '';
                $num = $unidadeObj->numero ?? 'S/N';
                if ($rua) {
                    $enderecoUnidade = "{$rua}, {$num}";
                }
            }
        }

        $cursoObj     = $inscricao?->curso;
        $turnoObj     = $inscricao?->turno;
        $turnoInicio  = ($turnoObj && !empty($turnoObj->horario_inicio)) ? self::formatarDataHora($turnoObj->horario_inicio, 'H:i') : '';
        $turnoFim     = ($turnoObj && !empty($turnoObj->horario_fim)) ? self::formatarDataHora($turnoObj->horario_fim, 'H:i') : '';
        $turnoHorario = ($turnoInicio !== '' && $turnoFim !== '') ? "{$turnoInicio} às {$turnoFim}" : ($turnoInicio ?: $turnoFim);

        $ofertaVaga = ($inscricao && $inscricao->ciclo_id && $inscricao->unidade_id && $inscricao->curso_id && $inscricao->turno_id)
            ? self::obterOfertaVagaCache((int) $inscricao->ciclo_id, (int) $inscricao->unidade_id, (int) $inscricao->curso_id, (int) $inscricao->turno_id)
            : null;

        $cicloInscricao = $inscricao?->ciclo;
        $cicloAtivo     = self::obterCicloAtivoParaDisparo($inscricao);
        $cicloRefPrazos = $cicloInscricao ?: $cicloAtivo;

        $prazoInscInicio  = self::formatarDataHora($cicloRefPrazos?->data_inicio);
        $prazoInscFim     = self::formatarDataHora($cicloRefPrazos?->data_fim);
        $prazoInscricao   = ($prazoInscInicio !== '' && $prazoInscFim !== '') ? "{$prazoInscInicio} até {$prazoInscFim}" : '';
        $matInicio        = self::formatarDataHora($cicloRefPrazos?->data_inicio_matricula);
        $matFim           = self::formatarDataHora($cicloRefPrazos?->data_fim_matricula);
        $periodoMatricula = ($matInicio !== '' && $matFim !== '') ? "{$matInicio} até {$matFim}" : ($matInicio ?: '');

        // Reaproveita $dadosExtras['student'] quando já pré-carregado em lote
        $studentObj = ($dadosExtras['student'] ?? null) instanceof \App\Modules\Student\Domain\Models\Student
            ? $dadosExtras['student']
            : null;

        if (!$studentObj && class_exists(\App\Modules\Student\Domain\Models\Student::class)) {
            if ($inscricao && $inscricao->student_id) {
                $studentObj = \App\Modules\Student\Domain\Models\Student::with('empresa')->find($inscricao->student_id);
            } elseif ($inscricao && !empty($inscricao->email)) {
                $studentObj = \App\Modules\Student\Domain\Models\Student::with('empresa')
                    ->whereRaw('LOWER(email) = ?', [strtolower(trim((string) $inscricao->email))])
                    ->first();
            }
        }
        $empresaObj = $studentObj?->empresa;

        $docsExigidosLista = $cicloRefPrazos ? self::obterDocsExigidosCicloCache((int) $cicloRefPrazos->id) : '';

        $tags = array_merge($tags, [
            'inscricao_id'              => $inscricao ? (string) $inscricao->id : '',
            'nome'                      => $nomeCompleto,
            'nome_candidato'            => $nomeCompleto,
            'primeiro_nome'             => $primeiroNome,
            'possui_nome_social'        => $inscricao ? ($inscricao->possui_nome_social ? 'Sim' : 'Não') : '',
            'nome_social'               => $nomeSocial,
            'nome_exibicao'             => $nomeExibicao,
            'cpf'                       => $inscricao ? (string) ($inscricao->cpf ?? '') : '',
            'cpf_candidato'             => $inscricao ? (string) ($inscricao->cpf ?? '') : '',
            'email'                     => $emailFallback,
            'email_acesso'              => $emailFallback,
            'celular'                   => $inscricao ? (string) ($inscricao->celular ?? '') : '',
            'data_nascimento'           => self::formatarDataHora($inscricao?->data_nascimento, 'd/m/Y'),
            'idade'                     => $idadeCalculada,
            'cep'                       => $inscricao ? (string) ($inscricao->cep ?? '') : '',
            'logradouro'                => $inscricao ? (string) ($inscricao->logradouro ?? '') : '',
            'numero'                    => $inscricao ? (string) ($inscricao->numero ?? '') : '',
            'complemento'               => $inscricao ? (string) ($inscricao->complemento ?? '') : '',
            'bairro'                    => $inscricao ? (string) ($inscricao->bairro ?? '') : '',
            'cidade'                    => $inscricao ? (string) ($inscricao->cidade ?? '') : '',
            'estado'                    => $inscricao ? (string) ($inscricao->estado ?? '') : '',
            'regiao'                    => $inscricao ? (string) ($inscricao->regiao ?? '') : '',
            'endereco_candidato'        => $enderecoCandidato,
            'possui_deficiencia'        => $inscricao ? (string) ($inscricao->possui_deficiencia ?? '') : '',
            'natureza_deficiencia'      => $inscricao ? (string) ($inscricao->natureza_deficiencia ?? '') : '',
            'nome_responsavel'          => $inscricao ? (string) ($inscricao->nome_responsavel ?? '') : '',
            'telefone_responsavel'      => $inscricao ? (string) ($inscricao->telefone_responsavel ?? '') : '',
            'status_inscricao'          => (string) ($inscricao?->statusInscricao?->nome ?? ''),
            'etapa_atual'               => $inscricao ? ($inscricao->etapa_atual == 99 ? 'Finalizado' : (string) $inscricao->etapa_atual) : '',
            'origem_inscricao'          => $origemLabel,
            'data_inscricao'            => $inscricao ? self::formatarDataHora($inscricao->data_inscricao ?? $inscricao->created_at) : '',
            'pontuacao_total'           => $inscricao ? (string) ($inscricao->pontuacao_total ?? 0) : '',
            'posicao_ranking_geral'     => $inscricao && $inscricao->posicao_ranking_geral ? (string) $inscricao->posicao_ranking_geral : '',
            'posicao_ranking_turma'     => $inscricao && $inscricao->posicao_ranking ? (string) $inscricao->posicao_ranking : '',
            'posicao_ranking_unidade'   => $inscricao && $inscricao->posicao_ranking_unidade ? (string) $inscricao->posicao_ranking_unidade : '',
            'posicao_ranking_curso'     => $inscricao && $inscricao->posicao_ranking_curso ? (string) $inscricao->posicao_ranking_curso : '',
            'curso'                     => $cursoObj ? (string) $cursoObj->nome : 'Sem Curso Vinculado',
            'curso_aprovado'            => $cursoObj ? (string) $cursoObj->nome : 'Sem Curso Vinculado',
            'curso_id'                  => $cursoObj ? (string) $cursoObj->id : '',
            'curso_slug'                => $cursoObj ? (string) ($cursoObj->slug ?? '') : '',
            'curso_resumo'              => $cursoObj ? (string) ($cursoObj->resumo ?? '') : '',
            'curso_aplicacao'           => $cursoObj ? (string) ($cursoObj->aplicacao ?? '') : '',
            'curso_status'              => $cursoObj ? (string) ($cursoObj->status ?? '') : '',
            'dica_curso'                => $cursoObj ? (string) ($cursoObj->dica_curso ?? '') : '',
            'modelo'                    => (string) ($dinamicos['modelo'] ?? 'Presencial'),
            'turno'                     => $turnoObj ? (string) $turnoObj->nome : 'Turno não definido',
            'turno_inicio'              => $turnoInicio,
            'turno_fim'                 => $turnoFim,
            'turno_horario'             => $turnoHorario,
            'turma_vagas'               => $ofertaVaga ? (string) $ofertaVaga['vagas'] : '',
            'turma_idade_min'           => $ofertaVaga && $ofertaVaga['idade_min'] !== null ? (string) $ofertaVaga['idade_min'] : '',
            'turma_idade_max'           => $ofertaVaga && $ofertaVaga['idade_max'] !== null ? (string) $ofertaVaga['idade_max'] : '',
            'unidade'                   => $unidadeObj ? (string) $unidadeObj->nome : 'Unidade não definida',
            'unidade_id'                => $unidadeObj ? (string) $unidadeObj->id : '',
            'endereco'                  => $enderecoUnidade,
            'unidade_logradouro'        => $unidadeObj ? (string) ($unidadeObj->logradouro ?? '') : '',
            'unidade_numero'            => $unidadeObj ? (string) ($unidadeObj->numero ?? '') : '',
            'unidade_complemento'       => $unidadeObj ? (string) ($unidadeObj->complemento ?? '') : '',
            'unidade_bairro'            => $unidadeObj ? (string) ($unidadeObj->bairro ?? '') : '',
            'unidade_cidade'            => $unidadeObj ? (string) ($unidadeObj->cidade ?? '') : '',
            'unidade_estado'            => $unidadeObj ? (string) ($unidadeObj->estado ?? '') : '',
            'unidade_cep'               => $unidadeObj ? (string) ($unidadeObj->cep ?? '') : '',
            'unidade_email'             => $unidadeObj ? (string) ($unidadeObj->email ?? '') : '',
            'unidade_telefone'          => $unidadeObj ? (string) ($unidadeObj->telefone ?? '') : '',
            'ciclo'                     => $cicloRefPrazos ? (string) $cicloRefPrazos->nome : '',
            'ciclo_ano'                 => $cicloRefPrazos ? (string) ($cicloRefPrazos->ano ?? '') : '',
            'ciclo_semestre'            => $cicloRefPrazos ? (string) ($cicloRefPrazos->semestre ?? '') : '',
            'prazo_inscricao'           => $prazoInscricao,
            'prazo_inscricao_inicio'    => $prazoInscInicio,
            'prazo_inscricao_fim'       => $prazoInscFim,
            'periodo_matricula'         => $periodoMatricula,
            'periodo_matricula_inicio'  => $matInicio,
            'periodo_matricula_fim'     => $matFim,
            'fase_atual_nome'           => $cicloAtivo ? (string) ($cicloAtivo->fase_atual_nome ?? '') : '',
            'estudante_id'              => $studentObj ? (string) $studentObj->id : '',
            'estudante_nome'            => $studentObj ? (string) $studentObj->name : $nomeCompleto,
            'estudante_email'           => $studentObj ? (string) $studentObj->email : $emailFallback,
            'estudante_status'          => $studentObj ? ($studentObj->is_active ? 'Ativo' : 'Inativo') : '',
            'estudante_matriculado'     => $studentObj ? ($studentObj->matriculado ? 'Matriculado' : 'Pendente') : '',
            'aprendiz_empresa'          => $empresaObj ? (string) ($empresaObj->nome_fantasia ?? $empresaObj->razao_social ?? '') : '',
            'aprendiz_razao_social'     => $empresaObj ? (string) ($empresaObj->razao_social ?? '') : '',
            'aprendiz_cnpj'             => $empresaObj ? (string) ($empresaObj->cnpj ?? '') : '',
            'grupo'                     => $dadosExtras['grupo'] ?? 'Usuário',
            'link_matricula'            => $autoLink ? $botaoMatricula : $urlMatricula,
            'link_matricula_url'        => $urlMatricula,
            'link_retomada'             => $autoLink ? $botaoRetomada : $urlRetomada,
            'link_retomada_url'         => $urlRetomada,
            'link_assinatura'           => $autoLink ? $botaoAssinatura : $urlAssinatura,
            'nome_solicitante'          => $dadosExtras['nome_solicitante'] ?? 'Sistema',
            'justificativa'             => $dadosExtras['justificativa'] ?? 'Não informada.',
            'link_painel'               => $autoLink ? $linkPainel : $urlPainel,
            'link_login'                => $autoLink ? $linkLogin : $urlLogin,
            'senha_provisoria'          => $dadosExtras['senha_provisoria'] ?? 'Senha não gerada.',
            'documentos_exigidos_lista' => $docsExigidosLista,
        ]);

        if ($cicloAtivo && class_exists(\App\Models\FormularioFase::class)) {
            $fasesAtivas = self::obterFasesCicloCache((int) $cicloAtivo->id);

            foreach ($fasesAtivas as $idx => $fase) {
                $libFmt = self::formatarDataHora($fase->data_liberacao);
                $encFmt = self::formatarDataHora($fase->data_encerramento);
                $num    = $idx + 1;

                $tags["fase_{$num}_liberacao"]    = $libFmt;
                $tags["fase_{$num}_encerramento"] = $encFmt;

                $slugFase = Str::slug($fase->nome, '_');
                if ($slugFase !== '') {
                    $tags["fase_{$slugFase}_liberacao"]    = $libFmt;
                    $tags["fase_{$slugFase}_encerramento"] = $encFmt;
                }
            }
        }

        $cicloMetricas = ($cicloAtivo && !empty($cicloAtivo->datas_metricas)) ? $cicloAtivo : $cicloRefPrazos;
        if ($cicloMetricas) {
            $datasMetricas = is_string($cicloMetricas->datas_metricas)
                ? (json_decode($cicloMetricas->datas_metricas, true) ?: [])
                : (is_array($cicloMetricas->datas_metricas) ? $cicloMetricas->datas_metricas : []);

            foreach ($datasMetricas as $idx => $dm) {
                $iniDm = self::formatarDataHora($dm['data_inicio'] ?? null);
                $fimDm = self::formatarDataHora($dm['data_fim'] ?? null);
                $intDm = ($iniDm !== '' && $fimDm !== '') ? "{$iniDm} até {$fimDm}" : $iniDm;
                $num   = $idx + 1;

                $tags["data_metrica_{$num}"]        = $intDm;
                $tags["data_metrica_{$num}_inicio"] = $iniDm;
                $tags["data_metrica_{$num}_fim"]    = $fimDm;

                $slugDm = Str::slug((string) ($dm['nome'] ?? ''), '_');
                if ($slugDm !== '') {
                    $tags["data_metrica_{$slugDm}"]        = $intDm;
                    $tags["data_metrica_{$slugDm}_inicio"] = $iniDm;
                    $tags["data_metrica_{$slugDm}_fim"]    = $fimDm;
                }
            }
        }

        foreach ($dinamicos as $kDin => $vDin) {
            $kNorm = strtolower((string) $kDin);
            if (!array_key_exists($kNorm, $tags) && !is_object($vDin)) {
                $tags[$kNorm] = is_array($vDin) ? implode(', ', array_filter($vDin, 'is_scalar')) : (string) $vDin;
            }
        }

        if (is_array($dadosExtras)) {
            foreach ($dadosExtras as $chave => $valor) {
                if (!is_array($valor) && !is_object($valor)) {
                    $strVal = (string) $valor;
                    if ($autoLink && preg_match('/^https?:\/\/[^\s<>"\']+$/i', trim($strVal))) {
                        $urlTrim = trim($strVal);
                        $tags[strtolower((string) $chave)] = '<a href="' . $urlTrim . '" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:bold;text-decoration:underline;word-break:break-all;">' . $urlTrim . '</a>';
                    } else {
                        $tags[strtolower((string) $chave)] = $valor;
                    }
                }
            }
        }

        return $tags;
    }

    public static function resolverValorColuna(string $coluna, $inscricao = null, array $dadosExtras = []): string
    {
        $coluna = trim($coluna, "{}[] \t\n\r\0\x0B");

        if (str_starts_with($coluna, 'global:')) {
            $chaveGlobal = strtolower(substr($coluna, 7));
            $globais     = self::obterVariaveisGlobais();

            return (string) ($globais[$chaveGlobal]['valor'] ?? ($dadosExtras[$chaveGlobal] ?? ''));
        }

        if (str_starts_with($coluna, 'dinamico:')) {
            $chaveDin  = substr($coluna, 9);
            $dinamicos = $inscricao
                ? (is_array($inscricao->dados_dinamicos) ? $inscricao->dados_dinamicos : (json_decode($inscricao->dados_dinamicos ?? '{}', true) ?: []))
                : [];
            $val = $dinamicos[$chaveDin] ?? $dadosExtras[$chaveDin] ?? '';

            return is_array($val) ? implode(', ', $val) : (string) $val;
        }

        if (str_starts_with($coluna, 'formulario_url:') || preg_match('/^link_formulario_(\d+)$/i', $coluna)) {
            $formId = str_starts_with($coluna, 'formulario_url:')
                ? (int) substr($coluna, 15)
                : (int) preg_replace('/\D/', '', $coluna);

            return Cache::remember("com_parser_form_url_{$formId}_v1", 300, function () use ($formId) {
                $form = class_exists(\App\Models\Formulario::class)
                    ? \App\Models\Formulario::select(['id', 'slug'])->find($formId)
                    : null;

                return ($form && !empty($form->slug)) ? url('/f/' . $form->slug) : url('/');
            });
        }

        if (str_starts_with($coluna, 'ciclo_url:') || preg_match('/^link_ciclo_(\d+)$/i', $coluna)) {
            $cicloId = str_starts_with($coluna, 'ciclo_url:')
                ? (int) substr($coluna, 10)
                : (int) preg_replace('/\D/', '', $coluna);

            return Cache::remember("com_parser_ciclo_url_{$cicloId}_v1", 300, function () use ($cicloId) {
                $ciclo = class_exists(\App\Models\Ciclo::class)
                    ? \App\Models\Ciclo::select(['id', 'tipo_ciclo', 'slug_projeto', 'slug'])->find($cicloId)
                    : null;
                if ($ciclo) {
                    $isCustom  = ($ciclo->tipo_ciclo ?? 'regular') === 'customizado';
                    $slugCiclo = $ciclo->slug_projeto ?: $ciclo->slug;

                    return ($isCustom && !empty($slugCiclo))
                        ? url('/inscricao/' . $slugCiclo)
                        : url('/inscricao');
                }

                return url('/inscricao');
            });
        }

        $mapaValores = self::construirMapaValores($inscricao, $dadosExtras, false);
        $chaveLower  = strtolower($coluna);

        if (array_key_exists($chaveLower, $mapaValores) && $mapaValores[$chaveLower] !== '') {
            return (string) $mapaValores[$chaveLower];
        }

        if ($inscricao) {
            if (isset($inscricao->{$coluna}) && !is_array($inscricao->{$coluna}) && !is_object($inscricao->{$coluna})) {
                return (string) $inscricao->{$coluna};
            }
            $dinamicos = is_array($inscricao->dados_dinamicos)
                ? $inscricao->dados_dinamicos
                : (json_decode($inscricao->dados_dinamicos ?? '{}', true) ?: []);
            if (isset($dinamicos[$coluna])) {
                return is_array($dinamicos[$coluna]) ? implode(', ', $dinamicos[$coluna]) : (string) $dinamicos[$coluna];
            }
        }

        return (string) ($dadosExtras[$coluna] ?? '');
    }

    public static function montarBodyParametersSuri($template, $inscricao = null, array $dadosExtras = [], array $mapaSobrescrito = []): array
    {
        $cfgSuri = is_array($template->configuracoes_suri)
            ? $template->configuracoes_suri
            : (json_decode($template->configuracoes_suri ?? '{}', true) ?: []);

        $mapaTemplate = is_array($cfgSuri['variable_map'] ?? null) ? $cfgSuri['variable_map'] : [];
        $exemplos     = is_array($cfgSuri['body_examples'] ?? null) ? $cfgSuri['body_examples'] : [];

        $variaveis = self::extrairVariaveisDoCorpo($template->corpo ?? '');

        if (empty($variaveis)) {
            if (!empty($mapaSobrescrito)) {
                $variaveis = array_keys($mapaSobrescrito);
            } elseif (!empty($mapaTemplate)) {
                $variaveis = array_keys($mapaTemplate);
            } elseif (!empty($exemplos)) {
                $variaveis = array_keys($exemplos);
            }
        }

        if (empty($variaveis)) {
            return [];
        }

        $bodyParameters = [];

        foreach ($variaveis as $varKey) {
            $colunaAlvo = $mapaSobrescrito[$varKey]
                ?? $mapaTemplate[$varKey]
                ?? (is_numeric($varKey) ? 'nome' : $varKey);

            $valorResolvido = trim(self::resolverValorColuna((string) $colunaAlvo, $inscricao, $dadosExtras));

            if ($valorResolvido === '') {
                $valorResolvido = (string) ($exemplos[$varKey] ?? ($inscricao->nome ?? 'Candidato'));
            }

            $bodyParameters[] = $valorResolvido;
        }

        return array_values($bodyParameters);
    }

    public static function parseTexto($texto, $inscricao = null, $dadosExtras = [], $template = null)
    {
        if (empty($texto)) {
            return '';
        }

        $mapa = is_array($dadosExtras['variaveis_mapeadas'] ?? null) ? $dadosExtras['variaveis_mapeadas'] : [];
        if ($template) {
            $cfgSuri = is_array($template->configuracoes_suri)
                ? $template->configuracoes_suri
                : (json_decode($template->configuracoes_suri ?? '{}', true) ?: []);
            $mapa = array_merge($cfgSuri['variable_map'] ?? [], $mapa);
        }

        foreach ($mapa as $varKey => $colunaBanco) {
            $dadosExtras[strtolower((string) $varKey)] = self::resolverValorColuna((string) $colunaBanco, $inscricao, $dadosExtras);
        }

        return self::parseTextoInterno($texto, $inscricao, $dadosExtras, true);
    }

    private static function parseTextoInterno($texto, $inscricao = null, $dadosExtras = [], bool $autoLink = true)
    {
        if (empty($texto)) {
            return '';
        }

        $texto = str_replace("\xE2\x80\x8B", '', $texto);
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $tags = self::construirMapaValores($inscricao, $dadosExtras, $autoLink);

        $texto = preg_replace_callback('/href=(["\'])\s*(?:\{\{|\[)\s*(link_[a-zA-Z0-9_]+)\s*(?:\}\}|\])\s*\1/i', function ($m) use ($inscricao, $dadosExtras) {
            $urlPura = self::resolverValorColuna($m[2], $inscricao, $dadosExtras);

            return 'href=' . $m[1] . $urlPura . $m[1];
        }, $texto);

        $resultado = preg_replace_callback('/(?:\{\{|\[)\s*([a-zA-Z0-9_]+)\s*(?:\}\}|\])/u', function ($matches) use ($tags, $inscricao, $dadosExtras, $autoLink) {
            $key = strtolower(trim($matches[1]));
            if (array_key_exists($key, $tags)) {
                return $tags[$key];
            }
            if (preg_match('/^link_(formulario|ciclo)_(\d+)$/i', $key)) {
                $urlForm = self::resolverValorColuna($key, $inscricao, $dadosExtras);

                return $autoLink
                    ? '<a href="' . $urlForm . '" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:bold;text-decoration:underline;word-break:break-all;">' . $urlForm . '</a>'
                    : $urlForm;
            }

            return $matches[0];
        }, $texto);

        return $autoLink ? self::autoLinkUrlsEmHtml($resultado) : $resultado;
    }

    public static function autoLinkUrlsEmHtml(string $html): string
    {
        if (empty($html) || (!str_contains($html, 'http://') && !str_contains($html, 'https://'))) {
            return $html;
        }

        $partes = preg_split('/(<a\b[^>]*>.*?<\/a>|<[^>]+>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($partes === false) {
            return $html;
        }

        foreach ($partes as $i => $trecho) {
            if ($trecho === '' || str_starts_with($trecho, '<')) {
                continue;
            }

            $partes[$i] = preg_replace_callback(
                '/\b(https?:\/\/[^\s<>"\']+)/i',
                function ($m) {
                    $url            = $m[1];
                    $pontuacaoFinal = '';

                    while (preg_match('/[.,;:!?)\]]$/', $url, $p)) {
                        $pontuacaoFinal = $p[0] . $pontuacaoFinal;
                        $url            = substr($url, 0, -1);
                    }

                    return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:bold;text-decoration:underline;word-break:break-all;">' . $url . '</a>' . $pontuacaoFinal;
                },
                $trecho
            );
        }

        return implode('', $partes);
    }
}