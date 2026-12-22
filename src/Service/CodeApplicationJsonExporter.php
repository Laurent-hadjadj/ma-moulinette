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

namespace App\Service;

use App\Repository\CodeApplicationRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * [Description CodeApplicationJsonExporter]
 *
 * Régénère le fichier JSON de tags métier (var/liste_code_appli.json) depuis la
 * table code_application, à chaque enregistrement fait depuis la page
 * /admin/codes-applicatifs. Remplace le dépôt manuel du fichier -
 * app:sonar:update-tags (UpdateSonarqubeTagsCommand::loadBusinessTagMap())
 * continue de le lire tel quel, sans aucune modification de son côté : même chemin
 * (1e candidat de sonar_tags.business_tag_file_candidates), même format
 * ([{"project_key": "...", "code_apli": "..."}, ...]).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class CodeApplicationJsonExporter
{
    public function __construct(
        private readonly CodeApplicationRepository $repository,
        private readonly LoggerInterface $logger,
        #[Autowire(param: 'sonar_tags.business_tag_file_path')]
        private readonly string $path,
    ) {
    }

    /**
     * [Description for export]
     *
     * @return array{code: int, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function export(): array
    {
        $result = $this->repository->listeTousLesCodes();
        if ($result['code'] !== 200) {
            $this->logger->error('[CodeApplication] ❌ Échec listeTousLesCodes, export JSON annulé.', [
                'code' => $result['code'],
                'erreur' => $result['erreur'],
            ]);
            return ['code' => $result['code'], 'erreur' => $result['erreur']];
        }

        $rows = array_map(static fn(array $r) => [
            'project_key' => $r['maven_key'],
            'code_apli'   => $r['code_app'],
        ], $result['liste']);
        $nbCodes = count($rows);

        /**
         * Entrée de traçabilité en tête de fichier - sans project_key ni
         * code_apli valides, donc ignorée silencieusement par
         * UpdateSonarqubeTagsCommand::loadBusinessTagMap() (comme toute
         * entrée incomplète), sans aucune modification de son côté. Permet
         * de distinguer un fichier régénéré ici d'un fichier déposé à la main.
         */
        array_unshift($rows, [
            '_genere_le'  => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('c'),
            '_genere_par' => 'Page /admin/codes-applicatifs (CodeApplicationJsonExporter)',
        ]);

        $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $this->logger->error('[CodeApplication] ❌ Échec json_encode de la liste des codes applicatifs.');
            return ['code' => 500, 'erreur' => "L'encodage JSON a échoué."];
        }

        if (file_put_contents($this->path, $json) === false) {
            $this->logger->error('[CodeApplication] ❌ Échec de l\'écriture du fichier.', ['path' => $this->path]);
            return ['code' => 500, 'erreur' => "L'écriture du fichier a échoué."];
        }

        $this->logger->info('[CodeApplication] ℹ️ Fichier de tags métier régénéré.', [
            'path' => $this->path,
            'nb_codes' => $nbCodes,
        ]);

        return ['code' => 200, 'erreur' => ''];
    }
}
