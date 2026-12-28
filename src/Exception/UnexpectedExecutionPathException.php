<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2024-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Exception;

use RuntimeException;

/**
 * Levée dans une branche normalement inatteignable (garde defensive), pour que
 * PHPStan et un reviewer voient explicitement qu'elle ne doit jamais s'exécuter.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
*/
class UnexpectedExecutionPathException extends RuntimeException
{
  /** Pour faire plaisir à SonarQube  */
}
