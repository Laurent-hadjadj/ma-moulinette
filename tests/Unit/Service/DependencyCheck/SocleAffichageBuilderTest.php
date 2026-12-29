<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2015-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service\DependencyCheck;

use App\Service\DependencyCheck\SocleAffichageBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Fonction statique pure, 0 dépendance / 0 mock nécessaire.
 */
class SocleAffichageBuilderTest extends TestCase
{
    public function testBuildAssignsSameColorToSameLabelAndSimplifiesVersion(): void
    {
        $result = SocleAffichageBuilder::build([
            'a' => ['parent_label' => 'fr.ma-moulinette:socle', 'parent_version' => '4.2.2-RELEASE'],
            'b' => ['parent_label' => 'fr.ma-moulinette:socle', 'parent_version' => '4.3.0-RELEASE'],
        ]);

        $this->assertCount(1, $result['legend']);
        $this->assertSame('fr.ma-moulinette:socle', $result['legend'][0]['label']);
        $this->assertSame(0, $result['legend'][0]['colorIndex']);
        $this->assertSame($result['parCle']['a']['color'], $result['parCle']['b']['color']);
        $this->assertSame($result['parCle']['a']['colorIndex'], $result['parCle']['b']['colorIndex']);
        $this->assertSame('4.2.2', $result['parCle']['a']['version_simple']);
        $this->assertSame('4.3.0', $result['parCle']['b']['version_simple']);
        $this->assertSame('4.2.2-RELEASE', $result['parCle']['a']['version_full']);
    }

    public function testBuildOrdersLegendByDescendingFrequency(): void
    {
        $result = SocleAffichageBuilder::build([
            'a' => ['parent_label' => 'socle-minoritaire', 'parent_version' => '1.0.0'],
            'b' => ['parent_label' => 'socle-majoritaire', 'parent_version' => '1.0.0'],
            'c' => ['parent_label' => 'socle-majoritaire', 'parent_version' => '2.0.0'],
        ]);

        $this->assertSame('socle-majoritaire', $result['legend'][0]['label']);
        $this->assertSame('socle-minoritaire', $result['legend'][1]['label']);
    }

    public function testBuildLimitsLegendToTop8AndFallsBackToNeutralColorBeyond(): void
    {
        $socles = [];
        // 9 socles distincts, fréquence décroissante (socle-0 le plus fréquent, socle-8 une seule fois).
        for ($i = 0; $i < 9; $i++) {
            $occurrences = 9 - $i;
            for ($j = 0; $j < $occurrences; $j++) {
                $socles["socle{$i}-{$j}"] = ['parent_label' => "socle-{$i}", 'parent_version' => '1.0.0'];
            }
        }

        $result = SocleAffichageBuilder::build($socles);

        $this->assertCount(8, $result['legend']);
        $this->assertSame('#CBD2D9', $result['parCle']['socle8-0']['color']);
        $this->assertNotSame('#CBD2D9', $result['parCle']['socle0-0']['color']);
        $this->assertNull($result['parCle']['socle8-0']['colorIndex']);
        $this->assertSame(0, $result['parCle']['socle0-0']['colorIndex']);
    }

    public function testBuildReturnsEmptyLegendAndMapForEmptyInput(): void
    {
        $result = SocleAffichageBuilder::build([]);

        $this->assertSame([], $result['legend']);
        $this->assertSame([], $result['parCle']);
    }
}
