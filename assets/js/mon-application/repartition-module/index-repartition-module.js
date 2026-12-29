/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2024.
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
import '../../../styles/mon-application/repartition-module.css';

/** Intégration de jquery */
import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';
import '../../common/foundation.js';
import '../../auth/details.js';

/** On importe les paramètres serveur */
import {serveur} from '../../common/properties.js';

import { showMessage,  hideMessage, prepareTechnicalDetails } from '../../common/messageHelper.js';

/** On importe les constantes */
import { dateOptions, content_type, cent, mille, http_200, http_201, http_202, http_404, http_500} from '../../common/constante.js';

const CLASSE_TEXTE_ROUGE = 'texte-rouge';
const CLASSE_TEXTE_VERT = 'texte-vert';
const STORAGE_ERREUR_ANALYSE_REPARTITION = 'ma_moulinette_erreur-analyse-repartition';
const STORAGE_ERREUR_HISTORIQUE_REPARTITION = 'ma_moulinette_erreur-historique-repartition';
const SELECTEUR_ANALYSE_ANIMATION = '#analyse-animation';
const STORAGE_ERREUR_COLLECT_REPARTITION = 'ma_moulinette_erreur-collect-repartition';
const CLASSE_DISABLED_WRAPPER = 'disabled-wrapper';
const CLASSE_DISABLED_BOUTON_CLICKED_TRUE = 'disabled-bouton clicked-true';
const ATTRIBUT_ARIA_DISABLED = 'aria-disabled';
const ATTRIBUT_ARIA_LABEL = 'aria-label';
const MESSAGE_COLLECTE_INDISPONIBLE = "Collecte indisponible pour le moment.";
const MESSAGE_ERREUR_RECUPERATION_CATEGORIE = "Impossible de récupérer les informations concernant cette catégorie.";
const CLASSE_CLICKED_TRUE = 'clicked-true';
const CLASSE_CLICKED_FALSE = 'clicked-false';
const CLASSE_CLICKED_TRUE_DISABLED_BOUTON = 'clicked-true disabled-bouton';
const ATTRIBUTS_ARIA_DISABLED_TABINDEX = 'aria-disabled tabindex';

/** On récupère la clé maven de la clé de l'application. */
const maven_key = $('#titre-repartition').data('application');
const setup = $('#js-setup').text().trim();

/** En tête des tableaux d'analyse */
const tabCategory =
  `<tr>
    <th scope="col"></th>
    <th scope="col" class="text-center"><strong>Application Présentation</strong></th>
    <th scope="col" class="text-center"><strong>Application Métier</strong></th>
    <th scope="col" class="text-center"><strong>Autre</strong></th>
    <th scope="col" class="text-center"><strong>Inconnue</strong></th>
    <th scope="col" class="text-center tool-tip-repartition"><strong>IdC</strong><span class="tool-tip-text-repartition">Indice de Confiance</span></th>
  </tr>`;

const tabGlobal =
  `<tr>
    <th scope="col" class="text-center"><strong>Application Présentation</strong></th>
    <th scope="col" class="text-center"><strong>Application Métier</strong></th>
    <th scope="col" class="text-center"><strong>Autre</strong></th>
    <th scope="col" class="text-center"><strong>Inconnue</strong></th>
  </tr>`;

  // 📌 Récupération des données du DOM
  const elements = {
      BUG: {
          BLOCKER: document.getElementById('bug-bloquant'),
          CRITICAL: document.getElementById('bug-critique'),
          INFO: document.getElementById('bug-info'),
          MAJOR: document.getElementById('bug-majeur'),
          MINOR: document.getElementById('bug-mineur')
      },
      VULNERABILITY: {
          BLOCKER: document.getElementById('vulnerability-bloquant'),
          CRITICAL: document.getElementById('vulnerability-critique'),
          INFO: document.getElementById('vulnerability-info'),
          MAJOR: document.getElementById('vulnerability-majeur'),
          MINOR: document.getElementById('vulnerability-mineur')
      },
      CODE_SMELL: {
          BLOCKER: document.getElementById('code-smell-bloquant'),
          CRITICAL: document.getElementById('code-smell-critique'),
          INFO: document.getElementById('code-smell-info'),
          MAJOR: document.getElementById('code-smell-majeur'),
          MINOR: document.getElementById('code-smell-mineur')
      }
  };

  const severities = [
    { css: CLASSE_TEXTE_ROUGE, severity: 'blocker' },
    { css: CLASSE_TEXTE_ROUGE, severity: 'critical' },
    { css: 'texte-orange', severity: 'major' },
    { css: CLASSE_TEXTE_VERT, severity: 'minor' },
    { css: 'texte-bleu', severity: 'info' }
  ];

