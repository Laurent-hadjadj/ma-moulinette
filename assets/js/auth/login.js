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
import '../../styles/common/common.css';
import '../../styles/common/police.css';
import '../../styles/auth/login.css';

/** Intégration de jquery */
import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../common/foundation.js';

import browserUpdate from 'browser-update';

/** Saisie du code à 6 chiffres (cases OTP) - pages /2fa et /mfa/reenrolement. */
import { otpValeur, cablerGroupeOtp } from './otp.js';

/** Appels AJAX de la page de ré-enrôlement MFA obligatoire (/mfa/reenrolement). */
import { http_200, http_400, http_422, http_500, content_type } from '../common/constante.js';
import { serveur } from '../common/properties.js';
import { showMessage, prepareTechnicalDetails } from '../common/messageHelper.js';

/* Vérification du navigateur */
const configurationOptions = {
  required: { i: 11, e: -3, c: -3, f: -3, o: -3, s: -3 },
  insecure: true,
  unsupported: true,
  api: 2026.6,
  reminder: 24 };

/* Chargement de browser update */
browserUpdate([configurationOptions]);

/* Execution automatique */
$(function () {
  const showClass = 'show';

  $('input').on('checkval', function () {
    const label = $(this).prev('label');
    if (this.value !== '') {
      label.addClass(showClass);
    } else {
      label.removeClass(showClass);
    }
  }).on('keyup', function () {
    $(this).trigger('checkval');
  });
});

const input = document.getElementById('login');

// #login n'existe pas sur /2fa (page de challenge MFA), qui charge ce même bundle JS.
if (input) {
  input.addEventListener('input', () => {
      if (input.value.includes('@')) {
          input.setCustomValidity('');
      } else if (input.value.match(/^[a-zA-Z0-9._-]+$/)) {
          input.setCustomValidity('');
      } else {
          input.setCustomValidity('Identifiant invalide');
      }
  });
}

/*
  Switch actions
*/
$('.afficher-masquer').on('click', function () {
  const $input = $(this).prev('input');
  const $button = $(this);
  const isPassword = $input.attr('type') === 'password';
  // Changer le type
  $input.attr('type', isPassword ? 'text' : 'password');

  // Mise à jour des attributs d'accessibilité
  $button.attr('aria-pressed', !isPassword);
  $button.attr('aria-label', isPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
  $button.text(isPassword ? 'Masquer' : 'Afficher');

  return false;
});

/** Code de la page de challenge /2fa : 6 cases visuelles, synchronisées dans le
 * champ réel au moment de la soumission (le serveur ne connaît que ce champ). */
const groupeOtp2fa = '#code-2fa-otp';
if (document.querySelector(groupeOtp2fa)) {
  cablerGroupeOtp(groupeOtp2fa);
  $(groupeOtp2fa).closest('form').on('submit', function () {
    document.getElementById('_auth_code').value = otpValeur(groupeOtp2fa);
  });
}

/** Page de ré-enrôlement MFA obligatoire (/mfa/reenrolement) : démarre
 * automatiquement l'enrôlement (pas de bouton "Activer", aucune échappatoire),
 * puis redirige vers l'accueil une fois le nouveau code confirmé. */
const groupeOtpReenrolement = '#reenrolement-code-otp';
if (document.querySelector(groupeOtpReenrolement)) {
  cablerGroupeOtp(groupeOtpReenrolement);

  void (async function demarrerReenrolement() {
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
        $('#reenrolement-message').html(t.message);
        return;
      }
      $('#reenrolement-qr-code').html(t.qr_svg);
      $('#reenrolement-cle-manuelle').text(t.secret);
    } catch (error) {
      const trace = prepareTechnicalDetails(error);
      showMessage('critical', "Une erreur critique inconnue est survenue (Erreur 500).", trace);
    }
  })();

  $('#bouton-reenrolement-confirmer').on('click', async function () {
    const code = otpValeur(groupeOtpReenrolement);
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
        $('#reenrolement-message').html(t.message);
        return;
      }
      globalThis.location.href = serveur() + '/accueil';
    } catch (error) {
      const trace = prepareTechnicalDetails(error);
      showMessage('critical', "Une erreur critique inconnue est survenue (Erreur 500).", trace);
    }
  });
}
