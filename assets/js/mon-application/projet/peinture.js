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

// Intégration de jquery
import $ from 'jquery';

// On importe les paramètres serveur
import { serveur } from '../../common/properties.js';

import { showMessage, prepareTechnicalDetails } from '../../common/messageHelper.js';

/** On importe le fonction de journalisation */
import { log } from '../../common/log.js';

/** On importe les constantes */
import {
  content_type, dateOptions, http_400, http_401, http_403, http_404, http_500,
  http_503, http_504, cent, dixMille
} from '../../common/constante.js';

/** Helpers d'affichage null-safe (null/undefined/NaN -> "-") */
import { displayNumber, displayPercent, displayValue } from '../../common/displayHelper.js';

let token;
import("../../common/secrets.local.js").then(module => {
  token = module.token;
}).catch(error => {
  const trace = prepareTechnicalDetails(error);
  const message = "Le module n'a pas été chargé correctement (Erreur 500).";
  showMessage('critical', message, trace);
  sessionStorage.setItem('ma_moulinette_error', 'Error loading the module');
});

/** Littéraux réutilisés dans tout le fichier (SonarQube javascript:S1192) */
const SELECTOR_BOUTON_AFFICHE_RESULTAT = '.js-affiche-result';
const ATTR_ARIA_LABEL = 'aria-label';
const ATTR_ACTUATOR_JSON = 'data-actuator-json';
const CLASSE_NOTE_VERT1 = 'note-vert1';
const CLASSE_NOTE_VERT2 = 'note-vert2';
const CLASSE_NOTE_JAUNE = 'note-jaune';
const CLASSE_NOTE_ORANGE = 'note-orange';
const CLASSE_NOTE_ROUGE = 'note-rouge';
const SELECTOR_RATIO_DETTE_TECHNIQUE = '#js-ratio-dette-technique';
const SELECTOR_NOMBRE_MAUVAISE_PRATIQUE_REAL = '#js-nombre-mauvaise-pratique-real';
const LOCALE_FR = 'fr-FR';
const STYLE_DECIMAL = 'decimal';

/**
 * [Description for enableButtonAnalyse]
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
*/
const enableButtonAnalyse = function () {
  const $buttonAfficheResult = $(SELECTOR_BOUTON_AFFICHE_RESULTAT);

  // ✅ Réactivation propre du bouton
  $buttonAfficheResult.removeClass('clicked-true disabled-bouton');
  $buttonAfficheResult.attr(ATTR_ARIA_LABEL, "Afficher les résultats.");
  $buttonAfficheResult.removeAttr('aria-disabled tabindex');
}

/**
 * [Description for disableButtonAffiche]
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const disableButtonAffiche = function () {
  const $buttonAfficheResult = $(SELECTOR_BOUTON_AFFICHE_RESULTAT);

  /** Réinitialisation préalable de toutes les classes liées à l'état */
  $buttonAfficheResult.removeClass('clicked-false clicked-true');

  $buttonAfficheResult.addClass('disabled-bouton clicked-true');
  $buttonAfficheResult.attr('aria-disabled', 'true');
  $buttonAfficheResult.attr(ATTR_ARIA_LABEL, "Affiche des informations en cours.");
  $buttonAfficheResult.attr('tabindex', '-1');
}

