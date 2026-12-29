/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *
 *  Entry JS pour la page historique d'un projet Semgrep. Lit le dataset
 *  injecté dans <script type="application/json" id="semgrep-historique-data">
 *  et construit un line chart Chart.js (3 séries : Critical/Major/Minor).
 *
 *  Pattern aligné sur index-dependency-check-history.js.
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
Chart.register(...registerables);

const SEVERITY_COLORS = {
  critical: '#cc4b37',
  major:    '#f08a24',
  minor:    '#1779ba',
};

$(function () {
  $('#show-no-change').on('change', function () {
    this.form.submit();
  });

  const dataElement = document.getElementById('semgrep-historique-data');
  if (!dataElement) {
    return;
  }

  let data;
  try {
    data = JSON.parse(dataElement.textContent);
  } catch {
    showMessage('critical', 'Données de l\'historique Semgrep illisibles.');
    return;
  }

  const canvas = document.getElementById('semgrep-historique-chart');
  if (!canvas) {
    return;
  }

  // Tooltip enrichi : affiche la version du projet sous la date.
  const versions = Array.isArray(data.versions) ? data.versions : [];

  new Chart(canvas.getContext('2d'), {
    type: 'line',
    data: {
      labels: data.labels || [],
      datasets: [
        {
          label: 'Critical',
          data: data.critical || [],
          borderColor: SEVERITY_COLORS.critical,
          backgroundColor: SEVERITY_COLORS.critical,
          tension: 0.2,
        },
        {
          label: 'Major',
          data: data.major || [],
          borderColor: SEVERITY_COLORS.major,
          backgroundColor: SEVERITY_COLORS.major,
          tension: 0.2,
        },
        {
          label: 'Minor',
          data: data.minor || [],
          borderColor: SEVERITY_COLORS.minor,
          backgroundColor: SEVERITY_COLORS.minor,
          tension: 0.2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { position: 'top' },
        tooltip: {
          callbacks: {
            title: items => {
              if (!items.length) { return ''; }
              const idx = items[0].dataIndex;
              const date = items[0].label;
              const version = versions[idx] ? ` (v${versions[idx]})` : '';
              return `${date}${version}`;
            },
          },
        },
      },
      scales: {
        y: { beginAtZero: true, title: { display: true, text: 'Nb résultats' } },
        x: { title: { display: true, text: 'Date du rapport' } },
      },
    },
  });
});
