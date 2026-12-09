@php
    $isProd = app()->environment('production');
    $companyUser = auth('company')->user();
    $companyName = $companyUser?->name ?? 'Parceiro';
    $companyEmail = $companyUser?->email ?? '';
    $companyFirstName = explode(' ', trim($companyName))[0] ?: 'Parceiro';
    $partesNomeCompany = preg_split('/\s+/', trim($companyName)) ?: ['P'];
    $companyIniciais = mb_strtoupper(
        mb_substr($partesNomeCompany[0] ?? 'P', 0, 1)
        . (count($partesNomeCompany) > 1 ? mb_substr(end($partesNomeCompany), 0, 1) : '')
    );

    $companyMenu = [
        ['label' => 'Dashboard', 'url' => route('company.dashboard'), 'icone' => 'ph-squares-four', 'ativo' => request()->routeIs('company.dashboard')],
        ['label' => 'Aprendizes', 'url' => route('company.aprendizes'), 'icone' => 'ph-student', 'ativo' => request()->routeIs('company.aprendizes*')],
        ['label' => 'Portal Editorial', 'url' => route('portal.index'), 'icone' => 'ph-newspaper', 'ativo' => request()->routeIs('portal.*')],
    ];

    if ($companyUser?->tipo_acesso === 'contato_principal') {
        $companyMenu[] = ['label' => 'Equipe Avaliadora', 'url' => route('company.gestores'), 'icone' => 'ph-users-three', 'ativo' => request()->routeIs('company.gestores*')];
    }
@endphp

<!DOCTYPE html>
@if($isProd)
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
@else
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
          x-data="{ tema: localStorage.getItem('tema_sistema') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') }"
          x-init="$watch('tema', valor => {
              localStorage.setItem('tema_sistema', valor);
              document.documentElement.classList.toggle('dark', valor === 'dark');
          })"
          :class="{ 'dark': tema === 'dark' }"
          class="h-full">
@endif
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Portal da Empresa' }}</title>

    <script>
        (function () {
            var d = document.documentElement;
            @if(!$isProd)
                var tema = localStorage.getItem('tema_sistema');
                if (!tema) {
                    tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                    localStorage.setItem('tema_sistema', tema);
                }
                d.classList.toggle('dark', tema === 'dark');
            @else
                d.classList.remove('dark');
            @endif
        })();
    </script>

    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>

