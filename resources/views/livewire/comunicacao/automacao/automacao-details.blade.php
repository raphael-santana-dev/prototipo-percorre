@php
    $u = auth()->user();
    $isDev = $u?->hasRole('dev') ?? false;
    $pode = fn(string $chave) => feature($chave) && ($isDev || ($u && $u->can($chave)));
@endphp

<div class="w-full relative">

    <x-comunicacao-nav active="automacoes" />

    <x-page-header
        title="{{ $automacao->nome }}"
        subtitle="Métricas reais de entrega, leituras, cliques e falhas deste gatilho"
        icon="ph ph-chart-line-up"
        badge="{{ $automacao->status ? 'Ativa' : 'Pausada' }}"
        :breadcrumbs="$breadcrumbs"
        :metricas="$metricas">

        <x-slot name="actions">
            <a href="{{ route('automacoes.index') }}" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700">
                <i class="ph ph-arrow-left"></i> Voltar
            </a>

            @if($pode('comunicacao.automacao.status'))
                <button type="button" wire:click="alternarStatusRegra" class="btn btn--secondary btn--medium bg-white dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700">
                    <i class="ph {{ $automacao->status ? 'ph-pause' : 'ph-play' }}"></i>
                    {{ $automacao->status ? 'Pausar Regra' : 'Ativar Regra' }}
                </button>
            @endif

            @if($pode('comunicacao.automacao.editar'))
                <a href="{{ route('automacoes.edit', $automacao->id) }}" class="btn btn--primary btn--medium bg-purpura-600 hover:bg-purpura-700 border-none">
                    <i class="ph ph-pencil-simple"></i> Editar Regra
                </a>
            @endif
        </x-slot>

        <x-slot name="filters">
            <div class="w-full flex flex-col xl:flex-row xl:items-center justify-between gap-3 pt-1">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <code class="px-2.5 py-1 rounded bg-gray-100 text-gray-700 border border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700 font-mono"
                          title="{{ $gatilhoLabel }}">
                        {{ $automacao->evento_gatilho }}
                    </code>
                    <span class="text-gray-400">→</span>
                    <span class="px-2.5 py-1 rounded bg-gray-100 text-gray-700 border border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700 font-medium">
                        {{ $automacao->template->nome ?? 'Template Removido' }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative w-full sm:w-52">
                        <i class="ph ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input wire:model.live.debounce.300ms="filtro_busca" type="text" placeholder="Buscar destinatário..." class="w-full pl-9 h-9 rounded-lg border-gray-200 text-xs focus:ring-1 focus:ring-purpura-500 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                    </div>

                    @if($temCanal)
                        <select wire:model.live="filtro_canal" class="h-9 rounded-lg border-gray-200 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                            <option value="">Todos canais</option>
                            <option value="email">E-mail</option>
                            <option value="whatsapp">WhatsApp</option>
                        </select>
                    @endif

                    <select wire:model.live="filtro_status" class="h-9 rounded-lg border-gray-200 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                        <option value="">Todos status</option>
                        <option value="enviado">Enviado</option>
                        <option value="entregue">Entregue</option>
                        <option value="lido">Lido</option>
                        <option value="pendente">Na fila</option>
                        <option value="erro">Erro</option>
                    </select>

                    <div class="flex items-center h-9 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-2.5">
                        <input wire:model.live="filtro_data_inicio" type="date" class="border-0 text-xs p-1 focus:ring-0 text-gray-700 dark:text-gray-200 bg-transparent cursor-pointer">
                        <span class="text-gray-300 dark:text-gray-600 mx-1">até</span>
                        <input wire:model.live="filtro_data_fim" type="date" class="border-0 text-xs p-1 focus:ring-0 text-gray-700 dark:text-gray-200 bg-transparent cursor-pointer">
                    </div>

                    @if($filtro_busca !== '' || $filtro_status !== '' || $filtro_canal !== '' || $filtro_data_inicio !== '' || $filtro_data_fim !== '')
                        <button type="button" wire:click="limparFiltros" class="h-9 px-3 text-xs font-medium text-gray-500 hover:text-gray-900 bg-gray-100 rounded-lg transition">
                            Limpar
                        </button>
                    @endif
                </div>
            </div>
        </x-slot>
    </x-page-header>

    <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden mt-4">
        <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-700 dark:text-gray-200">
                Histórico de Disparos e Engajamento
            </h3>
            <span class="text-xs text-gray-400">{{ $historico->total() }} registro(s)</span>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="min-w-full w-full text-sm text-left text-gray-600 dark:text-gray-400">
                <thead class="text-[11px] text-gray-500 dark:text-gray-400 uppercase border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40">
                    <tr>
                        <th class="px-5 py-3 font-medium">Data e Hora</th>
                        <th class="px-5 py-3 font-medium">Canal</th>
                        <th class="px-5 py-3 font-medium">Destinatário</th>
                        <th class="px-5 py-3 font-medium">Engajamento</th>
                        <th class="px-5 py-3 font-medium text-center">Status</th>
                        <th class="px-5 py-3 font-medium text-right">Auditoria</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                    @forelse($historico as $log)
                        @php $isWpp = \App\Modules\Comunicacao\Services\CanalDisparoService::isLogWhatsapp($log); @endphp
                        <tr wire:key="log-auto-{{ $log->id }}" class="hover:bg-gray-50/70 dark:hover:bg-gray-700/30 transition-colors">
                            <td class="px-5 py-3 whitespace-nowrap">
                                @php $dt = $log->data_envio ?? $log->created_at; @endphp
                                <span class="font-medium text-xs text-gray-900 dark:text-white">{{ $dt?->format('d/m/Y') }}</span>
                                <span class="text-gray-400 text-[11px] font-mono ml-1">{{ $dt?->format('H:i:s') }}</span>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded border {{ $isWpp ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-blue-50 text-blue-700 border-blue-200' }}">
                                    {{ $isWpp ? 'WhatsApp' : 'E-mail' }}
                                </span>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="text-xs font-mono font-medium text-gray-900 dark:text-gray-200">{{ \Illuminate\Support\Str::limit((string) $log->destinatario, 44) }}</span>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    @if($log->aberturas_count > 0 || $log->status === 'lido')
                                        <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800">
                                            {{ $isWpp ? 'Lido' : "Aberto ({$log->aberturas_count}x)" }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-gray-50 text-gray-500 border-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700">
                                            {{ $isWpp ? 'Sem leitura' : 'Não aberto' }}
                                        </span>
                                    @endif

                                    @if($log->cliques_count > 0)
                                        <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-purpura-50 text-purpura-700 border-purpura-200 dark:bg-purpura-900/30 dark:text-purpura-300 dark:border-purpura-800">
                                            {{ $log->cliques_count }} {{ $log->cliques_count == 1 ? 'clique' : 'cliques' }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-center">
                                @if($log->status === 'erro')
                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-red-50 border-red-200 text-red-700" title="{{ $log->erro_mensagem }}">
                                        Erro
                                    </span>
                                @elseif($log->status === 'pendente')
                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-amber-50 border-amber-200 text-amber-700">
                                        Na fila
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 text-[11px] font-medium rounded border bg-emerald-50 border-emerald-200 text-emerald-700">
                                        {{ ucfirst($log->status ?: 'enviado') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-right">
                                @if($pode('comunicacao.automacao.detalhar'))
                                    <button type="button" wire:click="showQuickView({{ $log->id }})" class="px-2.5 py-1 text-xs font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded transition">
                                        Detalhes
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-gray-400 text-xs">
                                Nenhum disparo registrado para este filtro.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($historico->hasPages())
            <div class="p-4 border-t border-gray-100 dark:border-gray-700 bg-white dark:bg-gray-800 flex justify-center">
                {{ $historico->links('components.paginacao-customizada') }}
            </div>
        @endif
    </div>
</div>