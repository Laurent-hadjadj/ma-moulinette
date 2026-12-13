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

namespace App\Service\Semgrep;

use App\Exception\Semgrep\SemgrepReportDecodeException;

/**
 * [Description SemgrepReportDecoder]
 *
 * Décode et valide un rapport `semgrep --json` déposé via le formulaire d'import
 * (/semgrep/importer). Accepte le JSON brut ou compressé (gzip/zip/tgz, même détection
 * par magic bytes que PayloadDecoder (DC)/ NpmAuditPayloadDecoder) — ajouté 06/12/2026 :
 * `post_max_size` (souvent 8 Mo par défaut) tronque silencieusement toute requête
 * dépassant la limite PHP avant même que Symfony ne la voie (voir
 * ApiSemgrepImportController::depassementLimitePhp()) ; compresser le rapport contourne
 * cette limite sans y toucher, un JSON Semgrep se compressant typiquement à 10-20 %
 * de sa taille d'origine.
 *
 * Pipeline :
 *   1. Taille brute déposée (max 10 Mo par défaut), avant toute décompression.
 *   2. Détection du format par magic bytes (gzip, zip, tar.gz) puis
 *      décompression contrôlée (zip-bomb safe, max 10 Mo décompressés).
 *   3. Parsing JSON strict (JSON_THROW_ON_ERROR).
 *   4. Validation schéma minimal : clé "results" (tableau).
 *   5. Clé "errors" (règles en erreur de configuration côté Semgrep, le
 *      défaut trouvé ce soir sur REST-056/SEC-018/SEC-021/EXCEP-006/TST-009) :
 *      comptée mais ne bloque jamais l'ingestion des résultats valides.
 *
 * MODIF 04/12/2026 : un rapport généré sans exclusion explicite des  dépendances (vendor/,
 * node_modules/, var/...) peut contenir des centaines de résultats sans intérêt sur du code
 * tiers — confirmé sur un scan de Ma-Moulinette elle-même. `--exclude` à la génération reste
 * la bonne pratique (voir application/semgrep.md) : cette liste figée ne couvre que les cas
 * les plus fréquents, elle ne remplace pas une exclusion explicite adaptée à l'écosystème du
 * projet scanné (ex. .venv/Python, .angular/.next/JS, obj/.NET — absents ici tant qu'un cas
 * réel ne les justifie pas).
 */
class SemgrepReportDecoder
{
    /** Segments de chemin exclus même si l'utilisateur a oublié --exclude à la génération. */
    private const EXCLUDED_PATH_SEGMENTS = [
        'vendor', 'node_modules', 'var', '.git', 'target', 'dist', 'build',
        '.venv', '__pycache__', '.angular', '.next', 'obj', 'coverage',
    ];

    private const FORMAT_JSON = 'json';
    private const FORMAT_GZIP = 'gzip';
    private const FORMAT_ZIP  = 'zip';
    private const FORMAT_TGZ  = 'tgz';

    public function __construct(
        private int $maxRawSize = 10 * 1024 * 1024,     // 10 Mo, avant décompression
        private int $maxDecodedSize = 10 * 1024 * 1024, // 10 Mo, après décompression
    ) {}

