@props([
    'chartId',
    'config' => [],
])

<div {{ $attributes->merge(['class' => 'bg-white dark:bg-gray-800 p-5 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 w-full h-full min-w-0 overflow-hidden flex flex-col justify-between']) }}
     x-data="{
         chartId: @js($chartId),
         chartInstance: null,
         themeObserver: null,
         currentConfig: @js($config),
         lastSig: null,
         hasData: false,

         init() {
             this.hasData = this.checkHasData(this.currentConfig);
             this.$nextTick(() => {
                 requestAnimationFrame(() => this.renderOrUpdate(this.currentConfig));
             });

             this.themeObserver = new MutationObserver(() => {
                 if (this.chartInstance) {
                     this.applyTheme();
                 }
             });
             this.themeObserver.observe(document.documentElement, {
                 attributes: true,
                 attributeFilter: ['class'],
             });
         },

         destroy() {
             if (this.themeObserver) {
                 this.themeObserver.disconnect();
                 this.themeObserver = null;
             }
             if (this.chartInstance) {
                 this.chartInstance.destroy();
                 this.chartInstance = null;
             }
         },

         isDark() {
             return document.documentElement.classList.contains('dark');
         },

         checkHasData(cfg) {
             if (!cfg || !Array.isArray(cfg.series) || cfg.series.length === 0) return false;
             if (typeof cfg.series[0] === 'number') {
                 return cfg.series.some(v => Number(v) > 0);
             }
             if (cfg.series[0] && Array.isArray(cfg.series[0].data)) {
                 return cfg.series[0].data.length > 0 && cfg.series[0].data.some(v => Number(v) > 0);
             }
             return false;
         },

         buildOptions(raw) {
             const dark = this.isDark();
             const type = raw.type || 'bar';
             const isCircular = type === 'donut' || type === 'pie';
             const horizontal = Boolean(raw.horizontal);
             const labels = raw.labels || [];
             const textColor = dark ? '#9CA3AF' : '#6B7280';
             const gridColor = dark ? '#374151' : '#F3F4F6';

             return {
                 series: raw.series || [],
                 colors: ['#7C3AED', '#10B981', '#F59E0B', '#3B82F6', '#EC4899', '#6366F1', '#14B8A6', '#F97316', '#84CC16', '#06B6D4'],
                 chart: {
                     type: type,
                     width: '100%',
                     height: raw.height || 300,
                     background: 'transparent',
                     fontFamily: 'inherit',
                     toolbar: {
                         show: true,
                         tools: { download: true, selection: false, zoom: false, zoomin: false, zoomout: false, pan: false, reset: false }
                     },
                     animations: { enabled: true, speed: 300 },
                     events: {
                         dataPointSelection: (event, chartContext, cfg) => {
                             const lbls = this.currentConfig?.labels || [];
                             if (lbls[cfg.dataPointIndex] !== undefined) {
                                 this.$dispatch('chart-click', {
                                     chartId: this.chartId,
                                     label: lbls[cfg.dataPointIndex]
                                 });
                             }
                         }
                     }
                 },
                 theme: { mode: dark ? 'dark' : 'light' },
                 labels: labels,
                 stroke: type === 'area'
                     ? { curve: 'smooth', width: 2.5 }
                     : (isCircular ? { width: 2, colors: [dark ? '#1F2937' : '#FFFFFF'] } : { show: false }),
                 fill: type === 'area'
                     ? { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.04, stops: [0, 95, 100] } }
                     : { opacity: 1 },
                 plotOptions: {
                     bar: {
                         horizontal: horizontal,
                         borderRadius: 5,
                         columnWidth: '52%',
                         barHeight: '62%',
                         distributed: !horizontal && labels.length <= 8
                     },
                     pie: {
                         donut: {
                             size: '68%',
                             labels: {
                                 show: type === 'donut',
                                 total: {
                                     show: type === 'donut',
                                     label: 'Total',
                                     color: textColor,
                                     fontSize: '11px',
                                     fontWeight: 700
                                 }
                             }
                         }
                     }
                 },
                 dataLabels: {
                     enabled: isCircular || horizontal,
                     style: { fontSize: '11px', fontWeight: 600 },
                     dropShadow: { enabled: false }
                 },
                 legend: {
                     show: isCircular,
                     position: 'bottom',
                     fontSize: '11px',
                     labels: { colors: textColor },
                     itemMargin: { horizontal: 8, vertical: 4 }
                 },
                 grid: {
                     borderColor: gridColor,
                     strokeDashArray: 4,
                     padding: { left: 6, right: 6 }
                 },
                 xaxis: {
                     categories: labels,
                     labels: {
                         style: { colors: textColor, fontSize: '11px' },
                         trim: true,
                         maxHeight: 90
                     },
                     axisBorder: { show: false },
                     axisTicks: { show: false }
                 },
                 yaxis: {
                     labels: {
                         style: { colors: textColor, fontSize: '11px' },
                         maxWidth: horizontal ? 180 : 60
                     }
                 },
                 tooltip: {
                     theme: dark ? 'dark' : 'light'
                 }
             };
         },

         applyTheme() {
             if (!this.chartInstance) return;
             const dark = this.isDark();
             const textColor = dark ? '#9CA3AF' : '#6B7280';
             const gridColor = dark ? '#374151' : '#F3F4F6';
             this.chartInstance.updateOptions({
                 theme: { mode: dark ? 'dark' : 'light' },
                 grid: { borderColor: gridColor },
                 legend: { labels: { colors: textColor } },
                 xaxis: { labels: { style: { colors: textColor } } },
                 yaxis: { labels: { style: { colors: textColor } } },
                 tooltip: { theme: dark ? 'dark' : 'light' }
             }, false, false);
         },

         renderOrUpdate(config) {
             if (!config) return;
             const sig = JSON.stringify(config);
             if (sig === this.lastSig && this.chartInstance) return;

             const raw = JSON.parse(sig);
             const prevType = this.currentConfig?.type;
             const prevHorizontal = Boolean(this.currentConfig?.horizontal);
             this.currentConfig = raw;
             this.hasData = this.checkHasData(raw);

             if (!this.hasData) {
                 this.lastSig = sig;
                 if (this.chartInstance) {
                     this.chartInstance.destroy();
                     this.chartInstance = null;
                 }
                 return;
             }

             if (this.chartInstance && (prevType !== raw.type || prevHorizontal !== Boolean(raw.horizontal))) {
                 this.chartInstance.destroy();
                 this.chartInstance = null;
             }

             if (typeof ApexCharts === 'undefined' || !this.$refs.graficoCanvas) return;

             this.lastSig = sig;

             if (this.chartInstance) {
                 this.chartInstance.updateOptions({
                     series: raw.series,
                     labels: raw.labels || [],
                     xaxis: { categories: raw.labels || [] },
                     chart: { height: raw.height || 300 }
                 }, false, true);
             } else {
                 this.$refs.graficoCanvas.innerHTML = '';
                 this.chartInstance = new ApexCharts(this.$refs.graficoCanvas, this.buildOptions(raw));
                 this.chartInstance.render();
             }
         }
     }"
     @dashboard-charts-updated.window="if ($event.detail?.charts && $event.detail.charts[chartId]) { renderOrUpdate($event.detail.charts[chartId]); }">

    <div class="flex items-start justify-between gap-2 mb-3 min-w-0">
        <div class="min-w-0">
            <h4 class="text-sm font-bold text-gray-800 dark:text-gray-100 truncate" x-text="currentConfig.title || ''" :title="currentConfig.title || ''"></h4>
            <p x-show="currentConfig.subtitle" x-cloak class="text-[11px] text-gray-400 dark:text-gray-400 mt-0.5 truncate" x-text="currentConfig.subtitle"></p>
        </div>
        <span x-show="currentConfig.clickable" x-cloak class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-purpura-50 text-purpura-700 border border-purpura-200 dark:bg-purpura-950/40 dark:text-purpura-300 dark:border-purpura-800 shrink-0">
            Interativo
        </span>
    </div>

    <div x-show="hasData" x-ref="graficoCanvas" wire:ignore class="w-full min-w-0 overflow-hidden flex-1"></div>

    <div x-show="!hasData" x-cloak class="flex flex-col items-center justify-center py-12 text-center text-gray-400 dark:text-gray-500 flex-1">
        <i class="ph ph-chart-bar text-3xl mb-2 opacity-60"></i>
        <p class="text-xs font-medium">Sem dados disponíveis para os filtros aplicados.</p>
    </div>
</div>