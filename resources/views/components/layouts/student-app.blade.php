<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      x-data="{ tema: localStorage.getItem('tema_sistema') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') }"
      x-init="$watch('tema', valor => {
          localStorage.setItem('tema_sistema', valor);
          document.documentElement.classList.toggle('dark', valor === 'dark');
      })"
      :class="{ 'dark': tema === 'dark' }"
      class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Portal do Aluno' }}</title>

    <script>
        (function () {
            var d = document.documentElement;
            var tema = localStorage.getItem('tema_sistema');
            if (!tema) {
                tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                localStorage.setItem('tema_sistema', tema);
            }
            d.classList.toggle('dark', tema === 'dark');

            var layout = localStorage.getItem('layoutMode');
            if (!layout) {
                layout = 'left';
                localStorage.setItem('layoutMode', layout);
            }
            d.dataset.layout = layout;
            d.dataset.sidebar = localStorage.getItem('sidebarMinimized') === 'true' ? 'min' : 'full';
        })();
    </script>

    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $studentUser = auth('student')->user();
    $studentName = $studentUser?->name ?? 'Estudante';
    $studentEmail = $studentUser?->email ?? '';
    $studentFirstName = explode(' ', trim($studentName))[0] ?: 'Estudante';
    $partesNomeStudent = preg_split('/\s+/', trim($studentName)) ?: ['E'];
    $studentIniciais = mb_strtoupper(
        mb_substr($partesNomeStudent[0] ?? 'E', 0, 1)
        . (count($partesNomeStudent) > 1 ? mb_substr(end($partesNomeStudent), 0, 1) : '')
    );
@endphp

