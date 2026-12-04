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

use App\Service\DependencyCheck\SocleVersionParser;
use PHPUnit\Framework\TestCase;

/**
 * MODIF 2026-12-02 : tests Unit pour SocleVersionParser (normalisation parent_label + simplification
 * d'affichage de parent_version). Jeu de cas inspiré d'un scénario réel de doublon de socle rencontré
 * en production (groupId dupliqué selon la CI), avec des identifiants fictifs.
 *
 * Toutes les méthodes du service sont des fonctions statiques pures, 0 dépendance / 0 mock nécessaire.
 */
class SocleVersionParserTest extends TestCase
{
    public function testNormalizeParentLabelStripsGroupId(): void
    {
        $this->assertSame('java-config', SocleVersionParser::normalizeParentLabel('fr.acme:java-config'));
        $this->assertSame(
            'springboot-fam-config',
            SocleVersionParser::normalizeParentLabel('fr.acme-interne:springboot-fam-config')
        );
        $this->assertSame(
            'spring-boot-starter-parent',
            SocleVersionParser::normalizeParentLabel('org.springframework.boot:spring-boot-starter-parent')
        );
    }

    public function testNormalizeParentLabelLeavesCleanLabelUntouched(): void
    {
        $this->assertSame('springboot-fam-config', SocleVersionParser::normalizeParentLabel('springboot-fam-config'));
    }

    public function testNormalizeParentLabelHandlesNullAndEmpty(): void
    {
        $this->assertNull(SocleVersionParser::normalizeParentLabel(null));
        $this->assertNull(SocleVersionParser::normalizeParentLabel(''));
        $this->assertNull(SocleVersionParser::normalizeParentLabel('   '));
    }

    public function testNormalizeParentLabelReturnsNullWhenArtifactEmptyAfterColon(): void
    {
        $this->assertNull(SocleVersionParser::normalizeParentLabel('fr.acme:'));
    }

    public function testParseVersionWithoutLabelIsReleaseOk(): void
    {
        $this->assertSame(['simple' => '4.2.13', 'is_release_ok' => true], SocleVersionParser::parseVersion('4.2.13'));
    }

    public function testParseVersionWithDashReleaseSuffix(): void
    {
        $this->assertSame(['simple' => '4.0.1', 'is_release_ok' => true], SocleVersionParser::parseVersion('4.0.1-RELEASE'));
    }

    public function testParseVersionWithDotReleaseSuffixSpringBootStyle(): void
    {
        $this->assertSame(['simple' => '2.3.12', 'is_release_ok' => true], SocleVersionParser::parseVersion('2.3.12.RELEASE'));
    }

    public function testParseVersionReleaseSuffixIsCaseInsensitive(): void
    {
        $this->assertSame(['simple' => '3.5.0', 'is_release_ok' => true], SocleVersionParser::parseVersion('3.5.0-release'));
    }

    public function testParseVersionSnapshotIsNotReleaseOk(): void
    {
        $this->assertSame(['simple' => '1.0.0', 'is_release_ok' => false], SocleVersionParser::parseVersion('1.0.0-SNAPSHOT'));
    }

    public function testParseVersionReleaseCandidateIsNotReleaseOk(): void
    {
        $this->assertSame(['simple' => '1.0.0', 'is_release_ok' => false], SocleVersionParser::parseVersion('1.0.0-RC1'));
    }

    public function testParseVersionMilestoneIsNotReleaseOk(): void
    {
        $this->assertSame(['simple' => '1.0.0', 'is_release_ok' => false], SocleVersionParser::parseVersion('1.0.0-M1'));
    }

    public function testParseVersionUnparsableStringIsFlaggedButKeptRaw(): void
    {
        $this->assertSame(['simple' => 'latest', 'is_release_ok' => false], SocleVersionParser::parseVersion('latest'));
    }
}
