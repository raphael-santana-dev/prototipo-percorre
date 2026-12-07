@php
    $isEmbedLayout = request()->boolean('embed');
    $isLoggedIn = false;
    $userName = '';
    $dashRoute = '';

    if (Auth::guard('web')->check()) {
        $isLoggedIn = true;
        $userName = Auth::guard('web')->user()->name;
        $dashRoute = route('dashboard');
    } elseif (Auth::guard('student')->check()) {
        $isLoggedIn = true;
        $userName = Auth::guard('student')->user()->name;
        $dashRoute = route('student.dashboard');
    } elseif (Auth::guard('company')->check()) {
        $isLoggedIn = true;
        $userName = Auth::guard('company')->user()->name;
        $dashRoute = route('company.dashboard');
    }
@endphp

<!DOCTYPE html>
@if(app()->environment('production'))
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
@else
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}" 
          x-data="{ 
              tema: localStorage.getItem('tema_sistema') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'),
              toggleTema() {
                  this.tema = this.tema === 'light' ? 'dark' : 'light';
                  localStorage.setItem('tema_sistema', this.tema);
                  document.documentElement.classList.toggle('dark', this.tema === 'dark');
              }
          }" 
          x-init="document.documentElement.classList.toggle('dark', tema === 'dark')"
          :class="tema === 'dark' ? 'dark h-full' : 'h-full'">
@endif
      
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Instituto Percorre' }}</title>

    <script>
        (function() {
            var d = document.documentElement;
            @if(!app()->environment('production'))
                var tema = localStorage.getItem('tema_sistema');
                if (!tema) {
                    tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                    localStorage.setItem('tema_sistema', tema);
                }
                d.classList.toggle('dark', tema === 'dark');
            @else
                d.classList.remove('dark');
            @endif

            var params = new URLSearchParams(window.location.search);
            var embedParam = (params.get('embed') || '').toLowerCase();
            var isEmbedQuery = embedParam === '1' || embedParam === 'true';
            var isInIframe = false;
            try { isInIframe = window.self !== window.top; } catch (e) { isInIframe = true; }

            if (isEmbedQuery || isInIframe) {
                d.classList.add('is-embed');
            }
        })();
    </script>

    <style>
        html.is-embed body {
            background: transparent !important;
        }
        html.is-embed .js-public-navbar,
        html.is-embed .js-public-footer,
        html.is-embed .js-embed-hide {
            display: none !important;
        }
    </style>

    @includeIf('components.partials.analytics-heatmap')
    
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>

