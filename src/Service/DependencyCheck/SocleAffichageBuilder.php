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

namespace App\Service\DependencyCheck;

/**
 * Affectation d'une couleur pastel par socle (archétype) distinct, pour toute
 * page affichant une colonne "Socle" accompagnée d'une légende (ex.
 * /statistiques/projet, /dependency-check/projet/.../history) : la couleur est
 * affectée par fréquence décroissante parmi les entrées fournies, limitée aux 8
 * socles les plus fréquents (au-delà, pastille grise neutre, sans entrée de
 * légende dédiée), indexé par clé arbitraire (maven_key, id de scan...) plutôt
 * que seulement par maven_key.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
final class SocleAffichageBuilder
{
    private function __construct()
    {
        // Classe utilitaire : uniquement des méthodes statiques, jamais instanciée.
    }

    /**
     * colorIndex (0-7) désigne une classe CSS `.socle-color-N` côté template,
     * plutôt qu'un style inline : la palette elle-même (les 8 couleurs pastel)
     * reste définie une seule fois, en CSS.
     *
     * @param array<int|string, array{parent_label: string, parent_version: string}> $socleParCle
     *
     * @return array{
     *     legend: array<int, array{label: string, color: string, colorIndex: int}>,
     *     parCle: array<int|string, array{label: string, version_simple: string, version_full: string, color: string, colorIndex: int|null}>
     * }
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function build(array $socleParCle): array
    {
        // 8 couleurs pastel, suffisamment distinctes à l'œil.
        $palette = [
            '#AEC6CF',
            '#FFB7B2',
            '#B5EAD7',
            '#FFDAC1',
            '#C7CEEA',
            '#E2F0CB',
            '#F6C6EA',
            '#D4A5A5',
        ];
        $couleurParDefaut = '#CBD2D9';

        $frequence = [];
        foreach ($socleParCle as $socle) {
            $frequence[$socle['parent_label']] = ($frequence[$socle['parent_label']] ?? 0) + 1;
        }
        arsort($frequence);
        $topLabels = array_slice(array_keys($frequence), 0, 8);

        $colorByLabel = [];
        $colorIndexByLabel = [];
        foreach ($topLabels as $i => $label) {
            $colorIndexByLabel[$label] = $i % count($palette);
            $colorByLabel[$label] = $palette[$colorIndexByLabel[$label]];
        }

        $legend = array_map(
            static fn(string $label): array => [
                'label'      => $label,
                'color'      => $colorByLabel[$label],
                'colorIndex' => $colorIndexByLabel[$label],
            ],
            $topLabels
        );

        $parCle = [];
        foreach ($socleParCle as $cle => $socle) {
            $parsed = SocleVersionParser::parseVersion($socle['parent_version']);
            $parCle[$cle] = [
                'label'          => $socle['parent_label'],
                'version_simple' => $parsed['simple'],
                'version_full'   => $socle['parent_version'],
                'color'          => $colorByLabel[$socle['parent_label']] ?? $couleurParDefaut,
                'colorIndex'     => $colorIndexByLabel[$socle['parent_label']] ?? null,
            ];
        }

        return ['legend' => $legend, 'parCle' => $parCle];
    }
}
