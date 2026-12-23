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

namespace App\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Dompdf\{Dompdf, Options};
use setasign\Fpdi\Fpdi;
use Twig\Environment;
use App\Entity\BatchExecution;

/**
 * Génère les rapports PDF de l'application (Dompdf, fusion multi-orientation via FPDI
 * quand une page doit changer de portrait à paysage).
 */
class PdfExportService
{

    private static string $police = 'DejaVu Sans';
    private static string $confidentiel = 'Document confidentiel';
    private static string $public = 'Document public';
    private static string $logo = '/assets/images/marque-mm-400x128.png';
    private static string $dateFormat     = 'd/m/Y';
    private static string $footerDateText = 'Généré le ';
    private static string $footerPageFmt  = 'Page %d / %d';

    public function __construct(
        private Environment $twig,
        private ParameterBagInterface $params,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {}

    private function logoBase64(): string
    {
        $content = file_get_contents($this->projectDir . self::$logo);

        return base64_encode($content === false ? '' : $content);
    }

    /**
     * Génère un PDF pour un BatchExecution
     *
     * @param BatchExecution $batchExecution
     * @param string|null $document_type
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateRapportPdf(BatchExecution $batchExecution, ?string $document_type = null): string
    {
        $collectes = $batchExecution->getCollectes()->map(function ($journal) {
            return [
                'id' => $journal->getId(),
                'nomProjet' => $journal->getNomProjet(),
                'portefeuille' => $journal->getPortefeuille(),
                'code' => $journal->getCode(),
                'dateExecution' => $journal->getDateExecution()->format('d/m/Y H:i'),
            ];
        })->toArray();


        $batchData = [
            'id' => $batchExecution->getId(),
            'nomTraitement' => $batchExecution->getNomTraitement(),
            'executionId' => $batchExecution->getExecutionId()->toRfc4122(),
            'traitementId' => $batchExecution->getTraitementId()->toRfc4122(),
            'modeCollecte' => $batchExecution->getModeCollecte(),
            'utilisateurCollecte' => $batchExecution->getUtilisateurCollecte(),
            'dateEnregistrement' => $batchExecution->getDateEnregistrement()->format('d/m/Y H:i'),
            'collectes' => $collectes,
        ];

        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $html = $this->twig->render('/rapport/rapport-colleteuse.html.twig', [
            'batch' => $batchData,
            'logoBase64' => $this->logoBase64(),
            'document_type' => $document_type ?? self::$confidentiel,
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $pageWidth = $canvas->get_width();
        $pageHeight = $canvas->get_height();
        $fontSize = 9;
        $font = $dompdf->getFontMetrics()->getFont(self::$police);
        $y = $pageHeight - 30;
        $colorLine = [0 / 255, 68 / 255, 91 / 255];
        $colorText = [0 / 255, 68 / 255, 91 / 255];

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) use ($pageWidth, $y, $document_type, $colorLine, $colorText, $font, $fontSize) {
            $canvas->line(40, $y - 5, $pageWidth - 40, $y - 5, $colorLine, 0.5);

            $dateText = self::$footerDateText . (new \DateTimeImmutable())->format(self::$dateFormat);
            $canvas->text(40, $y, $dateText, $font, $fontSize, $colorText);

            $mention = $document_type ?? self::$public;
            $textWidth = $fontMetrics->getTextWidth($mention, $font, $fontSize);
            $xCenter = ($pageWidth - $textWidth) / 2;
            $canvas->text($xCenter, $y, $mention, $font, $fontSize, $colorText);

            $pageText = sprintf(self::$footerPageFmt, $pageNumber, $pageCount);
            $textWidthRight = $fontMetrics->getTextWidth($pageText, $font, $fontSize);
            $xRight = $pageWidth - 40 - $textWidthRight;
            $canvas->text($xRight, $y, $pageText, $font, $fontSize, $colorText);
        });

        return $dompdf->output();
    }

    /**
     * Génère le rapport PDF de la page Suivi. DomPDF ne supportant pas le
     * changement d'orientation in-document, on génère 4 sous-PDFs Dompdf
     * (garde, info/synthèse, tableaux en paysage, glossaire) fusionnés via
     * FPDI, chacun gardant son orientation native. Footer + filigrane sont
     * dessinés au merge (page_script ne survit pas à la fusion FPDI).
     *
     * @param array<string, mixed> $data
     * @param string|null $document_type
     * @param bool|null $watermarkOverride
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function generateSuiviPdf(array $data, ?string $document_type = null, ?bool $watermarkOverride = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $mode = strtolower((string) $this->params->get('rapport.pdf.watermark.mode'));
        if (!in_array($mode, ['always', 'confidential', 'never'], true)) {
            $mode = 'confidential';
        }
        $isConfidential = stripos((string) $documentType, 'confidentiel') !== false;
        $watermarkEnabled = $watermarkOverride ?? match ($mode) {
            'always' => true,
            'never' => false,
            default => $isConfidential,
        };
        $watermarkText = strtoupper($documentType);

        $pdfPart1 = $this->renderSuiviSubPdf('rapport/suivi/_part1-portrait.html.twig', $data, $documentType, 'portrait');
        $pdfPart2 = $this->renderSuiviSubPdf('rapport/suivi/_part2-portrait.html.twig', $data, $documentType, 'portrait');
        $pdfPart3 = $this->renderSuiviSubPdf('rapport/suivi/_part3-landscape.html.twig', $data, $documentType, 'landscape');
        $pdfPart4 = $this->renderSuiviSubPdf('rapport/suivi/_part4-portrait.html.twig', $data, $documentType, 'portrait');

        return $this->mergeSuiviSubPdfs(
            [$pdfPart1, $pdfPart2, $pdfPart3, $pdfPart4],
            $data,
            $documentType,
            $watermarkEnabled,
            $watermarkText
        );
    }

    /**
     * Génère un sous-PDF Dompdf pour le rapport Suivi à partir d'un partial Twig +
     * une orientation. Pas de footer ni filigrane ici (dessinés après la fusion
     * FPDI pour avoir une numérotation continue).
     *
     * @param array<string, mixed> $rapport
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function renderSuiviSubPdf(string $template, array $rapport, string $documentType, string $orientation): string
    {
        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);

        $html = $this->twig->render($template, [
            'rapport'       => $rapport,
            'logoBase64'    => $this->logoBase64(),
            'document_type' => $documentType,
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Fusionne les 4 sous-PDFs Suivi via FPDI en préservant l'orientation de chaque
     * page. Footer + filigrane dessinés au niveau du merger FPDF. Filigrane en
     * RGB(244,244,244), plus clair que le rapport DC, pour rester lisible par-dessus.
     *
     * @param string[] $pdfBinaries
     * @param array<string, mixed> $data
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function mergeSuiviSubPdfs(
        array $pdfBinaries,
        array $data,
        string $documentType,
        bool $watermarkEnabled = false,
        string $watermarkText = '',
    ): string {
        $merger = new class extends Fpdi {
            public string $suiviDocumentType = '';
            public string $suiviDateGenerated = '';
            private float $angle = 0;

            public function Footer(): void
            {
                $this->SetY(-15);
                $this->SetDrawColor(0, 68, 91);
                $this->Line(15, $this->GetY(), $this->GetPageWidth() - 15, $this->GetY());
                $this->SetY(-12);
                $this->SetFont('Helvetica', '', 9);
                $this->SetTextColor(0, 68, 91);
                $this->SetX(15);
                $this->Cell(60, 6, $this->suiviDateGenerated, 0, 0, 'L');
                $this->SetX(0);
                $this->Cell($this->GetPageWidth(), 6, $this->suiviDocumentType, 0, 0, 'C');
                $this->SetX($this->GetPageWidth() - 75);
                $this->Cell(60, 6, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'R');
            }

            public function Rotate(float $angle, ?float $x = null, ?float $y = null): void
            {
                if ($x === null) {
                    $x = $this->x;
                }
                if ($y === null) {
                    $y = $this->y;
                }
                if ($this->angle != 0) {
                    $this->_out('Q');
                }
                $this->angle = $angle;
                if ($angle != 0) {
                    $angle *= M_PI / 180;
                    $c  = cos($angle);
                    $s  = sin($angle);
                    $cx = $x * $this->k;
                    $cy = ($this->h - $y) * $this->k;
                    $this->_out(sprintf(
                        'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm',
                        $c,
                        $s,
                        -$s,
                        $c,
                        $cx,
                        $cy,
                        -$cx,
                        -$cy
                    ));
                }
            }

            protected function _endpage(): void
            {
                if ($this->angle != 0) {
                    $this->angle = 0;
                    $this->_out('Q');
                }
                parent::_endpage();
            }

            /**
             * Filigrane oblique centré sur la page courante, RGB(244,244,244) plus
             * clair que le rapport DC pour rester lisible par-dessus.
             */
            public function DrawSuiviWatermark(string $text): void
            {
                if ($text === '') {
                    return;
                }
                $this->SetFont('Helvetica', 'B', 50);
                $this->SetTextColor(244, 244, 244);
                $w = $this->GetPageWidth();
                $h = $this->GetPageHeight();
                $cx = $w / 2;
                $cy = $h / 2;
                $textWidth = $this->GetStringWidth($text);
                $this->Rotate(30, $cx, $cy);
                $this->Text($cx - $textWidth / 2, $cy + 8, $text);
                $this->Rotate(0);
                $this->SetTextColor(0, 68, 91);
            }
        };
        $merger->suiviDocumentType  = $this->toLatin1($documentType);
        $merger->suiviDateGenerated = $this->toLatin1('Genere le ' . date(self::$dateFormat));
        $merger->AliasNbPages();
        $merger->setAutoPageBreak(false);

