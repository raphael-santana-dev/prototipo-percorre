import './bootstrap';

// Fonte Inter (variável) e ícones Phosphor empacotados localmente pelo Vite
import '@fontsource-variable/inter';
import '@phosphor-icons/web/regular/style.css';
import '@phosphor-icons/web/fill/style.css';
import '@phosphor-icons/web/bold/style.css';
import '@phosphor-icons/web/duotone/style.css';

import ApexCharts from 'apexcharts';
window.ApexCharts = ApexCharts;

import.meta.glob([
    '../images/**',
]);