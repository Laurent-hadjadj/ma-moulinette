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

namespace App\Controller\Semgrep;

use App\Controller\Traits\AppUserAware;
use App\Exception\Semgrep\SemgrepReportDecodeException;
use App\Repository\SemgrepScanRepository;
use App\Service\MesProjets;
use App\Service\Semgrep\{SemgrepIngester, SemgrepReportDecoder};
use App\Util\MavenVersionComparator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\{ Request, Response };
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * [Description ApiSemgrepImportController]
 *
 * Réception du formulaire d'import Semgrep — contrairement à
 * ApiDependencyCheckUploadController/ApiZapUploadController/ApiNpmAuditUploadController
 * (API, jeton bearer, PUBLIC_ACCESS côté firewall), c'est un formulaire de
 * session standard (ROLE_SECURITY, CSRF) : sans queue, sans ingestion
 * synchrone, redirection immédiate vers le détail du scan créé.
 */
#[IsGranted('ROLE_SECURITY')]
class ApiSemgrepImportController extends AbstractController
{
    use AppUserAware;

    public function __construct(
        private readonly MesProjets $mesProjets,
        private readonly SemgrepReportDecoder $decoder,
        private readonly SemgrepIngester $ingester,
        private readonly SemgrepScanRepository $scanRepository,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * [Description for import]
     *
     * @param Request $request
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/semgrep/importer', name: 'semgrep_import', methods: ['POST'])]
    public function import(Request $request): Response
    {
        if ($depassement = $this->depassementLimitePhp($request)) {
            $this->logger->warning('[Semgrep-Import] ⚠️ Requête tronquée par post_max_size/upload_max_filesize.', [
                'content_length' => $depassement,
            ]);
            $this->addFlash('notice', ['type' => 'error', 'message' => sprintf(
                '❌ Fichier trop volumineux pour la configuration PHP de ce serveur : %d octets envoyés, maximum autorisé %d octets (post_max_size/upload_max_filesize). Compressez le rapport (gzip/zip) avant de le déposer — un JSON Semgrep se compresse généralement à 10-20%% de sa taille d\'origine.',
                $depassement,
                (int) UploadedFile::getMaxFilesize(),
            )]);
            return $this->redirectToRoute('semgrep_importer');
        }

        if (!$this->isCsrfTokenValid('semgrep_import', (string) $request->request->get('_token'))) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Jeton de sécurité invalide, merci de réessayer.']);
            return $this->redirectToRoute('semgrep_importer');
        }

        $mavenKey            = trim((string) $request->request->get('maven_key'));
        $version             = trim((string) $request->request->get('version'));
        $confirmerRemplacement = (bool) $request->request->get('confirmer_remplacement');
        $fichier             = $request->files->get('rapport');

        if ($mavenKey === '' || $version === '' || $fichier === null) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Projet, version et fichier sont obligatoires.']);
            return $this->redirectToRoute('semgrep_importer');
        }

