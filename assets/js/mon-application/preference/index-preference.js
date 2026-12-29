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
import '../../../styles/mon-application/preference.css';

/** Intégration de jquery */
import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';
import '../../auth/details.js';

/** Gestion des modales zurb foundation compatible WCAG  */
import { modalSafe } from '../../common/safeModal.js';

/** La gestion des messages JS */
import { showMessage, hideMessage, prepareTechnicalDetails } from '../../common/messageHelper.js';

/** On importe les constantes */
import {content_type, http_400, http_401, http_403, http_404, http_500} from '../../common/constante.js';

/* On importe les paramètres serveur. */
import {serveur} from '../../common/properties.js';

const SELECTEUR_JS_ACCORDION = '.js-accordion';
const SELECTEUR_TABLEAU_LISTE_PROJET = '#tableau-liste-projet';

const poubelleSVG=`
<svg version="1.1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" class="poubelle-svg">
  <path d="M187.1 1.1c-12.8 2.5-25.7 12.5-31.1 24.1-3.7 7.9-5 14.6-5 25.8v8.8l-29.2.5C91 60.7 88.9 61 77 66c-17.1 7.2-32.7 22.8-40 40-4.1 9.7-5.1 15.2-5.7 29.7l-.6 14.3h450.6l-.6-14.3c-.6-14.5-1.6-20-5.7-29.7-7.3-17.2-22.9-32.8-40-40-11.9-5-14-5.3-44.7-5.7l-29.3-.5V51c0-4.8-.5-11.1-1-14.1-3.4-18-17.9-32.5-35.9-35.9-6.6-1.2-130.6-1.2-137 .1zM323 32c6 3.1 8 7.8 8 19v9H181v-9c0-11 2-15.9 7.8-18.9 3.6-1.9 6-2 67-2.1 61.5 0 63.4.1 67.2 2zM62.6 183.7c.3 2.1 6.3 68.4 13.4 147.3 13.6 151.8 13.5 150.5 19.4 159.9 6.4 10 18 17.9 29.5 20.1 7.3 1.4 254.9 1.4 262.2 0 11.5-2.2 23.1-10.1 29.5-20.1 5.9-9.4 5.8-8.1 19.4-159.9 7.1-78.9 13.1-145.2 13.4-147.3l.4-3.7H62.2l.4 3.7zM176 212c4.3 2.2 6.5 5.5 7.4 11 1.1 6.9 9.9 215.6 9.2 218.5-1 4-6.9 9.3-11.2 10.1-8.3 1.5-16.7-4.5-17.8-12.8-.6-4.6-9.6-204.9-9.6-213.4 0-11.8 11.5-18.8 22-13.4zm87 0c2.6 1.3 4.7 3.4 6 6 2 3.9 2 5.7 2 113s0 109.1-2 113c-2.3 4.5-8 8-13 8s-10.7-3.5-13-8c-2-3.9-2-5.7-2-113s0-109.1 2-113c3.7-7.3 12.4-9.9 20-6zm89.3 1.3c6.6 5 6.6-2 1.3 116.6-2.6 59.2-5.2 109.2-5.7 111.3-1.8 6.9-9.9 11.8-17.4 10.4-4.2-.8-10.1-6.2-11.1-10.1-.7-2.9 8.1-211.6 9.2-218.5.9-5.4 3.5-9.1 7.9-11.2 5.2-2.5 11.4-1.9 15.8 1.5z"/>
</svg>`

/**
 * [Description for modifierStatut]
 *
 * @param mixed statut
 * @param mixed category
 *
 * @author    Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const modifierStatut = async function(statut, category) {
  /** on récupère les préférences */
  const data = { statut, category };
  const options = {
    url: `${serveur()}/api/secure/preference/statut`,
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
    const errorCodes = [http_400, http_401, http_403, http_404, http_500];
    if (errorCodes.includes(t.code)) {
      showMessage(t.type, t.message);
      return;
    }
    showMessage('success', 'La préférence a bien été mise à jour.');
    setTimeout(() => { hideMessage(); }, 5000);
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors de la mise à jour de la préférence (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
  }
}

