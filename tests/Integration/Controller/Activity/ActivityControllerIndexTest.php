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

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Activity;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * MODIF 2026-10-16 : KPI + tableaux semaine/mois/top10 de la page Activité — vérifie le rendu réel de
 * index(), jamais testé jusqu'ici (seul le  contrôleur Unit l'était, avec des mocks). Le calcul de ces
 * blocs est placé avant l'appel SonarQube dans index() pour s'afficher même si ce dernier échoue — ce
 * test ne mock pas ClientService, donc il vérifie aussi que la page reste 200 dans ce cas.
 */
class ActivityControllerIndexTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    private const MEL = 'emma.durand@ma-moulinette.fr';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $user = $this->em->getRepository(Utilisateur::class)->findOneBy(['courriel' => self::MEL]);
        $this->assertNotNull($user, 'Fixtures Utilisateur doivent être chargées.');
        $user->setRoles(['ROLE_UTILISATEUR', 'ROLE_ACTIVITY']);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->em->getConnection()->executeStatement("DELETE FROM ma_moulinette.activity WHERE analyse_id LIKE 'AY_test_index_%'");
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->executeStatement("DELETE FROM ma_moulinette.activity WHERE analyse_id LIKE 'AY_test_index_%'");
        parent::tearDown();
    }

    public function testIndexRendersKpiAndTablesFromLocalData(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        for ($i = 0; $i < 3; $i++) {
            $executedAt = $now->modify("-{$i} days");
            $this->em->getConnection()->executeStatement(
                'INSERT INTO ma_moulinette.activity
                    (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                    VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
                [
                    'mk' => 'fr.ma-moulinette:ma-moulinette',
                    'pn' => 'ma-moulinette',
                    'aid' => 'AY_test_index_' . $i,
                    'st' => 'SUCCESS',
                    'sub' => 'ci-pipeline',
                    'sa' => $executedAt->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                    'sta' => $executedAt->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                    'ea' => $executedAt->format('Y-m-d H:i:sO'),
                    'et' => 12000,
                ]
            );
        }

        $this->client->request('GET', '/activity');

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getContent();

        $this->assertStringContainsString('Indicateurs clés', $body);
        $this->assertStringContainsString('Activité par heure', $body);
        $this->assertStringContainsString('Semaine du', $body);
        $this->assertStringContainsString('Ce mois', $body);
        $this->assertStringContainsString("Top 10 des pics d'analyse", $body);
        $this->assertStringContainsString('Top 8 projets — semaine du', $body);
        $this->assertStringContainsString('Top 8 projets — mois en cours', $body);
        $this->assertStringContainsString('ma-moulinette', $body);
    }

    /**
     * MODIF 2026-11-27 : le bloc horaire doit porter sur hier (J-1), pas aujourd'hui -
     * app:activity:collecte ne collecte jamais la journée en cours (ni par le cron, ni via
     * le bouton de collecte manuelle), un bloc "Aujourd'hui" serait donc toujours vide par
     * construction. Une seule analyse réelle insérée AUJOURD'HUI (rien hier) : le bloc doit
     * rester vide (regarde hier, pas aujourd'hui) - avant ce correctif, la même donnée aurait
     * rempli le tableau (le bloc regardait encore aujourd'hui).
     * MODIF 2026-11-30 : le bloc est désormais positionné sur $ancreJour (jamais après hier, cf.
     * buildTableauxLocaux()) ; avec une seule analyse AUJOURD'HUI et rien avant, $ancreJour reste
     * hier (vide) - le comportement attendu ne change donc pas pour ce scénario précis.
     */
    public function testHeureTableLooksAtYesterdayNotToday(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        $this->em->getConnection()->executeStatement(
            'INSERT INTO ma_moulinette.activity
                (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
            [
                'mk' => 'fr.ma-moulinette:ma-moulinette',
                'pn' => 'ma-moulinette',
                'aid' => 'AY_test_index_only_today',
                'st' => 'SUCCESS',
                'sub' => 'ci-pipeline',
                'sa' => $now->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                'sta' => $now->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                'ea' => $now->format('Y-m-d H:i:sO'),
                'et' => 12000,
            ]
        );

        $this->client->request('GET', '/activity');
        $body = (string) $this->client->getResponse()->getContent();

        $this->assertStringContainsString('Aucune analyse pour cette journée.', $body, "Le bloc horaire doit regarder hier, pas aujourd'hui.");
    }

    /**
     * MODIF 2026-11-30 :le lundi, "hier" (dimanche) n'a souvent aucune analyse (week-end), alors qu'un
     * jour ouvré antérieur (ex. vendredi) a de vraies données. Le bloc horaire doit afficher ce dernier
     * jour avec des données plutôt qu'un bloc vide.
     * Ici simulé sans dépendre du jour de la semaine réel : la dernière analyse connue est à J-3,
     * rien à J-1/J-2 (week-end simulé) - le bloc doit afficher J-3, pas un bloc vide sur J-1.
     */
    public function testHeureTableFallsBackToLastDayWithDataWhenYesterdayIsEmpty(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        $dernierJourAvecDonnees = $now->modify('-3 days');
        $this->em->getConnection()->executeStatement(
            'INSERT INTO ma_moulinette.activity
                (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
            [
                'mk' => 'fr.ma-moulinette:ma-moulinette',
                'pn' => 'ma-moulinette',
                'aid' => 'AY_test_index_fallback_heure',
                'st' => 'SUCCESS',
                'sub' => 'ci-pipeline',
                'sa' => $dernierJourAvecDonnees->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                'sta' => $dernierJourAvecDonnees->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                'ea' => $dernierJourAvecDonnees->setTime(10, 0)->format('Y-m-d H:i:sO'),
                'et' => 12000,
            ]
        );

        $this->client->request('GET', '/activity');
        $body = (string) $this->client->getResponse()->getContent();

        $joursFr = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
        $moisFr = [1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre'];
        $labelAttendu = sprintf(
            '%s %d %s',
            $joursFr[(int) $dernierJourAvecDonnees->format('N')],
            (int) $dernierJourAvecDonnees->format('j'),
            $moisFr[(int) $dernierJourAvecDonnees->format('n')]
        );

        $this->assertStringContainsString($labelAttendu, $body, 'Le bloc horaire doit afficher le dernier jour avec des données, pas "hier" (vide ici).');
        $this->assertStringContainsString('10h', $body);
    }

    /**
     * MODIF 2026-11-26 : régression - semaine_table ne listait que les jours ayant au moins une analyse
     * (listeAnalyseProjetPeriode()), les jours sans aucune analyse (collecte pas encore passée, ou en
     * panne) disparaissaient silencieusement du tableau au lieu d'apparaître à 0 - donnait l'impression
     * trompeuse d'un décalage de plusieurs jours.
     * MODIF 2026-12-02 : régression - la borne haute du tableau était le dernier jour avec des données
     * ($ancreJour, jamais après hier), pas le dimanche de la semaine affichée :
     * quand $ancreJour tombe un lundi (la semaine n'a encore qu'un seul jour de données), le tableau
     * affichait une seule ligne avec le libellé « Semaine du 30/11 au 30/11 », comme si une semaine ne
     * durait qu'un jour. Le tableau couvre désormais TOUJOURS les 7 jours (lundi à dimanche) de la
     * semaine affichée, lundi à vendredi en zero-fill (toujours affichés, même sans donnée).
     * MODIF 2026-12-02  : samedi/dimanche ne sont affichés que s'ils portent une vraie analyse
     * (exceptionnel mais possible) - masqués sinon, pour ne pas allonger le tableau de 2 lignes vides à
     * chaque semaine normale.
     */
    public function testSemaineTableAlwaysShowsWeekdaysAndHidesEmptyWeekend(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $now = new \DateTimeImmutable('now', $paris);

        $this->em->getConnection()->executeStatement(
            'INSERT INTO ma_moulinette.activity
                (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
            [
                'mk' => 'fr.ma-moulinette:ma-moulinette',
                'pn' => 'ma-moulinette',
                'aid' => 'AY_test_index_zerofill',
                'st' => 'SUCCESS',
                'sub' => 'ci-pipeline',
                'sa' => $now->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                'sta' => $now->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                'ea' => $now->format('Y-m-d H:i:sO'),
                'et' => 12000,
            ]
        );

        $this->client->request('GET', '/activity');
        $body = (string) $this->client->getResponse()->getContent();

        $joursFr = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
        $hier = $now->modify('-1 day')->setTime(0, 0);
        $lundi = $hier->modify('monday this week')->setTime(0, 0);
        $dimanche = $lundi->modify('+6 days');
        $aujourdhuiCle = $now->format('Y-m-d');

        for ($jour = $lundi; $jour <= $dimanche; $jour = $jour->modify('+1 day')) {
            $label = $joursFr[(int) $jour->format('N')] . ' ' . $jour->format('d/m');
            $estWeekEnd = (int) $jour->format('N') >= 6;
            $aDesDonnees = $jour->format('Y-m-d') === $aujourdhuiCle;

            if ($estWeekEnd && !$aDesDonnees) {
                $this->assertStringNotContainsString(
                    $label,
                    $body,
                    "Le jour '{$label}' (week-end sans analyse) ne doit pas apparaître dans le tableau 'Semaine'."
                );
            } else {
                $this->assertStringContainsString(
                    $label,
                    $body,
                    "Le jour '{$label}' doit apparaître dans le tableau 'Semaine'."
                );
            }
        }
    }

    /**
     * MODIF 2026-12-02 : complète le test précédent côté "présence" - un samedi ou dimanche avec une
     * vraie analyse doit apparaître, pas être masqué par la nouvelle règle UX (qui ne masque que les
     * jours de week-end VIDES). Simulé sans dépendre du jour réel : insère une analyse exactement le
     * samedi de la semaine de $ancreJour (toujours un vrai samedi, que la semaine courante en ait un ou
     * non naturellement).
     */
    public function testSemaineTableShowsWeekendDayWhenItHasRealData(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $now = new \DateTimeImmutable('now', $paris);
        $hier = $now->modify('-1 day')->setTime(0, 0);
        $lundi = $hier->modify('monday this week')->setTime(0, 0);
        $samedi = $lundi->modify('+5 days')->setTime(14, 0);

        $this->em->getConnection()->executeStatement(
            'INSERT INTO ma_moulinette.activity
                (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
            [
                'mk' => 'fr.ma-moulinette:ma-moulinette',
                'pn' => 'ma-moulinette',
                'aid' => 'AY_test_index_weekend',
                'st' => 'SUCCESS',
                'sub' => 'ci-pipeline',
                'sa' => $samedi->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                'sta' => $samedi->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                'ea' => $samedi->format('Y-m-d H:i:sO'),
                'et' => 12000,
            ]
        );

        $this->client->request('GET', '/activity');
        $body = (string) $this->client->getResponse()->getContent();

        $labelSamedi = 'Samedi ' . $samedi->format('d/m');
        $this->assertStringContainsString(
            $labelSamedi,
            $body,
            "Le samedi '{$labelSamedi}' porte une vraie analyse, il doit apparaître dans le tableau 'Semaine'."
        );
    }

    /**
     * MODIF 2026-11-30 : le lundi matin, la semaine en cours (lundi -> hier = dimanche) n'a souvent
     * aucune donnée collectée (week-end), ce qui rendait le tableau "Semaine" vide. Il doit à minima
     * basculer sur la dernière semaine ayant des données. Simulé sans dépendre du jour réel : dernière
     * analyse à J-10 (toujours dans une semaine ISO antérieure à celle d'aujourd'hui), rien depuis -
     * le tableau doit afficher la semaine de J-10, pas un tableau vide sur la semaine en cours.
     */
    public function testSemaineTableFallsBackToLastWeekWithDataWhenCurrentWeekIsEmpty(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $now = new \DateTimeImmutable('now', $paris);
        $derniereAnalyse = $now->modify('-10 days');

        $this->em->getConnection()->executeStatement(
            'INSERT INTO ma_moulinette.activity
                (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
            [
                'mk' => 'fr.ma-moulinette:ma-moulinette',
                'pn' => 'ma-moulinette',
                'aid' => 'AY_test_index_fallback_semaine',
                'st' => 'SUCCESS',
                'sub' => 'ci-pipeline',
                'sa' => $derniereAnalyse->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                'sta' => $derniereAnalyse->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                'ea' => $derniereAnalyse->format('Y-m-d H:i:sO'),
                'et' => 12000,
            ]
        );

        $this->client->request('GET', '/activity');
        $body = (string) $this->client->getResponse()->getContent();

        $lundiAttendu = $derniereAnalyse->modify('monday this week')->setTime(0, 0);
        // MODIF 2026-12-02 : borne haute toujours le dimanche de la semaine affichée (7 jours complets),
        // plus le dernier jour avec des données (cf. correctif testSemaineTableAlwaysShowsAllSevenDaysOfTheWeek).
        $borneAttendue = $lundiAttendu->modify('+6 days');
        $libelleAttendu = 'Semaine du ' . $lundiAttendu->format('d/m') . ' au ' . $borneAttendue->format('d/m');

        $this->assertStringContainsString($libelleAttendu, $body, 'Le tableau "Semaine" doit basculer sur la dernière semaine ayant des données.');

        $lundiCourant = $now->modify('monday this week')->setTime(0, 0);
        if ($lundiCourant->format('Y-m-d') !== $lundiAttendu->format('Y-m-d')) {
            $libelleSemaineCourante = 'Semaine du ' . $lundiCourant->format('d/m');
            $this->assertStringNotContainsString($libelleSemaineCourante, $body, 'La semaine en cours (vide) ne doit pas être affichée.');
        }
    }

    /**
     * MODIF 2026-12-02 : régression - "Ce mois (par semaine)" calculait ses totaux depuis le 1e du
     * mois calendaire strict (listeAnalyseProjetPeriode($debutMois)), alors que le tableau regroupe par
     * semaine ISO. La 1e semaine ISO d'un mois chevauche souvent le mois précédent (ex. semaine 49 =
     * 30/11-06/12 pour décembre) - les jours de cette semaine tombant avant le 1e du mois étaient donc
     * exclus de la requête, et la ligne de cette semaine affichait 0 malgré de vraies données déjà
     * visibles dans le tableau "Semaine" juste au-dessus, pour le même jour. Simulé sans dépendre du
     * jour réel : une analyse insérée exactement sur le lundi de la 1e semaine ISO du mois (qui peut
     * tomber dans le mois précédent, ou être le 1e lui-même si celui-ci est déjà un lundi) doit
     * apparaître dans le total de cette semaine, pas disparaître.
     */
    public function testMoisTableIncludesDaysFromPreviousMonthInOverlappingFirstWeek(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $now = new \DateTimeImmutable('now', $paris);
        $debutMois = $now->modify('first day of this month')->setTime(0, 0);
        $debutMoisSemaine = $debutMois->modify('monday this week')->setTime(0, 0);
        $executedAt = $debutMoisSemaine->setTime(10, 0);

        $this->em->getConnection()->executeStatement(
            'INSERT INTO ma_moulinette.activity
                (maven_key, project_name, analyse_id, status, submitter_login, submitted_at, started_at, executed_at, execution_time)
                VALUES (:mk, :pn, :aid, :st, :sub, :sa, :sta, :ea, :et)',
            [
                'mk' => 'fr.ma-moulinette:ma-moulinette',
                'pn' => 'ma-moulinette',
                'aid' => 'AY_test_index_chevauchement_mois',
                'st' => 'SUCCESS',
                'sub' => 'ci-pipeline',
                'sa' => $executedAt->modify('-60 seconds')->format('Y-m-d H:i:sO'),
                'sta' => $executedAt->modify('-10 seconds')->format('Y-m-d H:i:sO'),
                'ea' => $executedAt->format('Y-m-d H:i:sO'),
                'et' => 12000,
            ]
        );

        $this->client->request('GET', '/activity');
        $body = (string) $this->client->getResponse()->getContent();

        $matches = [];
        $this->assertSame(
            1,
            preg_match('/<script type="application\/json" id="activity-chart-data">(.*?)<\/script>/s', $body, $matches),
            'Le bloc JSON des données graphiques doit être présent dans la page.'
        );
        $chartData = json_decode(trim($matches[1]), true);
        $this->assertIsArray($chartData['mois'] ?? null, "La clé 'mois' doit être un tableau.");

        $semaineTrouvee = null;
        foreach ($chartData['mois'] as $semaine) {
            if (str_starts_with((string) $semaine['semaine'], 'Semaine ' . $debutMoisSemaine->format('W') . ' (')) {
                $semaineTrouvee = $semaine;
                break;
            }
        }

        $this->assertNotNull($semaineTrouvee, "La 1re semaine ISO du mois doit apparaître dans 'Ce mois (par semaine)'.");
        $this->assertSame(
            1,
            $semaineTrouvee['analyse'],
            "L'analyse du " . $debutMoisSemaine->format('d/m') . " (lundi de la 1re semaine du mois) doit être comptée dans le total de cette semaine, même si ce jour tombe dans le mois précédent."
        );
    }
}