/** On initialise le tableau de résultats pour l'analyse */
/** category, severity, frontend, backend, autre, inconnu, idc */
let analyseCollecteRepartition = [];

/** On initialise le control des erreurs à l'ouverture de la page  */
sessionStorage.setItem('ma_moulinette_erreur-collecte-repartition', 'false');
sessionStorage.setItem(STORAGE_ERREUR_ANALYSE_REPARTITION, 'false');
sessionStorage.setItem(STORAGE_ERREUR_HISTORIQUE_REPARTITION, 'false');

/**
 * [Description for buildTabHistorique]
 *
 * @param mixed css
 * @param mixed severity
 * @param mixed frontend
 * @param mixed backend
 * @param mixed autre
 * @param mixed inconnu
 * @param mixed alertClass
 * @param mixed idc
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const buildTabHistorique = function(css, severity, frontend, backend, autre, inconnu, calculIdc) {
    let idc = '---';
    if (calculIdc !== 0) {
        idc = new Intl.NumberFormat('fr-FR', { style: 'percent' }).format(calculIdc);
    }
    const alertClass = (calculIdc * cent !== 100 && idc.trim() !== '---') ? CLASSE_TEXTE_ROUGE : CLASSE_TEXTE_VERT;

    return `
    <tr>
        <td class="${css}"><strong>${severity}</strong></td>
        <td class="text-center">${frontend}</td>
        <td class="text-center">${backend}</td>
        <td class="text-center">${autre}</td>
        <td class="text-center">${inconnu}</td>
        <td class="text-center ${alertClass}">${idc}</td>
    </tr>`;
}

/**
 * [Description for generateTableRow]
 *
 * MODIF 2026-07-28 : cette fonction n'est utilisée que par historique()
 * (affichage d'une analyse déjà complète, control='complet (100%)'). L'IdC
 * (Indice de Confiance) y était jusqu'ici calculé en divisant le total
 * historisé par les compteurs *live* du DOM (`elements[...].dataset`, figés
 * au chargement de la page, donc reflétant SonarQube à l'instant présent —
 * pas au moment de l'analyse historisée) : les deux instantanés n'ont
 * aucune raison de correspondre, ce qui produisait un IdC incohérent
 * (données réelles trouvées incohérentes en usage réel). Une analyse déjà
 * marquée complète n'a pas besoin d'IdC recalculé : `buildTabHistorique()`
 * affiche déjà "---" quand `calculIdc` vaut 0.
 *
 * @param mixed css
 * @param mixed category
 * @param mixed severity
 * @param mixed data
 *
 * @return string
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const generateTableRow = (css, category, severity, data) => {
    return buildTabHistorique(css, severity.toUpperCase(), data[`frontend_${category}_${severity}`],
                              data[`backend_${category}_${severity}`], data[`autre_${category}_${severity}`],
                              data[`inconnu_${category}_${severity}`], 0);
}

/**
 * analyse
 * On lance le service d'analyse des données pour le projet
 *
 * @param string mavenKey
 * @param string category
 * @param string severity
 * @param string  css
 * @param string  setupValue
 *
 * @returns void
 *
 * @author Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const analyse = async function (mavenKey, category, severity, css, setupValue) {
  /**
   * 🏁 Animation de démarrage et de fin
   */
  const startAnalyse = () => {
    $(SELECTEUR_ANALYSE_ANIMATION).addClass('sp-volume');
  };

  const stopAnalyse = () => {
    $(SELECTEUR_ANALYSE_ANIMATION).removeClass('sp-volume');
  };

  // 📌 Configuration AJAX
  const data = { maven_key: mavenKey, category, severity, setup: setupValue };

  const options = {
      url: `${serveur()}/api/secure/repartition/analyse`,
      type: 'PUT',
      dataType: 'json',
      data: JSON.stringify(data),
      contentType: content_type,
      headers: {
                  'X-API-Custom-403': 'true',
                  'X-Internal-Front': 'front-app'
      },
      beforeSend: () => setTimeout(() => startAnalyse(), 1),
      complete: () => setTimeout(() => stopAnalyse(), 1)
  };

  // 🕵️‍♂️ Appel AJAX
  const t = await $.ajax(options);

  // 📌 Vérification des erreurs
  if ((t.code ? t.code : null) !== http_200 &&
      (t.code ? t.code : null) !== http_202 &&
      (t.code ? t.code : null) !== http_404){
        const hasTrace = !!t.trace;
        const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
        showMessage(t.type, t.message, trace);
        sessionStorage.setItem(STORAGE_ERREUR_ANALYSE_REPARTITION, 'true');
        return http_500;
  }

   /** On a pas de données pour ce setup, il faut lancer une collecte */
  if (t.code === http_404){
    const message = "[Répartition-Analyse] Il n'y a pas de données disponibles pour ce setup. Vous devez lancer une collecte avant de lancer une analyse (Erreur 404).";
    showMessage('warning', message);
    return Number(t.code);
  }

  /** On lance l'analyse */
  if (t.code === http_202 && t.category === 'CHECK'){
    return Number(t.code);
  }

  /** On calcule le total des anomalies analysé ? */
  const nombreTotalModule = Number(t.total);
  let idc = '---', calculIdc = 0, lowerCategory, capitalizeCategory;

  // 📌 Vérification de l'indice de confiance (idc)
  if (elements[category][severity]) {
      const element = elements[category][severity];
      const lowerSeverity = severity.toLowerCase();
      const capitalizeSeverity = lowerSeverity.charAt(0).toUpperCase() + lowerSeverity.slice(1);

      if (category !== 'CODE_SMELL'){
        lowerCategory = category.toLowerCase();
        capitalizeCategory = lowerCategory.charAt(0).toUpperCase() + lowerCategory.slice(1);
      } else {
        capitalizeCategory = 'CodeSmell';
      }

      if (element.dataset[`nombre${capitalizeCategory}${capitalizeSeverity}`] !== '0') {
          calculIdc = Number(nombreTotalModule) / Number(element.dataset[`nombre${capitalizeCategory}${capitalizeSeverity}`]);
          idc = new Intl.NumberFormat('fr-FR', { style: 'percent' }).format(calculIdc);
      }
      const alertClass = (calculIdc * cent !== 100 && idc.trim() !== '---') ? CLASSE_TEXTE_ROUGE : CLASSE_TEXTE_VERT;

      let tableId;

      if (category === 'BUG') {
          tableId = 'mon-bo-tableau-1';
      } else if (category === 'VULNERABILITY') {
          tableId = 'mon-bo-tableau-2';
      } else {
          tableId = 'mon-bo-tableau-3';
      }

      // 📌 Construction du tableau dynamique
      const row = `
        <tr>
            <td class="${css}"><strong>${severity}</strong></td>
            <td class="text-center">${t.frontend}</td>
            <td class="text-center">${t.backend}</td>
            <td class="text-center">${t.autre}</td>
            <td class="text-center">${t.inconnu}</td>
            <td class="text-center ${alertClass}">${idc}</td>
        </tr>`;
      $(`#${tableId}`).append(row);

      /** On enregistre les informations dans le tableau de résultat.*/
      /** category, severity, frontend, backend, autre, inconnu, inconnu */
      analyseCollecteRepartition.push([category, severity, t.frontend, t.backend, t.autre, t.inconnu]);
  }
  return Number(t.code);
};

