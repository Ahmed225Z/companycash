/*
| The ApexCharts wrapper.
|
| Two things matter here. First, the chart's colours are read from the same
| CSS custom properties every other component uses, so a chart cannot drift
| from the palette — and when `theme:changed` fires it re-reads them, which
| is what keeps it from being the one thing still wearing the light theme
| after a switch.
|
| Second, ApexCharts is only fetched when a page actually has a chart on it.
| It is by far the heaviest thing in the build, and most screens have none.
*/

const charts = new Map();

function token(name, fallback = '') {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
}

function isDark() {
    return document.documentElement.classList.contains('dark');
}

function isRtl() {
    return document.documentElement.getAttribute('dir') === 'rtl';
}

/** Everything about a chart that the theme or the direction decides. */
function appearance() {
    const ink = token('--color-ink-muted');
    const line = token('--color-line');
    const mode = isDark() ? 'dark' : 'light';

    return {
        theme: { mode },
        chart: {
            background: 'transparent',
            foreColor: ink,
            fontFamily: 'inherit',
            toolbar: { show: false },
            animations: { enabled: !window.matchMedia('(prefers-reduced-motion: reduce)').matches },
        },
        colors: [
            token('--color-brand-500'),
            token('--color-accent-500'),
            token('--color-info'),
            token('--color-warning'),
            token('--color-danger'),
        ],
        grid: { borderColor: line, strokeDashArray: 4 },
        stroke: { curve: 'smooth', width: 2 },
        dataLabels: { enabled: false },
        tooltip: { theme: mode },
        legend: { position: 'top', horizontalAlign: isRtl() ? 'right' : 'left', markers: { radius: 12 } },
        // The one piece of direction a chart cannot inherit from CSS: the
        // value axis belongs on the side the reading starts from.
        yaxis: { opposite: isRtl(), labels: { style: { colors: ink } } },
        xaxis: {
            axisBorder: { color: line },
            axisTicks: { color: line },
            labels: { style: { colors: ink } },
        },
    };
}

function build(config) {
    const base = appearance();

    return {
        ...base,
        chart: {
            ...base.chart,
            type: config.type,
            height: config.height,
            stacked: config.stacked,
        },
        series: config.series,
        xaxis: { ...base.xaxis, categories: config.categories },
        ...(config.currency
            ? { yaxis: { ...base.yaxis, labels: { ...base.yaxis.labels, formatter: (value) => `${Number(value).toLocaleString()} ${config.currency}` } } }
            : {}),
        ...config.options,
    };
}

async function boot() {
    const nodes = [...document.querySelectorAll('[data-chart]')].filter((node) => !charts.has(node));

    if (nodes.length === 0) {
        return;
    }

    const { default: ApexCharts } = await import('apexcharts');

    nodes.forEach((node) => {
        let config;

        try {
            config = JSON.parse(node.dataset.chart);
        } catch (error) {
            return;
        }

        node.innerHTML = '';

        const chart = new ApexCharts(node, build(config));

        charts.set(node, { chart, config });
        chart.render();
    });
}

function repaint() {
    charts.forEach(({ chart, config }) => {
        const next = appearance();

        chart.updateOptions({
            ...next,
            yaxis: { ...next.yaxis, ...(config.currency ? build(config).yaxis : {}) },
        }, false, false);
    });
}

document.addEventListener('theme:changed', repaint);

// The UI kit's direction flip raises this; so will the language switch.
document.addEventListener('direction:changed', repaint);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

window.charts = { boot, repaint };
