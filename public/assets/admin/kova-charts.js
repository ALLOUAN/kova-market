/*
 * KOVA MARKET back-office charts: two Chart.js plugins handed to Filament's charts (window.filamentChartJsPlugins),
 * each active only where a chart asks for it in its options.
 *  - kovaCenter: the total in the hole of a doughnut, with a word under it (options.plugins.kovaCenter.label).
 *  - kovaCrosshair: a dashed vertical line under the pointer, from the curve down to the axis.
 */
(() => {
    const dark = () => document.documentElement.classList.contains('dark');

    const center = {
        id: 'kovaCenter',
        afterDraw(chart, args, options) {
            if (!options || !options.label || !chart.getDatasetMeta(0)?.data?.length) return;
            const total = chart.data.datasets[0].data.reduce((sum, value, index) => sum + (chart.getDataVisibility(index) ? Number(value) || 0 : 0), 0);
            const arc = chart.getDatasetMeta(0).data[0];
            const { ctx } = chart;
            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = dark() ? '#ffffff' : '#021732';
            ctx.font = `800 ${Math.round(arc.innerRadius * 0.5)}px ${chart.options.font?.family || 'sans-serif'}`;
            ctx.fillText(new Intl.NumberFormat('fr-FR').format(total), arc.x, arc.y - arc.innerRadius * 0.1);
            ctx.fillStyle = dark() ? 'rgba(255,255,255,.6)' : '#667085';
            ctx.font = `600 ${Math.max(11, Math.round(arc.innerRadius * 0.16))}px ${chart.options.font?.family || 'sans-serif'}`;
            ctx.fillText(options.label, arc.x, arc.y + arc.innerRadius * 0.32);
            ctx.restore();
        },
    };

    const crosshair = {
        id: 'kovaCrosshair',
        afterDatasetsDraw(chart, args, options) {
            if (!options || !options.enabled) return;
            const active = chart.tooltip?.getActiveElements?.() || [];
            if (!active.length) return;
            const { ctx, chartArea } = chart;
            const x = active[0].element.x;
            ctx.save();
            ctx.setLineDash([4, 4]);
            ctx.lineWidth = 1;
            ctx.strokeStyle = dark() ? 'rgba(255,255,255,.35)' : 'rgba(2,23,50,.25)';
            ctx.beginPath();
            ctx.moveTo(x, chartArea.top);
            ctx.lineTo(x, chartArea.bottom);
            ctx.stroke();
            ctx.restore();
        },
    };

    window.filamentChartJsPlugins = [...(window.filamentChartJsPlugins || []), center, crosshair];
})();