/**
 * analyse
 * On lance le service d'analyse des données pour le projet
 *
 * @param string mavenKey
 * @param string category
 * @param string severity
 * @param string  css
 * @param string  setup
 *
 * @returns void
 *
 * @author Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const historique = async function (mavenKey) {
  /**
   * 🏁 Animation de démarrage et de fin
   */
  const startHistorique = () => {
    $(SELECTEUR_ANALYSE_ANIMATION).addClass('sp-volume');
  };

  const stopHistorique = () => {
    $(SELECTEUR_ANALYSE_ANIMATION).removeClass('sp-volume');
  };

  // 📌 Configuration AJAX
  const data = { maven_key: mavenKey };

  const options = {
      url: `${serveur()}/api/secure/repartition/historique`,
      type: 'PUT',
      dataType: 'json',
      data: JSON.stringify(data),
      contentType: content_type,
      headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
      beforeSend: () => setTimeout(() => startHistorique(), 1),
      complete: () => setTimeout(() => stopHistorique(), 1)
  };

  // 🕵️‍♂️ Appel AJAX
  const t = await $.ajax(options);

  // 📌 Vérification des erreurs
  if ((t.code ? t.code : null) !== http_200 && (t.code ? t.code : null) !== http_201){
        const hasTrace = !!t.trace;
        const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
        showMessage(t.type, t.message, trace);
        /* MODIF 29/10/2026 : BUG CORRIGÉ — le verrou de session
         * se posait aussi sur un 404 "pas encore de données historisées", un état normal et * récupérable. Une fois posé, le clic suivant sur « Historique » ne rappelait plus
        * jamais l'API : il affichait le message générique « Erreur 500 » indéfiniment, même * après une Collecte Analyse + Enregistrement réussis entre-temps — seul un
        * rechargement de page en sortait. Seule une vraie erreur serveur verrouille désormais. */
        if ((t.code ? t.code : null) !== http_404) {
          sessionStorage.setItem(STORAGE_ERREUR_HISTORIQUE_REPARTITION, 'true');
        }
        return Number(t.code);
  }

  if ((t.code ? t.code : null) === http_201){
        const hasTrace = !!t.trace;
        const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
        showMessage(t.type, t.message, trace);
        sessionStorage.setItem(STORAGE_ERREUR_HISTORIQUE_REPARTITION, 'false');
  }

  /** On affiche les données historisées */
  $('#js-analyse-mode').html(t.mode);
  $('#js-analyse-setup').html(t.data.setup);
  $('#js-analyse-date').html(new Intl.DateTimeFormat('default', dateOptions).format(new Date(t.date_enregistrement)));

  $('#tableau-0').removeClass('hide');
  $('#mon-bo-tableau-thead-0').html(tabGlobal);
  // 📌 Construction du tableau dynamique
  const row = `
  <tr>
    <td class="text-center stat-mini color-noir">${new Intl.NumberFormat('fr-FR', { style: 'decimal' }).format(t.data.frontend)}</td>
    <td class="text-center stat-mini color-noir">${new Intl.NumberFormat('fr-FR', { style: 'decimal' }).format(t.data.backend)}</td>
    <td class="text-center stat-mini color-noir">${new Intl.NumberFormat('fr-FR', { style: 'decimal' }).format(t.data.autre)}</td>
    <td class="text-center stat-mini color-noir">${new Intl.NumberFormat('fr-FR', { style: 'decimal' }).format(t.data.inconnu)}</td>
  </tr>`;

  $(`#mon-bo-tableau-0`).html('');
  $(`#mon-bo-tableau-0`).append(row);

  let r;

  /** On affiche le tableau */
  $('#tableau-1').removeClass('hide');
  $('#mon-bo-tableau-thead-1').html(tabCategory);
  $(`#mon-bo-tableau-1`).html('');

  r = '';
  severities.forEach(sev => {
    r += generateTableRow(sev.css, 'bug', sev.severity, t.data);
  });
  $(`#mon-bo-tableau-1`).html(r);

  /** VULNERABILITY */
  $('#tableau-2').removeClass('hide');
  $('#mon-bo-tableau-thead-2').html(tabCategory);
  $(`#mon-bo-tableau-2`).html('');

  r = '';
  severities.forEach(sev => {
    r += generateTableRow(sev.css, 'vulnerability', sev.severity, t.data);
  });
  $(`#mon-bo-tableau-2`).html(r);

  /** CODE_SMELL */
  $('#tableau-3').removeClass('hide');
  $('#mon-bo-tableau-thead-3').html(tabCategory);
  $('#mon-bo-tableau-3').html('');

  r = '';
  severities.forEach(sev => {
    r += generateTableRow(sev.css, 'code_smell', sev.severity, t.data);
  });
  $(`#mon-bo-tableau-3`).html(r);

  return Number(http_201);
};

