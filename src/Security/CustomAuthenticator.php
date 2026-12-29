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

namespace App\Security;

use Symfony\Component\HttpFoundation\{Response, Request, RedirectResponse, JsonResponse};
use Symfony\Component\Ldap\Ldap;
use Symfony\Component\Ldap\Exception\{ExceptionInterface, InvalidCredentialsException};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\{AuthenticationException, CustomUserMessageAuthenticationException};
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\{Passport, SelfValidatingPassport, Badge\UserBadge};
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Routing\RouterInterface;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{Utilisateur, GroupeUtilisateur};
use App\Repository\UtilisateurRepository;
use Symfony\Component\Uid\NilUlid;
use App\Exception\PreciseAuthenticationException;

/**
 * Authentifie contre un compte local (hash BCrypt) avec repli LDAP/AD : voir authenticate()
 * pour la logique des 3 cas (compte inexistant / désactivé / actif) et des messages précis
 * vs volontairement imprécis.
 */
class CustomAuthenticator extends AbstractLoginFormAuthenticator
{

    public const LOGIN_ROUTE = 'login';

    private const MESSAGE_COMPTE_INEXISTANT = "Aucun compte ne correspond à cet identifiant. Contactez un gestionnaire de l'application, ou connectez-vous avec un compte d'entreprise valide.";
    private const MESSAGE_COMPTE_DESACTIVE = "Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application.";
    private const MESSAGE_IDENTIFIANTS_INCORRECTS = "Identifiant ou mot de passe incorrect.";

    /**
     * Uniquement pour un login SANS compte local, quand LDAP lui-même est injoignable : on ne peut
     * alors ni confirmer ni infirmer l'existence d'un compte d'entreprise, donc pas affirmer
     * "aucun compte" (voir catch(ExceptionInterface) dans authenticate()).
     */
    private const MESSAGE_LDAP_INDISPONIBLE = "Impossible de vérifier votre identité pour le moment (annuaire d'entreprise indisponible). Réessayez plus tard, ou contactez un gestionnaire de l'application.";

    public function __construct(
        private UtilisateurRepository $utilisateurRepository,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $passwordHasher,
        private RouterInterface $router,
        private LoggerInterface $logger,
        private Ldap $ldap,
        private string $ldapUpnSuffix,
        private string $ldapBindDn,
        private string $ldapBindPassword,
        private string $ldapBaseDn,
    ) {}

