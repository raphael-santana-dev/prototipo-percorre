<?php

namespace App\Modules\Registration\UI\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use App\Models\StatusInscricao;
use App\Models\Inscricao;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Layout('components.layouts.app')]
#[Title('Status de Inscrição - Administrativo')]
class StatusManager extends Component
{
    use WithPagination;
    use ComPadraoListagem;
    use WithToggleStatus;
    use ValidaAcesso;

    public bool $showModal = false;

    #[Locked]
    public bool $isEditMode = false;

    #[Locked]
    public ?int $statusId = null;

    #[Locked]
    public bool $isInUse = false;

    public string $filtroNome = '';

    public string $nome = '';
    public string $titulo_amigavel = '';
    public bool $visivel_estudante = true;
    public string $descricao = '';
    public string $cor = '#9CA3AF';

    public $modelClass = StatusInscricao::class;
    public array $breadcrumbs = [];

    private const COLUNAS_ORDENAVEIS = [
        'id',
        'nome',
        'titulo_amigavel',
        'visivel_estudante',
        'descricao',
    ];

    public function mount(): void
    {
        $this->autorizarTela('secretaria.status_inscricao.listar', 'status de inscrição');
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    public function updatingFiltroNome(): void
    {
        $this->resetPage();
    }

    private function limparCachesStatus(): void
    {
        $chaves = [
            'filtros_registration_arr',
            'status_inscricao_nomes_by_id_v1',
            'status_ids_aprovados_selecionados',
            'status_ids_ocupacao_vagas_v1',
            'period_status_disponiveis',
            'period_status_disponiveis_cor',
            'period_status_iniciais_3',
            'report_dashboard_catalogos_v1',
            'vagas_config_ocupacao_v1',
        ];

        foreach ($chaves as $chave) {
            Cache::forget($chave);
        }
    }

    public function openModal(): void
    {
        if (!$this->autorizarAcao('secretaria.status_inscricao.criar', 'criar novo status de inscrição')) {
            return;
        }

        $this->resetInputFields();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetInputFields();
    }

    public function toggleVisibilidade(int $id): void
    {
        if (!$this->autorizarAcao('secretaria.status_inscricao.status', 'alterar visibilidade do status')) {
            return;
        }

        $status = StatusInscricao::select(['id', 'visivel_estudante'])->findOrFail($id);
        $status->visivel_estudante = !$status->visivel_estudante;
        $status->save();

        $this->limparCachesStatus();
        $this->dispatch('sucesso', msg: $status->visivel_estudante ? 'Status visível para o estudante!' : 'Status ocultado do portal do estudante!');
    }

    public function edit(int $id): void
    {
        if (!$this->autorizarAcao('secretaria.status_inscricao.editar', 'editar status de inscrição')) {
            return;
        }

        $this->resetInputFields();

        $status = StatusInscricao::select([
            'id',
            'nome',
            'titulo_amigavel',
            'visivel_estudante',
            'descricao',
            'cor',
        ])->findOrFail($id);

        $this->statusId          = $status->id;
        $this->nome              = (string) $status->nome;
        $this->titulo_amigavel   = (string) ($status->titulo_amigavel ?? '');
        $this->visivel_estudante = (bool) ($status->visivel_estudante ?? true);
        $this->descricao         = (string) ($status->descricao ?? '');
        $this->cor               = (string) ($status->cor ?: '#9CA3AF');
        $this->isEditMode        = true;
        $this->isInUse           = Inscricao::withTrashed()->where('status_inscricao_id', $id)->exists();

        $this->showModal = true;
    }

    public function save(): void
    {
        $editando    = $this->isEditMode;
        $statusModel = null;

        if ($editando) {
            if (!$this->autorizarAcao('secretaria.status_inscricao.editar', 'salvar edição do status de inscrição')) {
                return;
            }

            $statusModel = StatusInscricao::findOrFail($this->statusId);

            if ($this->isInUse) {
                $this->nome = (string) $statusModel->nome;
            }
        } else {
            if (!$this->autorizarAcao('secretaria.status_inscricao.criar', 'cadastrar novo status de inscrição')) {
                return;
            }
        }

        $this->nome            = trim($this->nome);
        $this->titulo_amigavel = trim($this->titulo_amigavel);
        $this->descricao       = trim($this->descricao);
        $this->cor             = trim($this->cor) ?: '#9CA3AF';

        $this->validate([
            'nome'            => [
                'required',
                'string',
                'max:255',
                Rule::unique('status_inscricoes', 'nome')->ignore($this->statusId),
            ],
            'titulo_amigavel' => 'nullable|string|max:255',
            'descricao'       => 'nullable|string|max:1000',
            'cor'             => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], [
            'nome.required' => 'O nome do status é obrigatório.',
            'nome.unique'   => 'Já existe um status cadastrado com este nome.',
            'cor.regex'     => 'Informe uma cor hexadecimal válida (ex: #9CA3AF).',
        ]);

        $data = [
            'nome'              => $this->nome,
            'slug'              => Str::slug($this->nome),
            'descricao'         => $this->descricao !== '' ? $this->descricao : null,
            'cor'               => $this->cor,
            'titulo_amigavel'   => $this->titulo_amigavel !== '' ? $this->titulo_amigavel : null,
            'visivel_estudante' => (bool) $this->visivel_estudante,
        ];

        if ($editando && $statusModel) {
            $statusModel->update($data);
        } else {
            StatusInscricao::create($data);
        }

        $this->limparCachesStatus();
        $this->closeModal();
        $this->dispatch('sucesso', msg: $editando ? 'Status atualizado com sucesso!' : 'Status cadastrado com sucesso!');
    }

    public function delete(int $id): void
    {
        if (!$this->autorizarAcao('secretaria.status_inscricao.excluir', 'excluir status de inscrição')) {
            return;
        }

        $emUso = Inscricao::withTrashed()->where('status_inscricao_id', $id)->exists();
        if ($emUso) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Existem inscrições ativas ou arquivadas vinculadas a este status. O sistema não pode excluí-lo.');
            return;
        }

        StatusInscricao::where('id', $id)->delete();
        $this->limparCachesStatus();
        $this->dispatch('sucesso', msg: 'Status excluído com sucesso!');
    }

