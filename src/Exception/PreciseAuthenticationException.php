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
 * Sous-classe marqueur levée par CustomAuthenticator pour les messages "précis"
 * (compte désactivé/inexistant, annuaire indisponible, compte en attente
 * d'habilitation), distincte des messages génériques volontairement imprécis
 * ("Identifiant ou mot de passe incorrect"). onAuthenticationFailure() route
 * les 2 familles vers 2 affichages différents (flash détaillé vs bloc générique).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class PreciseAuthenticationException extends CustomUserMessageAuthenticationException
{
    /** Pour faire plaisir à SonarQube */
}
