<div class="flex min-h-screen bg-white dark:bg-gray-900 w-full">

    <div class="hidden lg:flex lg:w-1/2 relative bg-[#2b0940] items-center justify-center overflow-hidden">
        <div class="absolute inset-0 bg-cover bg-center bg-no-repeat opacity-40 mix-blend-screen"
             style="background-image: url('{{ asset('images/bg-hero.svg') }}');"></div>

        <div class="relative z-10 text-white text-center px-12 lg:px-24">
            <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}"
                 alt="Instituto Percorre"
                 decoding="async"
                 fetchpriority="high"
                 class="h-16 w-auto mx-auto mb-10 drop-shadow-lg">
            <h1 class="text-4xl lg:text-5xl font-extrabold tracking-tight mb-6 leading-tight">
                Bem-vindo(a) ao <br><span class="text-ponkan-400">Portal Percorre</span>
            </h1>
            <p class="text-lg text-white/80 font-medium">
                Acesse sua conta para continuar sua jornada educacional ou administrativa.
            </p>
        </div>
    </div>

    <div class="w-full lg:w-1/2 flex items-center justify-center p-8 sm:p-12 lg:p-24 bg-gray-50 dark:bg-gray-950">

        <div class="w-full max-w-md space-y-8 animate-fade-in-down">
            <div class="text-center pb-2">
                <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}"
                     alt="Instituto Percorre"
                     decoding="async"
                     class="h-12 w-auto mx-auto mb-6 lg:hidden brightness-0 dark:invert">
                <h2 class="text-3xl font-extrabold text-gray-900 dark:text-white">Acesso à Conta</h2>
                <p class="mt-2 text-sm font-medium text-gray-500 dark:text-gray-400">
                    Insira suas credenciais para entrar no sistema
                </p>
            </div>

            <form wire:submit="authenticate" class="space-y-6 mt-8" x-data="{ mostrarSenha: false }">
                <div>
                    <label for="email" class="block text-sm font-bold text-gray-700 dark:text-gray-300">E-mail</label>
                    <div class="relative mt-2">
                        <i class="absolute text-gray-400 -translate-y-1/2 left-4 top-1/2 ph ph-envelope-simple text-lg pointer-events-none"></i>
                        <input id="email"
                               type="email"
                               inputmode="email"
                               autocomplete="username"
                               wire:model="email"
                               class="w-full pl-12 pr-4 py-3 bg-white border border-gray-200 rounded-xl shadow-sm focus:border-purpura-500 focus:ring-2 focus:ring-purpura-500/20 dark:bg-gray-900 dark:border-gray-700 dark:text-white transition-all"
                               placeholder="seu@email.com"
                               required
                               autofocus>
                    </div>
                    @error('email') <span class="block mt-1 text-xs font-semibold text-red-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="password" class="block text-sm font-bold text-gray-700 dark:text-gray-300">Senha</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-bold text-purpura-600 hover:text-purpura-700 dark:text-purpura-400">
                            Esqueceu a senha?
                        </a>
                    </div>
                    <div class="relative">
                        <i class="absolute text-gray-400 -translate-y-1/2 left-4 top-1/2 ph ph-lock-key text-lg pointer-events-none"></i>
                        <input id="password"
                               :type="mostrarSenha ? 'text' : 'password'"
                               autocomplete="current-password"
                               wire:model="password"
                               class="w-full pl-12 pr-11 py-3 bg-white border border-gray-200 rounded-xl shadow-sm focus:border-purpura-500 focus:ring-2 focus:ring-purpura-500/20 dark:bg-gray-900 dark:border-gray-700 dark:text-white transition-all"
                               placeholder="••••••••"
                               required>
                        <button type="button"
                                @click="mostrarSenha = !mostrarSenha"
                                class="absolute right-3.5 top-1/2 -translate-y-1/2 p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition"
                                :aria-label="mostrarSenha ? 'Ocultar senha' : 'Mostrar senha'">
                            <i class="ph text-lg" :class="mostrarSenha ? 'ph-eye-slash' : 'ph-eye'"></i>
                        </button>
                    </div>
                    @error('password') <span class="block mt-1 text-xs font-semibold text-red-500">{{ $message }}</span> @enderror
                </div>

                <div class="flex items-center">
                    <input id="remember"
                           type="checkbox"
                           wire:model.boolean="remember"
                           class="w-4 h-4 border-gray-300 rounded text-purpura-600 focus:ring-purpura-500 dark:border-gray-600 dark:bg-gray-900 cursor-pointer">
                    <label for="remember" class="block ml-3 text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                        Manter conectado
                    </label>
                </div>

                <div class="pt-4">
                    <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="authenticate"
                            class="flex items-center justify-center w-full px-4 py-3.5 text-sm font-bold text-white transition rounded-xl shadow-sm bg-[#2b0940] hover:bg-purpura-800 hover:-translate-y-0.5 disabled:opacity-70 disabled:cursor-wait disabled:hover:translate-y-0">
                        <span wire:loading.remove wire:target="authenticate" class="inline-flex items-center">
                            Acessar Portal <i class="ml-2 text-lg ph-bold ph-sign-in"></i>
                        </span>
                        <span wire:loading wire:target="authenticate" class="inline-flex items-center">
                            <i class="mr-2 text-lg ph-bold ph-spinner animate-spin"></i> Entrando...
                        </span>
                    </button>
                </div>
            </form>

            <div class="text-center pt-8 text-xs text-gray-400 dark:text-gray-500 font-medium">
                &copy; {{ date('Y') }} Instituto Percorre.
            </div>
        </div>
    </div>
</div>