/**
 * [Description for favori]
 * Récupération de la liste et suppression d'un favori
 *
 * @return void
 *
* @author    Laurent HADJADJ <laurent_h@me.com>
* @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const favori = async function(){
  /** on récupère les préférences */
  const data={ category: 'favori_projet' }
  const options = {
    url: `${serveur()}/api/secure/preference/category`,
    type: 'GET',
    dataType: 'json',
    contentType: content_type,
    headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
    data,
  };

  let r;
  try {
    r = await $.ajax(options);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500];
    if (errorCodes.includes(r.code)) {
      showMessage(r.type, r.message);
      return;
    }
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors de la récupération des favoris (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
    return;
  }

  /** Par défaut on affiche pas de favoris */
  $('#js-modal-favori-statut').html(`<span class="option-false"><strong>Désactivée.</strong></span>`);

  /** On a un favori */
  if (r.statut.favori_projet && r['favori_projet'].length > 0)
  {
    $('#js-modal-favori-statut').html(`<span class="option-true"><strong>Activée.</strong></span>`);

    /** On construit la liste des favoris */
    $('#tableau-liste-favori').html('');
    let n = 1, zero = '';

    r.favori_projet.forEach(l =>
    {
      if (n < 10)
      {
        zero = '0';
      }
      let ligne = '';
      ligne = `<tr id="ligne-favori-${ n }">
                <td class="preference-compteur-tableau">${ zero }${ n }</td>
                <td id="mavenkey-favori-${ n }" class="preference-ligne-tableau">${ l }</td>
                <td id="poubelle-favori-${ n }" class="js-poubelle text-center">${ poubelleSVG }</td>
              </tr>`;
      $('#tableau-liste-favori').append(ligne);
      n = n + 1;
    });
  }

  /** On ouvre la fenêtre modal */
  modalSafe.open('#modal-preference-favori');

  /** On récupère l'ID de la ligne que l'on veut supprimer */
  $('.js-poubelle').on('click', async e =>
  {
    const tempoId = $(e.currentTarget).attr('id');
    const id = tempoId.split("-");
    /** On appel le service de suppression du favori */
    const mavenKey = $(`#mavenkey-favori-${ id[2] }`).text();
    const data_1 = { mavenKey };
    const options_1 = {
      url: `${ serveur() }/api/secure/preference/favori/delete`,
      type: 'POST',
      dataType: 'json',
      data: JSON.stringify(data_1),
      contentType: content_type,
      headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
    };

    try {
      const r_1 = await $.ajax(options_1);
      const errorCodes = [http_400, http_401, http_403, http_404, http_500];
      if (errorCodes.includes(r_1.code)) {
        showMessage(r_1.type, r_1.message);
        return;
      }
      $(`#ligne-favori-${ id[2] }`).hide();
      showMessage('success', 'Le favori a bien été supprimé.');
      setTimeout(() => { hideMessage(); }, 5000);
    } catch (error) {
      const message = "Une erreur inattendue s'est produite lors de la suppression du favori (Erreur 500).";
      const trace = prepareTechnicalDetails(error);
      if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
        showMessage(trace.type, trace.message);
        return;
      }
      showMessage('critical', message, trace);
    }
  });
}

/** On ferme '#modal-preference-favori' */
$('#bouton-fermer-preference-favori').on('click', () => {
  modalSafe.close('#modal-preference-favori');
});

