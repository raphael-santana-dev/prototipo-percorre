<?php

namespace App\Modules\Forms\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use App\Models\Formulario;
use Livewire\WithPagination;
use App\Traits\ComPadraoListagem;
use App\Traits\WithToggleStatus;
use App\Traits\ValidaAcesso;
use App\Helpers\BreadcrumbHelper;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use App\Models\User;
use App\Models\Curso;
use App\Modules\Unidade\Domain\Models\Unidade;
use App\Modules\Turno\Domain\Models\Turno;

#[Layout('components.layouts.app')]
#[Title('Gerenciamento de Formulários')]
class FormManager extends Component
{
    use WithPagination, ComPadraoListagem, WithToggleStatus, ValidaAcesso {
        WithToggleStatus::toggleStatus as traitToggleStatus;
    }

    public $modalAberto = false;
    public $formId = null;
    
    public $titulo, $descricao, $status = false;
    
    public $data_inicio = null;
    public $data_fim = null;
    public $acesso_livre = true;
    public $apenas_estudantes = false;
    public $exigir_email = false;
    
    public $roles_permitidas = [];
    public $users_permitidos = [];
    public $unidades_permitidas = [];
    public $cursos_permitidos = [];
    public $turnos_permitidas = [];

    public $modelClass = Formulario::class;
    public array $breadcrumbs = [];

    public function mount()
    {
        $this->autorizarTela('instituicao.formularios.listar', 'gerenciamento de formulários');
        $this->breadcrumbs = BreadcrumbHelper::generate();
        $this->permiteGrid = true;
    }

    public function toggleStatus($id): void
    {
        if (!$this->autorizarAcao('instituicao.formularios.status', 'alterar status do formulário')) {
            return;
        }

        $this->traitToggleStatus($id);
    }

    public function solicitarExportacao($id, $formato = 'csv')
    {
        if (!$this->autorizarAcao('instituicao.formularios.exportar', 'exportar respostas do formulário')) {
            return;
        }

        $formulario = Formulario::findOrFail($id);
        $queryCount = \App\Models\RespostaFormulario::where('formulario_id', $id)->count();

        if ($queryCount === 0) {
            $this->dispatch('erro', msg: 'Este formulário não possui respostas para exportar.');
            return;
        }

        $tracking = \App\Models\SystemTask::create([
            'user_id' => auth()->id(),
            'tipo' => 'respostas_formulario',
            'operacao' => 'exportacao',
            'formato' => strtolower($formato),
            'arquivo_nome' => 'Respostas - ' . Str::limit($formulario->titulo, 20) . ' (' . strtoupper($formato) . ')',
            'status' => 'na_fila',
            'total_linhas' => $queryCount,
            'linhas_processadas' => 0,
        ]);

        dispatch(new \App\Jobs\ExportarRespostasFormularioJob($tracking->id, $id, []))->afterResponse();
        $this->dispatch('tarefa-iniciada');
        $this->dispatch('sucesso', msg: 'Exportação enviada para o plano de fundo! Acompanhe no Gerenciador (I/O).');
    }

    // TODO
    
    public function duplicar(int $id)
    {
        if (!$this->autorizarAcao('instituicao.formularios.duplicar', 'duplicar formulário')) {
            return;
        }

        $formOriginal = Formulario::with(['campos'])->findOrFail($id);

        // Clona os dados do formulário (incluindo JSONs de permissão e IDs de unidade/curso)
        $novoForm = $formOriginal->replicate();
        $novoForm->titulo = $formOriginal->titulo . ' (Cópia)';
        $novoForm->slug = Str::slug($novoForm->titulo) . '-' . Str::random(5);
        $novoForm->status = false;
        $novoForm->encerrado = false;
        $novoForm->save();

        // Clona os campos dinâmicos vinculados ao formulário
        foreach ($formOriginal->campos as $campo) {
            $novoCampo = $campo->replicate();
            $novoCampo->formulario_id = $novoForm->id;
            $novoCampo->ciclo_id = null;
            $novoCampo->save();
        }

        $this->dispatch('sucesso', msg: 'Formulário e seus campos foram duplicados com sucesso!');
    }


    public function abrirModal($id = null)
    {
        $chave = $id ? 'instituicao.formularios.editar' : 'instituicao.formularios.criar';
        if (!$this->autorizarAcao($chave, $id ? 'editar formulário' : 'criar formulário')) {
            return;
        }

        $this->reset(['formId', 'titulo', 'descricao', 'status', 'data_inicio', 'data_fim', 'acesso_livre', 'apenas_estudantes', 'exigir_email', 'roles_permitidas', 'users_permitidos', 'unidades_permitidas', 'cursos_permitidos', 'turnos_permitidas']);
        $this->resetValidation();

        if ($id) {
            $form = Formulario::findOrFail($id);
            $this->formId = $form->id;
            $this->titulo = $form->titulo;
            $this->descricao = $form->descricao;
            $this->status = $form->status;
            $this->data_inicio = $form->data_inicio ? $form->data_inicio->format('Y-m-d\TH:i') : null;
            $this->data_fim = $form->data_fim ? $form->data_fim->format('Y-m-d\TH:i') : null;
            $this->acesso_livre = $form->acesso_livre;
            $this->apenas_estudantes = $form->apenas_estudantes;
            $this->exigir_email = $form->exigir_email;
            
            $this->roles_permitidas = is_array($form->roles_permitidas) ? $form->roles_permitidas : [];
            $this->users_permitidos = is_array($form->users_permitidos) ? $form->users_permitidos : [];
            $this->unidades_permitidas = is_array($form->unidades_permitidas) ? $form->unidades_permitidas : [];
            $this->cursos_permitidos = is_array($form->cursos_permitidos) ? $form->cursos_permitidos : [];
            $this->turnos_permitidas = is_array($form->turnos_permitidas) ? $form->turnos_permitidas : [];
        }

        $this->modalAberto = true;
    }