/**
 * [Description for collecte]
 * On lance la collecte et on affiche la répartition
 *
 * @param string maven_key
 * @param string category
 * @param string severity
 * @param integer counter
 * @param integer timer
 *
 * @returns void
 *
 * @author Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const collecte = async function (mavenKey, category, severity, counter, timer) {
  // Vérification immédiate pour éviter les traitements inutiles
  if (mavenKey === 'NaN' || category === 'NaN') {
      showMessage('warning', "Les paramètres pour récupérer les données sont incorrects (Erreur 400).");
      return 99;
  }

  const $collecteAnimation1 = $('#collecte-animation1');

  // Mapping pour simplifier la conversion de `category` en `categoryTime`
  const categoryMap = {
      'BUG': 'bug',
      'VULNERABILITY': 'vulnerability',
      'CODE_SMELL': 'code-smell'
  };
  const categoryTime = categoryMap[category] || 'unknown';

  // Récupération de l'élément du DOM pour éviter des accès répétés
  const categoryTimeLower = categoryTime.toLowerCase();
  const timerElement = document.getElementById(`js-${categoryTimeLower}-time`);

  // Fonction pour mettre à jour le timer
  const changeTimer = seconds => {
      const minute = Math.floor(seconds / 60);
      const restSeconds = seconds % 60;
      $(`#js-${categoryTimeLower}-time`).html(`${minute}.${restSeconds}`);
  };

  // Configuration de la requête AJAX
  sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, 'false');
  const data = JSON.stringify({ maven_key: mavenKey, category, severity, setup });

  const options = {
      url: `${serveur()}/api/secure/repartition/collecte`,
      type: 'PUT',
      dataType: 'json',
      data: data,
      contentType: content_type,
      headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
      beforeSend: function () {
          setTimeout(() => {
              $collecteAnimation1.addClass('sp-volume');
          }, mille);
      },
      complete: function () {
          setTimeout(() => {
              $collecteAnimation1.removeClass('sp-volume');
              changeTimer(timer);
          }, mille);
      }
  };

  // Exécution de la requête AJAX
  try {
      const response = await $.ajax(options);

      if (response.code === http_201){
        showMessage(response.type, response.message);
        $collecteAnimation1.removeClass('sp-volume');
        setTimeout(() => { hideMessage() }, 3000);
        return 99;
      }

      if ((response.code ? response.code : null) !== http_200){
        // 📌 Vérification des erreurs
        const hasTrace = !!response.trace;
        const trace = hasTrace ? prepareTechnicalDetails(response.trace) : null;
        showMessage(response.type, response.message, trace);
        sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, 'true')
        $collecteAnimation1.removeClass('sp-volume');
        return 99;
      }

      // Mise à jour du nombre d'anomalies
      $('#nombre-anomalie').html(new Intl.NumberFormat('fr-FR', { style: 'decimal' }).format(counter));
      // Mise à jour du timer dataset
      timerElement.dataset.timer = response.temps;
  } catch(error) {
      sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, 'true');
      $collecteAnimation1.removeClass('sp-volume');
      const message = `Une erreur inconnue s'est produite (Erreur 500).`;
      const techDetails = prepareTechnicalDetails(error);
      showMessage('critical', message, techDetails);
      sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, `Erreur lors de la collecte [${category}, ${severity}] : ${error.message}`);
      return 99;
  }
  return 0;
};

/**
 * [Description for updateRepartition]
 * On finalise le processus d'analyse en mettant à jour la table repartition avec la répartition par module.
 *
 * @param int phase
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const updateRepartition = async function(){
    const data = { maven_key, setup, calcul: analyseCollecteRepartition };
    const options = {
      url: `${serveur()}/api/secure/repartition/analyse/mise-a-jour`,
      type: 'PUT',
      dataType: 'json',
      data: JSON.stringify(data),
      contentType: content_type,
      headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
    };

    // Exécution de la requête AJAX
    const t = await $.ajax(options);

    // 📌 Vérification des erreurs
    if ((t.code ? t.code : null) !== http_200){
        const hasTrace = !!t.trace;
        const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
        showMessage(t.type, t.message, trace);
      return 1;
    }
    return 0;
}

/********************    Évènement    ************************/

