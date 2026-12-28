<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2024-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Journalise toute exception HTTP non interceptée avant son rendu par Symfony.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class ExceptionListener
{

    public function __construct(
        private LoggerInterface $logger
    ) {}

    /**
     * Journalise l'exception (masquée) en ERROR si HTTP >= 500 ou non-HTTP.
     *
     * @param ExceptionEvent $event
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        // Masque les données sensibles dans la trace
        if (!$exception instanceof HttpExceptionInterface || $exception->getStatusCode() >= 500) {
            $this->logger->error('Security Sensitive', [
                'exception_message' => $this->maskSensitive($exception->getMessage()),
                'exception_code' => $exception->getCode(),
                'exception_file' => $exception->getFile(),
                'exception_line' => $exception->getLine(),
                'trace' => $this->maskSensitive($exception->getTraceAsString()),
            ]);
        }
    }

    /**
     * @param string $content
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function maskSensitive(string $content): string
    {
        // Expression régulière pour détecter des valeurs sensibles
        $patterns = [
            '/password\s*=\s*\S+/i',
            '/secret\s*=\s*\S+/i',
            '/token\s*=\s*\S+/i',
            '/key\s*=\s*\S+/i',
        ];

        foreach ($patterns as $pattern) {
            $content = preg_replace_callback($pattern, function (array $matches): string {
                // Remplacer la valeur par "***MASKED***"
                return preg_replace('/=\s*\S+/', ' ***MASKED***', $matches[0]) ?? $matches[0];
            }, $content);
        }

        return $content;
    }
}