    /**
     * @param Request $request
     *
     * @return Passport
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function authenticate(Request $request): Passport
    {
        // Soit on saisie une adresse mail, soit un UPN (ex: prenom.nom)
        $login = strtolower(trim($request->request->getString('login', '')));
        $passwordRaw = $request->request->getString('password', '');

        $passwordNormalized = \Normalizer::normalize($passwordRaw, \Normalizer::FORM_C);

        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            $courriel = $login;
            $samAccountName = explode('@', $login, 2)[0];
        } else {
            $samAccountName = $login;
            /** Domaine de repli injecté via configuration (LDAP_UPN_SUFFIX). */
            $courriel = $login . $this->ldapUpnSuffix;
        }

        $this->logger->info('[AUTH] ℹ️ Login normalisé', [
            'input' => $login,
            'email' => $courriel,
            'sam' => $samAccountName
        ]);

        /**
         * Lookup SANS filtre "actif", pour distinguer explicitement 3 cas :
         *   1. aucun compte local -> on tente malgré tout LDAP (auto-provisioning ci-dessous) ;
         *   2. compte existant mais désactivé -> on sort IMMÉDIATEMENT, sans tester le mot de passe
         *      local ni tenter un bind LDAP (évite un bind inutile côté annuaire d'entreprise, qui
         *      risquerait un verrouillage de compte/IP côté AD) ;
         *   3. compte existant et actif -> flux normal (local, puis LDAP en repli), message
         *      volontairement imprécis en cas d'échec des deux.
         * Un lookup filtré sur "actif" ferait ressortir un compte désactivé comme "introuvable"
         * (même résultat que le cas 1) et basculerait à tort sur la branche LDAP.
         */
        $utilisateur = $this->utilisateurRepository->findOneBy(['courriel' => $courriel]);

        if ($utilisateur !== null && !$utilisateur->isActif()) {
            $this->logger->info("[AUTH] 🚫 Compte existant mais désactivé : {$courriel}");
            throw new PreciseAuthenticationException(self::MESSAGE_COMPTE_DESACTIVE);
        }

        // $utilisateur est ici soit null (aucun compte local), soit garanti actif.
        $compteLocalInexistant = $utilisateur === null;

        // ======================= Auth local =======================
        if ($utilisateur !== null) {
            if ($this->passwordHasher->isPasswordValid($utilisateur, $passwordNormalized)) {
                // mot de passe OK
                return $this->createPassport($login, $utilisateur, $request);
            }

            if ($this->passwordHasher->isPasswordValid($utilisateur, $passwordRaw)) {
                // ancien hash non normalisé → mise à jour
                $correctHash = $this->passwordHasher->hashPassword($utilisateur, $passwordNormalized);
                $utilisateur->setPassword($correctHash);
                $this->em->flush();

                $session = $request->getSession();
                if ($session instanceof \Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface) {
                    $session->getFlashBag()->add('notice', [
                        'type' => 'success',
                        'message' => 'Votre mot de passe a été automatiquement mis à jour.'
                    ]);
                }

                return $this->createPassport($login, $utilisateur, $request);
            }
            // mot de passe local incorrect → fallback LDAP (message volontairement
            // imprécis en cas d'échec, cf. catch(InvalidCredentialsException) ci-dessous)
        }

        // ======================= Auth LDAP =======================
        try {

            $userDn = $courriel;

            $this->ldap->bind($userDn, $passwordRaw);

            // Bind technique pour recherche
            $this->ldap->bind(
                $this->ldapBindDn,
                $this->ldapBindPassword
            );

            $query = $this->ldap->query(
                $this->ldapBaseDn,
                sprintf('(&(objectClass=user)(sAMAccountName=%s))', $login)
            );

            $filter = sprintf(
                '(&(objectClass=user)(|(sAMAccountName=%s)(mail=%s)))',
                $this->ldap->escape($samAccountName, '', Ldap::ESCAPE_FILTER),
                $this->ldap->escape($courriel, '', Ldap::ESCAPE_FILTER)
            );
            $query = $this->ldap->query(
                $this->ldapBaseDn,
                $filter
            );
            $result = $query->execute();

            // count() et non empty() : $result est un objet LDAP toujours "truthy", empty() le raterait.
            if (count($result) === 0) {
                $this->logger->warning('[LDAP] 👻 Utilisateur LDAP introuvable.', [
                    'user' => $userDn,
                    'query' => $result,
                ]);
                // Message précis (-> flash) seulement si on sait déjà qu'aucun compte local n'existe,
                // sinon message volontairement imprécis (-> bloc d'erreur générique).
                if ($compteLocalInexistant) {
                    throw new PreciseAuthenticationException(self::MESSAGE_COMPTE_INEXISTANT);
                }
                throw new CustomUserMessageAuthenticationException(self::MESSAGE_IDENTIFIANTS_INCORRECTS);
            }

            // renvoie le DN : CN=NOM Prénom,OU=UTILISATEURS,...
            $entry = $result[0];
            $nom = $entry->getAttribute('sn')[0] ?? $login;
            $prenom = $entry->getAttribute('givenName')[0] ?? '';
            // Par défaut, on attribue un rôle minimal. Un gestionnaire pourra ensuite attribuer les rôles appropriés.
            $roles = ['ROLE_NONE'];

            // Revérification défensive d'isActif() : un compte désactivé a déjà fait sortir la
            // fonction plus haut, mais la connexion via AD/LDAP ne doit jamais contourner ce contrôle.
            if ($utilisateur !== null) {
                if (!$utilisateur->isActif()) {
                    $this->logger->info("[LDAP] ℹ️ Utilisateur existant mais inactif : {$courriel}");
                    throw new PreciseAuthenticationException(self::MESSAGE_COMPTE_DESACTIVE);
                }

                return $this->createPassport($courriel, $utilisateur, $request);
            }

            // Auto-provisioning : aucun compte local pour cette adresse.
            $utilisateur = new Utilisateur();
            $utilisateur->setAvatar('personne.png');
            $utilisateur->setCourriel($courriel);
            $utilisateur->setNom($nom);
            $utilisateur->setPrenom($prenom);
            $utilisateur->setRoles($roles);
            $utilisateur->setGroupeUtilisateur('En attente');
            $preference = '{"statut":{"suivi_projet":false,"favori_projet":false,"favori_version":false}, "suivi_projet":[],"favori_projet":[],"favori_version":[]}';
            $utilisateur->setPreference(json_decode($preference, true));
            // non habilité
            $utilisateur->setActif(false);
            $utilisateur->setResetPassword(false);
            $utilisateur->setPassword(
                $this->passwordHasher->hashPassword($utilisateur, bin2hex(random_bytes(32)))
            );
            $utilisateur->setDateEnregistrement(new \DateTimeImmutable());

            // Groupe par défaut
            $groupeDefault = $this->em->getRepository(GroupeUtilisateur::class)
                ->findOneBy(['groupeId' => '00000000000000000000000000']);
            if (!$groupeDefault) {
                throw new CustomUserMessageAuthenticationException(
                    'Le groupe par défaut "Utilisateur en attente" est introuvable.'
                );
            }
            $utilisateur->setGroupeId(new NilUlid());

            $this->em->persist($utilisateur);
            $this->em->flush();

            $this->logger->info("[LDAP] ℹ️ Utilisateur LDAP provisionné mais non habilité", [
                'user' => $courriel,
                'roles' => $roles
            ]);

            throw new PreciseAuthenticationException(
                "Votre compte a été créé mais n'est pas encore autorisé. Veuillez contacter un gestionnaire de l'application."
            );
        } catch (InvalidCredentialsException $e) {
            $this->logger->info("[LDAP] ⚠️ Identifiant ou mot de passe incorrect : {$courriel}");
            // Même logique que la branche "LDAP introuvable" ci-dessus.
            if ($compteLocalInexistant) {
                throw new PreciseAuthenticationException(self::MESSAGE_COMPTE_INEXISTANT);
            }
            throw new CustomUserMessageAuthenticationException(self::MESSAGE_IDENTIFIANTS_INCORRECTS);
        } catch (ExceptionInterface $e) {
            $this->logger->warning("[LDAP] 🔴 Erreur LDAP : " . $e->getMessage(), [
                'user' => $courriel
            ]);

            // Panne LDAP distinguée des identifiants rejetés (catch ci-dessus) : un utilisateur
            // purement local avec un mauvais mot de passe ne doit jamais voir un message mentionnant
            // l'annuaire d'entreprise, qu'il n'utilise peut-être même pas.
            if ($compteLocalInexistant) {
                throw new PreciseAuthenticationException(self::MESSAGE_LDAP_INDISPONIBLE);
            }
            throw new CustomUserMessageAuthenticationException(self::MESSAGE_IDENTIFIANTS_INCORRECTS);
        }
    }

    /**
     * Redirige vers le changement de mot de passe si resetPassword est posé, sinon vers l'accueil.
     *
     * @param Request $request
     * @param TokenInterface $token
     * @param string $firewallName
     *
     * @return Response|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $user = $token->getUser();
        if ($user instanceof \App\Entity\Utilisateur && $user->isResetPassword()) {
            return new RedirectResponse($this->router->generate('reset_mot_de_passe'));
        }

        return new RedirectResponse($this->router->generate('accueil'));
    }

    /**
     * @param Request $request
     * @param AuthenticationException $exception
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function onAuthenticationFailure(
        Request $request,
        AuthenticationException $exception
    ): Response {
        $this->logger->warning("[AuthenticationException] ⚠️ Échec d'authentification pour " .     $request->request->get('courriel'), [
            'error' => $exception->getMessage()
        ]);

        // Les messages "précis" (compte désactivé/inexistant, annuaire indisponible, compte en attente)
        // passent par un flash, qui laisse la place à un message plus long que le bloc d'erreur
        // générique (une seule ligne) réservé aux messages volontairement imprécis.
        if ($exception instanceof PreciseAuthenticationException) {
            $session = $request->getSession();
            if ($session instanceof \Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add('notice', [
                    'type' => 'warning',
                    'message' => $exception->getMessage(),
                ]);
            }

            return new RedirectResponse($this->getLoginUrl($request));
        }

        $request->getSession()->set(
            SecurityRequestAttributes::AUTHENTICATION_ERROR,
            $exception
        );

        $request->attributes->set(
            SecurityRequestAttributes::AUTHENTICATION_ERROR,
            $exception
        );

        return new RedirectResponse($this->getLoginUrl($request));
    }

    /**
     * @param Request $request
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    protected function getLoginUrl(Request $request): string
    {
        return $this->router->generate(self::LOGIN_ROUTE);
    }

    /**
     * @param Request $request
     * @param AuthenticationException|null $authException
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if ($request->isXmlHttpRequest() || str_contains($request->headers->get('Accept', ''), 'application/json')) {
            return new JsonResponse([
                'x-api-custom-401' => true,
                'code' => 401,
                'message' => 'Votre session a expiré. Veuillez vous reconnecter.'
            ], Response::HTTP_UNAUTHORIZED);
        }

        return new RedirectResponse($this->getLoginUrl($request));
    }

    /**
     * @param string $courriel
     * @param Utilisateur $user
     * @param Request $request
     *
     * @return Passport
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function createPassport(string $courriel, Utilisateur $user, Request $request): Passport
    {
        return new SelfValidatingPassport(
            new UserBadge($courriel, fn() => $user),
            [new CsrfTokenBadge('authenticate', $request->request->getString('_csrf_token'))]
        );
    }
}
