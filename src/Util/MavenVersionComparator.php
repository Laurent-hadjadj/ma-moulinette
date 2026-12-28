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

namespace App\Util;

/**
 * Comparateur de versions Maven (format `MAJOR.MINOR.PATCH[-qualifier]`).
 *
 * Utilisé par DcScanRepository::findPreviousScanAnyVersion pour déterminer la
 * "version précédente" d'un projet selon une logique semver plutôt que l'ordre
 * d'ingestion (scan_date) : sinon, ingérer v4.2.0 puis v4.1.0 fait pointer le
 * previous_any de v4.2.0 vers v4.0.0 au lieu de v4.1.0, puisque v4.1.0
 * n'existait pas encore en base au moment où v4.2.0 a été indexée.
 *
 * Règles supportées :
 *   - Strip prefix `v` ou `V` (`v3.5.0` traité comme `3.5.0`)
 *   - Comparaison numérique par tuple sur la partie pointée
 *   - Tie-breaker sur le qualifier (après le premier `-`) :
 *       SNAPSHOT < ALPHA* < BETA* < RC* < (vide) = RELEASE = FINAL
 *   - Fallback strcmp si la partie numérique n'est pas parsable
 *     (versions exotiques de type build hash, dates `2024.06.01`, etc.)
 *
 * Pas un parseur complet Maven (Aether/Resolver) : couvre le 95% des cas
 * réels d'un parc Java métier sans dépendance externe.
 */
final class MavenVersionComparator
{
    /**
     * Compare 2 versions a la manière de strcmp / usort.
     * Retourne -1 si $a < $b, 0 si égale, 1 si $a > $b.
     *
     * @param string $a
     * @param string $b
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function compare(string $a, string $b): int
    {
        $parsedA = self::parse($a);
        $parsedB = self::parse($b);

        if ($parsedA === null || $parsedB === null) {
            return strcmp($a, $b) <=> 0;
        }

        // Pad avec 0 si longueurs differentes
        $maxLen = max(count($parsedA['parts']), count($parsedB['parts']));
        for ($i = 0; $i < $maxLen; $i++) {
            $av = $parsedA['parts'][$i] ?? 0;
            $bv = $parsedB['parts'][$i] ?? 0;
            if ($av !== $bv) {
                return $av <=> $bv;
            }
        }

        return self::qualifierRank($parsedA['qualifier'])
            <=> self::qualifierRank($parsedB['qualifier']);
    }

    /**
     * Parse une version Maven en {parts: int[], qualifier: string}.
     * Retourne null si la partie numérique n'est pas un format `digits(.digits)*`.
     *
     * @param string $version
     *
     * @return array{parts: array<int, int>, qualifier: string}|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function parse(string $version): ?array
    {
        $v = trim($version);
        if ($v === '') {
            return null;
        }

        if (preg_match('/^[vV]/', $v)) {
            $v = substr($v, 1);
        }

        $dashPos = strpos($v, '-');
        $numPart   = $dashPos === false ? $v : substr($v, 0, $dashPos);
        $qualifier = $dashPos === false ? '' : strtoupper(substr($v, $dashPos + 1));

        if (!preg_match('/^\d+(\.\d+)*$/', $numPart)) {
            return null;
        }

        $parts = array_map('intval', explode('.', $numPart));
        return ['parts' => $parts, 'qualifier' => $qualifier];
    }

    /**
     * Retourne un rang en fonction de la nature de la version.
     *
     * @param string $q
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function qualifierRank(string $q): int
    {
        if ($q === '' || $q === 'RELEASE' || $q === 'FINAL') {
            return 4;
        }
        if (str_starts_with($q, 'RC')) {
            return 3;
        }
        if (str_starts_with($q, 'BETA')) {
            return 2;
        }
        if (str_starts_with($q, 'ALPHA')) {
            return 1;
        }
        if ($q === 'SNAPSHOT') {
            return 0;
        }
        // Qualifier inconnu : assume stable (rank max).
        return 4;
    }
}
