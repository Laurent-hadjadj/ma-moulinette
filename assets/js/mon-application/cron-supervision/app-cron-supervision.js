/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

/** Import des dépendances */
import 'foundation-sites/dist/css/foundation.min.css';
import 'motion-ui/dist/motion-ui.css';
import '../../../styles/common/common.css';
import '../../../styles/common/police.css';
import '../../../styles/mon-application/cron-supervision.css';

/** Intégration de jquery */
import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';
import '../../auth/details.js';

/** La gestion des messages JS */
import { showMessage, hideMessage, prepareTechnicalDetails } from '../../common/messageHelper.js';

/** On importe les constantes */
import { content_type, http_400, http_401, http_403, http_404, http_500 } from '../../common/constante.js';

/* On importe les paramètres serveur. */
import { serveur } from '../../common/properties.js';

/**
 * [Description for escapeHtml]
 *
 * Fonction outil pour échapper une chaîne de caractère.
 *
 * @param mixed value
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const escapeHtml = function(value) {
  return String(value)
    .replaceAll("&", '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;');
}

/**
 * [Description for renderRow]
 *
 * Construit une ligne <tr> pour une commande.
 *
 * @param mixed commande
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const renderRow = function(commande) {
  const dotClass = commande.statut === 'vert' ? 'status-dot-collected' : 'status-dot-not-collected';
  const checked = commande.actif ? 'checked' : '';

  return `
    <tr data-command="${escapeHtml(commande.command)}">
      <td><code>${escapeHtml(commande.command)}</code></td>
      <td>${escapeHtml(commande.planification)}</td>
      <td>${escapeHtml(commande.derniere_execution)}</td>
      <td><span class="status-dot ${dotClass}" aria-hidden="true"></span>
          <span class="show-for-sr">${commande.statut === 'vert' ? 'à jour' : 'en retard ou jamais exécutée'}</span></td>
      <td>
        <div class="switch small">
          <input class="switch-input js-cron-supervision-switch" id="js-switch-${escapeHtml(commande.command)}"
                type="checkbox" ${checked}>
          <label class="switch-paddle" for="js-switch-${escapeHtml(commande.command)}">
            <span class="show-for-sr">Actif ?</span>
            <span class="switch-active" aria-hidden="true">Oui</span>
            <span class="switch-inactive" aria-hidden="true">Non</span>
          </label>
        </div>
      </td>
    </tr>
  `;
}

/**
 * [Description for chargerListe]
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const chargerListe = async function() {
  const options = {
    url: `${serveur()}/api/secure/admin/supervision-cron/list`,
    type: 'GET',
    dataType: 'json',
    headers: { 'X-Internal-Front': 'front-app' },
  };

  try {
    const t = await $.ajax(options);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500];
    if (errorCodes.includes(t.code)) {
      showMessage(t.type, t.message);
      return;
    }
    const rows = t.commandes.map(commande => renderRow(commande)).join('');
    $('#js-cron-supervision-tbody').html(rows);
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors du chargement de la liste (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
  }
}

/**
 * [Description for basculerCommande]
 *
 * Active ou désactive une commande
 *
 * @param mixed command
 * @param mixed actif
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const basculerCommande = async function(command, actif) {
  const data = { command, actif };
  const options = {
    url: `${serveur()}/api/secure/admin/supervision-cron/toggle`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: { 'X-Internal-Front': 'front-app' },
  };

  try {
    const t = await $.ajax(options);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500];
    if (errorCodes.includes(t.code)) {
      showMessage(t.type, t.message);
      return;
    }
    showMessage('success', actif ? 'Commande réactivée.' : 'Commande désactivée.');
    setTimeout(() => { hideMessage(); }, 5000);
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors de la bascule (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
  }
}

$(document).on('click', '.js-cron-supervision-switch', function() {
  const commandName = $(this).closest('tr').data('command');
  const actif = $(this).is(':checked');
  void basculerCommande(commandName, actif);
});

await chargerListe();