/**
 * Réactive le bouton "Afficher le résultat" après une erreur de peinture.
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const errorButtonAffiche = function () {
  const $buttonAfficheResult = $(SELECTOR_BOUTON_AFFICHE_RESULTAT);

  $buttonAfficheResult.removeClass('clicked-true').addClass('clicked-false');
}

/**
 * [Description for extraireNomProjet]
 *
 * @param string maven_key
 *
 * @return string
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const extraireNomProjet = function (maven_key) {
  if (maven_key.includes(':')) {
    const parts = maven_key.split(':');
    return parts[1] || parts[0]; // fallback si rien après :
  }

  if (maven_key.includes('.')) {
    const parts = maven_key.split('.');
    return parts[parts.length - 1];
  }

  return maven_key;
}

/**
 * [Description for remplissage]
 * Fonction de remplissage des tableaux.
 *
 * @param string maven_key
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 */
export const remplissage = async function (maven_key) {
  const data = { maven_key };

  /** On bloque le bouton */
  disableButtonAffiche();

  /**
   * On récupère les informations sur les versions, et le dernier audit.
   */
  const optionsInfo = {
    url: `${serveur()}/api/secure/peinture/projet/version`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsInfo);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations de la version.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur les versions en échec.');
      }
      return 1;
    }

    /** On affiche les informations du projet */
    const nom = extraireNomProjet(maven_key);

    $('#js-nom-projet').html(nom);
    $('#js-key-analyse').html(t.analyse_key);
    $('#js-clef-projet').html(maven_key);
    $('#js-version-release').html(t.release);
    $('#js-version-snapshot').html(t.snapshot);
    $('#js-version-autre').html(t.autre);

    const version = document.getElementById('js-version-autre');
    version.dataset.label = JSON.stringify(t.label);
    version.dataset.dataset = JSON.stringify(t.dataset);
    $('#js-version').html(t.version);
    $('#js-date-version').html(new Intl.DateTimeFormat('default', dateOptions).format(new Date(t.date)));

    /** Historique */
    const t0 = document.getElementById('js-key-analyse');
    const t1 = document.getElementById('js-version-release');
    const t2 = document.getElementById('js-version-snapshot');
    const t4 = document.getElementById('js-date-version');
    t0.dataset.analyseKey = (t.analyse_key);
    t1.dataset.release = (t.release);
    t2.dataset.snapshot = (t.snapshot);
    version.dataset.autre = (t.autre);
    t4.dataset.dateVersion = (t.date);
    log(' - 🎨 [Peinture] Affichage des informations sur les versions.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les versions (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Informations.');
    log(' - 🔴 [Peinture] Affichage des informations sur les versions en échec.');
    return 1;
  }

  /***
   * On récupère les exclusions noSonar
   */
  const optionsNoSonar = {
    url: `${serveur()}/api/secure/peinture/projet/nosonar`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsNoSonar);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations noSonar.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations NoSonar en échec.');
      }
      return 1;
    }

    /**
     * MODIF 2026-05-06 : Le bloc info n'affiche plus que le Total agrégé. La repartition par
     * sous-category à étè déplacée dans la modale (#js-*-modale). Anciens selectors #suppress-warning,
     * #no-pmd, #check-style, #no-sonar, #no-sonar-python, #no-sonar-php retires. */
    $('#js-no-sonar-total').html(displayNumber(t.total));

    /**
     * MODIF 2026-05-15 : on stocke sur le dataset de #no-sonar-total (élément stable) les valeurs que
     * enregistrement.js lisait auparavant sur #suppress-warning et #no-sonar (ids retirés par MODIF
     * 2026-05-06). Pattern data-attribute → lecture propre côté enregistrement.js */
    const noSonarTotalEl = document.getElementById('js-no-sonar-total');
    if (noSonarTotalEl) {
      noSonarTotalEl.dataset.s1309 = String(t.suppress_warning ?? 0);
      noSonarTotalEl.dataset.nosonar = String(
        (Number(t.java_no_sonar ?? 0) || 0)
        + (Number(t.python_no_sonar ?? 0) || 0)
        + (Number(t.php_no_sonar ?? 0) || 0)
      );
      /**
       * MODIF 2026-05-15 : 5 sous-catégories supplémentaires nécessaires pour l'enregistrement
       * (colonnes historique.no_pmd, check_style, java_no_sonar, python_no_sonar, php_no_sonar).
       * Sans ces datasets, le payload JS ne les envoie pas et le controller persiste null. */
      noSonarTotalEl.dataset.noPmd = String(t.no_pmd ?? 0);
      noSonarTotalEl.dataset.checkStyle = String(t.check_style ?? 0);
      noSonarTotalEl.dataset.javaNoSonar = String(t.java_no_sonar ?? 0);
      noSonarTotalEl.dataset.pythonNoSonar = String(t.python_no_sonar ?? 0);
      noSonarTotalEl.dataset.phpNoSonar = String(t.php_no_sonar ?? 0);
    }

    /**
     * MODIF 2026-05-06 : remplissage modale Detail NoSonar (6 sous-categories + 10 premieres
     * occurrences fichier/ligne). */
    $('#js-suppress-warning-modale').html(displayNumber(t.suppress_warning));
    $('#js-no-pmd-modale').html(displayNumber(t.no_pmd));
    $('#js-check-style-modale').html(displayNumber(t.check_style));
    $('#js-no-sonar-java-modale').html(displayNumber(t.java_no_sonar));
    $('#js-no-sonar-python-modale').html(displayNumber(t.python_no_sonar));
    $('#js-no-sonar-php-modale').html(displayNumber(t.php_no_sonar));

    $('#tableau-liste-nosonar-detail').html('');
    const nsListe = (t.details && t.details.liste) ? t.details.liste : [];
    const nsMaxOccurrences = 10;
    const nsMaxLength = 80;
    let nsLimit = 0;
    for (let i = 0; i < nsListe.length && nsLimit < nsMaxOccurrences; i++) {
      const el = nsListe[i];
      const cutRule = (el.rule || '').split(':')[0] || el.rule || '';
      const cutComponentArray = (el.component || '').split(':');
      const cutComponent = (cutComponentArray.length === 1)
        ? cutComponentArray[0]
        : (cutComponentArray[2] || cutComponentArray[1] || cutComponentArray[0]);
      const truncatedLine = cutComponent.length > nsMaxLength
        ? '...' + cutComponent.substring(cutComponent.length - nsMaxLength)
        : cutComponent;
      const ligne = `<tr><td><strong>${el.rule || cutRule}</strong></td><td>${truncatedLine}</td><td class="text-center">${el.line ?? '–'}</td></tr>`;
      $('#tableau-liste-nosonar-detail').append(ligne);
      nsLimit++;
    }

    log(' - 🎨 [Peinture] Affichage des informations NoSonar.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations noSonar (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc NoSonar.');
    log(' - 🔴 [Peinture] Affichage des informations NoSonar en échec.');
    return 1;
  }

  /** On récupère les to.do tags */
  const optionsTodo = {
    url: `${serveur()}/api/secure/peinture/projet/todo`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsTodo);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations todo.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations ToDO en échec.');
      }
      return 1;
    }

    /**
     * On injecte dans la fenêtre modale les résultats
     * MODIF 2026-05-06 : ajout php / python / ruby. */
    $('#js-todo-liste').html(displayNumber(t.todo));
    $('#js-java').html(displayNumber(t.java));
    $('#js-javascript').html(displayNumber(t.javascript));
    $('#js-typescript').html(displayNumber(t.typescript));
    $('#js-php').html(displayNumber(t.php));
    $('#js-python').html(displayNumber(t.python));
    $('#js-ruby').html(displayNumber(t.ruby));
    $('#js-html').html(displayNumber(t.html));
    $('#js-xml').html(displayNumber(t.xml));

    /* On ajoute la liste détaillée des fichiers */
    let cutComponent;
    /** On efface le tableau */
    $('#tableau-liste-detail').html('');
    /** On affiche que les 10 premiers todo, fo pas déconner !!! */
    let limit = 0;
    let maxOccurrences = 10;
    let maxLength = 80;

    for (let i = 0; i < t.details.liste.length && limit < maxOccurrences; i++) {
      let element = t.details.liste[i];
      let cutRule = element.rule.split(':');
      let cutComponentArray = element.component.split(':');

      /** On raccourci la ligne à l’élément qui nous intéresse. */
      cutComponent = (cutComponentArray.length === 1) ? cutComponentArray[0] : (cutComponentArray[2] || cutComponentArray[1]);

      // Tronquer le début pour conserver les 30 derniers caractères
      let truncatedLine = cutComponent.length > maxLength ? '...' + cutComponent.substring(cutComponent.length - maxLength) : cutComponent;

      let l = `<tr><td><strong>${cutRule[0]}</strong></td><td>${truncatedLine}</td><td class="text-center">${element.line}</td></tr>`;
      $('#tableau-liste-detail').append(l);
      limit++;
    }

    const t50 = document.getElementById('js-todo-liste');
    const t51 = document.getElementById('js-java');
    const t52 = document.getElementById('js-javascript');
    const t53 = document.getElementById('js-typescript');
    const t54 = document.getElementById('js-html');
    const t55 = document.getElementById('js-xml');
    const t56 = document.getElementById('tableau-liste-detail');
    /* MODIF 2026-05-06 : datasets supplémentaires. */
    const t57 = document.getElementById('js-php');
    const t58 = document.getElementById('js-python');
    const t59 = document.getElementById('js-ruby');
    t50.dataset.todo = (t.todo);
    t51.dataset.java = (t.java);
    t52.dataset.javascript = (t.javascript);
    t53.dataset.typescript = (t.typescript);
    t54.dataset.html = (t.html);
    t55.dataset.xml = (t.xml);
    t56.dataset.listeFichier = (t.details);
    if (t57) { t57.dataset.php = (t.php); }
    if (t58) { t58.dataset.python = (t.python); }
    if (t59) { t59.dataset.ruby = (t.ruby); }
    log(' - 🎨 [Peinture] Affichage des informations sur les todo.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les todo (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc todo.');
    log(' - 🔴 [Peinture] Affichage des informations sur les todo en échec.');
    return 1;
  }

  /***
 * On récupère les logger
 */
  const optionsLogger = {
    url: `${serveur()}/api/secure/peinture/projet/logger`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsLogger);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les loggers JAVA.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur les loggers JAVA en échec.');
      }
      return 1;
    }

    //Historique
    const logger1 = document.getElementById('js-logger-info');
    const logger2 = document.getElementById('js-logger-warn');
    const logger3 = document.getElementById('js-logger-error');
    const logger4 = document.getElementById('js-logger-debug');

    /**
     * MODIF 2026-05-04 : le backend renvoie maintenant null (au lieu de -1) quand la table logger
     * est vide (plugin SonarQube inactif). Pour le dataset HTML, on se replie sur 0 (l'historique
     * enregistre une valeur numérique). Pour l'affichage (plus bas via displayNumber), null → '-'
     * (distingue "pas de plugin" de "0 logger"). */
    logger1.dataset.loggerInfo = String(t.logger_info ?? 0);
    logger2.dataset.loggerWarn = String(t.logger_warn ?? 0);
    logger3.dataset.loggerError = String(t.logger_error ?? 0);
    logger4.dataset.loggerDebug = String(t.logger_debug ?? 0);

    $('#js-logger-liste').html(displayNumber(t.total));
    $('#js-logger-total').html(displayNumber(t.total));
    $('#js-logger-info').html(displayNumber(t.logger_info));
    $('#js-logger-warn').html(displayNumber(t.logger_warn));
    $('#js-logger-error').html(displayNumber(t.logger_error));
    $('#js-logger-debug').html(displayNumber(t.logger_debug));

    /** Injecte les pourcentages */
    $('#js-logger-info-pct').html(displayPercent(t.logger_info_pct));
    $('#js-logger-warn-pct').html(displayPercent(t.logger_warn_pct));
    $('#js-logger-error-pct').html(displayPercent(t.logger_error_pct));
    $('#js-logger-debug-pct').html(displayPercent(t.logger_debug_pct));

    /** Injecte les barres de pourcentage */
    $('#js-logger-info-bar').css('--percent', t.logger_info_pct ?? 0);
    $('#js-logger-warn-bar').css('--percent', t.logger_warn_pct ?? 0);
    $('#js-logger-error-bar').css('--percent', t.logger_error_pct ?? 0);
    $('#js-logger-debug-bar').css('--percent', t.logger_debug_pct ?? 0);

    log(' - 🎨 [Peinture] Affichage des informations sur les loggers JAVA.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les loggers JAVA (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Loggers.');
    log(' - 🔴 [Peinture] Affichage des informations sur les loggers JAVA en échec.');
    return 1;
  }

  /**
   * On récupère les détails des loggers pour alimenter le tableau et les données pour la table
   * historique */
  const optionsLoggerDetails = {
    url: `${serveur()}/api/secure/peinture/projet/logger-details`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsLoggerDetails);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les loggers JAVA.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage du détail des informations sur les loggers JAVA en échec.');
      }
      return 1;
    }

    // Reconstruit le format { info: {SLF4J: N, ...}, warn: {...}, ... }
    // à partir de breakdown_matrix : [{level, framework, nb}, ...]
    const breakdown = { info: {}, warn: {}, error: {}, debug: {} };
    for (const row of (t.breakdown_matrix || [])) {
      const lvl = row.level;
      const fw = row.framework === null ? '—' : row.framework;
      if (!breakdown[lvl]) { breakdown[lvl] = {}; }
      breakdown[lvl][fw] = Number(row.nb);
    }
    // MODIF 2026-05-15 : on récupère l'élément dans CE scope (le bloc try
    // précédent qui définissait `logger1` est désormais fermé).
    const loggerInfoEl = document.getElementById('js-affiche-logger-detail');
    if (loggerInfoEl) {
      loggerInfoEl.dataset.loggerBreakdown = JSON.stringify(breakdown);
      loggerInfoEl.dataset.loggerDetails = JSON.stringify(t.details || []);
    }

    log(` - 🎨 [Peinture] Breakdown loggers (level × framework) récupéré : ${t.breakdown_matrix?.length ?? 0} combinaisons.`);
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les loggers JAVA (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Loggers.');
    log(' - 🔴 [Peinture] Affichage des informations sur les loggers JAVA en échec.');
    return 1;
  }

  /**
   * Actuator : pastille + modale.
   * MODIF 2026-07-23 : contrairement aux autres blocs, Actuator n'a pas de table "état courant" dédiée
   * — on privilégie donc les données fraîches d'une collecte tout juste lancée dans CETTE page (même
   * maven_key, posées en data-attribute par projetActuator() dans index-projet.js) ; sinon on relit
   * le dernier JSON connu (historique.actuator_info) côté serveur. */
  const $actuatorPastille = $('#js-actuator-pastille');
  let actuatorJson = null;
  let actuatorStatut = 'grise';

  if ($actuatorPastille.attr('data-actuator-maven-key') === maven_key && $actuatorPastille.attr(ATTR_ACTUATOR_JSON)) {
    try {
      actuatorJson = JSON.parse($actuatorPastille.attr(ATTR_ACTUATOR_JSON));
      actuatorStatut = (actuatorJson && actuatorJson.code === 200) ? 'verte' : 'rouge';
    } catch (e) {
      // JSON invalide : l'erreur est volontairement ignorée, car le bloc suivant relit les données côté serveur.
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations Actuator.');
      console.error(e);
      log(' - ❌ [Peinture] Affichage des informations Actuator en échec (JSON invalide).');
      actuatorJson = null;
    }
  }

  if (actuatorJson === null) {
    const optionsActuator = {
      url: `${serveur()}/api/secure/peinture/projet/actuator`,
      type: 'POST',
      dataType: 'json',
      data: JSON.stringify(data),
      contentType: content_type,
      headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
    };

    try {
      const t = await $.ajax(optionsActuator);
      const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
      if (errorCodes.includes(t.code)) {
        const hasTrace = !!t.trace;
        const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
        showMessage(t.type, t.message, trace);
        sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations Actuator.');
        if (t.code === http_404) {
          log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
          enableButtonAnalyse();
        } else {
          log(' - ❌ [Peinture] Affichage des informations Actuator en échec.');
        }
        return 1;
      }

      actuatorStatut = t.statut ?? 'grise';
      actuatorJson = t.data ?? null;
      $actuatorPastille.attr('data-actuator-maven-key', maven_key);
      if (actuatorJson) {
        $actuatorPastille.attr(ATTR_ACTUATOR_JSON, JSON.stringify(actuatorJson));
      } else {
        $actuatorPastille.removeAttr(ATTR_ACTUATOR_JSON);
      }
    } catch (error) {
      errorButtonAffiche();
      const trace = prepareTechnicalDetails(error);
      const message = "Une erreur inattendue s'est produite lors l'affichage des informations Actuator (Erreur 500).";
      showMessage('critical', message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Actuator.');
      log(' - 🔴 [Peinture] Affichage des informations Actuator en échec.');
      return 1;
    }
  }

  $actuatorPastille
    .removeClass('pastille-grise pastille-verte pastille-rouge')
    .addClass(`pastille-${actuatorStatut}`);

  const actuatorLibelles = {
    grise: 'Aucune collecte Actuator (pas de point d\'accès déclaré, ou jamais collecté).',
    verte: 'Données Actuator disponibles.',
    rouge: 'Une erreur est survenue lors de la dernière collecte Actuator.',
  };
  $actuatorPastille.attr(ATTR_ARIA_LABEL, actuatorLibelles[actuatorStatut] ?? actuatorLibelles.grise);
  $actuatorPastille.attr('title', actuatorLibelles[actuatorStatut] ?? actuatorLibelles.grise);

  const $actuatorMessage = $('#js-actuator-message');
  const $actuatorTableau = $('#tableau-actuator');
  $actuatorTableau.empty();

  const echapper = valeur => $('<div>').text(valeur).html();

  if (actuatorJson) {
    $actuatorMessage.text(actuatorJson.message ?? '--');
    const cles = Object.keys(actuatorJson).filter(k => !['date_extraction', 'code', 'message'].includes(k));
    if (cles.length === 0) {
      $actuatorTableau.append('<tr><td colspan="2" class="text-center">Aucune clé déclarée.</td></tr>');
    } else {
      cles.forEach(cle => {
        const valeur = (actuatorJson[cle] === null || actuatorJson[cle] === undefined) ? '—' : actuatorJson[cle];
        $actuatorTableau.append(`<tr><td>${echapper(cle)}</td><td>${echapper(String(valeur))}</td></tr>`);
      });
    }
    log(' - 🎨 [Peinture] Affichage des informations Actuator.');
  } else {
    $actuatorMessage.text(`Aucun point d'accès Actuator déclaré pour ce projet.`);
    $actuatorTableau.append('<tr><td colspan="2" class="text-center">Aucune donnée.</td></tr>');
  }

  /**
 * On récupère les mesures RCI :
 * ncloc, weight, indicator, rating + les mesures pour frontend, backend, autre et inconnu.
 */
  const optionsMesuresRci = {
    url: `${serveur()}/api/secure/peinture/projet/rci`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsMesuresRci);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les mesures RCI.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur les mesures RCI en échec.');
      }
      return 1;
    }

    const colorByRating = {
      'A': CLASSE_NOTE_VERT1,
      'B': CLASSE_NOTE_VERT2,
      'C': CLASSE_NOTE_JAUNE,
      'D': CLASSE_NOTE_ORANGE,
      'E': CLASSE_NOTE_ROUGE
    };
    const rciClass = colorByRating[t.alert_status] ?? '';
    $('#js-rci-alert-status').html(`<span class="stat-note stat-note-width ${rciClass}">${displayValue(t.alert_status)}</span>`);

    const rci_mesures = document.getElementById('js-rci-alert-status');
    rci_mesures.dataset.rciMavenKey = maven_key;
    rci_mesures.dataset.rciMesuresJson = JSON.stringify(t.rci_mesures_json || []);

    /**
     * Tableau détaillé de la modale (#modal-affiche-mesures-rci) : RCI, taux de dette (100 - RCI) et
     * note, pour le global et chaque module.
     */
    const rciMesures = t.rci_mesures_json ?? {};
    const remplitColonneRci = (suffixe, prefixe) => {
      const indicator = rciMesures[`${prefixe}indicator`];
      const dette = (indicator === null || indicator === undefined) ? null : 100 - indicator;
      const rating = rciMesures[`${prefixe}rating`];

      $(`#js-rci-${suffixe}-indicator`).text(displayPercent(indicator));
      $(`#js-rci-${suffixe}-dette`).text(displayPercent(dette));
      $(`#js-rci-${suffixe}-rating`).html(
        `<span class="stat-note ${colorByRating[rating] ?? ''}">${displayValue(rating)}</span>`
      );
    };
    remplitColonneRci('global', '');
    remplitColonneRci('frontend', 'frontend_');
    remplitColonneRci('backend', 'backend_');
    remplitColonneRci('autre', 'autre_');
    remplitColonneRci('inconnu', 'inconnu_');

    log(' - 🎨 [Peinture] Affichage des informations sur les mesures RCI.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les mesures RCI (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Mesures RCI.');
    log(' - 🔴 [Peinture] Affichage des informations sur les Mesures RCI en échec.');
    return 1;
  }

  /**
   * On récupère l'Empreinte Écologique (plugins SonarQube Creedengo, activable via CREEDENGO_ENABLED) :
   * null si désactivé ou jamais collectée, affiché "-" via displayNumber() (convention standard).
   */
  const optionsEcoConception = {
    url: `${serveur()}/api/secure/peinture/projet/eco-conception`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsEcoConception);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération de l\'Empreinte Écologique.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage de l\'Empreinte Écologique en échec.');
      }
      return 1;
    }

    $('#js-eco-anomalies').html(displayNumber(t.eco_anomalies));
    const colorByRatingEco = {
      'A': CLASSE_NOTE_VERT1,
      'B': CLASSE_NOTE_VERT2,
      'C': CLASSE_NOTE_JAUNE,
      'D': CLASSE_NOTE_ORANGE,
      'E': CLASSE_NOTE_ROUGE
    };
    if (t.eco_rating) {
      $('#js-eco-rating').html(`<span class="stat-note stat-note-width ${colorByRatingEco[t.eco_rating] ?? ''}">${displayValue(t.eco_rating)}</span>`);
    } else {
      $('#js-eco-rating').html('');
    }

    log(` - 🎨 [Peinture] Affichage de l'Empreinte Écologique.`);
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage de l'Empreinte Écologique (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Empreinte Écologique.');
    log(` - 🔴 [Peinture] Affichage de l'Empreinte Écologique en échec.`);
    return 1;
  }

  /**
   * On récupère l'Accessibilité (tag SonarQube `accessibility`) : null si jamais collectée, affiché "-"
   * via displayNumber(). On pose le détail complet (réponse API) sur le dataset de
   * #js-accessibility-anomalies pour qu'enregistrement.js puisse le relire et alimenter
   * historique.accessibility_* via le pipeline interactif (Collecte → Peinture → Enregistrer).*/
  const optionsAccessibility = {
    url: `${serveur()}/api/secure/peinture/projet/accessibility`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsAccessibility);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération de l\'Accessibilité.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(` - ❌ [Peinture] Affichage de l'Accessibilité en échec.`);
      }
      return 1;
    }

    const colorByRatingAccessibility = {
      'A': CLASSE_NOTE_VERT1,
      'B': CLASSE_NOTE_VERT2,
      'C': CLASSE_NOTE_JAUNE,
      'D': CLASSE_NOTE_ORANGE,
      'E': CLASSE_NOTE_ROUGE
    };
    // Note grisée ('-') quand le ratio n'est pas calculable (ex : langage absent du
    // projet) — à distinguer visuellement d'une vraie note A-E.
    const renderAccessibilityRating = (selector, rating) => {
      const cssClass = rating ? (colorByRatingAccessibility[rating] ?? '') : 'note-gris';
      $(selector).html(`<span class="stat-note stat-note-width ${cssClass}">${displayValue(rating)}</span>`);
    };

    $('#js-accessibility-anomalies').html(displayNumber(t.accessibility_anomalies));
    renderAccessibilityRating('#js-accessibility-rating', t.accessibility_rating);

    // Détail par langage, affiché directement (pas de modale) — mêmes conventions que le total.
    ['css', 'web', 'javascript', 'typescript'].forEach(langue => {
      $(`#js-accessibility-${langue}-anomalies`).html(displayNumber(t[`accessibility_${langue}_anomalies`]));
      renderAccessibilityRating(`#js-accessibility-${langue}-rating`, t[`accessibility_${langue}_rating`]);
    });

    const accessibilityEl = document.getElementById('js-accessibility-anomalies');
    accessibilityEl.dataset.accessibilityMesuresJson = JSON.stringify(t);

    log(` - 🎨 [Peinture] Affichage de l'Accessibilité.`);
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage de l'Accessibilité (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Accessibilité.');
    log(` - 🔴 [Peinture] Affichage de l'Accessibilité en échec.`);
    return 1;
  }

  /**
   * On récupère les mesures : lignes, coverage fonctionnelle, ration de dette technique, duplication,
   * tests unitaires et le nombre de défaut.*/
  const optionsMesures = {
    url: `${serveur()}/api/secure/peinture/projet/mesures`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsMesures);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les mesures.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(` - ❌ [Peinture] Affichage des informations sur les mesures en échec.`);
      }
      return 1;
    }

    /**
     * MODIF 2026-05-06 : on expose la totalité du payload (~80 champs renvoyés par
     * ApiPeintureController::peintureProjetMesures) dans un objet global pour que enregistrement.js
     * puisse l'envoyer en INSERT sans avoir à poser un dataset DOM par valeur. */
    globalThis.peintureData = t;

    /** On affiche les langages supportés */
    const jsonObject = t.ncloc_language_distribution;
    let i = 0;
    let total = 0;

    /** Calcule la somme des valeurs */
    for (const key in jsonObject) {
      if (jsonObject.hasOwnProperty(key)) {
        total += Number.parseFloat(jsonObject[key]);
      }
    }

    /** On nettoie la liste des langages */
    $('#js-distribution-langage').html('');

    /** On ajoute les langages */
    for (const key in jsonObject) {
      if (jsonObject.hasOwnProperty(key)) {
        i++;
        const value = Number.parseFloat(jsonObject[key]);
        const percentage = (value / total) * 100;
        const ligne = new Intl.NumberFormat(LOCALE_FR, { style: STYLE_DECIMAL }).format(jsonObject[key])
        const item = `<span tabindex="${i}" class="nasa label-langage tool-tip-langage">
                      ${key}&nbsp;
                      <span class="tool-tip-text-langage">${ligne} (${percentage.toFixed(2)}%)</span>
                      </span>`;
        $('#js-distribution-langage').append(item);
      }
    }

    $('#js-nombre-ligne').html(displayNumber(t.lines));
    $('#js-nombre-ligne-de-code').html(displayNumber(t.ncloc));

    $('#js-nombre-fichier').html(displayNumber(t.files));
    $('#js-nombre-classe').html(displayNumber(t.classes));
    $('#js-nombre-fonction').html(displayNumber(t.functions));
    $('#js-nombre-statement').html(displayNumber(t.statements));

    $('#js-complexity-ratio').html(displayNumber(t.complexity_ratio));
    $('#js-cognitive-complexity-ratio').html(displayNumber(t.cognitive_complexity_ratio));
    $('#js-complexity').html(displayNumber(t.complexity));
    $('#js-cognitive-complexity').html(displayNumber(t.cognitive_complexity));

    $('#js-coverage').html(displayPercent(t.coverage));
    $('#js-coverage-bar').css('--percent', t.coverage ?? 0).removeClass('hide');
    $('#js-line-coverage').html(displayPercent(t.line_coverage));
    $('#js-branch-coverage').html(displayPercent(t.branch_coverage));
    $('#js-uncovered-conditions').html(displayNumber(t.uncovered_conditions));
    $('#js-conditions-to-cover').html(displayNumber(t.conditions_to_cover));
    $(SELECTOR_RATIO_DETTE_TECHNIQUE).html(displayPercent(t.sqale_debt_ratio));

    /** On colorise le résultat */
    if (t.sqale_debt_ratio <= 30) {
      /** La dette technique est soutenable */
      $(SELECTOR_RATIO_DETTE_TECHNIQUE).addClass('couleur-vert');
    }
    if (t.sqale_debt_ratio > 30 && t.sqale_debt_ratio <= 60) {
      /** La dette technique est importante, il faut absolument commencer à la réduire */
      $(SELECTOR_RATIO_DETTE_TECHNIQUE).addClass('couleur-orange');
    }
    if (t.sqale_debt_ratio > 60 && t.sqale_debt_ratio <= 100) {
      /** La dette technique n'est plus soutenable, il faut envisager de réécrire l'application ! */
      $(SELECTOR_RATIO_DETTE_TECHNIQUE).addClass('couleur-rouge');
    }
    if (t.sqale_debt_ratio > 60 && t.sqale_debt_ratio > 100) {
      /** l'application est mauvaise, le ration est > à 100% */
      $(SELECTOR_RATIO_DETTE_TECHNIQUE).addClass('couleur-bordeaux');
    }

    $('#js-duplicated-lines-density').html(displayPercent(t.duplicated_lines_density));
    $('#js-duplication-bar').css('--percent', t.duplicated_lines_density ?? 0).removeClass('hide');
    $('#js-duplicated-lines').html(displayNumber(t.duplicated_lines));
    $('#js-duplicated-blocks').html(displayNumber(t.duplicated_blocks));
    $('#js-duplicated-files').html(displayNumber(t.duplicated_files));
    $('#js-tests').html(displayNumber(t.tests));
    $('#js-violations').html(displayNumber(t.violations));

    /**
     * Notes SonarQube pour la version courante.
     * Les ratings (reliability/security/sqale) viennent de la réponse mesures sous forme de lettres
     * 'A'..'E' (déjà converties par BuildMapHistoryService). Si null/absent : affichage "-" sans classe
     * couleur.
     */
    const colorByRating = {
      'A': CLASSE_NOTE_VERT1,
      'B': CLASSE_NOTE_VERT2,
      'C': CLASSE_NOTE_JAUNE,
      'D': CLASSE_NOTE_ORANGE,
      'E': CLASSE_NOTE_ROUGE
    };
    const renderRating = (selector, rating) => {
      const cssClass = colorByRating[rating] ?? '';
      $(selector).html(`<span class="stat-note stat-note-width ${cssClass}">${displayValue(rating)}</span>`);
    };
    renderRating('#js-note-reliability', t.reliability_rating);
    renderRating('#js-note-security', t.security_rating);
    renderRating('#js-note-sqale', t.sqale_rating);
    renderRating('#js-note-menace-potentielle', t.security_review_rating);
    renderRating('#js-note-complexity', t.complexity_rating);
    renderRating('#js-note-cognitive-complexity', t.cognitive_complexity_rating);
    renderRating('#js-note-coverage', t.coverage_rating);
    renderRating('#js-note-duplication', t.duplicated_lines_rating);
    renderRating('#js-note-comment-lines', t.comment_lines_rating);

    /** Quality Gate : OK / WARN / ERROR */
    const colorByQualityGate = {
      'OK': CLASSE_NOTE_VERT1,
      'WARN': CLASSE_NOTE_JAUNE,
      'ERROR': CLASSE_NOTE_ROUGE
    };
    const qgClass = colorByQualityGate[t.alert_status] ?? '';
    $('#js-qg-alert-status').html(`<span class="stat-note stat-note-qg ${qgClass}">${displayValue(t.alert_status)}</span>`);


    /** Documentation */
    $('#js-comment-lines').html(displayNumber(t.comment_lines));
    $('#js-comment-lines-density').html(displayPercent(t.comment_lines_density));

    /** Détail Tests */
    $('#js-test-errors').html(displayNumber(t.test_errors));
    $('#js-test-failures').html(displayNumber(t.test_failures));
    $('#js-skipped-tests').html(displayNumber(t.skipped_tests));
    $('#js-test-success-density').html(displayPercent(t.test_success_density));

    /** Statut anomalies (cycle de vie, avant tout tri humain) */
    $('#js-open-issues').html(displayNumber(t.open_issues));
    $('#js-confirmed-issues').html(displayNumber(t.confirmed_issues));
    $('#js-reopened-issues').html(displayNumber(t.reopened_issues));

    /** Statut anomalies (workflow de tri) */
    $('#js-accepted-issues').html(displayNumber(t.accepted_issues));
    $('#js-high-impact-accepted-issues').html(displayNumber(t.high_impact_accepted_issues));
    $('#js-false-positive-issues').html(displayNumber(t.false_positive_issues));

    //Historique
    const t7 = document.getElementById('js-nombre-ligne');
    const t8 = document.getElementById('js-nombre-ligne-de-code');
    const t8a = document.getElementById('js-nombre-fichier');
    const t8b = document.getElementById('js-nombre-classe');
    const t8c = document.getElementById('js-nombre-fonction');

    const t9 = document.getElementById('js-coverage');
    const t9a = document.getElementById('js-ratio-dette-technique');
    const t10 = document.getElementById('js-duplicated-lines-density');
    const t11 = document.getElementById('js-tests');
    const t12 = document.getElementById('js-violations');

    t7.dataset.nombreLigne = t.lines;
    t8.dataset.nombreLigneDeCode = t.ncloc;
    t8a.dataset.nombreFichier = t.files;
    t8b.dataset.nombreClasse = t.classes;
    t8c.dataset.nombreFonction = t.functions;
    t9.dataset.coverage = t.coverage;
    t9a.dataset.sqaleDebtRatio = t.sqale_debt_ratio;
    t10.dataset.duplicatedLinesDensity = t.duplicated_lines_density;
    t11.dataset.tests = t.tests;
    t12.dataset.violations = t.violations;
    log(' - 🎨 [Peinture] Affichage des informations sur les mesures.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les mesures (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Mesures.');
    log(' - 🔴 [Peinture] Affichage des informations sur les Mesures en échec.');
    return 1;
  }

  /**
   * On récupère les informations sur la dette technique et les anomalies.
   */
  const optionsAnomalie = {
    url: `${serveur()}/api/secure/peinture/projet/anomalie`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsAnomalie);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les anomalies.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur les anomalies en échec.');
      }
      return 1;
    }

    /* Dette technique */
    $('#js-dette').html(t.dette);
    $('#js-dette-reliability').html(t.detteReliability);
    $('#js-dette-vulnerability').html(t.detteVulnerability);
    $('#js-dette-code-smell').html(t.detteCodeSmell);

    /**
     * MODIF 2026-10-11 : pose un data-attribute, ou le SUPPRIME si value est null/undefined
     * (frontend/backend/autre/inconnu + scope désormais nullables, cf. ApiPeintureController). Un
     * dataset JS ne peut pas stocker `null` : `element.dataset.x = null` le convertit en la chaîne
     * littérale "null", qu'enregistrement.js relirait tel quel et enverrait au backend — cassant
     * l'INSERT sur une colonne INT. Supprimer l'attribut fait lire `undefined` par enregistrement.js,
     * omis du JSON envoyé, donc traité comme absent côté backend (`?? null`). */
    const setDataOrOmit = (element, key, value) => {
      if (value === null || value === undefined) {
        delete element.dataset[key];
      } else {
        element.dataset[key] = value;
      }
    };

    /** Historique */
    const t13 = document.getElementById('js-dette');
    t13.dataset.detteMinute = t.detteMinute;
    /**
     * MODIF 2026-10-06 : répartition par portée SonarQube (MAIN/TEST) globale, relue par enregistrement.
     * js — même pattern que detteMinute ci-dessus. */
    setDataOrOmit(t13, 'scopeMain', t.scope_main);
    setDataOrOmit(t13, 'scopeTest', t.scope_test);

    /**
     * MODIF 2026-10-08 : résumé "Scope Main/Test" affiché sur la page Projet — part respective du code
     * source (MAIN) et du code de test (TEST) parmi les anomalies. Les deux pourcentages sont affichés
     * côte à côte pour éviter qu'un "0 %" isolé ne soit lu comme une erreur plutôt qu'une vraie absence
     * d'anomalie côté test. */
    const scopeTotal = Number(t.scope_main) + Number(t.scope_test);
    const scopeMainPercent = scopeTotal > 0 ? (Number(t.scope_main) / scopeTotal) * cent : null;
    const scopeTestPercent = scopeTotal > 0 ? (Number(t.scope_test) / scopeTotal) * cent : null;
    $('#js-scope-main-percent').html(displayPercent(scopeMainPercent));
    $('#js-scope-separator').html('/');
    $('#js-scope-test-percent').html(displayPercent(scopeTestPercent));

    /**
     * MODIF 2026-10-08 : tableau détaillé de la modale (#modal-affiche-scope) — nombre d'anomalies
     * MAIN/TEST et part du scope TEST, global et par catégorie. Même pattern que remplitColonneRci. */
    const remplitColonneScope = (suffixe, main, test) => {
      const total = Number(main) + Number(test);
      const testPercent = total > 0 ? (Number(test) / total) * cent : null;
      $(`#js-scope-${suffixe}-main`).text(displayNumber(main));
      $(`#js-scope-${suffixe}-test`).text(displayNumber(test));
      $(`#js-scope-${suffixe}-test-percent`).text(displayPercent(testPercent));
    };
    remplitColonneScope('global', t.scope_main, t.scope_test);
    remplitColonneScope('bug', t.bug_scope_main, t.bug_scope_test);
    remplitColonneScope('vulnerability', t.vulnerability_scope_main, t.vulnerability_scope_test);
    remplitColonneScope('code-smell', t.code_smell_scope_main, t.code_smell_scope_test);

    /**
     * MODIF 2026-10-08 : JSON brut relu par index-projet.js pour construire le graphique de la modale
     * (même pattern que dataset.rciMesuresJson). */
    t13.dataset.scopeMesuresJson = JSON.stringify({
      global_main: t.scope_main, global_test: t.scope_test,
      bug_main: t.bug_scope_main, bug_test: t.bug_scope_test,
      vulnerability_main: t.vulnerability_scope_main, vulnerability_test: t.vulnerability_scope_test,
      code_smell_main: t.code_smell_scope_main, code_smell_test: t.code_smell_scope_test,
    });

    /* Nombre d'anomalie */
    $('#js-nombre-bug-total').html(displayNumber(t.bug_total));
    $('#js-separator-bug').html('|');

    $('#js-nombre-vulnerability').html(displayNumber(t.vulnerability));
    $('#js-separator-vulnerability').html('|');
    $('#js-nombre-mauvaise-pratique').html(displayNumber(t.code_smell_total));
    /** 10000 = le nombre max des retours possibles */
    if (Number(t.code_smell_total) === dixMille) {
      $('#js-nombre-mauvaise-pratique').addClass('couleur-rouge');
    }

    /** Historique */
    const t14 = document.getElementById('js-nombre-bug-total');
    const t15 = document.getElementById('js-nombre-vulnerability');
    const t16 = document.getElementById('js-nombre-mauvaise-pratique');
    t14.dataset.nombreBug = (t.bug_total);
    t15.dataset.nombreVulnerability = (t.vulnerability);
    t16.dataset.nombreCodeSmell = (t.code_smell_total);
    /* MODIF 2026-10-06 : répartition par portée SonarQube (MAIN/TEST) par catégorie. */
    setDataOrOmit(t14, 'bugScopeMain', t.bug_scope_main);
    setDataOrOmit(t14, 'bugScopeTest', t.bug_scope_test);
    setDataOrOmit(t15, 'vulnerabilityScopeMain', t.vulnerability_scope_main);
    setDataOrOmit(t15, 'vulnerabilityScopeTest', t.vulnerability_scope_test);
    setDataOrOmit(t16, 'codeSmellScopeMain', t.code_smell_scope_main);
    setDataOrOmit(t16, 'codeSmellScopeTest', t.code_smell_scope_test);

    /**
     * Répartition modules
     * MODIF 2026-10-11 : frontend/backend/autre/inconnu peuvent désormais être null (aucune collecte
     * d'anomalies pour ce projet) — à distinguer de "collecté, zéro anomalie par module". Les 4 champs
     * viennent de la même ligne en base, donc soit tous numériques, soit tous null ensemble. */
    const categories = [
      { key: 'frontend', elCount: '#js-nombre-frontend', elPercent: '#js-nombre-frontend-percent', dataAttr: 'nombreFrontend' },
      { key: 'backend', elCount: '#js-nombre-backend', elPercent: '#js-nombre-backend-percent', dataAttr: 'nombreBackend' },
      { key: 'autre', elCount: '#js-nombre-autre', elPercent: '#js-nombre-autre-percent', dataAttr: 'nombreAutre' },
      { key: 'inconnu', elCount: '#js-nombre-inconnu', elPercent: '#js-nombre-inconnu-percent', dataAttr: 'nombreInconnu' },
    ];

    const modulesCollected = categories.every(({ key }) => t[key] !== null && t[key] !== undefined);
    const totalModule = modulesCollected
      ? Number(t.frontend) + Number(t.backend) + Number(t.autre) + Number(t.inconnu)
      : 0;

    const fmtPercent = new Intl.NumberFormat(LOCALE_FR, { style: 'percent' });
    const htmlPad1 = '<span style="color:#fff;">0</span>';
    const htmlPad2 = '<span style="color:#fff;">00</span>';

    /**
     * Retourne le padding invisible pour aligner les pourcentages (<10% → "00", 10-99% → "0", 100% → "")
     */
    const percentPadding = function (ratio) {
      const pct = ratio * 100;
      if (pct < 10) { return htmlPad2; }
      if (pct < 100) { return htmlPad1; }
      return '';
    }

    categories.forEach(({ key, elCount, elPercent, dataAttr }) => {
      if (!modulesCollected) {
        $(elCount).html(displayNumber(null));
        $(elPercent).html(displayPercent(null));
        setDataOrOmit($(elCount)[0], dataAttr, null);
        return 1;
      }

      const value = Number(t[key]);
      const ratio = totalModule > 0 ? value / totalModule : 0;
      const pad = totalModule > 0 ? percentPadding(ratio) : '';

      $(elCount).html(displayNumber(value));
      $(elPercent).html(pad + fmtPercent.format(ratio));

      // Historique via data-attribute
      $(elCount)[0].dataset[dataAttr] = value;
    });

    /** Historique */
    const t17 = document.getElementById('js-nombre-frontend');
    const t18 = document.getElementById('js-nombre-backend');
    const t19 = document.getElementById('js-nombre-autre');
    const t19a = document.getElementById('js-nombre-inconnu');
    setDataOrOmit(t17, 'nombreFrontend', t.frontend);
    setDataOrOmit(t18, 'nombreBackend', t.backend);
    setDataOrOmit(t19, 'nombreAutre', t.autre);
    setDataOrOmit(t19a, 'nombreInconnu', t.inconnu);

    /* Répartition des violations par sévérité */
    $('#js-nombre-violation-bloquant').html(displayNumber(t.blocker));
    $('#js-nombre-violation-critique').html(displayNumber(t.critical));
    $('#js-nombre-violation-info').html(displayNumber(t.info));
    $('#js-nombre-violation-majeur').html(displayNumber(t.major));
    $('#js-nombre-violation-mineur').html(displayNumber(t.minor));
    const totalCodeSmellReal = Number(t.blocker + t.critical + t.major + t.minor);

    // On ajoute un séparateur entre les deux résultats
    $('#js-separator-code-smell').html('|');
    $(SELECTOR_NOMBRE_MAUVAISE_PRATIQUE_REAL).html(new Intl.NumberFormat(LOCALE_FR, { style: STYLE_DECIMAL }).format(totalCodeSmellReal));

    const t23 = document.getElementById('js-nombre-violation-bloquant');
    const t24 = document.getElementById('js-nombre-violation-critique');
    const t25 = document.getElementById('js-nombre-violation-info');
    const t26 = document.getElementById('js-nombre-violation-majeur');
    const t27 = document.getElementById('js-nombre-violation-mineur');
    t23.dataset.nombreViolationsBloquant = t.blocker;
    t24.dataset.nombreViolationsCritique = t.critical;
    t25.dataset.nombreViolationsInfo = t.info;
    t26.dataset.nombreViolationsMajeur = t.major;
    t27.dataset.nombreViolationsMineur = t.minor;

    log(' - 🎨 [Peinture] Affichage des informations sur les violations.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les violations (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Violation.');
    log(' - 🔴 [Peinture] Affichage des informations sur les Violations en échec.');
    return 1;
  }


  /**
   * On récupère les hotspot.
   */
  const optionsHotspots = {
    url: `${serveur()}/api/secure/peinture/projet/hotspots`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsHotspots);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les menaces potentielles.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur les menaces potentielles en échec.');
      }
      return 1;
    }

    log(' - 🎨 [Peinture] Affichage des informations sur les menaces potentielles.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur les menaces potentielles (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Anomalie.');
    log(' - 🔴 [Peinture] Affichage des informations sur les menaces potentielles en échec.');
    return 1;
  }

  /**
   * On récupère la sévérité par type.
   */
  const optionsAnomaliesDetails = {
    url: `${serveur()}/api/secure/peinture/projet/anomalie/details`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(optionsAnomaliesDetails);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur le détail des anomalies.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur le détail des anomalies en échec.');
      }
      return 1;
    }

    $('#js-bug-blocker').html(displayNumber(t.bugBlocker));
    $('#js-bug-critical').html(displayNumber(t.bugCritical));
    $('#js-bug-major').html(displayNumber(t.bugMajor));
    $('#js-bug-minor').html(displayNumber(t.bugMinor));
    $('#js-bug-info').html(displayNumber(t.bugInfo));

    if (t.BugRealTotal > 0) {
      //BugRealTotal = bug_total - bug_info
      $('#js-nombre-bug-real').html(`${displayNumber(t.BugRealTotal)}`);
    }
    else {
      $('#js-nombre-bug-real').html('-');
    }

    const t28 = document.getElementById('js-bug-blocker');
    const t29 = document.getElementById('js-bug-critical');
    const t30 = document.getElementById('js-bug-major');
    const t31 = document.getElementById('js-bug-minor');
    const t32 = document.getElementById('js-bug-info');
    t28.dataset.bugBlocker = t.bugBlocker;
    t29.dataset.bugCritical = t.bugCritical;
    t30.dataset.bugMajor = t.bugMajor;
    t31.dataset.bugMinor = t.bugMinor;
    t32.dataset.bugInfo = t.bugInfo;

    $('#js-vulnerability-blocker').html(displayNumber(t.vulnerabilityBlocker));
    $('#js-vulnerability-critical').html(displayNumber(t.vulnerabilityCritical));
    $('#js-vulnerability-major').html(displayNumber(t.vulnerabilityMajor));
    $('#js-vulnerability-minor').html(displayNumber(t.vulnerabilityMinor));
    $('#js-vulnerability-info').html(displayNumber(t.vulnerabilityInfo));

    const t33 = document.getElementById('js-vulnerability-blocker');
    const t34 = document.getElementById('js-vulnerability-critical');
    const t35 = document.getElementById('js-vulnerability-major');
    const t36 = document.getElementById('js-vulnerability-minor');
    const t37 = document.getElementById('js-vulnerability-info');
    t33.dataset.vulnerabilityBlocker = t.vulnerabilityBlocker;
    t34.dataset.vulnerabilityCritical = t.vulnerabilityCritical;
    t35.dataset.vulnerabilityMajor = t.vulnerabilityMajor;
    t36.dataset.vulnerabilityMinor = t.vulnerabilityMinor;
    t37.dataset.vulnerabilityInfo = t.vulnerabilityInfo;

    if (t.VulnerabilityRealTotal > 0) {
      //VulnerabilityRealTotal = vulnerability_total - vulnerability_info
      $('#js-nombre-vulnerability-real').html(`${displayNumber(t.VulnerabilityRealTotal)}`);
    }
    else {
      $('#js-nombre-vulnerability-real').html('-');
    }

    $('#js-code-smell-blocker').html(displayNumber(t.codeSmellBlocker));
    $('#js-code-smell-critical').html(displayNumber(t.codeSmellCritical));
    $('#js-code-smell-major').html(displayNumber(t.codeSmellMajor));
    $('#js-code-smell-minor').html(displayNumber(t.codeSmellMinor));
    $('#js-code-smell-info').html(displayNumber(t.codeSmellInfo));

    if (t.CodeSmellRealTotal > 0) {
      //codeSmell_real = codeSmell_total - codeSmell_info
      $(SELECTOR_NOMBRE_MAUVAISE_PRATIQUE_REAL).html(`${displayNumber(t.CodeSmellRealTotal)}`);
    }
    else {
      $(SELECTOR_NOMBRE_MAUVAISE_PRATIQUE_REAL).html('--');
    }
    const t38 = document.getElementById('js-code-smell-blocker');
    const t39 = document.getElementById('js-code-smell-critical');
    const t40 = document.getElementById('js-code-smell-major');
    const t41 = document.getElementById('js-code-smell-minor');
    const t42 = document.getElementById('js-code-smell-info');
    t38.dataset.codeSmellBlocker = t.codeSmellBlocker;
    t39.dataset.codeSmellCritical = t.codeSmellCritical;
    t40.dataset.codeSmellMajor = t.codeSmellMajor;
    t41.dataset.codeSmellMinor = t.codeSmellMinor;
    t42.dataset.codeSmellInfo = t.codeSmellInfo;

    /**
     * MODIF 2026-12-01 : total "réel" des violations (bug+vulnerability+code_smell, hors INFO), affiché
     * à côté du total brut SonarQube (t.violations, rempli par peintureProjetMesures - endpoint
     * distinct, cf. plus haut) - même principe que les 3 lignes "Type" ci-dessus, à garder visible
     * (valeur brute ET valeur corrigée).
     */
    const violationsReal = Number(t.BugRealTotal) + Number(t.VulnerabilityRealTotal) + Number(t.CodeSmellRealTotal);
    $('#js-separator-violations').html('|');
    if (violationsReal > 0) {
      $('#js-violations-real').html(`${displayNumber(violationsReal)}`);
    }
    else {
      $('#js-violations-real').html('-');
    }

    log(' - 🎨 [Peinture] Affichage des informations sur le détail des anomalies.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur le détail des anomalies (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Anomalie.');
    log(' - 🔴 [Peinture] Affichage des informations sur le détail des anomalies en échec.');
    return 1;
  }

  log(' - ✅ [Peinture] Affichage des informations terminé.');
  return 0;
};

