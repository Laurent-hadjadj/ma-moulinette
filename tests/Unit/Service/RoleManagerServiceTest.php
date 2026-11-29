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

namespace App\Tests\Unit\Service;

use App\Entity\Utilisateur;
use App\Service\RoleManagerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoleManagerService::class)]
final class RoleManagerServiceTest extends TestCase
{
    private RoleManagerService $service;

    protected function setUp(): void
    {
        $this->service = new RoleManagerService();
    }

    public function testInactiveTargetUserAlwaysGetsRoleNone(): void
    {
        $target = $this->makeUser(actif: false, roles: ['ROLE_INTERNAL']);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize(['ROLE_GESTIONNAIRE'], ['ROLE_INTERNAL'], $target, $editor);

        self::assertSame(['ROLE_NONE'], $result);
    }

    public function testRoleNoneStrippedWhenTargetIsActive(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize(['ROLE_NONE', 'ROLE_UTILISATEUR'], [], $target, $editor);

        self::assertNotContains('ROLE_NONE', $result);
        self::assertContains('ROLE_UTILISATEUR', $result);
    }

    public function testEmptyRolesFallsBackToRoleUtilisateur(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize([], [], $target, $editor);

        self::assertSame(['ROLE_UTILISATEUR'], $result);
    }

    public function testRoleInternalIsExclusive(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize(
            ['ROLE_INTERNAL', 'ROLE_GESTIONNAIRE', 'ROLE_BATCH'],
            [],
            $target,
            $editor
        );

        self::assertSame(['ROLE_INTERNAL'], $result);
    }

    public function testSensitiveRolesAreStrippedWhenEditorIsNotInternal(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_GESTIONNAIRE']);

        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR', 'ROLE_BATCH', 'ROLE_ACTUATOR', 'ROLE_ACTIVITY', 'ROLE_SUPERVISION_CRON'],
            [],
            $target,
            $editor
        );

        self::assertContains('ROLE_UTILISATEUR', $result);
        self::assertNotContains('ROLE_BATCH', $result);
        self::assertNotContains('ROLE_ACTUATOR', $result);
        self::assertNotContains('ROLE_ACTIVITY', $result);
        self::assertNotContains('ROLE_SUPERVISION_CRON', $result);
    }

    public function testSensitiveRolesAreKeptWhenEditorIsInternal(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR', 'ROLE_BATCH', 'ROLE_ACTUATOR', 'ROLE_SUPERVISION_CRON'],
            [],
            $target,
            $editor
        );

        self::assertContains('ROLE_BATCH', $result);
        self::assertContains('ROLE_ACTUATOR', $result);
        self::assertContains('ROLE_SUPERVISION_CRON', $result);
    }

    /**
     * Régression trouvée le 26/11/2026 : un rôle sensible déjà présent (ROLE_SUPERVISION_CRON)
     * disparaissait silencieusement à la moindre modification de profil par un éditeur
     * ROLE_GESTIONNAIRE (y compris en éditant son propre compte) — le formulaire restreint
     * (UtilisateurCrudController::$assignableRoles) ne montre même pas la case de ce rôle, donc son
     * absence dans $roles soumis n'est jamais une suppression volontaire. L'utilisateur ne doit pas
     * pouvoir EN AJOUTER un nouveau (testSensitiveRolesAreStrippedWhenEditorIsNotInternal
     * ci-dessus), mais un rôle déjà présent doit survivre.
     */
    public function testSensitiveRolesAlreadyPresentSurviveEditByNonInternalEditor(): void
    {
        $target = $this->makeUser(actif: true, roles: ['ROLE_UTILISATEUR', 'ROLE_SUPERVISION_CRON']);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_GESTIONNAIRE']);

        // Simule le formulaire restreint : ROLE_SUPERVISION_CRON n'a jamais
        // été soumis, puisqu'aucune case ne lui correspond pour ce profil
        // d'éditeur - exactement ce que fait EasyAdmin dans ce cas réel.
        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR', 'ROLE_REFERENTIAL'],
            ['ROLE_UTILISATEUR', 'ROLE_SUPERVISION_CRON'],
            $target,
            $editor
        );

        self::assertContains('ROLE_SUPERVISION_CRON', $result, 'Le rôle déjà présent ne doit pas être perdu silencieusement.');
        self::assertContains('ROLE_UTILISATEUR', $result);
        self::assertContains('ROLE_REFERENTIAL', $result);
    }

    /**
     * Même régression, mais pour ROLE_BATCH/ROLE_ACTUATOR/ROLE_ACTIVITY - ce bug n'était pas spécifique
     * à ROLE_SUPERVISION_CRON : il affectait déjà silencieusement ces 3 rôles avant son ajout,
     * simplement jamais remarqué.
     */
    public function testOtherSensitiveRolesAlreadyPresentAlsoSurvive(): void
    {
        $target = $this->makeUser(actif: true, roles: ['ROLE_UTILISATEUR', 'ROLE_BATCH', 'ROLE_ACTUATOR', 'ROLE_ACTIVITY']);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_GESTIONNAIRE']);

        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR'],
            ['ROLE_UTILISATEUR', 'ROLE_BATCH', 'ROLE_ACTUATOR', 'ROLE_ACTIVITY'],
            $target,
            $editor
        );

        self::assertContains('ROLE_BATCH', $result);
        self::assertContains('ROLE_ACTUATOR', $result);
        self::assertContains('ROLE_ACTIVITY', $result);
    }

    public function testExistingInternalRoleIsProtectedFromNonInternalEditor(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_GESTIONNAIRE']);

        // L'editor non-INTERNAL essaie de retirer le rôle INTERNAL → bloqué
        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR'],
            ['ROLE_INTERNAL'],
            $target,
            $editor
        );

        self::assertSame(['ROLE_INTERNAL'], $result);
    }

    public function testGestionnaireIsPersistedWhenAlreadyPresent(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR'],
            ['ROLE_GESTIONNAIRE'],
            $target,
            $editor
        );

        self::assertContains('ROLE_GESTIONNAIRE', $result);
        self::assertContains('ROLE_UTILISATEUR', $result);
    }

    public function testResultIsDeduplicatedAndReindexed(): void
    {
        $target = $this->makeUser(actif: true);
        $editor = $this->makeUser(actif: true, roles: ['ROLE_INTERNAL']);

        $result = $this->service->normalize(
            ['ROLE_UTILISATEUR', 'ROLE_UTILISATEUR', 'ROLE_BATCH'],
            [],
            $target,
            $editor
        );

        self::assertSame(array_values(array_unique($result)), $result);
    }

    /**
     * @param list<string> $roles
     */
    private function makeUser(bool $actif, array $roles = []): Utilisateur
    {
        $user = new Utilisateur();
        $user->setActif($actif);
        $user->setRoles($roles);

        return $user;
    }
}
