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

import $ from 'jquery';

/** Saisie d'un code à 6 chiffres, une case par chiffre (.otp-digit dans un conteneur). */

/** Ne garde que des chiffres, pour la saisie ou le collage dans les cases du code. */
export function otpSeulementDesChiffres(valeur) {
  return (valeur || '').replace(/\D/g, '');
}

/** Concatène la valeur des 6 cases d'un groupe de saisie OTP. */
export function otpValeur(selecteurGroupe) {
  return $(`${selecteurGroupe} .otp-digit`).map(function () { return this.value; }).get().join('');
}

/** Vide les 6 cases d'un groupe de saisie OTP. */
export function otpReinitialiser(selecteurGroupe) {
  $(`${selecteurGroupe} .otp-digit`).val('');
}

/** Saisie (avance auto), retour arrière (recule auto) et collage du code sur les 6 cases d'un groupe OTP. */
export function cablerGroupeOtp(selecteurGroupe) {
  const $cases = $(`${selecteurGroupe} .otp-digit`);

  $cases.on('input', function () {
    this.value = otpSeulementDesChiffres(this.value).slice(0, 1);
    if (this.value && this.nextElementSibling) {
      this.nextElementSibling.focus();
    }
  });

  $cases.on('keydown', function (event) {
    if (event.key === 'Backspace' && !this.value && this.previousElementSibling) {
      this.previousElementSibling.focus();
    }
  });

  $cases.on('paste', function (event) {
    event.preventDefault();
    const chiffres = otpSeulementDesChiffres(
      (event.originalEvent.clipboardData || globalThis.clipboardData).getData('text')
    ).slice(0, $cases.length);
    $cases.each(function (index) { this.value = chiffres[index] || ''; });
    const derniereCaseRemplie = $cases.get(Math.min(chiffres.length, $cases.length) - 1);
    if (derniereCaseRemplie) { derniereCaseRemplie.focus(); }
  });
}
