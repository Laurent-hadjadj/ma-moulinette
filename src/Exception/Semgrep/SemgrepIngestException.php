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
 * [Description SemgrepIngestException]
 *
 * Toute défaillance d'ingestion d'un rapport Semgrep déjà décodé (JSON
 * racine inattendu, bloc "results" absent) — le décodage lui-même est
 * couvert par SemgrepReportDecodeException, levée plus tôt.
 */
class SemgrepIngestException extends \RuntimeException
{
}