    private function resetInputFields(): void
    {
        $this->statusId          = null;
        $this->nome              = '';
        $this->titulo_amigavel   = '';
        $this->visivel_estudante = true;
        $this->descricao         = '';
        $this->cor               = '#9CA3AF';
        $this->isEditMode        = false;
        $this->isInUse           = false;
        $this->resetErrorBag();
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'nome', 'label' => 'Nome do Status', 'sortable' => true],
            ['key' => 'titulo_amigavel', 'label' => 'Título Amigável', 'sortable' => true],
            ['key' => 'visivel_estudante', 'label' => 'Visível para estudante', 'sortable' => true],
            ['key' => 'descricao', 'label' => 'Descrição', 'sortable' => true],
            ['key' => 'cor', 'label' => 'Cor', 'sortable' => false],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-24'],
        ];
    }

    public function render()
    {
        $query = StatusInscricao::query()
            ->select(['id', 'nome', 'titulo_amigavel', 'visivel_estudante', 'descricao', 'cor']);

        if ($this->filtroNome !== '') {
            $termo = '%' . trim($this->filtroNome) . '%';
            $query->where(function ($q) use ($termo) {
                $q->where('nome', 'ilike', $termo)
                  ->orWhere('titulo_amigavel', 'ilike', $termo)
                  ->orWhere('descricao', 'ilike', $termo);
            });
        }

        if ($this->ordenacaoCampo && in_array($this->ordenacaoCampo, self::COLUNAS_ORDENAVEIS, true)) {
            $direcao = strtolower((string) $this->ordenacaoDirecao) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($this->ordenacaoCampo, $direcao);
        } else {
            $query->orderBy('id', 'desc');
        }

        return view('livewire.registration.status-manager', [
            'registros' => $query->paginate($this->porPagina),
        ]);
    }
}