@props([
    'active' => '',
])

@php
    $u     = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode  = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));

    $rotasDashboard = ['comunicacao.dashboard', 'comunicacao.index'];
    $rotaDashAtiva  = collect($rotasDashboard)->first(fn($r) => \Illuminate\Support\Facades\Route::has($r));

    $itens = array_values(array_filter([
        $rotaDashAtiva && $pode('comunicacao.dashboard.visualizar') ? [
            'key'   => 'dashboard',
            'label' => 'Dashboard',
            'icon'  => 'ph-chart-pie-slice',
            'url'   => route($rotaDashAtiva),
        ] : null,
        \Illuminate\Support\Facades\Route::has('esteiras.index') && $pode('comunicacao.esteira_disparo.listar') ? [
            'key'   => 'esteiras',
            'label' => 'Esteiras',
            'icon'  => 'ph-git-merge',
            'url'   => route('esteiras.index'),
        ] : null,
        \Illuminate\Support\Facades\Route::has('automacoes.index') && $pode('comunicacao.automacao.listar') ? [
            'key'   => 'automacoes',
            'label' => 'Automações',
            'icon'  => 'ph-lightning',
            'url'   => route('automacoes.index'),
        ] : null,
        \Illuminate\Support\Facades\Route::has('comunicados.index') && $pode('comunicacao.comunicados.listar') ? [
            'key'   => 'comunicados',
            'label' => 'Comunicados',
            'icon'  => 'ph-paper-plane-tilt',
            'url'   => route('comunicados.index'),
        ] : null,
        \Illuminate\Support\Facades\Route::has('monitor.emails') && $pode('comunicacao.monitor_emails.listar') ? [
            'key'   => 'monitor',
            'label' => 'Monitor de Envios',
            'icon'  => 'ph-envelope-open',
            'url'   => route('monitor.emails'),
        ] : null,
        \Illuminate\Support\Facades\Route::has('templates.index') && $pode('comunicacao.templates.listar') ? [
            'key'   => 'templates',
            'label' => 'Templates',
            'icon'  => 'ph-file-text',
            'url'   => route('templates.index'),
        ] : null,
        \Illuminate\Support\Facades\Route::has('suri.dashboard') && $pode('comunicacao.laboratorio_suri.acessar') ? [
            'key'   => 'suri',
            'label' => 'WhatsApp (Suri)',
            'icon'  => 'ph-whatsapp-logo',
            'url'   => route('suri.dashboard'),
        ] : null,
    ]));
@endphp

@if(!empty($itens))
    <nav aria-label="Navegação do Módulo de Comunicação"
         class="mb-4 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-1.5 overflow-x-auto">
        <div class="flex items-center gap-1 min-w-max">
            @foreach($itens as $item)
                @php $isAtivo = $active === $item['key']; @endphp
                <a href="{{ $item['url'] }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition whitespace-nowrap {{ $isAtivo ? 'bg-purpura-600 text-white shadow-2xs' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/70 hover:text-gray-900 dark:hover:text-white' }}">
                    <i class="ph {{ $item['icon'] }} text-sm"></i>
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>
@endif