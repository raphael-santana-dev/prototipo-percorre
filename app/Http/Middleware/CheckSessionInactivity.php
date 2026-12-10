<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class CheckSessionInactivity
{
    /**
     * Guards monitorados pelo controle de inatividade.
     */
    protected array $guards = ['web', 'student', 'company'];

    /**
     * Métodos de polling automático do Livewire que NÃO contam como atividade humana.
     */
    protected array $passiveLivewireMethods = [
        '__poll',
        'pingLock',
        'verificarLockInscricao',
        'monitorarProgresso',
        'atualizarContador',
    ];

    /**
     * Intervalo mínimo (em segundos) para persistir a atualização de atividade na sessão.
     */
    protected int $writeThrottleSeconds = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $activeGuard = $this->getAuthenticatedGuard();

        if (!$activeGuard) {
            return $next($request);
        }

        if ($request->routeIs('session.timeout-logout')) {
            return $next($request);
        }

        // Respeita a escolha "Manter conectado" / remember cookie
        if ($request->session()->get('manter_conectado') || Auth::guard($activeGuard)->viaRemember()) {
            return $next($request);
        }

        $maxIdleSeconds = max(60, ((int) config('session.lifetime', 120)) * 60);
        $now            = now()->timestamp;
        $lastActivity   = (int) $request->session()->get('last_human_activity', $now);

        if (($now - $lastActivity) >= $maxIdleSeconds) {
            return $this->forceLogout($request, $activeGuard);
        }

        if (!$this->isPassiveBackgroundRequest($request) && ($now - $lastActivity) >= $this->writeThrottleSeconds) {
            $request->session()->put('last_human_activity', $now);
        }

        return $next($request);
    }

    protected function getAuthenticatedGuard(): ?string
    {
        foreach ($this->guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return $guard;
            }
        }

        return null;
    }

    protected function isPassiveBackgroundRequest(Request $request): bool
    {
        if (!$request->hasHeader('X-Livewire') && !$request->is('livewire/update')) {
            return false;
        }

        $components = $request->input('components', []);
        if (empty($components) || !is_array($components)) {
            return false;
        }

        foreach ($components as $comp) {
            if (!empty($comp['updates'])) {
                return false;
            }

            foreach ($comp['calls'] ?? [] as $call) {
                $method = (string) ($call['method'] ?? '');
                if ($method !== '' && !in_array($method, $this->passiveLivewireMethods, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function forceLogout(Request $request, string $guard): Response
    {
        Auth::guard($guard)->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $loginRoute = Route::has('login')
            ? route('login', ['expired' => 1])
            : url('/login?expired=1');

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json([
                'message'  => 'Sua sessão expirou por inatividade.',
                'redirect' => $loginRoute,
            ], 419);
        }

        return redirect()->to($loginRoute)
            ->with('erro', 'Sua sessão foi encerrada automaticamente por inatividade.');
    }
}