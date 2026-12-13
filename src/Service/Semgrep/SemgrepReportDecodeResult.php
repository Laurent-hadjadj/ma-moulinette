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

namespace App\Service\Semgrep;

/**
 * [Description SemgrepReportDecodeResult]
 *
 * DTO immuable résultat de SemgrepReportDecoder::decode(). `results` ne contient que les
 * entrées syntaxiquement exploitables (check_id/path/start.line/end.line/extra.message/extra
 * .severity présents) — une entrée malformée est ignorée plutôt que de faire échouer tout
 * le rapport.
 */
final readonly class SemgrepReportDecodeResult
{
    /**
     * @param array<int, array<string, mixed>> $results
     */
    public function __construct(
        public array $results,
        public ?string $semgrepVersion,
        public int $nbRulesErrored,
        public int $decodedSize,
        public int $nbExcludedByDefensiveFilter = 0,
        public ?int $nbRulesChecked = null,
    ) {}
}
