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

declare(strict_types=1);

namespace App\Exception\Semgrep;

/**
 * [Description SemgrepReportDecodeException]
 *
 * Exception portant un statut HTTP traduisible directement par le
 * contrôleur en message flash — même pattern que NpmAuditPayloadDecodeException,
 * sans JsonResponse puisque l'upload Semgrep passe par un formulaire de
 * session (humain), pas un endpoint API.
 */
class SemgrepReportDecodeException extends \RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
