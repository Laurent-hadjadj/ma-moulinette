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

namespace App\Tests\Unit\Security;

use App\Entity\{GroupeUtilisateur, Utilisateur};
use App\Repository\UtilisateurRepository;
use App\Security\CustomAuthenticator;
use App\Exception\PreciseAuthenticationException;
use Doctrine\ORM\{EntityManagerInterface, EntityRepository};
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, RedirectResponse, Request, Response, Session\Session, Session\SessionInterface, Session\Storage\MockArraySessionStorage};
use Symfony\Component\Ldap\Adapter\AdapterInterface;
use Symfony\Component\Ldap\Adapter\CollectionInterface;
use Symfony\Component\Ldap\Adapter\ConnectionInterface as LdapConnectionInterface;
use Symfony\Component\Ldap\Adapter\QueryInterface;
use Symfony\Component\Ldap\Entry;
use Symfony\Component\Ldap\Exception\{ConnectionException, InvalidCredentialsException};
use Symfony\Component\Ldap\Ldap;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\{AuthenticationException,CustomUserMessageAuthenticationException};
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * MODIF 2026-05-15 : tests Unit pour CustomAuthenticator.
 * Couvre les chemins testables sans serveur LDAP réel :
 *   - start (XHR / Accept JSON / redirect)
 *   - getLoginUrl
 *   - onAuthenticationSuccess (reset / pas reset)
 *   - onAuthenticationFailure
 *   - authenticate (local user OK, ancien hash, LDAP InvalidCredentials)
 *
 * Note : Ldap est `final` ; on l'instancie via un AdapterInterface mocké
 * (constructeur sans I/O réseau). Pour les tests LDAP, on mocke connection->bind().
 * Les chemins auto-provision LDAP complets sont laissés en Integration.
 */
#[AllowMockObjectsWithoutExpectations]
class CustomAuthenticatorTest extends TestCase
{
    /** @var UtilisateurRepository&MockObject */         private MockObject $utilisateurRepo;
    /** @var EntityManagerInterface&MockObject */        private MockObject $em;
    /** @var UserPasswordHasherInterface&MockObject */   private MockObject $passwordHasher;
    /** @var RouterInterface&MockObject */               private MockObject $router;
    /** @var LoggerInterface&MockObject */               private MockObject $logger;
    /** @var AdapterInterface&MockObject */              private MockObject $ldapAdapter;
    private Ldap $ldap;

    private CustomAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->utilisateurRepo = $this->createMock(UtilisateurRepository::class);
        $this->em              = $this->createMock(EntityManagerInterface::class);
        $this->passwordHasher  = $this->createMock(UserPasswordHasherInterface::class);
        $this->router          = $this->createMock(RouterInterface::class);
        $this->logger          = $this->createMock(LoggerInterface::class);
        $this->ldapAdapter     = $this->createMock(AdapterInterface::class);
        $this->ldap            = new Ldap($this->ldapAdapter);

        $this->router->method('generate')->willReturnCallback(fn ($route) => match ($route) {
            'login'             => '/login',
            'accueil'           => '/accueil',
            'reset_mot_de_passe'=> '/reset',
            default             => '/'. $route,
        });

