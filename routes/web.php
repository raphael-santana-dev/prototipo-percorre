<?php

use Illuminate\Support\Facades\Route;

use App\Modules\Auth\UI\Livewire\Login;
use App\Modules\Dashboard\UI\Livewire\Dashboard;
use App\Modules\FeatureToggle\UI\Livewire\FeatureManager;
use App\Modules\ACL\UI\Livewire\RoleManager;
use App\Modules\ACL\UI\Livewire\PermissionManager;
use App\Modules\ACL\UI\Livewire\RolePermissionManager;
use App\Modules\Corporate\UI\Livewire\UserManager;
use App\Modules\Corporate\UI\Livewire\UserExtraPermissionManager;
use App\Modules\Student\UI\Livewire\Dashboard\Dashboard as StudentDashboard;
use App\Modules\Turno\UI\Livewire\TurnoManager;
use App\Modules\Period\UI\Livewire\PeriodManager;
use App\Modules\FormBuilder\UI\Livewire\Hub as FormBuilderHub;
use App\Modules\FormBuilder\UI\Livewire\DynamicFields;
use App\Modules\GestaoEducacional\UI\Livewire\CicloAprendizagem\Acompanhamento;
use App\Modules\Comunicacao\UI\Livewire\Automacao\EsteiraManager;
use App\Modules\Comunicacao\UI\Livewire\Automacao\EsteiraForm;
use App\Modules\Comunicacao\UI\Livewire\Automacao\EsteiraDetails;
use App\Modules\Comunicacao\UI\Livewire\Suri\SuriTestDashboard;
use App\Modules\Period\UI\Livewire\PeriodCreate;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

use App\Http\Controllers\Webhook\SuriWebhookController;

use App\Modules\Comunicacao\UI\Livewire\SuriWebhookMonitor;

Route::post('/webhooks/suri/{token?}', [SuriWebhookController::class, 'handle'])
    ->withoutMiddleware([
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfTokens::class,
        \App\Http\Middleware\ForcePasswordChange::class,
        \App\Http\Middleware\CheckSessionInactivity::class,
    ])
    ->name('webhooks.suri');

Route::middleware(['web'])->group(function () {
    // Rota acionada pelo botão "Continuar Conectado" do Modal
    Route::post('/session/keep-alive', function (Request $request) {
        $request->session()->put('last_human_activity', now()->timestamp);
        return response()->json([
            'status'    => 'ok',
            'timestamp' => now()->timestamp,
        ]);
    })->name('session.keep-alive');

    // Rota acionada quando o cronômetro de inatividade chega a 00:00
    Route::post('/session/timeout-logout', function (Request $request) {
        $isPortal = Auth::guard('student')->check() || Auth::guard('company')->check();

        foreach (['web', 'student', 'company'] as $guard) {
            if (Auth::guard($guard)->check()) {
                Auth::guard($guard)->logout();
            }
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirectUrl = ($isPortal && Route::has('login'))
            ? route('login', ['expired' => 1])
            : (Route::has('login') ? route('login', ['expired' => 1]) : '/login?expired=1');

        return redirect()->to($redirectUrl);
    })->name('session.timeout-logout');

    Route::post('/session/release-edit-lock', function (Request $request) {
        if(!auth()->check()) {
            return response()->noContent();
        }

        $type = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $request->input('type', ''));
        $id = (int) $request->input('id', 0);

        if ($type !== '' && $id > 0) {

            $lockKey = "edit_lock_{$type}_{$id}";
            $current = \Illuminate\Support\Facades\Cache::get($lockKey);

            if ($current && (int) ($current['user_id'] ?? 0) === (int) auth()->id()) {
                \Illuminate\Support\Facades\Cache::forget($lockKey);
                \Illuminate\Support\Facades\Cache::forget("edit_transfer_{$type}_{$id}");
            }
        }

        return response()->noContent();
    })->name('session.release-edit-lock');    
});

Route::get('/', \App\Modules\Website\UI\Livewire\Home::class)->name('home');

// Retomada de Inscrição (deve vir antes de /inscricao/{slug_projeto?})
Route::get('/retomar-inscricao/{token}', \App\Modules\Registration\UI\Livewire\RetomarInscricao::class)
    ->name('inscricao.retomar');
