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

namespace App\Controller\Auth;

use App\Controller\Traits\AppUserAware;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Utilisateur;
use App\Form\ResetPasswordFormType;
use App\Service\UserAgent\UserAgentTrackingFacade;

/**
 * Changement de mot de passe de l'utilisateur connecté (formulaire + verrouillage
 * après 5 tentatives) et statut "mot de passe à réinitialiser".
 */
class ResetPasswordController extends AbstractController
{
    use AppUserAware;

    private static string $europeParis = "Europe/Paris";
    private static string $erreur400 = "La requête est incorrecte (Erreur 400).";
    private static string $noData = 'Pas de données';

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        private EntityManagerInterface $em,
        ParameterBagInterface $params,
        private LoggerInterface $logger,
        private UserPasswordHasherInterface $passwordHasher,
        private UserAgentTrackingFacade $tracking
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
    }

    /**
     * Valeurs par défaut communes à tous les rendus de cette page.
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function genericRender(): array
    {
        return [
            'type_footer' => null,
            'logo_entreprise' => $this->logoEntreprise,
            'marque_entreprise_short' => $this->marqueEntrepriseShort,
            'marque_entreprise_long' => $this->marqueEntrepriseLong,
            'env' => $this->environnement,
            'version' => $this->version,
            'date_copyright' => $this->dateCopyright
        ];
    }

    /**
     * Formulaire de changement de mot de passe : verrouille le compte après 5 échecs
     * de saisie de l'ancien mot de passe.
     *
     * @param Request $request
     * @param TokenInterface $token
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/mot-de-passe/mise-a-jour', name: 'reset_mot_de_passe')]
    public function resetMotDePasse(Request $request, TokenInterface $token): Response
    {
        $this->tracking->track('RESET_PASSWORD');

        $utilisateur = $token->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            $this->logger->error('[Reset-Password] 🚫 Utilisateur non valide dans le token.');
            throw new  UserNotFoundException('$user doit être une instance de User.');
        }

        $courriel = $utilisateur->getCourriel();
        $resetPasswordCount = $utilisateur->getResetPasswordCount();
        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $form = $this->createForm(ResetPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ancienMotDePasse = $form->get('ancienMotDePasse')->getData();
            $isValidPassword = $this->passwordHasher->isPasswordValid($utilisateur, $ancienMotDePasse);

            if ($isValidPassword === false) {
                // Verrouillage après 5 tentatives infructueuses.
                if ($resetPasswordCount >= 5) {
                    return $this->redirectToRoute('logout');
                }
                $this->logger->warning("[Reset-Password] ⚠️ Mot de passe incorrect pour $courriel (tentative n°$resetPasswordCount).");

                $r = 5 - $resetPasswordCount;
                $s = ($r === 1) ? '' : 's';
                $message = "Votre mot de passe est incorrect (" . $r . " tentative" . $s . " restante" . $s . ").";
                $this->addFlash('notice', [
                    'type' => 'warning',
                    'message' => $message
                ]);

                $utilisateur->setResetPasswordCount($resetPasswordCount + 1);
                $utilisateur->setDateModification($date);
                $utilisateur->setActif(false);
                $this->em->flush();

                $this->logger->info("[Reset-Password] ℹ️ le nombre de tentative a été incrémenté pour [$courriel].");
                return $this->redirectToRoute('reset_mot_de_passe');
            }

            $plainPassword = \Normalizer::normalize($form->get('plainPassword')->getData(), \Normalizer::FORM_C);
            $encodedPassword = $this->passwordHasher->hashPassword($utilisateur, $plainPassword);

            $utilisateur->setResetpassword(false);
            $utilisateur->setResetpasswordCount(1);
            $utilisateur->setPassword($encodedPassword);
            $utilisateur->setDateModification($date);
            $this->em->flush();

            $message = "📌 Votre mot de passe a été changé avec succès.";
            $this->addFlash('notice', [
                'type' => 'success',
                'message' => $message
            ]);
            return $this->redirectToRoute('accueil');
        }

        $render = $this->genericRender();
        $render['resetPasswordForm'] = $form->createView();
        $render['courriel'] = $courriel;
        return $this->render('auth/reset.html.twig', $render);
    }

    /**
     * Met à jour le statut "mot de passe à réinitialiser" de l'utilisateur connecté.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/mot-de-passe/mise-a-jour', name: 'api_reset_mot_de_passe', methods: 'POST')]
    public function apiResetMotDePasse(Request $request): Response
    {
        $userEntity = $this->em->getRepository(Utilisateur::class);
        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'reset_password')) {
            $this->logger->error('[API Reset-Password] ❌ Body invalide dans la requête.', [
                'payload' => $data ?? self::$noData
            ]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $reset_password = $data->reset_password ?? false;
        $date_modification = new \DateTime('now', new \DateTimeZone(self::$europeParis));
        $courriel = $this->appUser()->getCourriel();

        $map = [
            'reset_password' => $reset_password,
            'date_modification' => $date_modification,
            'courriel' => $courriel
        ];

        $r = $userEntity->updateUtilisateurResetPassword($map);
        if ($r['code'] != 200) {
            $this->logger->error('[API Reset-Password] ❌ Échec de la requête updateUtilisateurResetPassword.', [
                'code' => $r['code'],
                'erreur' => $r['erreur'] ?? self::$noData,
                'courriel' => $courriel
            ]);
            return new JsonResponse([
                'code' => $r['code'],
                'type' => 'error',
                'message' => "Échec de mise à jour du status de mise à jour du mot de passe (Erreur {$r['code']}).",
                'trace' => $r['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $this->logger->info("[API Reset-Password] ℹ️ Succès update pour $courriel.");
        return new JsonResponse(['code' => 200], Response::HTTP_OK);
    }
}
