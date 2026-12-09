<?php

namespace App\Modules\Period\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Ciclo;
use App\Models\CampoFormulario;
use App\Models\SystemTask;
use App\Traits\WithEditingLock;
use App\Traits\ValidaAcesso;

#[Layout('components.layouts.app')]
#[Title('Regras de Pontuação')]
class RegrasManager extends Component
{
    use WithEditingLock, ValidaAcesso;

    #[Locked]
    public int $cicloId;

    #[Locked]
    public string $cicloNome = '';

    public array $regras = [];
    public string $hashRegrasOriginais = '';
    public bool $modalRecalculoAberto = false;

    public function mount($id, ?string $slug = null)
    {
        $this->autorizarTela('inscricao.ciclo.regras', 'regras de pontuação do ciclo');

        $ciclo = Ciclo::select(['id', 'nome', 'regras_pontuacao'])->findOrFail($id);

        $this->cicloId   = (int) $ciclo->id;
        $this->cicloNome = (string) $ciclo->nome;

        // REGISTRO DE LOCK (BLOQUEIO DE EDIÇÃO SIMULTÂNEA)
        $this->resourceLockType = 'ciclo_regras';
        $this->resourceLockId   = $this->cicloId;
        $this->checkAndAcquireLock();

        $regrasDb = is_string($ciclo->regras_pontuacao)
            ? json_decode($ciclo->regras_pontuacao, true)
            : ($ciclo->regras_pontuacao ?? []);

        $this->regras = array_values(array_map(function ($regra) {
            $regra['tipo_regra'] = $regra['tipo_regra'] ?? 'padrao';
            $regra['escopo']     = $regra['escopo'] ?? 'especifico';
            return $regra;
        }, is_array($regrasDb) ? $regrasDb : []));

        $this->hashRegrasOriginais = $this->gerarHashRegras($this->regras);

        if (empty($this->regras)) {
            $this->addRegra();
        }
    }

    #[Computed]
    public function camposDisponiveis(): array
    {
        return Cache::remember("regras_campos_ciclo_{$this->cicloId}", 300, function () {
            $fixos = [
                ['name' => 'idade', 'label' => 'Idade (Calculada pela Data de Nascimento)'],
                ['name' => 'estado', 'label' => 'Estado (UF)'],
                ['name' => 'cidade', 'label' => 'Cidade'],
                ['name' => 'unidade_id', 'label' => 'Unidade Selecionada (ID)'],
                ['name' => 'curso_id', 'label' => 'Curso Selecionado (ID)'],
                ['name' => 'turno_id', 'label' => 'Turno Selecionado (ID)'],
                ['name' => 'possui_deficiencia', 'label' => 'Possui Deficiência? (sim/nao)'],
            ];

            $dinamicos = CampoFormulario::where('ciclo_id', $this->cicloId)
                ->whereNotIn('tipo', ['config', 'html', 'divider', 'media', 'social', 'spacer', 'link'])
                ->orderBy('etapa')
                ->orderBy('ordem')
                ->get(['name', 'label'])
                ->map(fn($c) => [
                    'name'  => $c->name,
                    'label' => Str::limit(strip_tags((string) $c->label), 45) . ' (Dinâmico)',
                ])
                ->all();

            return array_merge($fixos, $dinamicos);
        });
    }

    private function gerarHashRegras(array $regras): string
    {
        $normalizadas = array_values(array_map(function ($r) {
            return [
                'tipo_regra' => (string) ($r['tipo_regra'] ?? 'padrao'),
                'escopo'     => (string) ($r['escopo'] ?? 'especifico'),
                'campo'      => trim((string) ($r['campo'] ?? '')),
                'operador'   => (string) ($r['operador'] ?? '='),
                'valor'      => trim((string) ($r['valor'] ?? '')),
                'pontos'     => (float) ($r['pontos'] ?? 0),
            ];
        }, $regras));

        return md5(json_encode($normalizadas));
    }

