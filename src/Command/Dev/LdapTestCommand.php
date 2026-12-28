<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Command\Dev;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Ldap\Ldap;
use Symfony\Component\Ldap\Exception\LdapException;

#[AsCommand(
    name: 'app:ldap:test',
    description: 'Test de connexion LDAP',
)]
class LdapTestCommand extends Command
{
    private const TAG_ERROR_CLOSE = '</error>';

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $appEnv,
    ) {
        parent::__construct();
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        // Réservée à dev : les identifiants de bind sont affichés en clair en cas d'échec.
        if ($this->appEnv !== 'dev') {
            $output->writeln(sprintf('<error>❌ Cette commande est réservée à env=dev (env courant : %s).</error>', $this->appEnv));
            return Command::FAILURE;
        }

        $ldapHost = $_ENV['LDAP_HOST'];
        $ldapPort = (int) $_ENV['LDAP_PORT'];
        $ldapEncryption = $_ENV['LDAP_ENCRYPTION'];

        $ldap = Ldap::create('ext_ldap', [
            'host' => $ldapHost,
            'port' => $ldapPort,
            'encryption' => $ldapEncryption,
            'options' => [
                'protocol_version' => 3,
                'referrals' => false,
                'network_timeout' => 3,
                'x_tls_require_cert' => 0
            ],
        ]);

        try {
            $ldap->bind(
                $_ENV['LDAP_BIND_DN'],
                $_ENV['LDAP_BIND_PASSWORD']
            );

            $output->writeln('<info>✅ Connexion LDAP OK</info>');
        } catch (LdapException $e) {
            $output->writeln('<error>❌ Erreur LDAP: ' . $e->getMessage() . self::TAG_ERROR_CLOSE);
            $output->writeln('<error>❌ Code d\'erreur LDAP: ' . $e->getCode() . self::TAG_ERROR_CLOSE);
            $output->writeln('<error>❌ Trace de l\'erreur: ' . $e->getTraceAsString() . self::TAG_ERROR_CLOSE);
            return Command::FAILURE;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Erreur générale: ' . $e->getMessage() . self::TAG_ERROR_CLOSE);
            $output->writeln('<error>❌ Code d\'erreur: ' . $e->getCode() . self::TAG_ERROR_CLOSE);
            $output->writeln('<error>❌ Trace de l\'erreur: ' . $e->getTraceAsString() . self::TAG_ERROR_CLOSE);
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