/**
 * [Description for afficheHotspotDetails]
 * On récupère la répartition des hotspot par sévérité pour le type to_review et reviewed
 * http://{url}/api/secure/peinture/projet/hotspot/details{meven_key}
 *
 * @param string maven_key
 *
 * @return response
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
export const afficheHotspotDetails = async function (maven_key) {
  /* On récupère la répartition des hotspot. */
  const data = { maven_key };
  const options = {
    url: `${serveur()}/api/secure/peinture/projet/hotspots/details`,
    type: 'POST',
    dataType: 'json',
    data: JSON.stringify(data),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
  };

  try {
    const t = await $.ajax(options);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500, http_503, http_504];
    if (errorCodes.includes(t.code)) {
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      sessionStorage.setItem('ma_moulinette_peinture', 'Erreur - récupération des informations sur les menaces potentielles.');
      if (t.code === http_404) {
        log(` - 💡 [Peinture] Le projet n'existe pas. Lance une collecte avant.`);
        enableButtonAnalyse();
      } else {
        log(' - ❌ [Peinture] Affichage des informations sur le détail des menaces potentielles en échec.');
      }
      return 1;
    }

    /* On efface les données.*/
    $('#js-tableau-menace-potentielle').html('');
    const str = `
      <tr id="to-review">
        <td class="open-sans text-left">Review</td>
        <td id="js-menace-potentielle-to-review-high" class="text-center stat" data-menace-potentielle-to-review-high="${t.to_review_high}">
          ${displayNumber(t.to_review_high)}</td>
        <td id="js-menace-potentielle-to-review-medium" class="text-center stat" data-menace-potentielle-to-review-medium="${t.to_review_medium}">
          ${displayNumber(t.to_review_medium)}</td>
        <td id="js-menace-potentielle-to-review-low" class="text-center stat" data-menace-potentielle-to-review-low="${t.to_review_low}">
          ${displayNumber(t.to_review_low)}</td>
      </tr>
      <tr id="reviewed">
        <td class="open-sans text-left">Reviewed</td>
        <td id="js-menace-potentielle-reviewed-high" class="text-center stat" data-menace-potentielle-reviewed-high="${t.reviewed_high}">
          ${displayNumber(t.reviewed_high)}</td>
        <td id="js-menace-potentielle-reviewed-medium" class="text-center stat" data-menace-potentielle-reviewed-medium="${t.reviewed_medium}">
          ${displayNumber(t.reviewed_medium)}</td>
        <td id="js-menace-potentielle-reviewed-low" class="text-center stat" data-menace-potentielle-reviewed-low="${t.to_review_low}">
          ${displayNumber(t.reviewed_low)}</td>
      </tr>`;

    $('#js-tableau-menace-potentielle').append(str);
    //calcul du nombre de menace à examiner
    const reviewed_total = Number(t.reviewed_high + t.reviewed_medium + t.reviewed_low);
    const total = Number(t.to_review_total - t.reviewed_total);
    let calcul = 0;
    if (total > 0) {
      calcul = 1 - (reviewed_total / Number(t.to_review_total));
    }
    const repartition = new Intl.NumberFormat(LOCALE_FR, { style: 'percent' }).format(calcul);

    $('#js-menace-potentielle-totale').html(`<span class="stat">${new Intl.NumberFormat(LOCALE_FR, { style: STYLE_DECIMAL }).format(total)}</span> <span>(${repartition})`);
    if (Number(t.to_review_total) > 0) {
      $('.menace-potentielle-s').html('s');
    }

    const t1 = document.getElementById('js-menace-potentielle-totale');
    t1.dataset.menacePotentielleTotale = (total);
    log(' - 🎨 [Peinture] Mise à jour du tableau du détail des menaces potentielles.');
  } catch (error) {
    errorButtonAffiche();
    const trace = prepareTechnicalDetails(error);
    const message = "Une erreur inattendue s'est produite lors l'affichage des informations sur le détail des menaces potentielles (Erreur 500).";
    showMessage('critical', message, trace);
    sessionStorage.setItem('ma_moulinette_peinture', 'Erreur Bloc Menaces potentielles.');
    log(' - ❌ [Peinture] Affichage des informations sur le détail des menaces potentielles en échec.');
    return 1;
  }

  log(' - ✅ [Peinture] Mise à jour du tableau terminée.');
  enableButtonAnalyse();
  return 0;
};