/********************************************************/
/********            Collecte : Bug              ********/
/********************************************************/
$('#bouton-collecte-bug').on('click', async () => {
  const $boutonCollecteBug = $('#bouton-collecte-bug');
  const $jsCollecteBug = $('#js-collecte-bug');

  /** On désactive le bouton */
  $jsCollecteBug.addClass(CLASSE_DISABLED_WRAPPER);
  $boutonCollecteBug.addClass(CLASSE_DISABLED_BOUTON_CLICKED_TRUE);
  $boutonCollecteBug.attr(ATTRIBUT_ARIA_DISABLED, 'true');
  $boutonCollecteBug.attr(ATTRIBUT_ARIA_LABEL, MESSAGE_COLLECTE_INDISPONIBLE);
  $boutonCollecteBug.attr('tabindex', '-1');

  /** On récupère le total et le setup */
  const total = Number(document.getElementById('nombre-bug').dataset.nombreBug);

  if (total === 0){
    showMessage('primary', "Il n'y a pas de données à collecter pour la catégorie <strong>Bug</strong>.");
    setTimeout(() => { hideMessage(); }, 3000);
    $jsCollecteBug.removeClass(CLASSE_DISABLED_WRAPPER);
    $boutonCollecteBug.removeClass('disabled-wrapper clicked-true');
    $boutonCollecteBug.attr(ATTRIBUT_ARIA_DISABLED, 'false');
    return;
  }

  // Récupération des valeurs depuis le DOM
  const severitiesBug = [
      { key: 'BLOCKER', value: Number(document.getElementById('bug-bloquant').dataset.nombreBugBlocker) },
      { key: 'CRITICAL', value: Number(document.getElementById('bug-critique').dataset.nombreBugCritical) },
      { key: 'MAJOR', value: Number(document.getElementById('bug-majeur').dataset.nombreBugMajor) },
      { key: 'MINOR', value: Number(document.getElementById('bug-mineur').dataset.nombreBugMinor) },
      { key: 'INFO', value: Number(document.getElementById('bug-info').dataset.nombreBugInfo) }
  ];

  if (Number.isNaN(severitiesBug[0]['value']) ||
      Number.isNaN(severitiesBug[1]['value']) ||
      Number.isNaN(severitiesBug[2]['value']) ||
      Number.isNaN(severitiesBug[3]['value']) ||
      Number.isNaN(severitiesBug[4]['value'])) {
        showMessage('error', MESSAGE_ERREUR_RECUPERATION_CATEGORIE);
        $boutonCollecteBug.removeClass(CLASSE_CLICKED_TRUE).addClass(CLASSE_CLICKED_FALSE);
      return;
    }

  // Initialisation du timer
  const timerElement = document.getElementById('js-bug-time');
  timerElement.dataset.timer = 0;

  let counter = 0, tempo = 0;

  // Parcours des niveaux de sévérité
  for (const severity of severitiesBug) {
    let statut = sessionStorage.getItem(STORAGE_ERREUR_COLLECT_REPARTITION);
    if (statut === 'true'){
      /**l'appel AJAX a planté on arrête */
      $boutonCollecteBug.removeClass(CLASSE_CLICKED_TRUE).addClass(CLASSE_CLICKED_FALSE);
      sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, 'false');
      return;
    }

    if (severity.value !== 0) {
      counter += severity.value;
      tempo += Number(timerElement.dataset.timer);
      // eslint-disable-next-line no-await-in-loop
      await collecte(maven_key, 'BUG', severity.key, counter, tempo);
    }
  }

  /** On réactive le bouton à la fin */
  setTimeout(function() {
        $boutonCollecteBug.removeClass(CLASSE_CLICKED_TRUE_DISABLED_BOUTON);
        $boutonCollecteBug.attr(ATTRIBUT_ARIA_LABEL, "Lance la collecte des anomalies SonarQube de type fiabilité.");
        $boutonCollecteBug.removeAttr(ATTRIBUTS_ARIA_DISABLED_TABINDEX);
        $('#etape-1').css('color', '#c45d4e');
  }, 3000);

});

