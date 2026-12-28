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

namespace App\Controller\Repartition;

use App\Controller\Traits\{AppUserAware, ProjetPerimetreGuard};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{Request, Response};
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Controller\Batch\BatchCollecteRepartitionController;
use App\Entity\Repartition;
use App\Service\ExtractName;
use App\Service\UserAgent\UserAgentTrackingFacade;

/**
 * Page /repartition : collecte à la volée (via token) de la répartition
 * bugs/vulnérabilités/code smells par sévérité d'un projet.
 */
class RepartitionController extends AbstractController
{
    use AppUserAware;
    use ProjetPerimetreGuard;

    private static string $erreur400 = "❌ La requête est incorrecte (Erreur 400).";
    private static string $infoAucunProjet = 'ℹ️ Sélectionnez un projet depuis la page Projet pour accéder à cette vue.';
    private static string $erreur403 = "🚫 Vous devez avoir le rôle COLLECTE pour réaliser cette action (Erreur 403).";
    private static string $page = 'projet/repartition-module.html.twig';
    private static string $europeParis = 'Europe/Paris';
    private static string $noData = 'Pas de données';

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        private EntityManagerInterface $em,
        private ExtractName $serviceExtractName,
        ParameterBagInterface $params,
        private BatchCollecteRepartitionController $batchCollecteRepartition,
        private LoggerInterface $logger,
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
     * Variables de rendu communes à toutes les pages de ce contrôleur.
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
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
     * Ajoute un flash et rend la page répartition.
     *
     * @param string $type
     * @param string $message
     * @param string $debug
     * @param array<int|string, mixed> $render
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function addFlashAndRender(string $type, string $message, string $debug, array $render): Response
    {
        $this->addFlash('notice', [
            'type' => $type,
            'message' => $message,
            'debug' => $debug
        ]);
        return $this->render(self::$page, $render);
    }

