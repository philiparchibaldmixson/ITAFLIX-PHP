/* ITAFLIX Admin: gráficos do dashboard (Chart.js). Dados vêm de window.ITAFLIX.dashboard */
(function () {
  'use strict';
  const data = (window.ITAFLIX || {}).dashboard;
  if (!data) return;
  const nf = new Intl.NumberFormat('pt-BR');
  const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  const css = name => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  const charts = [];

  function showFallback(id, msg) {
    const canvas = document.getElementById(id);
    if (!canvas) return;
    const box = canvas.parentElement;
    box.innerHTML = '';
    const p = document.createElement('div');
    p.className = 'chart-empty';
    p.textContent = msg;
    box.appendChild(p);
  }

  if (typeof Chart === 'undefined') {
    ['chartViews', 'chartSignups', 'chartTop', 'chartRevenue'].forEach(id => showFallback(id, 'Não foi possível carregar a biblioteca de gráficos (verifique a conexão).'));
    return;
  }

  function themeDefaults() {
    Chart.defaults.color = css('--muted') || '#a4a4b8';
    Chart.defaults.borderColor = css('--border') || 'rgba(255,255,255,.08)';
    Chart.defaults.font.family = css('--font') || 'Inter, system-ui, sans-serif';
  }
  themeDefaults();

  const accent = () => css('--accent') || '#E50914';
  const accent2 = () => css('--accent-2') || '#FF4D6D';

  function gradient(ctx, area, from, to) {
    const g = ctx.createLinearGradient(0, area ? area.bottom : 0, 0, area ? area.top : 270);
    g.addColorStop(0, to);
    g.addColorStop(1, from);
    return g;
  }

  function make(id, config, empty) {
    const canvas = document.getElementById(id);
    if (!canvas) return;
    if (empty) { showFallback(id, 'Ainda não há dados para exibir.'); return; }
    config.options = Object.assign({ responsive: true, maintainAspectRatio: false }, config.options || {});
    charts.push(new Chart(canvas, config));
  }
  const allZero = arr => !arr || !arr.some(v => v > 0);

  const barColor = c => {
    const a = c.chart.chartArea;
    return a ? gradient(c.chart.ctx, a, accent(), accent2()) : accent();
  };
  const intAxis = { beginAtZero: true, ticks: { precision: 0 }, grid: { color: () => css('--border') } };
  const plainX = { grid: { display: false } };

  make('chartViews', {
    type: 'line',
    data: {
      labels: data.views.labels,
      datasets: [{
        label: 'Visualizações', data: data.views.data, tension: .35, fill: true, pointRadius: 2, pointHoverRadius: 5, borderWidth: 2.5,
        borderColor: accent(), backgroundColor: c => { const a = c.chart.chartArea; return a ? gradient(c.chart.ctx, a, accent() + '55', accent() + '00') : 'transparent'; },
      }],
    },
    options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => nf.format(c.parsed.y) + ' visualizações' } } }, scales: { y: intAxis, x: { grid: { display: false }, ticks: { maxTicksLimit: 10 } } }, interaction: { mode: 'index', intersect: false } },
  }, allZero(data.views.data));

  make('chartSignups', {
    type: 'bar',
    data: { labels: data.signups.labels, datasets: [{ label: 'Cadastros', data: data.signups.data, backgroundColor: barColor, borderRadius: 6, maxBarThickness: 34 }] },
    options: { plugins: { legend: { display: false }, tooltip: { callbacks: { title: i => 'Semana de ' + i[0].label, label: c => nf.format(c.parsed.y) + ' cadastros' } } }, scales: { y: intAxis, x: plainX } },
  }, allZero(data.signups.data));

  make('chartTop', {
    type: 'bar',
    data: { labels: data.top.labels, datasets: [{ label: 'Visualizações', data: data.top.data, backgroundColor: barColor, borderRadius: 6, maxBarThickness: 22 }] },
    options: {
      indexAxis: 'y',
      plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => nf.format(c.parsed.x) + ' visualizações' } } },
      scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: () => css('--border') } }, y: { grid: { display: false }, ticks: { callback(v) { const l = String(this.getLabelForValue(v)); return l.length > 24 ? l.slice(0, 23) + '…' : l; } } } },
    },
  }, allZero(data.top.data));

  if (data.revenue) {
    make('chartRevenue', {
      type: 'bar',
      data: { labels: data.revenue.labels, datasets: [{ label: 'Receita', data: data.revenue.data, backgroundColor: barColor, borderRadius: 6, maxBarThickness: 34 }] },
      options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => money.format(c.parsed.y) } } }, scales: { y: { beginAtZero: true, ticks: { callback: v => money.format(v) }, grid: { color: () => css('--border') } }, x: plainX } },
    }, allZero(data.revenue.data));
  }

  // Atualiza cores ao alternar o tema claro/escuro
  new MutationObserver(() => {
    themeDefaults();
    charts.forEach(c => {
      c.data.datasets.forEach(d => { if (d.borderColor && c.config.type === 'line') d.borderColor = accent(); });
      c.update();
    });
  }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
})();
