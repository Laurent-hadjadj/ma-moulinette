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
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Psr\Log\LoggerInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, RedirectResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;

/**
 * Activation/désactivation en self-service du MFA (TOTP), non obligatoire.
 * Le secret généré n'est jamais persisté tant que l'utilisateur n'a pas prouvé
 * qu'il l'a bien enregistré dans son application d'authentification.
 */
class MfaController extends AbstractController
{
    use AppUserAware;

    private const SESSION_KEY = 'mfa_pending_secret';
    private static string $erreur400 = "La requête est incorrecte (Erreur 400).";
    private static string $noData = 'Pas de données';

    public function __construct(
        private LoggerInterface $logger,
        private TotpAuthenticatorInterface $totpAuthenticator,
    ) {}

    /**
     * Génère un secret TOTP (non persisté - en session le temps de la
     * confirmation) et renvoie son QR code (SVG) + la clé manuelle de secours.
     */
    #[Route('/api/secure/mfa/demarrer', name: 'api_mfa_demarrer', methods: ['POST'])]
    public function demarrer(Request $request): JsonResponse
    {
        $user = $this->appUser();
        $secret = $this->totpAuthenticator->generateSecret();

        // Secret posé en mémoire le temps de générer le QR code - jamais flush().
        $user->setTotpSecret($secret);
        $qrContent = $this->totpAuthenticator->getQRContent($user);

        $request->getSession()->set(self::SESSION_KEY, $secret);

        $this->logger->info('[MFA] ℹ️ Démarrage de l’activation.', ['utilisateur' => $user->getCourriel()]);

        return new JsonResponse([
            'code' => 200,
            'secret' => $secret,
            'qr_svg' => $this->renderQrCodeSvg($qrContent),
        ], Response::HTTP_OK);
    }

