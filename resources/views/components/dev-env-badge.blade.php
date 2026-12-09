@props(['email' => null])

@php
    $emailCheck = strtolower(trim((string) ($email ?? (
        auth('web')->user()?->email
        ?? auth('student')->user()?->email
        ?? auth('company')->user()?->email
        ?? ''
    ))));
@endphp

@if($emailCheck === 'dev@percorre.com')
    @php
        $envRaw = strtolower((string) app()->environment());
        if (in_array($envRaw, ['production', 'prod', 'producao', 'produção'], true)) {
            $envNome    = 'Produção';
            $envClasses = 'bg-emerald-500/20 text-emerald-300 border-emerald-400/40';
            $envDot     = 'bg-emerald-400 animate-pulse';
        } elseif (in_array($envRaw, ['staging', 'homolog', 'homologacao', 'homologação', 'hml', 'testing'], true)) {
            $envNome    = 'Homologação';
            $envClasses = 'bg-amber-500/20 text-amber-300 border-amber-400/40';
            $envDot     = 'bg-amber-400';
        } else {
            $envNome    = 'Local';
            $envClasses = 'bg-sky-500/20 text-sky-300 border-sky-400/40';
            $envDot     = 'bg-sky-400';
        }
    @endphp
    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider border {{ $envClasses }} shrink-0 select-none"
          title="Ambiente atual do sistema (APP_ENV: {{ app()->environment() }})">
        <span class="w-2 h-2 rounded-full {{ $envDot }}"></span>
        <span>{{ $envNome }}</span>
    </span>
@endif