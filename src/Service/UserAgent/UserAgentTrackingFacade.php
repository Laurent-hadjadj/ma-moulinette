<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */


namespace App\Service\UserAgent;

use Psr\Log\LoggerInterface;
use App\Service\UserAgent\UserAgentTrackerService;

/**
 * Façade best-effort du tracking User-Agent : n'importe jamais une erreur de tracking
 * dans le flux appelant.
 */
class UserAgentTrackingFacade
{
    public function __construct(
        private UserAgentTrackerService $tracker,
        private LoggerInterface $logger
    ) {}

    /**
     * Enregistre un événement User-Agent sans impacter le flux applicatif
     * @param string $eventType
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function track(string $eventType): void
    {
        $result = $this->tracker->track($eventType);

        if ($result['code'] !== 200) {
            $this->logger->warning('[UserAgentTracking] Échec tracking', [
                'event_type' => $eventType,
                'erreur' => $result['erreur'],
            ]);
        }
    }
}
