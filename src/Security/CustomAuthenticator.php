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
 * [Description CustomAuthenticator]
 */
class CustomAuthenticator extends AbstractLoginFormAuthenticator
{

    public const LOGIN_ROUTE = 'login';

    /**
     * MODIF 2026-12-02 : messages des 2 cas désormais traités explicitement - voir authenticate().
     */
    private const MESSAGE_COMPTE_INEXISTANT = "Aucun compte ne correspond à cet identifiant. Contactez un gestionnaire de l'application, ou connectez-vous avec un compte d'entreprise valide.";
    private const MESSAGE_COMPTE_DESACTIVE = "Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application.";
    private const MESSAGE_IDENTIFIANTS_INCORRECTS = "Identifiant ou mot de passe incorrect.";

    /**
     * MODIF 2026-12-02 : panne LDAP (serveur injoignable) ≠ identifiants rejetés par LDAP - voir catch
     * (ExceptionInterface) dans authenticate().
     * Uniquement pour un login SANS compte local : on ne peut alors ni confirmer ni infirmer
     * l'existence d'un compte d'entreprise (le serveur n'a pas répondu), donc on ne peut pas affirmer
     * "aucun compte" - message informative plutôt qu'un diagnostic qu'on n'est pas en mesure de poser.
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
    ) {}

    /**
     * [Description for authenticate]
     *
     * Processus d'authentification
     *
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

        // Normalisation du login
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
         * MODIF 2026-12-02 : un seul lookup, SANS filtre "actif", pour distinguer explicitement
         * les trois cas suivants :
         *   1. aucun compte local pour cette adresse -> on tente malgré tout l'authentification
         *      LDAP (enrôlement de nouveaux comptes d'entreprise, auto-provisioning ci-dessous) ;
         *   2. un compte existe mais est désactivé -> on sort IMMÉDIATEMENT, sans jamais tester
         *      le mot de passe local NI tenter un bind LDAP (évite de consommer une tentative de
         *      bind inutile côté annuaire d'entreprise - risque de verrouillage de compte/IP côté AD) ;
         *   3. un compte existe et est actif -> flux normal (local, puis LDAP en repli), message
         *      volontairement imprécis en cas d'échec des deux pour ne jamais indiquer l'origine
         *      du problème.
         *
         * Avant ce correctif, le lookup filtrait déjà sur "actif" : un compte désactivé ressortait
         * donc comme "introuvable" (même résultat que le cas 1), et l'exécution tombait dans la branche
         * LDAP - qui échouait généralement avec le message générique "Identifiant ou mot de passe
         * incorrect", au lieu du vrai message "compte désactivé".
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

            // Bind direct via UPN
            $userDn = $courriel; // Utiliser le courriel comme DN pour le bind LDAP

            $this->ldap->bind($userDn, $passwordRaw);

            // Bind technique pour recherche
            $this->ldap->bind(
                $_ENV['LDAP_BIND_DN'] ?? '',
                $_ENV['LDAP_BIND_PASSWORD'] ?? ''
            );

            // Recherche utilisateur
            $query = $this->ldap->query(
                $_ENV['LDAP_BASE_DN'] ?? '',
                sprintf('(&(objectClass=user)(sAMAccountName=%s))', $login)
            );

            $filter = sprintf(
                '(&(objectClass=user)(|(sAMAccountName=%s)(mail=%s)))',
                $this->ldap->escape($samAccountName, '', Ldap::ESCAPE_FILTER),
                $this->ldap->escape($courriel, '', Ldap::ESCAPE_FILTER)
            );
            $query = $this->ldap->query(
                $_ENV['LDAP_BASE_DN'] ?? '',
                $filter
            );
            $result = $query->execute();

            // NON je ne veux pas empty() je veux un count() !!!!
            if (count($result) === 0) {
                $this->logger->warning('[LDAP] 👻 Utilisateur LDAP introuvable.', [
                    'user' => $userDn,
                    'query' => $result,
                ]);
                /**
                 * MODIF 2026-12-02 : message précis (-> flash, cf. onAuthenticationFailure())
                 * quand on sait déjà (lookup local ci-dessus) qu'aucun compte n'existe pour cette
                 * adresse - sinon (compte local actif existant, mot de passe local ET LDAP en échec)
                 * message volontairement imprécis, inchangé (-> bloc d'erreur générique existant).*/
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