/********************************************************/
/********        Collecte : Vulnerability       ********/
/********************************************************/
$('#bouton-collecte-vulnerability').on('click', async () => {
  const $boutonCollecteVulnerability = $('#bouton-collecte-vulnerability');
  const $jsCollecteVulnerability = $('#js-collecte-vulnerability');

  /** On désactive le bouton */
  $jsCollecteVulnerability.addClass(CLASSE_DISABLED_WRAPPER);
  $boutonCollecteVulnerability.addClass(CLASSE_DISABLED_BOUTON_CLICKED_TRUE);
  $boutonCollecteVulnerability.attr(ATTRIBUT_ARIA_DISABLED, 'true');
  $boutonCollecteVulnerability.attr(ATTRIBUT_ARIA_LABEL, MESSAGE_COLLECTE_INDISPONIBLE);
  $boutonCollecteVulnerability.attr('tabindex', '-1');

  const total = Number(document.getElementById('nombre-vulnerability').dataset.nombreVulnerability);

  if (total === 0){
    showMessage('primary', "Il n'y a pas de données à collecter pour la catégorie <strong>Vulnerability</strong>.");
    setTimeout(() => { hideMessage(); }, 3000);
    $jsCollecteVulnerability.removeClass(CLASSE_DISABLED_WRAPPER);
    $boutonCollecteVulnerability.removeClass(CLASSE_DISABLED_BOUTON_CLICKED_TRUE);
    $boutonCollecteVulnerability.attr(ATTRIBUT_ARIA_DISABLED, 'false');
    return;
  }

  /** On récupère les résultats bindés dans la page */
  const severitiesVulnerability = [
    { key: 'BLOCKER', value: Number(document.getElementById('vulnerability-bloquant').dataset.nombreVulnerabilityBlocker) },
    { key: 'CRITICAL', value: Number(document.getElementById('vulnerability-critique').dataset.nombreVulnerabilityCritical) },
    { key: 'MAJOR', value: Number(document.getElementById('vulnerability-majeur').dataset.nombreVulnerabilityMajor) },
    { key: 'MINOR', value: Number(document.getElementById('vulnerability-mineur').dataset.nombreVulnerabilityMinor) },
    { key: 'INFO', value: Number(document.getElementById('vulnerability-info').dataset.nombreVulnerabilityInfo) }
  ];

  if (Number.isNaN(severitiesVulnerability[0]['value']) ||
      Number.isNaN(severitiesVulnerability[1]['value']) ||
      Number.isNaN(severitiesVulnerability[2]['value']) ||
      Number.isNaN(severitiesVulnerability[3]['value']) ||
      Number.isNaN(severitiesVulnerability[4]['value'])) {
        showMessage('error', MESSAGE_ERREUR_RECUPERATION_CATEGORIE);
        $boutonCollecteVulnerability.removeClass(CLASSE_CLICKED_TRUE).addClass(CLASSE_CLICKED_FALSE);
      return;
    }

  const timerElement = document.getElementById('js-vulnerability-time');
  timerElement.dataset.timer = 0;

  let counter = 0, tempo = 0;

  // Parcours des niveaux de sévérité
  for (const severity of severitiesVulnerability) {
    let statut = sessionStorage.getItem(STORAGE_ERREUR_COLLECT_REPARTITION);
    if (statut === 'true'){
      /**l'appel AJAX a planté on arrête */
      $boutonCollecteVulnerability.removeClass(CLASSE_CLICKED_TRUE).addClass(CLASSE_CLICKED_FALSE);
      sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, 'false');
      return;
    }

    if (severity.value !== 0) {
        counter += severity.value;
        tempo += Number(timerElement.dataset.timer);
        // eslint-disable-next-line no-await-in-loop
        await collecte(maven_key, 'VULNERABILITY', severity.key, counter, tempo);
      }
    }

    /** On réactive le bouton à la fin */
    setTimeout(function() {
        $boutonCollecteVulnerability.removeClass(CLASSE_CLICKED_TRUE_DISABLED_BOUTON);
        $boutonCollecteVulnerability.attr(ATTRIBUT_ARIA_LABEL, "Lance la collecte des anomalies SonarQube de type vulnérabilité.");
        $boutonCollecteVulnerability.removeAttr(ATTRIBUTS_ARIA_DISABLED_TABINDEX);
      $('#etape-2').css('color', '#c45d4e');
    }, 3000);

});

