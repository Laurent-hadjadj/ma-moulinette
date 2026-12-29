/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

/** Intégration de jquery */
import $ from 'jquery';
window.$ = $;

/** On importe les constantes */
import { http_200, http_400, http_422, http_500, un, content_type } from '../common/constante.js';

/* On importe les paramètres serveur. */
import { serveur } from '../common/properties.js';

/** La gestion des messagesJS */
import { showMessage, prepareTechnicalDetails } from '../common/messageHelper.js';

/** Gestion des modales zurb foundation compatible WCAG  */
import { modalSafe } from '../common/safeModal.js';

/** Saisie du code à 6 chiffres (cases OTP) - partagé avec la page de challenge /2fa. */
import { otpValeur, otpReinitialiser, cablerGroupeOtp } from './otp.js';

const SELECTEUR_JS_RESET_PASSWORD = '#js-reset-password';
const SELECTEUR_MISE_A_JOUR_MESSAGE = '#mise-a-jour-message';
const MESSAGE_ERREUR_CRITIQUE_500 = "Une erreur critique inconnue est survenue (Erreur 500).";
const SELECTEUR_MES_AVATARS = '#mes-avatars';
const SELECTEUR_MODAL_INFORMATION_UTILISATEUR = '#modal-information-utilisateur';
const SELECTEUR_THUMBNAIL = '.thumbnail';
const SELECTEUR_MFA_CODE_CONFIRMATION = '#mfa-code-confirmation';
const SELECTEUR_MFA_DESACTIVER_CODE = '#mfa-desactiver-code';
const SELECTEUR_MODAL_MFA = '#modal-mfa';
const DATA_MFA_ENABLED = 'mfa-enabled';
const SELECTEUR_MFA_MESSAGE = '#mfa-message';
const SELECTEUR_BOUTON_OUVRIR_MFA = '#bouton-ouvrir-mfa';

// Initialisation de l'état du switch à l'ouverture
const mon_switch_password = $(SELECTEUR_JS_RESET_PASSWORD);
const $r = document.getElementById('js-reset-password');
const init = $r.dataset.resetPassword;

if (init >= un) {
  const $r = $(SELECTEUR_JS_RESET_PASSWORD);
  $r.prop('checked', true);
  $r.attr('aria-checked', 'true');
}
/**
 * description
 * On active ou non la mise à jour du mot de passe.
 *
 * MODIF 2026-07-19 : `$.ajax()` était appelé sans `await` dans un handler non
 * async — `t` valait l'objet jqXHR (pas la réponse JSON), donc `t.code`
 * valait toujours `undefined` : la branche d'erreur (400/500) ne se
 * déclenchait jamais, quelle que soit la réponse réelle du serveur.
 *
 * @type {"#js-reset-password"}
 */
$(SELECTEUR_JS_RESET_PASSWORD).on('click', async function () {
  let data = {}, reset_password = 0;

  /** On efface les messages */
  $(SELECTEUR_MISE_A_JOUR_MESSAGE).html('');

  const oui_non = $(SELECTEUR_JS_RESET_PASSWORD).is(':checked');

  // Mise à jour de l'attribut aria-checked
  mon_switch_password.attr('aria-checked', oui_non ? 'true' : 'false');

  /** Par défaut on bloque la mise à jour du mot de passe. */
  data = { reset_password };
  if (oui_non === true) {
    data = { 'reset_password': 1 };
    reset_password = 1
  }

  /** On prépare les paramètres pour l'appel de l'API */
  const options = {
      url:  serveur() + `/api/secure/mot-de-passe/mise-a-jour`,
      method: 'POST',
      dataType: 'json',
      data: JSON.stringify(data),
      contentType: content_type,
      headers: {
          'X-API-Custom-403': 'true',
          'X-Internal-Front': 'front-app'
      }
  };

  try {
    const t = await $.ajax(options);
    if (Number(t.code) === http_400 || Number(t.code) === http_500){
        $(SELECTEUR_MISE_A_JOUR_MESSAGE).html(t.message)
        return;
      }
      const r = document.getElementById('js-reset-password');
      r.dataset.resetPassword = reset_password;

      const message = '<span class="open-sans color-rouge">📌Vous devez vous reconnecter pour changer votre mot de passe.</span>';
      if (reset_password===1) {
        $(SELECTEUR_MISE_A_JOUR_MESSAGE).html(message);
      } else {
        $(SELECTEUR_MISE_A_JOUR_MESSAGE).html('');
      }
    } catch(error) {
    const trace = prepareTechnicalDetails(error);
    const message = MESSAGE_ERREUR_CRITIQUE_500;
    showMessage('critical', message, trace);
  }
});

