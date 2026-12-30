(() => {
    'use strict';

    const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
    const FONT_SANS = 'Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif';
    const FONT_MONO = 'JetBrains Mono, ui-monospace, monospace';

    const formatRupiah = value => 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID');

    const formatShortRp = value => {
        const v = Number(value) || 0;
        if (v <= 0) return 'Rp 0';
        if (v >= 1_000_000_000) {
            const m = v / 1_000_000_000;
            return 'Rp ' + (Number.isInteger(m) ? m : m.toFixed(1).replace('.', ',')) + 'M';
        }
        if (v >= 1_000_000) {
            const jt = v / 1_000_000;
            return 'Rp ' + (Number.isInteger(jt) ? jt : jt.toFixed(1).replace('.', ',')) + 'jt';
        }
        if (v >= 1_000) {
            return 'Rp ' + Math.round(v / 1_000) + 'rb';
        }
        return 'Rp ' + Math.round(v);
    };

    const formatShortAxis = value => formatShortRp(value).replace(/^Rp\s/, '');

    const formatMonthLabel = ym => {
        const parts = String(ym || '').split('-');
        if (parts.length !== 2) return ym;
        const m = parseInt(parts[1], 10);
        return (MONTHS_SHORT[m - 1] || parts[1]) + ' ' + parts[0];
    };

    const parseJsonAttr = (el, attr) => {
        try {
            return JSON.parse(el.getAttribute(attr) || '[]') || [];
        } catch (e) {
            return [];
        }
    };

    let activeCharts = [];
    function destroyCharts() {
        activeCharts.forEach(chart => {
            try {
                chart.destroy();
            } catch (e) {}
        });
        activeCharts = [];
    }

    let clockTimer = null;
    function tickClock() {
        const target = document.getElementById('dash-live-clock');
        if (!target) return;
        const now = new Date();
        const pad = n => String(n).padStart(2, '0');
        target.textContent =
            DAYS[now.getDay()] + ', ' + now.getDate() + ' ' + MONTHS[now.getMonth()] + ' ' + now.getFullYear()
            + ' pukul ' + pad(now.getHours()) + '.' + pad(now.getMinutes()) + '.' + pad(now.getSeconds()) + ' WIB';
    }

    function mountTrendChart() {
        const host = document.getElementById('dash-trend-chart');
        if (!host || !window.ApexCharts) return;

        const dailySeries = parseJsonAttr(host, 'data-series');
        const monthlySeries = parseJsonAttr(host, 'data-monthly');
        if (!dailySeries.length && !monthlySeries.length) return;

        let mode = 'daily';
        let chart = null;

        const buildOptions = currentMode => {
            const rows = currentMode === 'monthly' ? monthlySeries : dailySeries;
            const categories = rows.map(r => currentMode === 'monthly' ? formatMonthLabel(r.date) : String(r.date));
            const values = rows.map(r => Number(r.amount) || 0);
            const useBar = currentMode === 'monthly' || rows.length === 1;
            const maxVal = Math.max(...values, 1);

            return {
                chart: {
                    type: useBar ? 'bar' : 'area',
                    height: 300,
                    fontFamily: FONT_SANS,
                    toolbar: {
                        show: true,
                        tools: {
                            download: true,
                            selection: true,
                            zoom: true,
                            zoomin: true,
                            zoomout: true,
                            pan: true,
                            reset: true,
                        },
                        export: {
                            png: { filename: 'trend-penghimpunan-mpz' },
                            svg: { filename: 'trend-penghimpunan-mpz' },
                            csv: { filename: 'trend-penghimpunan-mpz' },
                        },
                    },
                    zoom: { enabled: true, type: 'x', autoScaleYaxis: true },
                    animations: { enabled: true, easing: 'easeinout', speed: 450 },
                },
                colors: ['#2563eb'],
                dataLabels: {
                    enabled: rows.length <= 3,
                    offsetY: -8,
                    formatter: val => formatShortRp(val),
                    style: { fontSize: '11.5px', fontWeight: 700, fontFamily: FONT_MONO, colors: ['#0f172a'] },
                },
                stroke: useBar
                    ? { show: true, width: 0 }
                    : { curve: 'smooth', width: 2.8, colors: ['#1d4ed8'] },
                plotOptions: {
                    bar: {
                        borderRadius: 8,
                        borderRadiusApplication: 'end',
                        columnWidth: rows.length === 1 ? '22%' : (rows.length <= 3 ? '36%' : '56%'),
                        dataLabels: { position: 'top' },
                    },
                },
                fill: useBar
                    ? {
                        type: 'gradient',
                        gradient: { shade: 'light', type: 'vertical', gradientToColors: ['#0f1b35'], opacityFrom: 0.96, opacityTo: 0.88, stops: [0, 100] },
                    }
                    : {
                        type: 'gradient',
                        gradient: { shadeIntensity: 1, type: 'vertical', opacityFrom: 0.34, opacityTo: 0.02, stops: [0, 95, 100] },
                    },
                markers: useBar
                    ? { size: 0 }
                    : {
                        size: rows.length > 30 ? 3 : 4.5,
                        colors: ['#1e3a8a'],
                        strokeColors: '#ffffff',
                        strokeWidth: 2,
                        hover: { size: 7 },
                    },
                grid: {
                    borderColor: '#e2e8f0',
                    strokeDashArray: 4,
                    padding: { left: 6, right: 12, bottom: 4 },
                },
                series: [{
                    name: 'Total Penghimpunan',
                    data: values,
                }],
                xaxis: {
                    categories: categories,
                    axisBorder: { color: '#cbd5e1' },
                    axisTicks: { show: false },
                    labels: {
                        rotate: useBar ? 0 : -35,
                        rotateAlways: !useBar && rows.length > 6,
                        hideOverlappingLabels: true,
                        style: { colors: '#64748b', fontSize: '11px', fontFamily: FONT_MONO },
                    },
                    tooltip: { enabled: false },
                },
                yaxis: {
                    min: 0,
                    max: rows.length <= 3 ? Math.ceil(maxVal * 1.25) : undefined,
                    forceNiceScale: true,
                    labels: {
                        formatter: val => formatShortAxis(val),
                        style: { colors: '#64748b', fontSize: '11px', fontFamily: FONT_MONO },
                    },
                },
                tooltip: {
                    theme: 'dark',
                    x: { show: true },
                    y: { formatter: val => formatRupiah(val) },
                    marker: { show: true },
                },
                noData: { text: 'Belum ada data penghimpunan' },
            };
        };

        chart = new window.ApexCharts(host, buildOptions(mode));
        chart.render();
        activeCharts.push(chart);

        document.querySelectorAll('[data-trend-mode]').forEach(btn => {
            btn.addEventListener('click', () => {
                const next = btn.getAttribute('data-trend-mode');
                if (!next || next === mode) return;
                mode = next;
                document.querySelectorAll('[data-trend-mode]').forEach(b => {
                    const active = b.getAttribute('data-trend-mode') === mode;
                    b.classList.toggle('bg-white', active);
                    b.classList.toggle('text-royal-blue', active);
                    b.classList.toggle('shadow-sm', active);
                    b.classList.toggle('text-slate-600', !active);
                    b.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                const idx = activeCharts.indexOf(chart);
                if (idx >= 0) activeCharts.splice(idx, 1);
                try { chart.destroy(); } catch (e) {}
                chart = new window.ApexCharts(host, buildOptions(mode));
                chart.render();
                activeCharts.push(chart);
            });
        });
    }

    function mountServiceDonut() {
        const host = document.getElementById('dash-service-donut');
        if (!host || !window.ApexCharts) return;

        const rows = parseJsonAttr(host, 'data-series');
        const activeRows = rows.filter(r => (Number(r.amount) || 0) > 0);
        if (!activeRows.length) return;

        const colorMap = { ZISWAF: '#2563eb', RAMADAN: '#0f1b35', QURBAN: '#0f766e' };
        const extraPalette = ['#7c3aed', '#d97706', '#e11d48', '#0284c7', '#059669', '#4f46e5'];
        let extraIdx = 0;
        const labels = activeRows.map(r => String(r.label));
        const values = activeRows.map(r => Number(r.amount) || 0);
        const colors = activeRows.map(r => colorMap[r.code] || extraPalette[(extraIdx++) % extraPalette.length]);
        const grandTotal = values.reduce((a, b) => a + b, 0);

        const chart = new window.ApexCharts(host, {
            chart: {
                type: 'donut',
                height: 230,
                fontFamily: FONT_SANS,
                animations: { enabled: true, speed: 500 },
            },
            labels: labels,
            series: values,
            colors: colors,
            stroke: { width: 0 },
            dataLabels: { enabled: false },
            legend: { show: false },
            plotOptions: {
                pie: {
                    borderRadius: 6,
                    spacing: 3,
                    donut: {
                        size: '70%',
                        labels: {
                            show: true,
                            name: { show: true, fontSize: '11px', fontWeight: 600, color: '#64748b', offsetY: -6 },
                            value: {
                                show: true,
                                fontSize: '17px',
                                fontWeight: 700,
                                fontFamily: FONT_MONO,
                                color: '#0f172a',
                                offsetY: 6,
                                formatter: val => formatShortRp(val),
                            },
                            total: {
                                show: true,
                                label: 'Total Layanan',
                                fontSize: '11px',
                                fontWeight: 600,
                                color: '#64748b',
                                formatter: () => formatShortRp(grandTotal),
                            },
                        },
                    },
                },
            },
            tooltip: {
                theme: 'dark',
                y: {
                    formatter: val => {
                        const pct = grandTotal > 0 ? ((val / grandTotal) * 100).toFixed(1).replace('.', ',') : '0';
                        return formatRupiah(val) + ' (' + pct + '%)';
                    },
                },
            },
        });
        chart.render();
        activeCharts.push(chart);
    }

    function mountHorizontalBar(hostId, opts) {
        const host = document.getElementById(hostId);
        if (!host || !window.ApexCharts) return;

        const rows = parseJsonAttr(host, 'data-series');
        if (!rows.length) return;

        const labels = rows.map(r => String(r.name || r.label || '-'));
        const values = rows.map(r => Number(r.amount) || 0);
        const maxVal = Math.max(...values, 1);
        const palette = opts.palette || ['#0f3d7a', '#1d4ed8', '#3b82f6', '#60a5fa', '#93c5fd', '#bfdbfe'];
        const barHeight = rows.length === 1 ? '44%' : (rows.length <= 3 ? '52%' : '62%');
        const chartHeight = Math.max(200, rows.length * (rows.length <= 3 ? 64 : 46) + 52);

        const chart = new window.ApexCharts(host, {
            chart: {
                type: 'bar',
                height: chartHeight,
                fontFamily: FONT_SANS,
                toolbar: { show: false },
                animations: { enabled: true, speed: 450 },
                events: opts.onSelect
                    ? {
                        dataPointSelection: (event, ctx, cfg) => {
                            const row = rows[cfg.dataPointIndex];
                            if (row) opts.onSelect(row);
                        },
                    }
                    : {},
            },
            colors: palette,
            plotOptions: {
                bar: {
                    horizontal: true,
                    distributed: true,
                    borderRadius: 6,
                    borderRadiusApplication: 'end',
                    barHeight: barHeight,
                    dataLabels: { position: 'top' },
                },
            },
            dataLabels: {
                enabled: true,
                textAnchor: 'start',
                offsetX: 10,
                formatter: val => formatShortRp(val),
                style: { fontSize: '12px', fontWeight: 700, fontFamily: FONT_MONO, colors: ['#0f172a'] },
            },
            legend: { show: false },
            grid: {
                borderColor: '#e2e8f0',
                strokeDashArray: 4,
                xaxis: { lines: { show: true } },
                yaxis: { lines: { show: false } },
                padding: { right: 24 },
            },
            series: [{ name: opts.seriesName || 'Total Penghimpunan', data: values }],
            xaxis: {
                categories: labels,
                min: 0,
                max: Math.ceil(maxVal * 1.32),
                labels: {
                    formatter: val => formatShortAxis(val),
                    style: { colors: '#64748b', fontSize: '11px', fontFamily: FONT_MONO },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: {
                labels: {
                    maxWidth: 165,
                    style: { colors: '#334155', fontSize: '12px', fontWeight: 600, fontFamily: FONT_SANS },
                },
            },
            tooltip: {
                theme: 'dark',
                y: { formatter: val => formatRupiah(val) },
            },
        });
        chart.render();
        activeCharts.push(chart);
    }

    function mountMpzSegmentCharts() {
        const barHost = document.getElementById('dash-segment-bar');
        const pieHost = document.getElementById('dash-segment-donut');
        if ((!barHost && !pieHost) || !window.ApexCharts) return;

        const sourceEl = barHost || pieHost;
        const rows = parseJsonAttr(sourceEl, 'data-series');
        const total = parseInt(sourceEl.getAttribute('data-total') || '0', 10) || 0;
        if (!rows.length || total <= 0) return;

        const labels = rows.map(r => String(r.label));
        const values = rows.map(r => Number(r.count) || 0);
        const colors = rows.map(r => String(r.color || '#2563eb'));
        const maxVal = Math.max(...values, 1);

        if (barHost) {
            const barChart = new window.ApexCharts(barHost, {
                chart: {
                    type: 'bar',
                    height: 255,
                    fontFamily: FONT_SANS,
                    toolbar: { show: false },
                    animations: { enabled: true, speed: 450 },
                },
                colors: colors,
                plotOptions: {
                    bar: {
                        distributed: true,
                        borderRadius: 8,
                        borderRadiusApplication: 'end',
                        columnWidth: '58%',
                        dataLabels: { position: 'top' },
                    },
                },
                dataLabels: {
                    enabled: true,
                    offsetY: -22,
                    formatter: val => String(val),
                    style: { fontSize: '13px', fontWeight: 700, fontFamily: FONT_MONO, colors: ['#0f172a'] },
                },
                legend: { show: false },
                grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 18 } },
                series: [{ name: 'Jumlah MPZ', data: values }],
                xaxis: {
                    categories: labels,
                    labels: { style: { colors: '#334155', fontSize: '12px', fontWeight: 600, fontFamily: FONT_SANS } },
                    axisBorder: { color: '#cbd5e1' },
                    axisTicks: { show: false },
                },
                yaxis: {
                    min: 0,
                    max: Math.ceil(maxVal * 1.25),
                    forceNiceScale: true,
                    labels: {
                        formatter: val => String(Math.round(val)),
                        style: { colors: '#64748b', fontSize: '11px', fontFamily: FONT_MONO },
                    },
                },
                tooltip: {
                    theme: 'dark',
                    y: { formatter: val => val + ' unit MPZ' },
                },
            });
            barChart.render();
            activeCharts.push(barChart);
        }

        if (pieHost) {
            const donutChart = new window.ApexCharts(pieHost, {
                chart: {
                    type: 'donut',
                    height: 255,
                    fontFamily: FONT_SANS,
                    animations: { enabled: true, speed: 450 },
                },
                labels: labels,
                series: values,
                colors: colors,
                stroke: { width: 0 },
                dataLabels: {
                    enabled: true,
                    formatter: val => val >= 5 ? val.toFixed(1).replace('.', ',') + '%' : '',
                    style: { fontSize: '11px', fontWeight: 700, fontFamily: FONT_MONO },
                    dropShadow: { enabled: false },
                },
                legend: { show: false },
                plotOptions: {
                    pie: {
                        borderRadius: 6,
                        spacing: 3,
                        donut: {
                            size: '62%',
                            labels: {
                                show: true,
                                name: { show: true, fontSize: '11px', fontWeight: 600, color: '#64748b', offsetY: -6 },
                                value: { show: true, fontSize: '20px', fontWeight: 700, fontFamily: FONT_MONO, color: '#0f172a', offsetY: 6 },
                                total: {
                                    show: true,
                                    label: 'Total MPZ',
                                    fontSize: '11px',
                                    fontWeight: 600,
                                    color: '#64748b',
                                    formatter: () => total + ' unit',
                                },
                            },
                        },
                    },
                },
                tooltip: {
                    theme: 'dark',
                    y: {
                        formatter: val => {
                            const pct = total > 0 ? ((val / total) * 100).toFixed(1).replace('.', ',') : '0';
                            return val + ' unit MPZ (' + pct + '%)';
                        },
                    },
                },
            });
            donutChart.render();
            activeCharts.push(donutChart);
        }
    }

    function initDashboard() {
        destroyCharts();
        tickClock();
        if (clockTimer) clearInterval(clockTimer);
        if (document.getElementById('dash-live-clock')) {
            clockTimer = setInterval(tickClock, 1000);
        }
        mountTrendChart();
        mountServiceDonut();
        mountHorizontalBar('dash-top-units-chart', {
            seriesName: 'Penghimpunan Unit',
            palette: ['#0f1b35', '#1d4ed8', '#3b82f6'],
            onSelect: row => {
                if (row.url) {
                    window.location.href = row.url;
                }
            },
        });
        mountHorizontalBar('dash-category-chart', {
            seriesName: 'Total Kategori',
            palette: ['#0f766e', '#2563eb', '#1e3a8a', '#3b82f6', '#64748b', '#0284c7'],
        });
        mountHorizontalBar('dash-akad-chart', {
            seriesName: 'Nominal Akad',
            palette: ['#0f1b35', '#1d4ed8', '#0f766e', '#2563eb', '#3b82f6', '#60a5fa'],
        });
        mountMpzSegmentCharts();
    }

    document.addEventListener('htmx:beforeCleanupElement', event => {
        const elt = event.detail && event.detail.elt;
        if (elt && elt.querySelector && (elt.querySelector('#dash-trend-chart') || elt.id === 'dash-trend-chart')) {
            destroyCharts();
        }
    });
    document.addEventListener('htmx:afterSettle', initDashboard);
    document.addEventListener('htmx:historyRestore', initDashboard);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDashboard);
    } else {
        initDashboard();
    }
})();
