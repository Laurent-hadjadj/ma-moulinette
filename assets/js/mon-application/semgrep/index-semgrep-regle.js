/**
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *
 *  Entry JS pour la page /semgrep/.../regle/{code}. Cocher une occurrence
 *  (passage non-coché -> coché) ouvre une modale qui impose un commentaire +
 *  un motif avant d'envoyer le formulaire réel ; décocher soumet directement
 *  (retirer un faux positif ne nécessite pas de justification). « Tout
 *  cocher »/« Tout décocher » appliquent le même principe à toutes les
 *  occurrences de la règle, avec un seul commentaire/motif partagé.
 *
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

import 'foundation-sites/dist/css/foundation.min.css';
import 'motion-ui/dist/motion-ui.css';
import '../../../styles/common/common.css';
import '../../../styles/common/police.css';
import '../../../styles/mon-application/semgrep.css';

import $ from 'jquery';
window.$ = $;

import 'what-input';
import 'foundation-sites';
import 'motion-ui';

import '../../common/foundation.js';
import { modalSafe } from '../../common/safeModal.js';

/** Contexte de la modale en cours : soit une occurrence unique, soit le lot complet. */
let pendingContext = null;

const SELECTEUR_SEMGREP_FP_CHECKBOX = '.semgrep-fp-checkbox';

/**
 * [Description for openModal]
 *
 * @param string cible
 * @param string context
 *
 * @return mixed
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const openModal = function(cible, context) {
    pendingContext = context;
    document.getElementById('semgrep-fp-modal-cible').textContent = cible;
    document.getElementById('semgrep-fp-modal-motif').value = '';
    document.getElementById('semgrep-fp-modal-comment').value = '';
    document.getElementById('semgrep-fp-modal-erreur').classList.add('hide');
    modalSafe.open('#modal-semgrep-faux-positif');
}

const closeModal = function() {
    pendingContext = null;
    modalSafe.close('#modal-semgrep-faux-positif');
}

$(function () {
    /** Case à cocher individuelle : la modale ne s'ouvre qu'en cochant, et non pas en décochant. */
    $(SELECTEUR_SEMGREP_FP_CHECKBOX).on('click', function (event) {
        const checkbox = event.currentTarget;
        // Le navigateur a déjà basculé checkbox.checked avant ce handler. On annule toujours ce
        // basculement visuel immédiat : l'état réel n'est appliqué qu'après rechargement de page
        // suite à la réponse serveur, jamais en JS seul. Un seul gestionnaire pour les deux sens
        // (pas de handler 'change' séparé) : remettre checked=false ici depuis le sens "cocher" ne
        // doit pas re-déclencher un second traitement pour le sens "décocher".
        const vientDeCocher = checkbox.checked;
        checkbox.checked = !vientDeCocher;

        if (vientDeCocher) {
            openModal(checkbox.dataset.file, { type: 'single', checkbox });
            return;
        }

        const form = document.getElementById(`semgrep-fp-form-${checkbox.dataset.findingId}`);
        if (!form) { return; }
        form.querySelector('.semgrep-fp-value').value = '0';
        form.submit();
    });

    $('#bouton-semgrep-tout-cocher').on('click', () => {
        openModal('Toutes les occurrences de cette règle', { type: 'bulk' });
    });

    $('#bouton-semgrep-tout-decocher').on('click', () => {
        const ids = Array.from(document.querySelectorAll(SELECTEUR_SEMGREP_FP_CHECKBOX)).map((cb) => cb.dataset.findingId);
        submitBulk(ids, '0', null, null);
    });

    $('#bouton-annuler-semgrep-faux-positif').on('click', () => {
        closeModal();
    });

    $('#bouton-confirmer-semgrep-faux-positif').on('click', () => {
        const motif = document.getElementById('semgrep-fp-modal-motif').value.trim();
        const comment = document.getElementById('semgrep-fp-modal-comment').value.trim();

        if (motif === '' || comment === '') {
            document.getElementById('semgrep-fp-modal-erreur').classList.remove('hide');
            return;
        }

        if (pendingContext?.type === 'single') {
            const { checkbox } = pendingContext;
            const form = document.getElementById(`semgrep-fp-form-${checkbox.dataset.findingId}`);
            form.querySelector('.semgrep-fp-value').value = '1';
            form.querySelector('.semgrep-fp-comment').value = comment;
            form.querySelector('.semgrep-fp-motif').value = motif;
            form.submit();
        } else if (pendingContext?.type === 'bulk') {
            const ids = Array.from(document.querySelectorAll(SELECTEUR_SEMGREP_FP_CHECKBOX)).map((cb) => cb.dataset.findingId);
            submitBulk(ids, '1', comment, motif);
        } else {
            console.warn('Confirmation de faux positif sans contexte (single/bulk) défini.', pendingContext);
        }

        closeModal();
    });
});

/**
 * [Description for submitBulk]
 * Remplit et soumet le formulaire de bascule groupée, avec la liste des
 * findingIds injectée comme inputs hidden dynamiques.
 *
 * @param {string[]} ids
 * @param {string} value
 * @param {string|null} comment
 * @param {string|null} motif
 *
 * @return mixed
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
const submitBulk = function(ids, value, comment, motif) {
    if (ids.length === 0) { return; }

    document.getElementById('semgrep-fp-bulk-value').value = value;
    document.getElementById('semgrep-fp-bulk-comment').value = comment || '';
    document.getElementById('semgrep-fp-bulk-motif').value = motif || '';

    const container = document.getElementById('semgrep-fp-bulk-ids');
    container.innerHTML = '';
    ids.forEach((id) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'findingIds[]';
        input.value = id;
        container.appendChild(input);
    });

    document.getElementById('semgrep-fp-bulk-form').submit();
}