    /**
     * Vérifie le code saisi contre le secret en attente et persiste si valide.
     */
    #[Route('/api/secure/mfa/confirmer', name: 'api_mfa_confirmer', methods: ['POST'])]
    public function confirmer(Request $request, UtilisateurRepository $utilisateurRepository): JsonResponse
    {
        $data = json_decode($request->getContent());
        if ($data === null || !property_exists($data, 'code')) {
            $this->logger->error('[MFA] ❌ Body invalide dans la requête de confirmation.', [
                'payload' => $data ?? self::$noData
            ]);
            return new JsonResponse(['code' => 400, 'type' => 'error', 'message' => self::$erreur400], Response::HTTP_OK);
        }

        $secret = $request->getSession()->get(self::SESSION_KEY);
        if (!is_string($secret) || $secret === '') {
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => "⚠️ Aucune activation en cours, recommencez (Erreur 400)."
            ], Response::HTTP_OK);
        }

        $user = $this->appUser();
        $user->setTotpSecret($secret);

        if (!$this->totpAuthenticator->checkCode($user, (string) $data->code)) {
            return new JsonResponse([
                'code' => 422,
                'type' => 'error',
                'message' => "❌ Le code saisi est invalide (Erreur 422)."
            ], Response::HTTP_OK);
        }

        $r = $utilisateurRepository->enableTotp($user->getCourriel(), $secret);
        if ($r['code'] !== 200) {
            $this->logger->error('[MFA] ❌ Échec de la persistance du secret TOTP.', [
                'code' => $r['code'],
                'erreur' => $r['erreur'] ?? self::$noData,
                'utilisateur' => $user->getCourriel()
            ]);
            return new JsonResponse([
                'code' => $r['code'],
                'type' => 'error',
                'message' => "Échec de l'activation du MFA (Erreur {$r['code']}).",
                'trace' => $r['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $request->getSession()->remove(self::SESSION_KEY);
        $this->logger->info('[MFA] ℹ️ Activation confirmée.', ['utilisateur' => $user->getCourriel()]);

        return new JsonResponse(['code' => 200], Response::HTTP_OK);
    }

    /**
     * Désactive le MFA - exige un code TOTP valide (jamais le mot de passe seul :
     * si le mot de passe est compromis, le 2nd facteur doit rester un rempart).
     */
    #[Route('/api/secure/mfa/desactiver', name: 'api_mfa_desactiver', methods: ['POST'])]
    public function desactiver(Request $request, UtilisateurRepository $utilisateurRepository): JsonResponse
    {
        $data = json_decode($request->getContent());
        if ($data === null || !property_exists($data, 'code')) {
            $this->logger->error('[MFA] ❌ Body invalide dans la requête de désactivation.');
            return new JsonResponse(['code' => 400, 'type' => 'error', 'message' => self::$erreur400], Response::HTTP_OK);
        }

        $user = $this->appUser();
        $code = (string) $data->code;

        if ($code === '' || !$this->totpAuthenticator->checkCode($user, $code)) {
            return new JsonResponse([
                'code' => 422,
                'type' => 'error',
                'message' => "❌ Le code saisi est invalide (Erreur 422)."
            ], Response::HTTP_OK);
        }

        return $this->disableTotpEtRepondre($user, $utilisateurRepository);
    }

    /**
     * Révoque le MFA depuis la page de challenge /2fa (code perdu, nouveau
     * matériel) - exige un code TOTP valide, le mot de passe a déjà été vérifié
     * pour atteindre cette page. Termine la session en cours : il faut se
     * reconnecter (sans MFA, le temps d'en activer un nouveau depuis "Mes
     * informations").
     */
    #[Route('/2fa/revoquer', name: 'mfa_2fa_revoquer', methods: ['POST'])]
    public function revoquerPendantChallenge(
        Request $request,
        UtilisateurRepository $utilisateurRepository,
        TokenStorageInterface $tokenStorage,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('mfa_2fa_revoquer', (string) $request->request->get('_csrf_mfa_2fa_revoquer'))) {
            $this->addFlash('notice', ['type' => 'error', 'message' => self::$erreur400]);
            return $this->redirectToRoute('2fa_login');
        }

        $user = $this->appUser();
        $code = (string) $request->request->get('_auth_code', '');

        if ($code === '' || !$this->totpAuthenticator->checkCode($user, $code)) {
            $this->addFlash('notice', ['type' => 'error', 'message' => "❌ Le code saisi est invalide (Erreur 422)."]);
            return $this->redirectToRoute('2fa_login');
        }

        $r = $utilisateurRepository->disableTotp($user->getCourriel());
        if ($r['code'] !== 200) {
            $this->logger->error('[MFA] ❌ Échec de la révocation depuis /2fa.', [
                'code' => $r['code'],
                'erreur' => $r['erreur'] ?? self::$noData,
                'utilisateur' => $user->getCourriel()
            ]);
            $this->addFlash('notice', ['type' => 'error', 'message' => "Échec de la révocation du MFA (Erreur {$r['code']})."]);
            return $this->redirectToRoute('2fa_login');
        }

        $this->logger->warning('[MFA] ⚠️ MFA révoqué depuis la page de challenge (code valide fourni).', [
            'utilisateur' => $user->getCourriel()
        ]);

        $tokenStorage->setToken(null);
        $request->getSession()->invalidate();
        $this->addFlash('notice', [
            'type' => 'success',
            'message' => "✅ Le MFA a été révoqué. Reconnectez-vous, puis réactivez-le depuis \"Mes informations\" sur votre nouveau matériel."
        ]);

        return $this->redirectToRoute('login');
    }

    /**
     * Page de ré-enrôlement obligatoire (téléphone perdu, MFA révoqué par un
     * gestionnaire) - aucune échappatoire, voir MfaReenrollmentRequiredSubscriber
     * qui bloque toute autre page tant que ce flag est posé. Hors cas de ce flag,
     * redirige vers l'accueil (page orpheline).
     */
    #[Route('/mfa/reenrolement', name: 'mfa_reenrolement')]
    public function reenrolement(): Response
    {
        $user = $this->appUser();
        if (!$user->isMfaReenrollmentRequired()) {
            return $this->redirectToRoute('accueil');
        }

        return $this->render('auth/mfa_reenrolement.html.twig');
    }

    private function disableTotpEtRepondre(Utilisateur $user, UtilisateurRepository $utilisateurRepository): JsonResponse
    {
        $r = $utilisateurRepository->disableTotp($user->getCourriel());
        if ($r['code'] !== 200) {
            $this->logger->error('[MFA] ❌ Échec de la désactivation.', [
                'code' => $r['code'],
                'erreur' => $r['erreur'] ?? self::$noData,
                'utilisateur' => $user->getCourriel()
            ]);
            return new JsonResponse([
                'code' => $r['code'],
                'type' => 'error',
                'message' => "Échec de la désactivation du MFA (Erreur {$r['code']}).",
                'trace' => $r['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $this->logger->info('[MFA] ℹ️ Désactivation confirmée.', ['utilisateur' => $user->getCourriel()]);

        return new JsonResponse(['code' => 200], Response::HTTP_OK);
    }

    private function renderQrCodeSvg(string $qrContent): string
    {
        $renderer = new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd());
        return (new Writer($renderer))->writeString($qrContent);
    }
}
