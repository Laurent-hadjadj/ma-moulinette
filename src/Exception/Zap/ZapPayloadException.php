<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Exception\Zap;

/**
 * Exception parente de toute défaillance liée au payload d'un job
 * d'ingestion ZAP (worker `app:zap:process`), même rôle que
 * DcPayloadException : permet au worker de catcher une seule famille tout en
 * gardant la cause précise identifiable via le type concret.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
*/
abstract class ZapPayloadException extends \RuntimeException {}
