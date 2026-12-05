// Chart helpers following one visual system: fixed categorical order, thin marks,
// 2px lines, rounded bar ends, recessive grid, hover tooltips on every chart.
window.lmsCharts = (() => {
  const SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
  const TEXT = '#475467', GRID = '#eef1f5', SURFACE = '#ffffff';
  if (window.Chart) {
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = TEXT;
  }
  const tooltip = { backgroundColor: '#1d2939', titleColor: '#fff', bodyColor: '#fff', padding: 10, cornerRadius: 6, boxPadding: 4, usePointStyle: true };
  const short = (s, n = 28) => (s && s.length > n ? s.slice(0, n - 1) + '…' : s);

  function line(id, labels, series) {
    const el = document.getElementById(id); if (!el) return;
    return new Chart(el, {
      type: 'line',
      data: { labels, datasets: series.map(s => ({ label: s.label, data: s.data, borderColor: SERIES[s.slot], backgroundColor: SERIES[s.slot],
        borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, pointHoverBorderWidth: 2, pointHoverBorderColor: SURFACE, tension: 0.25 })) },
      options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: series.length > 1, position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'line', boxWidth: 18 } }, tooltip },
        scales: { x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
                  y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { precision: 0 } } },
      },
      plugins: [crosshair],
    });
  }

  function hbar(id, labels, label, data) {
    const el = document.getElementById(id); if (!el) return;
    return new Chart(el, {
      type: 'bar',
      data: { labels, datasets: [{ label, data, backgroundColor: SERIES[0], hoverBackgroundColor: '#1b64be', borderRadius: { topRight: 4, bottomRight: 4 },
        borderSkipped: 'start', borderWidth: 0, barPercentage: 0.7, categoryPercentage: 0.9, maxBarThickness: 18 }] },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { ...tooltip, callbacks: { title: (items) => labels[items[0].dataIndex] } } },
        scales: { x: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { precision: 0 } },
                  y: { grid: { display: false }, ticks: { callback: (v, i) => short(labels[i]) } } },
      },
    });
  }

  // Vertical crosshair on hover for line charts.
  const crosshair = {
    id: 'crosshair',
    afterDraw(chart) {
      const a = chart.tooltip?.getActiveElements?.(); if (!a || !a.length) return;
      const x = a[0].element.x, { top, bottom } = chart.chartArea, ctx = chart.ctx;
      ctx.save(); ctx.strokeStyle = '#98a2b3'; ctx.lineWidth = 1; ctx.setLineDash([3, 3]);
      ctx.beginPath(); ctx.moveTo(x, top); ctx.lineTo(x, bottom); ctx.stroke(); ctx.restore();
    },
  };

  return { line, hbar, SERIES };
})();
