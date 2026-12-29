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
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Bundle\SecurityBundle\Security;
use \Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Utilisateur;

/**
 * Changement de l'avatar de l'utilisateur connecté.
 */
class ChangeMeController extends AbstractController
{
    use AppUserAware;

    private static string $europeParis = "Europe/Paris";
    private static string $erreur400 = "La requête est incorrecte (Erreur 400).";
    private static string $erreur403 = "Vous devez avoir le rôle UTILISATEUR pour réaliser cette action (Erreur 403).";
    private static string $loggerE400 = "[Change-Me] ❌ Requête invalide : clé 'avatar' manquante ou JSON mal formé.";
    private static string $loggerE403 = "[Change-Me] 🚫 Accès refusé pour l'utilisateur (pas le rôle ROLE_UTILISATEUR).";
    private static string $noData = 'Pas de données';

    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private LoggerInterface $logger,
    ) {}

    private const RULES = [
        'chiffre'    => 1,
        'emoticon'   => 35,
        'fille-1'    => 27,
        'fille-2'    => 26,
        'garcon-1'   => 23,
        'garcon-02'  => 24,
    ];

    /**
     * Valide le format "dossier/NN" et vérifie que NN est dans la plage autorisée pour ce dossier (RULES).
     *
     * @param string $avatar
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function isValid(string $avatar): bool
    {
        if (!preg_match('#^([a-z0-9-]+)/(\d{2})$#iu', $avatar, $matches)) {
            return false;
        }

        $folder = $matches[1];
        $number = (int) $matches[2];

        if (!isset(self::RULES[$folder])) {
            return false;
        }

        return $number >= 1 && $number <= self::RULES[$folder];
    }

    /**
     * Change l'avatar de l'utilisateur connecté.
     *
     * @param Request $request
     * @param TokenInterface $token
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/utilisateur/change-me', name: 'user_change_me')]
    public function userChangeMe(Request $request, TokenInterface $token): JsonResponse
    {

        $this->logger->info("[API] 📥 Requête reçue sur /api/collecte/information");

        $data = json_decode($request->getContent());

        if (!$this->isGranted('ROLE_UTILISATEUR')) {
            $this->logger->warning(self::$loggerE403, [
                'utilisateur' => $this->security->getUser()?->getUserIdentifier()
            ]);

            return new JsonResponse([
                'code' => 403,
                'type' => 'warning',
                'message' => self::$erreur403
            ], Response::HTTP_OK);
        }

        if (!is_object($data) || !property_exists($data, 'avatar') || !is_string($data->avatar)) {
            $this->logger->error(self::$loggerE400, [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $utilisateur = $token->getUser();

        if (!$utilisateur instanceof Utilisateur) {
            $this->logger->error('[Change-Me] 🚫 Utilisateur non valide dans le token.');
            throw new  UserNotFoundException('$user doit être une instance de User.');
        }

        if (!$this->isValid($data->avatar)) {
            $this->logger->error(
                "[Change-Me] ❌ l'URL de l'avatar est incorrecte.",
                [
                    'utilisateur' => $this->security->getUser()?->getUserIdentifier(),
                    'URL' => $data->avatar ?? 'inconnu'
                ]
            );
            throw new \InvalidArgumentException('Avatar invalide');
        }

        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));
        $utilisateur->setAvatar($data->avatar . '.png');
        $utilisateur->setDateModification($date);
        $this->em->flush();

        $courriel = $this->appUser()->getCourriel() ?? self::$noData;
        $this->logger->info("[Change-Me] ℹ️ mise à jour de l'avatar pour $courriel.");

        return new JsonResponse(
            [
                'code' => 200,
                'message' => "L'avatar a été mise à jour avec succès."
            ],
            Response::HTTP_OK
        );
    }
}
