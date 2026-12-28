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

declare(strict_types=1);

namespace App\Monolog\Processor;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Masque dans les logs toute valeur de variable d'environnement dont le nom
 * commence par API_KEY_ ou SECRET_, pour ne jamais les persister en clair.
 */
class MaskSensitiveEnvVariablesProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $sensitivePrefixes = [
            'API_KEY_',
            'SECRET_',
        ];

        $maskedMessage = $this->maskSensitiveMessage($record->message, $sensitivePrefixes);
        $maskedContext = $this->maskSensitiveData($record->context, $sensitivePrefixes);
        $maskedExtra = $this->maskSensitiveData($record->extra, $sensitivePrefixes);
        $maskedExtra['masked_message'] = $maskedMessage;

        return new LogRecord(
            $record->datetime,
            $record->channel,
            $record->level,
            $maskedMessage,
            $maskedContext,
            $maskedExtra,
        );
    }

    /**
     * @param array<int|string, mixed> $data
     * @param array<int, string> $sensitivePrefixes
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function maskSensitiveData(array $data, array $sensitivePrefixes): array
    {
        foreach ($data as $key => $value) {
            foreach ($sensitivePrefixes as $prefix) {
                if (strpos((string) $key, $prefix) === 0 && $value) {
                    $data[$key] = ' ***MASKED***';
                }
            }
        }
        return $data;
    }

    /**
     * @param string $message
     * @param array<int, string> $sensitivePrefixes
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function maskSensitiveMessage(string $message, array $sensitivePrefixes): string
    {
        foreach ($_ENV as $envVar => $value) {
            foreach ($sensitivePrefixes as $prefix) {
                if (strpos($envVar, $prefix) === 0 && $value) {
                    $message = str_replace($value, ' ***MASKED***', $message);
                }
            }
        }
        return $message;
    }
}