/**
 * [Description for changeMe]
 *
 * @return void
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const changeMe = async function(avatar){
  /**
    * MODIF 2026-09-14 : `contentType,` (raccourci ES6)
    * référençait une variable inexistante (seul `content_type` est importe) :
    * ReferenceError immédiat, hors du try/catch, a chaque clic sur un avatar
    * -> aucune requête envoyée, aucun changement visuel. Meme bug que celui
    * corrige le 2026-07-19 sur le handler mot-de-passe : `$.ajax()` sans
    * `await`. Le bloc catch référençait en plus `t`/`trace`/`erreur` hors de
    * portée ou jamais déclarés. */
  const data = { avatar };
  const options = {
    url: serveur() + `/api/secure/utilisateur/change-me`,
    method: 'POST',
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

    if (Number(t.code) !== http_200){
      const hasTrace = !!t.trace;
      const trace = hasTrace ? prepareTechnicalDetails(t.trace) : null;
      showMessage(t.type, t.message, trace);
      modalSafe.close(SELECTEUR_MES_AVATARS);
      modalSafe.open(SELECTEUR_MODAL_INFORMATION_UTILISATEUR);
      return;
    }
    showMessage('info', t.message, null);
    modalSafe.close(SELECTEUR_MES_AVATARS);
    modalSafe.open(SELECTEUR_MODAL_INFORMATION_UTILISATEUR);
  } catch (error) {
    if (typeof error === 'object') {
      sessionStorage.setItem('ma_moulinette_error', `Erreur inattendue : ${JSON.stringify(error, null, 2)}`);
    } else {
      sessionStorage.setItem('ma_moulinette_error', `Erreur inattendue : ${error}`);
    }

    // Gestion d'erreurs génériques
    const trace = prepareTechnicalDetails(error);
    const message = `Une erreur inattendue est survenue (Erreur 500).`;
    showMessage('critical', message, trace);
    modalSafe.close(SELECTEUR_MES_AVATARS);
    modalSafe.open(SELECTEUR_MODAL_INFORMATION_UTILISATEUR);
  }
}

/** On ouvre la modale des informations personnelles (icône ⚙️ du bandeau) */
$('#bouton-ouvrir-information-utilisateur').on('click', function () {
  modalSafe.open(SELECTEUR_MODAL_INFORMATION_UTILISATEUR);
});

/** On ouvre la modale des avatars */
$('#bouton-changer-avatar').on('click', function () {
  modalSafe.open(SELECTEUR_MES_AVATARS);
});

/** On ferme proprement la modale */
$('#bouton-fermer-information-utilisateur').on('click', function () {
  modalSafe.close(SELECTEUR_MODAL_INFORMATION_UTILISATEUR);
});

/** On ferme la modale des avatars sans en choisir un */
$('#bouton-fermer-mes-avatars').on('click', function () {
  modalSafe.close(SELECTEUR_MES_AVATARS);
});

/**
 * Charge les avatars d'une galerie lors de son ouverture.
 *
 * @param {HTMLElement} contenu
 * @return void
 */
