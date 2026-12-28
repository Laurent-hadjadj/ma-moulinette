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

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpFoundation\JsonResponse;
use Psr\Log\LoggerInterface;

/**
 * Restreint les routes /api/secure/* (hors endpoints bearer dédiés CI) à l'Origin/Referer
 * autorisé portant le header interne attendu (X-Internal-Front) — filtre l'appel direct
 * d'un navigateur externe ou d'un script, pas une authentification.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class ApiClientHeaderSubscriber implements EventSubscriberInterface
{
    private string $appClientToken;

    /** @var array<int, string> */
    private array $allowedOrigins;
    private string $internalHeaderName;
    private string $internalHeaderValue;
    private LoggerInterface $logger;
    /**
     * @param array<int, string> $allowedOrigins
     */

    public function __construct(
        string $appClientToken,
        LoggerInterface $logger,
        array $allowedOrigins = [],
        string $internalHeaderName = '',
        string $internalHeaderValue = 'front-app'
    ) {
        $this->appClientToken = $appClientToken;
        $this->allowedOrigins = $allowedOrigins;
        $this->internalHeaderName = $internalHeaderName;
        $this->internalHeaderValue = $internalHeaderValue;
        $this->logger = $logger;
    }

    /**
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public static function getSubscribedEvents(): array
    {
        return [
            RequestEvent::class => ['onKernelRequest', 20],
        ];
    }

    /**
     * @param RequestEvent $event
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // On ne s'applique qu'aux routes /api/secure/
        if (!str_starts_with($request->getPathInfo(), '/api/secure/')) {
            return;
        }

        // Endpoints CI machine-to-machine, protégés par leur propre subscriber à token bearer.
        if (str_starts_with($request->getPathInfo(), '/api/secure/dependency-check/')) {
            return;
        }
        if (str_starts_with($request->getPathInfo(), '/api/secure/zap/')) {
            return;
        }
        if (str_starts_with($request->getPathInfo(), '/api/secure/npm-audit/')) {
            return;
        }

        $origin         = $request->headers->get('Origin') ?? '';
        $referer        = $request->headers->get('Referer') ?? '';
        $internalHeader = $request->headers->get($this->internalHeaderName);

        //🔒 seules les requêtes venant d’un Origin ou Referer autorisé et portant le header interne correct
        // (X-Internal-Front: front-app) peuvent appeler /api/secure/*.
        $isAllowedOriginOrReferer =
            $this->isAllowedOrigin($origin) ||
            $this->isAllowedOrigin($referer);

        $hasInternalHeader =
            $internalHeader === $this->internalHeaderValue;

        $isAllowed = $isAllowedOriginOrReferer && $hasInternalHeader;

        if ($isAllowed) {
            // si le header X-App-Client est vide, on l’ajoute
            if (empty($request->headers->get('X-App-Client'))) {
                $request->headers->set('X-App-Client', $this->appClientToken);
            }
            return;
        }

        // 🚫 Requête externe : on bloque immédiatement
        $event->setResponse(new JsonResponse([
            'code'    => 403,
            'message' => '[API-Credential] 🚫 Accès interdit : client non autorisé.'
        ], JsonResponse::HTTP_FORBIDDEN));

        // journalisation
        $this->logger->warning('[API-Credential] ☠️ Accès interdit', [
            'origin' => $origin,
            'referer' => $referer,
            'header' => $internalHeader,
            'ip' => $request->getClientIp(),
            'path' => $request->getPathInfo()
        ]);
    }

    /**
     * Vérifie que le host extrait de l'URL (Origin ou Referer) appartient
     * à la liste des origines autorisées. Un $url vide est rejeté explicitement
     * (ne pas retomber sur $request->getHost(), qui validerait via le host du
     * serveur lui-même et neutraliserait le contrôle Origin/Referer).
     *
     * @param string $url
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function isAllowedOrigin(string $url): bool
    {

        if ($url === '') {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return false;
        }

        foreach ($this->allowedOrigins as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }
}
