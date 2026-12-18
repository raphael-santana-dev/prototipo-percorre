<?php

namespace App\Modules\Comunicacao\Services;

use App\Models\FormularioFase;
use App\Models\StatusInscricao;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CatalogoGatilhosService
{
    public const CACHE_KEY = 'comunicacao_catalogo_gatilhos_v1';

    public const GATILHOS_COM_PARAMETRO_DIAS = [
        'inscricao.fim_proximo',
        'inscricao.abandono',
        'formulario.abandono',
    ];

    /**
     * Retorna os gatilhos organizados por categoria para renderização em <optgroup>.
     *
     * @return array<string, array<string, string>>
     */
    public static function listarAgrupados(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function () {
            $grupos = [
                'Inscrição e Funil' => [
                    'inscricao.primeiro_contato' => 'Inscrição: 1º Contato Manual (Botão na Listagem de Inscrições)',
                    'inscricao.continuidade'     => 'Inscrição: Mensagem de Continuidade / Retomada (Botão na Listagem)',
                    'inscricao.criada'           => 'Inscrição: Novo Cadastro Manual (Link de Retomada)',
                    'inscricao.finalizada'       => 'Inscrição: Formulário Concluído (Etapa Finalizada)',
                    'inscricao.abandono'         => 'Inscrição: Abandono de Formulário (Todas as fases liberadas e não finalizado)',
                    'inscricao.fim_proximo'      => 'Inscrição: Quando faltar N dias para o fim do processo de inscrição',
                    'estudante.acesso_liberado'  => 'Matrícula / Estudante: Acesso ao Portal Liberado',
                ],
                'Mudança de Status da Inscrição' => [],
                'Fases e Formulários Públicos' => [
                    'formulario.abandono'      => 'Formulário Público: Abandono de Preenchimento (Não finalizado)',
                    'inscricao.fase_liberada'  => 'Inscrição: Qualquer Nova Fase Liberada (Todos os Ciclos)',
                    'formulario.fase_liberada' => 'Formulário Público: Qualquer Nova Fase Liberada',
                ],
                'Aprendizagem e Avaliações' => [
                    'aprendizagem.nova_avaliacao_equipe'  => 'Aprendizagem: Nova Avaliação (Notificar Equipe)',
                    'aprendizagem.nova_avaliacao_aluno'   => 'Aprendizagem: Nova Avaliação (Notificar Aluno)',
                    'aprendizagem.nova_avaliacao_empresa' => 'Aprendizagem: Nova Avaliação (Notificar Empresa/Gestor)',
                    'avaliacao.solicitacao_aluno'         => 'Avaliação: Aluno solicita reabertura de fase',
                    'avaliacao.solicitacao_admin'         => 'Avaliação: Professor solicita reabertura de matriz',
                ],
                'Solicitações e Usuários do Sistema' => [
                    'inscricao.solicitacao_cadastro'  => 'Coordenação: Solicitação de Cadastro de Inscrição',
                    'inscricao.solicitacao_alteracao' => 'Coordenação: Solicitação de Alteração em Ciclo Bloqueado',
                    'solicitacao.alteracao_academica' => 'Solicitações: Resposta de Alteração Acadêmica',
                    'usuario.criado'                  => 'Corporativo: Novo Cadastro de Usuário',
                    'usuario.primeiro_acesso'         => 'Criação de Usuário: Primeiro Acesso (Senha Provisória)',
                ],
            ];

            // Status dinâmicos do funil de inscrição
            if (ComunicacaoSchemaService::temTabela('status_inscricoes')) {
                $statuses = StatusInscricao::orderBy('nome')->get(['id', 'nome']);
                foreach ($statuses as $st) {
                    $slug = Str::slug($st->nome, '_');
                    $grupos['Mudança de Status da Inscrição']["inscricao.status.{$slug}"] = "Inscrição: Status alterado para '{$st->nome}'";
                }
            }

            // Fases dinâmicas cadastradas nos ciclos e formulários
            if (class_exists(FormularioFase::class) && ComunicacaoSchemaService::temTabela('formulario_fases')) {
                $fases = FormularioFase::with(['ciclo:id,nome', 'formulario:id,titulo'])
                    ->orderByDesc('id')
                    ->get(['id', 'nome', 'ciclo_id', 'formulario_id']);

                foreach ($fases as $fase) {
                    $contexto = $fase->ciclo
                        ? "Ciclo: {$fase->ciclo->nome}"
                        : ($fase->formulario ? "Formulário: {$fase->formulario->titulo}" : 'Geral');

                    $grupos['Fases e Formulários Públicos']["formulario.fase_liberada.{$fase->id}"] = "Fase Liberada: {$fase->nome} ({$contexto})";

                    $slugFase = Str::slug($fase->nome, '_');
                    if ($fase->ciclo_id) {
                        $grupos['Fases e Formulários Públicos']["inscricao.fase.{$slugFase}"] = "Inscrição - Fase Liberada: {$fase->nome}";
                    } elseif ($fase->formulario_id) {
                        $grupos['Fases e Formulários Públicos']["formulario.fase.{$slugFase}"] = "Formulário - Fase Liberada: {$fase->nome}";
                    }
                }
            }

            return array_filter($grupos, fn(array $itens) => !empty($itens));
        });
    }

    /**
     * Retorna todos os gatilhos em formato plano [chave => rótulo].
     *
     * @return array<string, string>
     */
    public static function listarFlat(): array
    {
        $flat = [];
        foreach (self::listarAgrupados() as $itens) {
            foreach ($itens as $chave => $label) {
                $flat[$chave] = $label;
            }
        }

        return $flat;
    }

    public static function exigeParametroDias(?string $gatilho): bool
    {
        return in_array((string) $gatilho, self::GATILHOS_COM_PARAMETRO_DIAS, true);
    }

    public static function obterLabel(?string $gatilho): string
    {
        if (empty($gatilho)) {
            return 'Sem gatilho';
        }

        $flat = self::listarFlat();

        return $flat[$gatilho] ?? $gatilho;
    }

    public static function limparCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}