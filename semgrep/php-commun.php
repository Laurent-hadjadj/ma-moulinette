<?php

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

function arretBrutal(bool $erreur): void
{
    if ($erreur) {
        // ruleid: php-commun-exit-with-string-message
        die("Erreur fatale pendant le traitement");
    }
    // ok: php-commun-exit-with-string-message
    fwrite(STDERR, "Erreur fatale pendant le traitement" . PHP_EOL);
    exit(1);
}

function catchVide(): void
{
    // ruleid: php-commun-empty-catch-block
    try {
        risque();
    } catch (\Throwable $e) {
    }

    // ok: php-commun-empty-catch-block
    try {
        risque();
    } catch (\Throwable $e) {
        logger()->error('Échec du traitement', ['exception' => $e]);
    }
}

function exceptionGenerique(): void
{
    if (true) {
        // ruleid: php-commun-generic-exception-thrown
        throw new Exception('Quelque chose a échoué');
    }
    // ok: php-commun-generic-exception-thrown
    throw new \RuntimeException('Quelque chose a échoué');
}

function hashMotDePasse(string $motDePasse, string $sel): void
{
    // ruleid: php-commun-weak-password-hash-algorithm
    $hash1 = md5($motDePasse);
    // ruleid: php-commun-weak-password-hash-algorithm
    $hash2 = sha1($motDePasse);
    // ok: php-commun-weak-password-hash-algorithm
    $hash3 = password_hash($motDePasse, PASSWORD_ARGON2ID);
    // ok: php-commun-weak-password-hash-algorithm
    $empreinte = md5($sel . microtime());
}

function urlAvecIdentifiants(): void
{
    // ruleid: php-commun-credentials-in-url-literal
    $url1 = "https://admin:S3cr3t@nexus.exemple.interne/repository/";
    // ok: php-commun-credentials-in-url-literal
    $url2 = "https://nexus.exemple.interne/repository/";
}

function requeteSql(\PDO $pdo, Request $request, array $versions): void
{
    // ruleid: php-commun-sql-string-concatenation
    $sql1 = "SELECT * FROM utilisateur WHERE id = " . $request->query->get('id');
    // ok: php-commun-sql-string-concatenation
    $placeholders = implode(', ', array_map(static fn(int $i) => ':v' . $i, array_keys($versions)));
    $sql2 = "SELECT * FROM historique WHERE version IN (" . $placeholders . ')';
    $stmt = $pdo->prepare($sql2);
    $stmt->execute($versions);
}

function logForging(LoggerInterface $logger, Request $request): void
{
    // ruleid: php-commun-log-forging-request-parameter
    $logger->info($request->query->get('nom'));
    // ok: php-commun-log-forging-request-parameter
    $logger->info('Recherche effectuée', ['nom' => $request->query->get('nom')]);
}

function redirectionOuverte(Request $request): RedirectResponse
{
    // ruleid: php-commun-open-redirect-from-parameter
    header("Location: " . $request->query->get('retour'));
    // ok: php-commun-open-redirect-from-parameter
    return new RedirectResponse('/accueil');
}

function chiffrementCleEnDur(string $donnee): string
{
    // ruleid: php-commun-hardcoded-crypto-key
    $chiffre1 = openssl_encrypt($donnee, 'aes-256-gcm', 'une-cle-fixe-en-dur', 0);
    // ok: php-commun-hardcoded-crypto-key
    $chiffre2 = openssl_encrypt($donnee, 'aes-256-gcm', $_ENV['CRYPTO_KEY'], 0);
    return $chiffre1 . $chiffre2;
}

function evalDangereux(string $expression): void
{
    // ruleid: php-commun-eval-usage
    eval($expression);
}

function deserialisationDangereuse(string $payload): mixed
{
    // ruleid: php-commun-unserialize-without-allowed-classes
    $valeur1 = unserialize($payload);
    // ok: php-commun-unserialize-without-allowed-classes
    $valeur2 = unserialize($payload, ['allowed_classes' => false]);
    return $valeur1 ?? $valeur2;
}

function commandeShell(string $nomFichier): void
{
    // ruleid: php-commun-shell-command-concatenation
    exec("convert " . $nomFichier . " out.png");
    // ok: php-commun-shell-command-concatenation
    (new \Symfony\Component\Process\Process(['convert', $nomFichier, 'out.png']))->run();
}

function sortieDebug(array $donnees): void
{
    // ruleid: php-commun-debug-output-left-in-code
    var_dump($donnees);
    // ruleid: php-commun-debug-output-left-in-code
    print_r($donnees);
    // ok: php-commun-debug-output-left-in-code
    $texte = print_r($donnees, true);
}

function loggerConcatene(LoggerInterface $logger, string $nom): void
{
    // ruleid: php-commun-logger-string-concatenation
    $logger->info('Traitement pour ' . $nom);
    // ok: php-commun-logger-string-concatenation
    $logger->info('Traitement pour {nom}', ['nom' => $nom]);
}

function loggerDonneeSensible(LoggerInterface $logger, string $motDePasse): void
{
    // ruleid: php-commun-sensitive-data-in-logger,php-commun-logger-string-concatenation
    $logger->debug('Mot de passe reçu : ' . $motDePasse);
    // ok: php-commun-sensitive-data-in-logger
    $logger->debug('Authentification réussie', ['utilisateur' => 'jdoe']);
}

class SampleTest extends TestCase
{
    public function testDoubleMalConfigure(): void
    {
        $repo = $this->createMock(SomeRepository::class);
        // ruleid: php-commun-phpunit-duplicate-mock-stub
        $repo->method('find')->willReturn(null);
        $this->faitAutreChose();
        $repo->method('find')->willReturn($this->createEntite());
    }

    public function testDoubleCorrectementConfigure(): void
    {
        $repo = $this->createMock(SomeRepository::class);
        // ok: php-commun-phpunit-duplicate-mock-stub
        $repo->method('find')->willReturn($this->createEntite());
        // ok: php-commun-phpunit-duplicate-mock-stub
        $repo->method('save')->willReturn(true);
    }

    public function testIgnoreSansMotif(): void
    {
        // ruleid: php-commun-phpunit-skip-without-reason
        $this->markTestSkipped();
    }

    public function testIgnoreAvecMotif(): void
    {
        // ok: php-commun-phpunit-skip-without-reason
        $this->markTestSkipped('Dépend d\'un service externe non disponible en CI');
    }

    public function testAssertionFaible(): void
    {
        $a = $this->calculer();
        $b = $this->attendu();
        // ruleid: php-commun-phpunit-assert-true-with-equality
        $this->assertTrue($a == $b);
        // ok: php-commun-phpunit-assert-true-with-equality
        $this->assertEquals($b, $a);
    }

    private function faitAutreChose(): void
    {
    }

    private function createEntite(): object
    {
        return new stdClass();
    }

    private function calculer(): int
    {
        return 42;
    }

    private function attendu(): int
    {
        return 42;
    }
}