function chargerAvatarsGalerie(contenu, titre) {
    if (!(contenu instanceof HTMLElement)) {
        return;
    }

    const images = [...contenu.querySelectorAll('img[data-src]')];

    // Aucun chargement à effectuer.
    if (images.length === 0) {
        return;
    }

    // Évite de créer plusieurs spinners pour le même panneau.
    let spinner = titre.querySelector('.avatar-loading-spinner');

    if (!spinner) {
        spinner = document.createElement('span');
        spinner.className = 'avatar-loading-spinner';
        spinner.setAttribute('role', 'status');
        spinner.setAttribute('aria-label', 'Chargement des avatars');
        titre.appendChild(spinner);
    }

    let restantes = images.length;

    const terminerChargement = () => {
        restantes--;

        if (restantes <= 0) {
            spinner.remove();
        }
    };

    images.forEach((image) => {
        const source = image.getAttribute('data-src');

        if (!source) {
            terminerChargement();
            return;
        }

        image.addEventListener('load', terminerChargement, { once: true });
        image.addEventListener('error', terminerChargement, { once: true });

        image.src = source;
        image.removeAttribute('data-src');

        // Gère également les images servies immédiatement depuis le cache.
        if (image.complete) {
            terminerChargement();
        }
    });
}

/**
 * Foundation déclenche down.zf.accordion lors de l'ouverture
 * d'un panneau. On identifie le panneau depuis la cible de l'événement.
 */
$('#ajouter-mes-avatars').on('click', '.accordion-title', function () {
    const panneau = this
        .closest('.accordion-item')
        ?.querySelector('.accordion-content');

    if (panneau) {
        chargerAvatarsGalerie(panneau, this);
    }
});

$(SELECTEUR_THUMBNAIL).on('click', function(){
  selectAvatar(this);
});

/**
 * [Description for selectAvatar]
 * Validation du choix de l'avatar (souris ET clavier).
 *
 * MODIF 2026-09-14 : les vignettes ne recevaient
 * aucun retour visuel au clic/focus (cf. common.css .thumbnail.selected).
 * On pose ici la classe et l'attribut aria-pressed sur la vignette choisie.
 *
 * @param {HTMLElement} el
 * @return void
 */
const selectAvatar = function (el) {
  const $el = $(el);
  const theme = $el.data('theme');
  const image = $el.data('image');
  const src = $el.attr('src') || $el.attr('data-src');
  const assets = `${theme}/${image}`;

  $(SELECTEUR_THUMBNAIL).removeClass('selected');
  $('.avatar-choice').attr('aria-pressed', 'false');

  $el.addClass('selected');
  $el.closest('.avatar-choice').attr('aria-pressed', 'true');

  $('#ajouter-mon-avatar').prop('src', src);

  const data = document.getElementById('ajouter-mon-avatar');
  data.dataset.theme = theme;
  data.dataset.image = image;

  $('#registration_form_avatar').val(assets);

  void changeMe(assets);
};

/** Activation clavier (Entrée / Espace) : un <img role="button"> n'active pas
 * nativement au clavier, contrairement à un vrai <button>. */
$(SELECTEUR_THUMBNAIL).on('keydown', function(event){
  if (event.key === 'Enter' || event.key === ' ' || event.key === 'Spacebar') {
    event.preventDefault();
    selectAvatar(this);
  }
});

/** Double authentification (MFA) - non obligatoire, self-service. */

cablerGroupeOtp(SELECTEUR_MFA_CODE_CONFIRMATION);
cablerGroupeOtp(SELECTEUR_MFA_DESACTIVER_CODE);

/** Remet la modale MFA dans l'état correspondant au statut actuel (activé/désactivé). */
function afficherEtatMfa() {
  const actif = $(SELECTEUR_MODAL_MFA).data(DATA_MFA_ENABLED) == un;
  $('#mfa-etat-actif').prop('hidden', !actif);
  $('#mfa-etat-inactif').prop('hidden', actif);
  $('#mfa-enrolement').prop('hidden', true);
  otpReinitialiser(SELECTEUR_MFA_CODE_CONFIRMATION);
  otpReinitialiser(SELECTEUR_MFA_DESACTIVER_CODE);
  $(SELECTEUR_MFA_MESSAGE).html('');
}

