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

namespace App\Service\DependencyCheck;

/**
 * [Description SocleVersionParser]
 *
 * MODIF 2026-12-02 : normalisation/affichage du socle (parent_label/parent_version du pom.xml).
 *
 * Deux responsabilités distinctes, toutes deux sans dépendance :
 *  - normalizeParentLabel() : certaines CI envoient "groupId:artifactId" (ex. "fr.acme:java-config")
 *    au lieu de l'artifactId seul (ex. "java-config"), un mauvais parsing du pom.xml côté script CI
 *    (cf. mkDocs/docs/ma-moulinette/dependency-check/exploitation.md). Le groupId n'apporte aucune
 *    information utile pour identifier le socle, et crée des doublons dans les sélecteurs (le même
 *    socle apparaît sous 2 libellés différents selon que l'app l'envoie proprement ou non).
 *  - parseVersion() : à l'affichage, l'étiquette "-RELEASE"/".RELEASE" est retirée (bruit visuel), et
 *    toute autre étiquette (SNAPSHOT, RC*, M*, alpha/beta...) est signalée comme non conforme — l'usage
 *    de tout autre chose qu'une RELEASE est interdit en production.
 *
 * Utilisé à l'injection (ApiDependencyCheckUploadController), par le script de correction des données
 * existantes (DcNormalizeParentLabelCommand) et à l'affichage (DependencyCheckPageController).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
final class SocleVersionParser
{
    private function __construct()
    {
        // Classe utilitaire : uniquement des méthodes statiques, jamais instanciée.
    }

    /**
     * [Description for normalizeParentLabel]
     *
     * Ne garde que l'artifactId si $label est de la forme "groupId:artifactId" ; le
     * groupId est sans intérêt pour identifier le socle (cf. commentaire de classe).
     *
     * @param string|null $label
     *
     * @return string|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function normalizeParentLabel(?string $label): ?string
    {
        if ($label === null) {
            return null;
        }
        $trimmed = trim($label);
        if ($trimmed === '') {
            return null;
        }
        if (str_contains($trimmed, ':')) {
            [, $artifact] = explode(':', $trimmed, 2);
            $artifact = trim($artifact);
            return $artifact !== '' ? $artifact : null;
        }
        return $trimmed;
    }

    /**
     * [Description for parseVersion]
     *
     * Sépare une version Maven en base numérique affichable ("simple") et un
     * indicateur de conformité ("is_release_ok") : vrai pour une version nue (sans
     * étiquette) ou étiquetée RELEASE, faux pour toute autre étiquette (SNAPSHOT,
     * RC*, M*, alpha/beta...) — interdit en production.
     *
     * @param string $version
     *
     * @return array{simple: string, is_release_ok: bool}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function parseVersion(string $version): array
    {
        // Version "nue" (ex. "4.2.13") : aucune étiquette, release implicite -> OK.
        if (preg_match('/^\d+(\.\d+)*$/', $version) === 1) {
            return ['simple' => $version, 'is_release_ok' => true];
        }

        // Étiquette RELEASE, séparateur '-' ou '.' (Spring Boot utilise '.'), insensible à la casse.
        if (preg_match('/^(.+?)[.-]release$/i', $version, $matches) === 1) {
            return ['simple' => $matches[1], 'is_release_ok' => true];
        }

        // Toute autre étiquette alphabétique (SNAPSHOT, RC1, M1, beta...) : non conforme. On isole la
        // base numérique pour l'affichage quand c'est possible, sinon on garde la chaîne brute.
        if (preg_match('/^(\d+(?:\.\d+)*)[.-][A-Za-z].*$/', $version, $matches) === 1) {
            return ['simple' => $matches[1], 'is_release_ok' => false];
        }

        return ['simple' => $version, 'is_release_ok' => false];
    }
}
