<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Exception;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * [Description PreciseAuthenticationException]
 *
 * MODIF 2026-12-02 : sous-classe marqueur, levée par CustomAuthenticator pour les messages "précis"
 * (compte désactivé, compte inexistant, annuaire d'entreprise indisponible, compte créé en attente
 * d'habilitation) - distincte des messages génériques ("Identifiant ou mot de passe incorrect",
 * volontairement imprécis). CustomAuthenticator::onAuthenticationFailure() route ces 2 familles
 * vers 2 mécanismes d'affichage différents : flash (`addFlash`, plus de place pour un message long
 * et détaillé) pour celle-ci, bloc d'erreur générique existant pour l'autre.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class PreciseAuthenticationException extends CustomUserMessageAuthenticationException
{
    /** Pour faire plaisir à SonarQube */
}
