<?php

namespace App\Modules\FeatureToggle\UI\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use App\Models\Feature as LegacyFeature;
use App\Modules\FeatureToggle\Domain\Models\Feature;
use App\Modules\FeatureToggle\Application\Services\FeatureService;
use App\Modules\ACL\Domain\Models\Permission;
use App\Helpers\BreadcrumbHelper;
use App\Traits\ComPadraoListagem;
use App\Traits\ValidaAcesso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

#[Layout('components.layouts.app')]
#[Title('Gerenciar Features - Administrativo')]
class FeatureManager extends Component
{
    use WithPagination, ComPadraoListagem, ValidaAcesso;

    public bool $modalAberto = false;
    public bool $modalConfirmacaoAberto = false;

    #[Locked]
    public ?int $featureId = null;

    public $modelClass = Feature::class;
    public array $breadcrumbs = [];

    public string $filtro_module = '';
    public string $filtro_keyword = '';
    public string $filtro_status = '';

    public array $items = [];
    public bool $replicar_para_permissoes = false;
    public array $pendenciasReplicacao = [];

    private const COLUNAS_ORDENAVEIS = [
        'id',
        'module',
        'name',
        'description',
        'is_active',
    ];

    public function mount(): void
    {
        $this->autorizarTela('administracao.features.listar', 'gerenciamento de features');
        $this->breadcrumbs = BreadcrumbHelper::generate();
    }

