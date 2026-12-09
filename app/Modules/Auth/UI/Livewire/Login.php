<?php

namespace App\Modules\Auth\UI\Livewire;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

#[Layout('components.layouts.public')]
#[Title('Acesso ao Portal - Instituto Percorre')]
class Login extends Component
{
    public string $email = '';
    public string $password = '';
    public bool $remember = false;

    private const GUARD_DASHBOARDS = [
        'web'     => 'dashboard',
        'student' => 'student.dashboard',
        'company' => 'company.dashboard',
    ];

    public function mount()
    {
        foreach (self::GUARD_DASHBOARDS as $guard => $routeName) {
            if (Auth::guard($guard)->check()) {
                return redirect()->route($routeName);
            }
        }
    }

    public function authenticate()
    {
        $this->email = Str::lower(trim($this->email));

        $this->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required'    => 'Informe seu e-mail.',
            'email.email'       => 'Informe um e-mail válido.',
            'password.required' => 'Informe sua senha.',
        ]);

        $throttleKey = $this->email . '|' . request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->reset('password');
            $this->addError('email', "Muitas tentativas de login. Tente novamente em {$seconds} segundos.");
            $this->dispatch('erro', msg: 'Conta bloqueada temporariamente por segurança.');
            return null;
        }

        $credenciais     = ['email' => $this->email, 'password' => $this->password];
        $manterConectado = (bool) $this->remember;

        foreach (self::GUARD_DASHBOARDS as $guard => $routeName) {
            if (Auth::guard($guard)->attempt($credenciais, $manterConectado)) {
                RateLimiter::clear($throttleKey);
                session()->regenerate();
                session(['manter_conectado' => $manterConectado]);

                return redirect()->intended(route($routeName));
            }
        }

        RateLimiter::hit($throttleKey, 60);
        $this->reset('password');

        $this->addError('email', 'As credenciais fornecidas estão incorretas.');
        $this->dispatch('erro', msg: 'E-mail ou senha incorretos. Tente novamente.');

        return null;
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}