/********************************************************/
/********        Collecte : Code Smell           ********/
/********************************************************/
/** On lance la collecte pour les CODE_SMELL */
$('#bouton-collecte-code-smell').on('click', async () => {
  const $boutonCollecteCodeSmell = $('#bouton-collecte-code-smell');
  const $jsCollecteCodeSmell = $('#js-collecte-code-smell');

  /** On désactive le bouton */
  $jsCollecteCodeSmell.addClass(CLASSE_DISABLED_WRAPPER);
  $boutonCollecteCodeSmell.addClass(CLASSE_DISABLED_BOUTON_CLICKED_TRUE);
  $boutonCollecteCodeSmell.attr(ATTRIBUT_ARIA_DISABLED, 'true');
  $boutonCollecteCodeSmell.attr(ATTRIBUT_ARIA_LABEL, MESSAGE_COLLECTE_INDISPONIBLE);
  $boutonCollecteCodeSmell.attr('tabindex', '-1');

  const total = Number(document.getElementById('nombre-code-smell').dataset.nombreCodeSmell);

  if (total === 0){
    showMessage('primary', "Il n'y a pas de données à collecter pour la catégorie <strong>Code_Smell</strong>.");
    setTimeout(() => { hideMessage(); }, 3000);
    $jsCollecteCodeSmell.removeClass(CLASSE_DISABLED_WRAPPER);
    $boutonCollecteCodeSmell.removeClass(CLASSE_DISABLED_BOUTON_CLICKED_TRUE);
    $boutonCollecteCodeSmell.attr(ATTRIBUT_ARIA_DISABLED, 'false');
    return;
  }

  /** On récupère les résultats bindés dans la page */
  const severitiesCodeSmell = [
    { key: 'BLOCKER', value: Number(document.getElementById('code-smell-bloquant').dataset.nombreCodeSmellBlocker) },
    { key: 'CRITICAL', value: Number(document.getElementById('code-smell-critique').dataset.nombreCodeSmellCritical) },
    { key: 'MAJOR', value: Number(document.getElementById('code-smell-majeur').dataset.nombreCodeSmellMajor) },
    { key: 'MINOR', value: Number(document.getElementById('code-smell-mineur').dataset.nombreCodeSmellMinor) },
    { key: 'INFO', value: Number(document.getElementById('code-smell-info').dataset.nombreCodeSmellInfo) }
  ];

  if (Number.isNaN(severitiesCodeSmell[0]['value']) ||
      Number.isNaN(severitiesCodeSmell[1]['value']) ||
      Number.isNaN(severitiesCodeSmell[2]['value']) ||
      Number.isNaN(severitiesCodeSmell[3]['value']) ||
      Number.isNaN(severitiesCodeSmell[4]['value'])) {
        showMessage('error', MESSAGE_ERREUR_RECUPERATION_CATEGORIE);
        $boutonCollecteCodeSmell.removeClass(CLASSE_CLICKED_TRUE).addClass(CLASSE_CLICKED_FALSE);
        return;
    }

  const timerElement = document.getElementById('js-code-smell-time');
  timerElement.dataset.timer = 0;

  let counter = 0, tempo = 0;

  // Parcours des niveaux de sévérité
  for (const severity of severitiesCodeSmell) {
    let statut = sessionStorage.getItem(STORAGE_ERREUR_COLLECT_REPARTITION);
    if (statut === 'true'){
      /**l'appel AJAX a planté on arrête */
      $boutonCollecteCodeSmell.removeClass(CLASSE_CLICKED_TRUE).addClass(CLASSE_CLICKED_FALSE);
      $boutonCollecteCodeSmell.attr(ATTRIBUT_ARIA_DISABLED, 'false');
      sessionStorage.setItem(STORAGE_ERREUR_COLLECT_REPARTITION, 'false');
      return;
    }

    if (severity.value !== 0) {
        // Mise à jour du cumul
        counter += severity.value;
        tempo += Number(timerElement.dataset.timer);
        // eslint-disable-next-line no-await-in-loop
        await collecte(maven_key, 'CODE_SMELL', severity.key, counter, tempo);
      }
    }
    /** On réactive le bouton à la fin */
    setTimeout(function() {
        $boutonCollecteCodeSmell.removeClass(CLASSE_CLICKED_TRUE_DISABLED_BOUTON);
        $boutonCollecteCodeSmell.attr(ATTRIBUT_ARIA_LABEL, "Lance la collecte des anomalies SonarQube de type maintenabilité.");
        $boutonCollecteCodeSmell.removeAttr(ATTRIBUTS_ARIA_DISABLED_TABINDEX);
      $('#etape-3').css('color', '#c45d4e');
    }, 3000);
});

