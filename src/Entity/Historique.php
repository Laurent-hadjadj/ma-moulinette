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

namespace App\Entity;

use App\Repository\HistoriqueRepository;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\ORM\Mapping as ORM;

/**
 * [Description Historique]
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: HistoriqueRepository::class)]
#[ORM\Table(
    name: 'historique',
    schema: 'ma_moulinette',
    options: ['comment' => 'Table de <fées> pour le suivi des statistiques']
)]
class Historique
{
    // -------------------------
    // Clé composite : mavenKey + version + dateVersion
    // -------------------------
    #[ORM\Id]
    #[ORM\Column(
        name: 'maven_key',
        type: Types::STRING,
        length: 255,
        nullable: false,
        options: ['comment' => "Clé Maven pour l'historique des projets"]
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 255,
        maxMessage: 'La clé Maven ne doit pas dépasser 255 caractères.'
    )]
    private string $mavenKey;

    #[ORM\Id]
    #[ORM\Column(
        name: 'version',
        type: Types::STRING,
        length: 32,
        nullable: false,
        options: ['comment' => "Version du projet dans l'historique"]
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 32,
        maxMessage: 'La version du projet ne doit pas dépasser 32 caractères.'
    )]
    private string $version;

    #[ORM\Id]
    #[ORM\Column(
        name: 'date_version',
        type: Types::STRING,
        length: 128,
        nullable: false,
        options: ['comment' => 'Date de la dernière analyse SonarQube']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 128,
        maxMessage: 'La date de la dernière analyse ne doit pas dépasser 128 caractères.'
    )]
    private string $dateVersion;

    // -------------------------
    // Version du serveur SonarQube
    // -------------------------
    /* MODIF 2026-10-08 : nommée 'sonarqube_server_version', pas 'version_sonar' */
    #[ORM\Column(
        name: 'sonarqube_server_version',
        type: Types::STRING,
        length: 32,
        nullable: false,
        options: ['comment' => 'Version du serveur SonarQube']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 32,
        maxMessage: 'La version du serveur SonarQube ne doit pas dépasser 32 caractères.'
    )]
    private string $sonarqubeServerVersion;

    // -------------------------
    // Informations sur le projet
    // -------------------------
    #[ORM\Column(
        name: 'project_name',
        type: Types::STRING,
        length: 128,
        nullable: false,
        options: ['comment' => 'Nom du projet associé à cette version']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 128,
        maxMessage: 'Le nom du projet ne doit pas dépasser 128 caractères.'
    )]
    private string $nomProjet;

    #[ORM\Column(
        name: 'analyse_key',
        type: Types::STRING,
        length: 64,
        nullable: false,
        options: ['comment' => 'Clé d’analyse du projet (UUID SonarQube 36 chars, marge à 64)']
    )]
    #[Assert\NotBlank(message: "La clé d'analyse ne peut pas être vide.")]
    #[Assert\Length(
        max: 64,
        maxMessage: "La clé d'analyse ne doit pas dépasser 64 caractères."
    )]
    private string $analyseKey;

    // -------------------------
    // Indicateurs de type de version
    // -------------------------

    #[ORM\Column(
        name: 'version_release',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Indicateur de release pour la version spécifique']
    )]
    #[Assert\PositiveOrZero]
    private ?int $versionRelease = null;

    #[ORM\Column(
        name: 'version_snapshot',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Indicateur de snapshot pour la version spécifique']
    )]
    #[Assert\PositiveOrZero]
    private ?int $versionSnapshot = null;

    #[ORM\Column(
        name: 'version_autre',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Indicateur pour les autres types de versions']
    )]
    #[Assert\PositiveOrZero]
    private ?int $versionAutre = null;

    #[ORM\Column(
        name: 'repartition_frontend',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Développements spécifiques frontend']
    )]
    #[Assert\PositiveOrZero]
    private ?int $repartitionFrontend = null;

    #[ORM\Column(
        name: 'repartition_backend',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Développements spécifiques backend']
    )]
    #[Assert\PositiveOrZero]
    private ?int $repartitionBackend = null;

    #[ORM\Column(
        name: 'repartition_autre',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Développements spécifiques']
    )]
    #[Assert\PositiveOrZero]
    private ?int $repartitionAutre = null;

    #[ORM\Column(
        name: 'repartition_inconnu',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Développements indéterminés']
    )]
    #[Assert\PositiveOrZero]
    private ?int $repartitionInconnu = null;

    // -------------------------
    // Compteurs de qualité
    // -------------------------

    #[ORM\Column(
        name: 'java_no_sonar',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l\'utilisation de NoSonar pour JAVA']
    )]
    #[Assert\PositiveOrZero]
    private ?int $javaNoSonar = null;

    #[ORM\Column(
        name: 'python_no_sonar',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l\'utilisation de NoSonar pour Python']
    )]
    #[Assert\PositiveOrZero]
    private ?int $pythonNoSonar = null;

    #[ORM\Column(
        name: 'php_no_sonar',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l\'utilisation de NoSonar pour PHP']
    )]
    #[Assert\PositiveOrZero]
    private ?int $phpNoSonar = null;

    #[ORM\Column(
        name: 'suppress_warning',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur des suppressions d\'avertissements']
    )]
    #[Assert\PositiveOrZero]
    private ?int $suppressWarning = null;

    #[ORM\Column(
        name: 'no_pmd',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur des suppressions d\'avertissements pour PMD']
    )]
    #[Assert\PositiveOrZero]
    private ?int $noPmd = null;

    #[ORM\Column(
        name: 'check_style',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur des suppressions d\'avertissements pour checkStyle']
    )]
    #[Assert\PositiveOrZero]
    private ?int $checkStyle = null;

    #[ORM\Column(
        name: 'java_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour JAVA']
    )]
    #[Assert\PositiveOrZero]
    private ?int $javaTodo = null;

    #[ORM\Column(
        name: 'python_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour PYTHON']
    )]
    #[Assert\PositiveOrZero]
    private ?int $pythonTodo = null;

    #[ORM\Column(
        name: 'php_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour PHP']
    )]
    #[Assert\PositiveOrZero]
    private ?int $phpTodo = null;

    #[ORM\Column(
        name: 'xml_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour XML']
    )]
    #[Assert\PositiveOrZero]
    private ?int $xmlTodo = null;

    /**
     * MODIF 2026-05-06 : SonarQube remonte aussi des Web:S1135 (HTML/JSP/templates).
     * Avant : compte agrège les "web_to.do" côté batch mais pas de persistance. */
    #[ORM\Column(
        name: 'web_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour Web (HTML/JSP/templates)']
    )]
    #[Assert\PositiveOrZero]
    private ?int $webTodo = null;

    #[ORM\Column(
        name: 'javascript_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour javascript']
    )]
    #[Assert\PositiveOrZero]
    private ?int $javascriptTodo = null;

    #[ORM\Column(
        name: 'typescript_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour typescript']
    )]
    #[Assert\PositiveOrZero]
    private ?int $typescriptTodo = null;

    #[ORM\Column(
        name: 'ruby_todo',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Compteur de l’utilisation de Todo pour RUBY']
    )]
    #[Assert\PositiveOrZero]
    private ?int $rubyTodo = null;

    // -------------------------
    // Quality Gates
    // -------------------------

    #[ORM\Column(
        name: 'alert_status',
        type: Types::STRING,
        length: 16,
        nullable: true,
        options: ['comment' => 'Status de respect de la quality gates.']
    )]
    private ?string $alertStatus = null;

    // -------------------------
    // Statistiques de code
    // -------------------------

    #[ORM\Column(
        name: 'lines',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de lignes dans le projet']
    )]
    #[Assert\PositiveOrZero]
    private ?int $lines = null;

    #[ORM\Column(
        name: 'ncloc',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de lignes de code dans le projet']
    )]
    #[Assert\PositiveOrZero]
    private ?int $ncloc = null;

    /**
     * MODIF 2026-05-05 : ajout de ncloc_language_distribution (présent en DDL historique.sql:62
     * mais absent de l'entité). */
    #[ORM\Column(
        name: 'ncloc_language_distribution',
        type: Types::TEXT,
        nullable: true,
        options: ['comment' => 'Distribution du code par langage']
    )]
    private ?string $nclocLanguageDistribution = null;

    #[ORM\Column(
        name: 'files',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de fichier']
    )]
    #[Assert\PositiveOrZero]
    private ?int $files = null;

    #[ORM\Column(
        name: 'classes',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de classe']
    )]
    #[Assert\PositiveOrZero]
    private ?int $classes = null;

    #[ORM\Column(
        name: 'functions',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total méthode']
    )]
    #[Assert\PositiveOrZero]
    private ?int $functions = null;

    #[ORM\Column(
        name: 'statements',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total state']
    )]
    #[Assert\PositiveOrZero]
    private ?int $statements = null;

    #[ORM\Column(
        name: 'comment_lines',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de ligne de commentaire']
    )]
    #[Assert\PositiveOrZero]
    private ?int $commentLines = null;

    #[ORM\Column(
        name: 'comment_lines_density',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de couverture des commentaires']
    )]
    #[Assert\PositiveOrZero]
    private ?float $commentLinesDensity = null;

    #[ORM\Column(
        name: 'comment_lines_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Rating des commentaires']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $commentLinesRating = null;

    #[ORM\Column(
        name: 'coverage',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de couverture de code par les tests du projet']
    )]
    private ?float $coverage = null;

    #[ORM\Column(
        name: 'branch_coverage',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de couverture de code par les tests de la branche']
    )]
    private ?float $branchCoverage = null;

    /* MODIF 2026-05-16 : ajout propriété
     * coverageRating, oubliée dans l’entité alors qu'elle existe dans le DDL
     * (migrations/POSTGRESQL/20_tables/historique.sql) et qu'elle
     * est référencée dans HistoriqueRepository::insertHistoriqueAjoutProjet
     * (whitelist + $historiqueRatingColumns).
     * Consequence du drift : doctrine:schema:update ne creait pas la colonne
     * en DB test, et l'INSERT plantait avec SQLSTATE[42703] "colonne
     * coverage_rating n'existe pas". */
    #[ORM\Column(
        name: 'coverage_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Rating de la couverture de code']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $coverageRating = null;

    /**
     * MODIF 2026-05-06 : SonarQube renvoie line_coverage en pourcentage (ex: 18.2),
     * et non pas en nombre de lignes. Bug : type INT + commentaire "Nombre total de
     * ligne couverte" incohérents. Bascule en FLOAT/DOUBLE PRECISION pour aligner
     * avec coverage et branch_coverage (qui sont aussi des pourcentages).
     * Bug remonté le 2026-05-06 via SQLSTATE[22P02] sur la valeur '18.2'. */
    #[ORM\Column(
        name: 'line_coverage',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de lignes exécutées par les tests']
    )]
    #[Assert\PositiveOrZero]
    private ?float $lineCoverage = null;

    #[ORM\Column(
        name: 'lines_to_cover',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de ligne à couvrir']
    )]
    #[Assert\PositiveOrZero]
    private ?int $linesToCover = null;

    #[ORM\Column(
        name: 'conditions_to_cover',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de conditions à couvrir']
    )]
    #[Assert\PositiveOrZero]
    private ?int $conditionsToCover = null;

    #[ORM\Column(
        name: 'uncovered_conditions',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de conditions non couvertes']
    )]
    #[Assert\PositiveOrZero]
    private ?int $uncoveredConditions = null;

    // -------------------------
    // Tests
    // -------------------------

    #[ORM\Column(
        name: 'tests',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de tests unitaires exécutés']
    )]
    #[Assert\PositiveOrZero]
    private ?int $tests = null;

    #[ORM\Column(
        name: 'test_execution_time',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Temps d\'execution en milliseconde']
    )]
    #[Assert\PositiveOrZero]
    private ?int $testExecutionTime = null;

    #[ORM\Column(
        name: 'test_errors',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de tests unitaires en erreur']
    )]
    #[Assert\PositiveOrZero]
    private ?int $testErrors = null;

    #[ORM\Column(
        name: 'test_failures',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de tests unitaires en échec']
    )]
    #[Assert\PositiveOrZero]
    private ?int $testFailures = null;

    #[ORM\Column(
        name: 'skipped_tests',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de tests unitaires non exécuté']
    )]
    #[Assert\PositiveOrZero]
    private ?int $skippedTests = null;

    #[ORM\Column(
        name: 'test_success_density',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de tests passés.']
    )]
    #[Assert\Range(min: 0, max: 100)]
    private ?float $testSuccessDensity = null;

    // -------------------------
    // DUPLICATION
    // -------------------------

    #[ORM\Column(
        name: 'duplicated_files',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de fichiers dupliqué']
    )]
    #[Assert\PositiveOrZero]
    private ?int $duplicatedFiles = null;

    #[ORM\Column(
        name: 'duplicated_blocks',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de blocs de codes dupliqué']
    )]
    #[Assert\PositiveOrZero]
    private ?int $duplicatedBlocks = null;

    #[ORM\Column(
        name: 'duplicated_lines',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de lignes dupliqué']
    )]
    #[Assert\PositiveOrZero]
    private ?int $duplicatedLines = null;

    #[ORM\Column(
        name: 'duplicated_lines_density',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de duplication dans le code']
    )]
    #[Assert\Range(min: 0, max: 100)]
    private ?float $duplicatedLinesDensity = null;

    /**
     * MODIF 2026-05-16 : ajout propriété duplicatedLinesRating, même bug que coverageRating
     * (cf commentaire). Colonne présente dans le DDL (historique.sql l.93) et utilisée dans
     * HistoriqueRepository whitelist + ratingColumns, mais absente de l'entité. */
    #[ORM\Column(
        name: 'duplicated_lines_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Rating de duplication']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $duplicatedLinesRating = null;

    // -------------------------
    // Complexity
    // -------------------------

    #[ORM\Column(
        name: 'complexity',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Niveau de complexité cyclomatique']
    )]
    #[Assert\PositiveOrZero]
    private ?int $complexity = null;

    #[ORM\Column(
        name: 'complexity_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Note pour la complexité']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $complexityRating = null;

    #[ORM\Column(
        name: 'cognitive_complexity',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Niveau de complexité cognitive']
    )]
    #[Assert\PositiveOrZero]
    private ?int $cognitiveComplexity = null;

    #[ORM\Column(
        name: 'cognitive_complexity_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Note pour la complexité cognitive']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $cognitiveComplexityRating = null;

    #[ORM\Column(
        name: 'complexity_ratio',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de complexité']
    )]
    #[Assert\Range(min: 0, max: 100)]
    private ?float $complexityRatio = null;

    #[ORM\Column(
        name: 'cognitive_complexity_ratio',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de complexité cognitive']
    )]
    #[Assert\Range(min: 0, max: 100)]
    private ?float $cognitiveComplexityRatio = null;

    // -------------------------
    // Anomalies status
    // -------------------------

    #[ORM\Column(
        name: 'open_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de défauts ouvert']
    )]
    #[Assert\PositiveOrZero]
    private ?int $openIssues = null;

    #[ORM\Column(
        name: 'reopened_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de défauts réouvert']
    )]
    #[Assert\PositiveOrZero]
    private ?int $reopenedIssues = null;

    #[ORM\Column(
        name: 'confirmed_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de défauts confirmé']
    )]
    #[Assert\PositiveOrZero]
    private ?int $confirmedIssues = null;

    #[ORM\Column(
        name: 'false_positive_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de défauts faux positif']
    )]
    #[Assert\PositiveOrZero]
    private ?int $falsePositiveIssues = null;

    #[ORM\Column(
        name: 'accepted_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de défauts accepté']
    )]
    #[Assert\PositiveOrZero]
    private ?int $acceptedIssues = null;

    #[ORM\Column(
        name: 'high_impact_accepted_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de défauts accepté avec fort impact']
    )]
    #[Assert\PositiveOrZero]
    private ?int $highImpactAcceptedIssues = null;

    // -------------------------
    // Anomalies per severities
    // -------------------------

    #[ORM\Column(
        name: 'violations',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de défauts détectés']
    )]
    #[Assert\PositiveOrZero]
    private ?int $violations = null;

    #[ORM\Column(
        name: 'blocker_violations',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies bloquantes"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $blockerViolations = null;

    #[ORM\Column(
        name: 'critical_violations',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies critiques"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $criticalViolations = null;

    #[ORM\Column(
        name: 'major_violations',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies majeures"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $majorViolations = null;

    #[ORM\Column(
        name: 'minor_violations',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies mineures"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $minorViolations = null;

    #[ORM\Column(
        name: 'info_violations',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies d'information"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $infoViolations = null;

    /* MODIF 2026-10-06 : répartition par portée SonarQube (MAIN = code source,
     * TEST = code de test), globale et par catégorie d'anomalie. */
    #[ORM\Column(name: 'scope_main', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre total de problèmes sur le code source (scope MAIN)'])]
    #[Assert\PositiveOrZero]
    private ?int $scopeMain = null;

    #[ORM\Column(name: 'scope_test', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre total de problèmes sur le code de test (scope TEST)'])]
    #[Assert\PositiveOrZero]
    private ?int $scopeTest = null;

    #[ORM\Column(name: 'bug_scope_main', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de bugs sur le code source (scope MAIN)'])]
    #[Assert\PositiveOrZero]
    private ?int $bugScopeMain = null;

    #[ORM\Column(name: 'bug_scope_test', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de bugs sur le code de test (scope TEST)'])]
    #[Assert\PositiveOrZero]
    private ?int $bugScopeTest = null;

    #[ORM\Column(name: 'vulnerability_scope_main', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de vulnérabilités sur le code source (scope MAIN)'])]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityScopeMain = null;

    #[ORM\Column(name: 'vulnerability_scope_test', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de vulnérabilités sur le code de test (scope TEST)'])]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityScopeTest = null;

    #[ORM\Column(name: 'code_smell_scope_main', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de mauvaises pratiques sur le code source (scope MAIN)'])]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellScopeMain = null;

    #[ORM\Column(name: 'code_smell_scope_test', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de mauvaises pratiques sur le code de test (scope TEST)'])]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellScopeTest = null;

    #[ORM\Column(
        name: 'software_quality_blocker_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies bloquantes"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityBlockerIssues = null;

    #[ORM\Column(
        name: 'software_quality_high_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies critiques"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityHighIssues = null;

    #[ORM\Column(
        name: 'software_quality_medium_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies majeures"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityMediumIssues = null;

    #[ORM\Column(
        name: 'software_quality_low_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies mineures"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityLowIssues = null;

    #[ORM\Column(
        name: 'software_quality_info_issues',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre d'anomalies d'information"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityInfoIssues = null;

    // -------------------------
    // Code smells
    // -------------------------

    #[ORM\Column(
        name: 'code_smells',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de mauvaise pratique détectés']
    )]
    #[Assert\PositiveOrZero]
    private ?int $codeSmells = null;

    #[ORM\Column(
        name: 'code_smell_blocker',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre de mauvaises pratiques bloquantes"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellBlocker = null;

    #[ORM\Column(
        name: 'code_smell_critical',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de mauvaise pratique critiques']
    )]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellCritical = null;

    #[ORM\Column(
        name: 'code_smell_major',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de mauvaise pratique majeurs']
    )]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellMajor = null;

    #[ORM\Column(
        name: 'code_smell_minor',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de mauvaise pratique mineurs']
    )]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellMinor = null;

    #[ORM\Column(
        name: 'code_smell_info',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre de mauvaise pratique d'information"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $codeSmellInfo = null;

    /**
     * MODIF 2026-05-05 : DDL stocke en VARCHAR(255) (chaîne d'indicateurs SonarQube 10).
     * Aligné depuis Types::INTEGER vers Types::STRING(255). Cohérent avec les autres *_issues
     * de l'entité Historique qui sont déjà en STRING(255). */
    #[ORM\Column(
        name: 'maintainability_issues',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => "Liste des indicateurs de mauvaise pratique."]
    )]
    private ?string $maintainabilityIssues = null;

    #[ORM\Column(
        name: 'sqale_index',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Dette technique']
    )]
    #[Assert\PositiveOrZero]
    private ?int $sqaleIndex = null;

    #[ORM\Column(
        name: 'sqale_debt_ratio',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Ratio de la dette technique (SQALE)']
    )]
    #[Assert\Range(min: 0, max: 100)]
    private ?float $sqaleDebtRatio = null;

    #[ORM\Column(
        name: 'sqale_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Note SQALE attribuée au projet']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $sqaleRating = null;

    #[ORM\Column(
        name: 'effort_to_reach_maintainability_rating_a',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Effort pour atteindre la note A']
    )]
    #[Assert\PositiveOrZero]
    private ?int $effortToReachMaintainabilityRatingA = null;

    #[ORM\Column(
        name: 'software_quality_maintainability_issues',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => 'Liste des indicateurs pour les mauvaises pratiques.']
    )]
    private ?string $softwareQualityMaintainabilityIssues = null;

    #[ORM\Column(
        name: 'software_quality_maintainability_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Note SQALE attribuée au projet']
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $softwareQualityMaintainabilityRating = null;

    #[ORM\Column(
        name: 'software_quality_maintainability_debt_ratio',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de dette technique']
    )]
    #[Assert\Range(min: 0, max: 100)]
    private ?float $softwareQualityMaintainabilityDebtRatio = null;

    #[ORM\Column(
        name: 'software_quality_maintainability_remediation_effort',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Effort pour corriger les mauvaises pratiques']
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityMaintainabilityRemediationEffort = null;

    #[ORM\Column(
        name: 'effort_to_reach_software_quality_maintainability_rating_a',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Effort pour atteindre la note A']
    )]
    #[Assert\PositiveOrZero]
    private ?int $effortToReachSoftwareQualityMaintainabilityRatingA = null;

    // -------------------------
    // BUG
    // -------------------------

    #[ORM\Column(
        name: 'bugs',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de bugs détectés']
    )]
    #[Assert\PositiveOrZero]
    private ?int $bugs = null;

    #[ORM\Column(
        name: 'bug_blocker',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de bugs bloquants']
    )]
    #[Assert\PositiveOrZero]
    private ?int $bugBlocker = null;

    #[ORM\Column(
        name: 'bug_critical',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de bugs critiques']
    )]
    #[Assert\PositiveOrZero]
    private ?int $bugCritical = null;

    #[ORM\Column(
        name: 'bug_major',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de bugs majeurs']
    )]
    #[Assert\PositiveOrZero]
    private ?int $bugMajor = null;

    #[ORM\Column(
        name: 'bug_minor',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de bugs mineurs']
    )]
    #[Assert\PositiveOrZero]
    private ?int $bugMinor = null;

    #[ORM\Column(
        name: 'bug_info',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre de bugs d'information"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $bugInfo = null;

    #[ORM\Column(
        name: 'reliability_issues',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => "Liste des indicateurs de fiabilité."]
    )]
    private ?string $reliabilityIssues = null;

    #[ORM\Column(
        name: 'reliability_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => "Note de fiabilité attribuée au projet"]
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $reliabilityRating = null;

    #[ORM\Column(
        name: 'reliability_remediation_effort',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Effort de remediation pour corriger"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $reliabilityRemediationEffort = null;

    #[ORM\Column(
        name: 'software_quality_reliability_issues',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => "Liste des indicateurs de fiabilité."]
    )]
    private ?string $softwareQualityReliabilityIssues = null;

    #[ORM\Column(
        name: 'software_quality_reliability_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => "Note de fiabilité attribuée au projet"]
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $softwareQualityReliabilityRating = null;

    #[ORM\Column(
        name: 'software_quality_reliability_remediation_effort',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Effort de remediation pour corriger"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualityReliabilityRemediationEffort = null;

    // -------------------------
    // VULNERABILITIES
    // -------------------------

    #[ORM\Column(
        name: 'vulnerabilities',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de vulnérabilités détectées']
    )]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilities = null;

    #[ORM\Column(
        name: 'vulnerability_blocker',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de vulnérabilités bloquantes']
    )]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityBlocker = null;

    #[ORM\Column(
        name: 'vulnerability_critical',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de vulnérabilités critiques']
    )]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityCritical = null;

    #[ORM\Column(
        name: 'vulnerability_major',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de vulnérabilités majeures']
    )]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityMajor = null;

    #[ORM\Column(
        name: 'vulnerability_minor',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de vulnérabilités mineures']
    )]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityMinor = null;

    #[ORM\Column(
        name: 'vulnerability_info',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Nombre de vulnérabilités d'information"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $vulnerabilityInfo = null;

    #[ORM\Column(
        name: 'security_issues',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => "Liste des indicateurs de sécurités."]
    )]
    private ?string $securityIssues = null;

    #[ORM\Column(
        name: 'security_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => "Note de sécurité attribuée au projet"]
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $securityRating = null;

    #[ORM\Column(
        name: 'security_remediation_effort',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Effort de remediation"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $securityRemediationEffort = null;

    #[ORM\Column(
        name: 'software_quality_security_issues',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => "Liste des indicateurs de sécurité."]
    )]
    private ?string $softwareQualitySecurityIssues = null;

    #[ORM\Column(
        name: 'software_quality_security_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => "Note de sécurité attribuée au projet"]
    )]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $softwareQualitySecurityRating = null;

    #[ORM\Column(
        name: 'software_quality_security_remediation_effort',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => "Effort de remediation"]
    )]
    #[Assert\PositiveOrZero]
    private ?int $softwareQualitySecurityRemediationEffort = null;

    // -------------------------
    // Menaces potentielles de sécurité
    // -------------------------

    #[ORM\Column(
        name: 'security_hotspots',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de menaces potentielles.']
    )]
    #[Assert\PositiveOrZero]
    private ?int $securityHotspot = null;

    #[ORM\Column(
        name: 'security_review_rating',
        type: Types::STRING,
        length: 4,
        nullable: true,
        options: ['comment' => 'Note pour les menaces potentielles.']
    )]
    private ?string $securityReviewRating = null;

    #[ORM\Column(
        name: 'security_hotspots_reviewed',
        type: Types::FLOAT,
        nullable: true,
        options: ['comment' => 'Pourcentage de menaces potentielles examiné.']
    )]
    #[Assert\PositiveOrZero]
    private ?float $securityHotspotsReviewed = null;

    /** MODIF 2026-10-11 : métriques "optionnelles" apparues entre SonarQube 26.3.0 et 26.9.0,
     * pas encore documentées/LTS par SonarSource — valeur brute, pas de note A-E.
     * Collectées via un appel séparé non bloquant (cf. BatchCollecteMesureController),
     * donc toujours nullable. */
    #[ORM\Column(
        name: 'maintainability_issue_severity',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Pire sévérité des problèmes de maintenabilité (métrique optionnelle, pas encore LTS).']
    )]
    #[Assert\PositiveOrZero]
    private ?int $maintainabilityIssueSeverity = null;

    #[ORM\Column(
        name: 'reliability_issue_severity',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Pire sévérité des problèmes de fiabilité (métrique optionnelle, pas encore LTS).']
    )]
    #[Assert\PositiveOrZero]
    private ?int $reliabilityIssueSeverity = null;

    #[ORM\Column(
        name: 'security_issue_severity',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Pire sévérité des problèmes de sécurité (métrique optionnelle, pas encore LTS).']
    )]
    #[Assert\PositiveOrZero]
    private ?int $securityIssueSeverity = null;

    #[ORM\Column(
        name: 'menace_potentielle_to_review_high',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de menaces potentielles de sécurité de niveau élevé à vérifier']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleToReviewHigh = null;

    #[ORM\Column(
        name: 'menace_potentielle_to_review_medium',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de menaces potentielles de sécurité de niveau moyen à vérifier']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleToReviewMedium = null;

    #[ORM\Column(
        name: 'menace_potentielle_to_review_low',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de menaces potentielles de sécurité de niveau faible à vérifier']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleToReviewLow = null;

    #[ORM\Column(
        name: 'menace_potentielle_reviewed_high',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de menaces potentielles de sécurité de niveau élevé vérifié']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleReviewedHigh = null;

    #[ORM\Column(
        name: 'menace_potentielle_reviewed_medium',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de menaces potentielles de sécurité de niveau moyen vérifié']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleReviewedMedium = null;

    #[ORM\Column(
        name: 'menace_potentielle_reviewed_low',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre de menaces potentielles de sécurité de niveau faible vérifié']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleReviewedLow = null;

    #[ORM\Column(
        name: 'menace_potentielle_totale',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Nombre total de menaces potentielles de sécurité']
    )]
    #[Assert\PositiveOrZero]
    private ?int $menacePotentielleTotale = null;

    // -------------------------
    // Actuator info
    // -------------------------
    /** @var array<string, mixed>|null */
    #[ORM\Column(
        name: 'actuator_info',
        type: Types::JSON,
        nullable: true,
        options: ['comment' => 'Actuator Info']
    )]
    private ?array $actuatorInfo = null;

    // -------------------------
    // Logger breakdown (level × framework) — 2026-05-15
    // Format : {info: {SLF4J: N, "Commons Logging": M, "—": K}, warn: {...}, error: {...}, debug: {...}}.
    // Null si plugin track-logger-method désactivé ou non collecté.
    // -------------------------
    /** @var array<string, array<string, int>>|null */
    #[ORM\Column(
        name: 'logger_breakdown',
        type: Types::JSON,
        nullable: true,
        options: ['comment' => 'Breakdown loggers par level × framework au moment de la version (JSONB).']
    )]
    private ?array $loggerBreakdown = null;

    // -------------------------
    // Logger Java
    // -------------------------
    #[ORM\Column(
        name: 'logger_info',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Logger JAVA de type INFO']
    )]
    private ?int $loggerInfo = null;

    #[ORM\Column(
        name: 'logger_warn',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Logger JAVA de type WARN']
    )]
    private ?int $loggerWarn = null;

    #[ORM\Column(
        name: 'logger_error',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Logger JAVA de type ERROR']
    )]
    private ?int $loggerError = null;

    #[ORM\Column(
        name: 'logger_debug',
        type: Types::INTEGER,
        nullable: true,
        options: ['comment' => 'Logger JAVA de type DEBUG']
    )]
    private ?int $loggerDebug = null;

    // -----------------------------------------------
    // MODIF 2026-05-17
    // Indicateurs SonarQube 10+ (clean code taxonomy)
    // -----------------------------------------------
    #[ORM\Column(name: 'cc_consistent', type: Types::INTEGER, nullable: true)]
    private ?int $ccConsistent = null;

    #[ORM\Column(name: 'cc_intentional', type: Types::INTEGER, nullable: true)]
    private ?int $ccIntentional = null;

    #[ORM\Column(name: 'cc_adaptable', type: Types::INTEGER, nullable: true)]
    private ?int $ccAdaptable = null;

    #[ORM\Column(name: 'cc_responsible', type: Types::INTEGER, nullable: true)]
    private ?int $ccResponsible = null;

    #[ORM\Column(name: 'quality_maintainability', type: Types::INTEGER, nullable: true)]
    private ?int $qualityMaintainability = null;

    #[ORM\Column(name: 'quality_reliability', type: Types::INTEGER, nullable: true)]
    private ?int $qualityReliability = null;

    #[ORM\Column(name: 'quality_security', type: Types::INTEGER, nullable: true)]
    private ?int $qualitySecurity = null;

    #[ORM\Column(name: 'impact_blocker', type: Types::INTEGER, nullable: true)]
    private ?int $impactBlocker = null;

    #[ORM\Column(name: 'impact_high', type: Types::INTEGER, nullable: true)]
    private ?int $impactHigh = null;

    #[ORM\Column(name: 'impact_medium', type: Types::INTEGER, nullable: true)]
    private ?int $impactMedium = null;

    #[ORM\Column(name: 'impact_low', type: Types::INTEGER, nullable: true)]
    private ?int $impactLow = null;

    #[ORM\Column(name: 'impact_info', type: Types::INTEGER, nullable: true)]
    private ?int $impactInfo = null;

    #[ORM\Column(name: 'owasp_top10', type: Types::INTEGER, nullable: true)]
    private ?int $owaspTop10 = null;

    #[ORM\Column(name: 'sans_top25', type: Types::INTEGER, nullable: true)]
    private ?int $sansTop25 = null;

    #[ORM\Column(name: 'cwe', type: Types::INTEGER, nullable: true)]
    private ?int $cwe = null;

    // -------------------------
    // RCI (Risk Criticality Index)
    // -------------------------
    #[ORM\Column(name: 'rci_indicator', type: Types::FLOAT, nullable: true, options: ['comment' => 'RCI global (Risk Criticality Index)'])]
    private ?float $rciIndicator = null;

    #[ORM\Column(name: 'rci_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Note A-E dérivée de rci_indicator'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $rciRating = null;

    #[ORM\Column(name: 'rci_ncloc', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de lignes de code pris en compte pour le RCI global'])]
    private ?int $rciNcloc = null;

    #[ORM\Column(name: 'rci_weight', type: Types::INTEGER, nullable: true, options: ['comment' => 'Poids pondéré des anomalies pour le RCI global'])]
    private ?int $rciWeight = null;

    #[ORM\Column(name: 'rci_frontend_indicator', type: Types::FLOAT, nullable: true, options: ['comment' => 'RCI du module frontend'])]
    private ?float $rciFrontendIndicator = null;

    #[ORM\Column(name: 'rci_frontend_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Note A-E dérivée de rci_frontend_indicator'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $rciFrontendRating = null;

    #[ORM\Column(name: 'rci_frontend_ncloc', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de lignes de code du module frontend'])]
    private ?int $rciFrontendNcloc = null;

    #[ORM\Column(name: 'rci_frontend_weight', type: Types::INTEGER, nullable: true, options: ['comment' => 'Poids pondéré des anomalies du module frontend'])]
    private ?int $rciFrontendWeight = null;

    #[ORM\Column(name: 'rci_backend_indicator', type: Types::FLOAT, nullable: true, options: ['comment' => 'RCI du module backend'])]
    private ?float $rciBackendIndicator = null;

    #[ORM\Column(name: 'rci_backend_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Note A-E dérivée de rci_backend_indicator'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $rciBackendRating = null;

    #[ORM\Column(name: 'rci_backend_ncloc', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de lignes de code du module backend'])]
    private ?int $rciBackendNcloc = null;

    #[ORM\Column(name: 'rci_backend_weight', type: Types::INTEGER, nullable: true, options: ['comment' => 'Poids pondéré des anomalies du module backend'])]
    private ?int $rciBackendWeight = null;

    #[ORM\Column(name: 'rci_autre_indicator', type: Types::FLOAT, nullable: true, options: ['comment' => 'RCI du module autre'])]
    private ?float $rciAutreIndicator = null;

    #[ORM\Column(name: 'rci_autre_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Note A-E dérivée de rci_autre_indicator'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $rciAutreRating = null;

    #[ORM\Column(name: 'rci_autre_ncloc', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de lignes de code du module autre'])]
    private ?int $rciAutreNcloc = null;

    #[ORM\Column(name: 'rci_autre_weight', type: Types::INTEGER, nullable: true, options: ['comment' => 'Poids pondéré des anomalies du module autre'])]
    private ?int $rciAutreWeight = null;

    #[ORM\Column(name: 'rci_inconnu_indicator', type: Types::FLOAT, nullable: true, options: ['comment' => 'RCI des fichiers non classés'])]
    private ?float $rciInconnuIndicator = null;

    #[ORM\Column(name: 'rci_inconnu_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Note A-E dérivée de rci_inconnu_indicator'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $rciInconnuRating = null;

    #[ORM\Column(name: 'rci_inconnu_ncloc', type: Types::INTEGER, nullable: true, options: ['comment' => 'Nombre de lignes de code des fichiers non classés'])]
    private ?int $rciInconnuNcloc = null;

    #[ORM\Column(name: 'rci_inconnu_weight', type: Types::INTEGER, nullable: true, options: ['comment' => 'Poids pondéré des anomalies des fichiers non classés'])]
    private ?int $rciInconnuWeight = null;

    #[ORM\Column(name: 'eco_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Empreinte Écologique : nombre d'anomalies (OPEN) détectées par les règles SonarQube Creedengo"])]
    private ?int $ecoAnomalies = null;

    #[ORM\Column(name: 'eco_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Empreinte Écologique : dette estimée en minutes (effortTotal SonarQube)'])]
    private ?int $ecoDetteMinute = null;

    #[ORM\Column(name: 'eco_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Empreinte Écologique : note A-E dérivée du ratio eco_dette_minute / (ncloc * 30), seuils SQALE 5/10/20/50%'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $ecoRating = null;

    #[ORM\Column(name: 'eco_java_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Empreinte Écologique : nombre d'anomalies (OPEN) pour le langage Java"])]
    private ?int $ecoJavaAnomalies = null;

    #[ORM\Column(name: 'eco_java_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Empreinte Écologique : dette estimée en minutes pour le langage Java'])]
    private ?int $ecoJavaDetteMinute = null;

    #[ORM\Column(name: 'eco_java_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Empreinte Écologique : note A-E pour le langage Java'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $ecoJavaRating = null;

    #[ORM\Column(name: 'eco_javascript_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Empreinte Écologique : nombre d'anomalies (OPEN) pour le langage JavaScript"])]
    private ?int $ecoJavascriptAnomalies = null;

    #[ORM\Column(name: 'eco_javascript_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Empreinte Écologique : dette estimée en minutes pour le langage JavaScript'])]
    private ?int $ecoJavascriptDetteMinute = null;

    #[ORM\Column(name: 'eco_javascript_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Empreinte Écologique : note A-E pour le langage JavaScript'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $ecoJavascriptRating = null;

    #[ORM\Column(name: 'eco_php_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Empreinte Écologique : nombre d'anomalies (OPEN) pour le langage PHP"])]
    private ?int $ecoPhpAnomalies = null;

    #[ORM\Column(name: 'eco_php_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Empreinte Écologique : dette estimée en minutes pour le langage PHP'])]
    private ?int $ecoPhpDetteMinute = null;

    #[ORM\Column(name: 'eco_php_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Empreinte Écologique : note A-E pour le langage PHP'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $ecoPhpRating = null;

    #[ORM\Column(name: 'eco_python_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Empreinte Écologique : nombre d'anomalies (OPEN) pour le langage Python"])]
    private ?int $ecoPythonAnomalies = null;

    #[ORM\Column(name: 'eco_python_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Empreinte Écologique : dette estimée en minutes pour le langage Python'])]
    private ?int $ecoPythonDetteMinute = null;

    #[ORM\Column(name: 'eco_python_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Empreinte Écologique : note A-E pour le langage Python'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $ecoPythonRating = null;

    // MODIF 2026-10-27 : accessibility_* (indicateur Accessibilité, tag SonarQube
    // `accessibility`), global + détail par langage css/web/javascript/typescript —
    // oublié lors de l'ajout initial de l'indicateur (colonnes présentes dans
    // historique.sql/la whitelist du repository, mais jamais mappées ici).
    #[ORM\Column(name: 'accessibility_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Accessibilité : nombre d'anomalies (OPEN, tag SonarQube accessibility), tous langages confondus"])]
    private ?int $accessibilityAnomalies = null;

    #[ORM\Column(name: 'accessibility_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Accessibilité : dette estimée en minutes (effortTotal SonarQube), tous langages confondus'])]
    private ?int $accessibilityDetteMinute = null;

    #[ORM\Column(name: 'accessibility_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Accessibilité : note A-E dérivée du ratio accessibility_dette_minute / (ncloc * 30), seuils SQALE 5/10/20/50%'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $accessibilityRating = null;

    #[ORM\Column(name: 'accessibility_css_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Accessibilité : nombre d'anomalies (OPEN) pour le langage CSS"])]
    private ?int $accessibilityCssAnomalies = null;

    #[ORM\Column(name: 'accessibility_css_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Accessibilité : dette estimée en minutes pour le langage CSS'])]
    private ?int $accessibilityCssDetteMinute = null;

    #[ORM\Column(name: 'accessibility_css_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Accessibilité : note A-E pour le langage CSS'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $accessibilityCssRating = null;

    #[ORM\Column(name: 'accessibility_web_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Accessibilité : nombre d'anomalies (OPEN) pour le langage Web (HTML)"])]
    private ?int $accessibilityWebAnomalies = null;

    #[ORM\Column(name: 'accessibility_web_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Accessibilité : dette estimée en minutes pour le langage Web (HTML)'])]
    private ?int $accessibilityWebDetteMinute = null;

    #[ORM\Column(name: 'accessibility_web_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Accessibilité : note A-E pour le langage Web (HTML)'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $accessibilityWebRating = null;

    #[ORM\Column(name: 'accessibility_javascript_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Accessibilité : nombre d'anomalies (OPEN) pour le langage JavaScript"])]
    private ?int $accessibilityJavascriptAnomalies = null;

    #[ORM\Column(name: 'accessibility_javascript_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Accessibilité : dette estimée en minutes pour le langage JavaScript'])]
    private ?int $accessibilityJavascriptDetteMinute = null;

    #[ORM\Column(name: 'accessibility_javascript_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Accessibilité : note A-E pour le langage JavaScript'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $accessibilityJavascriptRating = null;

    #[ORM\Column(name: 'accessibility_typescript_anomalies', type: Types::INTEGER, nullable: true, options: ['comment' => "Accessibilité : nombre d'anomalies (OPEN) pour le langage TypeScript"])]
    private ?int $accessibilityTypescriptAnomalies = null;

    #[ORM\Column(name: 'accessibility_typescript_dette_minute', type: Types::INTEGER, nullable: true, options: ['comment' => 'Accessibilité : dette estimée en minutes pour le langage TypeScript'])]
    private ?int $accessibilityTypescriptDetteMinute = null;

    #[ORM\Column(name: 'accessibility_typescript_rating', type: Types::STRING, length: 4, nullable: true, options: ['comment' => 'Accessibilité : note A-E pour le langage TypeScript'])]
    #[Assert\Choice(choices: ['A', 'B', 'C', 'D', 'E'])]
    private ?string $accessibilityTypescriptRating = null;

    // -------------------------
    // Initialisation du projet
    // -------------------------
    #[ORM\Column(
        name: 'initial',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['comment' => "Indique si c'est l'initialisation du projet"]
    )]
    #[Assert\NotNull]
    private bool $initial;

    // -------------------------
    // Mode de collecte et utilisateur
    // -------------------------
    /** MODIF 2026-05-06 : ajout de REBUILD à la liste des modes de collecte possibles.
     * REBUILD = version reconstituée depuis l'API SonarQube search_history (indicateurs partiels) ;
     * COLLECTE = collecte à chaud (indicateurs complets) ;
     * TRAITEMENT MANUEL/AUTOMATIQUE = batch (indicateurs complets). */
    #[ORM\Column(
        name: 'mode_collecte',
        type: Types::STRING,
        length: 32,
        nullable: true,
        options: ['comment' => 'Mode de collecte : REBUILD | COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE']
    )]
    #[Assert\Length(
        max: 32,
        maxMessage: 'Le mode de collecte ne peut pas dépasser 32 caractères.'
    )]
    private ?string $modeCollecte = null;

    #[ORM\Column(
        name: 'utilisateur_collecte',
        type: Types::STRING,
        length: 320,
        nullable: true,
        options: ['comment' => "Compte de l'utilisateur qui a réalisé la collecte."]
    )]
    #[Assert\Length(
        max: 320,
        maxMessage: "Le compte de l'utilisateur ne peut pas dépasser 320 caractères."
    )]
    private ?string $utilisateurCollecte = null;

    // -------------------------
    // Date d'enregistrement
    // -------------------------
    #[ORM\Column(
        name: 'date_enregistrement',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false,
        options: ['comment' => "Date d'enregistrement de l'historique"]
    )]
    #[Assert\NotNull]
    private \DateTimeImmutable $dateEnregistrement;

    /* MODIF 2026-05-17 : getters/setters clean code */
    public function getCcConsistent(): ?int
    {
        return $this->ccConsistent;
    }
    public function setCcConsistent(?int $v): static
    {
        $this->ccConsistent = $v;
        return $this;
    }
    public function getCcIntentional(): ?int
    {
        return $this->ccIntentional;
    }
    public function setCcIntentional(?int $v): static
    {
        $this->ccIntentional = $v;
        return $this;
    }
    public function getCcAdaptable(): ?int
    {
        return $this->ccAdaptable;
    }
    public function setCcAdaptable(?int $v): static
    {
        $this->ccAdaptable = $v;
        return $this;
    }
    public function getCcResponsible(): ?int
    {
        return $this->ccResponsible;
    }
    public function setCcResponsible(?int $v): static
    {
        $this->ccResponsible = $v;
        return $this;
    }
    public function getQualityMaintainability(): ?int
    {
        return $this->qualityMaintainability;
    }
    public function setQualityMaintainability(?int $v): static
    {
        $this->qualityMaintainability = $v;
        return $this;
    }
    public function getQualityReliability(): ?int
    {
        return $this->qualityReliability;
    }
    public function setQualityReliability(?int $v): static
    {
        $this->qualityReliability = $v;
        return $this;
    }
    public function getQualitySecurity(): ?int
    {
        return $this->qualitySecurity;
    }
    public function setQualitySecurity(?int $v): static
    {
        $this->qualitySecurity = $v;
        return $this;
    }
    public function getImpactBlocker(): ?int
    {
        return $this->impactBlocker;
    }
    public function setImpactBlocker(?int $v): static
    {
        $this->impactBlocker = $v;
        return $this;
    }
    public function getImpactHigh(): ?int
    {
        return $this->impactHigh;
    }
    public function setImpactHigh(?int $v): static
    {
        $this->impactHigh = $v;
        return $this;
    }
    public function getImpactMedium(): ?int
    {
        return $this->impactMedium;
    }
    public function setImpactMedium(?int $v): static
    {
        $this->impactMedium = $v;
        return $this;
    }
    public function getImpactLow(): ?int
    {
        return $this->impactLow;
    }
    public function setImpactLow(?int $v): static
    {
        $this->impactLow = $v;
        return $this;
    }
    public function getImpactInfo(): ?int
    {
        return $this->impactInfo;
    }
    public function setImpactInfo(?int $v): static
    {
        $this->impactInfo = $v;
        return $this;
    }
    public function getOwaspTop10(): ?int
    {
        return $this->owaspTop10;
    }
    public function setOwaspTop10(?int $v): static
    {
        $this->owaspTop10 = $v;
        return $this;
    }
    public function getSansTop25(): ?int
    {
        return $this->sansTop25;
    }
    public function setSansTop25(?int $v): static
    {
        $this->sansTop25 = $v;
        return $this;
    }
    public function getCwe(): ?int
    {
        return $this->cwe;
    }
    public function setCwe(?int $v): static
    {
        $this->cwe = $v;
        return $this;
    }
    public function getRciIndicator(): ?float
    {
        return $this->rciIndicator;
    }
    public function setRciIndicator(?float $v): static
    {
        $this->rciIndicator = $v;
        return $this;
    }
    public function getRciRating(): ?string
    {
        return $this->rciRating;
    }
    public function setRciRating(?string $v): static
    {
        $this->rciRating = $v;
        return $this;
    }
    public function getRciNcloc(): ?int
    {
        return $this->rciNcloc;
    }
    public function setRciNcloc(?int $v): static
    {
        $this->rciNcloc = $v;
        return $this;
    }
    public function getRciWeight(): ?int
    {
        return $this->rciWeight;
    }
    public function setRciWeight(?int $v): static
    {
        $this->rciWeight = $v;
        return $this;
    }
    public function getRciFrontendIndicator(): ?float
    {
        return $this->rciFrontendIndicator;
    }
    public function setRciFrontendIndicator(?float $v): static
    {
        $this->rciFrontendIndicator = $v;
        return $this;
    }
    public function getRciFrontendRating(): ?string
    {
        return $this->rciFrontendRating;
    }
    public function setRciFrontendRating(?string $v): static
    {
        $this->rciFrontendRating = $v;
        return $this;
    }
    public function getRciFrontendNcloc(): ?int
    {
        return $this->rciFrontendNcloc;
    }
    public function setRciFrontendNcloc(?int $v): static
    {
        $this->rciFrontendNcloc = $v;
        return $this;
    }
    public function getRciFrontendWeight(): ?int
    {
        return $this->rciFrontendWeight;
    }
    public function setRciFrontendWeight(?int $v): static
    {
        $this->rciFrontendWeight = $v;
        return $this;
    }
    public function getRciBackendIndicator(): ?float
    {
        return $this->rciBackendIndicator;
    }
    public function setRciBackendIndicator(?float $v): static
    {
        $this->rciBackendIndicator = $v;
        return $this;
    }
    public function getRciBackendRating(): ?string
    {
        return $this->rciBackendRating;
    }
    public function setRciBackendRating(?string $v): static
    {
        $this->rciBackendRating = $v;
        return $this;
    }
    public function getRciBackendNcloc(): ?int
    {
        return $this->rciBackendNcloc;
    }
    public function setRciBackendNcloc(?int $v): static
    {
        $this->rciBackendNcloc = $v;
        return $this;
    }
    public function getRciBackendWeight(): ?int
    {
        return $this->rciBackendWeight;
    }
    public function setRciBackendWeight(?int $v): static
    {
        $this->rciBackendWeight = $v;
        return $this;
    }
    public function getRciAutreIndicator(): ?float
    {
        return $this->rciAutreIndicator;
    }
    public function setRciAutreIndicator(?float $v): static
    {
        $this->rciAutreIndicator = $v;
        return $this;
    }
    public function getRciAutreRating(): ?string
    {
        return $this->rciAutreRating;
    }
    public function setRciAutreRating(?string $v): static
    {
        $this->rciAutreRating = $v;
        return $this;
    }
    public function getRciAutreNcloc(): ?int
    {
        return $this->rciAutreNcloc;
    }
    public function setRciAutreNcloc(?int $v): static
    {
        $this->rciAutreNcloc = $v;
        return $this;
    }
    public function getRciAutreWeight(): ?int
    {
        return $this->rciAutreWeight;
    }
    public function setRciAutreWeight(?int $v): static
    {
        $this->rciAutreWeight = $v;
        return $this;
    }
    public function getRciInconnuIndicator(): ?float
    {
        return $this->rciInconnuIndicator;
    }
    public function setRciInconnuIndicator(?float $v): static
    {
        $this->rciInconnuIndicator = $v;
        return $this;
    }
    public function getRciInconnuRating(): ?string
    {
        return $this->rciInconnuRating;
    }
    public function setRciInconnuRating(?string $v): static
    {
        $this->rciInconnuRating = $v;
        return $this;
    }
    public function getRciInconnuNcloc(): ?int
    {
        return $this->rciInconnuNcloc;
    }
    public function setRciInconnuNcloc(?int $v): static
    {
        $this->rciInconnuNcloc = $v;
        return $this;
    }
    public function getRciInconnuWeight(): ?int
    {
        return $this->rciInconnuWeight;
    }
    public function setRciInconnuWeight(?int $v): static
    {
        $this->rciInconnuWeight = $v;
        return $this;
    }
    public function getEcoAnomalies(): ?int
    {
        return $this->ecoAnomalies;
    }
    public function setEcoAnomalies(?int $v): static
    {
        $this->ecoAnomalies = $v;
        return $this;
    }
    public function getEcoDetteMinute(): ?int
    {
        return $this->ecoDetteMinute;
    }
    public function setEcoDetteMinute(?int $v): static
    {
        $this->ecoDetteMinute = $v;
        return $this;
    }
    public function getEcoRating(): ?string
    {
        return $this->ecoRating;
    }
    public function setEcoRating(?string $v): static
    {
        $this->ecoRating = $v;
        return $this;
    }
    public function getEcoJavaAnomalies(): ?int
    {
        return $this->ecoJavaAnomalies;
    }
    public function setEcoJavaAnomalies(?int $v): static
    {
        $this->ecoJavaAnomalies = $v;
        return $this;
    }
    public function getEcoJavaDetteMinute(): ?int
    {
        return $this->ecoJavaDetteMinute;
    }
    public function setEcoJavaDetteMinute(?int $v): static
    {
        $this->ecoJavaDetteMinute = $v;
        return $this;
    }
    public function getEcoJavaRating(): ?string
    {
        return $this->ecoJavaRating;
    }
    public function setEcoJavaRating(?string $v): static
    {
        $this->ecoJavaRating = $v;
        return $this;
    }
    public function getEcoJavascriptAnomalies(): ?int
    {
        return $this->ecoJavascriptAnomalies;
    }
    public function setEcoJavascriptAnomalies(?int $v): static
    {
        $this->ecoJavascriptAnomalies = $v;
        return $this;
    }
    public function getEcoJavascriptDetteMinute(): ?int
    {
        return $this->ecoJavascriptDetteMinute;
    }
    public function setEcoJavascriptDetteMinute(?int $v): static
    {
        $this->ecoJavascriptDetteMinute = $v;
        return $this;
    }
    public function getEcoJavascriptRating(): ?string
    {
        return $this->ecoJavascriptRating;
    }
    public function setEcoJavascriptRating(?string $v): static
    {
        $this->ecoJavascriptRating = $v;
        return $this;
    }
    public function getEcoPhpAnomalies(): ?int
    {
        return $this->ecoPhpAnomalies;
    }
    public function setEcoPhpAnomalies(?int $v): static
    {
        $this->ecoPhpAnomalies = $v;
        return $this;
    }
    public function getEcoPhpDetteMinute(): ?int
    {
        return $this->ecoPhpDetteMinute;
    }
    public function setEcoPhpDetteMinute(?int $v): static
    {
        $this->ecoPhpDetteMinute = $v;
        return $this;
    }
    public function getEcoPhpRating(): ?string
    {
        return $this->ecoPhpRating;
    }
    public function setEcoPhpRating(?string $v): static
    {
        $this->ecoPhpRating = $v;
        return $this;
    }
    public function getEcoPythonAnomalies(): ?int
    {
        return $this->ecoPythonAnomalies;
    }
    public function setEcoPythonAnomalies(?int $v): static
    {
        $this->ecoPythonAnomalies = $v;
        return $this;
    }
    public function getEcoPythonDetteMinute(): ?int
    {
        return $this->ecoPythonDetteMinute;
    }
    public function setEcoPythonDetteMinute(?int $v): static
    {
        $this->ecoPythonDetteMinute = $v;
        return $this;
    }
    public function getEcoPythonRating(): ?string
    {
        return $this->ecoPythonRating;
    }
    public function setEcoPythonRating(?string $v): static
    {
        $this->ecoPythonRating = $v;
        return $this;
    }
    public function getAccessibilityAnomalies(): ?int
    {
        return $this->accessibilityAnomalies;
    }
    public function setAccessibilityAnomalies(?int $v): static
    {
        $this->accessibilityAnomalies = $v;
        return $this;
    }
    public function getAccessibilityDetteMinute(): ?int
    {
        return $this->accessibilityDetteMinute;
    }
    public function setAccessibilityDetteMinute(?int $v): static
    {
        $this->accessibilityDetteMinute = $v;
        return $this;
    }
    public function getAccessibilityRating(): ?string
    {
        return $this->accessibilityRating;
    }
    public function setAccessibilityRating(?string $v): static
    {
        $this->accessibilityRating = $v;
        return $this;
    }
    public function getAccessibilityCssAnomalies(): ?int
    {
        return $this->accessibilityCssAnomalies;
    }
    public function setAccessibilityCssAnomalies(?int $v): static
    {
        $this->accessibilityCssAnomalies = $v;
        return $this;
    }
    public function getAccessibilityCssDetteMinute(): ?int
    {
        return $this->accessibilityCssDetteMinute;
    }
    public function setAccessibilityCssDetteMinute(?int $v): static
    {
        $this->accessibilityCssDetteMinute = $v;
        return $this;
    }
    public function getAccessibilityCssRating(): ?string
    {
        return $this->accessibilityCssRating;
    }
    public function setAccessibilityCssRating(?string $v): static
    {
        $this->accessibilityCssRating = $v;
        return $this;
    }
    public function getAccessibilityWebAnomalies(): ?int
    {
        return $this->accessibilityWebAnomalies;
    }
    public function setAccessibilityWebAnomalies(?int $v): static
    {
        $this->accessibilityWebAnomalies = $v;
        return $this;
    }
    public function getAccessibilityWebDetteMinute(): ?int
    {
        return $this->accessibilityWebDetteMinute;
    }
    public function setAccessibilityWebDetteMinute(?int $v): static
    {
        $this->accessibilityWebDetteMinute = $v;
        return $this;
    }
    public function getAccessibilityWebRating(): ?string
    {
        return $this->accessibilityWebRating;
    }
    public function setAccessibilityWebRating(?string $v): static
    {
        $this->accessibilityWebRating = $v;
        return $this;
    }
    public function getAccessibilityJavascriptAnomalies(): ?int
    {
        return $this->accessibilityJavascriptAnomalies;
    }
    public function setAccessibilityJavascriptAnomalies(?int $v): static
    {
        $this->accessibilityJavascriptAnomalies = $v;
        return $this;
    }
    public function getAccessibilityJavascriptDetteMinute(): ?int
    {
        return $this->accessibilityJavascriptDetteMinute;
    }
    public function setAccessibilityJavascriptDetteMinute(?int $v): static
    {
        $this->accessibilityJavascriptDetteMinute = $v;
        return $this;
    }
    public function getAccessibilityJavascriptRating(): ?string
    {
        return $this->accessibilityJavascriptRating;
    }
    public function setAccessibilityJavascriptRating(?string $v): static
    {
        $this->accessibilityJavascriptRating = $v;
        return $this;
    }
    public function getAccessibilityTypescriptAnomalies(): ?int
    {
        return $this->accessibilityTypescriptAnomalies;
    }
    public function setAccessibilityTypescriptAnomalies(?int $v): static
    {
        $this->accessibilityTypescriptAnomalies = $v;
        return $this;
    }
    public function getAccessibilityTypescriptDetteMinute(): ?int
    {
        return $this->accessibilityTypescriptDetteMinute;
    }
    public function setAccessibilityTypescriptDetteMinute(?int $v): static
    {
        $this->accessibilityTypescriptDetteMinute = $v;
        return $this;
    }
    public function getAccessibilityTypescriptRating(): ?string
    {
        return $this->accessibilityTypescriptRating;
    }
    public function setAccessibilityTypescriptRating(?string $v): static
    {
        $this->accessibilityTypescriptRating = $v;
        return $this;
    }

    public function __construct()
    {
        $this->dateEnregistrement = new \DateTimeImmutable();
    }

    public function getMavenKey(): ?string
    {
        return $this->mavenKey;
    }

    /*
     * Le générateur d'entity ne génère pas le setter pour une clé multiple
        public function setMavenKey(string $mavenKey): self
        {
            $this->mavenKey = $mavenKey;
            return $this;
        }
    */

    /*
     * Le générateur d'entity ne génère pas le setter pour une clé multiple
        public function setVersion(string $version): self
        {
            $this->version = $version;
            return $this;
        }
    */

    /*
     * Le générateur d'entity ne génère pas le setter pour une clé multiple
        public function setDateVersion(string $dateVersion): self
        {
            $this->dateVersion = $dateVersion;
            return $this;
        }
    */

    /**
     * [Description for setMavenKey]
     *
     * @param string $mavenKey
     *
     * @return self
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function setMavenKey(string $mavenKey): \App\Entity\Historique
    {
        $this->mavenKey = $mavenKey;
        return $this;
    }

    /**
     * [Description for setVersion]
     *
     * @param string $version
     *
     * @return self
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function setVersion(string $version): \App\Entity\Historique
    {
        $this->version = $version;
        return $this;
    }

    /**
     * [Description for setDateVersion]
     *
     * @param string $dateVersion
     *
     * @return self
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function setDateVersion(string $dateVersion): \App\Entity\Historique
    {
        $this->dateVersion = $dateVersion;
        return $this;
    }

    /**
     * [Description for getVersion]
     *
     * @return string|null
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function getVersion(): ?string
    {
        return $this->version;
    }

    /**
     * [Description for getDateVersion]
     *
     * @return string|null
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function getDateVersion(): ?string
    {
        return $this->dateVersion;
    }

    /**
     * [Description for getSonarqubeServerVersion]
     *
     * @return string
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function getSonarqubeServerVersion(): string
    {
        return $this->sonarqubeServerVersion;
    }

    /**
     * [Description for setSonarqubeServerVersion]
     *
     * @param string $sonarqubeServerVersion
     *
     * @return static
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function setSonarqubeServerVersion(string $sonarqubeServerVersion): static
    {
        $this->sonarqubeServerVersion = $sonarqubeServerVersion;

        return $this;
    }

    /**
     * [Description for getNomProjet]
     *
     * @return string|null
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function getNomProjet(): ?string
    {
        return $this->nomProjet;
    }

    /**
     * [Description for setNomProjet]
     *
     * @param string $nomProjet
     *
     * @return self
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function setNomProjet(string $nomProjet): \App\Entity\Historique
    {
        $this->nomProjet = $nomProjet;

        return $this;
    }

    public function getAnalyseKey(): ?string
    {
        return $this->analyseKey;
    }

    public function setAnalyseKey(string $analyseKey): self
    {
        $this->analyseKey = $analyseKey;

        return $this;
    }

    public function getVersionRelease(): ?int
    {
        return $this->versionRelease;
    }

    public function setVersionRelease(?int $versionRelease): self
    {
        $this->versionRelease = $versionRelease;
        return $this;
    }

    public function getVersionSnapshot(): ?int
    {
        return $this->versionSnapshot;
    }

    public function setVersionSnapshot(?int $versionSnapshot): self
    {
        $this->versionSnapshot = $versionSnapshot;
        return $this;
    }

    public function getVersionAutre(): ?int
    {
        return $this->versionAutre;
    }

    public function setVersionAutre(?int $versionAutre): self
    {
        $this->versionAutre = $versionAutre;
        return $this;
    }

    public function getRepartitionFrontend(): ?int
    {
        return $this->repartitionFrontend;
    }

    public function setRepartitionFrontend(?int $repartitionFrontend): self
    {
        $this->repartitionFrontend = $repartitionFrontend;
        return $this;
    }

    public function getRepartitionBackend(): ?int
    {
        return $this->repartitionBackend;
    }

    public function setRepartitionBackend(?int $repartitionBackend): self
    {
        $this->repartitionBackend = $repartitionBackend;
        return $this;
    }

    public function getRepartitionAutre(): ?int
    {
        return $this->repartitionAutre;
    }

    public function setRepartitionAutre(?int $repartitionAutre): self
    {
        $this->repartitionAutre = $repartitionAutre;
        return $this;
    }

    public function getRepartitionInconnu(): ?int
    {
        return $this->repartitionInconnu;
    }

    public function setRepartitionInconnu(?int $repartitionInconnu): self
    {
        $this->repartitionInconnu = $repartitionInconnu;
        return $this;
    }

    public function getJavaNoSonar(): ?int
    {
        return $this->javaNoSonar;
    }

    public function setJavaNoSonar(?int $javaNoSonar): self
    {
        $this->javaNoSonar = $javaNoSonar;
        return $this;
    }

    public function getPythonNoSonar(): ?int
    {
        return $this->pythonNoSonar;
    }

    public function setPythonNoSonar(?int $pythonNoSonar): self
    {
        $this->pythonNoSonar = $pythonNoSonar;
        return $this;
    }

    public function getPhpNoSonar(): ?int
    {
        return $this->phpNoSonar;
    }

    public function setPhpNoSonar(?int $phpNoSonar): self
    {
        $this->phpNoSonar = $phpNoSonar;
        return $this;
    }

    public function getSuppressWarning(): ?int
    {
        return $this->suppressWarning;
    }

    public function setSuppressWarning(?int $suppressWarning): self
    {
        $this->suppressWarning = $suppressWarning;
        return $this;
    }

    public function getNoPmd(): ?int
    {
        return $this->noPmd;
    }

    public function setNoPmd(?int $noPmd): self
    {
        $this->noPmd = $noPmd;
        return $this;
    }

    public function getCheckStyle(): ?int
    {
        return $this->checkStyle;
    }

    public function setCheckStyle(?int $checkStyle): self
    {
        $this->checkStyle = $checkStyle;
        return $this;
    }

    public function getJavaTodo(): ?int
    {
        return $this->javaTodo;
    }

    public function setJavaTodo(?int $javaTodo): self
    {
        $this->javaTodo = $javaTodo;
        return $this;
    }

    public function getPythonTodo(): ?int
    {
        return $this->pythonTodo;
    }

    public function setPythonTodo(?int $pythonTodo): self
    {
        $this->pythonTodo = $pythonTodo;
        return $this;
    }

    public function getPhpTodo(): ?int
    {
        return $this->phpTodo;
    }

    public function setPhpTodo(?int $phpTodo): self
    {
        $this->phpTodo = $phpTodo;
        return $this;
    }

    public function getXmlTodo(): ?int
    {
        return $this->xmlTodo;
    }

    public function setXmlTodo(?int $xmlTodo): self
    {
        $this->xmlTodo = $xmlTodo;
        return $this;
    }

    public function getWebTodo(): ?int
    {
        return $this->webTodo;
    }

    public function setWebTodo(?int $webTodo): self
    {
        $this->webTodo = $webTodo;
        return $this;
    }

    public function getJavascriptTodo(): ?int
    {
        return $this->javascriptTodo;
    }

    public function setJavascriptTodo(?int $javascriptTodo): self
    {
        $this->javascriptTodo = $javascriptTodo;
        return $this;
    }

    public function getTypescriptTodo(): ?int
    {
        return $this->typescriptTodo;
    }

    public function setTypescriptTodo(?int $typescriptTodo): self
    {
        $this->typescriptTodo = $typescriptTodo;
        return $this;
    }

    public function getRubyTodo(): ?int
    {
        return $this->rubyTodo;
    }

    public function setRubyTodo(?int $rubyTodo): self
    {
        $this->rubyTodo = $rubyTodo;
        return $this;
    }

    public function getAlertStatus(): ?string
    {
        return $this->alertStatus;
    }

    public function setAlertStatus(?string $alertStatus): self
    {
        $this->alertStatus = $alertStatus;
        return $this;
    }

    public function getLines(): ?int
    {
        return $this->lines;
    }

    public function setLines(?int $lines): self
    {
        $this->lines = $lines;
        return $this;
    }

    public function getNcloc(): ?int
    {
        return $this->ncloc;
    }

    public function setNcloc(?int $ncloc): self
    {
        $this->ncloc = $ncloc;
        return $this;
    }

    /* MODIF 2026-05-05 : getter/setter ncloc_language_distribution. */
    public function getNclocLanguageDistribution(): ?string
    {
        return $this->nclocLanguageDistribution;
    }

    public function setNclocLanguageDistribution(?string $nclocLanguageDistribution): self
    {
        $this->nclocLanguageDistribution = $nclocLanguageDistribution;
        return $this;
    }

    public function getFiles(): ?int
    {
        return $this->files;
    }

    public function setFiles(?int $files): self
    {
        $this->files = $files;
        return $this;
    }

    public function getClasses(): ?int
    {
        return $this->classes;
    }

    public function setClasses(?int $classes): self
    {
        $this->classes = $classes;
        return $this;
    }

    public function getFunctions(): ?int
    {
        return $this->functions;
    }

    public function setFunctions(?int $functions): self
    {
        $this->functions = $functions;
        return $this;
    }

    public function getStatements(): ?int
    {
        return $this->statements;
    }

    public function setStatements(?int $statements): self
    {
        $this->statements = $statements;
        return $this;
    }

    public function getCommentLines(): ?int
    {
        return $this->commentLines;
    }

    public function setCommentLines(?int $commentLines): self
    {
        $this->commentLines = $commentLines;
        return $this;
    }

    public function getCommentLinesDensity(): ?float
    {
        return $this->commentLinesDensity;
    }

    public function setCommentLinesDensity(?float $commentLinesDensity): self
    {
        $this->commentLinesDensity = $commentLinesDensity;
        return $this;
    }

    public function getCommentLinesRating(): ?string
    {
        return $this->commentLinesRating;
    }

    public function setCommentLinesRating(?string $commentLinesRating): self
    {
        $this->commentLinesRating = $commentLinesRating;
        return $this;
    }

    public function getCoverage(): ?float
    {
        return $this->coverage;
    }

    public function setCoverage(?float $coverage): self
    {
        $this->coverage = $coverage;
        return $this;
    }

    public function getBranchCoverage(): ?float
    {
        return $this->branchCoverage;
    }

    public function setBranchCoverage(?float $branchCoverage): self
    {
        $this->branchCoverage = $branchCoverage;
        return $this;
    }

    // MODIF 2026-05-16 : getter/setter pour la propriété coverageRating ajoutée (cf. commentaire en-tête de la propriété).
    public function getCoverageRating(): ?string
    {
        return $this->coverageRating;
    }

    public function setCoverageRating(?string $coverageRating): self
    {
        $this->coverageRating = $coverageRating;
        return $this;
    }

    public function getLineCoverage(): ?float
    {
        return $this->lineCoverage;
    }

    public function setLineCoverage(?float $lineCoverage): self
    {
        $this->lineCoverage = $lineCoverage;
        return $this;
    }

    public function getLinesToCover(): ?int
    {
        return $this->linesToCover;
    }

    public function setLinesToCover(?int $linesToCover): self
    {
        $this->linesToCover = $linesToCover;
        return $this;
    }

    public function getConditionsToCover(): ?int
    {
        return $this->conditionsToCover;
    }

    public function setConditionsToCover(?int $conditionsToCover): self
    {
        $this->conditionsToCover = $conditionsToCover;
        return $this;
    }

    public function getUncoveredConditions(): ?int
    {
        return $this->uncoveredConditions;
    }

    public function setUncoveredConditions(?int $uncoveredConditions): self
    {
        $this->uncoveredConditions = $uncoveredConditions;
        return $this;
    }

    public function getTests(): ?int
    {
        return $this->tests;
    }

    public function setTests(?int $tests): self
    {
        $this->tests = $tests;
        return $this;
    }

    public function getTestExecutionTime(): ?int
    {
        return $this->testExecutionTime;
    }

    public function setTestExecutionTime(?int $testExecutionTime): self
    {
        $this->testExecutionTime = $testExecutionTime;
        return $this;
    }

    public function getTestErrors(): ?int
    {
        return $this->testErrors;
    }

    public function setTestErrors(?int $testErrors): self
    {
        $this->testErrors = $testErrors;
        return $this;
    }

    public function getTestFailures(): ?int
    {
        return $this->testFailures;
    }

    public function setTestFailures(?int $testFailures): self
    {
        $this->testFailures = $testFailures;
        return $this;
    }

    public function getSkippedTests(): ?int
    {
        return $this->skippedTests;
    }

    public function setSkippedTests(?int $skippedTests): self
    {
        $this->skippedTests = $skippedTests;
        return $this;
    }

    public function getTestSuccessDensity(): ?float
    {
        return $this->testSuccessDensity;
    }

    public function setTestSuccessDensity(?float $testSuccessDensity): self
    {
        $this->testSuccessDensity = $testSuccessDensity;
        return $this;
    }

    public function getDuplicatedFiles(): ?int
    {
        return $this->duplicatedFiles;
    }

    public function setDuplicatedFiles(?int $duplicatedFiles): self
    {
        $this->duplicatedFiles = $duplicatedFiles;
        return $this;
    }

    public function getDuplicatedBlocks(): ?int
    {
        return $this->duplicatedBlocks;
    }

    public function setDuplicatedBlocks(?int $duplicatedBlocks): self
    {
        $this->duplicatedBlocks = $duplicatedBlocks;
        return $this;
    }

    public function getDuplicatedLines(): ?int
    {
        return $this->duplicatedLines;
    }

    public function setDuplicatedLines(?int $duplicatedLines): self
    {
        $this->duplicatedLines = $duplicatedLines;
        return $this;
    }

    public function getDuplicatedLinesDensity(): ?float
    {
        return $this->duplicatedLinesDensity;
    }

    public function setDuplicatedLinesDensity(?float $duplicatedLinesDensity): self
    {
        $this->duplicatedLinesDensity = $duplicatedLinesDensity;
        return $this;
    }

    public function getDuplicatedLinesRating(): ?string
    {
        return $this->duplicatedLinesRating;
    }

    public function setDuplicatedLinesRating(?string $duplicatedLinesRating): self
    {
        $this->duplicatedLinesRating = $duplicatedLinesRating;
        return $this;
    }

    public function getComplexity(): ?int
    {
        return $this->complexity;
    }

    public function setComplexity(?int $complexity): self
    {
        $this->complexity = $complexity;
        return $this;
    }

    public function getComplexityRating(): ?string
    {
        return $this->complexityRating;
    }

    public function setComplexityRating(?string $complexityRating): self
    {
        $this->complexityRating = $complexityRating;
        return $this;
    }

    public function getCognitiveComplexity(): ?int
    {
        return $this->cognitiveComplexity;
    }

    public function setCognitiveComplexity(?int $cognitiveComplexity): self
    {
        $this->cognitiveComplexity = $cognitiveComplexity;
        return $this;
    }

    public function getCognitiveComplexityRating(): ?string
    {
        return $this->cognitiveComplexityRating;
    }

    public function setCognitiveComplexityRating(?string $cognitiveComplexityRating): self
    {
        $this->cognitiveComplexityRating = $cognitiveComplexityRating;
        return $this;
    }

    public function getComplexityRatio(): ?float
    {
        return $this->complexityRatio;
    }

    public function setComplexityRatio(?float $complexityRatio): self
    {
        $this->complexityRatio = $complexityRatio;
        return $this;
    }

    public function getCognitiveComplexityRatio(): ?float
    {
        return $this->cognitiveComplexityRatio;
    }

    public function setCognitiveComplexityRatio(?float $cognitiveComplexityRatio): self
    {
        $this->cognitiveComplexityRatio = $cognitiveComplexityRatio;
        return $this;
    }

    public function getOpenIssues(): ?int
    {
        return $this->openIssues;
    }

    public function setOpenIssues(?int $openIssues): self
    {
        $this->openIssues = $openIssues;
        return $this;
    }

    public function getReopenedIssues(): ?int
    {
        return $this->reopenedIssues;
    }

    public function setReopenedIssues(?int $reopenedIssues): self
    {
        $this->reopenedIssues = $reopenedIssues;
        return $this;
    }

    public function getConfirmedIssues(): ?int
    {
        return $this->confirmedIssues;
    }

    public function setConfirmedIssues(?int $confirmedIssues): self
    {
        $this->confirmedIssues = $confirmedIssues;
        return $this;
    }

    public function getFalsePositiveIssues(): ?int
    {
        return $this->falsePositiveIssues;
    }

    public function setFalsePositiveIssues(?int $falsePositiveIssues): self
    {
        $this->falsePositiveIssues = $falsePositiveIssues;
        return $this;
    }

    public function getAcceptedIssues(): ?int
    {
        return $this->acceptedIssues;
    }

    public function setAcceptedIssues(?int $acceptedIssues): self
    {
        $this->acceptedIssues = $acceptedIssues;
        return $this;
    }

    public function getHighImpactAcceptedIssues(): ?int
    {
        return $this->highImpactAcceptedIssues;
    }

    public function setHighImpactAcceptedIssues(?int $highImpactAcceptedIssues): self
    {
        $this->highImpactAcceptedIssues = $highImpactAcceptedIssues;
        return $this;
    }

    public function getViolations(): ?int
    {
        return $this->violations;
    }

    public function setViolations(?int $violations): self
    {
        $this->violations = $violations;
        return $this;
    }

    public function getBlockerViolations(): ?int
    {
        return $this->blockerViolations;
    }

    public function setBlockerViolations(?int $blockerViolations): self
    {
        $this->blockerViolations = $blockerViolations;
        return $this;
    }

    public function getCriticalViolations(): ?int
    {
        return $this->criticalViolations;
    }

    public function setCriticalViolations(?int $criticalViolations): self
    {
        $this->criticalViolations = $criticalViolations;
        return $this;
    }

    public function getMajorViolations(): ?int
    {
        return $this->majorViolations;
    }

    public function setMajorViolations(?int $majorViolations): self
    {
        $this->majorViolations = $majorViolations;
        return $this;
    }

    public function getMinorViolations(): ?int
    {
        return $this->minorViolations;
    }

    public function setMinorViolations(?int $minorViolations): self
    {
        $this->minorViolations = $minorViolations;
        return $this;
    }

    public function getInfoViolations(): ?int
    {
        return $this->infoViolations;
    }

    public function setInfoViolations(?int $infoViolations): self
    {
        $this->infoViolations = $infoViolations;
        return $this;
    }

    public function getScopeMain(): ?int
    {
        return $this->scopeMain;
    }
    public function setScopeMain(?int $v): static
    {
        $this->scopeMain = $v;
        return $this;
    }
    public function getScopeTest(): ?int
    {
        return $this->scopeTest;
    }
    public function setScopeTest(?int $v): static
    {
        $this->scopeTest = $v;
        return $this;
    }
    public function getBugScopeMain(): ?int
    {
        return $this->bugScopeMain;
    }
    public function setBugScopeMain(?int $v): static
    {
        $this->bugScopeMain = $v;
        return $this;
    }
    public function getBugScopeTest(): ?int
    {
        return $this->bugScopeTest;
    }
    public function setBugScopeTest(?int $v): static
    {
        $this->bugScopeTest = $v;
        return $this;
    }
    public function getVulnerabilityScopeMain(): ?int
    {
        return $this->vulnerabilityScopeMain;
    }
    public function setVulnerabilityScopeMain(?int $v): static
    {
        $this->vulnerabilityScopeMain = $v;
        return $this;
    }
    public function getVulnerabilityScopeTest(): ?int
    {
        return $this->vulnerabilityScopeTest;
    }
    public function setVulnerabilityScopeTest(?int $v): static
    {
        $this->vulnerabilityScopeTest = $v;
        return $this;
    }
    public function getCodeSmellScopeMain(): ?int
    {
        return $this->codeSmellScopeMain;
    }
    public function setCodeSmellScopeMain(?int $v): static
    {
        $this->codeSmellScopeMain = $v;
        return $this;
    }
    public function getCodeSmellScopeTest(): ?int
    {
        return $this->codeSmellScopeTest;
    }
    public function setCodeSmellScopeTest(?int $v): static
    {
        $this->codeSmellScopeTest = $v;
        return $this;
    }

    public function getSoftwareQualityBlockerIssues(): ?int
    {
        return $this->softwareQualityBlockerIssues;
    }

    public function setSoftwareQualityBlockerIssues(?int $softwareQualityBlockerIssues): self
    {
        $this->softwareQualityBlockerIssues = $softwareQualityBlockerIssues;
        return $this;
    }

    public function getSoftwareQualityHighIssues(): ?int
    {
        return $this->softwareQualityHighIssues;
    }

    public function setSoftwareQualityHighIssues(?int $softwareQualityHighIssues): self
    {
        $this->softwareQualityHighIssues = $softwareQualityHighIssues;
        return $this;
    }

    public function getSoftwareQualityMediumIssues(): ?int
    {
        return $this->softwareQualityMediumIssues;
    }

    public function setSoftwareQualityMediumIssues(?int $softwareQualityMediumIssues): self
    {
        $this->softwareQualityMediumIssues = $softwareQualityMediumIssues;
        return $this;
    }

    public function getSoftwareQualityLowIssues(): ?int
    {
        return $this->softwareQualityLowIssues;
    }

    public function setSoftwareQualityLowIssues(?int $softwareQualityLowIssues): self
    {
        $this->softwareQualityLowIssues = $softwareQualityLowIssues;
        return $this;
    }

    public function getSoftwareQualityInfoIssues(): ?int
    {
        return $this->softwareQualityInfoIssues;
    }

    public function setSoftwareQualityInfoIssues(?int $softwareQualityInfoIssues): self
    {
        $this->softwareQualityInfoIssues = $softwareQualityInfoIssues;
        return $this;
    }

    public function getCodeSmells(): ?int
    {
        return $this->codeSmells;
    }

    public function setCodeSmells(?int $v): self
    {
        $this->codeSmells = $v;
        return $this;
    }

    public function getCodeSmellBlocker(): ?int
    {
        return $this->codeSmellBlocker;
    }

    public function setCodeSmellBlocker(?int $v): self
    {
        $this->codeSmellBlocker = $v;
        return $this;
    }

    public function getCodeSmellCritical(): ?int
    {
        return $this->codeSmellCritical;
    }

    public function setCodeSmellCritical(?int $v): self
    {
        $this->codeSmellCritical = $v;
        return $this;
    }

    public function getCodeSmellMajor(): ?int
    {
        return $this->codeSmellMajor;
    }

    public function setCodeSmellMajor(?int $v): self
    {
        $this->codeSmellMajor = $v;
        return $this;
    }

    public function getCodeSmellMinor(): ?int
    {
        return $this->codeSmellMinor;
    }

    public function setCodeSmellMinor(?int $v): self
    {
        $this->codeSmellMinor = $v;
        return $this;
    }

    public function getCodeSmellInfo(): ?int
    {
        return $this->codeSmellInfo;
    }

    public function setCodeSmellInfo(?int $v): self
    {
        $this->codeSmellInfo = $v;
        return $this;
    }

    /* MODIF 2026-05-05 : type aligné sur DDL VARCHAR(255). */
    public function getMaintainabilityIssues(): ?string
    {
        return $this->maintainabilityIssues;
    }

    public function setMaintainabilityIssues(?string $v): self
    {
        $this->maintainabilityIssues = $v;
        return $this;
    }

    public function getSqaleIndex(): ?int
    {
        return $this->sqaleIndex;
    }

    public function setSqaleIndex(?int $v): self
    {
        $this->sqaleIndex = $v;
        return $this;
    }

    public function getSqaleDebtRatio(): ?float
    {
        return $this->sqaleDebtRatio;
    }

    public function setSqaleDebtRatio(?float $v): self
    {
        $this->sqaleDebtRatio = $v;
        return $this;
    }

    public function getSqaleRating(): ?string
    {
        return $this->sqaleRating;
    }

    public function setSqaleRating(?string $v): self
    {
        $this->sqaleRating = $v;
        return $this;
    }

    public function getEffortToReachMaintainabilityRatingA(): ?int
    {
        return $this->effortToReachMaintainabilityRatingA;
    }

    public function setEffortToReachMaintainabilityRatingA(?int $v): self
    {
        $this->effortToReachMaintainabilityRatingA = $v;
        return $this;
    }

    public function getSoftwareQualityMaintainabilityIssues(): ?string
    {
        return $this->softwareQualityMaintainabilityIssues;
    }

    public function setSoftwareQualityMaintainabilityIssues(?string $v): self
    {
        $this->softwareQualityMaintainabilityIssues = $v;
        return $this;
    }

    public function getSoftwareQualityMaintainabilityRating(): ?string
    {
        return $this->softwareQualityMaintainabilityRating;
    }

    public function setSoftwareQualityMaintainabilityRating(?string $v): self
    {
        $this->softwareQualityMaintainabilityRating = $v;
        return $this;
    }

    public function getSoftwareQualityMaintainabilityDebtRatio(): ?float
    {
        return $this->softwareQualityMaintainabilityDebtRatio;
    }

    public function setSoftwareQualityMaintainabilityDebtRatio(?float $v): self
    {
        $this->softwareQualityMaintainabilityDebtRatio = $v;
        return $this;
    }

    public function getSoftwareQualityMaintainabilityRemediationEffort(): ?int
    {
        return $this->softwareQualityMaintainabilityRemediationEffort;
    }

    public function setSoftwareQualityMaintainabilityRemediationEffort(?int $v): self
    {
        $this->softwareQualityMaintainabilityRemediationEffort = $v;
        return $this;
    }

    public function getEffortToReachSoftwareQualityMaintainabilityRatingA(): ?int
    {
        return $this->effortToReachSoftwareQualityMaintainabilityRatingA;
    }

    public function setEffortToReachSoftwareQualityMaintainabilityRatingA(?int $v): self
    {
        $this->effortToReachSoftwareQualityMaintainabilityRatingA = $v;
        return $this;
    }

    public function getBugs(): ?int
    {
        return $this->bugs;
    }

    public function setBugs(?int $v): self
    {
        $this->bugs = $v;
        return $this;
    }

    public function getBugBlocker(): ?int
    {
        return $this->bugBlocker;
    }

    public function setBugBlocker(?int $v): self
    {
        $this->bugBlocker = $v;
        return $this;
    }

    public function getBugCritical(): ?int
    {
        return $this->bugCritical;
    }

    public function setBugCritical(?int $v): self
    {
        $this->bugCritical = $v;
        return $this;
    }

    public function getBugMajor(): ?int
    {
        return $this->bugMajor;
    }

    public function setBugMajor(?int $v): self
    {
        $this->bugMajor = $v;
        return $this;
    }

    public function getBugMinor(): ?int
    {
        return $this->bugMinor;
    }

    public function setBugMinor(?int $v): self
    {
        $this->bugMinor = $v;
        return $this;
    }

    public function getBugInfo(): ?int
    {
        return $this->bugInfo;
    }

    public function setBugInfo(?int $v): self
    {
        $this->bugInfo = $v;
        return $this;
    }

    public function getReliabilityIssues(): ?string
    {
        return $this->reliabilityIssues;
    }

    public function setReliabilityIssues(?string $v): self
    {
        $this->reliabilityIssues = $v;
        return $this;
    }

    public function getReliabilityRating(): ?string
    {
        return $this->reliabilityRating;
    }

    public function setReliabilityRating(?string $v): self
    {
        $this->reliabilityRating = $v;
        return $this;
    }

    public function getReliabilityRemediationEffort(): ?int
    {
        return $this->reliabilityRemediationEffort;
    }

    public function setReliabilityRemediationEffort(?int $v): self
    {
        $this->reliabilityRemediationEffort = $v;
        return $this;
    }

    public function getSoftwareQualityReliabilityIssues(): ?string
    {
        return $this->softwareQualityReliabilityIssues;
    }

    public function setSoftwareQualityReliabilityIssues(?string $v): self
    {
        $this->softwareQualityReliabilityIssues = $v;
        return $this;
    }

    public function getSoftwareQualityReliabilityRating(): ?string
    {
        return $this->softwareQualityReliabilityRating;
    }

    public function setSoftwareQualityReliabilityRating(?string $v): self
    {
        $this->softwareQualityReliabilityRating = $v;
        return $this;
    }

    public function getSoftwareQualityReliabilityRemediationEffort(): ?int
    {
        return $this->softwareQualityReliabilityRemediationEffort;
    }

    public function setSoftwareQualityReliabilityRemediationEffort(?int $v): self
    {
        $this->softwareQualityReliabilityRemediationEffort = $v;
        return $this;
    }

    public function getVulnerabilities(): ?int
    {
        return $this->vulnerabilities;
    }

    public function setVulnerabilities(?int $v): self
    {
        $this->vulnerabilities = $v;
        return $this;
    }

    public function getVulnerabilityBlocker(): ?int
    {
        return $this->vulnerabilityBlocker;
    }

    public function setVulnerabilityBlocker(?int $v): self
    {
        $this->vulnerabilityBlocker = $v;
        return $this;
    }

    public function getVulnerabilityCritical(): ?int
    {
        return $this->vulnerabilityCritical;
    }

    public function setVulnerabilityCritical(?int $v): self
    {
        $this->vulnerabilityCritical = $v;
        return $this;
    }

    public function getVulnerabilityMajor(): ?int
    {
        return $this->vulnerabilityMajor;
    }

    public function setVulnerabilityMajor(?int $v): self
    {
        $this->vulnerabilityMajor = $v;
        return $this;
    }

    public function getVulnerabilityMinor(): ?int
    {
        return $this->vulnerabilityMinor;
    }

    public function setVulnerabilityMinor(?int $v): self
    {
        $this->vulnerabilityMinor = $v;
        return $this;
    }

    public function getVulnerabilityInfo(): ?int
    {
        return $this->vulnerabilityInfo;
    }

    public function setVulnerabilityInfo(?int $v): self
    {
        $this->vulnerabilityInfo = $v;
        return $this;
    }

    public function getSecurityIssues(): ?string
    {
        return $this->securityIssues;
    }

    public function setSecurityIssues(?string $v): self
    {
        $this->securityIssues = $v;
        return $this;
    }

    public function getSecurityRating(): ?string
    {
        return $this->securityRating;
    }

    public function setSecurityRating(?string $v): self
    {
        $this->securityRating = $v;
        return $this;
    }

    public function getSecurityRemediationEffort(): ?int
    {
        return $this->securityRemediationEffort;
    }

    public function setSecurityRemediationEffort(?int $v): self
    {
        $this->securityRemediationEffort = $v;
        return $this;
    }

    public function getSoftwareQualitySecurityIssues(): ?string
    {
        return $this->softwareQualitySecurityIssues;
    }

    public function setSoftwareQualitySecurityIssues(?string $v): self
    {
        $this->softwareQualitySecurityIssues = $v;
        return $this;
    }

    public function getSoftwareQualitySecurityRating(): ?string
    {
        return $this->softwareQualitySecurityRating;
    }

    public function setSoftwareQualitySecurityRating(?string $v): self
    {
        $this->softwareQualitySecurityRating = $v;
        return $this;
    }

    public function getSoftwareQualitySecurityRemediationEffort(): ?int
    {
        return $this->softwareQualitySecurityRemediationEffort;
    }

    public function setSoftwareQualitySecurityRemediationEffort(?int $v): self
    {
        $this->softwareQualitySecurityRemediationEffort = $v;
        return $this;
    }

    // -------------------------
    // Menaces potentielles de sécurité
    // -------------------------

    public function getSecurityHotspot(): ?int
    {
        return $this->securityHotspot;
    }

    public function setSecurityHotspot(?int $securityHotspot): self
    {
        $this->securityHotspot = $securityHotspot;
        return $this;
    }

    public function getSecurityReviewRating(): ?string
    {
        return $this->securityReviewRating;
    }

    public function setSecurityReviewRating(?string $securityReviewRating): self
    {
        $this->securityReviewRating = $securityReviewRating;
        return $this;
    }

    public function getSecurityHotspotsReviewed(): ?float
    {
        return $this->securityHotspotsReviewed;
    }

    public function setSecurityHotspotsReviewed(?float $securityHotspotsReviewed): self
    {
        $this->securityHotspotsReviewed = $securityHotspotsReviewed;
        return $this;
    }

    public function getMaintainabilityIssueSeverity(): ?int
    {
        return $this->maintainabilityIssueSeverity;
    }

    public function setMaintainabilityIssueSeverity(?int $maintainabilityIssueSeverity): self
    {
        $this->maintainabilityIssueSeverity = $maintainabilityIssueSeverity;
        return $this;
    }

    public function getReliabilityIssueSeverity(): ?int
    {
        return $this->reliabilityIssueSeverity;
    }

    public function setReliabilityIssueSeverity(?int $reliabilityIssueSeverity): self
    {
        $this->reliabilityIssueSeverity = $reliabilityIssueSeverity;
        return $this;
    }

    public function getSecurityIssueSeverity(): ?int
    {
        return $this->securityIssueSeverity;
    }

    public function setSecurityIssueSeverity(?int $securityIssueSeverity): self
    {
        $this->securityIssueSeverity = $securityIssueSeverity;
        return $this;
    }

    public function getMenacePotentielleToReviewHigh(): ?int
    {
        return $this->menacePotentielleToReviewHigh;
    }

    public function setMenacePotentielleToReviewHigh(?int $menacePotentielleToReviewHigh): self
    {
        $this->menacePotentielleToReviewHigh = $menacePotentielleToReviewHigh;
        return $this;
    }

    public function getMenacePotentielleToReviewMedium(): ?int
    {
        return $this->menacePotentielleToReviewMedium;
    }

    public function setMenacePotentielleToReviewMedium(?int $menacePotentielleToReviewMedium): self
    {
        $this->menacePotentielleToReviewMedium = $menacePotentielleToReviewMedium;
        return $this;
    }

    public function getMenacePotentielleToReviewLow(): ?int
    {
        return $this->menacePotentielleToReviewLow;
    }

    public function setMenacePotentielleToReviewLow(?int $menacePotentielleToReviewLow): self
    {
        $this->menacePotentielleToReviewLow = $menacePotentielleToReviewLow;
        return $this;
    }

    public function getMenacePotentielleReviewedHigh(): ?int
    {
        return $this->menacePotentielleReviewedHigh;
    }

    public function setMenacePotentielleReviewedHigh(?int $menacePotentielleReviewedHigh): self
    {
        $this->menacePotentielleReviewedHigh = $menacePotentielleReviewedHigh;
        return $this;
    }

    public function getMenacePotentielleReviewedMedium(): ?int
    {
        return $this->menacePotentielleReviewedMedium;
    }

    public function setMenacePotentielleReviewedMedium(?int $menacePotentielleReviewedMedium): self
    {
        $this->menacePotentielleReviewedMedium = $menacePotentielleReviewedMedium;
        return $this;
    }

    public function getMenacePotentielleReviewedLow(): ?int
    {
        return $this->menacePotentielleReviewedLow;
    }

    public function setMenacePotentielleReviewedLow(?int $menacePotentielleReviewedLow): self
    {
        $this->menacePotentielleReviewedLow = $menacePotentielleReviewedLow;
        return $this;
    }

    public function getMenacePotentielleTotale(): ?int
    {
        return $this->menacePotentielleTotale;
    }

    public function setMenacePotentielleTotale(?int $menacePotentielleTotale): self
    {
        $this->menacePotentielleTotale = $menacePotentielleTotale;
        return $this;
    }

    // -------------------------
    // Actuator info
    // -------------------------
    /**
     * @return array<string, mixed>|null
     */
    public function getActuatorInfo(): ?array
    {
        return $this->actuatorInfo;
    }

    /**
     * @param array<string, mixed>|null $actuatorInfo
     */
    public function setActuatorInfo(?array $actuatorInfo): self
    {
        $this->actuatorInfo = $actuatorInfo;
        return $this;
    }

    // -------------------------
    // Logger breakdown (level × framework) — 2026-05-15 [logger-details]
    // -------------------------
    /**
     * @return array<string, array<string, int>>|null
     */
    public function getLoggerBreakdown(): ?array
    {
        return $this->loggerBreakdown;
    }

    /**
     * @param array<string, array<string, int>>|null $loggerBreakdown
     */
    public function setLoggerBreakdown(?array $loggerBreakdown): self
    {
        $this->loggerBreakdown = $loggerBreakdown;
        return $this;
    }

    // -------------------------
    // Logger Java
    // -------------------------
    public function getLoggerInfo(): ?int
    {
        return $this->loggerInfo;
    }

    public function setLoggerInfo(?int $loggerInfo): self
    {
        $this->loggerInfo = $loggerInfo;
        return $this;
    }

    public function getLoggerWarn(): ?int
    {
        return $this->loggerWarn;
    }

    public function setLoggerWarn(?int $loggerWarn): self
    {
        $this->loggerWarn = $loggerWarn;
        return $this;
    }

    public function getLoggerError(): ?int
    {
        return $this->loggerError;
    }

    public function setLoggerError(?int $loggerError): self
    {
        $this->loggerError = $loggerError;
        return $this;
    }

    public function getLoggerDebug(): ?int
    {
        return $this->loggerDebug;
    }

    public function setLoggerDebug(?int $loggerDebug): self
    {
        $this->loggerDebug = $loggerDebug;
        return $this;
    }

    public function isInitial(): bool
    {
        return $this->initial;
    }

    public function setInitial(bool $initial): self
    {
        $this->initial = $initial;
        return $this;
    }

    // -------------------------
    // Mode de collecte et utilisateur
    // -------------------------

    public function getModeCollecte(): ?string
    {
        return $this->modeCollecte;
    }

    public function setModeCollecte(?string $modeCollecte): self
    {
        $this->modeCollecte = $modeCollecte;
        return $this;
    }

    public function getUtilisateurCollecte(): ?string
    {
        return $this->utilisateurCollecte;
    }

    public function setUtilisateurCollecte(?string $utilisateurCollecte): self
    {
        $this->utilisateurCollecte = $utilisateurCollecte;
        return $this;
    }

    public function getDateEnregistrement(): \DateTimeImmutable
    {
        return $this->dateEnregistrement;
    }

    public function setDateEnregistrement(\DateTimeImmutable $dateEnregistrement): self
    {
        $this->dateEnregistrement = $dateEnregistrement;
        return $this;
    }
}