    /**
     * [Description for getMaxRawSize]
     *
     * Permet au contrôleur de rejeter un fichier trop volumineux sur sa seule taille
     * déclarée (UploadedFile::getSize()), avant de le lire entièrement en mémoire avec
     * file_get_contents().
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function getMaxRawSize(): int
    {
        return $this->maxRawSize;
    }

    /**
     * [Description for decode]
     *
     * @param string $rawBody
     *
     * @return SemgrepReportDecodeResult
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function decode(string $rawBody): SemgrepReportDecodeResult
    {
        // ------- 1. Taille brute (avant décompression) -----------------------
        $rawSize = strlen($rawBody);
        if ($rawSize === 0) {
            throw new SemgrepReportDecodeException(400, 'Rapport vide.');
        }
        if ($rawSize > $this->maxRawSize) {
            throw new SemgrepReportDecodeException(
                413,
                sprintf('Rapport trop volumineux : %d octets (max %d). Compressez-le (gzip/zip) avant de le déposer.', $rawSize, $this->maxRawSize)
            );
        }

        // ------- 2. Détection du format + décompression contrôlée -----------
        $rawJson = match ($this->detectFormat($rawBody)) {
            self::FORMAT_JSON => $rawBody,
            self::FORMAT_GZIP => $this->decodeGzip($rawBody),
            self::FORMAT_ZIP  => $this->decodeZip($rawBody),
            self::FORMAT_TGZ  => $this->decodeTgz($rawBody),
            default           => throw new SemgrepReportDecodeException(415, 'Format non reconnu.'),
        };
        $decodedSize = strlen($rawJson);
        if ($decodedSize > $this->maxDecodedSize) {
            throw new SemgrepReportDecodeException(
                413,
                sprintf('Rapport décompressé trop volumineux : %d octets (max %d).', $decodedSize, $this->maxDecodedSize)
            );
        }

        // ------- 3. Parsing JSON strict --------------------------------------
        try {
            $parsed = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SemgrepReportDecodeException(400, 'JSON invalide : ' . $e->getMessage(), $e);
        }
        if (!is_array($parsed)) {
            throw new SemgrepReportDecodeException(400, 'JSON racine doit être un objet.');
        }

        // ------- 4. Validation schéma minimal --------------------------------
        if (!isset($parsed['results']) || !is_array($parsed['results'])) {
            throw new SemgrepReportDecodeException(422, 'Bloc "results" absent ou invalide — ce n\'est pas un rapport `semgrep --json`.');
        }

        $usableResults = array_values(array_filter($parsed['results'], self::isUsableResult(...)));
        $results = array_values(array_filter(
            $usableResults,
            static fn(mixed $r): bool => !self::isExcludedPath($r['path'])
        ));
        // MODIF 05/12/2026 : un rapport dont TOUS les résultats tombent dans
        // le filtre défensif (ex. scan lancé par erreur sur un chemin
        // contenant un segment "var") affichait "0 résultat, succès" sans
        // explication — confirmé en conditions réelles (scan limité à
        // var/semgrep/regle-exemple.java, exclu car le chemin contient "var").
        $nbExcludedByDefensiveFilter = count($usableResults) - count($results);

        // ------- 5. Règles en erreur de configuration ------------------------
        // MODIF 04/12/2026 : le tableau "errors" de Semgrep mélange deux choses
        // très différentes — les erreurs de configuration de règle (champ
        // "rule_id" présent, ex. pattern invalide) et les erreurs par fichier
        // scanné (champ "path", ex. "AST builder error"/"Timeout" sur un fichier
        // non-source) — confirmé en conditions réelles : 386 "errors" sur un
        // vrai scan, 100% des erreurs par fichier (mkdocs.yml, etc.), 0 règle
        // réellement cassée. Seules les erreurs à "rule_id" concernent une
        // règle du référentiel et méritent l'avertissement affiché à l'utilisateur.
        $errors = isset($parsed['errors']) && is_array($parsed['errors']) ? $parsed['errors'] : [];
        $nbRulesErrored = count(array_filter(
            $errors,
            static fn(mixed $e): bool => is_array($e) && isset($e['rule_id'])
        ));

        $semgrepVersion = isset($parsed['version']) && is_string($parsed['version']) ? $parsed['version'] : null;

        // ------- 6. Nombre de règles exécutées (nécessite `--time`) ---------
        // BUG CORRIGÉ 05/12/2026 : le bloc "time" (avec sa clé "rules") est
        // TOUJOURS présent dans le JSON Semgrep, que `--time` ait été passé
        // ou non — seul son contenu change : "rules" reste un tableau VIDE
        // sans `--time` (confirmé en conditions réelles), jamais absent.
        // Un simple isset()/is_array() donnait donc 0 au lieu de "non
        // disponible" pour tout rapport généré sans cette option. Un tableau
        // non vide ne peut provenir que d'un vrai `--time` (une configuration
        // chargeant 0 règle n'existe pas en pratique) : c'est le seul signal
        // fiable.
        $nbRulesChecked = !empty($parsed['time']['rules']) && is_array($parsed['time']['rules'])
            ? count($parsed['time']['rules'])
            : null;

        return new SemgrepReportDecodeResult(
            results: $results,
            semgrepVersion: $semgrepVersion,
            nbRulesErrored: $nbRulesErrored,
            decodedSize: $decodedSize,
            nbExcludedByDefensiveFilter: $nbExcludedByDefensiveFilter,
            nbRulesChecked: $nbRulesChecked,
        );
    }

    /**
     * [Description for detectFormat]
     *
     * Détection par magic bytes, pas par extension de fichier (pas fiable, voir
     * ApiSemgrepImportController::validerFichier()) — même principe que
     * NpmAuditPayloadDecoder::detectFormat().
     *
     * @param string $body
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function detectFormat(string $body): string
    {
        if (strlen($body) >= 2 && $body[0] === "\x1F" && $body[1] === "\x8B") {
            return $this->probeGzipForTar($body) ? self::FORMAT_TGZ : self::FORMAT_GZIP;
        }
        if (strlen($body) >= 4 && substr($body, 0, 4) === "PK\x03\x04") {
            return self::FORMAT_ZIP;
        }
        $trimmed = ltrim($body);
        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            return self::FORMAT_JSON;
        }
        throw new SemgrepReportDecodeException(415, 'Format non reconnu : attendu .json, .gz, .zip ou .tgz/.tar.gz.');
    }

    /**
     * [Description for probeGzipForTar]
     *
     * `gzdecode($body, N)` échoue en bloc (retour `false`) dès que la taille décompressée
     * dépasse le buffer N — l'inflation incrémentale permet de distinguer "c'est un tar"
     * sans décompresser tout le flux d'un coup.
     * Même correctif que PayloadDecoder (DC)/NpmAuditPayloadDecoder.
     *
     * @param string $body
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function probeGzipForTar(string $body): bool
    {
        $inflater = @inflate_init(ZLIB_ENCODING_GZIP);
        if ($inflater === false) {
            return false;
        }
        $decoded = @inflate_add($inflater, $body, ZLIB_FINISH);
        if (!is_string($decoded) || strlen($decoded) < 263) {
            return false;
        }
        $magic = substr($decoded, 257, 6);
        return $magic === "ustar\0" || $magic === 'ustar ';
    }

    /**
     * [Description for decodeGzip]
     *
     * @param string $body
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function decodeGzip(string $body): string
    {
        $decoded = @gzdecode($body, $this->maxDecodedSize);
        if ($decoded === false) {
            throw new SemgrepReportDecodeException(422, 'Décompression gzip échouée (format corrompu, ou taille décompressée au-delà de la limite autorisée).');
        }
        return $decoded;
    }

    /**
     * [Description for decodeZip]
     *
     * Le rapport doit être un fichier .json unique dans l'archive — pas
     * d'ambiguïté possible sur quel fichier ingérer.
     *
     * @param string $body
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function decodeZip(string $body): string
    {
        $tmpZip = tempnam(sys_get_temp_dir(), 'semgrep-zip-');
        if ($tmpZip === false) {
            throw new SemgrepReportDecodeException(500, 'Impossible de créer le fichier temporaire pour zip.');
        }
        try {
            file_put_contents($tmpZip, $body);
            $zip = new \ZipArchive();
            $code = $zip->open($tmpZip);
            if ($code !== true) {
                throw new SemgrepReportDecodeException(422, sprintf('Archive ZIP invalide (code %d).', $code));
            }
            try {
                if ($zip->numFiles !== 1) {
                    throw new SemgrepReportDecodeException(
                        422,
                        sprintf('Archive ZIP doit contenir exactement 1 fichier (%d trouvés).', $zip->numFiles)
                    );
                }
                $name = $zip->getNameIndex(0);
                if ($name === false || !str_ends_with(strtolower($name), '.json')) {
                    throw new SemgrepReportDecodeException(422, 'L\'archive ZIP doit contenir un fichier .json.');
                }
                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new SemgrepReportDecodeException(422, 'Lecture du fichier dans le ZIP échouée.');
                }
                $content = $this->readStreamWithLimit($stream);
                fclose($stream);
                return $content;
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($tmpZip);
        }
    }

    /**
     * [Description for decodeTgz]
     *
     * @param string $body
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function decodeTgz(string $body): string
    {
        $tar = $this->decodeGzip($body);

        $tmpTar = tempnam(sys_get_temp_dir(), 'semgrep-tar-') . '.tar';
        try {
            file_put_contents($tmpTar, $tar);
            try {
                $phar = new \PharData($tmpTar);
            } catch (\Throwable $e) {
                throw new SemgrepReportDecodeException(422, 'Archive TAR invalide : ' . $e->getMessage(), $e);
            }
            $jsonContent = null;
            foreach (new \RecursiveIteratorIterator($phar) as $file) {
                /** @var \PharFileInfo $file */
                if (str_ends_with(strtolower($file->getFilename()), '.json')) {
                    if ($jsonContent !== null) {
                        throw new SemgrepReportDecodeException(422, 'L\'archive TGZ doit contenir un seul fichier .json.');
                    }
                    if ($file->getSize() > $this->maxDecodedSize) {
                        throw new SemgrepReportDecodeException(413, 'Fichier extrait trop volumineux.');
                    }
                    $jsonContent = $file->getContent();
                }
            }
            if ($jsonContent === null) {
                throw new SemgrepReportDecodeException(422, 'Aucun fichier .json trouvé dans l\'archive TGZ.');
            }
            return $jsonContent;
        } finally {
            @unlink($tmpTar);
        }
    }

    /**
     * [Description for readStreamWithLimit]
     *
     * @param mixed $stream
     *
     * @param resource $stream
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function readStreamWithLimit($stream): string
    {
        $buffer = '';
        while (!feof($stream)) {
            $chunk = fread($stream, 65536);
            if ($chunk === false) {
                throw new SemgrepReportDecodeException(422, 'Erreur de lecture du stream.');
            }
            $buffer .= $chunk;
            if (strlen($buffer) > $this->maxDecodedSize) {
                throw new SemgrepReportDecodeException(413, 'Décompression dépasse la limite (zip-bomb suspectée).');
            }
        }
        return $buffer;
    }

    /**
     * [Description for isUsableResult]
     *
     * Une entrée de "results" est exploitable si elle porte au minimum
     * check_id/path/start.line/end.line/extra.message/extra.severity — sinon elle est
     * silencieusement ignorée plutôt que de faire échouer tout le rapport (un seul résultat
     * mal formé ne doit pas masquer les autres).
     *
     * @param mixed $r
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function isUsableResult(mixed $r): bool
    {
        if (!is_array($r)) {
            return false;
        }
        if (!isset($r['check_id']) || !is_string($r['check_id']) || $r['check_id'] === '') {
            return false;
        }
        if (!isset($r['path']) || !is_string($r['path']) || $r['path'] === '') {
            return false;
        }
        if (!isset($r['start']['line']) || !is_int($r['start']['line'])) {
            return false;
        }
        if (!isset($r['end']['line']) || !is_int($r['end']['line'])) {
            return false;
        }
        if (!isset($r['extra']['message']) || !is_string($r['extra']['message'])) {
            return false;
        }
        if (!isset($r['extra']['severity']) || !is_string($r['extra']['severity'])) {
            return false;
        }
        return true;
    }

    /**
     * [Description for isExcludedPath]
     *
     * Vrai si un segment du chemin (Windows ou POSIX) correspond à un dossier de
     * dépendances/build/VCS — voir EXCLUDED_PATH_SEGMENTS.
     *
     * @param string $path
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function isExcludedPath(string $path): bool
    {
        $segments = preg_split('#[/\\\\]+#', $path);
        if ($segments === false) {
            return false;
        }
        foreach ($segments as $segment) {
            if (in_array($segment, self::EXCLUDED_PATH_SEGMENTS, true)) {
                return true;
            }
        }
        return false;
    }
}
