<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Relatório de Indicadores — {{ $cicloNome }}</title>
    <style>
        @page { margin: 22px 26px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; line-height: 1.4; }
        .header { border-bottom: 2px solid #6b21a8; padding-bottom: 10px; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 16px; color: #111827; }
        .meta { font-size: 9.5px; color: #6b7280; margin-top: 4px; }
        .filtros { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 10px; margin-bottom: 14px; font-size: 9.5px; }
        .filtros strong { color: #374151; }
        .kpi-table { width: 100%; border-collapse: separate; border-spacing: 8px 8px; margin: -4px -8px 14px -8px; table-layout: fixed; }
        .kpi-card { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 9px 10px; text-align: left; width: 25%; vertical-align: top; }
        .kpi-label { font-size: 8px; text-transform: uppercase; color: #6b7280; font-weight: bold; }
        .kpi-value { font-size: 17px; font-weight: bold; color: #111827; margin-top: 3px; }
        .kpi-sub { font-size: 8.5px; color: #6b7280; margin-top: 3px; }
        .kpi-accent { color: #6b21a8; }
        .kpi-green { color: #059669; }
        .kpi-rose { color: #e11d48; }
        .kpi-teal { color: #0d9488; }
        .kpi-sky { color: #0284c7; }
        .kpi-indigo { color: #4f46e5; }
        .section { margin-bottom: 16px; page-break-inside: avoid; }
        .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; color: #4b5563; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; margin-bottom: 8px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 10px; }
        table.data th { background: #f3f4f6; color: #374151; text-align: left; padding: 6px 8px; border: 1px solid #e5e7eb; font-weight: bold; }
        table.data td { padding: 5px 8px; border: 1px solid #e5e7eb; }
        table.data tr:nth-child(even) td { background: #fafafa; }
        .num { text-align: right; width: 90px; }
        .pct { text-align: right; width: 70px; color: #6b7280; }
        .footer { position: fixed; bottom: -10px; left: 0; right: 0; font-size: 8.5px; color: #9ca3af; text-align: right; }
    </style>
</head>
<body>
    @php
        $totalBase = max(1, (int) ($kpis['total_inscricoes'] ?? 0));
    @endphp

    <div class="header">
        <h1>Relatório Gerencial — {{ $cicloNome }}</h1>
        <div class="meta">Gerado em {{ $geradoEm }} por {{ $usuarioNome }}</div>
    </div>

    <div class="filtros">
        <strong>Filtros aplicados:</strong>
        {{ !empty($filtrosAplicados) ? implode(' • ', $filtrosAplicados) : 'Sem filtros adicionais (base completa do ciclo).' }}
    </div>

    <table class="kpi-table">
        <tr>
            <td class="kpi-card">
                <div class="kpi-label">Inscritos (Filtrados)</div>
                <div class="kpi-value">{{ number_format($kpis['total_inscricoes'] ?? 0, 0, ',', '.') }}</div>
                <div class="kpi-sub">{{ number_format($kpis['total_pendentes'] ?? 0, 0, ',', '.') }} em andamento na fase</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">{{ $kpis['fase_atual_label'] ?? 'Concluídos Fase 1' }}</div>
                <div class="kpi-value kpi-green">{{ number_format($kpis['total_concluidos_fase'] ?? ($kpis['total_finalizados'] ?? 0), 0, ',', '.') }}</div>
                <div class="kpi-sub">
                    {{ $kpis['taxa_conclusao'] ?? 0 }}% de conclusão{{ !empty($kpis['fase_atual_subtitulo']) ? ' • ' . $kpis['fase_atual_subtitulo'] : '' }}
                </div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Vagas Ofertadas</div>
                <div class="kpi-value">{{ number_format($kpis['total_vagas'] ?? 0, 0, ',', '.') }}</div>
                <div class="kpi-sub">{{ number_format($kpis['vagas_preenchidas'] ?? 0, 0, ',', '.') }} ocupadas ({{ $kpis['taxa_ocupacao'] ?? 0 }}%)</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Candidatos / Vaga</div>
                <div class="kpi-value kpi-accent">{{ $kpis['candidatos_por_vaga'] ?? 0 }}</div>
                <div class="kpi-sub">Relação demanda × oferta</div>
            </td>
        </tr>
        <tr>
            <td class="kpi-card">
                <div class="kpi-label">Sem Unid. / Curso / Turno</div>
                <div class="kpi-value kpi-rose">{{ number_format($kpis['total_sem_oferta'] ?? 0, 0, ',', '.') }}</div>
                <div class="kpi-sub">{{ $kpis['percentual_sem_oferta'] ?? 0 }}% com seleção incompleta</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Matriculados</div>
                <div class="kpi-value kpi-teal">{{ number_format($kpis['total_matriculados'] ?? 0, 0, ',', '.') }}</div>
                <div class="kpi-sub">{{ $kpis['taxa_matricula'] ?? 0 }}% dos inscritos filtrados</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Candidatos PcD</div>
                <div class="kpi-value kpi-sky">{{ number_format($kpis['total_pcd'] ?? 0, 0, ',', '.') }}</div>
                <div class="kpi-sub">{{ $kpis['percentual_pcd'] ?? 0 }}% do total filtrado</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Últimos 7 Dias</div>
                <div class="kpi-value kpi-indigo">{{ number_format($kpis['total_ultimos_7_dias'] ?? 0, 0, ',', '.') }}</div>
                <div class="kpi-sub">Média de {{ number_format($kpis['media_diaria_7_dias'] ?? 0, 1, ',', '.') }}/dia</div>
            </td>
        </tr>
    </table>

    @if(!empty($metricasPorIntervalo))
        <div class="section">
            <div class="section-title">Inscritos por Intervalo de Datas</div>
            <table class="data">
                <thead>
                    <tr>
                        <th>Intervalo</th>
                        <th>Período</th>
                        <th class="num">Inscritos</th>
                        <th class="pct">%</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($metricasPorIntervalo as $int)
                        <tr>
                            <td><strong>{{ $int['nome'] }}</strong></td>
                            <td>{{ $int['data_inicio'] }} até {{ $int['data_fim'] }}</td>
                            <td class="num">{{ number_format($int['total'], 0, ',', '.') }}</td>
                            <td class="pct">{{ $int['percentual'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @foreach($tabelas as $titulo => $linhas)
        @if(!empty($linhas))
            <div class="section">
                <div class="section-title">{{ $titulo }}</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Categoria</th>
                            <th class="num">Quantidade</th>
                            <th class="pct">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($linhas as $item)
                            <tr>
                                <td>{{ $item['label'] }}</td>
                                <td class="num">{{ number_format($item['total'], 0, ',', '.') }}</td>
                                <td class="pct">{{ round(($item['total'] / $totalBase) * 100, 1) }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach

    @foreach($dinamicos as $din)
        @if(!empty($din['linhas']))
            <div class="section">
                <div class="section-title">{{ $din['titulo'] }}</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Resposta</th>
                            <th class="num">Quantidade</th>
                            <th class="pct">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($din['linhas'] as $item)
                            <tr>
                                <td>{{ $item['label'] }}</td>
                                <td class="num">{{ number_format($item['total'], 0, ',', '.') }}</td>
                                <td class="pct">{{ round(($item['total'] / $totalBase) * 100, 1) }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach

    <div class="footer">
        Relatório gerado automaticamente pelo sistema • {{ $geradoEm }}
    </div>
</body>
</html>