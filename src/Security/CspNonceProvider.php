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

namespace App\Security;

/**
 * Une seule valeur de nonce par requête, partagée entre le rendu Twig
 * (App\Twig\NonceAwareImportMapRenderer) et l'en-tête Content-Security-Policy
 * (App\EventSubscriber\SecurityHeadersSubscriber, qui détaille le pourquoi) —
 * les deux doivent porter la même valeur pour que le navigateur autorise les
 * scripts inline générés par asset-mapper.
 *
 * @author      Laurent HADJADJ <laurent_h@me.com>
 * @copyright   Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class CspNonceProvider
{
    private ?string $nonce = null;

    /**
     * @return string
     *
     * @author      Laurent HADJADJ <laurent_h@me.com>
     * @copyright   Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function getNonce(): string
    {
        return $this->nonce ??= bin2hex(random_bytes(16));
    }
}
