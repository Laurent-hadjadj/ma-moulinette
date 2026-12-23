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

declare(strict_types=1);

namespace App\Service;

use App\Entity\ListeProjet;
use App\Repository\ListeProjetRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Liste les projets accessibles à l'utilisateur selon ses groupes fonctionnels.
 */
class MesProjets
{
    public static string $erreur406 = "Je n'ai pas trouvé de projets pour ton groupe fonctionnel. " .
        "Vérifies le nom du tag utilisé dans SonarQube (erreur 406).";

    public function __construct(
        private EntityManagerInterface $em,
    ) {}

    /**
     * @param array<int, string> $groupes
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function liste(array $groupes): array
    {
        /** On instancie l'entityRepository */
        $listeProjetRepository = $this->em->getRepository(ListeProjet::class);

        $tagPrefixes = ListeProjetRepository::normalizeGroupesToTagPrefixes((array) $groupes);
        $requestListe = $listeProjetRepository->selectListeProjetByGroupe($tagPrefixes);
        if ($requestListe['code'] != 200) {
            return ['code' => $requestListe['code'], 'erreur' => $requestListe['erreur']];
        }

        $projets = $requestListe['liste'];

        /** j'ai pas trouvé de projet pour cette équipe. */
        if (empty($projets)) {
            return ['code' => 406, 'message' => self::$erreur406];
        }

        return ['code' => 200, 'projets' => $projets];
    }
}
