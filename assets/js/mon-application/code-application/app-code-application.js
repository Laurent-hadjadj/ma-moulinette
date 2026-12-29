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
import 'datatables.net-zf/css/dataTables.foundation.min.css';
import '../../../styles/common/common.css';
import '../../../styles/common/police.css';
import '../../../styles/mon-application/code-application.css';

/** Intégration de jquery */
import $ from 'jquery';
window.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';
import '../../auth/details.js';

/** Gestion des modales zurb foundation compatible WCAG */
import { modalSafe } from '../../common/safeModal.js';

import DataTable from 'datatables.net-zf'; //NOSONAR

/** La gestion des messages JS */
import { showMessage, hideMessage, prepareTechnicalDetails } from '../../common/messageHelper.js';

/** On importe les constantes */
import { content_type, http_400, http_401, http_403, http_404, http_500 } from '../../common/constante.js';

/* On importe les paramètres serveur. */
import { serveur } from '../../common/properties.js';

const SELECTEUR_CODE_APPLICATION_MODAL_SAISIE = '#code-application-modal-saisie';

const DT_LANG_FR = {
  emptyTable: "Aucune donnée disponible",
  processing:     'Traitement...',
  search:         'Rechercher :',
  lengthMenu:     'Afficher _MENU_ projets',
  info:           '_START_ à _END_ sur _TOTAL_ projets',
  infoEmpty:      'Aucun projet',
  infoFiltered:   '(filtré depuis _MAX_ projets)',
  zeroRecords:    'Aucun projet ne correspond au filtre',
  paginate: {
    first:    '«',
    previous: '‹',
    next:     '›',
    last:     '»',
  },
};

/** Instance DataTables, (ré)initialisée à chaque rechargement de la liste. */
let dataTable = null;

/** Clé Maven du projet actuellement ouvert dans la modale. */
let pendingMavenKey = null;

/**
 * [Description for escapeHtml]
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
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

/**
 * [Description for sanitizeTagApercu]
 *
 * Reproduit côté client la transformation appliquée par
 * UpdateSonarqubeTagsCommand::sanitizeTag() côté serveur : minuscules, puis
 * tout caractère hors a-z0-9 remplacé par un tiret. Permet de prévisualiser
 * la valeur telle qu'elle sera réellement poussée sur SonarQube.
 *
 * @param string value
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const sanitizeTagApercu = function(value) {
  const trimmed = value.trim();
  if (trimmed === '') { return '—'; }
  return trimmed.toLowerCase().replace(/[^a-z0-9]/g, '-');
}

/**
 * [Description for splitMavenKey]
 *
 * @param string mavenKey
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const splitMavenKey = function(mavenKey) {
  const index = mavenKey.indexOf(':');
  if (index === -1) { return [mavenKey, '']; }
  return [mavenKey.slice(0, index), mavenKey.slice(index + 1)];
}

/**
 * [Description for renderRow]
 *
 * Construit une ligne <tr> pour un projet.
 *
 * @param mixed projet
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const renderRow = function(projet) {
  const [groupId, artifactId] = splitMavenKey(projet.maven_key);
  const tagPrincipal = Array.isArray(projet.tags) && projet.tags.length > 0 ? projet.tags[0] : '—';
  const codeApp = projet.code_app ?? '';
  const codeAppAffiche = codeApp !== ''
    ? escapeHtml(codeApp)
    : '<span class="code-application-code-vide">—</span>';

  return `
    <tr data-maven-key="${escapeHtml(projet.maven_key)}" data-name="${escapeHtml(projet.name)}"
        data-code-app="${escapeHtml(codeApp)}">
      <td class="code-application-col-maven">
        <span class="code-application-maven-group">${escapeHtml(groupId)}</span>
        <span class="code-application-maven-artifact">${escapeHtml(artifactId)}</span>
      </td>
      <td class="code-application-col-projet">${escapeHtml(projet.name)}</td>
      <td class="code-application-col-tag">${escapeHtml(tagPrincipal)}</td>
      <td class="code-application-col-code">${codeAppAffiche}</td>
      <td class="code-application-col-actions">
        <button type="button" class="button tiny hollow open-sans focus-dark-light js-bouton-modifier-code-application"
          aria-label="Modifier le code applicatif de ${escapeHtml(projet.name)}">
          <span aria-hidden="true">✏️</span> Modifier
        </button>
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
    url: `${serveur()}/api/secure/admin/codes-applicatifs/list`,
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

    if (dataTable !== null) {
      dataTable.destroy();
      dataTable = null;
    }

    const rows = t.projets.map((projet) => renderRow(projet)).join('');
    $('#js-code-application-tbody').html(rows || '<tr><td colspan="5">Aucun projet.</td></tr>');

    dataTable = new DataTable('#code-application-table', {
      /**
       * Pas de 'f' (recherche globale native) : un mot comme "mou" matche aussi
       * bien le tag "ma-moulinette" que le projet "mon-moulin" (sous-chaîne) -
       * le filtre doit rester scopé à une colonne précise
       * (#code-application-filtre-projet/-tag ci-dessous), jamais une recherche
       * globale sur toutes les colonnes à la fois. */
      dom: 'lrtip',
      paging: true,
      info: true,
      searching: true,
      ordering: true,
      autoWidth: false,
      pageLength: 5,
      lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, 'Tous']],
      order: [[1, 'asc']],
      columnDefs: [
        { orderable: false, targets: [4] },
      ],
      language: DT_LANG_FR,
    });

    /* Réapplique les filtres par colonne déjà saisis (ex. après l'enregistrement
     d'un code, la liste est rechargée et une nouvelle instance DataTables est créée). */
    const filtreProjet = $('#code-application-filtre-projet').val();
    const filtreTag = $('#code-application-filtre-tag').val();
    if (filtreProjet) { dataTable.column(1).search(filtreProjet); }
    if (filtreTag) { dataTable.column(2).search(filtreTag); }
    if (filtreProjet || filtreTag) { dataTable.draw(); }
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
 * [Description for enregistrerCode]
 *
 * @param mixed mavenKey
 * @param mixed codeApp
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const enregistrerCode = async function(mavenKey, codeApp) {
  const token = $('#js-code-application-tbody').data('csrf-token');
  const data = { maven_key: mavenKey, code_app: codeApp, _token: token };
  const options = {
    url: `${serveur()}/api/secure/admin/codes-applicatifs/enregistrer`,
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
    if (t.type === 'warning') {
      showMessage('warning', t.message);
      return;
    }
    showMessage('success', 'Code applicatif enregistré.');
    setTimeout(() => { hideMessage(); }, 5000);
    await chargerListe();
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors de l'enregistrement (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
  }
}