    public function addRegra()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'adicionar regra de pontuação')) {
            return;
        }

        if ($this->isLockedByOther) {
            return;
        }

        $this->regras[] = [
            'tipo_regra' => 'padrao',
            'escopo'     => 'especifico',
            'campo'      => '',
            'operador'   => '=',
            'valor'      => '',
            'pontos'     => 0,
        ];
    }

    public function removeRegra($index)
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'remover regra de pontuação')) {
            return;
        }

        if ($this->isLockedByOther) {
            return;
        }

        unset($this->regras[$index]);
        $this->regras = array_values($this->regras);
    }

    public function salvar()
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'salvar regras de pontuação')) {
            return;
        }

        if ($this->isLockedByOther) {
            $this->dispatch('erro', msg: 'Edição bloqueada por outro utilizador.');
            return;
        }

        $rules = [
            'regras.*.tipo_regra' => 'required|in:padrao,bonus_por_acerto,multiplicador_percentual',
            'regras.*.escopo'     => 'nullable|in:todos,especifico',
            'regras.*.pontos'     => 'required|numeric',
        ];

        $messages = [
            'regras.*.tipo_regra.required' => 'Escolha o tipo de cálculo.',
            'regras.*.pontos.required'     => 'A pontuação é obrigatória.',
            'regras.*.campo.required'      => 'Escolha um campo.',
            'regras.*.valor.required'      => 'Informe o valor esperado.',
        ];

        foreach ($this->regras as $index => $regra) {
            $tipo   = $regra['tipo_regra'] ?? 'padrao';
            $escopo = $regra['escopo'] ?? 'especifico';

            if ($tipo === 'padrao' || $escopo === 'especifico') {
                $rules["regras.{$index}.campo"]    = 'required|string';
                $rules["regras.{$index}.operador"] = 'required|string';
                $rules["regras.{$index}.valor"]    = 'required|string';
            } else {
                $rules["regras.{$index}.campo"]    = 'nullable';
                $rules["regras.{$index}.operador"] = 'nullable';
                $rules["regras.{$index}.valor"]    = 'nullable';

                $this->regras[$index]['campo']    = '';
                $this->regras[$index]['operador'] = '=';
                $this->regras[$index]['valor']    = '';
            }
        }

        $this->validate($rules, $messages);

        $novoHash       = $this->gerarHashRegras($this->regras);
        $houveAlteracao = $novoHash !== $this->hashRegrasOriginais;

        $ciclo = Ciclo::select(['id', 'nome', 'regras_pontuacao'])->findOrFail($this->cicloId);
        $ciclo->update(['regras_pontuacao' => $this->regras]);

        $this->hashRegrasOriginais = $novoHash;

        $this->dispatch('sucesso', msg: 'Regras de pontuação salvas com sucesso!');

        if ($houveAlteracao) {
            $this->modalRecalculoAberto = true;
        }
    }

    public function fecharModalRecalculo(): void
    {
        $this->modalRecalculoAberto = false;
    }

    public function confirmarRecalculo(): void
    {
        if (!$this->autorizarAcao('inscricao.ciclo.regras', 'recalcular pontuação e ranking do ciclo')) {
            return;
        }

        [$trackingScore, $trackingRank] = DB::transaction(function () {
            $score = SystemTask::create([
                'user_id'            => auth()->id(),
                'tipo'               => 'inscricoes',
                'operacao'           => 'recalculo',
                'formato'            => 'system',
                'arquivo_nome'       => '1/2: Recálculo de Pontuação (' . $this->cicloNome . ')',
                'status'             => 'na_fila',
                'total_linhas'       => 0,
                'linhas_processadas' => 0,
            ]);

            $rank = SystemTask::create([
                'user_id'            => auth()->id(),
                'tipo'               => 'inscricoes',
                'operacao'           => 'ranking',
                'formato'            => 'system',
                'arquivo_nome'       => '2/2: Geração de Ranking (' . $this->cicloNome . ')',
                'status'             => 'na_fila',
                'total_linhas'       => 0,
                'linhas_processadas' => 0,
            ]);

            return [$score, $rank];
        });

        Bus::chain([
            new \App\Jobs\RecalcularPontuacoesGlobaisJob($trackingScore->id, $this->cicloId),
            new \App\Jobs\GerarRankingGlobalJob($trackingRank->id, $this->cicloId),
        ])->dispatch();

        $this->modalRecalculoAberto = false;
        $this->dispatch('tarefa-iniciada');
        $this->dispatch('sucesso', msg: 'Recálculo de pontuação e ranking iniciado! Acompanhe no Gerenciador de Integrações.');
    }

    public function render()
    {
        return view('livewire.period.regras-manager', [
            'ciclo'             => (object) ['id' => $this->cicloId, 'nome' => $this->cicloNome],
            'camposDisponiveis' => $this->camposDisponiveis,
        ]);
    }
}