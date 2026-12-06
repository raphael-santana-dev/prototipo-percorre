<?php

namespace App\Modules\Portal\UI\Livewire\Auth;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;

#[Layout('components.layouts.public')]
#[Title('Redefinir Senha - Instituto Percorre')]
class ResetPassword extends Component
{
    public string $token = '';
    public string $email = '';
    public bool $emailPreenchidoPelaUrl = false;

    public function mount(string $token, ?string $email = null): void
    {
        $this->token = $token;
        $this->email = trim((string) ($email ?: request()->route('email') ?: request()->query('email', '')));
        $this->emailPreenchidoPelaUrl = $this->email !== '';
    }

    public function redefinir(string $password = '', string $passwordConfirmation = '')
    {
        $this->resetErrorBag();

        Validator::make(
            [
                'token'                 => $this->token,
                'email'                 => trim($this->email),
                'password'              => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'token'    => ['required', 'string'],
                'email'    => ['required', 'email'],
                'password' => [
                    'required',
                    'confirmed',
                    PasswordRule::min(8)->mixedCase()->numbers()->symbols(),
                ],
            ]
        )->validate();

        $credentials = [
            'email'                 => trim($this->email),
            'password'              => $password,
            'password_confirmation' => $passwordConfirmation,
            'token'                 => $this->token,
        ];

        $resetCallback = function ($user, $newPassword) {
            $user->forceFill([
                'password' => Hash::make($newPassword),
            ]);

            if (array_key_exists('must_change_password', $user->getAttributes())) {
                $user->must_change_password = false;
            }

            $user->save();
        };

        $ultimoStatus = Password::INVALID_USER;

        foreach (['users', 'students', 'company_users'] as $broker) {
            $status = Password::broker($broker)->reset($credentials, $resetCallback);

            if ($status === Password::PASSWORD_RESET) {
                session()->flash('sucesso', 'Senha redefinida com sucesso! Você já pode fazer login.');
                return redirect()->route('login');
            }

            $ultimoStatus = $status;

            // Se o usuário foi encontrado neste broker mas o token falhou, preserva o erro real
            if ($status !== Password::INVALID_USER) {
                break;
            }
        }

        $this->addError('email', trans($ultimoStatus));
    }

    public function render()
    {
        return view('livewire.portal.auth.reset-password');
    }
}