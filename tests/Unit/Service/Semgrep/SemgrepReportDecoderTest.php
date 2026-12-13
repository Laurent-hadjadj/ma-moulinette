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

namespace App\Tests\Unit\Service\Semgrep;

use App\Exception\Semgrep\SemgrepReportDecodeException;
use App\Service\Semgrep\SemgrepReportDecoder;
use PHPUnit\Framework\TestCase;

class SemgrepReportDecoderTest extends TestCase
{
    private SemgrepReportDecoder $decoder;

    private const VALID_RESULT = [
        'check_id' => 'community-SEC-001-requestbody-without-valid',
        'path'     => 'src/main/java/Foo.java',
        'start'    => ['line' => 10],
        'end'      => ['line' => 12],
        'extra'    => [
            'message'  => 'SEC-001 message',
            'severity' => 'ERROR',
            'metadata' => [
                'rule-reference'     => 'SEC-001',
                'rule-family'  => 'SEC',
                'rule-severity' => 'Critical',
                'outils'         => 'sonar:java:S5145',
            ],
        ],
    ];

    protected function setUp(): void
    {
        $this->decoder = new SemgrepReportDecoder(maxRawSize: 10 * 1024);
    }

    public function testRejectsEmptyReport(): void
    {
        $this->expectException(SemgrepReportDecodeException::class);
        $this->expectExceptionMessage('vide');
        try {
            $this->decoder->decode('');
        } catch (SemgrepReportDecodeException $e) {
            $this->assertSame(400, $e->httpStatus);
            throw $e;
        }
    }

    public function testRejectsOversizedReport(): void
    {
        $oversized = str_repeat('a', 11 * 1024);
        $this->expectException(SemgrepReportDecodeException::class);
        $this->expectExceptionMessage('trop volumineux');
        try {
            $this->decoder->decode($oversized);
        } catch (SemgrepReportDecodeException $e) {
            $this->assertSame(413, $e->httpStatus);
            throw $e;
        }
    }

    public function testRejectsMalformedJson(): void
    {
        $this->expectException(SemgrepReportDecodeException::class);
        $this->expectExceptionMessage('JSON invalide');
        try {
            $this->decoder->decode('{"results":}');
        } catch (SemgrepReportDecodeException $e) {
            $this->assertSame(400, $e->httpStatus);
            throw $e;
        }
    }

    public function testRejectsMissingResultsBlock(): void
    {
        $this->expectException(SemgrepReportDecodeException::class);
        $this->expectExceptionMessage('"results"');
        try {
            $this->decoder->decode((string) json_encode(['version' => '1.188.0']));
        } catch (SemgrepReportDecodeException $e) {
            $this->assertSame(422, $e->httpStatus);
            throw $e;
        }
    }

    public function testAcceptsValidReportWithRuleReferenceMetadata(): void
    {
        $json = (string) json_encode(['version' => '1.188.0', 'results' => [self::VALID_RESULT], 'errors' => []]);
        $result = $this->decoder->decode($json);

        $this->assertSame('1.188.0', $result->semgrepVersion);
        $this->assertSame(0, $result->nbRulesErrored);
        $this->assertCount(1, $result->results);
        $this->assertSame('SEC-001', $result->results[0]['extra']['metadata']['rule-reference']);
    }

    public function testCountsConfigurationErrorsWithoutRejectingReport(): void
    {
        $json = (string) json_encode([
            'results' => [self::VALID_RESULT],
            'errors'  => [
                ['rule_id' => 'community-SEC-018-exception-details-leaked-to-client', 'message' => 'Rule parse error'],
                ['rule_id' => 'community-SEC-021-open-redirect-from-parameter', 'message' => 'Rule parse error'],
            ],
        ]);

        $result = $this->decoder->decode($json);

        $this->assertSame(2, $result->nbRulesErrored);
        $this->assertCount(1, $result->results);
    }

    public function testDoesNotCountPerFileErrorsAsRuleErrors(): void
    {
        $json = (string) json_encode([
            'results' => [self::VALID_RESULT],
            'errors'  => [
                ['code' => 2, 'type' => 'AST builder error', 'message' => '...', 'path' => 'mkDocs/mkdocs.yml'],
                ['code' => 2, 'type' => 'Timeout', 'message' => '...', 'path' => 'vendor/big-file.php'],
            ],
        ]);

        $result = $this->decoder->decode($json);

        $this->assertSame(0, $result->nbRulesErrored);
    }

    public function testCountsOnlyRuleErrorsAmongMixedErrors(): void
    {
        $json = (string) json_encode([
            'results' => [self::VALID_RESULT],
            'errors'  => [
                ['rule_id' => 'community-SEC-018-exception-details-leaked-to-client', 'message' => 'Rule parse error'],
                ['code' => 2, 'type' => 'AST builder error', 'message' => '...', 'path' => 'mkDocs/mkdocs.yml'],
            ],
        ]);

        $result = $this->decoder->decode($json);

        $this->assertSame(1, $result->nbRulesErrored);
    }

    public function testExcludesFindingsUnderVendorAndVarDirectories(): void
    {
        $vendor = self::VALID_RESULT;
        $vendor['path'] = 'vendor/symfony/http-kernel/Kernel.php';
        $var = self::VALID_RESULT;
        $var['path'] = 'var/cache/dev/SomeProxy.php';
        $windowsVendor = self::VALID_RESULT;
        $windowsVendor['path'] = 'C:\\projet\\vendor\\lib\\Foo.php';

        $json = (string) json_encode(['results' => [self::VALID_RESULT, $vendor, $var, $windowsVendor]]);
        $result = $this->decoder->decode($json);

        $this->assertCount(1, $result->results);
        $this->assertSame('src/main/java/Foo.java', $result->results[0]['path']);
        $this->assertSame(3, $result->nbExcludedByDefensiveFilter);
    }

