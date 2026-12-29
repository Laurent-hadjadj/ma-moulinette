/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *
 *  MODIF 2026-05-13 : entry JS pour la page KPIs / pilotage SLA.
 *  Lit le dataset injecté dans <script type="application/json" id="dc-kpi-data">
 *  et construit un line chart Chart.js tendance 90j (4 séries sévérité).
 *
 *  Pattern aligné sur index-dependency-check-history.js.
 *
 *  ---
 *  Vous pouvez obtenir une copie de la licence a l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

import 'foundation-sites/dist/css/foundation.min.css';
import 'motion-ui/dist/motion-ui.css';
import '../../../styles/common/common.css';
import '../../../styles/common/police.css';
import '../../../styles/mon-application/dependency-check.css';

import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';

import { Chart, registerables } from 'chart.js';
import { showMessage, prepareTechnicalDetails } from '../../common/messageHelper.js';
Chart.register(...registerables);

const SEVERITY_COLORS = {
  CRITICAL: '#cc4b37',
  HIGH:     '#f08a24',
  MEDIUM:   '#ffd200',
  LOW:      '#1779ba',
};

$(function () {
  const dataElement = document.getElementById('dc-kpi-data');
  if (!dataElement) {
    return;
  }

  let data;
  try {
    data = JSON.parse(dataElement.textContent);
  } catch (error) {
    const trace = prepareTechnicalDetails(error);
    const message = '[DC KPI] JSON parse error';
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_error', message);
    return;
  }

  const canvas = document.getElementById('dc-kpi-trend');
  if (!canvas) {
    return;
  }

  new Chart(canvas.getContext('2d'), {
    type: 'line',
    data: {
      labels: data.labels || [],
      datasets: [
        {
          label: 'CRITICAL',
          data: data.critical || [],
          borderColor: SEVERITY_COLORS.CRITICAL,
          backgroundColor: SEVERITY_COLORS.CRITICAL,
          tension: 0.2,
        },
        {
          label: 'HIGH',
          data: data.high || [],
          borderColor: SEVERITY_COLORS.HIGH,
          backgroundColor: SEVERITY_COLORS.HIGH,
          tension: 0.2,
        },
        {
          label: 'MEDIUM',
          data: data.medium || [],
          borderColor: SEVERITY_COLORS.MEDIUM,
          backgroundColor: SEVERITY_COLORS.MEDIUM,
          tension: 0.2,
        },
        {
          label: 'LOW',
          data: data.low || [],
          borderColor: SEVERITY_COLORS.LOW,
          backgroundColor: SEVERITY_COLORS.LOW,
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
      },
      scales: {
        y: { beginAtZero: true, title: { display: true, text: 'Nb CVE' } },
        x: { title: { display: true, text: 'Date' } },
      },
    },
  });

  /**
   * MODIF 2026-12-02 : répartition des socles par version (bar horizontal), sur le modèle de
   * buildPriorityBar() (index-dependency-check-executive.js) - une couleur par barre selon la
   * conformité RELEASE (cf. SocleVersionParser côté PHP).
   */
  const soclesCanvas = document.getElementById('dc-kpi-socles-bar');
  if (soclesCanvas && Array.isArray(data.socles_labels) && data.socles_labels.length > 0) {
    const colors = (data.socles_release_ok || []).map(ok => (ok ? '#00445b' : '#8b0000'));

    new Chart(soclesCanvas, {
      type: 'bar',
      data: {
        labels: data.socles_labels,
        datasets: [{
          label: 'Apps',
          data: data.socles_counts || [],
          backgroundColor: colors,
        }],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          title: { display: true, text: 'Répartition des socles par version' },
        },
        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });
  }
});