        $this->authenticator = new CustomAuthenticator(
            $this->utilisateurRepo,
            $this->em,
            $this->passwordHasher,
            $this->router,
            $this->logger,
            $this->ldap,
            '@ma-moulinette.fr',
            'cn=bind,dc=ma-moulinette,dc=fr',
            'secret',
            'dc=ma-moulinette,dc=fr'
        );
    }

    /* ============ start ============ */

    public function testStartReturnsJsonResponseForXhrRequest(): void
    {
        $request = Request::create('/api/x');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $response = $this->authenticator->start($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertTrue($payload['x-api-custom-401']);
        $this->assertSame(401, $payload['code']);
    }

    public function testStartReturnsJsonResponseForAcceptJsonHeader(): void
    {
        $request = Request::create('/api/x');
        $request->headers->set('Accept', 'application/json');

        $response = $this->authenticator->start($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testStartReturnsRedirectForBrowserRequest(): void
    {
        $request = Request::create('/page');

        $response = $this->authenticator->start($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/login', $response->getTargetUrl());
    }

    /* ============ getLoginUrl (via reflection : protected) ============ */

    public function testGetLoginUrlGeneratesLoginRoute(): void
    {
        $request    = Request::create('/');
        $reflection = new \ReflectionClass(CustomAuthenticator::class);
        $method     = $reflection->getMethod('getLoginUrl');

        $url = $method->invoke($this->authenticator, $request);

        $this->assertSame('/login', $url);
    }

    /* ============ onAuthenticationSuccess ============ */

    public function testOnAuthenticationSuccessRedirectsToResetWhenUserHasResetFlag(): void
    {
        $user = new Utilisateur();
        $user->setResetPassword(true);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $response = $this->authenticator->onAuthenticationSuccess(Request::create('/'), $token, 'main');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/reset', $response->getTargetUrl());
    }

    public function testOnAuthenticationSuccessRedirectsToAccueilWhenNoResetFlag(): void
    {
        $user = new Utilisateur();
        $user->setResetPassword(false);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $response = $this->authenticator->onAuthenticationSuccess(Request::create('/'), $token, 'main');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/accueil', $response->getTargetUrl());
    }

    public function testOnAuthenticationSuccessFallsBackToAccueilForNonUtilisateurUser(): void
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        $response = $this->authenticator->onAuthenticationSuccess(Request::create('/'), $token, 'main');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/accueil', $response->getTargetUrl());
    }

    /* ============ onAuthenticationFailure ============ */

    public function testOnAuthenticationFailurePersistsExceptionAndRedirectsToLogin(): void
    {
        $request   = Request::create('/login', 'POST');
        $session   = $this->createMock(SessionInterface::class);
        $request->setSession($session);

        $exception = new AuthenticationException('bad creds');

        $session->expects($this->once())->method('set');

        $response = $this->authenticator->onAuthenticationFailure($request, $exception);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/login', $response->getTargetUrl());
        /* L'exception doit aussi atterrir dans les attributs de la requête */
        $this->assertSame($exception, $request->attributes->get('_security.last_error'));
    }

    /**
     * MODIF 2026-12-02 : les messages "précis" (PreciseAuthenticationException) passent par addFlash
     * (plus de place pour un message long), pas par le mécanisme error.messageKey générique utilisé
     * pour les messages imprécis.
     */
    public function testOnAuthenticationFailureAddsFlashInsteadOfSessionErrorForPreciseException(): void
    {
        $request = Request::create('/login', 'POST');
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);

        $exception = new PreciseAuthenticationException(
            "Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application."
        );

        $response = $this->authenticator->onAuthenticationFailure($request, $exception);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/login', $response->getTargetUrl());

        $flashes = $session->getFlashBag()->get('notice');
        $this->assertCount(1, $flashes);
        $this->assertSame('warning', $flashes[0]['type']);
        $this->assertStringContainsString('désactivé', $flashes[0]['message']);

        /* Pas de double affichage : le bloc d'erreur générique ne doit rien recevoir. */
        $this->assertFalse($session->has(SecurityRequestAttributes::AUTHENTICATION_ERROR));
        $this->assertNull($request->attributes->get(SecurityRequestAttributes::AUTHENTICATION_ERROR));
    }

    /* ============ authenticate : chemins locaux ============ */

    public function testAuthenticateLocalUserWithValidNormalizedPasswordReturnsPassport(): void
    {
        $request = $this->buildLoginRequest('alice@ma-moulinette.fr', 'secret', 'csrf-token');

        $user = new Utilisateur();
        $user->setCourriel('alice@ma-moulinette.fr');
        $user->setActif(true);

        // MODIF 2026-12-02 : un seul lookup, sans filtre "actif" (la distinction
        // actif/inactif se fait désormais en PHP via isActif(), cf. authenticate()).
        $this->utilisateurRepo->expects($this->once())->method('findOneBy')
            ->with(['courriel' => 'alice@ma-moulinette.fr'])
            ->willReturn($user);

        /* Mot de passe normalisé valide d'emblée. */
        $this->passwordHasher->method('isPasswordValid')->willReturnCallback(
            fn ($u, $pwd) => $pwd === \Normalizer::normalize('secret', \Normalizer::FORM_C)
        );

        $passport = $this->authenticator->authenticate($request);

        $this->assertSame('alice@ma-moulinette.fr', $passport->getUser()->getUserIdentifier());
    }

    public function testAuthenticateLocalUserUpgradesLegacyHash(): void
    {
        $request = $this->buildLoginRequest('bob@ma-moulinette.fr', 'pwd-raw', 'csrf-token');

        $session = $this->createMock(\Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface::class);
        $flashBag = new \Symfony\Component\HttpFoundation\Session\Flash\FlashBag();
        $session->method('getFlashBag')->willReturn($flashBag);
        $request->setSession($session);

        $user = new Utilisateur();
        $user->setCourriel('bob@ma-moulinette.fr');
        $user->setActif(true);

        $this->utilisateurRepo->method('findOneBy')
            ->willReturn($user);

        /* Premier appel (normalisé) → false ; second appel (raw) → true → upgrade. */
        $callCount = 0;
        $this->passwordHasher->method('isPasswordValid')->willReturnCallback(
            function () use (&$callCount) {
                $callCount += 1;
                return $callCount >= 2;
            }
        );
        $this->passwordHasher->expects($this->once())
            ->method('hashPassword')
            ->willReturn('hashed-correct');
        $this->em->expects($this->once())->method('flush');

        $passport = $this->authenticator->authenticate($request);

        $this->assertSame('hashed-correct', $user->getPassword());
        $this->assertCount(1, $flashBag->get('notice'));
    }

    /**
     * MODIF 2026-12-02 : aucun compte local pour cette adresse + bind LDAP en échec -> message précis
     * ("aucun compte ne correspond..."), plus le générique "Identifiant ou mot de passe incorrect"
     * (réservé au cas où un compte local actif existe mais que le mot de passe local ET LDAP échouent,
     * cf. testAuthenticateVagueMessageWhenActiveLocalUserFailsBothLocalAndLdap).
     */
    public function testAuthenticateThrowsPreciseMessageWhenNoLocalAccountAndLdapBindFails(): void
    {
        $request = $this->buildLoginRequest('charlie@ma-moulinette.fr', 'wrong', 'csrf-token');

        $this->utilisateurRepo->method('findOneBy')->willReturn(null);

        /* Premier bind utilisateur lève InvalidCredentialsException. */
        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        $ldapConn->method('bind')
            ->willThrowException(new InvalidCredentialsException('Invalid creds'));
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        $this->expectException(PreciseAuthenticationException::class);
        $this->expectExceptionMessage("Aucun compte ne correspond à cet identifiant");

        $this->authenticator->authenticate($request);
    }

    public function testAuthenticateBuildsCourrielFromShortLoginUsingConfiguredSuffix(): void
    {
        /* Identifiant court (pas une adresse) → l'adresse est reconstruite avec le
           domaine de repli injecté, jamais un domaine codé en dur. */
        $request = $this->buildLoginRequest('charlie', 'wrong', 'csrf-token');

        $this->utilisateurRepo->method('findOneBy')->willReturn(null);

        $capturedDn = null;
        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        $ldapConn->method('bind')->willReturnCallback(
            function (string $dn) use (&$capturedDn): void {
                $capturedDn = $dn;
                throw new InvalidCredentialsException('Invalid creds');
            }
        );
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        try {
            $this->authenticator->authenticate($request);
        } catch (CustomUserMessageAuthenticationException) {
            /* Attendu : bind LDAP en échec, aucun compte local → message précis. */
        }

        $this->assertSame('charlie@ma-moulinette.fr', $capturedDn);
    }

    /* ============ authenticate : chemins LDAP (bind OK) ============ */

    public function testAuthenticateLdapBindSuccessWithExistingActiveUserReturnsPassport(): void
    {
        $request = $this->buildLoginRequest('dupont.jean@ma-moulinette.fr', 'secret', 'csrf-token');

        $existingUser = new Utilisateur();
        $existingUser->setCourriel('dupont.jean@ma-moulinette.fr');
        $existingUser->setActif(true);
        // Mot de passe local jamais renseigné -> isPasswordValid() échoue, repli LDAP.

        // MODIF 2026-12-02 : un seul lookup désormais (plus de distinction par
        // critère "actif") - le compte local existe déjà et est actif, mais son
        // mot de passe local ne correspond pas -> repli LDAP, qui réussit.
        $this->utilisateurRepo->method('findOneBy')->willReturn($existingUser);
        $this->passwordHasher->method('isPasswordValid')->willReturn(false);

        $this->mockSuccessfulLdapBindAndQuery('CN=Dupont Jean,OU=UTILISATEURS');

        $passport = $this->authenticator->authenticate($request);

        $this->assertSame('dupont.jean@ma-moulinette.fr', $passport->getUser()->getUserIdentifier());
    }

    /**
     * MODIF 2026-12-02 : cas central du correctif - un compte local existant mais désactivé doit
     * sortir IMMÉDIATEMENT, sans jamais tenter de bind LDAP (évite de consommer une tentative inutile
     * côté annuaire d'entreprise, et le risque de verrouillage de compte/IP associé). Contrairement à
     * avant (l'exception n'était levée qu'APRÈS un bind LDAP réussi), $this->ldapAdapter n'a ici aucune
     * méthode configurée : si le code tentait malgré tout un bind, getConnection()/createQuery()
     * renverraient null et provoqueraient une TypeError, pas l'exception attendue - le test échouerait
     * donc aussi si la branche LDAP était atteinte par erreur.
     */
    public function testAuthenticateExistingInactiveUserThrowsImmediatelyWithoutTryingLdap(): void
    {
        $request = $this->buildLoginRequest('dupont.jean@ma-moulinette.fr', 'secret', 'csrf-token');

        $existingUser = new Utilisateur();
        $existingUser->setCourriel('dupont.jean@ma-moulinette.fr');
        $existingUser->setActif(false);

        $this->utilisateurRepo->expects($this->once())->method('findOneBy')
            ->with(['courriel' => 'dupont.jean@ma-moulinette.fr'])
            ->willReturn($existingUser);

        $this->ldapAdapter->expects($this->never())->method('getConnection');
        $this->ldapAdapter->expects($this->never())->method('createQuery');

        $this->expectException(PreciseAuthenticationException::class);
        $this->expectExceptionMessage('Votre compte a été désactivé');

        $this->authenticator->authenticate($request);
    }

    public function testAuthenticateLdapAutoProvisionsNewUserThenThrowsNotAuthorized(): void
    {
        $request = $this->buildLoginRequest('nouveau.user@ma-moulinette.fr', 'secret', 'csrf-token');

        $this->utilisateurRepo->method('findOneBy')->willReturn(null);

        $groupeRepo = $this->createMock(EntityRepository::class);
        $groupeRepo->method('findOneBy')->willReturnCallback(
            fn (array $criteria) => $criteria === ['groupeId' => '00000000000000000000000000']
                ? $this->createMock(GroupeUtilisateur::class)
                : null
        );
        $this->em->method('getRepository')->willReturn($groupeRepo);

        $this->passwordHasher->method('hashPassword')->willReturn('hash-aleatoire');

        $persisted = null;
        $this->em->expects($this->once())->method('persist')->willReturnCallback(
            function (object $entity) use (&$persisted): void { $persisted = $entity; }
        );
        $this->em->expects($this->once())->method('flush');

        $this->mockSuccessfulLdapBindAndQuery('CN=Nouveau User,OU=UTILISATEURS');

        $this->expectException(PreciseAuthenticationException::class);
        $this->expectExceptionMessage("créé mais n'est pas encore autorisé");

        try {
            $this->authenticator->authenticate($request);
        } finally {
            $this->assertInstanceOf(Utilisateur::class, $persisted);
            $this->assertSame('nouveau.user@ma-moulinette.fr', $persisted->getCourriel());
            $this->assertSame(['ROLE_NONE'], $persisted->getRoles());
            $this->assertFalse($persisted->isActif(), 'le compte auto-provisionné ne doit jamais être actif par défaut');
        }
    }

    public function testAuthenticateLdapAutoProvisionThrowsWhenDefaultGroupMissing(): void
    {
        $request = $this->buildLoginRequest('nouveau.user@ma-moulinette.fr', 'secret', 'csrf-token');

        $this->utilisateurRepo->method('findOneBy')->willReturn(null);

        $groupeRepo = $this->createMock(EntityRepository::class);
        $groupeRepo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($groupeRepo);
        $this->em->expects($this->never())->method('persist');

        $this->mockSuccessfulLdapBindAndQuery('CN=Nouveau User,OU=UTILISATEURS');

        try {
            $this->authenticator->authenticate($request);
            $this->fail('Une exception était attendue.');
        } catch (CustomUserMessageAuthenticationException $e) {
            // MODIF 2026-12-02 : erreur de configuration (pas un cas utilisateur
            // normal) - reste volontairement sur le mécanisme générique, pas
            // PreciseAuthenticationException/addFlash.
            $this->assertNotInstanceOf(PreciseAuthenticationException::class, $e);
            $this->assertStringContainsString('groupe par défaut', $e->getMessage());
        }
    }

    /**
     * MODIF 2026-12-02 : aucun compte local + bind LDAP OK mais recherche LDAP vide (cas rare - le bind
     * a réussi mais la recherche ne retrouve personne) -> même message précis que le bind en échec,
     * puisqu'on sait déjà qu'aucun compte local n'existe pour cette adresse.
     */
    public function testAuthenticateLdapUserNotFoundInDirectoryThrowsPreciseMessage(): void
    {
        $request = $this->buildLoginRequest('fantome@ma-moulinette.fr', 'secret', 'csrf-token');

        $this->utilisateurRepo->method('findOneBy')->willReturn(null);

        $collection = $this->createMock(CollectionInterface::class);
        $collection->method('count')->willReturn(0);
        $query = $this->createMock(QueryInterface::class);
        $query->method('execute')->willReturn($collection);
        $this->ldapAdapter->method('createQuery')->willReturn($query);

        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        $this->expectException(PreciseAuthenticationException::class);
        $this->expectExceptionMessage("Aucun compte ne correspond à cet identifiant");

        $this->authenticator->authenticate($request);
    }

    /**
     * MODIF 2026-12-02 : un compte local actif existe, mais ni le mot de passe local NI le bind LDAP
     * ne fonctionnent -> message volontairement IMPRÉCIS (ne doit jamais indiquer si c'est le compte
     * local ou LDAP qui a échoué), -> reste sur le mécanisme générique existant, jamais addFlash.
     */
    public function testAuthenticateVagueMessageWhenActiveLocalUserFailsBothLocalAndLdap(): void
    {
        $request = $this->buildLoginRequest('dupont.jean@ma-moulinette.fr', 'wrong', 'csrf-token');

        $existingUser = new Utilisateur();
        $existingUser->setCourriel('dupont.jean@ma-moulinette.fr');
        $existingUser->setActif(true);

        $this->utilisateurRepo->method('findOneBy')->willReturn($existingUser);
        $this->passwordHasher->method('isPasswordValid')->willReturn(false);

        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        $ldapConn->method('bind')->willThrowException(new InvalidCredentialsException('Invalid creds'));
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Identifiant ou mot de passe incorrect');

        try {
            $this->authenticator->authenticate($request);
        } catch (CustomUserMessageAuthenticationException $e) {
            $this->assertNotInstanceOf(PreciseAuthenticationException::class, $e);
            $this->assertStringNotContainsString(
                'désactivé',
                $e->getMessage(),
                'Le message ne doit jamais révéler que le compte existe/est actif.'
            );
            throw $e;
        }
    }

    /**
     * MODIF 2026-12-02 : panne LDAP (serveur injoignable) + AUCUN compte local -> message honnête
     * ("impossible de vérifier votre identité..."), pas "aucun compte" (qu'on n'est pas en mesure
     * d'affirmer sans réponse LDAP).
     */
    public function testAuthenticateLdapConnectionErrorWithoutLocalAccountThrowsHonestMessage(): void
    {
        $request = $this->buildLoginRequest('qui.importe@ma-moulinette.fr', 'secret', 'csrf-token');

        $this->utilisateurRepo->method('findOneBy')->willReturn(null);

        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        $ldapConn->method('bind')->willThrowException(new ConnectionException('annuaire injoignable'));
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        $this->expectException(PreciseAuthenticationException::class);
        $this->expectExceptionMessage('Impossible de vérifier votre identité pour le moment');

        $this->authenticator->authenticate($request);
    }

    /**
     * MODIF 2026-12-02 : panne LDAP (serveur injoignable) MAIS un compte local ACTIF existe (mot de
     * passe local faux) -> message volontairement IMPRÉCIS, jamais de mention de l'annuaire
     * d'entreprise à un utilisateur qui a par ailleurs un compte local (il n'utilise peut-être même
     * pas LDAP).
     */
    public function testAuthenticateLdapConnectionErrorWithActiveLocalUserThrowsVagueMessage(): void
    {
        $request = $this->buildLoginRequest('dupont.jean@ma-moulinette.fr', 'wrong', 'csrf-token');

        $existingUser = new Utilisateur();
        $existingUser->setCourriel('dupont.jean@ma-moulinette.fr');
        $existingUser->setActif(true);

        $this->utilisateurRepo->method('findOneBy')->willReturn($existingUser);
        $this->passwordHasher->method('isPasswordValid')->willReturn(false);

        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        $ldapConn->method('bind')->willThrowException(new ConnectionException('annuaire injoignable'));
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Identifiant ou mot de passe incorrect');

        try {
            $this->authenticator->authenticate($request);
        } catch (CustomUserMessageAuthenticationException $e) {
            $this->assertNotInstanceOf(PreciseAuthenticationException::class, $e);
            $this->assertStringNotContainsString(
                'annuaire',
                $e->getMessage(),
                "Le message ne doit jamais mentionner l'annuaire d'entreprise à un utilisateur local."
            );
            throw $e;
        }
    }

    /**
     * Configure un bind LDAP réussi (utilisateur + technique) et une requête
     * LDAP retournant 1 entrée — pour tester les branches "utilisateur LDAP
     * trouvé" (existant actif/inactif, ou auto-provisionné).
     */
    private function mockSuccessfulLdapBindAndQuery(string $dn): void
    {
        $ldapConn = $this->createMock(LdapConnectionInterface::class);
        // bind() ne lève rien -> succès pour les 2 binds (utilisateur puis technique).
        $this->ldapAdapter->method('getConnection')->willReturn($ldapConn);

        $entry = new Entry($dn, ['sn' => ['Jean'], 'givenName' => ['Dupont']]);
        $collection = $this->createMock(CollectionInterface::class);
        $collection->method('count')->willReturn(1);
        $collection->method('offsetGet')->willReturn($entry);

        $query = $this->createMock(QueryInterface::class);
        $query->method('execute')->willReturn($collection);
        $this->ldapAdapter->method('createQuery')->willReturn($query);
    }

    /* ============ helpers ============ */

    private function buildLoginRequest(string $login, string $password, string $csrf): Request
    {
        $request = new Request(
            [],
            ['login' => $login, 'password' => $password, '_csrf_token' => $csrf],
            [],
            [],
            [],
            ['REQUEST_METHOD' => 'POST']
        );
        $session = $this->createMock(SessionInterface::class);
        $request->setSession($session);
        return $request;
    }
}
