/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *
 *  Entry JS pour /semgrep/importer — select2 sur le sélecteur de projet,
 *  options déjà rendues côté serveur (pas d'appel AJAX, périmètre déjà
 *  filtré par SemgrepPageController::mesProjetsAccessibles()).
 *
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

/** Import des dépendances */
import 'foundation-sites/dist/css/foundation.min.css';
import 'motion-ui/dist/motion-ui.css';
import '../../../styles/common/common.css';
import '../../../styles/common/police.css';
import '../../../styles/common/select2.min.css';
import '../../../styles/mon-application/semgrep.css';

import '../../select2/select2.min.js';
import '../../select2/i18n/fr.js';

/** Intégration de jQuery */
import $ from 'jquery';
globalThis.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';
import { modalSafe } from '../../common/safeModal.js';

$(function () {
  $('#semgrep-maven-key').select2({
    placeholder: '-- Sélectionner un projet --',
    width: '100%',
    allowClear: true,
    language: 'fr',
  });

  /** Ouverture/fermeture de la modale des consignes de génération du rapport. */
  $('#bouton-ouvrir-semgrep-consignes').on('click', function () {
    modalSafe.open('#modal-semgrep-consignes');
  });
  $('#bouton-fermer-semgrep-consignes').on('click', function () {
    modalSafe.close('#modal-semgrep-consignes');
  });

  /** Affiche le nom (et la taille) du fichier choisi, l'input natif étant masqué. */
  $('#semgrep-rapport').on('change', function () {
    const fichier = this.files && this.files.length > 0 ? this.files[0] : null;
    const texte = fichier === null
      ? 'Aucun fichier choisi'
      : `${fichier.name} (${(fichier.size / 1024).toFixed(1)} Ko)`;
    $('#semgrep-rapport-nom').text(texte);
  });
});
