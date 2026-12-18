<?php

namespace App\Modules\Escola\UI\Livewire;

use App\Helpers\BreadcrumbHelper;
use App\Modules\Escola\Domain\Models\Escola;
use App\Modules\Escola\Infrastructure\External\ViaCepClient;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use App\Traits\WithToggleStatus;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Escolas - Administrativo')]
class EscolaManager extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    public string $modelClass = Escola::class;
    public array $breadcrumbs = [];

    // Filtros
    public string $filtro_busca = '';
    public string $filtro_tipo = '';
    public string $filtro_regiao = '';
    public string $filtro_uf = '';
    public string $filtro_status = '';

    // Modal CRUD
    public bool $modalAberto = false;
    public ?int $escolaId = null;
    public string $nome = '';
    public ?string $tipo = null;
    public ?string $cep = null;
    public ?string $logradouro = null;
    public ?string $numero = null;
    public ?string $complemento = null;
    public ?string $unidade = null;
    public ?string $bairro = null;
    public ?string $municipio = null;
    public ?string $uf = null;
    public ?string $estado = null;
    public ?string $regiao = null;
    public ?string $ibge = null;
    public ?string $gia = null;
    public ?string $ddd = null;
    public ?string $siafi = null;
    public bool $status = true;

    // Modal Detalhes
    public bool $modalDetalhesAberto = false;
    public ?Escola $escolaDetalhes = null;

    private const COLUNAS_LISTAGEM = [
        'id',
        'nome',
        'tipo',
        'cep',
        'logradouro',
        'numero',
        'bairro',
        'municipio',
        'uf',
        'regiao',
        'status',
    ];

    private const CAMPOS_ORDENACAO = [
        'id',
        'nome',
        'tipo',
        'municipio',
        'regiao',
        'cep',
        'status',
        'created_at',
    ];

    public function mount(): void
    {
        $this->autorizarTela('instituicao.escolas.listar', 'gerenciamento de escolas');
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_busca', 'filtro_tipo', 'filtro_regiao', 'filtro_uf', 'filtro_status'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_busca', 'filtro_tipo', 'filtro_regiao', 'filtro_uf', 'filtro_status']);
        $this->resetPage();
    }

    public function updatedCep(mixed $value): void
    {
        $this->resetErrorBag('cep');

        $digits = preg_replace('/\D+/', '', (string) $value);
        if (strlen($digits) !== 8) {
            return;
        }

        $dados = app(ViaCepClient::class)->consultar($digits);

        if (! $dados) {
            $this->addError('cep', 'CEP não encontrado no ViaCEP. Você pode preencher manualmente.');
            return;
        }

        $this->logradouro  = $dados['logradouro'];
        $this->complemento = $dados['complemento'];
        $this->unidade     = $dados['unidade'];
        $this->bairro      = $dados['bairro'];
        $this->municipio   = $dados['municipio'];
        $this->uf          = $dados['uf'];
        $this->estado      = $dados['estado'];
        $this->regiao      = $dados['regiao'];
        $this->ibge        = $dados['ibge'];
        $this->gia         = $dados['gia'];
        $this->ddd         = $dados['ddd'];
        $this->siafi       = $dados['siafi'];
    }

    public function abrirModal(?int $id = null): void
    {
        $permissao = $id ? 'instituicao.escolas.editar' : 'instituicao.escolas.cadastrar';
        if (! $this->autorizarAcao($permissao, $id ? 'editar escola' : 'cadastrar escola')) {
            return;
        }

        $this->resetValidation();
        $this->resetFormulario();
        $this->modalDetalhesAberto = false;

        if ($id) {
            $escola = Escola::findOrFail($id);
            $this->escolaId    = $escola->id;
            $this->nome        = $escola->nome;
            $this->tipo        = $escola->tipo;
            $this->cep         = $escola->cep_formatado;
            $this->logradouro  = $escola->logradouro;
            $this->numero      = $escola->numero;
            $this->complemento = $escola->complemento;
            $this->unidade     = $escola->unidade;
            $this->bairro      = $escola->bairro;
            $this->municipio   = $escola->municipio;
            $this->uf          = $escola->uf;
            $this->estado      = $escola->estado;
            $this->regiao      = $escola->regiao;
            $this->ibge        = $escola->ibge;
            $this->gia         = $escola->gia;
            $this->ddd         = $escola->ddd;
            $this->siafi       = $escola->siafi;
            $this->status      = (bool) $escola->status;
        }

        $this->modalAberto = true;
    }

    public function fecharModal(): void
    {
        $this->modalAberto = false;
        $this->resetValidation();
    }

    public function abrirDetalhes(int $id): void
    {
        if (! $this->autorizarAcao('instituicao.escolas.detalhar', 'visualizar detalhes da escola')) {
            return;
        }

        $this->escolaDetalhes = Escola::findOrFail($id);
        $this->modalDetalhesAberto = true;
    }

    public function fecharDetalhes(): void
    {
        $this->modalDetalhesAberto = false;
        $this->escolaDetalhes = null;
    }

    public function salvar(): void
    {
        $permissao = $this->escolaId ? 'instituicao.escolas.editar' : 'instituicao.escolas.cadastrar';
        if (! $this->autorizarAcao($permissao, 'salvar escola')) {
            return;
        }

        $validated = $this->validate([
            'nome'        => 'required|string|min:2|max:255',
            'tipo'        => 'nullable|in:estadual,municipal',
            'cep'         => ['nullable', 'regex:/^\d{5}-?\d{3}$/'],
            'logradouro'  => 'nullable|string|max:255',
            'numero'      => 'nullable|string|max:20',
            'complemento' => 'nullable|string|max:150',
            'unidade'     => 'nullable|string|max:100',
            'bairro'      => 'nullable|string|max:120',
            'municipio'   => 'nullable|string|max:120',
            'uf'          => 'nullable|string|size:2',
            'estado'      => 'nullable|string|max:60',
            'regiao'      => 'nullable|string|max:120',
            'ibge'        => 'nullable|string|max:7',
            'gia'         => 'nullable|string|max:10',
            'ddd'         => 'nullable|string|max:2',
            'siafi'       => 'nullable|string|max:10',
            'status'      => 'boolean',
        ], [
            'nome.required' => 'O nome da escola é obrigatório.',
            'tipo.in'       => 'O tipo deve ser Estadual ou Municipal.',
            'cep.regex'     => 'Informe um CEP válido com 8 dígitos.',
            'uf.size'       => 'A UF deve conter exatamente 2 letras.',
        ]);

        $dados = [];
        foreach ($validated as $campo => $valor) {
            if (is_string($valor)) {
                $limpo = trim($valor);
                $dados[$campo] = $limpo === '' ? null : $limpo;
            } else {
                $dados[$campo] = $valor;
            }
        }
        $dados['status'] = (bool) ($dados['status'] ?? true);

        if ($this->escolaId) {
            $podeStatus = feature('instituicao.escolas.status')
                && $this->usuarioTemPermissao('instituicao.escolas.status');

            if (! $podeStatus) {
                unset($dados['status']);
            }

            Escola::findOrFail($this->escolaId)->update($dados);
            $msg = 'Escola atualizada com sucesso!';
        } else {
            Escola::create($dados);
            $msg = 'Escola cadastrada com sucesso!';
        }

        $this->fecharModal();
        $this->dispatch('sucesso', msg: $msg);
    }

    public function toggleStatus($id): void
    {
        if (! $this->autorizarAcao('instituicao.escolas.status', 'alterar status da escola')) {
            return;
        }

        $this->traitToggleStatus($id);
    }

    public function excluir(int $id): void
    {
        if (! $this->autorizarAcao('instituicao.escolas.excluir', 'excluir escola')) {
            return;
        }

        Escola::findOrFail($id)->delete();

        if ($this->escolaDetalhes?->id === $id) {
            $this->fecharDetalhes();
        }

        $this->dispatch('sucesso', msg: 'Escola excluída com sucesso!');
    }

    public function getHeadersProperty(): array
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'nome', 'label' => 'Nome da Escola', 'sortable' => true],
            ['key' => 'municipio', 'label' => 'Município / UF', 'sortable' => true],
            ['key' => 'regiao', 'label' => 'Região', 'sortable' => true],
            ['key' => 'cep', 'label' => 'CEP', 'sortable' => true, 'class' => 'w-28'],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'class' => 'w-28 text-center'],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'w-32 text-right'],
        ];
    }

    private function resetFormulario(): void
    {
        $this->reset([
            'escolaId', 'nome', 'tipo', 'cep', 'logradouro', 'numero',
            'complemento', 'unidade', 'bairro', 'municipio', 'uf',
            'estado', 'regiao', 'ibge', 'gia', 'ddd', 'siafi',
        ]);
        $this->status = true;
    }

    private function obterFiltrosDistintos(): array
    {
        return Cache::remember(Escola::CACHE_FILTROS_KEY, now()->addMinutes(10), function () {
            return [
                'regioes' => Escola::query()
                    ->whereNotNull('regiao')
                    ->where('regiao', '!=', '')
                    ->distinct()
                    ->orderBy('regiao')
                    ->pluck('regiao')
                    ->all(),
                'ufs' => Escola::query()
                    ->whereNotNull('uf')
                    ->where('uf', '!=', '')
                    ->distinct()
                    ->orderBy('uf')
                    ->pluck('uf')
                    ->all(),
            ];
        });
    }

    public function render()
    {
        $busca = trim($this->filtro_busca);
        $cepNumerico = preg_replace('/\D+/', '', $busca);

        $query = Escola::query()
            ->select(self::COLUNAS_LISTAGEM)
            ->when($busca !== '', function ($q) use ($busca, $cepNumerico) {
                $q->where(function ($sub) use ($busca, $cepNumerico) {
                    $sub->where('nome', 'ilike', "%{$busca}%")
                        ->orWhere('municipio', 'ilike', "%{$busca}%")
                        ->orWhere('bairro', 'ilike', "%{$busca}%")
                        ->orWhere('regiao', 'ilike', "%{$busca}%");

                    if (strlen($cepNumerico) >= 3) {
                        $sub->orWhere('cep', 'like', "{$cepNumerico}%");
                    }
                });
            })
            ->when($this->filtro_tipo !== '', fn ($q) => $q->where('tipo', $this->filtro_tipo))
            ->when($this->filtro_regiao !== '', fn ($q) => $q->where('regiao', $this->filtro_regiao))
            ->when($this->filtro_uf !== '', fn ($q) => $q->where('uf', $this->filtro_uf))
            ->when($this->filtro_status !== '', fn ($q) => $q->where('status', (bool) $this->filtro_status));

        $campoOrdenacao = in_array($this->ordenacaoCampo, self::CAMPOS_ORDENACAO, true)
            ? $this->ordenacaoCampo
            : 'nome';
        $direcaoOrdenacao = strtolower((string) $this->ordenacaoDirecao) === 'desc' ? 'desc' : 'asc';

        $query->orderBy($campoOrdenacao, $direcaoOrdenacao)->orderBy('id', 'desc');

        $filtrosDistintos = $this->obterFiltrosDistintos();

        return view('livewire.escola.escola-manager', [
            'registros'          => $query->paginate($this->porPagina),
            'regioesDisponiveis' => $filtrosDistintos['regioes'],
            'ufsDisponiveis'     => $filtrosDistintos['ufs'],
        ]);
    }
}