/* Charts of pages/reports.php (Chart.js). Data comes from <script id="reportData" type="application/json">:
 *   { labels: ['2026-08-03', ...] (Mondays), charts: { <id>: [{ name, values, color: '--css-var' }] }, sparks: [[...], ...] }
 * Every <canvas data-chart="<id>"> gets a line chart; every <canvas data-spark="<i>"> a small one.
 * Colours come from the theme and are redrawn when light/dark changes. */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  var source = document.getElementById('reportData');
  if (!window.Chart || !source) return;
  var data   = JSON.parse(source.textContent);
  var fmt    = new Intl.DateTimeFormat(SP.lang, { day: 'numeric', month: 'short' });
  var labels = data.labels.map(function (d) { return fmt.format(new Date(d + 'T00:00:00')); });
  var charts = [];

  function rgba(color, a) {
    var c = document.createElement('canvas').getContext('2d');
    c.fillStyle = color;                                     // normalises any CSS colour to #rrggbb
    var n = parseInt(c.fillStyle.replace('#', ''), 16);
    return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function fill(canvas, color) {
    var g = canvas.getContext('2d').createLinearGradient(0, 0, 0, canvas.parentElement.clientHeight || 200);
    g.addColorStop(0, rgba(color, .35));
    g.addColorStop(1, rgba(color, 0));
    return g;
  }

  function draw() {
    charts.forEach(function (c) { c.destroy(); });
    charts = [];
    var small = window.matchMedia('(max-width: 575.98px)').matches;
    Chart.defaults.color = SP.cssVar('--muted');
    Chart.defaults.font.family = SP.font;
    Chart.defaults.font.size = 13;
    Chart.defaults.font.weight = 600;

    document.querySelectorAll('[data-chart]').forEach(function (cv) {
      var series = data.charts[cv.dataset.chart] || [];
      charts.push(new Chart(cv, {
        type: 'line',
        data: {
          labels: labels,
          datasets: series.map(function (s) {
            var c = SP.cssVar(s.color);
            return { label: s.name, data: s.values, borderColor: c, backgroundColor: fill(cv, c), fill: true,
                     tension: .35, borderWidth: 2, pointRadius: 2, pointHoverRadius: 5 };
          })
        },
        options: {
          responsive: true, maintainAspectRatio: false, animation: false,
          interaction: { mode: 'index', intersect: false },
          plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8 } } },
          scales: {
            x: { grid: { display: false }, ticks: { maxTicksLimit: small ? 4 : 8, maxRotation: 0 } },
            y: { beginAtZero: true, grid: { color: SP.cssVar('--line') }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } }
          }
        }
      }));
    });

    var primary = SP.cssVar('--primary'), accent = SP.cssVar('--accent');
    document.querySelectorAll('[data-spark]').forEach(function (cv) {
      var i = +cv.dataset.spark, c = i % 2 ? accent : primary;
      charts.push(new Chart(cv, {
        type: 'line',
        data: { labels: labels, datasets: [{ data: data.sparks[i] || [], borderColor: c, backgroundColor: fill(cv, c), fill: true, tension: .35, borderWidth: 2, pointRadius: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, animation: false, events: [],
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          scales: { x: { display: false }, y: { display: false, beginAtZero: true } } }
      }));
    });
  }

  draw();
  document.addEventListener('themechange', draw);
});
