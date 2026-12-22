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

namespace App\Tests\Integration\Repository;

use App\Entity\{CodeApplication, ListeProjet};
use App\Repository\CodeApplicationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Couverture Integration de CodeApplicationRepository::syncFromListeProjetTags()
 * — seule méthode de ce repository non déjà exercée via CodeApplicationControllerTest
 * (Controller\Admin), puisqu'elle n'est appelée que depuis ApiAccueilController.
 */
class CodeApplicationRepositoryTest extends KernelTestCase
{
    private ?EntityManagerInterface $em = null;

    private const AUTEUR_SYNC = 'sonarqube-sync@ma-moulinette.fr';
    private const AUTEUR_ADMIN = 'emma.durand@ma-moulinette.fr';

    private const JAMAIS_TOUCHE = 'fr.ma-moulinette:sync-jamais-touche';
    private const SANS_TAG_METIER = 'fr.ma-moulinette:sync-sans-tag-metier';
    private const SYNC_TAG_CHANGE = 'fr.ma-moulinette:sync-tag-change';
    private const SYNC_TAG_RETIRE = 'fr.ma-moulinette:sync-tag-retire';
    private const EDITE_PAR_ADMIN = 'fr.ma-moulinette:sync-edite-par-admin';

    private const TOUTES_LES_CLES = [
        self::JAMAIS_TOUCHE,
        self::SANS_TAG_METIER,
        self::SYNC_TAG_CHANGE,
        self::SYNC_TAG_RETIRE,
        self::EDITE_PAR_ADMIN,
    ];

    protected function setUp(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->nettoyer();
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
        parent::tearDown();
        $this->em?->close();
        $this->em = null;
    }

    private function nettoyer(): void
    {
        foreach (self::TOUTES_LES_CLES as $mavenKey) {
            $this->em->getConnection()->executeStatement(
                'DELETE FROM ma_moulinette.liste_projet WHERE maven_key = :mk',
                ['mk' => $mavenKey]
            );
            $this->em->getConnection()->executeStatement(
                'DELETE FROM ma_moulinette.code_application WHERE maven_key = :mk',
                ['mk' => $mavenKey]
            );
        }
    }

    private function getRepository(): CodeApplicationRepository
    {
        return $this->em->getRepository(CodeApplication::class);
    }

    public function testSyncCreatesRowFromSecondTagWhenNeverTouched(): void
    {
        $this->em->persist(new ListeProjet(
            mavenKey: self::JAMAIS_TOUCHE,
            name: 'Jamais touché',
            visibility: 'public',
            tags: ['LOT-1', 'ma-moulinette']
        ));
        $this->em->persist(new ListeProjet(
            mavenKey: self::SANS_TAG_METIER,
            name: 'Sans tag métier',
            visibility: 'public',
            tags: ['@AUCUN']
        ));
        $this->em->flush();

        $result = $this->getRepository()->syncFromListeProjetTags();

        $this->assertSame(200, $result['code'], $result['erreur']);
        $this->assertSame(1, $result['nb_modifies']);

        $this->em->clear();
        $jamaisTouche = $this->getRepository()->findByMavenKey(self::JAMAIS_TOUCHE);
        $this->assertNotNull($jamaisTouche);
        $this->assertSame('ma-moulinette', $jamaisTouche->getCodeApp());
        $this->assertSame(self::AUTEUR_SYNC, $jamaisTouche->getModifiePar());

        $sansTagMetier = $this->getRepository()->findByMavenKey(self::SANS_TAG_METIER);
        $this->assertNull($sansTagMetier, "Un seul tag (sentinelle '@AUCUN') ne doit créer aucune ligne.");
    }

    public function testSyncUpdatesRowOwnedBySyncWhenTagChanges(): void
    {
        $this->em->persist(new ListeProjet(
            mavenKey: self::SYNC_TAG_CHANGE,
            name: 'Tag changé',
            visibility: 'public',
            tags: ['LOT-1', 'nouvelle-valeur']
        ));
        $this->em->persist((new CodeApplication())
            ->setMavenKey(self::SYNC_TAG_CHANGE)
            ->setCodeApp('ancienne-valeur')
            ->setModifiePar(self::AUTEUR_SYNC));
        $this->em->flush();

        $result = $this->getRepository()->syncFromListeProjetTags();

        $this->assertSame(200, $result['code'], $result['erreur']);
        $this->assertSame(1, $result['nb_modifies']);

        $this->em->clear();
        $row = $this->getRepository()->findByMavenKey(self::SYNC_TAG_CHANGE);
        $this->assertSame('nouvelle-valeur', $row->getCodeApp(), 'Une ligne créée par la sync doit suivre SonarQube.');
    }

    public function testSyncClearsRowOwnedBySyncWhenBusinessTagRemoved(): void
    {
        $this->em->persist(new ListeProjet(
            mavenKey: self::SYNC_TAG_RETIRE,
            name: 'Tag retiré',
            visibility: 'public',
            tags: ['LOT-1']
        ));
        $this->em->persist((new CodeApplication())
            ->setMavenKey(self::SYNC_TAG_RETIRE)
            ->setCodeApp('ancienne-valeur')
            ->setModifiePar(self::AUTEUR_SYNC));
        $this->em->flush();

        $result = $this->getRepository()->syncFromListeProjetTags();

        $this->assertSame(200, $result['code'], $result['erreur']);
        $this->assertSame(1, $result['nb_modifies']);

        $this->em->clear();
        $row = $this->getRepository()->findByMavenKey(self::SYNC_TAG_RETIRE);
        $this->assertNull($row->getCodeApp(), 'Un tag métier retiré sur SonarQube doit remonter (code_app vidé).');
    }

    public function testSyncNeverTouchesRowEditedByAdmin(): void
    {
        $this->em->persist(new ListeProjet(
            mavenKey: self::EDITE_PAR_ADMIN,
            name: 'Édité par un admin',
            visibility: 'public',
            tags: ['LOT-1', 'valeur-sonarqube']
        ));
        $this->em->persist((new CodeApplication())
            ->setMavenKey(self::EDITE_PAR_ADMIN)
            ->setCodeApp('Valeur Admin')
            ->setModifiePar(self::AUTEUR_ADMIN));
        $this->em->flush();

        $result = $this->getRepository()->syncFromListeProjetTags();

        $this->assertSame(200, $result['code'], $result['erreur']);
        $this->assertSame(0, $result['nb_modifies']);

        $this->em->clear();
        $row = $this->getRepository()->findByMavenKey(self::EDITE_PAR_ADMIN);
        $this->assertSame('Valeur Admin', $row->getCodeApp(), 'Une ligne éditée par un admin ne doit jamais être écrasée par SonarQube.');
        $this->assertSame(self::AUTEUR_ADMIN, $row->getModifiePar());
    }
}
