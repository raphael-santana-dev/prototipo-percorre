<?php

namespace App\Providers;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Login as UserLogin;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

use App\Models\AuditoriaLog;
use App\Modules\ACL\UI\Livewire\PermissionManager;
use App\Modules\ACL\UI\Livewire\RoleManager;
use App\Modules\ACL\UI\Livewire\RolePermissionManager;
use App\Modules\Auth\UI\Livewire\Login;
use App\Modules\Auth\UI\Livewire\LogoutButton;
use App\Modules\Corporate\UI\Livewire\UserExtraPermissionManager;
use App\Modules\Corporate\UI\Livewire\UserManager;
use App\Modules\Curso\Domain\Repositories\CursoRepositoryInterface;
use App\Modules\Curso\Infrastructure\Persistence\EloquentCursoRepository;
use App\Modules\Dashboard\UI\Livewire\Dashboard;
use App\Modules\FeatureToggle\Application\Services\FeatureService;
use App\Modules\FeatureToggle\UI\Livewire\FeatureManager;
use App\Modules\Portal\UI\Livewire\Auth\LogoutButton as PortalLogout;
use App\Modules\Report\UI\Livewire\ChartWidget;
use App\Modules\Student\UI\Livewire\Dashboard\Dashboard as StudentDashboard;
use App\Modules\Turno\Domain\Repositories\TurnoRepositoryInterface;
use App\Modules\Turno\Infrastructure\Persistence\EloquentTurnoRepository;
use App\Modules\Turno\UI\Livewire\TurnoManager;
use App\Modules\Unidade\Domain\Repositories\UnidadeRepositoryInterface;
use App\Modules\Unidade\Infrastructure\Persistence\EloquentUnidadeRepository;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TurnoRepositoryInterface::class, EloquentTurnoRepository::class);
        $this->app->bind(UnidadeRepositoryInterface::class, EloquentUnidadeRepository::class);
        $this->app->bind(CursoRepositoryInterface::class, EloquentCursoRepository::class);
    }

    public function boot(): void
    {
        // 1. Esquema HTTPS controlado por configuração (evita quebra em teste via IP)
        if (config('app.force_https', $this->app->environment('production'))) {
            URL::forceScheme('https');
        }

        // 2. Observabilidade global: alerta N+1 em dev/teste (sem quebrar telas) e loga queries >= 500ms
        if (!$this->app->isProduction()) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
                Log::warning('Lazy loading (possível N+1) detectado', [
                    'model'    => $model::class,
                    'relation' => $relation,
                    'url'      => $this->app->runningInConsole() ? 'console' : request()->fullUrl(),
                ]);
            });
        }

        

        DB::listen(function (QueryExecuted $query): void {
            if ($query->time < 500) {
                return;
            }

            Log::warning('Query lenta detectada (>= 500ms)', [
                'time_ms' => round($query->time, 2),
                'sql'     => $query->sql,
                'url'     => $this->app->runningInConsole() ? 'console' : request()->fullUrl(),
            ]);
        });

        // 3. Superusuário 'dev' com checagem segura para múltiplos guards (web/student/company)
        Gate::before(function ($user, $ability) {
            return method_exists($user, 'hasRole') && $user->hasRole('dev') ? true : null;
        });

        Blade::if('feature', function (string $name) {
            return app(FeatureService::class)->isActive($name);
        });

        Livewire::setUpdateRoute(function ($handle) {
            return Route::post('/livewire/update', $handle)->middleware('web');
        });

        $this->registrarComponentesLivewire();
        $this->registrarEventosAutenticacao();
    }

    private function registrarComponentesLivewire(): void
    {
        $componentes = [
            // Auth & Dashboard
            'auth.login'                                     => Login::class,
            'auth.logout-button'                             => LogoutButton::class,
            'auth.profile-manager'                           => \App\Modules\Auth\UI\Livewire\ProfileManager::class,
            'auth.forgot-password'                           => \App\Modules\Portal\UI\Livewire\Auth\ForgotPassword::class,
            'auth.force-change'                              => \App\Modules\Portal\UI\Livewire\Auth\ForcePasswordChange::class,
            'auth.reset-password'                            => \App\Modules\Portal\UI\Livewire\Auth\ResetPassword::class,
            'portal.auth.logout-button'                      => PortalLogout::class,
            'dashboard.dashboard'                            => Dashboard::class,
            'report.dashboard'                               => \App\Modules\Report\UI\Livewire\Dashboard::class,
            'chart-widget'                                   => ChartWidget::class,

            // Feature Toggles, ACL & Corporate
            'feature-toggle.manager'                         => FeatureManager::class,
            'acl.role-manager'                               => RoleManager::class,
            'acl.permission-manager'                         => PermissionManager::class,
            'acl.role-permission-manager'                    => RolePermissionManager::class,
            'corporate.user-manager'                         => UserManager::class,
            'corporate.user-extra-permission-manager'        => UserExtraPermissionManager::class,
            'corporate.user-details'                         => \App\Modules\Corporate\UI\Livewire\UserDetails::class,

            // Instituição
            'turno.turno-manager'                            => TurnoManager::class,
            'unidade.unidade-manager'                        => \App\Modules\Unidade\UI\Livewire\UnidadeManager::class,
            'unidade.unidade-detalhes'                       => \App\Modules\Unidade\UI\Livewire\UnidadeDetalhes::class,
            'curso.curso-manager'                            => \App\Modules\Curso\UI\Livewire\CursoManager::class,
            'escola.listagem'                                => \App\Modules\Escola\UI\Livewire\EscolaManager::class,

            // Ciclos & Inscrições
            'period.period-manager'                          => \App\Modules\Period\UI\Livewire\PeriodManager::class,
            'period.period-create'                           => \App\Modules\Period\UI\Livewire\PeriodCreate::class,
            'period.dynamic-fields'                          => \App\Modules\FormBuilder\UI\Livewire\DynamicFields::class,
            'period.period-details'                          => \App\Modules\Period\UI\Livewire\PeriodDetails::class,
            'period.period-edit'                             => \App\Modules\Period\UI\Livewire\PeriodEdit::class,
            'period.regras-manager'                          => \App\Modules\Period\UI\Livewire\RegrasManager::class,
            'registration.registration-manager'              => \App\Modules\Registration\UI\Livewire\RegistrationManager::class,
            'registration.status-manager'                    => \App\Modules\Registration\UI\Livewire\StatusManager::class,
            'registration.registration-details'              => \App\Modules\Registration\UI\Livewire\RegistrationDetails::class,
            'registration.kanban-board'                      => \App\Modules\Registration\UI\Livewire\KanbanBoard::class,
            'inscricao.retomada'                             => \App\Modules\Registration\UI\Livewire\RetomarInscricao::class,

            // Website & Portal do Estudante
            'website.home'                                   => \App\Modules\Website\UI\Livewire\Home::class,
            'website.inscricao'                              => \App\Modules\Website\UI\Livewire\Inscricao::class,
            'student.student-manager'                        => \App\Modules\Student\UI\Livewire\StudentManager::class,
            'student.student-details'                        => \App\Modules\Student\UI\Livewire\StudentDetails::class,
            'student.dashboard'                              => StudentDashboard::class,
            'student.profile-manager'                        => \App\Modules\Student\UI\Livewire\ProfileManager::class,
            'student.minhas-solicitacoes'                    => \App\Modules\Student\UI\Livewire\MinhasSolicitacoes::class,
            'student.documentos'                             => \App\Modules\Student\UI\Livewire\DocumentManager::class,

            // Conteúdo & Formulários
            'conteudo.portal-noticias'                       => \App\Modules\Conteudo\UI\Livewire\PortalNoticias::class,
            'conteudo.conteudo-publico'                      => \App\Modules\Conteudo\UI\Livewire\ConteudoPublico::class,
            'conteudo.categoria-manager'                     => \App\Modules\Conteudo\UI\Livewire\ConteudoCategoriaManager::class,
            'conteudo.conteudo-manager'                      => \App\Modules\Conteudo\UI\Livewire\ConteudoManager::class,
            'conteudo.conteudo-form'                         => \App\Modules\Conteudo\UI\Livewire\ConteudoForm::class,
            'form.builder'                                   => \App\Modules\FormBuilder\UI\Livewire\Hub::class,
            'forms.response-details'                         => \App\Modules\Forms\UI\Livewire\ResponseDetails::class,
            'forms.form-manager'                             => \App\Modules\Forms\UI\Livewire\FormManager::class,
            'forms.formulario'                               => \App\Modules\Website\UI\Livewire\FormularioPublico::class,
            'forms.form-details'                             => \App\Modules\Forms\UI\Livewire\FormDetails::class,
            'forms.form-edit'                                => \App\Modules\Forms\UI\Livewire\FormEdit::class,
            'forms.form-spreadsheet'                         => \App\Modules\Forms\UI\Livewire\FormSpreadsheet::class,

            // Admin, System Tasks & Auditoria
            'admin.notification-badge'                       => \App\Modules\Admin\UI\Livewire\NotificationBadge::class,
            'admin.configuracoes-gerais'                     => \App\Modules\Admin\UI\Livewire\ConfiguracoesGeraisManager::class,
            'admin.solicitacoes-manager'                     => \App\Modules\Admin\UI\Livewire\SolicitacoesManager::class,
            'system-tasks.system-task-manager'               => \App\Modules\SystemTasks\UI\Livewire\SystemTaskManager::class,
            'system-tasks.system-task-progress'              => \App\Modules\SystemTasks\UI\Livewire\SystemTaskProgress::class,
            'system-tasks.system-task-config-manager'        => \App\Modules\SystemTasks\UI\Livewire\SystemTaskConfigManager::class,
            'system.errors.index'                            => \App\Modules\Auditoria\UI\Livewire\ErrorLogManager::class,
            'auditoria.auditoria-manager'                    => \App\Modules\Auditoria\UI\Livewire\AuditoriaManager::class,

            // Comunicação & Suri
            'comunicacao.template-form'                      => \App\Modules\Comunicacao\UI\Livewire\Template\TemplateForm::class,
            'comunicacao.template-manager'                   => \App\Modules\Comunicacao\UI\Livewire\Template\TemplateManager::class,
            'comunicacao.comunicado-form'                    => \App\Modules\Comunicacao\UI\Livewire\Comunicado\ComunicadoForm::class,
            'comunicacao.comunicado-manager'                 => \App\Modules\Comunicacao\UI\Livewire\Comunicado\ComunicadoManager::class,
            'comunicacao.automacao-form'                     => \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoForm::class,
            'comunicacao.automacao-manager'                  => \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoManager::class,
            'comunicacao.automacao-details'                  => \App\Modules\Comunicacao\UI\Livewire\Automacao\AutomacaoDetails::class,
            'comunicacao.email-log-manager'                  => \App\Modules\Comunicacao\UI\Livewire\EmailLog\EmailLogManager::class,
            'comunicacao.esteira-form'                       => \App\Modules\Comunicacao\UI\Livewire\Automacao\EsteiraForm::class,
            'comunicacao.esteira-manager'                    => \App\Modules\Comunicacao\UI\Livewire\Automacao\EsteiraManager::class,
            'comunicacao.esteira-details'                    => \App\Modules\Comunicacao\UI\Livewire\Automacao\EsteiraDetails::class,
            'comunicacao.suri.monitor'                       => \App\Modules\Comunicacao\UI\Livewire\SuriWebhookMonitor::class,
            'comunicacao.dashboard'                          => \App\Modules\Comunicacao\UI\Livewire\ComunicacaoDashboard::class,
            'comunicacao.suri.laboratorio'                   => \App\Modules\Comunicacao\UI\Livewire\Suri\SuriTestDashboard::class,

            // Gestão Educacional & Matrícula IA
            'gestao-educacional.gerador-mock'                => \App\Modules\GestaoEducacional\UI\Livewire\GeradorMock::class,
            'gestao-educacional.gerador-mock-aprendizagem'   => \App\Modules\GestaoEducacional\UI\Livewire\GeradorMockAprendizagem::class,
            'gestao-educacional.avalicao.listagem'           => \App\Modules\GestaoEducacional\UI\Livewire\Avaliacao\Listagem::class,
            'gestao-educacional.avalicao.responder'          => \App\Modules\GestaoEducacional\UI\Livewire\Avaliacao\Responder::class,
            'gestao-educacional.avalicao.relatorios'         => \App\Modules\GestaoEducacional\UI\Livewire\Avaliacao\Relatorios::class,
            'gestao-educacional.periodo-avaliacao.listagem'  => \App\Modules\GestaoEducacional\UI\Livewire\PeriodoAvaliacao\Listagem::class,
            'gestao-educacional.periodo-avaliacao.detalhes'  => \App\Modules\GestaoEducacional\UI\Livewire\PeriodoAvaliacao\Detalhes::class,
            'gestao-educacional.matriculas.listagem'         => \App\Modules\GestaoEducacional\UI\Livewire\Matricula\Listagem::class,
            'gestao-educacional.matriculas.detalhes'         => \App\Modules\GestaoEducacional\UI\Livewire\Matricula\Detalhes::class,
            'gestao-educacional.turmas.listagem'             => \App\Modules\GestaoEducacional\UI\Livewire\Turma\Listagem::class,
            'gestao-educacional.turmas.detalhes'             => \App\Modules\GestaoEducacional\UI\Livewire\Turma\Detalhes::class,
            'aprendizagem.listagem'                          => \App\Modules\GestaoEducacional\UI\Livewire\CicloAprendizagem\Listagem::class,
            'aprendizagem.acompanhamento'                    => \App\Modules\GestaoEducacional\UI\Livewire\CicloAprendizagem\Acompanhamento::class,
            'aprendizagem.formulario'                        => \App\Modules\GestaoEducacional\UI\Livewire\FormularioAprendizagem::class,
            'processo-matricula.iaconfig'                    => \App\Modules\Matricula\UI\Livewire\IaConfigManager::class,
            'processo-matricula.portal'                      => \App\Modules\Matricula\UI\Livewire\PortalMatricula::class,
            'processo-matricula.processo'                    => \App\Modules\Matricula\UI\Livewire\ProcessoMatriculaManager::class,

            // Empresas
            'company.aprendizes-manager'                     => \App\Modules\Company\UI\Livewire\AprendizesManager::class,
            'company.dashboard'                              => \App\Modules\Company\UI\Livewire\Dashboard::class,
            'company.gestores-manager'                       => \App\Modules\Company\UI\Livewire\GestoresManager::class,
            'company.empresas'                               => \App\Modules\Company\UI\Livewire\EmpresaManager::class,
            'company.empresas-detalhes'                      => \App\Modules\Company\UI\Livewire\EmpresaDetalhes::class,

            // Financeiro & Testes
            'financeiro-orcamento.manager'                   => \App\Modules\Financeiro\UI\Livewire\OrcamentoManager::class,
            'financeiro-aprovacao.manager'                   => \App\Modules\Financeiro\UI\Livewire\OrcamentoAprovacaoManager::class,
            'financeiro-centrocusto.manager'                 => \App\Modules\Financeiro\UI\Livewire\CentroCustoManager::class,
            'financeiro-natureza.manager'                    => \App\Modules\Financeiro\UI\Livewire\NaturezaManager::class,
            'financeiro.orcamentos.editor'                   => \App\Modules\Financeiro\UI\Livewire\OrcamentoEditor::class,
            'financeiro.aprovacoes.editor'                   => \App\Modules\Financeiro\UI\Livewire\OrcamentoAprovacaoEditor::class,
            'teste-rd.crm'                                   => \App\Modules\Teste\RDCrm\UI\Livewire\RdCrmManager::class,
            'teste-design'                                   => \App\Modules\Teste\RDCrm\UI\Livewire\DesignSystemViewer::class,
        ];

        foreach ($componentes as $alias => $classe) {
            Livewire::component($alias, $classe);
        }
    }

    private function registrarEventosAutenticacao(): void
    {
        // Executa a expiração de permissões temporárias apenas 1x por dia na sessão (em vez de toda requisição)
        Event::listen(Authenticated::class, function (Authenticated $event): void {
            $user = $event->user;

            if (!$user || !method_exists($user, 'permissions')) {
                return;
            }

            $hoje = now()->toDateString();
            $chaveVerificacao = 'perm_exp_check_' . md5($user::class . ':' . $user->getAuthIdentifier());

            if (request()->hasSession()) {
                if (request()->session()->get($chaveVerificacao) === $hoje) {
                    return;
                }
                request()->session()->put($chaveVerificacao, $hoje);
            } else {
                static $verificadosNaRequisicao = [];
                if (isset($verificadosNaRequisicao[$chaveVerificacao])) {
                    return;
                }
                $verificadosNaRequisicao[$chaveVerificacao] = true;
            }

            $expiredPermissionIds = DB::table('model_has_permissions')
                ->where('model_id', $user->getAuthIdentifier())
                ->where('model_type', $user::class)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $hoje)
                ->pluck('permission_id');

            if ($expiredPermissionIds->isNotEmpty()) {
                $user->permissions()->detach($expiredPermissionIds);
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }
        });

        Event::listen(function (UserLogin $event): void {
            $usuario = $event->user;

            if ($usuario && request()->hasSession()) {
                $chaveVerificacao = 'perm_exp_check_' . md5($usuario::class . ':' . $usuario->getAuthIdentifier());
                request()->session()->forget($chaveVerificacao);
            }

            AuditoriaLog::create([
                'tabela_alterada'     => 'users',
                'registro_id'         => $usuario->id,
                'acao'                => 'login',
                'informacao_anterior' => null,
                'nova_informacao'     => ['mensagem' => 'Sessão iniciada com sucesso'],
                'usuario_id'          => $usuario->id,
                'usuario_nome'        => $usuario->name,
                'usuario_role'        => $this->resolverRolePrincipal($usuario),
                'usuario_login'       => $usuario->email,
                'ip'                  => request()->ip(),
                'navegador'           => request()->userAgent(),
            ]);
        });

        Event::listen(function (Logout $event): void {
            $usuario = $event->user;

            if ($usuario) {
                AuditoriaLog::create([
                    'tabela_alterada'     => 'users',
                    'registro_id'         => $usuario->id,
                    'acao'                => 'logout',
                    'informacao_anterior' => null,
                    'nova_informacao'     => ['mensagem' => 'Sessão encerrada (Manual ou Inatividade)'],
                    'usuario_id'          => $usuario->id,
                    'usuario_nome'        => $usuario->name,
                    'usuario_role'        => $this->resolverRolePrincipal($usuario),
                    'usuario_login'       => $usuario->email,
                    'ip'                  => request()->ip(),
                    'navegador'           => request()->userAgent(),
                ]);
            }
        });
    }

    private function resolverRolePrincipal(object $usuario): string
    {
        if (method_exists($usuario, 'relationLoaded') && $usuario->relationLoaded('roles')) {
            return (string) ($usuario->roles->first()?->name ?? 'N/A');
        }

        if (method_exists($usuario, 'getRoleNames')) {
            return (string) ($usuario->getRoleNames()->first() ?? 'N/A');
        }

        return 'N/A';
    }
}