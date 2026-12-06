<?php

namespace App\Modules\Portal\UI\Livewire\Auth;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Illuminate\Support\Facades\Password;

#[Layout('components.layouts.public')]
#[Title('Recuperar Senha - Instituto Percorre')]
class ForgotPassword extends Component
{
    public string $email = '';
    public string $status = '';
    public string $errorMessage = '';

    public function enviarLink(): void
    {
        $this->email = trim($this->email);

        $this->validate([
            'email' => 'required|email',
        ]);

        $this->status = '';
        $this->errorMessage = '';

        $tentativasEmail = array_values(array_unique([
            $this->email,
            mb_strtolower($this->email, 'UTF-8'),
        ]));

        foreach ($tentativasEmail as $emailBusca) {
            foreach (['users', 'students', 'company_users'] as $broker) {
                $response = Password::broker($broker)->sendResetLink(['email' => $emailBusca]);

                if ($response === Password::RESET_LINK_SENT) {
                    $this->status = trans($response);
                    return;
                }

                // Se o cadastro existe neste broker mas houve throttling ou outro erro, exibe o motivo real
                if ($response !== Password::INVALID_USER) {
                    $this->errorMessage = trans($response);
                    return;
                }
            }
        }

        $this->errorMessage = 'Não encontramos nenhum cadastro com este e-mail em nossos sistemas.';
    }

    public function render()
    {
        return view('livewire.portal.auth.forgot-password');
    }
}