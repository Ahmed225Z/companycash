/*
| The ApexCharts wrapper.
|
| Three things matter here. First, the chart's colours are read from the
| same CSS custom properties every other component uses, so a chart cannot
| drift from the palette — and when `theme:changed` fires it re-reads them,
| which is what keeps it from being the one thing still wearing the light
| theme after a switch.
|
| Second, the figures a chart prints are written on the server and handed
| over as text (`formatted`, `total`). Money is written differently in the
| two languages and the numerals are a setting (P5.3); a tooltip that
| formatted numbers for itself would be the one place on the screen
| disagreeing with the rest of it. Only the axis ticks are written here,
| because only Apex knows which ticks it chose — and they go through the
| same digits gate the server uses.
|
| Third, ApexCharts is only fetched when a chart is actually looked at.
| It is by far the heaviest thing in the build, most screens have none,
| and a dashboard is five charts tall — the one below the fold is fetched
| and drawn when the reader gets to it.
|
| Fourth, nothing here says how long any of that takes. A chart draws
| itself over `--duration-draw` and follows a new filter over
| `--duration-base`, read from the stylesheet through the motion layer's
| tokens like every other timing on the site (P9.1, P9.3) — this file
| hands Apex the numbers and keeps none.
*/

import { whenReached } from '../motion/arrival';
import { duration, reduced, stagger } from '../motion/tokens';
import { number } from '../format';

const charts = new Map();

/** Charts whose markup is on the page but has not been reached yet. */
const pending = new WeakSet();

/** Charts drawn as a ring rather than against axes. */
const CIRCULAR = ['donut', 'pie', 'radialBar', 'polarArea'];

/**
 * What the tokens say where this chart stands.
 *
 * Read off the chart's own element rather than off <html>: the featured
 * card re-declares them for everything inside it (D-094), and a chart in
 * one has to draw in the card's ink rather than in the page's.
 */
function reader(node) {
    const styles = getComputedStyle(node);

    return (name, fallback = '') => styles.getPropertyValue(name).trim() || fallback;
}

/** Dark is a fact about the card, not only about the page. */
function isDark(node) {
    return getComputedStyle(node).colorScheme.includes('dark');
}

function isRtl() {
    return document.documentElement.getAttribute('dir') === 'rtl';
}

function withCurrency(value, currency, decimals = 0) {
    const amount = number(value, decimals);

    return currency ? `${amount} ${currency}` : amount;
}

/**
 * What the server wrote for this point, if it wrote anything.
 *
 * A series chart carries an array per series; a ring carries one string
 * per slice, and there the slice is the series index.
 */
function written(config, seriesIndex, pointIndex) {
    const entry = config.formatted?.[seriesIndex];

    return Array.isArray(entry) ? entry[pointIndex] : entry;
}