            // --------------------
            // Compte local déjà existant (actif - un compte désactivé a déjà
            // fait sortir la fonction plus haut, AVANT ce bind LDAP). On revérifie
            // explicitement isActif() ici (défensif) : la connexion via AD/LDAP ne doit jamais
            // contourner ce contrôle, même si le lookup initial garantit déjà cette invariant à ce
            // stade.
            // --------------------
            if ($utilisateur !== null) {
                if (!$utilisateur->isActif()) {
                    $this->logger->info("[LDAP] ℹ️ Utilisateur existant mais inactif : {$courriel}");
                    throw new PreciseAuthenticationException(self::MESSAGE_COMPTE_DESACTIVE);
                }

                // Utilisateur local existant et actif → connexion LDAP OK
                return $this->createPassport($courriel, $utilisateur, $request);
            }

            // --------------------
            // Création auto-provision (aucun compte local pour cette adresse)
            // --------------------
            $utilisateur = new Utilisateur();
            $utilisateur->setAvatar('personne.png');
            $utilisateur->setCourriel($courriel);
            $utilisateur->setNom($nom);
            $utilisateur->setPrenom($prenom);
            $utilisateur->setRoles($roles);
            $utilisateur->setGroupeUtilisateur('En attente');
            $preference = '{"statut":{"suivi_projet":false,"favori_projet":false,"favori_version":false}, "suivi_projet":[],"favori_projet":[],"favori_version":[]}';
            $utilisateur->setPreference(json_decode($preference, true));
            $utilisateur->setActif(false); // non habilité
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
            $utilisateur->setGroupeId(new NilUlid()); // Générer un nouvel ULID pour le groupeId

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
            /**
             * MODIF 2026-12-02 : même logique que la branche "LDAP introuvable" ci-dessus - message
             * précis (-> flash) seulement si on sait déjà qu'aucun compte local n'existe pour cette
             * adresse, sinon message générique inchangé (-> bloc d'erreur existant).*/
            if ($compteLocalInexistant) {
                throw new PreciseAuthenticationException(self::MESSAGE_COMPTE_INEXISTANT);
            }
            throw new CustomUserMessageAuthenticationException(self::MESSAGE_IDENTIFIANTS_INCORRECTS);
        } catch (ExceptionInterface $e) {
            $this->logger->warning("[LDAP] 🔴 Erreur LDAP : " . $e->getMessage(), [
                'user' => $courriel
            ]);

            /**
             * MODIF 2026-12-02 : panne LDAP (serveur injoignable) distinguée des identifiants rejetés
             * (InvalidCredentialsException, catch ci-dessus) - un utilisateur purement local dont le
             * mot de passe local est faux ne doit jamais voir un message mentionnant l'annuaire
             * d'entreprise, qu'il n'utilise peut-être même pas. À l'inverse, sans compte local, on ne
             * peut ni confirmer ni infirmer l'existence d'un compte d'entreprise (le serveur n'a pas
             * répondu) - message (-> flash) plutôt que "aucun compte" (affirmation qu'on n'est pas en
             * mesure de poser dans ce cas précis).*/
            if ($compteLocalInexistant) {
                throw new PreciseAuthenticationException(self::MESSAGE_LDAP_INDISPONIBLE);
            }
            throw new CustomUserMessageAuthenticationException(self::MESSAGE_IDENTIFIANTS_INCORRECTS);
        }
    }

    /**
     * [Description for onAuthenticationSuccess]
     *
     * Si le courriel existe et le credential est bon on redirige vers accueil
     * Si l'attribut est égale à 1 on redirige sur la page de changement du mot de passe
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
     * [Description for onAuthenticationFailure]
     *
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

        /**
         * MODIF 2026-12-02 : les messages "précis" (PreciseAuthenticationException - compte désactivé,
         * compte inexistant, annuaire d'entreprise indisponible, compte créé en attente d'habilitation)
         * passent désormais par le système de message flash (addFlash), qui laisse la place à
         * un message plus long et mieux mis en forme que le bloc d'erreur générique existant (une seule
         * ligne, `error.messageKey`). Les messages volontairement imprécis ("Identifiant ou mot de
         * passe incorrect") restent sur ce bloc générique, inchangé.
         */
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

        // 1. Stocker dans la session (clé Symfony)
        $request->getSession()->set(
            SecurityRequestAttributes::AUTHENTICATION_ERROR,
            $exception
        );

        // 2. AUSSI dans les attributs de la requête
        $request->attributes->set(
            SecurityRequestAttributes::AUTHENTICATION_ERROR,
            $exception
        );

        return new RedirectResponse($this->getLoginUrl($request));
    }

    /**
     * [Description for getLoginUrl]
     *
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
     * [Description for start]
     *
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
        // Si requête AJAX / JSON -> renvoyer JSON (pour les front-end fetch/ajax)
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
     * [Description for createPassport]
     *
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
