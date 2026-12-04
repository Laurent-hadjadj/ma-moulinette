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

namespace App\Service\CronSupervision;

use App\Repository\CronSupervisionRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * [Description CronSupervisionGuard]
 *
 * Point d'entrée unique appelé par chaque commande planifiée via Supercronic
 * (docker/etc/cron/ma-moulinette), tout en haut de son execute(), avant toute
 * autre logique :
 *   1. ping() - écrit un fichier "heartbeat" (var/health/<commande>.txt),
 *      INCONDITIONNELLEMENT (actif ou pas) : répond à "Supercronic appelle-t-il
 *      bien cette commande ?", indépendamment du traitement métier.
 *   2. Vérifie l'état actif/inactif (CronSupervision, page de supervision) :
 *      répond à "le traitement métier doit-il réellement s'exécuter ?".
 * Un seul appel combinant les deux - pas deux appels séparés qu'une future
 * commande pourrait n'ajouter qu'à moitié.
 *
 * Absence de ligne en base pour une commande = actif (fail-open) : une nouvelle commande
 * cron jamais encore enregistrée dans la page de supervision continue de s'exécuter normalement.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class CronSupervisionGuard
{
    public function __construct(
        private readonly CronSupervisionRepository $repository,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * [Description for guard]
     *
     * Ping (heartbeat, inconditionnel) puis vérifie le flag actif/inactif.
     *
     * @param string $commandName
     * @param LoggerInterface $logger
     *
     * @return bool true si la commande peut poursuivre son traitement
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function guard(string $commandName, LoggerInterface $logger): bool
    {
        $this->ping($commandName);

        $row = $this->repository->findByCommandName($commandName);
        if ($row !== null && !$row->isActif()) {
            $logger->notice('[Supervision] 🚫 Commande désactivée via la page de supervision, exécution ignorée.', [
                'command' => $commandName,
            ]);
            return false;
        }

        return true;
    }

    /**
     * [Description for lastRun]
     *
     * Lit var/health/<commande>.txt (écrit par ping() à chaque appel réel, actif ou pas).
     * Absent (jamais exécutée) = sentinelle 01/01/1980, sans pré-création de fichier nécessaire.
     * Même logique que CronSupervisionController::readHeartbeat() (page de supervision), ici
     * publique pour être réutilisée par tout code voulant vérifier qu'une commande planifiée
     * tourne bien (ex. page Activité, cf. MODIF 2026-11-30 : l'ancien message d'écart comparait
     * la base de données à la dernière tâche SonarQube - toujours positif par construction
     * (collecte J-1) - alors que le vrai signal de panne est l'exécution réelle de la commande
     * elle-même, et non l'écart de données qui en découle.
     *
     * @param string $commandName
     *
     * @return \DateTimeImmutable
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function lastRun(string $commandName): \DateTimeImmutable
    {
        $path = $this->projectDir . '/var/health/' . self::sanitize($commandName) . '.txt';
        if (is_file($path)) {
            $content = trim((string) file_get_contents($path));
            $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $content);
            if ($date !== false) {
                return $date;
            }
        }

        return new \DateTimeImmutable('1980-01-01 00:00:00');
    }

    /**
     * [Description for ping]
     *
     * Écrit la date d'exécution courante dans var/health/<commande>.txt (créé si absent).
     * Erreurs d'écriture volontairement avalées : un problème de heartbeat ne doit jamais
     * faire échouer la commande elle-même.
     *
     * @param string $commandName
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function ping(string $commandName): void
    {
        $healthDir = $this->projectDir . '/var/health';
        if (!is_dir($healthDir)) {
            @mkdir($healthDir, 0775, true);
        }
        $path = $healthDir . '/' . self::sanitize($commandName) . '.txt';
        @file_put_contents($path, (new \DateTimeImmutable())->format('Y-m-d H:i:s'));
    }

    /**
     * [Description for sanitize]
     *
     * Transforme un nom de commande Symfony (ex. "app:dependency-check:process")
     * en nom de fichier sûr ("app-dependency-check-process").
     *
     * @param string $commandName
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public static function sanitize(string $commandName): string
    {
        return str_replace(':', '-', $commandName);
    }
}