Route::get('/inscricao/retomar/{token}', \App\Modules\Registration\UI\Livewire\RetomarInscricao::class);

// Inscrição Oficial Regular (/inscricao) e Projetos Customizados (/inscricao/{slug_projeto})
Route::get('/inscricao/{slug_projeto?}', \App\Modules\Website\UI\Livewire\Inscricao::class)
    ->name('publico.inscricao');

// Formulários Públicos Gerais e Pré-Inscrição (Acesso Público)
Route::get('/f/{slug}', \App\Modules\Website\UI\Livewire\FormularioPublico::class)
    ->name('formularios.publico')
    ->middleware('throttle:30,1');
    

Route::get('/portal', \App\Modules\Conteudo\UI\Livewire\PortalNoticias::class)->name('portal.index');
Route::get('/portal/{slug}', \App\Modules\Conteudo\UI\Livewire\ConteudoPublico::class)->name('conteudo.show');

Route::middleware('guest:student,company,web')->group(function () {
    Route::get('/redefinir-senha/{token}', \App\Modules\Portal\UI\Livewire\Auth\ResetPassword::class)->name('password.reset');
});

Route::get('/login', \App\Modules\Auth\UI\Livewire\Login::class)
    ->name('login')
    ->middleware(['guest:web,student,company', 'throttle:5,1']);

Route::middleware('guest:student,company,web')->group(function () {
    Route::get('/esqueci-senha', \App\Modules\Portal\UI\Livewire\Auth\ForgotPassword::class)->name('password.request');
});

Route::get('/matricula/{token}', \App\Modules\Matricula\UI\Livewire\PortalMatricula::class)->name('matricula.portal');
Route::get('/email/t/o/{token}.gif', [\App\Modules\Comunicacao\Http\Controllers\EmailTrackingController::class, 'open'])
    ->name('email.tracking.open');
Route::get('/email/t/c/{token}', [\App\Modules\Comunicacao\Http\Controllers\EmailTrackingController::class, 'click'])
    ->name('email.tracking.click');
    
Route::middleware('auth:web,student,company')->group(function () {
    Route::get('/seguranca/atualizar-senha', \App\Modules\Portal\UI\Livewire\Auth\ForcePasswordChange::class)
        ->name('password.force-change');

    Route::get('/formulario-aprendizagem/{slug}/{aluno_id}', \App\Modules\GestaoEducacional\UI\Livewire\FormularioAprendizagem::class)
        ->name('formulario-aprendizagem.responder');
});