        $projectLabel = $data['project_name'] ?? ($data['maven_key'] ?? 'projet');
        $merger->SetTitle($this->toLatin1('Rapport de suivi qualite - ' . $projectLabel));
        $merger->SetAuthor('Ma-Moulinette');
        $merger->SetSubject($this->toLatin1('Suivi qualite SonarQube - ' . ($data['maven_key'] ?? '')));
        $merger->SetKeywords('SonarQube, qualite, suivi, rapport, ' . ($data['maven_key'] ?? ''));
        $merger->SetCreator('Ma-Moulinette');

        $tmpFiles = [];
        try {
            foreach ($pdfBinaries as $bin) {
                $tmp = tempnam(sys_get_temp_dir(), 'suivi-fpdi-') . '.pdf';
                file_put_contents($tmp, $bin);
                $tmpFiles[] = $tmp;
            }

            $latinWatermark = $watermarkEnabled ? $this->toLatin1($watermarkText) : '';
            foreach ($tmpFiles as $tmp) {
                $pageCount = $merger->setSourceFile($tmp);
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tplId = $merger->importPage($p);
                    $size  = $merger->getTemplateSize($tplId);
                    assert(is_array($size));
                    $merger->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    if ($watermarkEnabled && $merger->PageNo() > 1) {
                        $merger->DrawSuiviWatermark($latinWatermark);
                    }
                    $merger->useTemplate($tplId);
                }
            }