/**
 * [Description for version]
 * Récupération de la liste des versions favorites
 *
 * @return void
 *
* @author    Laurent HADJADJ <laurent_h@me.com>
* @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const version=async function(){
  /** on récupère les préférences */
  const data={ category: 'favori_version' }
  const options = {
    url: `${serveur()}/api/secure/preference/category`,
    type: 'GET',
    dataType: 'json',
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    },
    data,
  };

  let r;
  try {
    r = await $.ajax(options);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500];
    if (errorCodes.includes(r.code)) {
      showMessage(r.type, r.message);
      return;
    }
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors de la récupération des versions favorites (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
    return;
  }

  /** Par défaut on affiche pas de version */
  $('#js-modal-version-statut').html(`<span class="option-false"><strong>Désactivée.</strong></span>`);

  /** On a une version ? */
  let n = 1, m, lignes, ligne, debut, fin;

  if (r.statut.favori_version && r.favori_version.length > 0)
  {
    $('#js-modal-version-statut').html(`<span class="option-true"><strong>Activée.</strong></span>`);

    $(SELECTEUR_JS_ACCORDION).html('');
    r.favori_version.forEach(o =>
    {
      for (const [key, value] of Object.entries(o)) {
        debut = `
              <li class="accordion-item" data-accordion-item>
                <a href="#" class="accordion-title open-sans accordion-custom">${ key }</a>
                <div class="accordion-content" data-tab-content>
                <table><thead><tr>
                  <th width="50" scope="col" class="open-sans text-left">N°</th>
                  <th scope="col" class="open-sans text-center">version</th>
                  <th scope="col" class="open-sans text-center">Action</th>
                </tr></thead><tbody class="open-sans">`;
        lignes = '';
        m = 1;
        value.forEach(e =>
        {
          ligne = `
            <tr id="ligne-version-${ n }${ m }">
              <td class="preference-compteur-tableau">${ m }</td>
              <td id="version-${ n }${ m }" class="preference-ligne-tableau" data-index="${ Number(n) - 1 }" data-key="${ key }">${ e }</td>
              <td id="poubelle-version-${ n }${ m }" class="js-poubelle text-center">${ poubelleSVG }</td>
            </tr>`;
          lignes = lignes + ligne;
          m = m + 1;
        });

        fin = `</tbody></table></div></li>`;
        n = n + 1;
        $(SELECTEUR_JS_ACCORDION).append(debut + lignes + fin);
      }
    });
  }

  /** On ouvre la fenêtre modal */
  modalSafe.open('#modal-preference-version');

  /** On initialise l'accordéon */
  $(SELECTEUR_JS_ACCORDION).foundation('_init');

  /** On récupère l'ID de la ligne que l'on veut supprimer */
  $('.js-poubelle').on('click', async e_1 =>
  {
    const tempoId = $(e_1.currentTarget).attr('id');
    const id = tempoId.split("-");

    /** On prépare les données avant l'appel Ajax */
    const t = document.getElementById(`version-${ id[2] }`);
    const mavenKey = t.dataset.key;
    const index = Number(t.dataset.index);
    const versionLabel = $(`#version-${ id[2] }`).text();

    const data_1 = { index, mavenKey, version: versionLabel };

    const options_1 = {
      /** On appel le service de suppression de la version favorite */
      url: `${ serveur() }/api/secure/preference/version/delete`,
      type: 'POST',
      dataType: 'json',
      data: JSON.stringify(data_1),
      contentType: content_type,
      headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
    };

    try {
      const r_1 = await $.ajax(options_1);
      const errorCodes = [http_400, http_401, http_403, http_404, http_500];
      if (errorCodes.includes(r_1.code)) {
        showMessage(r_1.type, r_1.message);
        return;
      }
      $(`#ligne-version-${ id[2] }`).hide();
      showMessage('success', 'La version a bien été supprimée des favoris.');
      setTimeout(() => { hideMessage(); }, 5000);
    } catch (error) {
      const message = "Une erreur inattendue s'est produite lors de la suppression de la version (Erreur 500).";
      const trace = prepareTechnicalDetails(error);
      if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
        showMessage(trace.type, trace.message);
        return;
      }
      showMessage('critical', message, trace);
    }
  });
}

/** On ferme '#modal-preference-version' */
$('#bouton-fermer-preference-version').on('click', () => {
  modalSafe.close('#modal-preference-version');
});