/**
 * [Description for ouvrirModale]
 *
 * @param mixed mavenKey
 * @param mixed name
 * @param mixed codeApp
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const ouvrirModale = function(mavenKey, name, codeApp) {
  pendingMavenKey = mavenKey;
  $('#code-application-modal-cible').text(`${name} (${mavenKey})`);
  $('#code-application-modal-actuel').text(codeApp !== '' ? codeApp : '—');
  $(SELECTEUR_CODE_APPLICATION_MODAL_SAISIE).val(codeApp);
  $('#code-application-modal-apercu').text(sanitizeTagApercu(codeApp));
  $('#code-application-modal-erreur').addClass('hide');
  modalSafe.open('#modal-code-application');
}

const fermerModale = function() {
  pendingMavenKey = null;
  modalSafe.close('#modal-code-application');
}

$(document).on('click', '.js-bouton-modifier-code-application', function() {
  const row = $(this).closest('tr');
  ouvrirModale(row.data('maven-key'), row.data('name'), String(row.data('code-app') ?? ''));
});

/* Filtre par colonne : Projet (1) et Tag (2) uniquement - jamais de recherche
   globale (cf. commentaire dans chargerListe() sur les faux positifs "mou" ⊂ "ma-moulinette"). */
$('#code-application-filtre-projet').on('input', function() {
  if (dataTable !== null) { dataTable.column(1).search(this.value).draw(); }
});

$('#code-application-filtre-tag').on('input', function() {
  if (dataTable !== null) { dataTable.column(2).search(this.value).draw(); }
});

/* Filtre en direct des caractères non autorisés + aperçu de la valeur telle que sanitizeTag() la poussera. */
$(SELECTEUR_CODE_APPLICATION_MODAL_SAISIE).on('input', function() {
  const filtre = $(this).val().replace(/[^a-zA-Z \-]/g, '');
  if (filtre !== $(this).val()) { $(this).val(filtre); }
  $('#code-application-modal-apercu').text(sanitizeTagApercu(filtre));
});

$('#bouton-annuler-code-application').on('click', () => { fermerModale(); });

$('#bouton-confirmer-code-application').on('click', () => {
  const valeur = $(SELECTEUR_CODE_APPLICATION_MODAL_SAISIE).val().trim();
  if (valeur !== '' && !/^[a-zA-Z \-]{1,12}$/.test(valeur)) {
    $('#code-application-modal-erreur').removeClass('hide');
    return;
  }
  const mavenKey = pendingMavenKey;
  fermerModale();
  void enregistrerCode(mavenKey, valeur);
});

await chargerListe();
