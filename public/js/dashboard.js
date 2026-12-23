/* The two dashboard charts. The same numbers are in the tables below them. */
(() => {
    'use strict';

    const data = JSON.parse(document.getElementById('chart-data').textContent);
    const rupees = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
    const short = (value) => {
        if (value >= 1e7) return `₹${+(value / 1e7).toFixed(2)} Cr`;
        if (value >= 1e5) return `₹${+(value / 1e5).toFixed(2)} L`;
        return rupees.format(value);
    };

    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 13;
    Chart.defaults.color = '#5a6865';
    Chart.defaults.maintainAspectRatio = false;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) Chart.defaults.animation = false;

    /** Writes a value at the end of each bar. */
    const endLabels = (text) => ({
        id: 'endLabels',
        afterDatasetsDraw(chart) {
            const { ctx } = chart;
            const last = chart.getSortedVisibleDatasetMetas().at(-1);
            if (!last) return;
            ctx.save();
            ctx.fillStyle = '#1d2a28';
            ctx.font = `600 13px ${Chart.defaults.font.family}`;
            ctx.textBaseline = 'middle';
            last.data.forEach((bar, index) => {
                const ends = chart.getSortedVisibleDatasetMetas().map((meta) => meta.data[index].x);
                ctx.fillText(text(index, chart), Math.max(...ends) + 8, bar.y);
            });
            ctx.restore();
        },
    });

    const axes = (stacked, tick) => ({
        x: { stacked, beginAtZero: true, grid: { color: '#e9edea' }, border: { display: false }, ticks: { maxTicksLimit: 5, precision: 0, callback: tick } },
        y: { stacked, grid: { display: false }, border: { color: '#c3ccc8' }, ticks: { color: '#1d2a28' } },
    });

    const draw = (name, rows, config) => {
        const holder = document.querySelector(`[data-chart="${name}"]`);
        if (!holder) return;
        holder.style.height = `${rows * 44 + 60}px`;
        new Chart(holder.querySelector('canvas'), config);
    };

    draw('stages', data.stages.length, {
        type: 'bar',
        data: {
            labels: data.stages.map((row) => row.stage),
            datasets: [{ data: data.stages.map((row) => row.value), backgroundColor: '#17685a', borderRadius: 4, maxBarThickness: 22 }],
        },
        options: {
            indexAxis: 'y',
            layout: { padding: { right: 76 } },
            scales: axes(false, (value) => short(value)),
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ({ dataIndex }) => {
                    const row = data.stages[dataIndex];
                    return `${rupees.format(row.value)} in ${row.count} ${row.count === 1 ? 'deal' : 'deals'}`;
                } } },
            },
        },
        plugins: [endLabels((index) => short(data.stages[index].value))],
    });

    const types = Object.keys(data.activities[0]?.types ?? {});
    const colors = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4'];

    draw('activities', data.activities.length + 1, {
        type: 'bar',
        data: {
            labels: data.activities.map((row) => row.name),
            datasets: types.map((type, index) => ({
                label: type,
                data: data.activities.map((row) => row.types[type]),
                backgroundColor: colors[index],
                borderColor: '#fff',
                borderWidth: { right: 2 },
                maxBarThickness: 22,
            })),
        },
        options: {
            indexAxis: 'y',
            layout: { padding: { right: 36 } },
            interaction: { mode: 'index', axis: 'y', intersect: false },
            scales: axes(true),
            plugins: { legend: { position: 'top', align: 'start', labels: { boxWidth: 12, boxHeight: 12 } } },
        },
        plugins: [endLabels((index, chart) => String(chart.data.datasets.reduce((sum, set, i) => sum + (chart.isDatasetVisible(i) ? set.data[index] : 0), 0)))],
    });
})();