Route::middleware('auth')->group(function () {
    Route::get('/escolas', \App\Modules\Escola\UI\Livewire\EscolaManager::class)->name('escolas.index');
    Route::get('/comunicacao/dashboard', \App\Modules\Comunicacao\UI\Livewire\ComunicacaoDashboard::class)
    ->name('comunicacao.dashboard');
    Route::get('/comunicacao/suri/laboratorio', SuriTestDashboard::class)->name('suri.dashboard');

    Route::get('/comunicacao/suri-monitor', SuriWebhookMonitor::class)->name('monitor.suri');
    
    Route::get('/conteudo/categorias', \App\Modules\Conteudo\UI\Livewire\ConteudoCategoriaManager::class)->name('conteudo.categorias');
    Route::get('/conteudo', \App\Modules\Conteudo\UI\Livewire\ConteudoManager::class)->name('conteudo.index');
    Route::get('/conteudo/novo', \App\Modules\Conteudo\UI\Livewire\ConteudoForm::class)->name('conteudo.create');
    Route::get('/conteudo/{id}/editar', \App\Modules\Conteudo\UI\Livewire\ConteudoForm::class)->name('conteudo.edit');

    Route::get('/comunicacao/esteiras', EsteiraManager::class)->name('esteiras.index');
    Route::get('/comunicacao/esteiras/nova', EsteiraForm::class)->name('esteiras.create');
    Route::get('/comunicacao/esteiras/{id}/editar', EsteiraForm::class)->name('esteiras.edit');
    Route::get('/comunicacao/esteiras/{id}/detalhes', EsteiraDetails::class)->name('esteiras.show');

    Route::get('/dashboard', \App\Modules\Report\UI\Livewire\Dashboard::class)->name('dashboard');
    Route::get('/meu-perfil', \App\Modules\Auth\UI\Livewire\ProfileManager::class)->name('profile.show');

    Route::get('/features', FeatureManager::class)->name('features.index');
    Route::get('/roles', RoleManager::class)->name('roles.index');
    Route::get('/permissions', PermissionManager::class)->name('permissions.index');
    Route::get('/roles/{roleId}/permissions', RolePermissionManager::class)->name('roles.permissions')->where('roleId', '[0-9]+');
    
    Route::get('/users', UserManager::class)->name('users.index');
    Route::get('/users/{userId}/extra-permissions', UserExtraPermissionManager::class)->name('users.extra-permissions')->where('userId', '[0-9]+');
    Route::get('/users/{id}/{slug?}', \App\Modules\Corporate\UI\Livewire\UserDetails::class)->name('users.show')->where('id', '[0-9]+');

    Route::get('/estudantes', \App\Modules\Student\UI\Livewire\StudentManager::class)->name('students.index');
    Route::get('/estudantes/{id}/{slug?}', \App\Modules\Student\UI\Livewire\StudentDetails::class)->name('students.show')->where('id', '[0-9]+');

    Route::get('/turnos', TurnoManager::class)->name('turnos.index');
    Route::get('/unidades', \App\Modules\Unidade\UI\Livewire\UnidadeManager::class)->name('unidades.index');
    Route::get('/unidades/{id}/{slug?}', \App\Modules\Unidade\UI\Livewire\UnidadeDetalhes::class)->name('unidades.show')->where('id', '[0-9]+');
    Route::get('/cursos', \App\Modules\Curso\UI\Livewire\CursoManager::class)->name('cursos.index');
    Route::get('/cursos/{id}/{slug?}', \App\Modules\Curso\UI\Livewire\CursoDetalhes::class)->name('cursos.show')->where('id', '[0-9]+');

    Route::get('/empresas', \App\Modules\Company\UI\Livewire\EmpresaManager::class)->name('empresas.index');
    Route::get('/empresas/{id}', \App\Modules\Company\UI\Livewire\EmpresaDetalhes::class)->name('empresas.show')->where('id', '[0-9]+');

    Route::get('/inscricoes', \App\Modules\Registration\UI\Livewire\RegistrationManager::class)->name('inscricoes.index');
    Route::get('/inscricoes/status', \App\Modules\Registration\UI\Livewire\StatusManager::class)->name('status-inscricoes.index'); 
    Route::get('/inscricoes/{id}/{slug?}', \App\Modules\Registration\UI\Livewire\RegistrationDetails::class)->name('inscricoes.show')->where('id', '[0-9]+');
    Route::get('/ciclos', PeriodManager::class)->name('ciclos.index');
    Route::get('/ciclos/novo', PeriodCreate::class)->name('ciclos.create');
    Route::get('/ciclos/regras/{id}/{slug?}', \App\Modules\Period\UI\Livewire\RegrasManager::class)->name('ciclos.regras')->where('id', '[0-9]+');
    Route::get('/ciclos/{id}/editar', \App\Modules\Period\UI\Livewire\PeriodEdit::class)->name('ciclos.edit');
    Route::get('/ciclos/{id}/{slug?}', \App\Modules\Period\UI\Livewire\PeriodDetails::class)->name('ciclos.show')->where('id', '[0-9]+');
    Route::get('/crm/{id?}', \App\Modules\Registration\UI\Livewire\KanbanBoard::class)->name('ciclos.crm');
    Route::get('/matriculas/configuracao-ia', \App\Modules\Matricula\UI\Livewire\IaConfigManager::class)->name('matriculas.configuracao');
    Route::get('/matriculas/acompanhamento', \App\Modules\Matricula\UI\Livewire\ProcessoMatriculaManager::class)->name('matriculas.acompanhamento');
    
    Route::get('/formularios', \App\Modules\Forms\UI\Livewire\FormManager::class)->name('formularios.index');
    Route::get('/formularios/novo', \App\Modules\Forms\UI\Livewire\FormEdit::class)->name('formularios.create');
    Route::get('/formularios/{id}/editar', \App\Modules\Forms\UI\Livewire\FormEdit::class)->name('formularios.edit');
    Route::get('/formularios/{id}/planilha', \App\Modules\Forms\UI\Livewire\FormSpreadsheet::class)->name('formularios.planilha');
    Route::get('/formularios/respostas/{id}/{slug?}', \App\Modules\Forms\UI\Livewire\ResponseDetails::class)->name('formularios.respostas.show')->where('id', '[0-9]+');
    Route::get('/formularios/{id}/{slug?}', \App\Modules\Forms\UI\Livewire\FormDetails::class)->name('formularios.show')->where('id', '[0-9]+');
    
    Route::get('/construtor/{tipo}/{id}/{slug?}', DynamicFields::class)->name('construtor.campos')->where('id', '[0-9]+');
    Route::get('/form-builder', FormBuilderHub::class)->name('formbuilder.hub');
    
    Route::get('/templates', \App\Modules\Comunicacao\UI\Livewire\Template\TemplateManager::class)->name('templates.index');
    Route::get('/templates/create', \App\Modules\Comunicacao\UI\Livewire\Template\TemplateForm::class)->name('templates.create');
    Route::get('/templates/{id}/edit', \App\Modules\Comunicacao\UI\Livewire\Template\TemplateForm::class)->name('templates.edit');
    Route::get('/comunicados', \App\Modules\Comunicacao\UI\Livewire\Comunicado\ComunicadoManager::class)->name('comunicados.index');
    Route::get('/comunicados/create', \App\Modules\Comunicacao\UI\Livewire\Comunicado\ComunicadoForm::class)->name('comunicados.create');
    Route::get('/automacoes', \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoManager::class)->name('automacoes.index');
    Route::get('/automacoes/create', \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoForm::class)->name('automacoes.create');
    Route::get('/automacoes/{id}', \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoDetails::class)->name('automacoes.show');
    Route::get('/automacoes/{id}/edit', \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoForm::class)->name('automacoes.edit');
    Route::get('/monitor-emails', \App\Modules\Comunicacao\UI\Livewire\EmailLog\EmailLogManager::class)->name('monitor.emails');

    Route::get('/avaliacoes/gerador', \App\Modules\GestaoEducacional\UI\Livewire\GeradorMock::class)->name('avaliacoes.gerador');
    Route::get('/avaliacoes/gerador-aprendizagem', \App\Modules\GestaoEducacional\UI\Livewire\GeradorMockAprendizagem::class)->name('avaliacoes.gerador-aprendizagem');
    Route::get('/avaliacoes/relatorios', \App\Modules\GestaoEducacional\UI\Livewire\Avaliacao\Relatorios::class)->name('avaliacoes.relatorios');
    Route::get('/avaliacoes/periodos', \App\Modules\GestaoEducacional\UI\Livewire\PeriodoAvaliacao\Listagem::class)->name('avaliacoes.periodos.index');
    Route::get('/avaliacoes/periodos/novo', \App\Modules\GestaoEducacional\UI\Livewire\PeriodoAvaliacao\Detalhes::class)->name('avaliacoes.periodos.create');
    Route::get('/avaliacoes/periodos/{id}/editar', \App\Modules\GestaoEducacional\UI\Livewire\PeriodoAvaliacao\Detalhes::class)->name('avaliacoes.periodos.edit');
    Route::get('/matriculas', \App\Modules\GestaoEducacional\UI\Livewire\Matricula\Listagem::class)->name('matriculas.index');
    Route::get('/matriculas/nova', \App\Modules\GestaoEducacional\UI\Livewire\Matricula\Detalhes::class)->name('matriculas.create');
    Route::get('/matriculas/{id}/editar', \App\Modules\GestaoEducacional\UI\Livewire\Matricula\Detalhes::class)->name('matriculas.edit');
    Route::get('/turmas', \App\Modules\GestaoEducacional\UI\Livewire\Turma\Listagem::class)->name('turmas.index');
    Route::get('/turmas/nova', \App\Modules\GestaoEducacional\UI\Livewire\Turma\Detalhes::class)->name('turmas.create');
    Route::get('/turmas/{id}/editar', \App\Modules\GestaoEducacional\UI\Livewire\Turma\Detalhes::class)->name('turmas.edit');
    Route::get('/aprendizagem', \App\Modules\GestaoEducacional\UI\Livewire\CicloAprendizagem\Listagem::class)->name('aprendizagem.index');
    Route::get('/aprendizagem/{id}/acompanhamento', Acompanhamento::class)->name('acompanhamento.index');

    Route::get('/auditoria', \App\Modules\Auditoria\UI\Livewire\AuditoriaManager::class)->name('auditoria.index');
    
    Route::get('/sistema/tarefas', \App\Modules\SystemTasks\UI\Livewire\SystemTaskManager::class)->name('system_tasks.index');
    Route::get('/sistema/hub', \App\Modules\SystemTasks\UI\Livewire\SystemTaskConfigManager::class)->name('system_tasks.hub');

    Route::get('/configuracoes', \App\Modules\Admin\UI\Livewire\ConfiguracoesGeraisManager::class)->name('configuracoes.index');
    Route::get('/solicitacoes', \App\Modules\Admin\UI\Livewire\SolicitacoesManager::class)->name('solicitacoes.index');

    Route::get('/teste/rd-crm', \App\Modules\Teste\RDCrm\UI\Livewire\RdCrmManager::class)->name('teste.rdcrm');
    Route::get('/teste/design', \App\Modules\Teste\RDCrm\UI\Livewire\DesignSystemViewer::class)->name('teste.design');
    Route::get('/sistema/erros', \App\Modules\Auditoria\UI\Livewire\ErrorLogManager::class)->name('system.errors.index');
    Route::get('/financeiro/orcamentos', \App\Modules\Financeiro\UI\Livewire\OrcamentoManager::class)->name('financeiro.orcamentos');
    Route::get('/financeiro/aprovacoes', \App\Modules\Financeiro\UI\Livewire\OrcamentoAprovacaoManager::class)->name('financeiro.aprovacoes');
    Route::get('/financeiro/centros-custo', \App\Modules\Financeiro\UI\Livewire\CentroCustoManager::class)->name('financeiro.centro_custo');
    Route::get('/financeiro/naturezas', \App\Modules\Financeiro\UI\Livewire\NaturezaManager::class)->name('financeiro.naturezas');
    Route::get('/financeiro/orcamentos/{id}/editar', \App\Modules\Financeiro\UI\Livewire\OrcamentoEditor::class)->name('financeiro.orcamentos.editor');
    Route::get('/financeiro/aprovacoes/{id}/avaliar', \App\Modules\Financeiro\UI\Livewire\OrcamentoAprovacaoEditor::class)->name('financeiro.aprovacoes.editor');
});

