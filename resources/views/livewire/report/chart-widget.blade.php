<div class="w-full"
     x-data="{}"
     x-init="$wire.$watch('config', (newCfg) => {
         window.dispatchEvent(new CustomEvent('dashboard-charts-updated', {
             detail: { charts: { '{{ $chartId }}': newCfg } }
         }));
     })">
    <x-report-chart :chartId="$chartId" :config="$config" />
</div>