/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *
 *  Entry JS pour /semgrep/projet/{group}/{artifact}/{version}/dashboard. Lit
 *  le dataset injecté dans <script type="application/json"
 *  id="semgrep-chart-data"> et construit 2 graphiques : répartition par
 *  sévérité (pie), top 10 des règles les plus actives (bar horizontal).
 *
 *  Pattern aligné sur index-npm-audit-dashboard.js.
 *
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

import 'foundation-sites/dist/css/foundation.min.css';
import 'motion-ui/dist/motion-ui.css';
import '../../../styles/common/common.css';
import '../../../styles/common/police.css';
import '../../../styles/mon-application/semgrep.css';

import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';
import { showMessage } from '../../common/messageHelper.js';

import { Chart, registerables } from 'chart.js';
import ChartDataLabels from 'chartjs-plugin-datalabels';

Chart.register(...registerables);
Chart.register(ChartDataLabels);

const SEVERITY_COLORS = {
  critical: '#cc4b37',
  major:    '#f08a24',
  minor:    '#1779ba',
};

/**
 * [Description for buildSeverityPie]
 *
 * @param mixed severity
 *
 * @return mixed
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const buildSeverityPie = function (severity) {
  const ctx = document.getElementById('semgrep-dash-severity');
  if (!ctx) { return; }

  const total = severity.critical + severity.major + severity.minor;
  if (total === 0) {
    ctx.getContext('2d').fillText('Aucun résultat actif à répartir', 10, 20);
    return;
  }

  new Chart(ctx, {
    type: 'pie',
    data: {
      labels: ['CRITICAL', 'MAJOR', 'MINOR'],
      datasets: [{
        data: [severity.critical, severity.major, severity.minor],
        backgroundColor: [SEVERITY_COLORS.critical, SEVERITY_COLORS.major, SEVERITY_COLORS.minor],
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'right' },
        datalabels: {
          color: '#fff',
          font: { weight: 'bold' },
          formatter: (v, dctx) => {
            const sum = dctx.dataset.data.reduce((a, b) => a + b, 0);
            const pct = sum > 0 ? Math.round((v / sum) * 100) : 0;
            return pct >= 5 ? `${pct}%` : '';
          },
        },
        title: { display: true, text: 'Répartition par sévérité' },
      },
    },
  });
};

/**
 * [Description for buildTopRulesBar]
 *
 * @param mixed chartData
 *
 * @return mixed
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const buildTopRulesBar = function (chartData) {
  const ctx = document.getElementById('semgrep-dash-top-rules');
  if (!ctx || !chartData || !Array.isArray(chartData.labels) || chartData.labels.length === 0) { return; }

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: chartData.labels,
      datasets: [{
        label: 'Occurrences',
        data: chartData.counts || [],
        backgroundColor: '#00445b',
      }],
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        title: { display: true, text: 'Top règles les plus actives' },
        datalabels: { anchor: 'end', align: 'right', color: '#333' },
      },
      scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
    },
  });
};

document.addEventListener('DOMContentLoaded', () => {
  const el = document.getElementById('semgrep-chart-data');
  if (!el) { return; }

  let data;
  try {
    data = JSON.parse(el.textContent);
  } catch {
    showMessage('critical', 'Données du dashboard Semgrep illisibles.');
    return;
  }

  if (!data) { return; }

  if (data.severity) {
    buildSeverityPie(data.severity);
  }
  if (data.topRules) {
    buildTopRulesBar(data.topRules);
  }
});