Route::middleware('auth:web,student')->group(function () {
    Route::get('/dev/avaliacoes', \App\Modules\GestaoEducacional\UI\Livewire\Avaliacao\Listagem::class)->name('avaliacoes.index');
    Route::get('/dev/avaliacoes/{periodo}/{turma}/{student}/responder', \App\Modules\GestaoEducacional\UI\Livewire\Avaliacao\Responder::class)->name('avaliacoes.responder');
    Route::get('/avaliacoes/{periodo}/{turma}/{student}/pdf', [\App\Modules\GestaoEducacional\Http\Controllers\AvaliacaoPdfController::class, 'exportar'])->name('avaliacoes.pdf');
});

Route::prefix('empresa')->name('company.')->middleware('auth:company')->group(function () {
    Route::get('/dashboard', \App\Modules\Company\UI\Livewire\Dashboard::class)->name('dashboard');
    Route::get('/avaliadores', \App\Modules\Company\UI\Livewire\GestoresManager::class)->name('gestores');
    Route::get('/aprendizes', \App\Modules\Company\UI\Livewire\AprendizesManager::class)->name('aprendizes');
});

Route::prefix('alunos')->name('student.')->middleware('auth:student')->group(function () {
    Route::get('/solicitacoes', \App\Modules\Student\UI\Livewire\MinhasSolicitacoes::class)->name('solicitacoes');
    Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
    Route::get('/meus-documentos', \App\Modules\Student\UI\Livewire\DocumentManager::class)->name('student.documentos');
    Route::get('/meu-perfil', \App\Modules\Student\UI\Livewire\ProfileManager::class)->name('profile');
});