/**
 * [Description for projet]
 * Modifier la liste des projets
 *
 * @return void
 *
* @author    Laurent HADJADJ <laurent_h@me.com>
* @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const projet = async function(){
  /** on récupère les préférences */
  const data = { category: 'suivi_projet' }
  const options = {
    url: `${serveur()}/api/secure/preference/category`,
    type: 'GET',
    dataType: 'json',
    contentType: content_type,
    headers: {
        'X-API-Custom-403': 'true',
        'X-Internal-Front': 'front-app'
      },
    data,
  };

  let r;
  try {
    r = await $.ajax(options);
    const errorCodes = [http_400, http_401, http_403, http_404, http_500];
    if (errorCodes.includes(r.code)) {
      showMessage(r.type, r.message);
      return;
    }
  } catch (error) {
    const message = "Une erreur inattendue s'est produite lors de la récupération des projets suivis (Erreur 500).";
    const trace = prepareTechnicalDetails(error);
    if (typeof(trace) === 'object' && trace.message && trace.code && trace.type) {
      showMessage(trace.type, trace.message);
      return;
    }
    showMessage('critical', message, trace);
    return;
  }

  $('#js-modal-projet-statut').html(`<output class="option-false"><strong>Désactivée.</strong></output>`);

  /** On a un favori */
  if (r.statut.suivi_projet && r['suivi_projet'].length > 0)
  {
    $('#js-modal-projet-statut').html(`<output class="option-true"><strong>Activée.</strong></output>`);

    /** On construit la liste des projets */
    $(SELECTEUR_TABLEAU_LISTE_PROJET).html('');
    let n = 1, zero = '';

    r.suivi_projet.forEach(l =>
    {
      if (n < 10)
      {
        zero = '0';
      }

      $(SELECTEUR_TABLEAU_LISTE_PROJET).append('<tr>');
      $(SELECTEUR_TABLEAU_LISTE_PROJET).append(`<td class="preference-compteur-tableau">${zero}${n}</td>`);
      $(SELECTEUR_TABLEAU_LISTE_PROJET).append(`<td class="preference-ligne-tableau">${l}</td>`);
      $(SELECTEUR_TABLEAU_LISTE_PROJET).append('</tr>');
      n = n + 1;
    });
  } else
  {
    if (r['suivi_projet'].length > 0)
    {
      /** On construit la liste des projets */
      $(SELECTEUR_TABLEAU_LISTE_PROJET).html('');
      let n_1 = 1, zero_1 = '';
      r.suivi_projet.forEach(l_1 =>
      {
        if (n_1 < 10)
        {
          zero_1 = '0';
        }
        $(SELECTEUR_TABLEAU_LISTE_PROJET).append('<tr>');
        $(SELECTEUR_TABLEAU_LISTE_PROJET).append(`<td class="preference-compteur-tableau">${zero_1}${n_1}</td>`);
        $(SELECTEUR_TABLEAU_LISTE_PROJET).append(`<td class="preference-ligne-tableau">${l_1}</td>`);
        $(SELECTEUR_TABLEAU_LISTE_PROJET).append('</tr>');
        n_1 = n_1 + 1;
      });
    }
  }
  /** On ouvre la fenêtre modal */
  modalSafe.open('#modal-preference-projet');
}

/** On ferme '#modal-preference-projet' */
$('#bouton-fermer-preference-projet').on('click', () => {
  modalSafe.close('#modal-preference-projet');
});

/*************** ÉVÉNEMENT *************/
/**
 * Description
 * On active ou pas les favoris
 */
$('#js-switch-favori').on('click', ()=> {
  const ouinon = $('#js-switch-favori').is(':checked');
  if (ouinon === true) {
    /** on active l'option */
    void modifierStatut(true, 'favori_projet');
  } else {
    /** on désactive l'option */
    void modifierStatut(false, 'favori_projet');
  }
});

/**
 * Description
 * On active ou pas le suivi des projets
 */
$('#js-switch-projet').on('click', ()=> {
  const ouinon = $('#js-switch-projet').is(':checked');
  if (ouinon === true) {
    /** on active l'option */
    void modifierStatut(true, 'suivi_projet');
  } else {
    /** on désactive l'option */
    void modifierStatut(false, 'suivi_projet');
  }
});

/**
 * Description
 * On active ou pas les versions favorites
 */
$('#js-switch-version').on('click', ()=> {
  const ouinon = $('#js-switch-version').is(':checked');
  if (ouinon===true) {
    /** on active l'option */
    void modifierStatut(true, 'favori_version');
  } else {
    /** on désactive l'option */
    void modifierStatut(false, 'favori_version');
  }
});

/**
 * Description
 * On bascule la présentation de la page Projet (tuiles / 3 colonnes)
 */
$('#js-switch-presentation').on('click', ()=> {
  const ouinon = $('#js-switch-presentation').is(':checked');
  if (ouinon === true) {
    /** on active l'option (présentation en tuiles) */
    void modifierStatut(true, 'presentation_projet');
  } else {
    /** on désactive l'option (présentation classique en 3 colonnes) */
    void modifierStatut(false, 'presentation_projet');
  }
});

/*************** Main du programme **************/

/** Affiche les informations de la catégorie */
$('.js-preference-information').on('click', e=> {
  /** On récupère l'ID du bouton. */
  switch(e.currentTarget.id) {
    case 'js-projet':
      void projet();
      break;
    case 'js-favori':
      void favori();
      break;
    case 'js-version':
      void version();
      break;
    default:
      sessionStorage.setItem('ma_moulinette_info', "Je n'ai pas trouvé la lumière.");
  }

});