        if (!$this->estDansLePerimetre($mavenKey)) {
            $this->logger->warning('[Semgrep-Import] ⚠️ Projet hors périmètre de l\'utilisateur.', ['maven_key' => $mavenKey]);
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Ce projet n\'est pas dans votre périmètre.']);
            return $this->redirectToRoute('semgrep_importer');
        }

        if (MavenVersionComparator::parse($version) === null) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Version invalide : le format attendu est majeur.mineur.patch, avec un qualificatif optionnel après un tiret (ex. 4.2.2, 4.2.2-RC1, 4.2.2-SNAPSHOT).']);
            return $this->redirectToRoute('semgrep_importer');
        }

        if ($erreurFichier = $this->validerFichier($fichier)) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ ' . $erreurFichier]);
            return $this->redirectToRoute('semgrep_importer');
        }

        [$group, $artifact] = $this->splitMavenKey($mavenKey);

        $scanExistant = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scanExistant !== null && !$confirmerRemplacement) {
            $this->addFlash('notice', ['type' => 'warning', 'message' => sprintf(
                '⚠️ Un scan existe déjà pour ce projet en version %s (importé le %s par %s). Un nouvel import devient le scan affiché ; les faux positifs déjà marqués sur l\'ancien scan restent rattachés à lui, ils ne sont pas repris automatiquement. Cochez la case de confirmation ci-dessous pour continuer.',
                $version,
                $scanExistant->getScanDate()->format('d/m/Y H:i'),
                $scanExistant->getUploadedBy(),
            )]);
            return $this->redirectToRoute('semgrep_importer');
        }

        try {
            $decoded = $this->decoder->decode((string) file_get_contents($fichier->getPathname()));
        } catch (SemgrepReportDecodeException $e) {
            $this->logger->warning('[Semgrep-Import] ⚠️ Rapport rejeté.', ['reason' => $e->getMessage()]);
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ ' . $e->getMessage()]);
            return $this->redirectToRoute('semgrep_importer');
        }

        $scan = $this->ingester->ingest(
            $decoded,
            $group,
            $artifact,
            $version,
            (string) $this->getUser()?->getUserIdentifier(),
        );

        $messageParts = [sprintf('Rapport importé (%d résultat%s).', $scan->getNbFindingsTotal(), $scan->getNbFindingsTotal() > 1 ? 's' : '')];
        if ($decoded->nbExcludedByDefensiveFilter > 0) {
            $messageParts[] = sprintf(
                '%d résultat%s exclu%s car situé%s dans un dossier de dépendances/build (vendor, var, node_modules...) — vérifiez le chemin scanné si ce nombre est inattendu.',
                $decoded->nbExcludedByDefensiveFilter,
                $decoded->nbExcludedByDefensiveFilter > 1 ? 's' : '',
                $decoded->nbExcludedByDefensiveFilter > 1 ? 's' : '',
                $decoded->nbExcludedByDefensiveFilter > 1 ? 's' : '',
            );
        }
        if ($decoded->nbRulesErrored > 0) {
            $messageParts[] = sprintf(
                '%d règle(s) en erreur de configuration côté Semgrep, non comptabilisée(s).',
                $decoded->nbRulesErrored,
            );
        }
        $message = implode(' ', $messageParts);

        $isWarning = $decoded->nbRulesErrored > 0 || $decoded->nbExcludedByDefensiveFilter > 0;
        $this->addFlash('notice', [
            'type'    => $isWarning ? 'warning' : 'success',
            'message' => ($isWarning ? '⚠️ ' : '✅ ') . $message,
        ]);

        return $this->redirectToRoute('semgrep_detail', [
            'group'    => $group,
            'artifact' => $artifact,
            'version'  => $version,
        ]);
    }

    /**
     * [Description for depassementLimitePhp]
     *
     * BUG CORRIGÉ 06/12/2026 : un fichier dépassant `post_max_size` (8 Mo par
     * défaut, souvent < `upload_max_filesize`) fait lire par PHP une requête
     * vide — `$_POST` et `$_FILES` sont tous les deux perdus avant même que
     * Symfony ne les voie, le jeton CSRF y compris. Sans ce contrôle, le premier échec
     * rencontré était donc le CSRF ("Jeton de sécurité invalide"), un message trompeur qui
     * ne dit rien du vrai problème (constaté avec un rapport de 13 Mo).
     *
     * @param Request $request
     *
     * @return int|null Content-Length de la requête si la limite PHP a bien
     *                   été dépassée, null sinon.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function depassementLimitePhp(Request $request): ?int
    {
        if ($request->request->count() > 0 || $request->files->count() > 0) {
            return null;
        }
        $contentLength = (int) $request->server->get('CONTENT_LENGTH', '0');
        if ($contentLength <= 0 || $contentLength <= UploadedFile::getMaxFilesize()) {
            return null;
        }
        return $contentLength;
    }

    /** Extensions acceptées — .gz/.zip/.tgz/.tar.gz pour contourner post_max_size sans le relever (voir SemgrepReportDecoder). */
    private const EXTENSIONS_ACCEPTEES = ['json', 'gz', 'zip', 'tgz'];

    /**
     * [Description for validerFichier]
     *
     * Contrôles sur le fichier déposé, avant toute lecture de son contenu :
     *   1. Intégrité de l'upload (UploadedFile::isValid() — détecte un
     *      transfert interrompu/partiel, UPLOAD_ERR_* autre que OK).
     *   2. Taille déclarée (getSize(), avant file_get_contents()) : rejeter
     *      avant de charger un fichier énorme entièrement en mémoire, pas
     *      seulement après — SemgrepReportDecoder::decode() revérifie la
     *      taille réelle, mais sur un contenu déjà lu.
     *   3. Extension parmi .json/.gz/.zip/.tgz/.tar.gz : un simple filet, le
     *      contenu est de toute façon validé par magic bytes puis
     *      json_decode(... JSON_THROW_ON_ERROR) ensuite — le vrai contrôle
     *      de contenu, pas l'extension ni le type MIME déclaré par le
     *      navigateur (facilement falsifié).
     *
     * @param UploadedFile $fichier
     *
     * @return non-empty-string|null null si le fichier est acceptable.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function validerFichier(UploadedFile $fichier): ?string
    {
        if (!$fichier->isValid()) {
            return sprintf('Fichier reçu invalide ou incomplet (%s).', $fichier->getErrorMessage());
        }
        if ($fichier->getSize() !== false && $fichier->getSize() > $this->decoder->getMaxRawSize()) {
            return sprintf(
                'Fichier trop volumineux : %d octets (max %d). Compressez-le (gzip/zip) avant de le déposer.',
                $fichier->getSize(),
                $this->decoder->getMaxRawSize(),
            );
        }
        $nomOriginal = $fichier->getClientOriginalName();
        $extension = strtolower($fichier->getClientOriginalExtension());
        if ($extension === 'gz' && str_ends_with(strtolower($nomOriginal), '.tar.gz')) {
            $extension = 'tgz';
        }
        if (!in_array($extension, self::EXTENSIONS_ACCEPTEES, true)) {
            return 'Le rapport doit être un fichier .json (sortie de `semgrep --json`), éventuellement compressé (.gz, .zip, .tgz/.tar.gz).';
        }
        return null;
    }

    /**
     * [Description for estDansLePerimetre]
     *
     * Même source que SemgrepPageController::mesProjetsAccessibles() —
     * `MesProjets::liste()` filtré par les groupes_fonctionnels de
     * l'utilisateur connecté.
     *
     * @param string $mavenKey
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function estDansLePerimetre(string $mavenKey): bool
    {
        $groupes = $this->appUser()->getListeGroupeFonctionnel();
        if (empty($groupes)) {
            return false;
        }
        $mesProjets = $this->mesProjets->liste($groupes);
        if (($mesProjets['code'] ?? 500) !== 200 || !isset($mesProjets['projets'])) {
            return false;
        }
        foreach ($mesProjets['projets'] as $projet) {
            if (isset($projet['id']) && (string) $projet['id'] === $mavenKey) {
                return true;
            }
        }
        return false;
    }

    /**
     * [Description for splitMavenKey]
     *
     * @param string $mavenKey
     *
     * @return array{0: string, 1: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function splitMavenKey(string $mavenKey): array
    {
        $parts = explode(':', $mavenKey, 2);
        return [$parts[0], $parts[1] ?? ''];
    }
}