$(SELECTEUR_BOUTON_OUVRIR_MFA).on('click', function () {
  afficherEtatMfa();
  modalSafe.open(SELECTEUR_MODAL_MFA);
});

$('#bouton-fermer-mfa').on('click', function () {
  modalSafe.close(SELECTEUR_MODAL_MFA);
});

/** Génère le secret TOTP et affiche le QR code + la clé manuelle. */
$('#bouton-mfa-demarrer').on('click', async function () {
  const options = {
    url: serveur() + `/api/secure/mfa/demarrer`,
    method: 'POST',
    dataType: 'json',
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    }
  };

  try {
    const t = await $.ajax(options);
    if (Number(t.code) !== http_200) {
      $(SELECTEUR_MFA_MESSAGE).html(t.message);
      return;
    }
    $('#mfa-qr-code').html(t.qr_svg);
    $('#mfa-cle-manuelle').text(t.secret);
    $('#mfa-enrolement').prop('hidden', false);
    $(SELECTEUR_MFA_MESSAGE).html('');
  } catch (error) {
    const trace = prepareTechnicalDetails(error);
    showMessage('critical', MESSAGE_ERREUR_CRITIQUE_500, trace);
  }
});

/** Confirme le code saisi et active le MFA si valide. */
$('#bouton-mfa-confirmer').on('click', async function () {
  const code = otpValeur(SELECTEUR_MFA_CODE_CONFIRMATION);
  const options = {
    url: serveur() + `/api/secure/mfa/confirmer`,
    method: 'POST',
    dataType: 'json',
    data: JSON.stringify({ code }),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    }
  };

  try {
    const t = await $.ajax(options);
    if (Number(t.code) === http_400 || Number(t.code) === http_422 || Number(t.code) === http_500) {
      $(SELECTEUR_MFA_MESSAGE).html(t.message);
      return;
    }
    $(SELECTEUR_MODAL_MFA).data(DATA_MFA_ENABLED, 1).attr('data-mfa-enabled', 1);
    $(SELECTEUR_BOUTON_OUVRIR_MFA).html('<span aria-hidden="true">🔐</span> Double authentification (activée)');
    afficherEtatMfa();
    showMessage('info', "✅ La double authentification est activée.", null);
  } catch (error) {
    const trace = prepareTechnicalDetails(error);
    showMessage('critical', MESSAGE_ERREUR_CRITIQUE_500, trace);
  }
});

/** Désactive le MFA après confirmation par un code TOTP valide (jamais le mot de passe seul). */
$('#bouton-mfa-desactiver').on('click', async function () {
  const code = otpValeur(SELECTEUR_MFA_DESACTIVER_CODE);
  const options = {
    url: serveur() + `/api/secure/mfa/desactiver`,
    method: 'POST',
    dataType: 'json',
    data: JSON.stringify({ code }),
    contentType: content_type,
    headers: {
      'X-API-Custom-403': 'true',
      'X-Internal-Front': 'front-app'
    }
  };

  try {
    const t = await $.ajax(options);
    if (Number(t.code) === http_400 || Number(t.code) === http_422 || Number(t.code) === http_500) {
      $(SELECTEUR_MFA_MESSAGE).html(t.message);
      return;
    }
    $(SELECTEUR_MODAL_MFA).data(DATA_MFA_ENABLED, 0).attr('data-mfa-enabled', 0);
    $(SELECTEUR_BOUTON_OUVRIR_MFA).html('<span aria-hidden="true">🔐</span> Double authentification');
    afficherEtatMfa();
    showMessage('info', "✅ La double authentification est désactivée.", null);
  } catch (error) {
    const trace = prepareTechnicalDetails(error);
    showMessage('critical', MESSAGE_ERREUR_CRITIQUE_500, trace);
  }
});