    public function testReportsDefensiveFilterCountWhenEveryResultIsExcluded(): void
    {
        // BUG CORRIGÉ 05/12/2026 : un scan lancé par erreur sur un chemin
        // contenant un segment "var" (ex. var/semgrep/ — le dossier des
        // règles elles-mêmes, pas un vrai projet) voyait TOUS ses résultats
        // filtrés sans explication : "0 résultat, succès" alors que le scan
        // avait bien trouvé des choses. nbExcludedByDefensiveFilter permet
        // au contrôleur d'afficher pourquoi.
        $onlyExcluded = self::VALID_RESULT;
        $onlyExcluded['path'] = 'var\\semgrep\\community-trac.java';

        $json = (string) json_encode(['results' => [$onlyExcluded]]);
        $result = $this->decoder->decode($json);

        $this->assertCount(0, $result->results);
        $this->assertSame(1, $result->nbExcludedByDefensiveFilter);
    }

    public function testIgnoresMalformedResultEntriesWithoutRejectingReport(): void
    {
        $malformed = self::VALID_RESULT;
        unset($malformed['start']);

        $json = (string) json_encode(['results' => [self::VALID_RESULT, $malformed]]);
        $result = $this->decoder->decode($json);

        $this->assertCount(1, $result->results);
    }

    public function testCountsRulesCheckedWhenTimeBlockPresent(): void
    {
        $json = (string) json_encode([
            'results' => [self::VALID_RESULT],
            'time'    => ['rules' => ['regle-1', 'regle-2', 'regle-3']],
        ]);

        $result = $this->decoder->decode($json);

        $this->assertSame(3, $result->nbRulesChecked);
    }

    public function testNbRulesCheckedIsNullWithoutTimeOption(): void
    {
        $json = (string) json_encode(['results' => [self::VALID_RESULT]]);

        $result = $this->decoder->decode($json);

        $this->assertNull($result->nbRulesChecked);
    }

    public function testNbRulesCheckedIsNullWhenTimeBlockPresentButRulesEmpty(): void
    {
        // BUG CORRIGÉ 05/12/2026 : Semgrep porte toujours un bloc "time" avec
        // une clé "rules", même sans --time — elle reste juste un tableau
        // vide dans ce cas, jamais absente. Un isset() seul donnait 0 au
        // lieu de "non disponible".
        $json = (string) json_encode([
            'results' => [self::VALID_RESULT],
            'time'    => ['rules' => []],
        ]);

        $result = $this->decoder->decode($json);

        $this->assertNull($result->nbRulesChecked);
    }

    public function testAcceptsResultWithoutRuleReferenceMetadata(): void
    {
        $noMetadata = self::VALID_RESULT;
        unset($noMetadata['extra']['metadata']);

        $json = (string) json_encode(['results' => [$noMetadata]]);
        $result = $this->decoder->decode($json);

        $this->assertCount(1, $result->results);
        $this->assertArrayNotHasKey('metadata', $result->results[0]['extra']);
    }

    /**
     * BUG CORRIGÉ 06/12/2026 : post_max_size (souvent 8 Mo) tronque
     * silencieusement une requête trop volumineuse avant même que Symfony ne
     * la voie — compresser le rapport contourne cette limite PHP sans y
     * toucher.
     */
    public function testAcceptsGzipCompressedReport(): void
    {
        $json = (string) json_encode(['results' => [self::VALID_RESULT]]);
        $gzipped = (string) gzencode($json);

        $result = $this->decoder->decode($gzipped);

        $this->assertCount(1, $result->results);
    }

    public function testAcceptsZipCompressedReportWithSingleJsonFile(): void
    {
        $json = (string) json_encode(['results' => [self::VALID_RESULT]]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'semgrep-test-zip-');
        $zip = new \ZipArchive();
        $zip->open((string) $tmpZip, \ZipArchive::OVERWRITE);
        $zip->addFromString('rapport-semgrep.json', $json);
        $zip->close();
        $zipBytes = (string) file_get_contents((string) $tmpZip);
        unlink((string) $tmpZip);

        $result = $this->decoder->decode($zipBytes);

        $this->assertCount(1, $result->results);
    }

    public function testRejectsZipArchiveWithMultipleFiles(): void
    {
        $json = (string) json_encode(['results' => [self::VALID_RESULT]]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'semgrep-test-zip-');
        $zip = new \ZipArchive();
        $zip->open((string) $tmpZip, \ZipArchive::OVERWRITE);
        $zip->addFromString('rapport-semgrep.json', $json);
        $zip->addFromString('autre-fichier.txt', 'bruit');
        $zip->close();
        $zipBytes = (string) file_get_contents((string) $tmpZip);
        unlink((string) $tmpZip);

        $this->expectException(SemgrepReportDecodeException::class);
        $this->expectExceptionMessage('exactement 1 fichier');
        $this->decoder->decode($zipBytes);
    }

    public function testRejectsCorruptedGzip(): void
    {
        $this->expectException(SemgrepReportDecodeException::class);
        $this->expectExceptionMessage('Décompression gzip échouée');
        // Magic bytes gzip valides, contenu corrompu derrière.
        $this->decoder->decode("\x1F\x8B\x08\x00corrompu");
    }
}