    public function salvar()
    {
        $chave = $this->formId ? 'instituicao.formularios.editar' : 'instituicao.formularios.criar';
        if (!$this->autorizarAcao($chave, $this->formId ? 'salvar edição do formulário' : 'cadastrar formulário')) {
            return;
        }

        $this->validate([
            'titulo' => 'required|string|max:255',
            'data_inicio' => 'nullable|date',
            'data_fim' => 'nullable|date|after_or_equal:data_inicio',
        ]);

        $statusFinal = (bool) $this->status;
        if ($this->formId) {
            $podeStatus = feature('instituicao.formularios.status')
                && (auth()->user()->hasRole('dev') || auth()->user()->can('instituicao.formularios.status'));
            if (!$podeStatus) {
                $statusFinal = (bool) Formulario::findOrFail($this->formId)->status;
            }
        }

        $dados = [
            'titulo' => $this->titulo,
            'descricao' => $this->descricao,
            'status' => $statusFinal,
            'tipo' => 'geral',
            'data_inicio' => $this->data_inicio ?: null,
            'data_fim' => $this->data_fim ?: null,
            'acesso_livre' => $this->acesso_livre,
            'exigir_email' => $this->acesso_livre ? $this->exigir_email : false,
            'apenas_estudantes' => $this->acesso_livre ? false : $this->apenas_estudantes,
            'roles_permitidas' => $this->acesso_livre ? null : $this->roles_permitidas,
            'users_permitidos' => $this->acesso_livre ? null : $this->users_permitidos,
            'unidades_permitidas' => $this->acesso_livre ? null : $this->unidades_permitidas,
            'cursos_permitidos' => $this->acesso_livre ? null : $this->cursos_permitidos,
            'turnos_permitidas' => $this->acesso_livre ? null : $this->turnos_permitidas,
        ];

        if (!$this->formId) {
            $dados['slug'] = Str::slug($this->titulo) . '-' . Str::random(5);
        }

        Formulario::updateOrCreate(['id' => $this->formId], $dados);

        $this->modalAberto = false;
        $this->dispatch('sucesso', msg: 'Formulário salvo com sucesso!');
    }

    public function toggleEncerrado(int $id): void
    {
        if (!$this->autorizarAcao('instituicao.formularios.bloquear', 'bloquear ou liberar edição do formulário')) {
            return;
        }

        $form = Formulario::findOrFail($id);
        $form->encerrado = !($form->encerrado ?? false);
        $form->save();

        $this->dispatch('sucesso', msg: $form->encerrado
            ? 'Formulário encerrado! A edição das configurações e dos campos foi bloqueada (somente leitura).'
            : 'Formulário reaberto para edições!');
    }

    public function excluir($id)
    {
        if (!$this->autorizarAcao('instituicao.formularios.excluir', 'excluir formulário')) {
            return;
        }

        $form = Formulario::findOrFail($id);
        if ($form->encerrado) {
            $this->dispatch('erro', msg: 'Ação Bloqueada: Este formulário está marcado como Encerrado e permite apenas visualização.');
            return;
        }

        $form->delete();
        $this->dispatch('sucesso', msg: 'Formulário excluído!');
    }

    public function getHeadersProperty()
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'sortable' => true],
            ['key' => 'titulo', 'label' => 'Formulário', 'sortable' => true],
            ['key' => 'acesso', 'label' => 'Regras de Acesso', 'sortable' => false],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'encerrado', 'label' => 'Trava de Edição', 'sortable' => true, 'class' => 'text-center'],
            ['key' => 'tipo', 'label' => 'Tipo', 'sortable' => true],
            ['key' => 'total_respostas', 'label' => 'Respostas', 'sortable' => true],
            ['key' => 'data_inicio', 'label' => 'Início', 'sortable' => true],
            ['key' => 'data_fim', 'label' => 'Fim', 'sortable' => true],
            ['key' => 'created_at', 'label' => 'Criado em', 'sortable' => true],
            ['key' => 'updated_at', 'label' => 'Atualizado em', 'sortable' => true],
            ['key' => 'acoes', 'label' => 'Ações', 'sortable' => false, 'class' => 'text-right'],
        ];
    }

    public function render()
    {
        $query = Formulario::query()
            ->where('tipo', '!=', 'pre_inscricao')
            ->withCount('respostas as total_respostas');

        if ($this->ordenacaoCampo) {
            $query->orderBy($this->ordenacaoCampo, $this->ordenacaoDirecao);
        } else {
            $query->orderBy('id', 'desc');
        }

        return view('livewire.forms.form-manager', [
            'registros'  => $query->paginate($this->porPagina ?? 15),
            'rolesDb'    => Role::where('name', '!=', 'dev')->orderBy('name')->get(),
            'usersDb'    => User::orderBy('name')->get(),
            'unidadesDb' => Unidade::orderBy('nome')->get(),
            'cursosDb'   => Curso::orderBy('nome')->get(),
            'turnosDb'   => Turno::orderBy('nome')->get(),
        ]);
    }
}