<body class="h-full antialiased text-gray-900 bg-slate-50 dark:bg-gray-900 dark:text-gray-100 overflow-hidden">

    <div x-data="{
        drawerOpen: false,
        layoutMode: localStorage.getItem('layoutMode') || 'left',
        sidebarMinimized: localStorage.getItem('sidebarMinimized') === 'true',
        loaded: false,
        init() {
            document.documentElement.dataset.layout = this.layoutMode;
            document.documentElement.dataset.sidebar = this.sidebarMinimized ? 'min' : 'full';
            setTimeout(() => {
                this.loaded = true;
                document.documentElement.classList.add('layout-ready');
            }, 50);
        },
        toggleLayout() {
            this.layoutMode = this.layoutMode === 'top' ? 'left' : 'top';
            localStorage.setItem('layoutMode', this.layoutMode);
            document.documentElement.dataset.layout = this.layoutMode;
        },
        toggleMinimize() {
            this.sidebarMinimized = !this.sidebarMinimized;
            localStorage.setItem('sidebarMinimized', this.sidebarMinimized);
            document.documentElement.dataset.sidebar = this.sidebarMinimized ? 'min' : 'full';
        }
    }" class="flex h-screen w-full overflow-hidden">

        {{-- DESKTOP: SIDEBAR VERTICAL --}}
        <aside class="js-sidebar hidden md:flex flex-col bg-petunia-900 dark:bg-petunia-1000 z-40 shrink-0 shadow-lg overflow-x-hidden"
               :class="loaded ? 'transition-all duration-300 ease-in-out' : ''">

            <div class="h-16 flex items-center justify-between border-b border-white/10 shrink-0 min-w-[72px]"
                 :class="(loaded ? 'transition-all duration-300 ease-in-out ' : '') + (sidebarMinimized ? 'px-2 justify-center' : 'px-4 gap-2')">
                <a href="{{ route('student.dashboard') }}"
                   x-show="!sidebarMinimized"
                   x-transition.opacity.duration.300ms
                   class="flex items-center gap-3 overflow-hidden whitespace-nowrap min-w-0">
                    <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" class="h-8 w-auto max-w-none" alt="Instituto Percorre">
                </a>
                <button @click="toggleMinimize()"
                        class="p-1.5 text-white/70 hover:bg-white/10 hover:text-white rounded-lg transition-colors shrink-0"
                        title="Recolher / Expandir Menu">
                    <i class="text-xl ph ph-list"></i>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto overflow-x-hidden custom-scrollbar py-4 space-y-2 px-3 min-w-[72px]">

                <a href="{{ route('student.dashboard') }}"
                   x-data="{ hover: false }"
                   @mouseenter="hover = true; if(sidebarMinimized) { $refs.pop.style.top = ($el.getBoundingClientRect().top + 6) + 'px'; $refs.pop.style.left = $el.getBoundingClientRect().right + 'px'; }"
                   @mouseleave="hover = false"
                   class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-lg transition-colors relative whitespace-nowrap overflow-hidden {{ request()->routeIs('student.dashboard') ? 'bg-white/15 text-white' : 'text-white/80 hover:bg-white/10 hover:text-white' }}"
                   :class="sidebarMinimized ? 'justify-center' : ''">
                    <i class="text-xl ph ph-books shrink-0"></i>
                    <span x-show="!sidebarMinimized" x-transition.opacity class="truncate">Meu Painel</span>

                    <div x-ref="pop" x-show="sidebarMinimized && hover" x-transition.opacity.duration.200ms x-cloak class="fixed z-[999] pl-2 pointer-events-none">
                        <div class="px-3 py-1.5 bg-gray-800 text-white text-xs font-bold rounded shadow-lg">
                            Meu Painel
                        </div>
                    </div>
                </a>

                <a href="{{ route('student.solicitacoes') }}"
                   x-data="{ hover: false }"
                   @mouseenter="hover = true; if(sidebarMinimized) { $refs.pop.style.top = ($el.getBoundingClientRect().top + 6) + 'px'; $refs.pop.style.left = $el.getBoundingClientRect().right + 'px'; }"
                   @mouseleave="hover = false"
                   class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-lg transition-colors relative whitespace-nowrap overflow-hidden {{ request()->routeIs('student.solicitacoes') ? 'bg-white/15 text-white' : 'text-white/80 hover:bg-white/10 hover:text-white' }}"
                   :class="sidebarMinimized ? 'justify-center' : ''">
                    <i class="text-xl ph ph-envelope-open shrink-0"></i>
                    <span x-show="!sidebarMinimized" x-transition.opacity class="truncate">Minhas Solicitações</span>

                    <div x-ref="pop" x-show="sidebarMinimized && hover" x-transition.opacity.duration.200ms x-cloak class="fixed z-[999] pl-2 pointer-events-none">
                        <div class="px-3 py-1.5 bg-gray-800 text-white text-xs font-bold rounded shadow-lg">
                            Minhas Solicitações
                        </div>
                    </div>
                </a>

                @if($studentUser?->matriculado)
                    <a href="{{ route('avaliacoes.index') }}"
                       x-data="{ hover: false }"
                       @mouseenter="hover = true; if(sidebarMinimized) { $refs.pop.style.top = ($el.getBoundingClientRect().top + 6) + 'px'; $refs.pop.style.left = $el.getBoundingClientRect().right + 'px'; }"
                       @mouseleave="hover = false"
                       class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-lg transition-colors relative whitespace-nowrap overflow-hidden {{ request()->routeIs('avaliacoes.*') ? 'bg-white/15 text-white' : 'text-white/80 hover:bg-white/10 hover:text-white' }}"
                       :class="sidebarMinimized ? 'justify-center' : ''">
                        <i class="text-xl ph ph-clipboard-text shrink-0"></i>
                        <span x-show="!sidebarMinimized" x-transition.opacity class="truncate">Avaliações</span>

                        <div x-ref="pop" x-show="sidebarMinimized && hover" x-transition.opacity.duration.200ms x-cloak class="fixed z-[999] pl-2 pointer-events-none">
                            <div class="px-3 py-1.5 bg-gray-800 text-white text-xs font-bold rounded shadow-lg">
                                Avaliações
                            </div>
                        </div>
                    </a>
                @endif

                <!-- <a href="{{ route('portal.index') }}"
                x-data="{ hover: false }"
                @mouseenter="hover = true; if(sidebarMinimized) { $refs.pop.style.top = ($el.getBoundingClientRect().top + 6) + 'px'; $refs.pop.style.left = $el.getBoundingClientRect().right + 'px'; }"
                @mouseleave="hover = false"
                class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold text-white/80 rounded-lg hover:bg-white/10 hover:text-white transition-colors relative whitespace-nowrap"
                :class="sidebarMinimized ? 'justify-center' : ''">
                    <i class="text-xl ph ph-newspaper shrink-0"></i>
                    <span x-show="!sidebarMinimized" x-transition.opacity>Portal Editorial</span>

                    <div x-ref="pop" x-show="sidebarMinimized && hover" x-transition.opacity.duration.200ms x-cloak class="fixed z-[999] pl-2 pointer-events-none">
                        <div class="px-3 py-1.5 bg-gray-800 text-white text-xs font-bold rounded shadow-lg">
                            Portal Editorial
                        </div>
                    </div>
                </a> -->

                <a href="{{ route('student.profile') }}"
                   x-data="{ hover: false }"
                   @mouseenter="hover = true; if(sidebarMinimized) { $refs.pop.style.top = ($el.getBoundingClientRect().top + 6) + 'px'; $refs.pop.style.left = $el.getBoundingClientRect().right + 'px'; }"
                   @mouseleave="hover = false"
                   class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-lg transition-colors relative whitespace-nowrap overflow-hidden {{ request()->routeIs('student.profile') ? 'bg-white/15 text-white' : 'text-white/80 hover:bg-white/10 hover:text-white' }}"
                   :class="sidebarMinimized ? 'justify-center' : ''">
                    <i class="text-xl ph ph-user-circle shrink-0"></i>
                    <span x-show="!sidebarMinimized" x-transition.opacity class="truncate">Meu Perfil</span>

                    <div x-ref="pop" x-show="sidebarMinimized && hover" x-transition.opacity.duration.200ms x-cloak class="fixed z-[999] pl-2 pointer-events-none">
                        <div class="px-3 py-1.5 bg-gray-800 text-white text-xs font-bold rounded shadow-lg">
                            Meu Perfil
                        </div>
                    </div>
                </a>
            </div>
        </aside>

        {{-- ÁREA PRINCIPAL --}}
        <div class="flex-1 flex flex-col min-w-0 h-screen overflow-hidden relative">

            <header class="bg-petunia-900 border-b border-white/10 relative z-30 dark:bg-petunia-1000 transition-colors duration-300 shrink-0 h-16 w-full">
                <div class="h-full w-full mx-auto max-w-8xl px-4 sm:px-6 lg:px-8">
                    <div class="flex items-center justify-between h-full w-full gap-3">

                        <div class="flex items-center gap-4 min-w-0">
                            <button @click="drawerOpen = true"
                                    class="p-2 -ml-2 text-white/80 rounded-md md:hidden hover:bg-white/10 focus:outline-none transition-colors shrink-0"
                                    aria-label="Abrir menu">
                                <i class="text-2xl ph ph-list"></i>
                            </button>

                            <a href="{{ route('student.dashboard') }}" class="flex items-center overflow-hidden">
                                <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" class="h-7 w-auto md:hidden" alt="Instituto Percorre">
                                <div class="js-topcontrols flex-shrink-0 items-center gap-4 hidden md:flex" :class="loaded ? 'transition-all duration-300' : ''">
                                    <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" class="h-8 w-auto max-w-none shrink-0" alt="Instituto Percorre">
                                </div>
                            </a>
                        </div>

                        <div class="flex items-center gap-2.5 sm:gap-4 text-white dark:text-gray-200 ml-auto shrink-0">
                            @if(strtolower(trim($studentEmail ?: (auth('web')->user()?->email ?? ''))) === 'dev@percorre.com')
                                @php
                                    $envRawStu = strtolower((string) app()->environment());
                                    if (in_array($envRawStu, ['production', 'prod', 'producao', 'produção'], true)) {
                                        $envNomeStu = 'Produção';
                                        $envClassesStu = 'bg-emerald-500/20 text-emerald-300 border-emerald-400/40';
                                        $envDotStu = 'bg-emerald-400 animate-pulse';
                                    } elseif (in_array($envRawStu, ['staging', 'homolog', 'homologacao', 'homologação', 'hml', 'testing'], true)) {
                                        $envNomeStu = 'Homologação';
                                        $envClassesStu = 'bg-amber-500/20 text-amber-300 border-amber-400/40';
                                        $envDotStu = 'bg-amber-400';
                                    } else {
                                        $envNomeStu = 'Local';
                                        $envClassesStu = 'bg-sky-500/20 text-sky-300 border-sky-400/40';
                                        $envDotStu = 'bg-sky-400';
                                    }
                                @endphp
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider border {{ $envClassesStu }} shrink-0 select-none">
                                    <span class="w-2 h-2 rounded-full {{ $envDotStu }}"></span>
                                    <span>{{ $envNomeStu }}</span>
                                </span>
                            @endif

                            <button @click="tema = tema === 'light' ? 'dark' : 'light'"
                                    class="flex items-center justify-center p-2 text-white/90 transition-colors rounded-full hover:bg-white/10 dark:text-gray-400 dark:hover:bg-gray-800"
                                    title="Alternar Tema">
                                <i class="text-lg ph ph-moon" x-show="tema === 'light'"></i>
                                <i class="text-lg ph ph-sun text-ponkan-500" x-show="tema === 'dark'" x-cloak></i>
                            </button>

                            <button @click="toggleLayout()"
                                    class="hidden md:flex items-center justify-center p-2 text-white/90 transition-colors rounded-full hover:bg-white/10 dark:text-gray-400 dark:hover:bg-gray-800"
                                    title="Alterar Posição do Menu">
                                <i class="text-lg ph ph-layout" x-show="layoutMode === 'top'"></i>
                                <i class="text-lg ph ph-sidebar-simple" x-show="layoutMode === 'left'" x-cloak></i>
                            </button>

                            <a href="{{ route('student.profile') }}"
                               class="hidden sm:flex items-center gap-1.5 hover:text-ponkan-400 transition-colors shrink-0 ml-1 whitespace-nowrap">
                                <span class="text-sm font-medium opacity-90">Olá,</span>
                                <span class="text-sm font-bold">{{ $studentFirstName }}</span>
                            </a>

                            <livewire:portal.auth.logout-button />
                        </div>
                    </div>
                </div>
            </header>

            <nav class="js-topnav hidden md:block bg-white border-b border-gray-200 shadow-sm dark:bg-gray-900 dark:border-gray-800 relative z-20 shrink-0 origin-top"
                 :class="loaded ? 'transition-all duration-300 ease-in-out' : ''">
                <div class="mx-auto w-full max-w-8xl px-4 sm:px-6 lg:px-8">
                    <div class="flex items-center min-h-[3rem] py-1 gap-1 lg:gap-2 overflow-x-auto custom-scrollbar">
                        <a href="{{ route('student.dashboard') }}"
                           class="whitespace-nowrap flex items-center gap-2 px-3 py-2 text-sm font-bold transition-colors rounded-md {{ request()->routeIs('student.dashboard') ? 'text-ponkan-600 bg-orange-50 dark:bg-gray-800 dark:text-ponkan-400' : 'text-gray-600 hover:text-ponkan-600 hover:bg-orange-50 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-ponkan-400' }}">
                            <i class="text-lg ph ph-books"></i> Meu Painel
                        </a>

                        <a href="{{ route('student.solicitacoes') }}"
                           class="whitespace-nowrap flex items-center gap-2 px-3 py-2 text-sm font-bold transition-colors rounded-md {{ request()->routeIs('student.solicitacoes') ? 'text-ponkan-600 bg-orange-50 dark:bg-gray-800 dark:text-ponkan-400' : 'text-gray-600 hover:text-ponkan-600 hover:bg-orange-50 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-ponkan-400' }}">
                            <i class="text-lg ph ph-envelope-open"></i> Minhas Solicitações
                        </a>

                        @if($studentUser?->matriculado)
                            <a href="{{ route('avaliacoes.index') }}"
                               class="whitespace-nowrap flex items-center gap-2 px-3 py-2 text-sm font-bold transition-colors rounded-md {{ request()->routeIs('avaliacoes.*') ? 'text-ponkan-600 bg-orange-50 dark:bg-gray-800 dark:text-ponkan-400' : 'text-gray-600 hover:text-ponkan-600 hover:bg-orange-50 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-ponkan-400' }}">
                                <i class="text-lg ph ph-clipboard-text"></i> Avaliações
                            </a>
                        @endif

                        <!-- <a href="{{ route('portal.index') }}" class="whitespace-nowrap flex items-center gap-2 px-3 py-2 text-sm font-bold text-gray-600 transition-colors rounded-md hover:text-ponkan-600 hover:bg-orange-50 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-ponkan-400">
                            <i class="text-lg ph ph-newspaper"></i> Portal Editorial
                        </a> -->

                        <a href="{{ route('student.profile') }}"
                           class="whitespace-nowrap flex items-center gap-2 px-3 py-2 text-sm font-bold transition-colors rounded-md ml-auto {{ request()->routeIs('student.profile') ? 'text-ponkan-600 bg-orange-50 dark:bg-gray-800 dark:text-ponkan-400' : 'text-gray-600 hover:text-ponkan-600 hover:bg-orange-50 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-ponkan-400' }}">
                            <i class="text-lg ph ph-user-circle"></i> Meu Perfil
                        </a>
                    </div>
                </div>
            </nav>

            <main class="flex-1 w-full overflow-y-auto bg-slate-50 dark:bg-gray-900 custom-scrollbar">
                <div class="w-full min-h-full py-5 sm:py-6">
                    <div class="px-4 mx-auto w-full max-w-8xl sm:px-6 lg:px-8">
                        {{ $slot }}
                    </div>
                </div>
            </main>
        </div>

        {{-- MENU MOBILE (DRAWER) --}}
        <div x-show="drawerOpen"
             x-transition.opacity.duration.300ms
             @click="drawerOpen = false"
             class="fixed inset-0 z-40 bg-gray-900/60 backdrop-blur-sm md:hidden"
             x-cloak></div>

        <div class="fixed inset-y-0 left-0 z-50 flex flex-col w-4/5 max-w-xs sm:max-w-sm transition-transform duration-300 ease-in-out transform bg-white shadow-2xl dark:bg-gray-800 md:hidden"
             :class="drawerOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="relative flex-shrink-0 h-36 overflow-hidden bg-petunia-900">
                <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 2px 2px, white 1px, transparent 0); background-size: 24px 24px;"></div>
                <div class="absolute inset-x-4 bottom-4 flex items-center gap-3">
                    <div class="w-12 h-12 rounded-full bg-white text-petunia-900 border-2 border-white/90 shadow-md flex items-center justify-center text-sm font-extrabold shrink-0 select-none">
                        {{ $studentIniciais }}
                    </div>
                    <div class="text-white min-w-0 flex-1">
                        <div class="font-bold leading-tight truncate">{{ $studentName }}</div>
                        <div class="text-xs text-white/80 truncate mt-0.5">{{ $studentEmail }}</div>
                    </div>
                </div>
            </div>

            <div class="flex-1 px-3 py-4 space-y-1 overflow-y-auto custom-scrollbar">
                <a href="{{ route('student.dashboard') }}"
                   @click="drawerOpen = false"
                   class="flex items-center gap-3 px-3 py-3 text-sm font-bold rounded-lg transition-colors {{ request()->routeIs('student.dashboard') ? 'bg-orange-50 text-ponkan-600 dark:bg-gray-700 dark:text-ponkan-400' : 'text-gray-700 dark:text-gray-200 hover:bg-orange-50 hover:text-ponkan-600 dark:hover:bg-gray-700' }}">
                    <i class="text-lg ph ph-books shrink-0"></i> Meu Painel
                </a>

                <a href="{{ route('student.solicitacoes') }}"
                   @click="drawerOpen = false"
                   class="flex items-center gap-3 px-3 py-3 text-sm font-bold rounded-lg transition-colors {{ request()->routeIs('student.solicitacoes') ? 'bg-orange-50 text-ponkan-600 dark:bg-gray-700 dark:text-ponkan-400' : 'text-gray-700 dark:text-gray-200 hover:bg-orange-50 hover:text-ponkan-600 dark:hover:bg-gray-700' }}">
                    <i class="text-lg ph ph-envelope-open shrink-0"></i> Minhas Solicitações
                </a>

                @if($studentUser?->matriculado)
                    <a href="{{ route('avaliacoes.index') }}"
                       @click="drawerOpen = false"
                       class="flex items-center gap-3 px-3 py-3 text-sm font-bold rounded-lg transition-colors {{ request()->routeIs('avaliacoes.*') ? 'bg-orange-50 text-ponkan-600 dark:bg-gray-700 dark:text-ponkan-400' : 'text-gray-700 dark:text-gray-200 hover:bg-orange-50 hover:text-ponkan-600 dark:hover:bg-gray-700' }}">
                        <i class="text-lg ph ph-clipboard-text shrink-0"></i> Avaliações
                    </a>
                @endif

                <!-- <a href="{{ route('portal.index') }}" class="flex items-center gap-3 px-3 py-3 text-sm font-bold text-gray-700 rounded-lg dark:text-gray-200 hover:bg-orange-50 hover:text-ponkan-600 dark:hover:bg-gray-700">
                    <i class="text-lg ph ph-newspaper"></i> Portal Editorial
                </a> -->

                <a href="{{ route('student.profile') }}"
                   @click="drawerOpen = false"
                   class="flex items-center gap-3 px-3 py-3 text-sm font-bold rounded-lg transition-colors {{ request()->routeIs('student.profile') ? 'bg-orange-50 text-ponkan-600 dark:bg-gray-700 dark:text-ponkan-400' : 'text-gray-700 dark:text-gray-200 hover:bg-orange-50 hover:text-ponkan-600 dark:hover:bg-gray-700' }}">
                    <i class="text-lg ph ph-user-circle shrink-0"></i> Meu Perfil
                </a>
            </div>

            <div class="p-4 border-t border-gray-100 dark:border-gray-700 flex items-center gap-3">
                <button type="button"
                        @click="drawerOpen = false"
                        class="px-4 py-2 text-sm font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600 transition-colors shrink-0">
                    Fechar
                </button>
                <div class="flex-1 min-w-0">
                    <livewire:portal.auth.logout-button cssClass="px-4 py-2 w-full text-sm font-bold text-white bg-red-500 rounded-lg hover:bg-red-600 shadow-sm text-center transition-colors" />
                </div>
            </div>
        </div>
    </div>

    <livewire:components.quick-view-drawer />
    @livewireScripts
    <x-toast />
    @if(!session('manter_conectado') && !auth('student')->viaRemember())
        <x-session-timeout />
    @endif
</body>
</html>