    public function updating($nomePropriedade): void
    {
        if (in_array($nomePropriedade, ['filtro_module', 'filtro_keyword', 'filtro_status'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset(['filtro_module', 'filtro_keyword', 'filtro_status']);
        $this->resetPage();
    }

    public function abrirModal($id = null): void
    {
        $chave = $id ? 'administracao.features.editar' : 'administracao.features.criar';
        if (!$this->autorizarAcao($chave, $id ? 'editar feature' : 'criar feature')) {
            return;
        }

        $this->resetValidation();
        $this->reset(['featureId', 'items', 'replicar_para_permissoes', 'modalConfirmacaoAberto', 'pendenciasReplicacao']);

        if ($id) {
            $feature = Feature::select(['id', 'module', 'name', 'description'])->findOrFail((int) $id);
            $this->featureId = $feature->id;

            $parts     = explode('.', (string) $feature->name);
            $action    = array_pop($parts);
            $module    = array_shift($parts);
            $submodule = implode('.', $parts);

            $this->items[0] = [
                'module'      => $module ?: (string) $feature->module,
                'submodule'   => $submodule,
                'action'      => (string) $action,
                'description' => (string) ($feature->description ?? ''),
            ];
        } else {
            $this->items = [['module' => '', 'submodule' => '', 'action' => '', 'description' => '']];
        }

        $this->modalAberto = true;
    }

    public function addItem(): void
    {
        $this->items[] = ['module' => '', 'submodule' => '', 'action' => '', 'description' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function fecharModal(): void
    {
        $this->modalAberto            = false;
        $this->modalConfirmacaoAberto = false;
        $this->pendenciasReplicacao   = [];
    }

    public function fecharConfirmacao(): void
    {
        $this->modalConfirmacaoAberto = false;
    }

    private function normalizarItens(): array
    {
        $normalizados = [];

        foreach ($this->items as $index => $item) {
            $moduleFinal    = strtolower(trim((string) ($item['module'] ?? '')));
            $submoduleFinal = strtolower(trim((string) ($item['submodule'] ?? '')));
            $actionFinal    = strtolower(trim((string) ($item['action'] ?? '')));
            $description    = trim((string) ($item['description'] ?? ''));

            $fullName     = implode('.', array_filter([$moduleFinal, $submoduleFinal, $actionFinal]));
            $moduleColumn = implode('.', array_filter([$moduleFinal, $submoduleFinal]));

            $normalizados[$index] = [
                'module_column' => $moduleColumn,
                'full_name'     => $fullName,
                'description'   => $description,
            ];
        }

        return $normalizados;
    }

    public function salvar(): void
    {
        $chave = $this->featureId ? 'administracao.features.editar' : 'administracao.features.criar';
        if (!$this->autorizarAcao($chave, $this->featureId ? 'atualizar feature' : 'cadastrar feature')) {
            return;
        }

        $this->validate([
            'items.*.module'    => 'required|string|min:2',
            'items.*.submodule' => 'nullable|string',
            'items.*.action'    => 'required|string|min:2',
        ], [
            'items.*.module.required' => 'Módulo é obrigatório.',
            'items.*.action.required' => 'Ação é obrigatória.',
        ]);

        $itensNorm = $this->normalizarItens();

        // Valida duplicidades antes de abrir confirmação ou transação
        $nomesNoLote = [];
        $todosNomes  = array_column($itensNorm, 'full_name');
        $existentes  = Feature::query()
            ->whereIn('name', $todosNomes)
            ->when($this->featureId, fn($q) => $q->where('id', '!=', $this->featureId))
            ->pluck('name')
            ->flip()
            ->all();

        $temErro = false;
        foreach ($itensNorm as $index => $norm) {
            $fullName = $norm['full_name'];
            if (isset($nomesNoLote[$fullName])) {
                $this->addError("items.{$index}.action", "A feature {$fullName} está duplicada no formulário.");
                $temErro = true;
                continue;
            }
            $nomesNoLote[$fullName] = true;

            if (isset($existentes[$fullName])) {
                $this->addError("items.{$index}.action", "A feature {$fullName} já está cadastrada.");
                $temErro = true;
            }
        }

        if ($temErro) {
            return;
        }

        $this->pendenciasReplicacao = [];

        if ($this->replicar_para_permissoes) {
            $nomeAntigo = $this->featureId
                ? Feature::where('id', $this->featureId)->value('name')
                : null;

            $chavesChecar = $todosNomes;
            if ($nomeAntigo) {
                $chavesChecar[] = $nomeAntigo;
            }

            $permsExistentes = Permission::whereIn('name', array_unique($chavesChecar))
                ->pluck('name')
                ->flip()
                ->all();

            foreach ($itensNorm as $norm) {
                $fullName = $norm['full_name'];
                $achouAntiga = $nomeAntigo && isset($permsExistentes[$nomeAntigo]);

                if (!$achouAntiga && !isset($permsExistentes[$fullName])) {
                    $this->pendenciasReplicacao[] = $fullName;
                }
            }
        }

        if (!empty($this->pendenciasReplicacao)) {
            $this->modalConfirmacaoAberto = true;
            return;
        }

        $this->efetivarSalvar(true);
    }

    public function confirmarCriacaoAusentes(): void
    {
        $this->modalConfirmacaoAberto = false;
        $this->efetivarSalvar(true);
    }

    public function ignorarCriacaoAusentes(): void
    {
        $this->modalConfirmacaoAberto = false;
        $this->efetivarSalvar(false);
    }

    private function efetivarSalvar(bool $criarAusentes = true): void
    {
        $featureService = app(FeatureService::class);
        $itensNorm      = $this->normalizarItens();
        $editando       = !empty($this->featureId);
        $alterouAcl     = false;

        DB::transaction(function () use ($featureService, $itensNorm, $criarAusentes, &$alterouAcl) {
            foreach ($itensNorm as $norm) {
                $fullName     = $norm['full_name'];
                $moduleColumn = $norm['module_column'];
                $description  = $norm['description'];
                $nomeAntigo   = null;

                if ($this->featureId) {
                    $feature    = Feature::findOrFail($this->featureId);
                    $nomeAntigo = $feature->name;

                    $feature->update([
                        'module'      => $moduleColumn,
                        'name'        => $fullName,
                        'description' => $description,
                    ]);
                } else {
                    $featureService->create($moduleColumn, $fullName, $description);
                }

                if ($this->replicar_para_permissoes) {
                    $permissionTarget = $nomeAntigo
                        ? Permission::where('name', $nomeAntigo)->first()
                        : null;

                    if (!$permissionTarget) {
                        $permissionTarget = Permission::where('name', $fullName)->first();
                    }

                    if ($permissionTarget) {
                        $permissionTarget->update([
                            'name'        => $fullName,
                            'module'      => $moduleColumn,
                            'description' => $description,
                        ]);
                        $alterouAcl = true;
                    } elseif ($criarAusentes) {
                        Permission::create([
                            'name'        => $fullName,
                            'guard_name'  => 'web',
                            'module'      => $moduleColumn,
                            'description' => $description,
                        ]);
                        $alterouAcl = true;
                    }
                }
            }
        });

        $featureService->clearCache();

        if ($alterouAcl) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        $this->fecharModal();
        $this->dispatch('sucesso', msg: $editando ? 'Feature atualizada com sucesso!' : 'Feature(s) cadastrada(s) com sucesso!');
    }

    public function excluir(int $id): void
    {
        if (!$this->autorizarAcao('administracao.features.excluir', 'excluir feature')) {
            return;
        }

        Feature::where('id', $id)->delete();
        app(FeatureService::class)->clearCache();

        $this->dispatch('sucesso', msg: 'Feature excluída com sucesso.');
    }

    public function toggleStatus(int $id): void
    {
        if (!$this->autorizarAcao('administracao.features.status', 'alterar status da feature')) {
            return;
        }

        $feature = Feature::select(['id', 'name', 'is_active'])->findOrFail($id);
        app(FeatureService::class)->toggle($feature->name, !$feature->is_active);

        $this->dispatch('sucesso', msg: 'Status da feature alterado!');
    }

    #[Computed]
    public function headers(): array
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'sortable' => true, 'class' => 'w-16'],
            ['key' => 'module', 'label' => 'Módulo', 'sortable' => true],
            ['key' => 'name', 'label' => 'Feature', 'sortable' => true],
            ['key' => 'description', 'label' => 'Descrição', 'sortable' => true],
            ['key' => 'is_active', 'label' => 'Status', 'sortable' => true],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right w-24'],
        ];
    }

    public function render()
    {
        $query = Feature::query()
            ->select(['id', 'module', 'name', 'description', 'is_active'])
            ->when($this->filtro_module !== '', fn($q) => $q->where('module', $this->filtro_module))
            ->when($this->filtro_status !== '', fn($q) => $q->where('is_active', (bool) ((int) $this->filtro_status)))
            ->when(trim($this->filtro_keyword) !== '', function ($q) {
                $termo = '%' . trim($this->filtro_keyword) . '%';
                $q->where(function ($subQ) use ($termo) {
                    $subQ->where('name', 'ilike', $termo)
                         ->orWhere('description', 'ilike', $termo);
                });
            });

        if ($this->ordenacaoCampo && in_array($this->ordenacaoCampo, self::COLUNAS_ORDENAVEIS, true)) {
            $direcao = strtolower((string) $this->ordenacaoDirecao) === 'desc' ? 'desc' : 'asc';
            $query->orderBy($this->ordenacaoCampo, $direcao);
        } else {
            $query->orderBy('module', 'asc')->orderBy('name', 'asc');
        }

        $modulosDisponiveis = Cache::remember(
            FeatureService::CACHE_MODULES_KEY,
            3600,
            fn() => Feature::query()->select('module')->distinct()->orderBy('module')->pluck('module')->all()
        );

        return view('livewire.feature-toggle.feature-manager', [
            'registros'          => $query->paginate($this->porPagina),
            'modulosDisponiveis' => $modulosDisponiveis,
        ]);
    }
}