/********************************************************/
/********                Analyse                 ********/
/********************************************************/
$('#bouton-analyse').on('click', async () =>{
  let control, phase = 0;

  control = sessionStorage.getItem(STORAGE_ERREUR_ANALYSE_REPARTITION);

  if (control === 'true') {
    showMessage('critical', 'Une erreur générale lors du calcul de la répartition a été rencontrée (Erreur 500).');
    return http_500;
  } else {
    sessionStorage.setItem(STORAGE_ERREUR_ANALYSE_REPARTITION, 'false');
  }

  /** On lance la fonction asynchrone d'analyse pour la category*/
  async function analyseCategory(category) {
    const a1 = await analyse(maven_key, category, 'BLOCKER', CLASSE_TEXTE_ROUGE, setup);
    const a2 = await analyse(maven_key, category, 'CRITICAL', CLASSE_TEXTE_ROUGE, setup);
    const a3 = await analyse(maven_key, category, 'MAJOR','texte-orange', setup);
    const a4 = await analyse(maven_key, category, 'MINOR', CLASSE_TEXTE_VERT, setup);
    const a5 = await analyse(maven_key, category, 'INFO', 'texte-bleu', setup);
    return [Number(a1), Number(a2), Number(a3), Number(a4), Number(a5)];
  }

  /** On vérifie so on a déjà une analyse complète pour ce projet  */
  const check = await analyse(maven_key, 'CHECK', 'INFO', CLASSE_TEXTE_VERT, setup);

  /** On lance l'analyse par catégorie et sévérité */
  if (check === http_202 ){
    control = sessionStorage.getItem(STORAGE_ERREUR_ANALYSE_REPARTITION);
    // On sort si on a une erreur
    if ( control === 'true') {
      sessionStorage.setItem(STORAGE_ERREUR_ANALYSE_REPARTITION, 'false');
      return http_500;
    }

    /** BUG */
    $('#mon-bo-tableau-1').html('');
    const r1 = await analyseCategory('BUG');
    if (r1.every(value => value === http_200)){
      $('#tableau-1').removeClass('hide');
      $('#mon-bo-tableau-thead-1').html(tabCategory);
      phase += 1;
    }

    /** VULNERABILITY */
    $('#mon-bo-tableau-2').html('');
    const r2 = await analyseCategory('VULNERABILITY');
    if (r2.every(value => value === http_200)) {
      $('#tableau-2').removeClass('hide');
      $('#mon-bo-tableau-thead-2').html(tabCategory);
      phase += 1;
    }

    /** CODE_SMELL */
    $('#mon-bo-tableau-3').html('');
    const r3 = await analyseCategory('CODE_SMELL');
    if ( r3.every(value => value === http_200)){
      $('#tableau-3').removeClass('hide');
      $('#mon-bo-tableau-thead-3').html(tabCategory);
      phase += 1;
    }
  }

  /** On met à jour */
  if (phase !== 0){
    void updateRepartition();
    showMessage('success', 'Mise à jour de la répartition des anomalies par module effectuée.');
    setTimeout(function() { hideMessage();  }, 5000);
  }

  /** On réinitialise le tableau */
  analyseCollecteRepartition = [];
  return http_200;
});

/********************************************************/
/********                Historique              ********/
/********************************************************/
$('#bouton-historique').on('click', async () =>{
  const control = sessionStorage.getItem(STORAGE_ERREUR_HISTORIQUE_REPARTITION);
  if (control === 'true'){
    showMessage('critical', 'Une erreur générale lors de la récupération des données historisées a été rencontrée (Erreur 500).');
    return;
  }

  const result = await historique(maven_key);
  if (result !== http_201){
    sessionStorage.setItem(STORAGE_ERREUR_HISTORIQUE_REPARTITION, 'true');
  } else {
    setTimeout( ()=>{ hideMessage(); }, 5000);
    sessionStorage.setItem(STORAGE_ERREUR_HISTORIQUE_REPARTITION, 'false');
  }
});