    /**
     * Décode le token de la query string en maven_key (format "epoch|maven_key").
     *
     * @param string $token
     *
     * @return string|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function decodeToken(string $token): ?string
    {
        //token=BGR2ZQL5ZQLjA3kzpv5gLF1go3IfnJ5yqUEyBzkyYJAbLKD=
        //b64=OTE2MDY5MDYwN3xmci5tYS1tb3VsaW5ldHRlOmxlLWNoYXQ=
        //rot13=BGR2ZQL5ZQLjA3kzpv5gLF1go3IfnJ5yqUEyBzkyYJAbLKD=
        $string = str_rot13($token);
        $decoded = base64_decode($string);
        $parts = preg_split("/[|]+/", $decoded);
        return ($parts !== false && count($parts) === 2) ? $parts[1] : null;
    }

    /**
     * Page /repartition : décode le token, vérifie le périmètre et lance la
     * collecte SonarQube pour le projet désigné.
     *
     * @param Request $request
     *
     * @return Response
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/repartition', name: 'repartition', methods: ['GET'])]
    public function repartition(Request $request): Response
    {
        $this->tracking->track('REPARTITION_MODULE');

        $user = $this->appUser();

        $this->logger->info('[Répartition] ℹ️ Chargement de la page.', [
            'user' => $user->getUserIdentifier()
        ]);

        $repartitionRepos = $this->em->getRepository(Repartition::class);

        $render = $this->genericRender();
        $render['mon_application'] = 'N.C';
        $render['maven_key'] = 'N.C';
        $render['setup'] = 'N.C';
        $render['statut'] = 'N.C';
        $render['information'] = [
            'BUG' => ['total' => 0, 'blocker' => 0, 'critical' => 0, 'major' => 0, 'minor' => 0, 'info' => 0],
            'VULNERABILITY' => ['total' => 0, 'blocker' => 0, 'critical' => 0, 'major' => 0, 'minor' => 0, 'info' => 0],
            'CODE_SMELL' => ['total' => 0, 'blocker' => 0, 'critical' => 0, 'major' => 0, 'minor' => 0, 'info' => 0]
        ];
        $token = $request->query->get('token');
        $debug = '';

        // Token absent = navigation sans contexte, pas une anomalie — contrairement à
        // un token présent mais indécodable (decodeToken plus bas), qui reste une 400.
        if (empty($token)) {
            $this->logger->info('[Répartition] ℹ️ Token absent, aucun projet sélectionné.', [
                'user' => $user->getUserIdentifier(),
            ]);
            return $this->addFlashAndRender('info', self::$infoAucunProjet, $debug, $render);
        }

        if (!$this->isGranted('ROLE_COLLECTE')) {
            $this->logger->warning("[Répartition] 🚫 Accès refusé pour l'utilisateur (pas le rôle ROLE_COLLECTE).");
            return $this->addFlashAndRender('warning', self::$erreur403, $debug, $render);
        }

        $mavenKey = $this->decodeToken($token);
        if (null === $mavenKey) {
            $this->logger->error('[Répartition] ❌ Décodage du token en erreur.', [
                'token' => $token,
            ]);
            return $this->addFlashAndRender('error', self::$erreur400, $debug, $render);
        }

        // Filtrage par groupe fonctionnel (aligné sur Owasp/Cosui/CleanCode) :
        // ROLE_COLLECTE seul ne garantit pas que la maven_key du token appartienne
        // au périmètre de l'utilisateur authentifié.
        $perimetre = $this->verifierPerimetreProjet($mavenKey, '[Répartition]');
        if ($perimetre['code'] !== 200) {
            $message = $perimetre['message']
                ?? "Une erreur est survenue lors de la vérification du périmètre (Erreur {$perimetre['code']}).";
            return $this->addFlashAndRender('warning', $message, $debug, $render);
        }

        $categories = ['BUG', 'VULNERABILITY', 'CODE_SMELL'];
        $information = [];

        foreach ($categories as $category) {
            $information[$category] = $this->batchCollecteRepartition->CollecteRepartitionModule($mavenKey, $category);
            if ($information[$category]['code'] != 200) {
                $this->logger->error('[Répartition] ❌ La collecte des données SonarQube à échouée.', [
                    'category' => $category,
                ]);
                return $this->addFlashAndRender('error', "❌ La collecte des données SonarQube à échouée.", $debug, $render);
            }
        }

        $app = $this->serviceExtractName->extractNameFromMavenKey($mavenKey);

        $setup = (int) round(microtime(true) * 1000);

        $map = [
            'maven_key' => $mavenKey,
            'name' => $app,
            'setup' => $setup,

            'bug_blocker' => $information['BUG']['blocker'] ?? 0,
            'bug_critical' => $information['BUG']['critical'] ?? 0,
            'bug_major' => $information['BUG']['major'] ?? 0,
            'bug_minor' => $information['BUG']['minor'] ?? 0,
            'bug_info' => $information['BUG']['info'] ?? 0,

            'vulnerability_blocker' => $information['VULNERABILITY']['blocker'] ?? 0,
            'vulnerability_critical' => $information['VULNERABILITY']['critical'] ?? 0,
            'vulnerability_major' => $information['VULNERABILITY']['major'] ?? 0,
            'vulnerability_minor' => $information['VULNERABILITY']['minor'] ?? 0,
            'vulnerability_info' => $information['VULNERABILITY']['info'] ?? 0,

            'code_smell_blocker' => $information['CODE_SMELL']['blocker'] ?? 0,
            'code_smell_critical' => $information['CODE_SMELL']['critical'] ?? 0,
            'code_smell_major' => $information['CODE_SMELL']['major'] ?? 0,
            'code_smell_minor' => $information['CODE_SMELL']['minor'] ?? 0,
            'code_smell_info' => $information['CODE_SMELL']['info'] ?? 0,

            'mode_collecte' => 'COLLECTE',
            'utilisateur_collecte' => $this->appUser()->getCourriel(),
            'date_enregistrement' => new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis))
        ];

        $repartition = $repartitionRepos->selectOrUpdateRepartitionInitial($map);
        if ($repartition['code'] != 200) {
            $this->logger->error("[Répartition] ❌ L'enregistrement des données initiales a échouées.", [
                'code' => $repartition['code'],
                'erreur' => $repartition['erreur'] ?? self::$noData
            ]);
            return $this->addFlashAndRender('error', "❌ L'enregistrement des données initiales a échouées.", $repartition['erreur'] ?? self::$noData, $render);
        }

        $render['mon_application'] = $app;
        $render['maven_key'] = $mavenKey;
        $render['setup'] = $setup;
        $render['statut'] = 'initial';
        $render['information'] = $information;
        return $this->render(self::$page, $render);
    }
}