<body class="flex flex-col min-h-screen text-gray-900 transition-colors duration-300 {{ $isEmbedLayout ? 'bg-transparent' : 'bg-slate-50 dark:bg-gray-950' }} dark:text-gray-100 antialiased relative overflow-x-hidden">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-NCLCLKXJ"
    height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    @if(!$isEmbedLayout)
    <div x-data="{ drawerOpen: false }" class="js-public-navbar">
        
        <!-- NAVBAR PÚBLICA -->
        <nav class="transition-colors duration-300 bg-[#310B47] border-b border-white/10 dark:bg-gray-900 dark:border-gray-800 relative z-30">
            <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-16">
                    
                    <div class="flex items-center gap-4">
                        <button @click="drawerOpen = true" class="p-2 -ml-2 text-white/80 rounded-md md:hidden hover:bg-white/10 dark:text-gray-300 dark:hover:bg-gray-800 focus:outline-none transition-colors">
                            <i class="text-2xl ph ph-list"></i>
                        </button>
                        <a href="/" class="flex-shrink-0 flex items-center transition-opacity hover:opacity-90">
                            <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" class="h-9 w-auto" alt="Instituto Percorre">
                        </a>
                    </div>

                    <div class="hidden items-center gap-4 md:flex">
                        @php
                            $emailDevPublic = strtolower(trim(
                                Auth::guard('web')->user()?->email
                                ?? Auth::guard('student')->user()?->email
                                ?? Auth::guard('company')->user()?->email
                                ?? ''
                            ));
                        @endphp
                        @if($emailDevPublic === 'dev@percorre.com')
                            @php
                                $envRawPub = strtolower((string) app()->environment());
                                if (in_array($envRawPub, ['production', 'prod', 'producao', 'produção'], true)) {
                                    $envNomePub = 'Produção';
                                    $envClassesPub = 'bg-emerald-500/20 text-emerald-300 border-emerald-400/40';
                                    $envDotPub = 'bg-emerald-400 animate-pulse';
                                } elseif (in_array($envRawPub, ['staging', 'homolog', 'homologacao', 'homologação', 'hml', 'testing'], true)) {
                                    $envNomePub = 'Homologação';
                                    $envClassesPub = 'bg-amber-500/20 text-amber-300 border-amber-400/40';
                                    $envDotPub = 'bg-amber-400';
                                } else {
                                    $envNomePub = 'Local';
                                    $envClassesPub = 'bg-sky-500/20 text-sky-300 border-sky-400/40';
                                    $envDotPub = 'bg-sky-400';
                                }
                            @endphp
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider border {{ $envClassesPub }} shrink-0 select-none"
                                  title="Ambiente atual do sistema (APP_ENV: {{ app()->environment() }})">
                                <span class="w-2 h-2 rounded-full {{ $envDotPub }}"></span>
                                <span>{{ $envNomePub }}</span>
                            </span>
                        @endif

                        @if(!app()->environment('production'))
                            <button @click="toggleTema()" type="button" title="Alternar Tema" class="p-2 rounded-full flex items-center justify-center text-white/90 transition-colors hover:bg-white/10 dark:text-gray-300 dark:hover:bg-gray-800">
                                <i class="ph ph-moon text-xl" x-show="tema === 'light'"></i>
                                <i class="ph ph-sun text-xl text-[#FFA301]" x-show="tema === 'dark'" x-cloak></i>
                            </button>

                            <div class="w-px h-5 bg-white/20 dark:bg-gray-700"></div>
                        @endif

                        @if($isLoggedIn)
                            <div class="flex items-center gap-4">
                                <span class="text-sm font-medium text-white/90">Olá, {{ explode(' ', $userName)[0] }}</span>
                                <a href="{{ $dashRoute }}" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-[#310B47] bg-[#FFA301] hover:bg-[#e08e00] rounded-full transition-colors shadow-sm flex items-center gap-1.5">
                                    Meu Painel <i class="ph-bold ph-arrow-right text-sm"></i>
                                </a>
                                <livewire:portal.auth.logout-button />
                            </div>
                        @else
                            @if(!app()->environment('production'))
                                <a href="{{ route('login') }}" class="px-5 py-2.5 text-xs font-bold uppercase tracking-wider text-[#310B47] bg-[#FFA301] hover:bg-[#e08e00] rounded-full transition-colors shadow-sm flex items-center gap-2">
                                    Acessar Conta <i class="ph-bold ph-sign-in text-sm"></i>
                                </a>
                            @endif
                        @endif
                    </div>

                    @if(!app()->environment('production'))
                        <div class="flex md:hidden">
                            <button @click="toggleTema()" type="button" class="flex items-center justify-center p-2 text-white/90 transition-colors rounded-full hover:bg-white/10 dark:text-gray-300">
                                <i class="text-lg ph ph-moon" x-show="tema === 'light'"></i>
                                <i class="text-lg ph ph-sun text-[#FFA301]" x-show="tema === 'dark'" x-cloak></i>
                            </button>
                        </div>
                    @endif

                </div>
            </div>
        </nav>

        <!-- NAVIGATION DRAWER (MOBILE) -->
        <div x-show="drawerOpen" x-transition.opacity.duration.300ms @click="drawerOpen = false" class="fixed inset-0 z-40 bg-gray-900/60 backdrop-blur-sm md:hidden" x-cloak></div>

        <div class="fixed inset-y-0 left-0 z-50 flex flex-col w-4/5 max-w-sm transition-transform duration-300 ease-in-out transform bg-white shadow-2xl dark:bg-gray-900 md:hidden" :class="drawerOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="relative flex-shrink-0 h-36 overflow-hidden bg-[#310B47] flex items-center px-6">
                <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" alt="Instituto Percorre" class="h-8 w-auto">
            </div>

            <div class="flex-1 px-4 py-6 space-y-3 overflow-y-auto border-b border-gray-100 dark:border-gray-800">
                @if($isLoggedIn)
                    <div class="flex items-center gap-3 px-4 py-3 mb-4 rounded-xl bg-gray-50 dark:bg-gray-800">
                        <div class="w-10 h-10 rounded-full bg-purpura-100 flex items-center justify-center text-purpura-700 font-bold">
                            {{ strtoupper(substr($userName, 0, 2)) }}
                        </div>
                        <div>
                            <p class="text-sm font-bold text-gray-900 dark:text-white">{{ $userName }}</p>
                            <a href="{{ $dashRoute }}" class="text-xs text-purpura-600 dark:text-purpura-400 font-bold hover:underline">Ir para o Painel</a>
                        </div>
                    </div>
                    <livewire:portal.auth.logout-button cssClass="w-full flex items-center justify-center gap-2 px-4 py-3 text-xs font-bold uppercase tracking-wider text-red-600 border border-red-200 rounded-full hover:bg-red-50 dark:border-red-900/50 dark:hover:bg-red-900/20 transition-colors" />
                @else
                    @if(!app()->environment('production'))
                        <a href="{{ route('login') }}" class="flex items-center justify-center w-full gap-2 px-4 py-3 text-xs font-bold uppercase tracking-wider text-[#310B47] bg-[#FFA301] hover:bg-[#e08e00] rounded-full transition-colors">
                            <i class="text-base ph ph-sign-in"></i> Acessar Conta
                        </a>
                    @endif
                @endif
            </div>
            
            <div class="p-4 flex justify-end">
                <button @click="drawerOpen = false" class="px-4 py-2 text-xs font-bold uppercase text-gray-600 bg-gray-100 rounded-full dark:bg-gray-800 dark:text-gray-300 transition-colors hover:bg-gray-200">
                    Fechar
                </button>
            </div>
        </div>
    </div>
    @endif

    <main class="flex-1 flex flex-col relative">
        {{ $slot }}

        @if($isEmbedLayout && !app()->environment('production'))
            <button @click="toggleTema()" type="button" title="Alternar Tema" class="fixed bottom-6 right-6 z-50 flex items-center justify-center w-12 h-12 bg-white border border-gray-200 rounded-full shadow-lg text-gray-600 hover:bg-gray-50 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700 transition-all duration-300">
                <i class="text-2xl ph-fill ph-moon" x-show="tema === 'light'"></i>
                <i class="text-2xl ph-fill ph-sun text-[#FFA301]" x-show="tema === 'dark'" x-cloak></i>
            </button>
        @endif
    </main>

    @if(!$isEmbedLayout)
    <footer class="js-public-footer bg-[#1f072e] text-gray-300 pt-16 pb-12 transition-colors duration-300 mt-auto relative z-10 dark:bg-gray-950 dark:border-t dark:border-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-10 pb-12 border-b border-white/10">
                <div class="md:col-span-5 lg:col-span-6 space-y-5">
                    <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" alt="Instituto Percorre" class="h-9 w-auto">
                    <p class="text-sm text-gray-300/90 max-w-sm leading-relaxed font-normal">
                        Formação profissional gratuita e empregabilidade para jovens e PcD desde 1998.
                    </p>
                </div>
                <div class="md:col-span-2 space-y-3">
                    <h3 class="text-xs font-bold text-white uppercase tracking-wider">Estudante</h3>
                    <ul class="space-y-2 text-sm text-gray-400">
                        <li><a href="#" class="hover:text-white transition-colors">Cursos</a></li>
                        <li><a href="#" class="hover:text-white transition-colors">Quem somos</a></li>
                    </ul>
                </div>
                <div class="md:col-span-2 space-y-3">
                    <h3 class="text-xs font-bold text-white uppercase tracking-wider">Empresa</h3>
                    <ul class="space-y-2 text-sm text-gray-400">
                        <li><a href="#" class="hover:text-white transition-colors">Contratar talentos</a></li>
                        <li><a href="#" class="hover:text-white transition-colors">Apoie o Percorre</a></li>
                    </ul>
                </div>
                <div class="md:col-span-3 lg:col-span-2 space-y-3">
                    <h3 class="text-xs font-bold text-white uppercase tracking-wider">Contato</h3>
                    <ul class="space-y-2 text-sm text-gray-400">
                        <li><a href="mailto:contato@percorre.org.br" class="hover:text-white transition-colors">contato@percorre.org.br</a></li>
                        <li><span class="text-gray-400">(11) 2503-2617</span></li>
                        <li><a href="#" class="hover:text-white transition-colors">Instagram</a></li>
                        <li><a href="#" class="hover:text-white transition-colors">LinkedIn</a></li>
                    </ul>
                </div>
            </div>
            <div class="pt-8 flex flex-col md:flex-row items-center justify-between gap-4 text-xs text-gray-400">
                <p>© {{ date('Y') }} Instituto Percorre - CNPJ 02.449.283/0001-89</p>
                <div class="flex flex-col sm:flex-row items-center gap-4 sm:gap-6">
                    <div class="flex items-center gap-4">
                        <a href="#" class="hover:text-white transition-colors">Política de Privacidade</a>
                        <span>·</span>
                        <a href="#" class="hover:text-white transition-colors">Termos de Uso</a>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="#" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 flex items-center justify-center text-white transition-colors"><i class="ph ph-linkedin-logo text-base"></i></a>
                        <a href="#" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 flex items-center justify-center text-white transition-colors"><i class="ph ph-instagram-logo text-base"></i></a>
                        <a href="#" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 flex items-center justify-center text-white transition-colors"><i class="ph ph-facebook-logo text-base"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </footer>
    @endif

    <livewire:components.quick-view-drawer />
    @livewireScripts
    <x-toast />
</body>
</html>