            return $merger->Output('S');
        } finally {
            foreach ($tmpFiles as $tmp) {
                @unlink($tmp);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param string|null $document_type
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateOwaspPdf(array $data, ?string $document_type = null): string
    {
        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);

        $html = $this->twig->render('/rapport/rapport-owasp.html.twig', [
            'rapport' => $data,
            'logoBase64' => $this->logoBase64(),
            'document_type' => $document_type ?? self::$confidentiel,
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $pageWidth = $canvas->get_width();
        $pageHeight = $canvas->get_height();
        $fontSize = 9;
        $font = $dompdf->getFontMetrics()->getFont(self::$logo);
        $y = $pageHeight - 30;
        $colorLine = [0 / 255, 68 / 255, 91 / 255];
        $colorText = [0 / 255, 68 / 255, 91 / 255];

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) use ($pageWidth, $y, $document_type, $colorLine, $colorText, $font, $fontSize) {
            $canvas->line(40, $y - 5, $pageWidth - 40, $y - 5, $colorLine, 0.5);

            $dateText = self::$footerDateText . (new \DateTimeImmutable())->format(self::$dateFormat);
            $canvas->text(40, $y, $dateText, $font, $fontSize, $colorText);

            $mention = $document_type ?? self::$public;
            $textWidth = $fontMetrics->getTextWidth($mention, $font, $fontSize);
            $xCenter = ($pageWidth - $textWidth) / 2;
            $canvas->text($xCenter, $y, $mention, $font, $fontSize, $colorText);

            $pageText = sprintf(self::$footerPageFmt, $pageNumber, $pageCount);
            $textWidthRight = $fontMetrics->getTextWidth($pageText, $font, $fontSize);
            $xRight = $pageWidth - 40 - $textWidthRight;
            $canvas->text($xRight, $y, $pageText, $font, $fontSize, $colorText);
        });

        return $dompdf->output();
    }

    /**
     * Génère le rapport PDF OWASP Dependency-Check d'un projet/version : 3 sous-PDFs
     * (garde+executive en portrait, findings en paysage, glossaire en portrait)
     * fusionnés via FPDI pour l'orientation mixte. Filigrane piloté par
     * RAPPORT_PDF_WATERMARK_MODE (.env), avec override `?watermark=on|off`.
     *
     * @param array<string, mixed> $data {
     *   project_group, project_artifact, project_version, scan, findings,
     *   top_deps, top_cwes
     * }
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateDcPdf(array $data, ?string $document_type = null, ?bool $watermarkOverride = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $mode = strtolower((string) $this->params->get('rapport.pdf.watermark.mode'));
        if (!in_array($mode, ['always', 'confidential', 'never'], true)) {
            $mode = 'confidential';
        }
        $isConfidential = stripos((string) $documentType, 'confidentiel') !== false;
        $watermarkEnabled = $watermarkOverride ?? match ($mode) {
            'always' => true,
            'never' => false,
            default => $isConfidential,
        };
        $watermarkText = strtoupper($documentType);

        $pdfPart1 = $this->renderDcSubPdf(
            'rapport/dc/_part1-portrait.html.twig',
            $data,
            'portrait'
        );
        $pdfPart3 = $this->renderDcSubPdf(
            'rapport/dc/_part3-portrait.html.twig',
            $data,
            'portrait'
        );
        // Sous-PDF 2 (paysage) génère uniquement si findings non vide
        $pdfPart2 = !empty($data['findings'])
            ? $this->renderDcSubPdf(
                'rapport/dc/_part2-landscape.html.twig',
                $data,
                'landscape'
            )
            : null;

        $parts = [$pdfPart1];
        if ($pdfPart2 !== null) {
            $parts[] = $pdfPart2;
        }
        $parts[] = $pdfPart3;

        return $this->mergeDcSubPdfs($parts, $data, $documentType, $watermarkEnabled, $watermarkText);
    }

    /**
     * Génère un sous-PDF DomPDF a partir d'un template Twig + une orientation.
     * Pas de footer (sera ajoute après la fusion FPDI pour avoir une numérotation
     * de pages continue).
     *
     * @param array<string, mixed> $data
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function renderDcSubPdf(string $template, array $data, string $orientation): string
    {
        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);

        $html = $this->twig->render($template, [
            'data'       => $data,
            'logoBase64' => $this->logoBase64(),
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Fusionne plusieurs PDFs binaires via FPDI en préservant l'orientation et la taille de
     * chaque page source. Footer commun dessine via le hook `Footer()` de FPDF (sous-classe
     * anonyme) + `AliasNbPages()` qui remplace automatiquement `{nb}` par le total à la
     * génération finale.
     *
     * @param string[] $pdfBinaries
     * @param array<string, mixed> $data
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function mergeDcSubPdfs(
        array $pdfBinaries,
        array $data,
        string $documentType,
        bool $watermarkEnabled = false,
        string $watermarkText = '',
    ): string {
        $merger = new class extends Fpdi {
            public string $dcDocumentType = '';
            public string $dcDateGenerated = '';
            /** État de rotation FPDF (FPDF n'a pas de transformation native). */
            private float $angle = 0;

            public function Footer(): void
            {
                $this->SetY(-15);
                $this->SetDrawColor(0, 68, 91);
                $this->Line(15, $this->GetY(), $this->GetPageWidth() - 15, $this->GetY());
                $this->SetY(-12);
                $this->SetFont('Helvetica', '', 9);
                $this->SetTextColor(0, 68, 91);
                $this->SetX(15);
                $this->Cell(60, 6, $this->dcDateGenerated, 0, 0, 'L');
                $this->SetX(0);
                $this->Cell($this->GetPageWidth(), 6, $this->dcDocumentType, 0, 0, 'C');
                // {nb} remplacé automatiquement par AliasNbPages().
                $this->SetX($this->GetPageWidth() - 75);
                $this->Cell(60, 6, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'R');
            }

            /**
             * Rotate canonique FPDF (https://www.fpdf.org/en/script/script2.php),
             * pour pivoter le texte autour d'un point et dessiner un filigrane oblique.
             */
            public function Rotate(float $angle, ?float $x = null, ?float $y = null): void
            {
                if ($x === null) {
                    $x = $this->x;
                }
                if ($y === null) {
                    $y = $this->y;
                }
                if ($this->angle != 0) {
                    $this->_out('Q');
                }
                $this->angle = $angle;
                if ($angle != 0) {
                    $angle *= M_PI / 180;
                    $c  = cos($angle);
                    $s  = sin($angle);
                    $cx = $x * $this->k;
                    $cy = ($this->h - $y) * $this->k;
                    $this->_out(sprintf(
                        'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm',
                        $c,
                        $s,
                        -$s,
                        $c,
                        $cx,
                        $cy,
                        -$cx,
                        -$cy
                    ));
                }
            }

            /** Annule la rotation en cours à la fermeture de page, sinon l'état graphique fuit sur les pages suivantes. */
            protected function _endpage(): void
            {
                if ($this->angle != 0) {
                    $this->angle = 0;
                    $this->_out('Q');
                }
                parent::_endpage();
            }

            /**
             * Filigrane oblique centré sur la page, en gris très clair pour simuler la
             * transparence (FPDF n'a pas d'opacity natif). Dessiné avec Text() et non
             * Cell() : une Cell tournée clippait le texte après ~3 caractères, sa hauteur
             * fixe (16mm) étant inférieure à celle réelle de la police 50pt (~17.6mm).
             */
            public function DrawDcWatermark(string $text): void
            {
                if ($text === '') {
                    return;
                }
                $this->SetFont('Helvetica', 'B', 50);
                $this->SetTextColor(244, 244, 244);
                $w = $this->GetPageWidth();
                $h = $this->GetPageHeight();
                $cx = $w / 2;
                $cy = $h / 2;
                $textWidth = $this->GetStringWidth($text);
                // +8 sur Y pour compenser la baseline de la police 50pt.
                $this->Rotate(30, $cx, $cy);
                $this->Text($cx - $textWidth / 2, $cy + 8, $text);
                $this->Rotate(0);
                $this->SetTextColor(0, 68, 91);
            }
        };
        $merger->dcDocumentType  = $this->toLatin1($documentType);
        $merger->dcDateGenerated = $this->toLatin1('Génère le ' . date(self::$dateFormat));
        $merger->AliasNbPages();
        $merger->setAutoPageBreak(false);

        $projectLabel = sprintf(
            '%s:%s:%s',
            $data['project_group'] ?? '?',
            $data['project_artifact'] ?? '?',
            $data['project_version'] ?? '?'
        );
        $merger->SetTitle($this->toLatin1('Rapport DependencyCheck - ' . $projectLabel));
        $merger->SetAuthor('Ma-Moulinette');
        $merger->SetSubject($this->toLatin1('Rapport vulnerabilites OWASP DependencyCheck'));
        $merger->SetKeywords('OWASP, DependencyCheck, CVE, CWE');
        $merger->SetCreator('Ma-Moulinette');

        // FPDI requiert un fichier, pas un binaire en mémoire.
        $tmpFiles = [];
        try {
            foreach ($pdfBinaries as $bin) {
                $tmp = tempnam(sys_get_temp_dir(), 'dc-fpdi-') . '.pdf';
                file_put_contents($tmp, $bin);
                $tmpFiles[] = $tmp;
            }

            // Filigrane dessiné avant useTemplate() pour rester en arrière-plan (sinon il
            // masque le texte) ; sauté sur la page 1 (garde, déjà classifiée).
            $latinWatermark = $watermarkEnabled ? $this->toLatin1($watermarkText) : '';
            foreach ($tmpFiles as $tmp) {
                $pageCount = $merger->setSourceFile($tmp);
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tplId = $merger->importPage($p);
                    $size  = $merger->getTemplateSize($tplId);
                    assert(is_array($size));
                    $merger->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    if ($watermarkEnabled && $merger->PageNo() > 1) {
                        $merger->DrawDcWatermark($latinWatermark);
                    }
                    $merger->useTemplate($tplId);
                }
            }

            return $merger->Output('S');
        } finally {
            foreach ($tmpFiles as $tmp) {
                @unlink($tmp);
            }
        }
    }

    /**
     * Génère le PDF synthèse clean code (paysage A4, 9 colonnes : projet, MNT/FIA/SEC/HSP,
     * score risque, bugs, vulnérabilités, couverture).
     *
     * @param array<string, mixed> $data  Clés : projets (array), scope_label (string)
     * @param string|null $document_type
     *
     * @return string contenu binaire du PDF
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateCleanCodeSynthesePdf(array $data, ?string $document_type = null): string
    {
        $documentType = $document_type ?? self::$public;

        $html = $this->twig->render('rapport/clean-code/_synthese-landscape.html.twig', [
            'projets'          => $data['projets'] ?? [],
            'scope_label'      => $data['scope_label'] ?? '',
            'date_generation'  => (new \DateTimeImmutable())->format(self::$dateFormat),
            'logoBase64'       => $this->logoBase64(),
        ]);

        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $canvas    = $dompdf->getCanvas();
        $pageWidth = $canvas->get_width();
        $pageHeight = $canvas->get_height();
        $fontSize  = 9;
        $font      = $dompdf->getFontMetrics()->getFont(self::$police);
        $colorLine = [0 / 255, 68 / 255, 91 / 255];
        $colorText = [0 / 255, 68 / 255, 91 / 255];
        $y = $pageHeight - 30;

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics)
        use ($pageWidth, $y, $documentType, $colorLine, $colorText, $font, $fontSize) {
            $canvas->line(30, $y - 5, $pageWidth - 30, $y - 5, $colorLine, 0.5);

            $dateText = self::$footerDateText . (new \DateTimeImmutable())->format(self::$dateFormat);
            $canvas->text(30, $y, $dateText, $font, $fontSize, $colorText);

            $textWidth = $fontMetrics->getTextWidth($documentType, $font, $fontSize);
            $canvas->text(($pageWidth - $textWidth) / 2, $y, $documentType, $font, $fontSize, $colorText);

            $pageText = sprintf(self::$footerPageFmt, $pageNumber, $pageCount);
            $textWidthRight = $fontMetrics->getTextWidth($pageText, $font, $fontSize);
            $canvas->text($pageWidth - 30 - $textWidthRight, $y, $pageText, $font, $fontSize, $colorText);
        });

        return $dompdf->output();
    }

    /**
     * Génère le rapport PDF du journal des changements de rôle
     * (paysage A4, un seul sous-PDF Dompdf, pas de fusion FPDI).
     *
     * @param array<int, array<string, mixed>> $lignes lignes déjà formatées
     *   (date, userEmail, editorEmail, oldRoles, newRoles, oldActive, newActive, alerts)
     * @param string|null $filtreLabel description du filtre appliqué, affichée en sous-titre
     * @param string|null $document_type
     *
     * @return string contenu binaire du PDF
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateUserRoleLogPdf(array $lignes, ?string $filtreLabel = null, ?string $document_type = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $html = $this->twig->render('rapport/journal-roles/_rapport.html.twig', [
            'lignes'          => $lignes,
            'filtre_label'    => $filtreLabel,
            'date_generation' => (new \DateTimeImmutable())->format('d/m/Y H:i'),
            'logoBase64'      => $this->logoBase64(),
        ]);

        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $canvas     = $dompdf->getCanvas();
        $pageWidth  = $canvas->get_width();
        $pageHeight = $canvas->get_height();
        $fontSize   = 9;
        $font       = $dompdf->getFontMetrics()->getFont(self::$police);
        $colorLine  = [0 / 255, 68 / 255, 91 / 255];
        $colorText  = [0 / 255, 68 / 255, 91 / 255];
        $y = $pageHeight - 30;

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics)
        use ($pageWidth, $y, $documentType, $colorLine, $colorText, $font, $fontSize) {
            $canvas->line(30, $y - 5, $pageWidth - 30, $y - 5, $colorLine, 0.5);

            $dateText = self::$footerDateText . (new \DateTimeImmutable())->format(self::$dateFormat);
            $canvas->text(30, $y, $dateText, $font, $fontSize, $colorText);

            $textWidth = $fontMetrics->getTextWidth($documentType, $font, $fontSize);
            $canvas->text(($pageWidth - $textWidth) / 2, $y, $documentType, $font, $fontSize, $colorText);

            $pageText = sprintf(self::$footerPageFmt, $pageNumber, $pageCount);
            $textWidthRight = $fontMetrics->getTextWidth($pageText, $font, $fontSize);
            $canvas->text($pageWidth - 30 - $textWidthRight, $y, $pageText, $font, $fontSize, $colorText);
        });

        return $dompdf->output();
    }

    /**
     * Génère le rapport PDF de l'activité SonarQube (collecte locale, table `activity`) :
     * synthèse, histogramme hebdomadaire, top projets et journées de pic. Même squelette
     * que generateUserRoleLogPdf (pas de fusion multi-orientation, un seul template).
     *
     * @param array<string, mixed> $data
     * @param string|null $document_type
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateActivityPdf(array $data, ?string $document_type = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $html = $this->twig->render('rapport/rapport-activity.html.twig', [
            'rapport'    => $data,
            'logoBase64' => $this->logoBase64(),
        ]);

        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $canvas     = $dompdf->getCanvas();
        $pageWidth  = $canvas->get_width();
        $pageHeight = $canvas->get_height();
        $fontSize   = 9;
        $font       = $dompdf->getFontMetrics()->getFont(self::$police);
        $colorLine  = [0 / 255, 68 / 255, 91 / 255];
        $colorText  = [0 / 255, 68 / 255, 91 / 255];
        $y = $pageHeight - 30;

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics)
        use ($pageWidth, $y, $documentType, $colorLine, $colorText, $font, $fontSize) {
            $canvas->line(40, $y - 5, $pageWidth - 40, $y - 5, $colorLine, 0.5);

            $dateText = self::$footerDateText . (new \DateTimeImmutable())->format(self::$dateFormat);
            $canvas->text(40, $y, $dateText, $font, $fontSize, $colorText);

            $textWidth = $fontMetrics->getTextWidth($documentType, $font, $fontSize);
            $canvas->text(($pageWidth - $textWidth) / 2, $y, $documentType, $font, $fontSize, $colorText);

            $pageText = sprintf(self::$footerPageFmt, $pageNumber, $pageCount);
            $textWidthRight = $fontMetrics->getTextWidth($pageText, $font, $fontSize);
            $canvas->text($pageWidth - 40 - $textWidthRight, $y, $pageText, $font, $fontSize, $colorText);
        });

        return $dompdf->output();
    }

    /**
     * Génère le rapport PDF du scan ZAP (DAST) d'un projet : synthèse par risque,
     * catégories OWASP 2017/2021 (histogramme), évolution du risque (historique) et liste
     * détaillée des alertes du dernier scan.
     *
     * @param array<string, mixed> $data
     * @param string|null $document_type
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function generateZapPdf(array $data, ?string $document_type = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $html = $this->twig->render('rapport/rapport-zap.html.twig', [
            'rapport'    => $data,
            'logoBase64' => $this->logoBase64(),
        ]);

        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $canvas     = $dompdf->getCanvas();
        $pageWidth  = $canvas->get_width();
        $pageHeight = $canvas->get_height();
        $fontSize   = 9;
        $font       = $dompdf->getFontMetrics()->getFont(self::$police);
        $colorLine  = [0 / 255, 68 / 255, 91 / 255];
        $colorText  = [0 / 255, 68 / 255, 91 / 255];
        $y = $pageHeight - 30;

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics)
        use ($pageWidth, $y, $documentType, $colorLine, $colorText, $font, $fontSize) {
            $canvas->line(40, $y - 5, $pageWidth - 40, $y - 5, $colorLine, 0.5);

            $dateText = self::$footerDateText . (new \DateTimeImmutable())->format(self::$dateFormat);
            $canvas->text(40, $y, $dateText, $font, $fontSize, $colorText);

            $textWidth = $fontMetrics->getTextWidth($documentType, $font, $fontSize);
            $canvas->text(($pageWidth - $textWidth) / 2, $y, $documentType, $font, $fontSize, $colorText);

            $pageText = sprintf(self::$footerPageFmt, $pageNumber, $pageCount);
            $textWidthRight = $fontMetrics->getTextWidth($pageText, $font, $fontSize);
            $canvas->text($pageWidth - 40 - $textWidthRight, $y, $pageText, $font, $fontSize, $colorText);
        });

        return $dompdf->output();
    }

    /**
     * Génère le rapport PDF npm audit — orientation mixte (portrait puis paysage en
     * dernier, pas de retour en portrait après : contrairement à generateDcPdf, le détail
     * paysage est la dernière partie du document, jamais suivi d'une autre section).
     * 2 sous-PDF Dompdf fusionnés via FPDI, même mécanisme que generateDcPdf.
     *
     * Sous-PDF 1 (portrait) : page de garde + Résumé + Tendance + Focus stratégique
     * (3 sections séparées par un saut de page CSs — aucune section paysage ne s'intercale
     * entre elles, inutile de les fusionner séparément).
     * Sous-PDF 2 (paysage) : détail par avis de sécurité, généré seulement si des findings
     * existent.
     *
     * @param array<string, mixed> $data
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function generateNpmAuditPdf(array $data, ?string $document_type = null, ?bool $watermarkOverride = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $mode = strtolower((string) $this->params->get('rapport.pdf.watermark.mode'));
        if (!in_array($mode, ['always', 'confidential', 'never'], true)) {
            $mode = 'confidential';
        }
        $isConfidential = stripos((string) $documentType, 'confidentiel') !== false;
        $watermarkEnabled = $watermarkOverride ?? match ($mode) {
            'always' => true,
            'never' => false,
            default => $isConfidential,
        };
        $watermarkText = strtoupper($documentType);

        $pdfPart1 = $this->renderNpmAuditSubPdf(
            'rapport/npm-audit/_part1-portrait.html.twig',
            $data,
            'portrait'
        );
        $pdfPart2 = !empty($data['findings'])
            ? $this->renderNpmAuditSubPdf(
                'rapport/npm-audit/_part2-landscape.html.twig',
                $data,
                'landscape'
            )
            : null;

        $parts = [$pdfPart1];
        if ($pdfPart2 !== null) {
            $parts[] = $pdfPart2;
        }

        return $this->mergeNpmAuditSubPdfs($parts, $data, $documentType, $watermarkEnabled, $watermarkText);
    }

    /**
     * Génère un sous-PDF Dompdf a partir d'un template Twig + une orientation. Pas de
     * footer (ajouté après la fusion FPDI pour une numérotation de pages continue) —
     * même pattern que renderDcSubPdf.
     *
     * @param string $template
     * @param array<string, mixed> $data
     * @param string $orientation
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function renderNpmAuditSubPdf(string $template, array $data, string $orientation): string
    {
        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);

        $html = $this->twig->render($template, [
            'data'       => $data,
            'logoBase64' => $this->logoBase64(),
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Fusionne les sous-PDF npm audit via FPDI en préservant l'orientation et la taille de
     * chaque page source. Même mécanisme que mergeDcSubPdfs.
     *
     * @param string[] $pdfBinaries
     * @param array<string, mixed> $data
     * @param string $documentType
     * @param bool $watermarkEnabled
     * @param string $watermarkText
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function mergeNpmAuditSubPdfs(
        array $pdfBinaries,
        array $data,
        string $documentType,
        bool $watermarkEnabled = false,
        string $watermarkText = '',
    ): string {
        $merger = new class extends Fpdi {
            public string $npmAuditDocumentType = '';
            public string $npmAuditDateGenerated = '';
            private float $angle = 0;

            public function Footer(): void
            {
                $this->SetY(-15);
                $this->SetDrawColor(0, 68, 91);
                $this->Line(15, $this->GetY(), $this->GetPageWidth() - 15, $this->GetY());
                $this->SetY(-12);
                $this->SetFont('Helvetica', '', 9);
                $this->SetTextColor(0, 68, 91);
                $this->SetX(15);
                $this->Cell(60, 6, $this->npmAuditDateGenerated, 0, 0, 'L');
                $this->SetX(0);
                $this->Cell($this->GetPageWidth(), 6, $this->npmAuditDocumentType, 0, 0, 'C');
                $this->SetX($this->GetPageWidth() - 75);
                $this->Cell(60, 6, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'R');
            }

            public function Rotate(float $angle, ?float $x = null, ?float $y = null): void
            {
                if ($x === null) {
                    $x = $this->x;
                }
                if ($y === null) {
                    $y = $this->y;
                }
                if ($this->angle != 0) {
                    $this->_out('Q');
                }
                $this->angle = $angle;
                if ($angle != 0) {
                    $angle *= M_PI / 180;
                    $c  = cos($angle);
                    $s  = sin($angle);
                    $cx = $x * $this->k;
                    $cy = ($this->h - $y) * $this->k;
                    $this->_out(sprintf(
                        'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm',
                        $c,
                        $s,
                        -$s,
                        $c,
                        $cx,
                        $cy,
                        -$cx,
                        -$cy
                    ));
                }
            }

            /**
             * Annule la rotation en cours à la fermeture de page, sinon l'état
             * graphique fuit sur les pages suivantes.
             *
             * @return void
             *
             * @author     Laurent HADJADJ <laurent_h@me.com>
             * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
             */
            protected function _endpage(): void
            {
                if ($this->angle != 0) {
                    $this->angle = 0;
                    $this->_out('Q');
                }
                parent::_endpage();
            }

            /**
             * Filigrane oblique centré sur la page courante.
             *
             * @param string $text
             *
             * @return void
             *
             * @author     Laurent HADJADJ <laurent_h@me.com>
             * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
             */
            public function DrawNpmAuditWatermark(string $text): void
            {
                if ($text === '') {
                    return;
                }
                $this->SetFont('Helvetica', 'B', 50);
                $this->SetTextColor(244, 244, 244);
                $w = $this->GetPageWidth();
                $h = $this->GetPageHeight();
                $cx = $w / 2;
                $cy = $h / 2;
                $textWidth = $this->GetStringWidth($text);
                $this->Rotate(30, $cx, $cy);
                $this->Text($cx - $textWidth / 2, $cy + 8, $text);
                $this->Rotate(0);
                $this->SetTextColor(0, 68, 91);
            }
        };
        $merger->npmAuditDocumentType  = $this->toLatin1($documentType);
        $merger->npmAuditDateGenerated = $this->toLatin1('Génère le ' . date(self::$dateFormat));
        $merger->AliasNbPages();
        $merger->setAutoPageBreak(false);

        $projectLabel = sprintf(
            '%s:%s:%s',
            $data['project_group'] ?? '?',
            $data['project_artifact'] ?? '?',
            $data['project_version'] ?? '?'
        );
        $merger->SetTitle($this->toLatin1('Rapport npm audit - ' . $projectLabel));
        $merger->SetAuthor('Ma-Moulinette');
        $merger->SetSubject($this->toLatin1('Rapport vulnerabilites npm audit'));
        $merger->SetKeywords('npm audit, GHSA, CVSS, CWE');
        $merger->SetCreator('Ma-Moulinette');

        $tmpFiles = [];
        try {
            foreach ($pdfBinaries as $bin) {
                $tmp = tempnam(sys_get_temp_dir(), 'npmaudit-fpdi-') . '.pdf';
                file_put_contents($tmp, $bin);
                $tmpFiles[] = $tmp;
            }

            $latinWatermark = $watermarkEnabled ? $this->toLatin1($watermarkText) : '';
            foreach ($tmpFiles as $tmp) {
                $pageCount = $merger->setSourceFile($tmp);
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tplId = $merger->importPage($p);
                    $size  = $merger->getTemplateSize($tplId);
                    assert(is_array($size));
                    $merger->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    if ($watermarkEnabled && $merger->PageNo() > 1) {
                        $merger->DrawNpmAuditWatermark($latinWatermark);
                    }
                    $merger->useTemplate($tplId);
                }
            }

            return $merger->Output('S');
        } finally {
            foreach ($tmpFiles as $tmp) {
                @unlink($tmp);
            }
        }
    }

    /**
     * Génère le rapport PDF Semgrep — même pattern que generateNpmAuditPdf() :
     * 2 sous-PDF Dompdf (portrait : Résumé + Tendance + Faux positifs ; paysage : Détail
     * par règle, seulement si $data['by_rule'] non vide), fusionnés par FPDI.
     *
     * @param array<string, mixed> $data
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function generateSemgrepPdf(array $data, ?string $document_type = null, ?bool $watermarkOverride = null): string
    {
        $documentType = $document_type ?? self::$confidentiel;

        $mode = strtolower((string) $this->params->get('rapport.pdf.watermark.mode'));
        if (!in_array($mode, ['always', 'confidential', 'never'], true)) {
            $mode = 'confidential';
        }
        $isConfidential = stripos((string) $documentType, 'confidentiel') !== false;
        $watermarkEnabled = $watermarkOverride ?? match ($mode) {
            'always' => true,
            'never' => false,
            default => $isConfidential,
        };
        $watermarkText = strtoupper($documentType);

        $pdfPart1 = $this->renderSemgrepSubPdf('rapport/semgrep/_part1-portrait.html.twig', $data, 'portrait');
        $pdfPart2 = !empty($data['by_rule'])
            ? $this->renderSemgrepSubPdf('rapport/semgrep/_part2-landscape.html.twig', $data, 'landscape')
            : null;

        $parts = [$pdfPart1];
        if ($pdfPart2 !== null) {
            $parts[] = $pdfPart2;
        }

        return $this->mergeSemgrepSubPdfs($parts, $data, $documentType, $watermarkEnabled, $watermarkText);
    }

    /**
     * Génère un sous-PDF Dompdf à partir d'un template Twig + une orientation — même
     * pattern que renderNpmAuditSubPdf (pas de footer, ajouté après la fusion FPDI pour une
     * numérotation de pages continue).
     *
     * @param array<string, mixed> $data
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function renderSemgrepSubPdf(string $template, array $data, string $orientation): string
    {
        $options = new Options();
        $options->set('defaultFont', self::$police);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $dompdf = new Dompdf($options);

        $html = $this->twig->render($template, [
            'data'       => $data,
            'logoBase64' => $this->logoBase64(),
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Fusionne les sous-PDF Semgrep via FPDI en préservant l'orientation et la taille de
     * chaque page source. Même mécanisme que mergeNpmAuditSubPdfs/mergeDcSubPdfs.
     *
     * @param string[] $pdfBinaries
     * @param array<string, mixed> $data
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function mergeSemgrepSubPdfs(
        array $pdfBinaries,
        array $data,
        string $documentType,
        bool $watermarkEnabled = false,
        string $watermarkText = '',
    ): string {
        $merger = new class extends Fpdi {
            public string $semgrepDocumentType = '';
            public string $semgrepDateGenerated = '';
            private float $angle = 0;

            public function Footer(): void
            {
                $this->SetY(-15);
                $this->SetDrawColor(0, 68, 91);
                $this->Line(15, $this->GetY(), $this->GetPageWidth() - 15, $this->GetY());
                $this->SetY(-12);
                $this->SetFont('Helvetica', '', 9);
                $this->SetTextColor(0, 68, 91);
                $this->SetX(15);
                $this->Cell(60, 6, $this->semgrepDateGenerated, 0, 0, 'L');
                $this->SetX(0);
                $this->Cell($this->GetPageWidth(), 6, $this->semgrepDocumentType, 0, 0, 'C');
                $this->SetX($this->GetPageWidth() - 75);
                $this->Cell(60, 6, 'Page ' . $this->PageNo() . ' / {nb}', 0, 0, 'R');
            }

            public function Rotate(float $angle, ?float $x = null, ?float $y = null): void
            {
                if ($x === null) {
                    $x = $this->x;
                }
                if ($y === null) {
                    $y = $this->y;
                }
                if ($this->angle != 0) {
                    $this->_out('Q');
                }
                $this->angle = $angle;
                if ($angle != 0) {
                    $angle *= M_PI / 180;
                    $c  = cos($angle);
                    $s  = sin($angle);
                    $cx = $x * $this->k;
                    $cy = ($this->h - $y) * $this->k;
                    $this->_out(sprintf(
                        'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm',
                        $c,
                        $s,
                        -$s,
                        $c,
                        $cx,
                        $cy,
                        -$cx,
                        -$cy
                    ));
                }
            }

            /**
             * Annule la rotation en cours à la fermeture de page, sinon l'état
             * graphique fuit sur les pages suivantes.
             *
             * @return void
             *
             * @author     Laurent HADJADJ <laurent_h@me.com>
             * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
             */
            protected function _endpage(): void
            {
                if ($this->angle != 0) {
                    $this->angle = 0;
                    $this->_out('Q');
                }
                parent::_endpage();
            }

            /**
             * Filigrane oblique centré sur la page courante.
             *
             * @param string $text
             *
             * @return void
             *
             * @author     Laurent HADJADJ <laurent_h@me.com>
             * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
             */
            public function DrawSemgrepWatermark(string $text): void
            {
                if ($text === '') {
                    return;
                }
                $this->SetFont('Helvetica', 'B', 50);
                $this->SetTextColor(244, 244, 244);
                $w = $this->GetPageWidth();
                $h = $this->GetPageHeight();
                $cx = $w / 2;
                $cy = $h / 2;
                $textWidth = $this->GetStringWidth($text);
                $this->Rotate(30, $cx, $cy);
                $this->Text($cx - $textWidth / 2, $cy + 8, $text);
                $this->Rotate(0);
                $this->SetTextColor(0, 68, 91);
            }
        };
        $merger->semgrepDocumentType  = $this->toLatin1($documentType);
        $merger->semgrepDateGenerated = $this->toLatin1('Génère le ' . date(self::$dateFormat));
        $merger->AliasNbPages();
        $merger->setAutoPageBreak(false);

        $projectLabel = sprintf(
            '%s:%s:%s',
            $data['project_group'] ?? '?',
            $data['project_artifact'] ?? '?',
            $data['project_version'] ?? '?'
        );
        $merger->SetTitle($this->toLatin1('Rapport Semgrep - ' . $projectLabel));
        $merger->SetAuthor('Ma-Moulinette');
        $merger->SetSubject($this->toLatin1('Rapport analyse statique Semgrep'));
        $merger->SetKeywords('Semgrep, analyse statique, faux positifs');
        $merger->SetCreator('Ma-Moulinette');

        $tmpFiles = [];
        try {
            foreach ($pdfBinaries as $bin) {
                $tmp = tempnam(sys_get_temp_dir(), 'semgrep-fpdi-') . '.pdf';
                file_put_contents($tmp, $bin);
                $tmpFiles[] = $tmp;
            }

            $latinWatermark = $watermarkEnabled ? $this->toLatin1($watermarkText) : '';
            foreach ($tmpFiles as $tmp) {
                $pageCount = $merger->setSourceFile($tmp);
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tplId = $merger->importPage($p);
                    $size  = $merger->getTemplateSize($tplId);
                    assert(is_array($size));
                    $merger->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    if ($watermarkEnabled && $merger->PageNo() > 1) {
                        $merger->DrawSemgrepWatermark($latinWatermark);
                    }
                    $merger->useTemplate($tplId);
                }
            }

            return $merger->Output('S');
        } finally {
            foreach ($tmpFiles as $tmp) {
                @unlink($tmp);
            }
        }
    }

    /**
     * FPDF n'accepte que latin1 nativement. Conversion safe avec fallback.
     *
     * @param string $utf8
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function toLatin1(string $utf8): string
    {
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $utf8);
        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $utf8);
    }
}