<body class="h-full antialiased text-gray-900 transition-colors duration-300 bg-slate-50 dark:bg-gray-900 dark:text-gray-100 overflow-x-hidden">

    <div x-data="{ drawerOpen: false }">

        <header class="bg-petunia-900 border-b border-white/10 relative z-30 dark:bg-petunia-1000 transition-colors duration-300">
            <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-16">

                    <div class="flex items-center gap-5">
                        <button type="button" @click="drawerOpen = true" class="p-2 -ml-2 text-white/80 rounded-md md:hidden hover:bg-white/10 dark:text-gray-300 dark:hover:bg-gray-800 focus:outline-none transition-colors" aria-label="Abrir menu">
                            <i class="text-2xl ph ph-list"></i>
                        </button>

                        <a href="{{ route('company.dashboard') }}" class="flex-shrink-0 flex items-center gap-4">
                            <img src="{{ Vite::asset('resources/images/logo-nav-white.svg') }}" decoding="async" class="h-8 w-auto" alt="Instituto Percorre">
                            <span class="hidden sm:inline-block px-3 py-1.5 text-[10px] font-bold tracking-widest text-white uppercase rounded bg-petunia-1000 border border-white/10 shadow-inner">
                                Portal Parceiro
                            </span>
                        </a>
                    </div>

                    <div class="hidden items-center gap-4 md:flex text-white dark:text-gray-200">
                        <x-dev-env-badge :email="$companyEmail" />

                        @if(!$isProd)
                            <button type="button" @click="tema = tema === 'light' ? 'dark' : 'light'" class="flex items-center justify-center p-2 text-white/90 transition-colors rounded-full hover:bg-white/10 dark:text-gray-400 dark:hover:bg-gray-800" title="Alternar Tema">
                                <i class="text-lg ph ph-moon" x-show="tema === 'light'"></i>
                                <i class="text-lg ph ph-sun text-ponkan-500" x-show="tema === 'dark'" x-cloak></i>
                            </button>
                        @endif

                        <div class="flex items-center gap-1.5 text-sm whitespace-nowrap">
                            <span class="font-medium opacity-90">Olá,</span>
                            <span class="font-bold">{{ $companyFirstName }}</span>
                        </div>

                        <livewire:portal.auth.logout-button />
                    </div>

                </div>
            </div>
        </header>

        <nav class="hidden md:block bg-white border-b border-gray-200 shadow-sm dark:bg-gray-900 dark:border-gray-800 relative z-20 transition-colors duration-300">
            <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="flex items-center h-12 gap-1 lg:gap-2">
                    @foreach($companyMenu as $item)
                        <a href="{{ $item['url'] }}"
                           class="flex items-center gap-2 px-3 py-2 text-sm font-bold transition-colors rounded-md {{ $item['ativo'] ? 'text-purpura-700 bg-purpura-50 dark:bg-gray-800 dark:text-purpura-400' : 'text-gray-600 hover:text-purpura-600 hover:bg-purpura-50 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-purpura-400' }}">
                            <i class="text-lg ph {{ $item['icone'] }}"></i> {{ $item['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        </nav>

        <div x-show="drawerOpen" x-transition.opacity.duration.300ms @click="drawerOpen = false" class="fixed inset-0 z-40 bg-gray-900/60 backdrop-blur-sm md:hidden" x-cloak></div>

        <div class="fixed inset-y-0 left-0 z-50 flex flex-col w-4/5 max-w-sm transition-transform duration-300 ease-in-out transform bg-white shadow-2xl dark:bg-gray-800 md:hidden" :class="drawerOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="relative flex-shrink-0 h-36 overflow-hidden bg-petunia-900">
                <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 2px 2px, white 1px, transparent 0); background-size: 24px 24px;"></div>
                <div class="absolute inset-x-4 bottom-4 flex items-center gap-3">
                    <div class="w-12 h-12 rounded-full bg-white text-petunia-900 border-2 border-white/90 shadow-md flex items-center justify-center text-sm font-extrabold shrink-0 select-none">
                        {{ $companyIniciais }}
                    </div>
                    <div class="text-white min-w-0 flex-1">
                        <div class="font-bold leading-tight truncate">{{ $companyName }}</div>
                        <div class="text-xs text-white/80 truncate mt-0.5">{{ $companyEmail }}</div>
                    </div>
                </div>
            </div>

            <div class="flex-1 px-3 py-4 space-y-1 overflow-y-auto custom-scrollbar">
                @foreach($companyMenu as $item)
                    <a href="{{ $item['url'] }}" @click="drawerOpen = false"
                       class="flex items-center gap-3 px-3 py-3 text-sm font-bold rounded-lg transition-colors {{ $item['ativo'] ? 'bg-purpura-50 text-purpura-700 dark:bg-gray-700 dark:text-purpura-400' : 'text-gray-700 dark:text-gray-200 hover:bg-purpura-50 hover:text-purpura-600 dark:hover:bg-gray-700' }}">
                        <i class="text-lg ph {{ $item['icone'] }}"></i> {{ $item['label'] }}
                    </a>
                @endforeach
            </div>

            <div class="p-4 border-t border-gray-100 dark:border-gray-700 flex items-center gap-3">
                <button type="button" @click="drawerOpen = false" class="px-4 py-2 text-sm font-bold text-gray-600 bg-gray-100 rounded-lg dark:bg-gray-700 dark:text-gray-300 shrink-0">Fechar</button>
                <div class="flex-1 min-w-0">
                    <livewire:portal.auth.logout-button cssClass="px-4 py-2 w-full text-sm font-bold text-white bg-red-500 rounded-lg hover:bg-red-600 shadow-sm text-center" />
                </div>
            </div>
        </div>
    </div>

    <main class="py-10">
        <div class="px-4 mx-auto max-w-7xl sm:px-6 lg:px-8">
            {{ $slot }}
        </div>
    </main>

    <livewire:components.quick-view-drawer />
    @livewireScripts
    <x-toast />
    @if(!session('manter_conectado') && !auth('company')->viaRemember())
        <x-session-timeout />
    @endif
</body>
</html>