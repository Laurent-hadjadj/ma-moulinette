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

namespace App\Controller\Admin;

use App\Controller\Traits\AppUserAware;
use App\Repository\CodeApplicationRepository;
use App\Service\CodeApplicationJsonExporter;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * [Description CodeApplicationController]
 *
 * Page d'administration des codes applicatifs ("code APP") par projet, utilisés
 * comme tag métier par app:sonar:update-tags. Remplace le dépôt manuel du
 * fichier var/liste_code_appli.json : chaque enregistrement ici régénère ce
 * même fichier (CodeApplicationJsonExporter), le batch n'a besoin d'aucune
 * modification.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[IsGranted('ROLE_BATCH', message: 'Vous ne disposez pas des droits suffisants pour accéder à cette page.', statusCode: 403)]
class CodeApplicationController extends AbstractController
{
    use AppUserAware;

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        ParameterBagInterface $params,
        private readonly LoggerInterface $logger,
        private readonly CodeApplicationRepository $repository,
        private readonly CodeApplicationJsonExporter $exporter,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
    }

    /**
     * [Description for genericRender]
     *
     * @return array<string, mixed>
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
            'date_copyright' => $this->dateCopyright,
        ];
    }

    /**
     * [Description for index]
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/admin/codes-applicatifs', name: 'admin_code_application_index')]
    public function index(): Response
    {
        return $this->render('admin/code_application/index.html.twig', $this->genericRender());
    }

    /**
     * [Description for list]
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/admin/codes-applicatifs/list', name: 'admin_code_application_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $result = $this->repository->listeProjetsAvecCode();
        if ($result['code'] !== 200) {
            $this->logger->error('[CodeApplication] ❌ Échec de listeProjetsAvecCode.', [
                'code' => $result['code'],
                'erreur' => $result['erreur'],
            ]);
            return new JsonResponse([
                'code' => $result['code'],
                'type' => 'error',
                'message' => sprintf('La récupération de la liste a échoué (Erreur %s).', $result['code']),
            ], Response::HTTP_OK);
        }

        return new JsonResponse([
            'code' => 200,
            'projets' => $result['liste'],
        ], Response::HTTP_OK);
    }

    /**
     * [Description for save]
     *
     * Enregistre (ou efface, si code vide) le code applicatif d'un projet, puis
     * régénère le fichier JSON de tags métier.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/admin/codes-applicatifs/enregistrer', name: 'admin_code_application_save', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'maven_key') || !is_string($data->maven_key) || $data->maven_key === ''
            || !property_exists($data, 'code_app') || !is_string($data->code_app)
            || !property_exists($data, '_token') || !is_string($data->_token)
        ) {
            $this->logger->error('[CodeApplication] ❌ Requête d\'enregistrement invalide.');
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => 'Requête invalide (Erreur 400).',
            ], Response::HTTP_OK);
        }

        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('code_application', $data->_token))) {
            $this->logger->error('[CodeApplication] ❌ Jeton CSRF invalide.', ['maven_key' => $data->maven_key]);
            return new JsonResponse([
                'code' => 403,
                'type' => 'error',
                'message' => 'Jeton de sécurité invalide (Erreur 403).',
            ], Response::HTTP_OK);
        }

        $codeApp = trim($data->code_app);
        if ($codeApp !== '' && !preg_match('/^[a-zA-Z \-]{1,12}$/', $codeApp)) {
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => 'Le code applicatif ne peut contenir que des lettres, espaces et tirets, dans la limite de 12 caractères (Erreur 400).',
            ], Response::HTTP_OK);
        }

        $result = $this->repository->upsertCodeApp(
            $data->maven_key,
            $codeApp === '' ? null : $codeApp,
            $this->appUser()->getCourriel()
        );
        if ($result['code'] !== 200) {
            $this->logger->error('[CodeApplication] ❌ Échec de upsertCodeApp.', [
                'maven_key' => $data->maven_key,
                'code' => $result['code'],
                'erreur' => $result['erreur'],
            ]);
            return new JsonResponse([
                'code' => $result['code'],
                'type' => 'error',
                'message' => sprintf('L\'enregistrement a échoué (Erreur %s).', $result['code']),
            ], Response::HTTP_OK);
        }

        $export = $this->exporter->export();
        if ($export['code'] !== 200) {
            // Code enregistré en base, mais le fichier n'a pas pu être régénéré : app:sonar:update-tags
            // relira l'ancien fichier au prochain passage. Avertissement explicite plutôt qu'un succès trompeur.
            return new JsonResponse([
                'code' => $export['code'],
                'type' => 'warning',
                'message' => sprintf(
                    'Code enregistré, mais la régénération du fichier a échoué (Erreur %s). %s',
                    $export['code'],
                    $export['erreur']
                ),
            ], Response::HTTP_OK);
        }

        $this->logger->info('[CodeApplication] ℹ️ Code applicatif enregistré.', [
            'maven_key' => $data->maven_key,
            'code_app' => $codeApp,
            'par' => $this->appUser()->getCourriel(),
        ]);

        return new JsonResponse([
            'code' => 200,
            'maven_key' => $data->maven_key,
            'code_app' => $codeApp === '' ? null : $codeApp,
        ], Response::HTTP_OK);
    }
}
