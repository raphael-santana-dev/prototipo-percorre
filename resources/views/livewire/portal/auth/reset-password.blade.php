<div class="min-h-screen flex items-center justify-center bg-white dark:bg-gray-900 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full space-y-8">

        <div class="flex justify-start">
            <div class="p-3 bg-[#461a63] rounded-xl flex items-center justify-center">
                <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" class="h-8 w-auto" alt="Instituto Percorre">
            </div>
        </div>

        <div class="text-left mt-6">
            <h2 class="text-3xl font-bold text-gray-900 dark:text-white tracking-tight">Criar Nova Senha</h2>
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                Sua nova senha deve ser diferente das anteriores.
            </p>
        </div>

        <form x-data="{ password: '', passwordConfirmation: '', showPass: false, showConfirm: false }"
              @submit.prevent="$wire.redefinir(password, passwordConfirmation)"
              class="mt-8 space-y-5">

            @error('token')
                <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-xs font-medium text-red-700">
                    {{ $message }}
                </div>
            @enderror

            <div>
                <input wire:model="email"
                       type="email"
                       required
                       placeholder="Seu e-mail de cadastro"
                       @if($emailPreenchidoPelaUrl) readonly @endif
                       class="appearance-none block w-full px-4 py-3.5 border border-gray-300 dark:border-gray-700 rounded-lg sm:text-sm dark:bg-gray-800 {{ $emailPreenchidoPelaUrl ? 'bg-gray-50 text-gray-500 cursor-not-allowed' : 'text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purpura-500 focus:border-transparent' }}">
                @error('email') <span class="text-xs font-medium text-red-500 mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="space-y-4">
                <div>
                    <div class="relative">
                        <input x-model="password"
                               :type="showPass ? 'text' : 'password'"
                               autocomplete="new-password"
                               required
                               placeholder="Nova Senha"
                               class="appearance-none block w-full px-4 py-3.5 pr-11 border border-gray-300 dark:border-gray-700 rounded-lg placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purpura-500 focus:border-transparent sm:text-sm dark:bg-gray-800 dark:text-white transition-all">
                        <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-500 focus:outline-none">
                            <i class="ph text-xl" :class="showPass ? 'ph-eye-slash' : 'ph-eye'"></i>
                        </button>
                    </div>
                    @error('password') <span class="text-xs font-medium text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="relative">
                    <input x-model="passwordConfirmation"
                           :type="showConfirm ? 'text' : 'password'"
                           autocomplete="new-password"
                           required
                           placeholder="Confirmar Nova Senha"
                           class="appearance-none block w-full px-4 py-3.5 pr-11 border border-gray-300 dark:border-gray-700 rounded-lg placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-purpura-500 focus:border-transparent sm:text-sm dark:bg-gray-800 dark:text-white transition-all">
                    <button type="button" @click="showConfirm = !showConfirm" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-500 focus:outline-none">
                        <i class="ph text-xl" :class="showConfirm ? 'ph-eye-slash' : 'ph-eye'"></i>
                    </button>
                </div>
            </div>

            <div class="pt-2">
                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="redefinir"
                        class="w-full flex justify-center items-center gap-2 py-3.5 px-4 border border-transparent rounded-lg text-sm font-bold text-white bg-[#461a63] hover:bg-purpura-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purpura-500 transition-colors shadow-sm disabled:opacity-60">
                    <i class="ph ph-spinner animate-spin text-base" wire:loading wire:target="redefinir"></i>
                    <span wire:loading.remove wire:target="redefinir">Redefinir Senha</span>
                    <span wire:loading wire:target="redefinir">Redefinindo...</span>
                </button>
            </div>
        </form>
    </div>
</div>