/** Everything about a chart that the theme or the direction decides. */
function appearance(node) {
    const token = reader(node);
    const ink = token('--color-ink-muted');
    const line = token('--color-line');
    const mode = isDark(node) ? 'dark' : 'light';

    return {
        theme: { mode },
        chart: {
            background: 'transparent',
            foreColor: ink,
            fontFamily: 'inherit',
            toolbar: { show: false },
            // Drawn rather than printed: the series come in one after the
            // other, over the duration the phase names for a drawing, and
            // a chart handed new figures follows them over the shorter one
            // a state change gets. All three come from the tokens.
            animations: {
                enabled: !reduced(),
                speed: duration('draw'),
                animateGradually: { enabled: true, delay: stagger('card') },
                dynamicAnimation: { enabled: true, speed: duration('base') },
            },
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

/**
 * The palette, or the one the page asked for by name.
 *
 * A chart may want a different order — the span before this one drawn
 * faintly behind it, say — and it says so with token names rather than
 * with colours, so what it asked for is re-read on every theme change
 * like everything else here.
 */
function palette(config, base, token) {
    const asked = config.options?.colors;

    if (!Array.isArray(asked)) {
        return base.colors;
    }

    return asked.map((colour) =>
        typeof colour === 'string' && colour.startsWith('--') ? token(colour) : colour);
}

/**
 * The tooltip prints the server's text where there is some, and falls back
 * to the figure it was handed where there is not.
 */
function tooltips(base, config) {
    if (!config.formatted?.length && !config.currency) {
        return base.tooltip;
    }

    return {
        ...base.tooltip,
        y: {
            formatter: (value, options = {}) =>
                written(config, options.seriesIndex ?? 0, options.dataPointIndex ?? 0)
                ?? withCurrency(value, config.currency, 2),
        },
    };
}

/**
 * The ring's middle: the slice being hovered, or the total when none is.
 */
function centre(config) {
    if (!config.total) {
        return {};
    }

    return {
        pie: {
            donut: {
                // A wide hole: the total written in full has to fit inside
                // the ring rather than across it.
                size: '66%',
                labels: {
                    show: true,
                    name: { offsetY: -6, fontSize: '12px' },
                    value: {
                        offsetY: 2,
                        fontSize: '14px',
                        fontWeight: 600,
                        formatter: (value) => withCurrency(value, config.currency, 2),
                    },
                    total: {
                        show: true,
                        showAlways: false,
                        fontSize: '12px',
                        label: config.totalLabel ?? '',
                        formatter: () => config.total,
                    },
                },
            },
        },
    };
}

/**
 * The radial bars' middle: the bar being hovered, or the total.
 *
 * A radial bar has no tooltip of its own — hovering a ring writes into the
 * hollow instead — so that is where the figure the server wrote goes. Apex
 * does not promise the hovered index to this formatter in every version,
 * and where it is missing the share the ring is drawn at is the honest
 * second answer.
 */
function radial(config, token) {
    return {
        radialBar: {
            hollow: { size: '44%' },
            track: { background: token('--color-track'), margin: 6 },
            dataLabels: {
                name: { fontSize: '12px', offsetY: -4 },
                value: {
                    fontSize: '14px',
                    fontWeight: 600,
                    offsetY: 4,
                    formatter: (value, options) =>
                        written(config, options?.seriesIndex ?? -1, 0) ?? `${number(value, 1)}%`,
                },
                total: config.total
                    ? {
                        show: true,
                        label: config.totalLabel ?? '',
                        fontSize: '12px',
                        formatter: () => config.total,
                    }
                    : { show: false },
            },
        },
    };
}

/** Whichever middle this ring has — a donut's hole, or a radial's. */
function plot(config, token) {
    return config.type === 'radialBar' ? radial(config, token) : centre(config);
}

function build(node, config) {
    const token = reader(node);
    const base = appearance(node);

    const chart = {
        ...base.chart,
        type: config.type,
        height: config.height,
        stacked: config.stacked,
    };

    if (CIRCULAR.includes(config.type)) {
        // Axes and a grid mean nothing to a ring, and Apex would rather
        // not be handed them at all.
        const { xaxis, yaxis, grid, ...rest } = base;

        return {
            ...rest,
            chart,
            series: config.series,
            labels: config.labels?.length ? config.labels : config.categories,
            legend: { ...base.legend, position: 'bottom', horizontalAlign: 'center' },
            // The gap between slices is the card showing through, not a
            // white line drawn over a dark theme.
            stroke: { colors: [token('--color-surface')], width: 2 },
            dataLabels: {
                enabled: true,
                style: { fontSize: '11px', fontWeight: 600, colors: [token('--color-ink-inverted')] },
                dropShadow: { enabled: false },
                // A slice this thin has no room for its own figure; the
                // tooltip and the table behind the chart still say it.
                formatter: (value) => (value < 5 ? '' : `${number(value, 1)}%`),
            },
            plotOptions: plot(config, token),
            tooltip: tooltips(base, config),
            ...config.options,
            colors: palette(config, base, token),
        };
    }

    return {
        ...base,
        chart,
        series: config.series,
        xaxis: { ...base.xaxis, categories: config.categories },
        yaxis: {
            ...base.yaxis,
            labels: {
                ...base.yaxis.labels,
                formatter: (value) => withCurrency(value, config.currency),
            },
        },
        tooltip: tooltips(base, config),
        ...config.options,
        colors: palette(config, base, token),
    };
}

/**
 * Where ApexCharts draws, which is not where the figures arrive.
 *
 * The data element is morphed by Livewire like any other; the element
 * inside it is marked `wire:ignore` and is never touched, so the drawing
 * survives the update that brings it new numbers (D-044).
 */
function host(node) {
    return node.querySelector('[data-chart-canvas]') ?? node;
}

function parse(node) {
    try {
        return JSON.parse(node.dataset.chart);
    } catch (error) {
        return null;
    }
}

/**
 * Charts whose markup has gone — a widget that re-rendered itself away, a
 * page that was navigated off. What is still waiting to be reached needs
 * no pruning: it is dropped by `arrival.js` when it turns out not to be
 * on the page any more.
 */
function prune() {
    charts.forEach(({ chart, watcher }, node) => {
        if (!node.isConnected) {
            watcher.disconnect();
            chart.destroy();
            charts.delete(node);
        }
    });
}

/**
 * The server sent new figures for a chart already on screen.
 *
 * This is how a chart follows the dashboard's period filter. The canvas
 * itself is kept out of Livewire's reach — `wire:ignore.self`, because a
 * morph would otherwise put the loading skeleton back over a drawn chart —
 * so the new data arrives as a changed `data-chart` attribute, and this is
 * what watches for it.
 */
function refresh(node) {
    const entry = charts.get(node);
    const config = parse(node);

    if (!entry || config === null || node.dataset.chart === entry.json) {
        return;
    }

    entry.config = config;
    entry.json = node.dataset.chart;

    // Drawn again from the beginning rather than morphed from the shape
    // it had: a filter was changed, and the answer to that is a chart
    // seen to be redrawn — the same reading as the figures above it
    // counting their new total up from zero (P9.3).
    entry.chart.updateOptions(build(node, config), true, true);
}

/**
 * Draw this one, now that somebody is looking at it.
 *
 * The library is fetched here rather than at boot, so a screen whose
 * charts are all below the fold costs nothing until it is scrolled — the
 * import is cached, so the second chart pays nothing for the first.
 */
async function draw(node) {
    pending.delete(node);

    const config = parse(node);

    if (config === null || charts.has(node)) {
        return;
    }

    const { default: ApexCharts } = await import('apexcharts');

    // A round trip has had time to land while that was being fetched.
    if (!node.isConnected || charts.has(node)) {
        return;
    }

    const canvas = host(node);

    canvas.innerHTML = '';

    const chart = new ApexCharts(canvas, build(node, config));
    const watcher = new MutationObserver(() => refresh(node));

    watcher.observe(node, { attributes: true, attributeFilter: ['data-chart'] });

    charts.set(node, { chart, config, json: node.dataset.chart, watcher });
    chart.render();
}

/**
 * Every chart on the page that is neither drawn nor already waiting to
 * be, put on the list of things to do when they are reached.
 *
 * A chart that is waiting keeps no copy of its figures: whatever the
 * `data-chart` attribute says at the moment it is drawn is what it is
 * drawn from, so a filter changed above the fold needs nothing done to
 * the chart below it.
 */
function boot() {
    prune();

    [...document.querySelectorAll('[data-chart]')]
        .filter((node) => !charts.has(node) && !pending.has(node))
        .forEach((node) => {
            pending.add(node);

            whenReached(node, () => draw(node));
        });
}

function repaint() {
    charts.forEach(({ chart, config }, node) => {
        chart.updateOptions(build(node, config), false, false);
    });
}

document.addEventListener('theme:changed', repaint);

// The UI kit's direction flip raises this; so will the language switch.
document.addEventListener('direction:changed', repaint);

// A chart that arrived with a new page, or with a widget that had none
// to show a moment ago. Changed figures on a chart already drawn go the
// other way, through refresh().
document.addEventListener('livewire:navigated', boot);

document.addEventListener('livewire:init', () => {
    window.Livewire?.hook('morphed', boot);
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

window.charts = { boot, repaint };
